<?php
/**
 * HostDesk-Instanz nach der ersten Zahlung automatisch auf Plesk anlegen (Stufe 2).
 *
 * Der Zahlungs-Webhook merkt das Abo nur vor (hostdeskQueueInstance); die Arbeit macht cron/hostdesk-provision.php,
 * weil das Hochladen des Pakets länger dauert, als Stripe auf eine Antwort wartet. Schritte, jeder für sich wiederholbar:
 *
 *   subscription  Plesk-Abo unter der Domain des Kunden (Servicepaket HOSTDESK_PLESK_PLAN, gehört dem Plesk-Admin)
 *   database      MySQL-Datenbank und -Benutzer im Abo
 *   files         neuestes HostDesk-Release (Admin → Lizenz-Releases, Produkt „hostdesk“, .zip) per FTPS hochladen,
 *                 mit einem Einmal-Skript auf dem Server entpacken, Installationscode nach storage/app/install-code.txt
 *   dns           warten, bis die Domain auf den Plesk-Server zeigt; der Kunde bekommt einmal die DNS-Anleitung
 *   ssl           Let's-Encrypt-Zertifikat über die Plesk-CLI
 *   access        Zugangs-Mail an den Kunden (Adresse, Installationscode, Datenbank), Meldung an mich (Cronjob anlegen)
 *
 * Schlägt ein Schritt fehl, wird er bis zu HOSTDESK_INSTANCE_MAX_ATTEMPTS-mal wiederholt; danach steht das Abo im Admin
 * auf „Fehler“ und ich bekomme eine Meldung. Passwörter (FTP, Datenbank) liegen nur bis zur Zugangs-Mail verschlüsselt
 * in provision_secrets und werden danach gelöscht.
 */
require_once __DIR__ . '/hostdesk-provisioning.php';
require_once __DIR__ . '/hostdesk-schema.php';
require_once __DIR__ . '/PleskService.php';

const HOSTDESK_INSTANCE_STEPS = ['subscription', 'database', 'files', 'dns', 'ssl', 'access'];
const HOSTDESK_INSTANCE_MAX_ATTEMPTS = 5;
/** Wartezeit in Minuten vor dem 2., 3., 4. und 5. Versuch */
const HOSTDESK_INSTANCE_RETRY_MINUTES = [2, 10, 30, 60];
/** So oft wird geprüft, ob die DNS-Umstellung des Kunden wirkt */
const HOSTDESK_INSTANCE_DNS_MINUTES = 10;

/** Beschriftung der Schritte im Admin und in Meldungen */
function hostdeskInstanceStepLabel(?string $step): string
{
    return [
        'subscription' => 'Plesk-Abo anlegen', 'database' => 'Datenbank anlegen', 'files' => 'HostDesk hochladen und entpacken',
        'dns' => 'DNS des Kunden', 'ssl' => 'SSL-Zertifikat', 'access' => 'Zugangs-Mail',
    ][$step] ?? (string) $step;
}

/**
 * Was der automatischen Bereitstellung fehlt (leer = alles da). Gezeigt im Admin und in der Meldung nach der Zahlung.
 * @return string[]
 */
function hostdeskInstanceBlockers(): array
{
    $missing = [];
    if (!HOSTDESK_AUTO_PROVISION) {
        $missing[] = 'Automatische Bereitstellung ist ausgeschaltet.';
    }
    $plesk = new PleskService();
    if (!$plesk->isConfigured()) {
        $missing[] = 'Plesk ist nicht eingerichtet (Admin → Webspace → Plesk-Einstellungen).';
    } elseif (!$plesk->serverIp()) {
        $missing[] = 'Die IP-Adresse des Plesk-Servers ist unbekannt: bitte in den HostDesk-Einstellungen eintragen.';
    }
    if (!hostdeskInstanceRelease()) {
        $missing[] = 'Es gibt kein veröffentlichtes HostDesk-Release als .zip (Admin → Lizenz-Releases, Produkt „hostdesk“).';
    }
    foreach (['ftp' => 'ftp', 'zip' => 'zip', 'openssl' => 'openssl'] as $ext => $label) {
        if (!extension_loaded($ext)) {
            $missing[] = "Die PHP-Erweiterung „{$label}“ fehlt auf diesem Server.";
        }
    }
    return $missing;
}

/** Neuestes veröffentlichtes HostDesk-Release als .zip, mit Pfad zur Datei */
function hostdeskInstanceRelease(): ?array
{
    require_once __DIR__ . '/license-subscriptions.php';
    $product = licenseProductBySlug('hostdesk');
    $release = $product ? licenseLatestRelease((int) $product['id']) : null;
    if (!$release || !str_ends_with(strtolower($release['file_path']), '.zip')) {
        return null;
    }
    $path = LICENSE_RELEASE_DIR . '/' . basename(dirname($release['file_path'])) . '/' . basename($release['file_path']);
    return is_file($path) ? $release + ['path' => $path] : null;
}

/**
 * Nach der ersten Zahlung: Bereitstellung vormerken. Gibt null zurück, wenn sie läuft, sonst den Grund, warum nicht.
 */
function hostdeskQueueInstance(array $sub): ?string
{
    $blockers = hostdeskInstanceBlockers();
    if ($blockers) {
        return implode(' ', $blockers);
    }
    $db = getDB();
    ensureHostdeskSubscriptionColumns($db->getConnection());
    $db->execute("UPDATE hostdesk_subscriptions SET provision_status = 'pending', provision_step = COALESCE(provision_step, 'subscription'),
                  provision_attempts = 0, provision_error = NULL, provision_next_at = NOW() WHERE id = ? AND provisioned_at IS NULL", [$sub['id']]);
    return null;
}

/**
 * Sperre gegen zwei gleichzeitige Durchläufe (Cronjob und „Jetzt ausführen“ im Admin): sonst lädt dasselbe Abo doppelt hoch.
 * @return resource|null Handle, solange gesperrt; null, wenn gerade ein anderer Durchlauf arbeitet
 */
function hostdeskInstanceLock()
{
    $lock = fopen(sys_get_temp_dir() . '/hostdesk-provision-' . md5(__DIR__) . '.lock', 'c');
    if ($lock && flock($lock, LOCK_EX | LOCK_NB)) {
        return $lock;
    }
    return null;
}

/** Alle fälligen Bereitstellungen abarbeiten (cron/hostdesk-provision.php). Gibt eine Zeile je Abo zurück. */
function hostdeskRunInstances(int $limit = 5): array
{
    $db = getDB();
    ensureHostdeskSubscriptionColumns($db->getConnection());
    $rows = $db->fetchAll("SELECT * FROM hostdesk_subscriptions
                           WHERE provision_status IN ('pending', 'waiting_dns') AND status = 'active'
                             AND (provision_next_at IS NULL OR provision_next_at <= NOW())
                           ORDER BY provision_next_at, id LIMIT " . max(1, $limit));
    $log = [];
    foreach ($rows as $row) {
        $log[] = '#' . $row['id'] . ' ' . $row['domain'] . ': ' . hostdeskRunInstance((int) $row['id']);
    }
    return $log;
}

/**
 * Ein Abo so weit wie möglich voranbringen: Schritt für Schritt, bis es fertig ist, auf DNS wartet oder ein Schritt scheitert.
 */
function hostdeskRunInstance(int $id): string
{
    $db = getDB();
    $plesk = new PleskService();
    $done = [];
    for ($guard = 0; $guard < count(HOSTDESK_INSTANCE_STEPS); $guard++) {
        $sub = $db->fetch("SELECT * FROM hostdesk_subscriptions WHERE id = ?", [$id]);
        if (!$sub || !in_array($sub['provision_status'], ['pending', 'waiting_dns'], true)) {
            break;
        }
        $step = $sub['provision_step'] ?: 'subscription';
        try {
            $result = match ($step) {
                'subscription' => hostdeskInstanceStepSubscription($sub, $plesk),
                'database'     => hostdeskInstanceStepDatabase($sub, $plesk),
                'files'        => hostdeskInstanceStepFiles($sub, $plesk),
                'dns'          => hostdeskInstanceStepDns($sub, $plesk),
                'ssl'          => hostdeskInstanceStepSsl($sub, $plesk),
                'access'       => hostdeskInstanceStepAccess($sub),
                default        => throw new HostdeskInstanceError("Unbekannter Schritt „{$step}“", true),
            };
        } catch (HostdeskInstanceError $e) {
            return implode(', ', array_merge($done, [hostdeskInstanceFail($sub, $step, $e->getMessage(), $e->permanent)]));
        } catch (Throwable $e) {
            return implode(', ', array_merge($done, [hostdeskInstanceFail($sub, $step, get_class($e) . ': ' . $e->getMessage(), false)]));
        }

        if ($result === 'wait') {
            $done[] = 'wartet auf DNS';
            break;
        }
        $index = array_search($step, HOSTDESK_INSTANCE_STEPS, true);
        $next  = HOSTDESK_INSTANCE_STEPS[$index + 1] ?? null;
        $db->execute("UPDATE hostdesk_subscriptions SET provision_step = ?, provision_status = ?, provision_attempts = 0, provision_error = NULL,
                      provision_next_at = NOW() WHERE id = ?", [$next ?? 'access', $next ? 'pending' : 'done', $id]);
        $done[] = hostdeskInstanceStepLabel($step) . ' ok';
        if (!$next) {
            break;
        }
    }
    return $done ? implode(', ', $done) : 'nichts zu tun';
}

/** Fehler eines Schritts: später erneut versuchen oder, nach dem letzten Versuch, auf „Fehler“ stellen und mich benachrichtigen */
function hostdeskInstanceFail(array $sub, string $step, string $error, bool $permanent): string
{
    $db = getDB();
    $attempts = (int) $sub['provision_attempts'] + 1;
    error_log("[HostDesk] Bereitstellung #{$sub['id']} {$step}, Versuch {$attempts}: {$error}");
    if (!$permanent && $attempts < HOSTDESK_INSTANCE_MAX_ATTEMPTS) {
        $wait = HOSTDESK_INSTANCE_RETRY_MINUTES[$attempts - 1] ?? 60;
        $db->execute("UPDATE hostdesk_subscriptions SET provision_attempts = ?, provision_error = ?, provision_status = 'pending',
                      provision_next_at = DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE id = ?", [$attempts, mb_substr($error, 0, 2000), $wait, $sub['id']]);
        return hostdeskInstanceStepLabel($step) . " fehlgeschlagen (Versuch {$attempts}), nächster in {$wait} min: {$error}";
    }
    $db->execute("UPDATE hostdesk_subscriptions SET provision_attempts = ?, provision_error = ?, provision_status = 'failed', provision_next_at = NULL
                  WHERE id = ?", [$attempts, mb_substr($error, 0, 2000), $sub['id']]);
    hostdeskNotifyAdmin('HostDesk-Bereitstellung fehlgeschlagen: ' . $sub['domain'], 'HostDesk-Bereitstellung fehlgeschlagen',
        ['Domain' => $sub['domain'], 'Kunde' => $sub['name'], 'Schritt' => hostdeskInstanceStepLabel($step), 'Fehler' => $error,
         'Versuche' => (string) $attempts, 'Abo' => '#' . $sub['id']],
        'Unter Admin → Lizenzen → HostDesk lässt sich der Schritt erneut starten, wenn die Ursache behoben ist. Alternativ die Instanz von Hand '
        . 'fertig einrichten und „Zugang eintragen“ nutzen.');
    return hostdeskInstanceStepLabel($step) . ' endgültig fehlgeschlagen: ' . $error;
}

final class HostdeskInstanceError extends RuntimeException
{
    public function __construct(string $message, public readonly bool $permanent = false)
    {
        parent::__construct($message);
    }
}

// ── Schritte ──────────────────────────────────────────────────────────────────

function hostdeskInstanceStepSubscription(array $sub, PleskService $plesk): string
{
    if (!empty($sub['plesk_domain_id'])) {
        return 'ok';
    }
    $existing = $plesk->findDomain($sub['domain']);
    if ($existing) {
        throw new HostdeskInstanceError('Die Domain ' . $sub['domain'] . ' gibt es in Plesk schon (ID ' . $existing['id'] . '). '
            . 'Bitte prüfen: alte Instanz, Tippfehler oder Webspace des Kunden.', true);
    }
    $ftpLogin    = 'hd' . (int) $sub['id'] . '_' . hostdeskInstanceRandom(5, 'abcdefghjkmnpqrstuvwxyz23456789');
    $ftpPassword = $plesk->generatePassword();
    $created = $plesk->createSubscription([
        'domain' => $sub['domain'], 'plan_name' => HOSTDESK_PLESK_PLAN, 'ftp_login' => $ftpLogin, 'ftp_password' => $ftpPassword,
    ]);
    if (empty($created['success']) || empty($created['subscription_id'])) {
        throw new HostdeskInstanceError('Plesk: ' . ($created['error'] ?? 'keine ID zurückbekommen'));
    }
    $secrets = hostdeskInstanceSecrets($sub);
    $secrets['ftp_login'] = $ftpLogin;
    $secrets['ftp_password'] = $ftpPassword;
    getDB()->execute("UPDATE hostdesk_subscriptions SET plesk_domain_id = ?, provision_secrets = ? WHERE id = ?",
        [(int) $created['subscription_id'], hostdeskInstanceSeal($secrets), $sub['id']]);
    return 'ok';
}

function hostdeskInstanceStepDatabase(array $sub, PleskService $plesk): string
{
    $secrets = hostdeskInstanceSecrets($sub);
    if (!empty($secrets['db_user_id'])) {
        return 'ok';
    }
    $db = getDB();
    if (empty($secrets['db_id'])) {
        $server = $plesk->mysqlServer();
        if (empty($server['success'])) {
            throw new HostdeskInstanceError('Plesk: ' . ($server['error'] ?? 'Datenbankserver unbekannt'));
        }
        $name = 'hd' . (int) $sub['id'] . '_' . hostdeskInstanceRandom(5, 'abcdefghjkmnpqrstuvwxyz23456789');
        $created = $plesk->createDatabase((int) $sub['plesk_domain_id'], $name, $server['id']);
        if (empty($created['success']) || empty($created['id'])) {
            throw new HostdeskInstanceError('Plesk-Datenbank: ' . ($created['error'] ?? 'keine ID zurückbekommen'));
        }
        // Plesk meldet den Datenbankserver als „localhost“, wenn er auf derselben Maschine läuft: so trägt ihn auch der Kunde ein
        $secrets['db_id'] = $created['id'];
        $db->execute("UPDATE hostdesk_subscriptions SET db_name = ?, db_host = ?, provision_secrets = ? WHERE id = ?",
            [$name, $server['host'] . ((int) $server['port'] !== 3306 ? ':' . $server['port'] : ''), hostdeskInstanceSeal($secrets), $sub['id']]);
        $sub['db_name'] = $name;
    }
    $login = mb_substr($sub['db_name'], 0, 26) . '_u';
    $password = hostdeskInstanceRandom(24, 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789');
    $user = $plesk->createDatabaseUser((int) $secrets['db_id'], $login, $password);
    if (empty($user['success'])) {
        throw new HostdeskInstanceError('Plesk-Datenbankbenutzer: ' . ($user['error'] ?? 'unbekannter Fehler'));
    }
    $secrets['db_user_id'] = $user['id'] ?: 1;
    $secrets['db_password'] = $password;
    $db->execute("UPDATE hostdesk_subscriptions SET db_user = ?, provision_secrets = ? WHERE id = ?", [$login, hostdeskInstanceSeal($secrets), $sub['id']]);
    return 'ok';
}

function hostdeskInstanceStepFiles(array $sub, PleskService $plesk): string
{
    $secrets = hostdeskInstanceSecrets($sub);
    if (empty($secrets['ftp_login']) || empty($secrets['ftp_password'])) {
        throw new HostdeskInstanceError('FTP-Zugang des Plesk-Abos fehlt (Schritt „Plesk-Abo anlegen“ wiederholen).', true);
    }
    $release = hostdeskInstanceRelease();
    if (!$release) {
        throw new HostdeskInstanceError('Kein HostDesk-Release als .zip vorhanden (Admin → Lizenz-Releases).');
    }
    $ip = $plesk->serverIp();
    if (!$ip) {
        throw new HostdeskInstanceError('IP-Adresse des Plesk-Servers unbekannt.', true);
    }

    $ftp = @ftp_ssl_connect($plesk->serverHost(), 21, 30);
    if (!$ftp) {
        throw new HostdeskInstanceError('FTPS-Verbindung zu ' . $plesk->serverHost() . ' nicht möglich.');
    }
    try {
        if (!@ftp_login($ftp, $secrets['ftp_login'], $secrets['ftp_password'])) {
            throw new HostdeskInstanceError('FTP-Anmeldung als ' . $secrets['ftp_login'] . ' abgelehnt.');
        }
        ftp_pasv($ftp, true);

        // Schon entpackt (ein früherer Versuch kam durch, nur die Antwort ging verloren)? Dann nicht noch einmal:
        // die .htaccess von HostDesk leitet ab dann alles nach public/ um, das Einmal-Skript wäre nicht mehr erreichbar.
        if (ftp_size($ftp, 'httpdocs/artisan') < 0) {
            $token   = bin2hex(random_bytes(16));
            $script  = 'hd-unpack-' . $token . '.php';
            $zipName = 'hd-release-' . $token . '.zip';
            if (!@ftp_put($ftp, 'httpdocs/' . $zipName, $release['path'], FTP_BINARY)) {
                throw new HostdeskInstanceError('Hochladen des Pakets ' . $release['file_name'] . ' fehlgeschlagen.');
            }
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, hostdeskUnpackScript($token, $zipName));
            rewind($stream);
            $put = @ftp_fput($ftp, 'httpdocs/' . $script, $stream, FTP_BINARY);
            fclose($stream);
            if (!$put) {
                @ftp_delete($ftp, 'httpdocs/' . $zipName);
                throw new HostdeskInstanceError('Hochladen des Entpack-Skripts fehlgeschlagen.');
            }
            $answer = hostdeskInstanceHttp($sub['domain'], $ip, '/' . $script . '?t=' . $token);
            if (empty($answer['ok'])) {
                @ftp_delete($ftp, 'httpdocs/' . $script);
                @ftp_delete($ftp, 'httpdocs/' . $zipName);
                throw new HostdeskInstanceError('Entpacken auf dem Server: ' . ($answer['error'] ?? 'keine gültige Antwort'), !empty($answer['permanent']));
            }
        }

        $code = preg_match('/^[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', (string) $sub['install_code']) ? $sub['install_code'] : hostdeskInstanceInstallCode();
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $code . "\n");
        rewind($stream);
        $put = @ftp_fput($ftp, 'httpdocs/storage/app/install-code.txt', $stream, FTP_BINARY);
        fclose($stream);
        if (!$put) {
            throw new HostdeskInstanceError('Installationscode konnte nicht nach storage/app/install-code.txt geschrieben werden.');
        }
    } finally {
        @ftp_close($ftp);
    }

    getDB()->execute("UPDATE hostdesk_subscriptions SET install_code = ?, instance_url = ? WHERE id = ?",
        [$code, 'https://' . $sub['domain'], $sub['id']]);
    return 'ok';
}

function hostdeskInstanceStepDns(array $sub, PleskService $plesk): string
{
    $ip = $plesk->serverIp();
    if (hostdeskInstanceDnsPointsTo($sub['domain'], (string) $ip)) {
        return 'ok';
    }
    $db = getDB();
    if (empty($sub['dns_mail_sent_at'])) {
        if (!hostdeskSendCustomerMail($sub, hostdeskDnsMail($sub, (string) $ip), 'hostdesk_dns')) {
            throw new HostdeskInstanceError('DNS-Anleitung an ' . $sub['email'] . ' konnte nicht gesendet werden.');
        }
        $db->execute("UPDATE hostdesk_subscriptions SET dns_mail_sent_at = NOW() WHERE id = ?", [$sub['id']]);
    }
    $db->execute("UPDATE hostdesk_subscriptions SET provision_status = 'waiting_dns', provision_error = NULL,
                  provision_next_at = DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE id = ?", [HOSTDESK_INSTANCE_DNS_MINUTES, $sub['id']]);
    return 'wait';
}

function hostdeskInstanceStepSsl(array $sub, PleskService $plesk): string
{
    $result = $plesk->cli('extension', ['--exec', 'letsencrypt', 'cli.php', '-d', $sub['domain'], '-m', defined('ADMIN_EMAIL') ? ADMIN_EMAIL : SITE_EMAIL]);
    if (empty($result['success'])) {
        throw new HostdeskInstanceError("Let's Encrypt: " . ($result['error'] ?? 'unbekannter Fehler'));
    }
    return 'ok';
}

function hostdeskInstanceStepAccess(array $sub): string
{
    $secrets = hostdeskInstanceSecrets($sub);
    $mailSub = $sub + ['db' => [
        'host' => $sub['db_host'] ?: 'localhost', 'name' => $sub['db_name'], 'user' => $sub['db_user'], 'password' => $secrets['db_password'] ?? null,
    ]];
    if (empty($sub['access_sent_at'])) {
        if (!hostdeskSendCustomerMail($sub, hostdeskAccessMail($mailSub), 'hostdesk_access')) {
            throw new HostdeskInstanceError('Zugangs-Mail an ' . $sub['email'] . ' konnte nicht gesendet werden.');
        }
    }
    // Ab hier braucht niemand mehr die Passwörter: FTP nutzt nur dieser Ablauf, die Datenbankdaten stehen in der Mail
    getDB()->execute("UPDATE hostdesk_subscriptions SET access_sent_at = COALESCE(access_sent_at, NOW()), provisioned_at = COALESCE(provisioned_at, NOW()),
                      provision_secrets = NULL WHERE id = ?", [$sub['id']]);
    hostdeskNotifyAdmin('HostDesk bereitgestellt, Cronjob anlegen: ' . $sub['domain'], 'HostDesk-Instanz bereitgestellt',
        ['Domain' => $sub['domain'], 'Kunde' => $sub['name'], 'Adresse' => 'https://' . $sub['domain'], 'Plesk-Abo' => '#' . $sub['plesk_domain_id'],
         'Abo' => '#' . $sub['id']],
        hostdeskCronHint($sub['domain']) . ' Danach im Admin „Cronjob eingerichtet“ anklicken.');
    return 'ok';
}

/** Was ich in Plesk von Hand anlegen muss: der Zeitplan, ohne den HostDesk nichts im Hintergrund erledigt */
function hostdeskCronHint(string $domain): string
{
    return 'Bitte in Plesk unter Websites & Domains → ' . $domain . ' → Geplante Aufgaben eine Aufgabe „PHP-Skript ausführen“ anlegen: '
        . 'Skript httpdocs/artisan, Argument schedule:run, PHP 8.3, jede Minute (* * * * *).';
}

// ── Bausteine ─────────────────────────────────────────────────────────────────

/** Zeigt die Domain (A-Eintrag) auf den Plesk-Server? */
function hostdeskInstanceDnsPointsTo(string $domain, string $ip): bool
{
    if ($ip === '') {
        return false;
    }
    $ips = @gethostbynamel($domain);
    return is_array($ips) && in_array($ip, $ips, true);
}

/**
 * Aufruf der neuen Seite direkt beim Plesk-Server, bevor die Domain dorthin zeigt (Host-Kopf = Domain, Verbindung zur IP).
 * Ohne SSL: das Zertifikat kommt erst nach der DNS-Umstellung.
 */
function hostdeskInstanceHttp(string $domain, string $ip, string $path): array
{
    $ch = curl_init('http://' . $domain . $path);
    curl_setopt_array($ch, [
        CURLOPT_RESOLVE => [$domain . ':80:' . $ip], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 600,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROXY => '', CURLOPT_NOPROXY => '*',
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        return ['ok' => false, 'error' => 'HTTP: ' . $err];
    }
    $data = json_decode((string) $body, true);
    if (!is_array($data)) {
        return ['ok' => false, 'error' => "HTTP $code, Antwort: " . mb_substr(strip_tags((string) $body), 0, 200)];
    }
    return $data;
}

/**
 * Einmal-Skript, das auf dem Plesk-Server neben dem hochgeladenen Paket liegt. Es prüft PHP, entpackt das Paket
 * (Ordner „hostdesk/“ im Zip) direkt nach httpdocs, entfernt die Plesk-Standardseite und löscht Paket und sich selbst.
 */
function hostdeskUnpackScript(string $token, string $zipName): string
{
    $t = var_export($token, true);
    $z = var_export($zipName, true);
    return <<<PHP
<?php
// Von dohmeyer-systems.de für die HostDesk-Bereitstellung hochgeladen; löscht sich nach einem Aufruf selbst.
header('Content-Type: application/json');
if (!hash_equals($t, (string) (\$_GET['t'] ?? ''))) { http_response_code(403); echo '{"ok":false,"error":"Token"}'; exit; }
\$dir = __DIR__;
\$zipFile = \$dir . '/' . $z;
\$cleanup = function () use (\$zipFile) { @unlink(\$zipFile); @unlink(__FILE__); };
\$fail = function (string \$msg, bool \$permanent = false) use (\$cleanup) {
    \$cleanup(); echo json_encode(['ok' => false, 'error' => \$msg, 'permanent' => \$permanent]); exit;
};
\$rm = function (string \$path) use (&\$rm) {
    if (is_dir(\$path) && !is_link(\$path)) { foreach (array_diff(scandir(\$path), ['.', '..']) as \$e) { \$rm(\$path . '/' . \$e); } return @rmdir(\$path); }
    return !file_exists(\$path) || @unlink(\$path);
};
if (PHP_VERSION_ID < 80300) { \$fail('PHP ' . PHP_VERSION . ' ist zu alt, HostDesk braucht 8.3 (Servicepaket in Plesk prüfen).', true); }
foreach (['zip', 'pdo_mysql', 'mbstring', 'openssl', 'curl', 'fileinfo', 'dom', 'tokenizer', 'ctype', 'xml'] as \$ext) {
    if (!extension_loaded(\$ext)) { \$fail('PHP-Erweiterung ' . \$ext . ' fehlt.', true); }
}
@set_time_limit(600);
\$tmp = \$dir . '/.hd-unpack';
\$rm(\$tmp);
\$zip = new ZipArchive();
if (\$zip->open(\$zipFile) !== true || !\$zip->extractTo(\$tmp)) { \$fail('Paket ließ sich nicht entpacken.'); }
\$zip->close();
\$src = is_dir(\$tmp . '/hostdesk') ? \$tmp . '/hostdesk' : \$tmp;
if (!is_file(\$src . '/artisan')) { \$rm(\$tmp); \$fail('Im Paket fehlt artisan: kein HostDesk-Release?', true); }
foreach (['index.html', 'favicon.ico', 'css', 'img'] as \$default) { \$rm(\$dir . '/' . \$default); }
foreach (array_diff(scandir(\$src), ['.', '..']) as \$entry) {
    \$rm(\$dir . '/' . \$entry);
    if (!@rename(\$src . '/' . \$entry, \$dir . '/' . \$entry)) { \$fail('Verschieben von ' . \$entry . ' fehlgeschlagen.'); }
}
\$rm(\$tmp);
@mkdir(\$dir . '/storage/app', 0775, true);
\$cleanup();
echo json_encode(['ok' => true, 'php' => PHP_VERSION]);
PHP;
}

/** Installationscode im Format von HostDesk (12 Zeichen ohne 0/O und 1/I/L, in Vierergruppen) */
function hostdeskInstanceInstallCode(): string
{
    return implode('-', str_split(hostdeskInstanceRandom(12, 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'), 4));
}

function hostdeskInstanceRandom(int $length, string $alphabet): string
{
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $out;
}

/** Zwischengespeicherte Zugangsdaten (FTP, Datenbank) des Abos, entschlüsselt */
function hostdeskInstanceSecrets(array $sub): array
{
    $sealed = (string) ($sub['provision_secrets'] ?? '');
    if ($sealed === '') {
        return [];
    }
    $raw = base64_decode($sealed, true);
    if ($raw === false || strlen($raw) < 29) {
        return [];
    }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', hostdeskInstanceKey(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? [] : (json_decode($plain, true) ?: []);
}

function hostdeskInstanceSeal(array $secrets): string
{
    $iv = random_bytes(12);
    $cipher = openssl_encrypt(json_encode($secrets), 'aes-256-gcm', hostdeskInstanceKey(), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $cipher);
}

/** Schlüssel aus einem Geheimnis der Konfiguration; die Datenbank allein reicht so nicht, um die Passwörter zu lesen */
function hostdeskInstanceKey(): string
{
    $secret = (defined('PAYMENT_LINK_SECRET') && PAYMENT_LINK_SECRET !== '') ? PAYMENT_LINK_SECRET
        : ((defined('SESSION_SECRET') && SESSION_SECRET !== '') ? SESSION_SECRET : DB_PASS . '|' . DB_NAME);
    return hash('sha256', 'hostdesk-provision|' . $secret, true);
}

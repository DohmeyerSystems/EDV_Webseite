<?php
/**
 * Tests zu den Sicherheitskorrekturen der OWASP-Prüfung (Etappe 1 bis 3).
 *
 *   php tests/security/run.php
 *       Ohne Datenbank: Sprach-Cookie, Checkout-Regeln, jsAttr, Backup-ID, Upload-Allowlist, Modal-Escaping,
 *       Verschlüsselung (secret-box), Ersatzcodes, Mail-Links, Protokoll-IP, keine fremden Skripte im Admin.
 *
 *   SECURITY_TEST_DB=1 MYSQL_HOST=127.0.0.1 MYSQL_PORT=3399 MYSQL_DATABASE=edv_security_test MYSQL_USER=… MYSQL_PASSWORD=… php tests/security/run.php
 *       Zusätzlich gegen eine leere Testdatenbank (Name muss auf _test enden; Tabellen werden angelegt und geleert):
 *       Begrenzung der Anmeldung und des 2FA-Codes, E-Mail-Wechsel mit Bestätigung, Unterzahlung einer Bestellung,
 *       Abmelden nach Passwortwechsel, Rolle aus der Datenbank, Projektmanager nur für zugewiesene Aufträge,
 *       verschlüsselte 2FA-Schlüssel und Panel-Passwörter.
 *       Nie gegen eine Datenbank mit echten Daten.
 */

foreach (['MYSQL_HOST', 'MYSQL_PORT', 'MYSQL_DATABASE', 'MYSQL_USER', 'MYSQL_PASSWORD'] as $k) {
    if (getenv($k) !== false) $_ENV[$k] = getenv($k);
}
$withDb = getenv('SECURITY_TEST_DB') === '1';
if ($withDb && !preg_match('/_test$/', $_ENV['MYSQL_DATABASE'] ?? '')) {
    fwrite(STDERR, "MYSQL_DATABASE muss auf _test enden.\n");
    exit(2);
}

session_save_path(sys_get_temp_dir());
ini_set('session.use_cookies', '0');
ob_start(); // Ausgabe puffern: session_regenerate_id() in login() verlangt, dass noch nichts gesendet ist
session_start();
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
$_SERVER['HTTP_HOST'] = 'dohmeyer-systems.de';
chdir(__DIR__ . '/../..');
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/language.php';
require_once 'includes/payment-handlers.php';
require_once 'includes/PterodactylService.php';
require_once 'includes/upload-guard.php';
require_once 'includes/email-change.php';
require_once 'includes/auth-throttle.php';
require_once 'includes/secret-box.php';
require_once 'includes/SecurityLogger.php';
require_once 'includes/ProjectManager.php';
require_once 'includes/TwoFactorAuthExtended.php';

$failures = 0;
$passed   = 0;
function check(string $name, bool $condition, string $detail = ''): void
{
    global $failures, $passed;
    if ($condition) { $passed++; echo "  ✓ $name\n"; }
    else { $failures++; echo "  ✗ $name" . ($detail !== '' ? " – $detail" : '') . "\n"; }
}

echo "Sprach-Cookie (Include beliebiger Dateien)\n";
$sentinelDir = sys_get_temp_dir() . '/edv-lfi-' . bin2hex(random_bytes(4));
mkdir($sentinelDir);
file_put_contents("$sentinelDir/x.php", "<?php \$GLOBALS['lfiRan'] = true; return [];");
$rel = str_repeat('../', substr_count(realpath('lang'), '/')) . ltrim($sentinelDir, '/') . '/x';
check('Pfad zur Testdatei wäre erreichbar', is_file(realpath('lang') . "/$rel.php"));
foreach (["$rel", '../scripts/run-project-management-migration', 'de/../en', 'DE', '', 'fr'] as $value) {
    $GLOBALS['lfiRan'] = false;
    unset($_SESSION['language'], $_GET['lang']);
    $_COOKIE['language'] = $value;
    initLanguage();
    check("Cookie \"" . substr($value, 0, 40) . "\" → de, nichts eingebunden", getCurrentLanguage() === 'de' && !$GLOBALS['lfiRan']);
}
$_SESSION['language'] = $rel;
initLanguage();
check('auch ein manipulierter Sitzungswert fällt auf de zurück', getCurrentLanguage() === 'de' && !$GLOBALS['lfiRan']);
unset($_SESSION['language']);
$_COOKIE['language'] = 'en';
initLanguage();
check('en bleibt en', getCurrentLanguage() === 'en' && t('login.error_too_many') !== 'login.error_too_many');
unlink("$sentinelDir/x.php");
rmdir($sentinelDir);

echo "Checkout einer Bestellung\n";
$quote = ['order_id' => 'QUOTE_1', 'user_id' => 'USER_a', 'status' => 'payment_pending', 'total_amount' => 500, 'quoted_amount' => 4000];
check('Betrag ist der Angebotspreis, nicht das Budget', orderPayAmount($quote) === 4000.0);
check('ohne Angebotspreis der Bestellbetrag', orderPayAmount(['total_amount' => '89.90']) === 89.9);
check('Besitzer darf zahlen', orderCheckoutError($quote, 'USER_a') === null);
check('fremdes Konto: „nicht gefunden“', orderCheckoutError($quote, 'USER_b') === 'Bestellung nicht gefunden.');
check('ohne Anmeldung: „nicht gefunden“', orderCheckoutError($quote, null) === 'Bestellung nicht gefunden.');
check('Gast-Bestellung ohne Konto: nicht zahlbar', orderCheckoutError(['user_id' => null] + $quote, 'USER_a') !== null);
check('unbekannte Bestellung', orderCheckoutError(null, 'USER_a') === 'Bestellung nicht gefunden.');
foreach (['quote_requested', 'quote_sent', 'paid', 'completed', 'cancelled'] as $st) {
    check("Status $st: nicht zahlbar", orderCheckoutError(['status' => $st] + $quote, 'USER_a') !== null);
}
check('Betrag 0: nicht zahlbar', orderCheckoutError(['quoted_amount' => null, 'total_amount' => 0] + $quote, 'USER_a') !== null);
check('paymentCheckoutForOrder lehnt angefragte Angebote ab',
    paymentCheckoutForOrder(['status' => 'quote_requested'] + $quote)['success'] === false);

echo "Werte in HTML-Attributen (jsAttr)\n";
$payload = "' autofocus onfocus=alert(1) x=' \"</script><img src=x onerror=alert(2)>&";
$attr = jsAttr(['subject' => $payload]);
check('kein \' " < > im Attributwert', strpbrk($attr, "'\"<>") === false, $attr);
check('Rückweg ergibt denselben Wert', json_decode(html_entity_decode($attr, ENT_QUOTES), true)['subject'] === $payload);
check('kaputtes UTF-8 bricht nicht ab', jsAttr("a\xB1b") !== '');
foreach (['pages/admin/tickets.php', 'pages/admin/discord-bots.php', 'pages/admin/banners.php', 'pages/admin/projects.php', 'pages/pm/projects.php'] as $f) {
    check("$f: kein bloßes json_encode in onclick='…'", !preg_match("/on\\w+='[^']*json_encode\\(/", file_get_contents($f)));
}

echo "Modale Dialoge (assets/js/custom-modals.js)\n";
$js = file_get_contents('assets/js/custom-modals.js');
check('Meldung wird escaped', strpos($js, 'customModalMessage(message)') !== false && strpos($js, '${message}') === false);
check('Titel wird escaped', strpos($js, '${customModalEscape(title)}') !== false);

echo "Backup-ID (Pterodactyl)\n";
check('UUID ist gültig', PterodactylService::isBackupUuid('3f2a9c1e-7b4d-4e8a-9c2f-1a2b3c4d5e6f'));
foreach (['../../abcd1234/files/download?file=/.env&x=', '3f2a9c1e-7b4d-4e8a-9c2f-1a2b3c4d5e6f/../x', '', '3f2a9c1e7b4d4e8a9c2f1a2b3c4d5e6f'] as $bad) {
    check('abgelehnt: "' . $bad . '"', !PterodactylService::isBackupUuid($bad));
}

echo "Uploads\n";
foreach (['shell.php', 'x.phar', 'x.php5', 'x.pht', 'x.phtml', '.htaccess', 'x.shtml', 'x.html', 'noext', 'x.png.php'] as $name) {
    check("Projektdatei abgelehnt: $name", uploadExtension($name, UPLOAD_PROJECT_EXTENSIONS) === null);
}
foreach (['x.svg', 'x.html', 'x.php'] as $name) {
    check("Nachrichtenanhang abgelehnt: $name", uploadExtension($name, UPLOAD_MESSAGE_EXTENSIONS) === null);
}
check('erlaubt: Bericht.PDF → pdf', uploadExtension('Bericht.PDF', UPLOAD_PROJECT_EXTENSIONS) === 'pdf');
check('erlaubt: x.php.png → png', uploadExtension('x.php.png', UPLOAD_MESSAGE_EXTENSIONS) === 'png');
$n = uploadStoredName('attachment', 'png');
check('Dateiname zufällig, ohne Originalname', preg_match('/^attachment_[0-9a-f]{32}\.png$/', $n) === 1 && $n !== uploadStoredName('attachment', 'png'));
$cd = uploadContentDisposition("a\"b\r\nc ü.pdf");
check('Content-Disposition ohne Anführungszeichen und Umbrüche', substr_count($cd, '"') === 2 && strpbrk($cd, "\r\n") === false, $cd);
check('uploads/.htaccess sperrt alles', trim(preg_replace('/^#.*$/m', '', file_get_contents('uploads/.htaccess'))) === 'Require all denied');
foreach (['api/send-message.php', 'api/upload-project-file.php'] as $f) {
    $src = file_get_contents($f);
    check("$f: kein MIME aus der Anfrage, Name über uploadStoredName", strpos($src, "['type']") === false && strpos($src, 'uploadStoredName(') !== false
        && !preg_match('/\$filename = uniqid/', $src));
}

echo "Toter Zugang über die API\n";
$router = file_get_contents('api/router.php');
check('POST /api/orders (Betrag vom Client) entfernt', strpos($router, 'createOrderRecord') === false && !function_exists('createOrderRecord'));

echo "Toter Code, TLS, PHPMailer (Etappe 3)\n";
$dead = array_filter(['api/webhook/order-created.php', 'api/download.php', 'api/download-plugin.php', 'api/order.php',
    'api/invoice.php', 'api/invoice-pdf.php', 'api/invoice-html.php'], 'file_exists');
check('ungeschützte bzw. tote Skripte entfernt', $dead === [], implode(', ', $dead));
$index = file_get_contents('index.php');
check('keine Routen mehr auf entfernte Skripte', strpos($index, "api/download.php") === false && strpos($index, "api/invoice-pdf.php") === false && strpos($index, "api/order.php") === false);
check('verwaiste SMTP-Seite (Passwort im Klartext, SMTP-Protokoll im Browser) entfernt', !file_exists('pages/admin/email-settings.php') && !file_exists('includes/admin-nav.php'));
check('Kundenbereich verlinkt kein Demo-Plugin mehr', strpos(file_get_contents('pages/dashboard/orders.php'), 'download-plugin') === false);
$noVerify = [];
foreach (['includes/PleskService.php', 'api/discord-bot-upload.php'] as $f) {
    if (preg_match('/CURLOPT_SSL_VERIFY(PEER|HOST)\s*(=>|,)\s*(false|0)\b/', file_get_contents($f))) $noVerify[] = $f;
}
check('Plesk und Wings: TLS-Prüfung nicht fest abgeschaltet', $noVerify === [], implode(', ', $noVerify));
check('TLS-Prüfung standardmäßig an', PLESK_VERIFY_TLS === true && PTERODACTYL_WINGS_VERIFY_TLS === true);
require_once 'includes/PHPMailer/PHPMailer.php';
check('PHPMailer ≥ 7.4 (Lücken bis 7.3.0 behoben)', version_compare(PHPMailer\PHPMailer\PHPMailer::VERSION, '7.4.0', '>='), PHPMailer\PHPMailer\PHPMailer::VERSION);
check('/api/auth/login und /api/auth/register entfernt', strpos($router, "case 'auth/login'") === false && strpos($router, "case 'auth/register'") === false);
check('Ticket-Referenz nur mit E-Mail', strpos($router, 'ticket_ref = UPPER(?) AND LOWER(email) = LOWER(?)') !== false);
check('Standard-Projektmanager nicht mehr im SQL', strpos(file_get_contents('database/project-management-system.sql'), "VALUES\n    ('pm-001'") === false);

echo "Verschlüsselung in der Datenbank (secret-box)\n";
$_ENV['DATA_ENCRYPTION_KEY'] = '';
check('ohne Schlüssel bleibt der Klartext', secretSeal('geheim') === 'geheim');
$keyA = str_repeat('a1', 32);
$_ENV['DATA_ENCRYPTION_KEY'] = $keyA;
$sealed = secretSeal('Pa$$wört-123');
check('mit Schlüssel verschlüsselt (enc:v1:)', str_starts_with((string) $sealed, 'enc:v1:') && strpos($sealed, 'Pa$$') === false);
check('zweimal verschlüsselt ergibt verschiedene Werte (zufälliger IV)', $sealed !== secretSeal('Pa$$wört-123'));
check('Entschlüsseln ergibt den Klartext', secretOpen($sealed) === 'Pa$$wört-123');
check('alter Klartextwert wird unverändert gelesen', secretOpen('altes-passwort') === 'altes-passwort');
check('bereits verschlüsselt wird nicht doppelt verschlüsselt', secretSeal($sealed) === $sealed);
check('leer und null bleiben', secretSeal('') === '' && secretSeal(null) === null);
$tampered = substr($sealed, 0, -2) . (substr($sealed, -2) === 'AA' ? 'BB' : 'AA');
check('veränderter Wert lässt sich nicht öffnen', secretOpen($tampered) === '');
$_ENV['DATA_ENCRYPTION_KEY'] = str_repeat('b2', 32);
check('anderer Schlüssel öffnet nicht', secretOpen($sealed) === '');
$_ENV['DATA_ENCRYPTION_KEY'] = 'zu-kurz';
check('ungültiger Schlüssel: Klartext statt Fehler', secretSeal('x') === 'x');
$_ENV['DATA_ENCRYPTION_KEY'] = $keyA;

echo "Ersatzcodes der 2FA\n";
$h = backupCodeHash('ab12cd34');
check('gespeichert als bcrypt, nicht im Klartext', str_starts_with($h, 'b:') && stripos($h, 'AB12CD34') === false);
check('passt (Groß/klein egal)', backupCodeMatches('AB12CD34', $h) && backupCodeMatches(' ab12cd34 ', $h));
check('anderer Code passt nicht', !backupCodeMatches('AB12CD35', $h));
check('alter Klartext: "123456" trifft "00123456" nicht', !backupCodeMatches('123456', '00123456') && backupCodeMatches('00123456', '00123456'));
check('leere Eingabe passt nie', !backupCodeMatches('', $h) && !backupCodeMatches('', ''));

echo "Mail-Links und Protokoll\n";
check('EmailService baut keine Links aus dem Host-Header', strpos(file_get_contents('includes/EmailService.php'), 'HTTP_HOST') === false);
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.99';
$_SERVER['HTTP_CLIENT_IP'] = '198.51.100.98';
$ipMethod = new ReflectionMethod(SecurityLogger::class, 'getClientIP');
$ipMethod->setAccessible(true);
check('Sicherheitsprotokoll nimmt REMOTE_ADDR, nicht X-Forwarded-For', $ipMethod->invoke(new SecurityLogger(null)) === '203.0.113.7');
unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CLIENT_IP']);

echo "Fremde Skripte und Header\n";
$cdn = [];
foreach (array_merge(glob('pages/admin/*.php'), glob('pages/pm/*.php'), glob('templates/*.php')) as $f) {
    if (preg_match('#<script[^>]+src="https?://(cdn\.tailwindcss\.com|cdn\.jsdelivr\.net|unpkg\.com)#', file_get_contents($f))) $cdn[] = $f;
}
check('Admin und Projektverwaltung laden Tailwind/Chart.js lokal', $cdn === [], implode(', ', $cdn));
check('lokale Skripte vorhanden', is_file('assets/js/vendor/tailwindcss-play-3.4.17.js') && is_file('assets/js/vendor/chart-4.6.4.umd.min.js'));
$cfg = file_get_contents('config/config.php');
check('Header: frame-ancestors, nosniff, HSTS', strpos($cfg, "frame-ancestors 'self'") !== false && strpos($cfg, 'nosniff') !== false && strpos($cfg, 'Strict-Transport-Security') !== false);
check('Gast-Tickets: Limit je IP und Turnstile', isset(AUTH_THROTTLE_LIMITS['ticket_create_ip']) && strpos($router, "verifyTurnstile((string) (\$src['cf-turnstile-response']") !== false);
check('höchstens 5 Anhänge je Ticket', TICKET_MAX_ATTACHMENTS === 5 && substr_count($router, 'array_slice($normalized, 0, TICKET_MAX_ATTACHMENTS)') === 2);

echo "Kundenart (customer-type.php)\n";
check('Privatperson braucht nichts weiter', customerTypeInput(['customer_type' => 'private', 'company' => 'X GmbH'])['errors'] === []
    && customerTypeInput(['customer_type' => 'private', 'company' => 'X GmbH'])['company'] === '');
check('ohne Auswahl: Pflicht ein Fehler, optional keiner', isset(customerTypeInput([])['errors']['customer_type']) && customerTypeInput([], false)['errors'] === []);
check('unbekannte Art abgelehnt', isset(customerTypeInput(['customer_type' => 'reseller'])['errors']['customer_type']));
$ct = customerTypeInput(['customer_type' => 'business', 'company' => "  A  \n B GmbH ", 'vat_id' => 'at-u12.345.678']);
check('Unternehmen: Firma bereinigt, USt-IdNr. normalisiert', $ct['errors'] === [] && $ct['company'] === 'A B GmbH' && $ct['vat_id'] === 'ATU12345678', json_encode($ct));
check('USt-IdNr. in Haben-Form (höchstens 14 Zeichen)', isset(customerTypeInput(['customer_type' => 'business', 'company' => 'A', 'vat_id' => 'DE1234567890123'])['errors']['vat_id']));
check('Registrierung, Profil und Buchung fragen die Kundenart', strpos(file_get_contents('pages/register.php'), 'customerTypeInput($_POST)') !== false
    && strpos(file_get_contents('pages/dashboard/profile.php'), 'customerTypeSave($uid') !== false
    && strpos(file_get_contents('pages/service-abo.php'), 'customerTypeSave((string) $userId') !== false);

if ($withDb) {
    $db = getDB();
    foreach (['users', 'two_factor_auth', 'security_logs', 'orders', 'customer_info', 'services', 'email_changes', 'auth_throttle', 'email_notifications', 'user_billing_addresses'] as $t) {
        $db->execute("DROP TABLE IF EXISTS `$t`");
    }
    $db->execute("CREATE TABLE users (id VARCHAR(64) PRIMARY KEY, email VARCHAR(255), hashed_password VARCHAR(255), first_name VARCHAR(100), last_name VARCHAR(100),
                  role VARCHAR(32) DEFAULT 'user', email_verified TINYINT(1) DEFAULT 1, haben_contact_id VARCHAR(64) NULL, created_at DATETIME, updated_at DATETIME) COLLATE utf8mb4_general_ci");
    // Wie auf dem Server ohne company/vat_id: die legt customerTypeEnsureColumns selbst an
    $db->execute("CREATE TABLE user_billing_addresses (user_id VARCHAR(64) PRIMARY KEY, street VARCHAR(255), zip VARCHAR(20), city VARCHAR(100), country VARCHAR(2),
                  created_at DATETIME, updated_at DATETIME)");
    $db->execute("CREATE TABLE two_factor_auth (user_id VARCHAR(64) PRIMARY KEY, secret VARCHAR(64), backup_codes TEXT, is_enabled TINYINT(1), updated_at DATETIME)");
    $db->execute("CREATE TABLE security_logs (id INT AUTO_INCREMENT PRIMARY KEY, user_id VARCHAR(64), action VARCHAR(64), ip_address VARCHAR(64), user_agent TEXT, details TEXT, created_at DATETIME)");
    $db->execute("CREATE TABLE services (id INT PRIMARY KEY, name VARCHAR(100))");
    $db->execute("CREATE TABLE orders (id INT AUTO_INCREMENT PRIMARY KEY, order_id VARCHAR(64), user_id VARCHAR(64), service_id INT, project_title VARCHAR(255),
                  total_amount DECIMAL(10,2), quoted_amount DECIMAL(10,2), status VARCHAR(32), payment_status VARCHAR(32), stripe_payment_intent_id VARCHAR(64), updated_at DATETIME)");
    $db->execute("CREATE TABLE customer_info (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, first_name VARCHAR(100), last_name VARCHAR(100), email VARCHAR(255),
                  company VARCHAR(255), street VARCHAR(255), zip VARCHAR(20), city VARCHAR(100), country VARCHAR(100))");
    $hash = password_hash('richtig-geheim', PASSWORD_DEFAULT);
    $db->execute("INSERT INTO users (id, email, hashed_password, first_name, last_name) VALUES ('USER_a', 'anna@example.test', ?, 'Anna', 'A'), ('USER_b', 'bert@example.test', ?, 'Bert', 'B')", [$hash, $hash]);

    echo "Anmeldung: Begrenzung der Fehlversuche (Datenbank)\n";
    for ($i = 0; $i < 10; $i++) login('anna@example.test', 'falsch');
    check('nach 10 Fehlversuchen gesperrt, auch mit richtigem Passwort', login('anna@example.test', 'richtig-geheim') === 'too_many_attempts');
    check('andere Adresse nicht betroffen', login('bert@example.test', 'richtig-geheim') === true);
    $_SESSION = [];
    $db->execute("DELETE FROM auth_throttle");
    check('unbekannte Adresse zählt ebenfalls', login('niemand@example.test', 'x') === false
        && (int) $db->fetch("SELECT COUNT(*) AS n FROM auth_throttle WHERE bucket = 'login_email'")['n'] === 1);
    $db->execute("DELETE FROM auth_throttle");
    login('anna@example.test', 'falsch');
    check('Erfolg löscht die Fehlversuche der Adresse', login('anna@example.test', 'richtig-geheim') === true
        && (int) $db->fetch("SELECT COUNT(*) AS n FROM auth_throttle WHERE bucket = 'login_email'")['n'] === 0);
    $_SESSION = [];

    echo "2FA-Code: Zähler über Sitzungen hinweg\n";
    $db->execute("DELETE FROM auth_throttle");
    $db->execute("INSERT INTO two_factor_auth (user_id, secret, backup_codes, is_enabled) VALUES ('USER_a', 'JBSWY3DPEHPK3PXP', ?, 1)", [json_encode(['00123456', 'ABCD2345'])]);
    $blocked = false;
    for ($round = 0; $round < 4 && !$blocked; $round++) {
        $_SESSION = [];
        check("Runde $round: erster Schritt verlangt 2FA", login('anna@example.test', 'richtig-geheim') === 'require_2fa');
        for ($i = 0; $i < 5; $i++) {
            $r = completeTwoFactorLogin('000000');
            if ($r === 'too_many_attempts') { $blocked = true; break; }
        }
    }
    check('nach 10 falschen Codes gesperrt, trotz neuer Anmeldungen', $blocked && $round <= 3);
    $_SESSION = [];
    login('anna@example.test', 'richtig-geheim');
    check('gesperrt bleibt gesperrt, auch mit gültigem Ersatzcode', completeTwoFactorLogin('ABCD2345') === 'too_many_attempts');
    $db->execute("DELETE FROM auth_throttle");
    $_SESSION = [];
    login('anna@example.test', 'richtig-geheim');
    check('Ersatzcode "123456" trifft "00123456" nicht (strikter Vergleich)', completeTwoFactorLogin('123456') === 'invalid_2fa');
    check('gültiger Ersatzcode meldet an', completeTwoFactorLogin('abcd2345') === true && ($_SESSION['user_id'] ?? '') === 'USER_a');
    $db->execute("DELETE FROM two_factor_auth");
    $_SESSION = [];

    echo "E-Mail-Wechsel mit Bestätigung\n";
    $anna = $db->fetch("SELECT * FROM users WHERE id = 'USER_a'");
    check('falsches Passwort', emailChangeCheck($db, $anna, 'neu@example.test', 'falsch') === 'password');
    check('fremde Adresse (anderes Konto)', emailChangeCheck($db, $anna, 'BERT@example.test', 'richtig-geheim') === 'taken');
    check('gleiche Adresse', emailChangeCheck($db, $anna, 'Anna@example.test', '') === 'same');
    check('neue Adresse mit Passwort erlaubt', emailChangeCheck($db, $anna, 'neu@example.test', 'richtig-geheim') === null);
    $token = emailChangeCreate($db, 'USER_a', 'neu@example.test');
    check('Adresse bleibt bis zur Bestätigung', $db->fetch("SELECT email FROM users WHERE id = 'USER_a'")['email'] === 'anna@example.test');
    check('nur der Hash liegt in der Datenbank', $db->fetch("SELECT token_hash FROM email_changes WHERE user_id = 'USER_a'")['token_hash'] === hash('sha256', $token));
    check('falscher Token', emailChangeConfirm($db, str_repeat('a', 64))['ok'] === false);
    $r = emailChangeConfirm($db, $token);
    check('richtiger Token übernimmt die Adresse', $r['ok'] && $db->fetch("SELECT email FROM users WHERE id = 'USER_a'")['email'] === 'neu@example.test');
    check('Token gilt nur einmal', emailChangeConfirm($db, $token)['ok'] === false);
    $t2 = emailChangeCreate($db, 'USER_a', 'spaeter@example.test');
    $db->execute("UPDATE email_changes SET expires_at = NOW() - INTERVAL 1 MINUTE");
    check('abgelaufener Token', emailChangeConfirm($db, $t2)['ok'] === false);
    $t3 = emailChangeCreate($db, 'USER_a', 'umkaempft@example.test');
    $db->execute("UPDATE users SET email = 'umkaempft@example.test' WHERE id = 'USER_b'");
    check('Adresse inzwischen vergeben: abgelehnt', emailChangeConfirm($db, $t3) === ['ok' => false, 'error' => 'taken']);

    echo "Zahlung: weniger bezahlt als verlangt\n";
    $db->execute("INSERT INTO orders (order_id, user_id, project_title, total_amount, quoted_amount, status) VALUES ('QUOTE_x', 'USER_a', 'Website', 500, 4000, 'payment_pending')");
    $msg = paymentOrderUpdate('QUOTE_x', 'paid', 'pi_test', 500.0);
    $row = $db->fetch("SELECT status, payment_status FROM orders WHERE order_id = 'QUOTE_x'");
    check('500 € statt 4.000 €: nicht als bezahlt gebucht', $row['status'] === 'payment_pending' && $row['payment_status'] === null, $msg);

    echo "Sitzung nach Passwortwechsel und Rollenwechsel\n";
    $db->execute("DELETE FROM auth_throttle");
    $db->execute("UPDATE users SET email = 'bert@example.test', hashed_password = ?, role = 'user' WHERE id = 'USER_b'", [$hash]);
    $_SESSION = [];
    check('Anmeldung setzt die Kennung des Passworts', login('bert@example.test', 'richtig-geheim') === true && !empty($_SESSION['auth_fp']));
    check('Sitzung gilt', isLoggedIn() && authSessionValid(true));
    $db->execute("UPDATE users SET role = 'project_manager' WHERE id = 'USER_b'");
    authSessionValid(true);
    check('neue Rolle gilt sofort, ohne neue Anmeldung', $_SESSION['user_role'] === 'project_manager');
    $db->execute("UPDATE users SET role = 'user' WHERE id = 'USER_b'");
    authSessionValid(true);
    check('Herabstufung gilt sofort', $_SESSION['user_role'] === 'user');
    $other = $_SESSION;                                   // „anderes Gerät“ mit derselben Anmeldung
    $newHash = password_hash('neues-geheim-1', PASSWORD_DEFAULT);
    $db->execute("UPDATE users SET hashed_password = ? WHERE id = 'USER_b'", [$newHash]);
    authSessionAfterPasswordChange('USER_b', $newHash);
    check('diese Sitzung bleibt nach dem Passwortwechsel angemeldet', authSessionValid(true) && ($_SESSION['user_id'] ?? '') === 'USER_b');
    $_SESSION = $other;
    check('andere Sitzung ist danach abgemeldet', !authSessionValid(true) && empty($_SESSION['user_id']));
    $_SESSION = ['user_id' => 'USER_b'];                  // Sitzung von vor der Prüfung (ohne auth_fp)
    check('alte Sitzung ohne Kennung übernimmt sie einmal', authSessionValid(true) && $_SESSION['auth_fp'] === authFingerprint($newHash));
    $_SESSION = ['user_id' => 'USER_gibtsnicht', 'auth_fp' => 'x'];
    check('gelöschtes Konto: abgemeldet', !authSessionValid(true));
    $_SESSION = [];

    echo "Projektmanager nur für zugewiesene Aufträge\n";
    $db->execute("DROP TABLE IF EXISTS project_manager_assignments");
    $db->execute("CREATE TABLE project_manager_assignments (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT, project_manager_id VARCHAR(64))");
    $db->execute("INSERT INTO project_manager_assignments (order_id, project_manager_id) VALUES (11, 'PM_1')");
    $pm = new ProjectManager($db->getConnection());
    check('zugewiesener Auftrag: ja', $pm->canAccessOrder(11, 'PM_1', 'project_manager'));
    check('fremder Auftrag: nein', !$pm->canAccessOrder(12, 'PM_1', 'project_manager'));
    check('anderer Projektmanager: nein', !$pm->canAccessOrder(11, 'PM_2', 'project_manager'));
    check('Kunde mit Rolle user: nein', !$pm->canAccessOrder(11, 'PM_1', 'user'));
    check('Admin: ja', $pm->canAccessOrder(12, 'ADMIN', 'admin'));
    $pmSrc = file_get_contents('pages/pm/projects.php');
    check('PM-Seite prüft vor jeder Aktion', strpos($pmSrc, 'canAccessOrder($targetOrderId') !== false);
    foreach (['api/download-file.php', 'api/download-attachment.php', 'api/upload-project-file.php'] as $f) {
        check("$f: Rolle project_manager allein reicht nicht", strpos(file_get_contents($f), "['admin', 'project_manager']") === false);
    }

    echo "2FA-Schlüssel verschlüsselt\n";
    $db->execute("DELETE FROM two_factor_auth");          // Tabelle mit kurzer Spalte secret VARCHAR(64) wie oben
    $tfa = new TwoFactorAuthExtended($db->getConnection());
    $setup = $tfa->setupTwoFactor('USER_a');
    $raw = $db->fetch("SELECT secret, backup_codes FROM two_factor_auth WHERE user_id = 'USER_a'");
    check('Schlüssel liegt verschlüsselt in der Datenbank', str_starts_with($raw['secret'], 'enc:v1:') && strpos($raw['secret'], $setup['secret']) === false);
    check('Ersatzcodes liegen als Hash in der Datenbank', strpos($raw['backup_codes'], $setup['backup_codes'][0]) === false && strpos($raw['backup_codes'], 'b:') !== false);
    check('getUserTwoFactor liefert den Klartext-Schlüssel', $tfa->getUserTwoFactor('USER_a')['secret'] === $setup['secret']);
    check('Ersatzcode meldet an und gilt nur einmal', $tfa->verifyBackupCode('USER_a', strtolower($setup['backup_codes'][2])) && !$tfa->verifyBackupCode('USER_a', $setup['backup_codes'][2]));
    $fresh = $tfa->regenerateBackupCodes('USER_a');
    check('neue Ersatzcodes ebenfalls gehasht', strpos($db->fetch("SELECT backup_codes FROM two_factor_auth WHERE user_id = 'USER_a'")['backup_codes'], $fresh[0]) === false
        && $tfa->verifyBackupCode('USER_a', $fresh[0]));
    $db->execute("UPDATE two_factor_auth SET is_enabled = 1 WHERE user_id = 'USER_a'");
    $db->execute("DELETE FROM auth_throttle");
    $_SESSION = [];
    $step1 = login($db->fetch("SELECT email FROM users WHERE id = 'USER_a'")['email'], 'richtig-geheim'); // Adresse oben geändert
    $totp = new ReflectionMethod(TwoFactorAuth::class, 'generateTOTP');
    $totp->setAccessible(true);
    $code = $totp->invoke($tfa, $setup['secret'], floor(time() / 30));
    $step2 = completeTwoFactorLogin($code);
    check('Anmeldung mit App-Code über den verschlüsselten Schlüssel', $step1 === 'require_2fa' && $step2 === true, var_export([$step1, $step2, $code], true));
    $_SESSION = [];

    echo "Panel-Passwörter verschlüsselt\n";
    $db->execute("DROP TABLE IF EXISTS pterodactyl_users");
    $db->execute("CREATE TABLE pterodactyl_users (user_id VARCHAR(64) PRIMARY KEY, pterodactyl_password VARCHAR(32))");
    $sealedPw = secretSealFor($db->getConnection(), 'pterodactyl_users', 'pterodactyl_password', 'PanelPass-42');
    $len = (int) $db->fetch("SELECT CHARACTER_MAXIMUM_LENGTH AS n FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pterodactyl_users' AND COLUMN_NAME = 'pterodactyl_password'")['n'];
    check('zu kurze Spalte wird auf 255 erweitert', $len === 255);
    $db->execute("INSERT INTO pterodactyl_users VALUES ('USER_a', ?)", [$sealedPw]);
    check('gespeichert verschlüsselt, gelesen im Klartext', str_starts_with($db->fetch("SELECT pterodactyl_password AS p FROM pterodactyl_users")['p'], 'enc:v1:')
        && secretOpen($db->fetch("SELECT pterodactyl_password AS p FROM pterodactyl_users")['p']) === 'PanelPass-42');

    echo "Konto von Hand anlegen (ohne Mail)\n";
    require_once 'includes/admin-users.php';
    $db->execute("DELETE FROM auth_throttle");
    $r = adminCreateUser(['first_name' => 'Carla', 'last_name' => 'Neu', 'email' => 'carla@example.test', 'role' => 'user', 'password' => '', 'customer_type' => 'private'], 'ADMIN_1');
    check('Konto angelegt, Passwort erzeugt (16 Zeichen)', $r['ok'] && strlen((string) $r['password']) === 16, json_encode($r));
    $row = $db->fetch("SELECT email_verified, role, hashed_password FROM users WHERE id = ?", [$r['id'] ?? '']);
    check('sofort bestätigt, Rolle user, Passwort nur als Hash', $row && (int) $row['email_verified'] === 1 && $row['role'] === 'user' && $row['hashed_password'] !== $r['password']);
    $noMail = '/EmailService|PHPMailer|\bmail\s*\(|sendVerification|email_verification/';
    check('kein Mailversand im Ablauf (admin-users.php, admin/users.php)', !preg_match($noMail, file_get_contents('includes/admin-users.php')) && !preg_match($noMail, file_get_contents('pages/admin/users.php')));
    $_SESSION = [];
    check('Anmeldung mit dem erzeugten Passwort klappt', login('carla@example.test', $r['password']) === true);
    $_SESSION = [];
    check('im Protokoll beim Konto und beim Admin', (int) $db->fetch("SELECT COUNT(*) AS n FROM security_logs WHERE (user_id = ? AND action = 'account_created_by_admin') OR (user_id = 'ADMIN_1' AND action = 'admin_created_account')", [$r['id']])['n'] === 2);
    $dup = adminCreateUser(['first_name' => 'C', 'last_name' => 'N', 'email' => 'CARLA@example.test', 'role' => 'user'], 'ADMIN_1');
    check('dieselbe Adresse (Groß/klein egal) wird abgelehnt', !$dup['ok']);
    $own = adminCreateUser(['first_name' => 'Dora', 'last_name' => 'Pm', 'email' => 'dora@example.test', 'role' => 'project_manager', 'password' => 'eigenes-pass-1'], 'ADMIN_1');
    $_SESSION = [];
    check('eigenes Passwort und Rolle Projektmanager', $own['ok'] && $own['password'] === null && login('dora@example.test', 'eigenes-pass-1') === true && $_SESSION['user_role'] === 'project_manager');
    $_SESSION = [];
    check('zu kurzes Passwort abgelehnt', !adminCreateUser(['first_name' => 'E', 'last_name' => 'F', 'email' => 'e@example.test', 'password' => 'kurz'], 'ADMIN_1')['ok']);
    check('unbekannte Rolle abgelehnt', !adminCreateUser(['first_name' => 'E', 'last_name' => 'F', 'email' => 'e@example.test', 'role' => 'superadmin'], 'ADMIN_1')['ok']);
    check('ungültige Adresse abgelehnt', !adminCreateUser(['first_name' => 'E', 'last_name' => 'F', 'email' => 'keine-adresse'], 'ADMIN_1')['ok']);

    echo "Kundenart und Kontakt in Haben beim Anlegen\n";
    $habenCalls = [];
    $habenUp = true;
    haben(new HabenService('http://haben.test/api/v1', 'hb_x', function ($method, $url, $headers, $body) use (&$habenCalls, &$habenUp) {
        $habenCalls[] = ['method' => $method, 'url' => $url, 'body' => json_decode((string) $body, true)];
        if (!$habenUp) return ['status' => 503, 'body' => '', 'headers' => []];
        if ($method === 'GET') return ['status' => 200, 'body' => json_encode(['data' => []]), 'headers' => []];
        return ['status' => 201, 'body' => json_encode(['id' => 'kontakt-' . count($habenCalls)]), 'headers' => []];
    }));
    $base = ['first_name' => 'Max', 'last_name' => 'Muster', 'role' => 'user'];
    check('Kunde ohne Kundenart abgelehnt', !adminCreateUser($base + ['email' => 'max0@example.test'], 'ADMIN_1')['ok']);
    check('Unternehmen ohne Firma abgelehnt', !adminCreateUser($base + ['email' => 'max0@example.test', 'customer_type' => 'business'], 'ADMIN_1')['ok']);
    check('ungültige USt-IdNr. abgelehnt', !adminCreateUser($base + ['email' => 'max0@example.test', 'customer_type' => 'business', 'company' => 'M GmbH', 'vat_id' => '123'], 'ADMIN_1')['ok']);
    check('halbe Anschrift abgelehnt', !adminCreateUser($base + ['email' => 'max0@example.test', 'customer_type' => 'private', 'street' => 'Weg 1'], 'ADMIN_1')['ok']);
    check('abgelehnte Versuche legen nichts an', !$db->fetch("SELECT id FROM users WHERE email = 'max0@example.test'") && $habenCalls === []);

    $biz = adminCreateUser($base + ['email' => 'max@example.test', 'customer_type' => 'business', 'company' => ' Muster  GmbH ', 'vat_id' => 'de 123 456 789',
        'street' => 'Hauptstr. 1', 'zip' => '33602', 'city' => 'Bielefeld', 'country' => 'DE', 'haben' => '1'], 'ADMIN_1');
    $bizUser = $db->fetch("SELECT u.customer_type, u.haben_contact_id, b.company, b.vat_id, b.street, b.zip, b.city FROM users u JOIN user_billing_addresses b ON b.user_id = u.id WHERE u.id = ?", [$biz['id'] ?? '']);
    check('Unternehmen gespeichert: Kundenart, Firma bereinigt, USt-IdNr. normalisiert, Anschrift',
        $biz['ok'] && $bizUser && $bizUser['customer_type'] === 'business' && $bizUser['company'] === 'Muster GmbH' && $bizUser['vat_id'] === 'DE123456789'
        && $bizUser['street'] === 'Hauptstr. 1' && $bizUser['city'] === 'Bielefeld', json_encode([$biz, $bizUser]));
    $post = array_values(array_filter($habenCalls, fn($c) => $c['method'] === 'POST'))[0] ?? null;
    check('Kontakt in Haben sofort angelegt: Firma als Name, USt-IdNr., Anschrift', $biz['haben'] === 'created' && $post
        && $post['body']['name'] === 'Muster GmbH' && $post['body']['ustId'] === 'DE123456789' && $post['body']['strasse'] === 'Hauptstr. 1'
        && $post['body']['email'] === 'max@example.test', json_encode($habenCalls));
    check('Haben-Kontakt-ID am Konto gespeichert', $bizUser && $bizUser['haben_contact_id'] === 'kontakt-2');

    $habenCalls = [];
    $priv = adminCreateUser($base + ['email' => 'eva@example.test', 'first_name' => 'Eva', 'customer_type' => 'private', 'company' => 'Soll weg GmbH'], 'ADMIN_1');
    $privUser = $db->fetch("SELECT u.customer_type, u.haben_contact_id, b.company FROM users u LEFT JOIN user_billing_addresses b ON b.user_id = u.id WHERE u.id = ?", [$priv['id'] ?? '']);
    check('Privatperson: keine Firma gespeichert; ohne Häkchen kein Aufruf an Haben', $priv['ok'] && $privUser['customer_type'] === 'private'
        && $privUser['company'] === null && $privUser['haben_contact_id'] === null && $priv['haben'] === null && $habenCalls === [], json_encode([$priv, $privUser, $habenCalls]));

    $habenUp = false;
    $down = adminCreateUser($base + ['email' => 'down@example.test', 'customer_type' => 'private', 'haben' => '1'], 'ADMIN_1');
    check('Haben nicht erreichbar: Konto entsteht trotzdem, Hinweis failed', $down['ok'] && $down['haben'] === 'failed'
        && $db->fetch("SELECT id FROM users WHERE email = 'down@example.test'"));
    check('Projektmanager ohne Kundenart erlaubt', $db->fetch("SELECT customer_type FROM users WHERE email = 'dora@example.test'")['customer_type'] === null);
    check('Haben-Kontakt: Privatperson ohne alte Firma und USt-IdNr.', ($d = habenUserContactData(['id' => $priv['id'], 'customer_type' => 'private', 'first_name' => 'Eva', 'last_name' => 'Muster', 'email' => 'eva@example.test']))
        && $d['company'] === '' && $d['vat_id'] === '');
    haben(new HabenService('', ''));

    foreach (['users', 'two_factor_auth', 'security_logs', 'orders', 'customer_info', 'services', 'email_changes', 'auth_throttle', 'email_notifications', 'project_manager_assignments', 'pterodactyl_users', 'user_billing_addresses'] as $t) {
        $db->execute("DROP TABLE IF EXISTS `$t`");
    }
} else {
    echo "(Datenbank-Teil übersprungen: SECURITY_TEST_DB=1 setzen)\n";
}

echo "\n$passed bestanden, $failures fehlgeschlagen\n";
ob_end_flush();
exit($failures > 0 ? 1 : 0);

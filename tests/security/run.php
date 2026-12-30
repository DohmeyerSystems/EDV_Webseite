<?php
/**
 * Tests zu den Sicherheitskorrekturen der OWASP-Prüfung (Etappe 1).
 *
 *   php tests/security/run.php
 *       Ohne Datenbank: Sprach-Cookie, Checkout-Regeln, jsAttr, Backup-ID, Upload-Allowlist, Modal-Escaping.
 *
 *   SECURITY_TEST_DB=1 MYSQL_HOST=127.0.0.1 MYSQL_PORT=3399 MYSQL_DATABASE=edv_security_test MYSQL_USER=… MYSQL_PASSWORD=… php tests/security/run.php
 *       Zusätzlich gegen eine leere Testdatenbank (Name muss auf _test enden; Tabellen werden angelegt und geleert):
 *       Begrenzung der Anmeldung und des 2FA-Codes, E-Mail-Wechsel mit Bestätigung, Unterzahlung einer Bestellung.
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
check('/api/auth/login und /api/auth/register entfernt', strpos($router, "case 'auth/login'") === false && strpos($router, "case 'auth/register'") === false);
check('Ticket-Referenz nur mit E-Mail', strpos($router, 'ticket_ref = UPPER(?) AND LOWER(email) = LOWER(?)') !== false);
check('Standard-Projektmanager nicht mehr im SQL', strpos(file_get_contents('database/project-management-system.sql'), "VALUES\n    ('pm-001'") === false);

if ($withDb) {
    $db = getDB();
    foreach (['users', 'two_factor_auth', 'security_logs', 'orders', 'customer_info', 'services', 'email_changes', 'auth_throttle', 'email_notifications'] as $t) {
        $db->execute("DROP TABLE IF EXISTS `$t`");
    }
    $db->execute("CREATE TABLE users (id VARCHAR(64) PRIMARY KEY, email VARCHAR(255), hashed_password VARCHAR(255), first_name VARCHAR(100), last_name VARCHAR(100),
                  role VARCHAR(32) DEFAULT 'user', email_verified TINYINT(1) DEFAULT 1, created_at DATETIME, updated_at DATETIME) COLLATE utf8mb4_general_ci");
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

    foreach (['users', 'two_factor_auth', 'security_logs', 'orders', 'customer_info', 'services', 'email_changes', 'auth_throttle', 'email_notifications'] as $t) {
        $db->execute("DROP TABLE IF EXISTS `$t`");
    }
} else {
    echo "(Datenbank-Teil übersprungen: SECURITY_TEST_DB=1 setzen)\n";
}

echo "\n$passed bestanden, $failures fehlgeschlagen\n";
ob_end_flush();
exit($failures > 0 ? 1 : 0);

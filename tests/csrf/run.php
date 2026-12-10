<?php
/**
 * CSRF-Schutz (includes/csrf.php): Token einsetzen, fremde Formulare auslassen, Prüfung schreibender Anfragen.
 * Die Prüfung über HTTP (403-Seite, JSON, angemeldet und nicht) deckt der Durchlauf gegen den Testserver ab.
 *
 *   php tests/csrf/run.php
 */

session_save_path(sys_get_temp_dir());
session_start();
require_once __DIR__ . '/../../includes/csrf.php';

$failures = 0;
$passed   = 0;
function check(string $name, bool $condition, string $detail = ''): void
{
    global $failures, $passed;
    if ($condition) { $passed++; echo "  ✓ $name\n"; }
    else { $failures++; echo "  ✗ $name" . ($detail !== '' ? " – $detail" : '') . "\n"; }
}

$_SERVER['HTTP_HOST'] = 'dohmeyer-systems.de';
$_SERVER['HTTPS'] = 'on';

echo "Token\n";
$token = csrf_token();
check('64 Hex-Zeichen, in der Sitzung abgelegt', preg_match('/^[0-9a-f]{64}$/', $token) === 1 && $_SESSION['csrf_token'] === $token);
check('bleibt in der Sitzung gleich', csrf_token() === $token);

echo "Ziele von Formularen\n";
foreach (['', '/dashboard/orders', '?tab=2', '#x', 'profil', 'https://dohmeyer-systems.de/login', '//dohmeyer-systems.de/x', 'HTTPS://DOHMEYER-SYSTEMS.DE/', 'https://dohmeyer-systems.de:443/x'] as $url) {
    check("eigene Seite: \"$url\"", csrf_is_same_origin($url));
}
foreach (['https://vweb01.hostdesk.eu:8443/login_up.php', '//evil.example/x', 'https://dohmeyer-systems.de.evil.example/', 'javascript:alert(1)', 'mailto:a@b.de',
    'https://dohmeyer-systems.de:8443/login_up.php', 'http://dohmeyer-systems.de/login', '/\\evil.example/x', '\\\\evil.example/x'] as $url) {
    check("fremd: \"$url\"", !csrf_is_same_origin($url));
}

echo "Ausgabefilter\n";
$html = '<html><head><title>x</title></head><body>'
    . '<form method="post" action="/dashboard/orders"><button>A</button></form>'
    . '<form method="POST"><button>B</button></form>'
    . '<form action="/search"><input name="q"></form>'
    . '<form id="pf" method="POST" action="https://vweb01.hostdesk.eu:8443/login_up.php" target="_blank"></form>'
    . '</body></html>';
$out = csrf_output_filter($html);
$field = '<input type="hidden" name="csrf_token" value="' . $token . '">';
check('Feld in beiden POST-Formularen an diese Seite', substr_count($out, $field) === 2
    && str_contains($out, '<form method="post" action="/dashboard/orders">' . $field)
    && str_contains($out, '<form method="POST">' . $field));
check('kein Feld im GET-Formular', str_contains($out, '<form action="/search"><input name="q">'));
check('kein Token an Plesk (fremdes Ziel)', str_contains($out, 'login_up.php" target="_blank"></form>'));
check('meta-Tag und Skript vor </head>', preg_match('~<meta name="csrf-token" content="' . $token . '">\s*<script>.*X-CSRF-Token.*</script>\s*</head>~s', $out) === 1);
check('ohne <form> und </head> unverändert', csrf_output_filter('{"ok":true}') === '{"ok":true}');
// headers_list() ist auf der Kommandozeile leer; Downloads prüft der Durchlauf gegen den Testserver

echo "\n$passed bestanden, $failures fehlgeschlagen\n";
exit($failures > 0 ? 1 : 0);

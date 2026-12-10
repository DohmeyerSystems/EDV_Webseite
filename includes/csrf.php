<?php
/**
 * Schutz vor Cross-Site Request Forgery (CSRF).
 *
 * Jede Sitzung hat ein zufälliges Token. Schreibende Anfragen (POST, PUT, PATCH, DELETE) einer angemeldeten
 * Person müssen es mitschicken, sonst lehnt csrf_protect() sie mit 403 ab. Eine fremde Seite kann das Token
 * nicht lesen und deshalb kein Formular und keinen fetch-Aufruf im Namen der Person absenden.
 *
 * Das Token kommt ohne Zutun der Seiten in die Antwort (csrf_output_filter(), aus index.php):
 *  - als verstecktes Feld csrf_token in jedes POST-Formular, das an diese Website geht,
 *  - als <meta name="csrf-token"> mit einem kleinen Skript, das fetch() den Header X-CSRF-Token mitgibt
 *    und Formulare ergänzt, die erst im Browser entstehen oder per form.submit() abgeschickt werden.
 *
 * Ohne Anmeldung wird nicht geprüft (außer bei der Anmeldung selbst, siehe csrf_protect()): Ohne Sitzungscookie
 * mit Benutzer kann eine fremde Seite nichts im Namen einer Person tun. Webhooks (Stripe, Haben) und Cronjobs
 * schicken kein Sitzungscookie mit. Ändernde Aktionen gehören deshalb nie hinter einen GET-Link.
 */

if (!function_exists('csrf_token')) {

/** Token dieser Sitzung, wird beim ersten Aufruf erzeugt. Leer, wenn keine Sitzung läuft. */
function csrf_token(): string
{
    static $lastKnown = '';
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return $lastKnown;
    }
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $lastKnown = $_SESSION['csrf_token'];
}

/**
 * Prüft schreibende Anfragen angemeldeter Personen; bricht bei fehlendem oder falschem Token mit 403 ab.
 * $always: auch ohne Anmeldung prüfen. Für die Anmeldung selbst, sonst könnte eine fremde Seite jemanden
 * unbemerkt in ein Konto der angreifenden Person einloggen (Login-CSRF). Die Anmeldeseite setzt das Token beim Laden.
 */
function csrf_protect(bool $always = false): void
{
    static $done = false;
    if ($done || PHP_SAPI === 'cli') return;
    $done = true;

    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) return;
    if (!$always && (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['user_id']))) return;

    $expected = $_SESSION['csrf_token'] ?? '';
    $given = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    if (is_string($expected) && $expected !== '' && is_string($given) && hash_equals($expected, $given)) {
        return;
    }
    csrf_reject();
}

/** True, wenn die Anfrage eine JSON-Antwort erwartet (API, fetch). */
function csrf_wants_json(): bool
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (strpos($path, '/api/') === 0) return true;
    if (!empty($_SERVER['HTTP_X_CSRF_TOKEN']) || !empty($_SERVER['HTTP_X_REQUESTED_WITH'])) return true;
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $type = $_SERVER['CONTENT_TYPE'] ?? '';
    return stripos($accept, 'application/json') !== false || stripos($type, 'application/json') !== false;
}

function csrf_reject(): void
{
    // Ein Upload über post_max_size kommt ohne Formularfelder an, also auch ohne Token: eigener Hinweis.
    $tooLarge = empty($_POST) && empty($_FILES)
        && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > csrf_ini_bytes((string) ini_get('post_max_size'));
    $message = $tooLarge
        ? 'Die Datei ist zu groß. Es wurde nichts gespeichert.'
        : 'Die Seite war nicht mehr aktuell, deshalb wurde nichts gespeichert. Bitte laden Sie die Seite neu und versuchen Sie es noch einmal.';

    if (!headers_sent()) {
        http_response_code($tooLarge ? 413 : 403);
    }
    if (csrf_wants_json()) {
        if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => $message, 'code' => $tooLarge ? 'too_large' : 'csrf']);
        exit;
    }

    $csrfTooLarge = $tooLarge;
    $root = dirname(__DIR__);
    if (function_exists('t') && function_exists('ds_auth_open') && is_readable($root . '/templates/layout.php')) {
        require $root . '/pages/csrf-expired.php';
    } else {
        if (!headers_sent()) header('Content-Type: text/plain; charset=utf-8');
        echo $message;
    }
    exit;
}

function csrf_ini_bytes(string $value): int
{
    $value = trim($value);
    $number = (int) $value;
    switch (strtolower(substr($value, -1))) {
        case 'g': $number *= 1024;
        // weiter
        case 'm': $number *= 1024;
        // weiter
        case 'k': $number *= 1024;
    }
    return $number > 0 ? $number : PHP_INT_MAX;
}

/**
 * Ausgabefilter für ob_start(): setzt das Token in HTML-Antworten ein (siehe Kopf der Datei).
 * Andere Antworten (JSON, PDF, Downloads) bleiben unverändert.
 */
function csrf_output_filter(string $buffer): string
{
    if ($buffer === '' || stripos($buffer, '<form') === false && stripos($buffer, '</head>') === false) {
        return $buffer;
    }
    foreach (headers_list() as $header) {
        if (stripos($header, 'content-type:') === 0 && stripos($header, 'text/html') === false) {
            return $buffer;
        }
        // Downloads (auch HTML-Dateien) und Antworten mit fester Länge bleiben Byte für Byte, wie sie sind
        if (stripos($header, 'content-disposition:') === 0 || stripos($header, 'content-length:') === 0) {
            return $buffer;
        }
    }
    $token = csrf_token();
    if ($token === '') return $buffer;
    $tokenAttr = htmlspecialchars($token, ENT_QUOTES);
    $field = '<input type="hidden" name="csrf_token" value="' . $tokenAttr . '">';

    $buffer = preg_replace_callback('/<form\b[^>]*>/i', function ($m) use ($field) {
        $tag = $m[0];
        if (!preg_match('/\smethod\s*=\s*["\']?post\b/i', $tag)) return $tag;
        if (preg_match('/\saction\s*=\s*["\']?([^"\'\s>]*)/i', $tag, $a) && !csrf_is_same_origin($a[1])) return $tag;
        return $tag . $field;
    }, $buffer) ?? $buffer;

    $pos = stripos($buffer, '</head>');
    if ($pos !== false) {
        $buffer = substr_replace($buffer, csrf_head_snippet($tokenAttr), $pos, 0);
    }
    return $buffer;
}

/** True für relative Ziele und absolute Ziele mit Schema, Host und Port dieser Anfrage. */
function csrf_is_same_origin(string $url): bool
{
    // Browser lesen „\“ in URLs wie „/“: „/\evil.example“ ist „//evil.example“
    $url = str_replace('\\', '/', html_entity_decode(trim($url), ENT_QUOTES));
    if ($url === '' || $url[0] === '#' || $url[0] === '?' || ($url[0] === '/' && substr($url, 0, 2) !== '//')) {
        return true;
    }
    if (!preg_match('#^(https?:)?//#i', $url)) {
        return !preg_match('#^[a-z][a-z0-9+.-]*:#i', $url); // relativer Pfad ja, mailto: oder javascript: nein
    }
    $ownScheme = csrf_request_scheme();
    $target = parse_url(substr($url, 0, 2) === '//' ? $ownScheme . ':' . $url : $url);
    $own = parse_url($ownScheme . '://' . ($_SERVER['HTTP_HOST'] ?? ''));
    if (!$target || !$own || empty($target['host']) || empty($own['host'])) return false;
    $port = fn(array $p) => (int) ($p['port'] ?? (strtolower($p['scheme']) === 'https' ? 443 : 80));
    return strtolower($target['scheme']) === $ownScheme
        && strtolower($target['host']) === strtolower($own['host'])
        && $port($target) === $port($own);
}

function csrf_request_scheme(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    return $https ? 'https' : 'http';
}

function csrf_head_snippet(string $tokenAttr): string
{
    return <<<HTML
<meta name="csrf-token" content="{$tokenAttr}">
<script>
(function () {
    var token = document.querySelector('meta[name="csrf-token"]').content;
    var safe = /^(GET|HEAD|OPTIONS)$/i;
    function sameOrigin(url) {
        try { return new URL(url, location.href).origin === location.origin; } catch (e) { return false; }
    }
    var nativeFetch = window.fetch;
    if (nativeFetch) {
        window.fetch = function (input, init) {
            var isRequest = typeof Request !== 'undefined' && input instanceof Request;
            var method = (init && init.method) || (isRequest ? input.method : 'GET');
            var url = isRequest ? input.url : String(input);
            if (!safe.test(method) && sameOrigin(url)) {
                init = Object.assign({}, init);
                var headers = new Headers(init.headers || (isRequest ? input.headers : undefined));
                headers.set('X-CSRF-Token', token);
                init.headers = headers;
            }
            return nativeFetch.call(this, input, init);
        };
    }
    function addField(form) {
        // getAttribute statt form.method/form.action: ein Feld namens "action" würde diese überdecken
        if (!form || safe.test(form.getAttribute('method') || 'GET') || !sameOrigin(form.getAttribute('action') || '')) return;
        if (form.querySelector('input[name="csrf_token"]')) return;
        var field = document.createElement('input');
        field.type = 'hidden';
        field.name = 'csrf_token';
        field.value = token;
        form.appendChild(field);
    }
    document.addEventListener('submit', function (e) { addField(e.target); }, true);
    var nativeSubmit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function () { addField(this); return nativeSubmit.call(this); };
})();
</script>

HTML;
}

}

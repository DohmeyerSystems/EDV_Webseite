<?php
/**
 * Dohmeyer Systems – License Client v1.1 (v1.1: dhlc_check_update)
 * ========================================
 * Füge diese Datei in dein Projekt ein und binde sie am Anfang deines
 * Bootstrap- oder index.php ein:
 *
 *     require_once __DIR__ . '/dohmeyer-license.php';
 *
 * Die Datei MUSS vorhanden und gültig konfiguriert sein – sonst stoppt
 * das Skript sofort mit einer Fehlermeldung. Entfernen oder Deaktivieren
 * dieser Datei führt dazu, dass deine Anwendung nicht mehr startet.
 *
 * Konfiguration: Passe die Konstanten im Abschnitt "CONFIG" an.
 */

// ════════════════════════════════════════════════════════════════════════════
// CONFIG  –  hier anpassen
// ════════════════════════════════════════════════════════════════════════════
define('DHLC_LICENSE_KEY',    'DH-XXXX-XXXX-XXXX-XXXX');  // Dein Lizenzschlüssel
define('DHLC_PRODUCT_SLUG',   'mein-produkt');              // Produkt-Slug (vom Anbieter)
define('DHLC_SERVER_URL',     'https://dohmeyer-systems.de'); // Lizenzserver
define('DHLC_CACHE_FILE',     __DIR__ . '/.dhlc_cache');    // Cache-Datei (offline-token)
define('DHLC_CHECK_INTERVAL', 300);                        // Online-Check alle 60 Minuten
define('DHLC_OFFLINE_TTL',    7 * 24 * 3600);              // Offline-Toleranz: 7 Tage

// ════════════════════════════════════════════════════════════════════════════
// INTERNAL – nicht verändern
// ════════════════════════════════════════════════════════════════════════════

/**
 * Perform online validation against the license server.
 */
function _dhlc_validate_online(string $key, string $slug): array
{
    $payload = json_encode([
        'license_key'  => $key,
        'product_slug' => $slug,
        'domain'       => $_SERVER['HTTP_HOST'] ?? gethostname(),
        'client_info'  => 'PHP/' . PHP_VERSION,
    ]);

    $ctx = stream_context_create([
        'http' => [
            'method'  => 'POST',
            'header'  => "Content-Type: application/json\r\nUser-Agent: DohmeyerLicenseClient/1.0",
            'content' => $payload,
            'timeout' => 8,
            'ignore_errors' => true,
        ],
        'ssl' => ['verify_peer' => true],
    ]);

    $url  = rtrim(DHLC_SERVER_URL, '/') . '/api/licenses/validate';
    $body = @file_get_contents($url, false, $ctx);

    if ($body === false) {
        return ['valid' => false, 'error' => 'network'];
    }

    $data = json_decode($body, true);
    return is_array($data) ? $data : ['valid' => false, 'error' => 'parse'];
}

/**
 * Verify a cached offline token using the embedded RSA public key.
 */
function _dhlc_verify_offline_token(string $token, string $slug): bool
{
    // The server's public key – replace with your actual generated public key
    // (copy from Admin → Lizenz-Produkte → Öffentlicher RSA-Schlüssel)
    $publicKeyPem = defined('DHLC_PUBLIC_KEY') ? DHLC_PUBLIC_KEY : '';

    if (empty($publicKeyPem)) {
        return false;
    }

    $parts = explode('.', $token, 2);
    if (count($parts) !== 2) {
        return false;
    }

    // URL-safe base64 → standard base64
    $decode = function (string $b64): string {
        $pad = strlen($b64) % 4;
        if ($pad) $b64 .= str_repeat('=', 4 - $pad);
        return base64_decode(strtr($b64, '-_', '+/'));
    };

    $json   = $decode($parts[0]);
    $rawSig = $decode($parts[1]);

    $pubKey = openssl_pkey_get_public($publicKeyPem);
    if ($pubKey === false) {
        return false;
    }

    if (openssl_verify($json, $rawSig, $pubKey, OPENSSL_ALGO_SHA256) !== 1) {
        return false;
    }

    $payload = json_decode($json, true);

    if (!is_array($payload)) {
        return false;
    }

    // Check token TTL
    if (($payload['valid_until'] ?? 0) < time()) {
        return false;
    }

    // Check product
    if (($payload['product'] ?? '') !== $slug) {
        return false;
    }

    // Check status
    if (($payload['status'] ?? '') !== 'active') {
        return false;
    }

    return true;
}

/**
 * Nach Updates fragen. Liefert null bei Netzfehler, sonst die Antwort des Servers:
 * valid, update_available, latest_version, changelog, sha256, size, download_url (15 Minuten gültig).
 * Ohne gültige Lizenz gibt es keinen download_url. Die heruntergeladene Datei vor dem Entpacken mit sha256 prüfen:
 *
 *     $u = dhlc_check_update('1.2.0');
 *     if ($u && !empty($u['update_available'])) {
 *         $zip = file_get_contents($u['download_url']);
 *         if (hash('sha256', $zip) !== $u['sha256']) { throw new RuntimeException('Prüfsumme falsch'); }
 *     }
 */
function dhlc_check_update(string $currentVersion): ?array
{
    $ctx = stream_context_create([
        'http' => [
            'method'  => 'POST',
            'header'  => "Content-Type: application/json\r\nUser-Agent: DohmeyerLicenseClient/1.1",
            'content' => json_encode([
                'license_key'     => DHLC_LICENSE_KEY,
                'product_slug'    => DHLC_PRODUCT_SLUG,
                'domain'          => $_SERVER['HTTP_HOST'] ?? gethostname(),
                'current_version' => $currentVersion,
            ]),
            'timeout' => 8,
            'ignore_errors' => true,
        ],
        'ssl' => ['verify_peer' => true],
    ]);
    $body = @file_get_contents(rtrim(DHLC_SERVER_URL, '/') . '/api/licenses/update-check', false, $ctx);
    if ($body === false) {
        return null;
    }
    $data = json_decode($body, true);
    return is_array($data) ? $data : null;
}

/**
 * Load cached validation state from disk.
 */
function _dhlc_load_cache(): ?array
{
    if (!file_exists(DHLC_CACHE_FILE)) {
        return null;
    }

    $raw = @file_get_contents(DHLC_CACHE_FILE);
    if ($raw === false) {
        return null;
    }

    $data = @json_decode($raw, true);
    return is_array($data) ? $data : null;
}

/**
 * Persist validation state to disk.
 */
function _dhlc_save_cache(array $data): void
{
    @file_put_contents(DHLC_CACHE_FILE, json_encode($data), LOCK_EX);
    @chmod(DHLC_CACHE_FILE, 0600);
}

/**
 * Render a license-error page and stop execution.
 */
function _dhlc_die(string $reason): never
{
    http_response_code(503);
    // In production you may customise this page
    echo <<<HTML
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<title>Lizenzfehler</title>
<style>
  body{margin:0;display:flex;align-items:center;justify-content:center;min-height:100vh;background:#f3f4f6;font-family:Arial,sans-serif}
  .box{background:#fff;border-radius:12px;padding:40px 48px;text-align:center;box-shadow:0 4px 24px rgba(0,0,0,.08);max-width:480px}
  h1{color:#ef4444;font-size:1.5rem;margin-bottom:8px}
  p{color:#6b7280;font-size:.95rem;line-height:1.6;margin-bottom:24px}
  a{color:#2563eb;text-decoration:none;font-weight:600}
</style>
</head>
<body>
<div class="box">
  <h1>🔑 Lizenzfehler</h1>
  <p>Diese Anwendung konnte nicht gestartet werden, da die Lizenz ungültig ist:<br>
  <strong style="color:#374151">$reason</strong></p>
  <p>Bitte überprüfe deinen Lizenzschlüssel oder kontaktiere den Support:<br>
  <a href="https://dohmeyer-systems.de/ticket">dohmeyer-systems.de/ticket</a></p>
</div>
</body>
</html>
HTML;
    exit(1);
}

// ════════════════════════════════════════════════════════════════════════════
// MAIN VALIDATION FLOW
// ════════════════════════════════════════════════════════════════════════════

if (!defined('DHLC_LICENSE_KEY') || DHLC_LICENSE_KEY === 'DH-XXXX-XXXX-XXXX-XXXX') {
    _dhlc_die('Kein Lizenzschlüssel konfiguriert.');
}

$cache = _dhlc_load_cache();
$now   = time();

// 1. If we have a fresh cache (within CHECK_INTERVAL), skip online check
if (
    is_array($cache)
    && ($cache['valid'] ?? false) === true
    && isset($cache['checked_at'])
    && ($now - $cache['checked_at']) < DHLC_CHECK_INTERVAL
) {
    // Still within grace period – accept cached result
    define('DOHMEYER_LICENSE_ACTIVE', true);
    return;
}

// 2. Try online validation
$result = _dhlc_validate_online(DHLC_LICENSE_KEY, DHLC_PRODUCT_SLUG);

if (($result['valid'] ?? false) === true) {
    // Cache the offline token and success state
    $newCache = [
        'valid'         => true,
        'checked_at'    => $now,
        'type'          => $result['type']          ?? 'unknown',
        'expires_at'    => $result['expires_at']    ?? null,
        'offline_token' => $result['offline_token'] ?? null,
    ];
    _dhlc_save_cache($newCache);
    define('DOHMEYER_LICENSE_ACTIVE', true);
    return;
}

// Online check failed (network error or invalid)
if (($result['error'] ?? '') !== 'network') {
    // Explicit server rejection (suspended, wrong product, etc.)
    _dhlc_die($result['message'] ?? 'Lizenz abgelehnt vom Server.');
}

// 3. Network error – try offline token
$offlineToken = $cache['offline_token'] ?? null;
if ($offlineToken && _dhlc_verify_offline_token($offlineToken, DHLC_PRODUCT_SLUG)) {
    // Offline validation passed – update check timestamp to not spam
    if ($cache) {
        $cache['checked_at'] = $now;
        _dhlc_save_cache($cache);
    }
    define('DOHMEYER_LICENSE_ACTIVE', true);
    return;
}

// 4. Nothing worked
_dhlc_die('Keine Verbindung zum Lizenzserver und kein gültiger Offline-Token vorhanden.');
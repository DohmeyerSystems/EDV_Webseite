<?php
/**
 * Fehlversuche begrenzen (Anmeldung, 2FA-Code, Passwort vergessen). Gezählt wird in der Datenbank, nicht in der Sitzung:
 * Eine neue Sitzung oder ein neuer Anmeldeversuch setzt den Zähler nicht zurück. Schlüssel (E-Mail, IP, Konto) werden nur
 * als SHA-256 gespeichert; Einträge älter als ein Tag fallen weg.
 *
 * Grenzen: AUTH_THROTTLE_LIMITS, je Topf [Versuche, Zeitfenster in Sekunden].
 */

const AUTH_THROTTLE_LIMITS = [
    'login_email' => [10, 900],   // falsches Passwort für eine Adresse
    'login_ip'    => [50, 900],   // Fehlversuche einer IP über alle Adressen
    '2fa_user'    => [10, 900],   // falsche 2FA-Codes für ein Konto, über alle Sitzungen
    'reset_email' => [3, 3600],   // Mails „Passwort vergessen“ an eine Adresse
    'reset_ip'    => [10, 3600],
    'ticket_ip'   => [20, 900],   // fehlgeschlagene Ticket-Suchen einer IP (Referenz + E-Mail)
    'ticket_create_ip' => [5, 3600], // neue Tickets ohne Anmeldung je IP
];

function authThrottleEnsureTable($db): void
{
    static $done = false;
    if ($done) return;
    $db->execute("CREATE TABLE IF NOT EXISTS auth_throttle (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        bucket VARCHAR(32) NOT NULL,
        key_hash CHAR(64) NOT NULL,
        created_at DATETIME NOT NULL,
        KEY idx_auth_throttle (bucket, key_hash, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

function authThrottleKey(string $key): string
{
    return hash('sha256', strtolower(trim($key)));
}

/** Ist das Limit des Topfs für diesen Schlüssel erreicht? Bei einem Datenbankfehler: nein (Anmeldung nicht blockieren) */
function authThrottleExceeded(string $bucket, string $key): bool
{
    [$max, $window] = AUTH_THROTTLE_LIMITS[$bucket];
    try {
        $db = getDB();
        authThrottleEnsureTable($db);
        $n = (int) ($db->fetch("SELECT COUNT(*) AS n FROM auth_throttle WHERE bucket = ? AND key_hash = ? AND created_at > DATE_SUB(NOW(), INTERVAL " . (int) $window . " SECOND)",
            [$bucket, authThrottleKey($key)])['n'] ?? 0);
        return $n >= $max;
    } catch (Throwable $e) {
        error_log('[Throttle] ' . $e->getMessage());
        return false;
    }
}

function authThrottleHit(string $bucket, string $key): void
{
    try {
        $db = getDB();
        authThrottleEnsureTable($db);
        $db->execute("INSERT INTO auth_throttle (bucket, key_hash, created_at) VALUES (?, ?, NOW())", [$bucket, authThrottleKey($key)]);
        if (random_int(1, 50) === 1) {
            $db->execute("DELETE FROM auth_throttle WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)");
        }
    } catch (Throwable $e) {
        error_log('[Throttle] ' . $e->getMessage());
    }
}

function authThrottleClear(string $bucket, string $key): void
{
    try {
        $db = getDB();
        authThrottleEnsureTable($db);
        $db->execute("DELETE FROM auth_throttle WHERE bucket = ? AND key_hash = ?", [$bucket, authThrottleKey($key)]);
    } catch (Throwable $e) {
        error_log('[Throttle] ' . $e->getMessage());
    }
}

/** IP für die Begrenzung: nur REMOTE_ADDR, Weiterleitungs-Header setzt der Anfragende selbst */
function authThrottleIp(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

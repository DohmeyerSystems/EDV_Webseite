<?php
/**
 * Geheimnisse verschlüsselt in der Datenbank: 2FA-Schlüssel, Panel-Passwörter (Pterodactyl, Plesk).
 *
 * AES-256-GCM mit DATA_ENCRYPTION_KEY aus der .env (64 Hex-Zeichen, `php -r 'echo bin2hex(random_bytes(32));'`).
 * Gespeichert wird "enc:v1:" + base64(IV 12 | Tag 16 | Chiffrat). Werte ohne dieses Präfix sind alte Klartextwerte und
 * werden unverändert gelesen; verschlüsselt wird beim nächsten Schreiben.
 *
 * Ohne Schlüssel bleibt alles wie bisher im Klartext (Eintrag im Fehlerprotokoll). Den Schlüssel nie ändern oder
 * verlieren: verschlüsselte Werte sind sonst nicht mehr lesbar (2FA dann im Admin zurücksetzen, Panel-Passwörter neu
 * setzen).
 */

const SECRET_BOX_PREFIX = 'enc:v1:';

/** 32-Byte-Schlüssel oder null, wenn keiner eingerichtet ist */
function secretBoxKey(): ?string
{
    $hex = trim((string) ($_ENV['DATA_ENCRYPTION_KEY'] ?? (defined('DATA_ENCRYPTION_KEY') ? DATA_ENCRYPTION_KEY : '')));
    if ($hex === '') {
        return null;
    }
    if (!preg_match('/^[0-9a-fA-F]{64}$/', $hex)) {
        error_log('[secret-box] DATA_ENCRYPTION_KEY muss aus 64 Hex-Zeichen bestehen – Werte bleiben im Klartext.');
        return null;
    }
    return hex2bin($hex);
}

/** Zum Speichern: verschlüsselt, wenn ein Schlüssel eingerichtet ist; leere Werte und null bleiben, wie sie sind */
function secretSeal(?string $plain): ?string
{
    if ($plain === null || $plain === '' || str_starts_with($plain, SECRET_BOX_PREFIX)) {
        return $plain;
    }
    $key = secretBoxKey();
    if ($key === null) {
        static $warned = false;
        if (!$warned) {
            error_log('[secret-box] DATA_ENCRYPTION_KEY fehlt in der .env – Geheimnisse werden im Klartext gespeichert.');
            $warned = true;
        }
        return $plain;
    }
    $iv = random_bytes(12);
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return SECRET_BOX_PREFIX . base64_encode($iv . $tag . $cipher);
}

/** Zum Lesen: entschlüsselt "enc:v1:…", alte Klartextwerte unverändert; '' wenn sich ein Wert nicht öffnen lässt */
function secretOpen(?string $stored): string
{
    $stored = (string) $stored;
    if (!str_starts_with($stored, SECRET_BOX_PREFIX)) {
        return $stored;
    }
    $key = secretBoxKey();
    $raw = base64_decode(substr($stored, strlen(SECRET_BOX_PREFIX)), true);
    if ($key === null || $raw === false || strlen($raw) < 29) {
        error_log('[secret-box] Verschlüsselter Wert lässt sich nicht öffnen (Schlüssel fehlt oder Wert beschädigt).');
        return '';
    }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    if ($plain === false) {
        error_log('[secret-box] Entschlüsseln fehlgeschlagen (anderer Schlüssel?).');
        return '';
    }
    return $plain;
}

/**
 * Ersatzcode der 2FA zum Speichern: bcrypt statt Klartext. Die Codes werden nur einmal angezeigt und danach nur
 * verglichen; ohne Schlüssel, damit sie auch nach einem neuen DATA_ENCRYPTION_KEY gültig bleiben. Kosten 8 (etwa 15 ms):
 * geprüft werden höchstens 8 Codes, und nur wenn der App-Code nicht passt.
 */
function backupCodeHash(string $code): string
{
    return 'b:' . password_hash(strtoupper(trim($code)), PASSWORD_BCRYPT, ['cost' => 8]);
}

/** Passt der eingegebene Code zu einem gespeicherten (bcrypt "b:…" oder alter Klartext)? */
function backupCodeMatches(string $input, string $stored): bool
{
    $input = strtoupper(trim($input));
    if ($input === '') return false;
    return str_starts_with($stored, 'b:') ? password_verify($input, substr($stored, 2)) : hash_equals($stored, $input);
}

/**
 * secretSeal() für eine Spalte, die zu kurz sein könnte (ältere Tabellen ohne Schema im Repository): Ist sie kürzer als
 * 255 Zeichen, wird sie einmal auf VARCHAR(255) erweitert; klappt das nicht, bleibt der Wert im Klartext.
 */
function secretSealFor(PDO $pdo, string $table, string $column, ?string $plain): ?string
{
    static $ready = [];
    $k = "$table.$column";
    if (!isset($ready[$k])) {
        try {
            $stmt = $pdo->prepare("SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS
                                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
            $stmt->execute([$table, $column]);
            $col = $stmt->fetch(PDO::FETCH_ASSOC);
            $ok = $col && (stripos((string) $col['DATA_TYPE'], 'text') !== false || (int) $col['CHARACTER_MAXIMUM_LENGTH'] >= 255);
            if ($col && !$ok && preg_match('/^\w+$/', $table . $column)) {
                $pdo->exec("ALTER TABLE `$table` MODIFY `$column` VARCHAR(255) NULL");
                $ok = true;
            }
            $ready[$k] = $ok;
        } catch (\Throwable $e) {
            error_log("[secret-box] Spalte $k: " . $e->getMessage());
            $ready[$k] = false;
        }
    }
    return $ready[$k] ? secretSeal($plain) : $plain;
}

<?php
/**
 * Sicherheitsprotokoll: Einträge älter als SECURITY_LOG_RETENTION_DAYS (90 Tage) löschen. Täglich.
 * Aufruf per CLI oder per HTTP mit CRON_SECRET (?secret= oder Header X-Cron-Secret).
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/security-log.php';

if (php_sapi_name() !== 'cli') {
    $cronSecret = getenv('CRON_SECRET') ?: ($_ENV['CRON_SECRET'] ?? (defined('CRON_SECRET') ? CRON_SECRET : ''));
    $providedSecret = $_GET['secret'] ?? $_SERVER['HTTP_X_CRON_SECRET'] ?? '';
    if ($cronSecret === '' || $providedSecret === '' || !hash_equals($cronSecret, $providedSecret)) {
        http_response_code(403);
        die('Unauthorized');
    }
    header('Content-Type: text/plain; charset=utf-8');
}

try {
    $deleted = securityLogPrune(getDB());
    echo '[' . date('Y-m-d H:i:s') . "] Sicherheitsprotokoll: $deleted Einträge älter als " . SECURITY_LOG_RETENTION_DAYS . " Tage gelöscht\n";
} catch (\Throwable $e) {
    error_log('Sicherheitsprotokoll aufräumen: ' . $e->getMessage());
    echo "Fehler beim Aufräumen des Sicherheitsprotokolls\n";
    exit(1);
}

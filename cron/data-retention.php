<?php
/**
 * Löschfristen aus der Datenschutzerklärung (§ „Speicherdauer“) umsetzen. Täglich.
 *   - Cookie-Einwilligungen (cookie_consent): 3 Jahre nach der letzten Änderung
 *   - Support-Tickets mit Nachrichten und Anhängen: 3 Jahre nach Abschluss (Status erledigt/geschlossen, letzte Änderung)
 *   - Kündigungserklärungen (contract_cancellations): 3 Jahre ab Ende des Jahres, in dem der Vertrag endet
 * Das Sicherheitsprotokoll (90 Tage) räumt cron/security-log-cleanup.php auf.
 * Aufruf per CLI oder per HTTP mit CRON_SECRET (?secret= oder Header X-Cron-Secret). --dry-run zählt nur.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (php_sapi_name() !== 'cli') {
    $cronSecret = getenv('CRON_SECRET') ?: ($_ENV['CRON_SECRET'] ?? (defined('CRON_SECRET') ? CRON_SECRET : ''));
    $providedSecret = $_GET['secret'] ?? $_SERVER['HTTP_X_CRON_SECRET'] ?? '';
    if ($cronSecret === '' || $providedSecret === '' || !hash_equals($cronSecret, $providedSecret)) {
        http_response_code(403);
        die('Unauthorized');
    }
    header('Content-Type: text/plain; charset=utf-8');
}

const RETENTION_YEARS = 3;
$dryRun = in_array('--dry-run', $argv ?? [], true);
$db = getDB();
$log = fn(string $msg) => print('[' . date('Y-m-d H:i:s') . '] ' . $msg . ($dryRun ? ' (Probelauf)' : '') . "\n");
$failed = false;

/** Tabelle fehlt (Funktion nie genutzt): nichts zu tun */
$tableExists = fn(string $t) => (bool) $db->fetch("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?", [$t]);

try {
    if ($tableExists('cookie_consent')) {
        $where = "COALESCE(updated_at, created_at) < NOW() - INTERVAL " . RETENTION_YEARS . " YEAR";
        $n = (int) $db->fetch("SELECT COUNT(*) AS n FROM cookie_consent WHERE $where")['n'];
        if (!$dryRun && $n) $db->execute("DELETE FROM cookie_consent WHERE $where");
        $log("Cookie-Einwilligungen: $n gelöscht");
    }
} catch (Throwable $e) { $failed = true; error_log('[Löschfristen] Einwilligungen: ' . $e->getMessage()); }

try {
    if ($tableExists('support_tickets')) {
        $ids = array_column($db->fetchAll("SELECT id FROM support_tickets
            WHERE status IN ('resolved', 'closed') AND updated_at < NOW() - INTERVAL " . RETENTION_YEARS . " YEAR"), 'id');
        $files = 0;
        if (!$dryRun && $ids) {
            $in = implode(',', array_map('intval', $ids));
            if ($tableExists('support_ticket_attachments')) {
                $dir = realpath(__DIR__ . '/../uploads/tickets');
                foreach ($db->fetchAll("SELECT stored_name FROM support_ticket_attachments WHERE ticket_id IN ($in)") as $a) {
                    $path = $dir ? $dir . '/' . basename((string) $a['stored_name']) : null;
                    if ($path && is_file($path) && @unlink($path)) $files++;
                }
                $db->execute("DELETE FROM support_ticket_attachments WHERE ticket_id IN ($in)");
            }
            if ($tableExists('support_ticket_messages')) $db->execute("DELETE FROM support_ticket_messages WHERE ticket_id IN ($in)");
            $db->execute("DELETE FROM support_tickets WHERE id IN ($in)");
        }
        $log('Support-Tickets: ' . count($ids) . " gelöscht, $files Anhänge");
    }
} catch (Throwable $e) { $failed = true; error_log('[Löschfristen] Tickets: ' . $e->getMessage()); }

try {
    if ($tableExists('contract_cancellations')) {
        // Offene Kündigungen bleiben, bis sie erledigt sind
        $where = "status <> 'open' AND YEAR(COALESCE(effective_date, received_at)) + " . RETENTION_YEARS . " < YEAR(CURDATE())";
        $n = (int) $db->fetch("SELECT COUNT(*) AS n FROM contract_cancellations WHERE $where")['n'];
        if (!$dryRun && $n) $db->execute("DELETE FROM contract_cancellations WHERE $where");
        $log("Kündigungserklärungen: $n gelöscht");
    }
} catch (Throwable $e) { $failed = true; error_log('[Löschfristen] Kündigungen: ' . $e->getMessage()); }

if ($failed) {
    echo "Fehler beim Löschen, Details im Fehlerprotokoll\n";
    exit(1);
}

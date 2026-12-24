<?php
/**
 * Cron Job – Wartungsverträge in DocuSeal nachhalten (includes/contract-documents.php)
 *
 * - offene Verträge mit DocuSeal abgleichen (falls ein Webhook verloren ging),
 * - Kunden nach 3 und 7 Tagen an die Unterschrift erinnern (DocuSeal schickt die Einladung erneut),
 * - nach 14 Tagen ohne Unterschrift einmal den Admin benachrichtigen,
 * - nicht unterschriebene Einladungen nach 6 Monaten in DocuSeal archivieren und hier löschen
 *   (Löschfrist der Datenschutzerklärung; abgelehnte und gescheiterte ebenso).
 *
 * Schedule: täglich, z. B.
 *   23 9 * * * php /path/to/project/cron/contract-reminders.php
 * Optionen: --dry-run (nur anzeigen)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/contract-documents.php';

if (php_sapi_name() !== 'cli') {
    $secret = defined('CRON_SECRET') ? CRON_SECRET : '';
    $given  = $_GET['secret'] ?? $_SERVER['HTTP_X_CRON_SECRET'] ?? '';
    if ($secret === '' || $given === '' || !hash_equals($secret, $given)) {
        http_response_code(403);
        exit('Unauthorized');
    }
    header('Content-Type: text/plain; charset=utf-8');
}
$dryRun = php_sapi_name() === 'cli' && in_array('--dry-run', array_slice($argv ?? [], 1), true);

echo '[' . date('Y-m-d H:i:s') . '] Wartungsverträge' . ($dryRun ? ' (Probelauf)' : '') . "\n";
if (!contractDocsConfigured()) {
    echo "DocuSeal ist nicht konfiguriert – übersprungen.\n";
    exit(0);
}
contractDocsEnsureTable();
$db = getDB();
$api = new DocusealService();
$days = fn(?string $since) => $since ? (int) floor((time() - strtotime($since)) / 86400) : 0;

// 1. Abgleich und Erinnerungen
$open = $db->fetchAll("SELECT * FROM contract_documents WHERE status IN ('provider', 'sent', 'opened') AND docuseal_submission_id IS NOT NULL ORDER BY id");
foreach ($open as $doc) {
    $doc = $dryRun ? $doc : (contractDocSync((int) $doc['id']) ?? $doc);
    $label = 'Vertrag ' . $doc['id'] . ' (' . $doc['status'] . ')';
    if (!in_array($doc['status'], ['sent', 'opened'], true)) {
        echo "$label: " . ($doc['status'] === 'provider' ? 'wartet auf Ihre Unterschrift' : 'erledigt') . "\n";
        continue;
    }
    $age = $days($doc['sent_at'] ?: $doc['created_at']);
    $due = (int) $doc['reminders_sent'] < count(CONTRACT_DOC_REMIND_DAYS) && $age >= CONTRACT_DOC_REMIND_DAYS[(int) $doc['reminders_sent']];
    if ($due && $doc['customer_submitter_id']) {
        echo "$label: {$age} Tage offen, Erinnerung " . ((int) $doc['reminders_sent'] + 1) . "\n";
        if (!$dryRun) {
            $r = $api->resendInvitation((int) $doc['customer_submitter_id']);
            if ($r['success']) {
                $db->execute("UPDATE contract_documents SET reminders_sent = reminders_sent + 1 WHERE id = ?", [$doc['id']]);
            } else {
                echo "  Fehler: {$r['error']}\n";
            }
        }
    }
    if ($age >= CONTRACT_DOC_ADMIN_DAYS && !$doc['admin_notified_at']) {
        echo "$label: {$age} Tage ohne Unterschrift, Hinweis an den Admin\n";
        if (!$dryRun) {
            contractDocNotifyAdmin('Wartungsvertrag seit ' . $age . ' Tagen nicht unterschrieben',
                'Vertrag ' . (int) $doc['id'] . ($doc['subscription_id'] ? ' (Abo ' . (int) $doc['subscription_id'] . ')' : '')
                . ' ist trotz zwei Erinnerungen nicht unterschrieben. Bitte beim Kunden nachfragen; ohne Vertrag mit AVV keine Arbeiten an personenbezogenen Daten.',
                SITE_URL . '/admin/vertraege');
            $db->execute("UPDATE contract_documents SET admin_notified_at = ? WHERE id = ?", [date("Y-m-d H:i:s"), $doc["id"]]);
        }
    }
}

// 2. Alte, nicht unterschriebene löschen
$old = $db->fetchAll("SELECT id, status, docuseal_submission_id FROM contract_documents
                      WHERE status <> 'signed' AND created_at < NOW() - INTERVAL " . (int) CONTRACT_DOC_KEEP_UNSIGNED_MONTHS . " MONTH");
foreach ($old as $doc) {
    echo 'Vertrag ' . $doc['id'] . ' (' . $doc['status'] . '): älter als ' . CONTRACT_DOC_KEEP_UNSIGNED_MONTHS . " Monate, wird gelöscht\n";
    if ($dryRun) continue;
    if ($doc['docuseal_submission_id']) {
        $r = $api->archiveSubmission((int) $doc['docuseal_submission_id']);
        if (!$r['success'] && ($r['status'] ?? 0) !== 404) {
            echo "  DocuSeal: {$r['error']} – bleibt bis zum nächsten Lauf\n";
            continue;
        }
    }
    $db->execute("DELETE FROM contract_documents WHERE id = ?", [$doc['id']]);
}

echo 'Fertig: ' . count($open) . ' offen, ' . count($old) . " gelöscht.\n";

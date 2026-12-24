<?php
/**
 * DocuSeal-Webhook für Verträge (includes/contract-documents.php).
 *
 * In DocuSeal unter /settings/webhooks als Adresse eintragen: https://<Website>/api/webhook/docuseal.php,
 * Ereignisse form.viewed, form.completed, form.declined, submission.completed. Ist DOCUSEAL_WEBHOOK_SECRET gesetzt,
 * dort einen geheimen Header X-Docuseal-Secret mit demselben Wert hinzufügen.
 *
 * Aus der Meldung zählt nur die Nummer der Einreichung: Den Stand und die PDFs holt die Website selbst über die API.
 * Eine gefälschte Meldung kann deshalb höchstens eine Abfrage auslösen. Der Cron-Job cron/contract-reminders.php
 * gleicht ohnehin regelmäßig ab, falls eine Meldung verloren geht.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/contract-documents.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}
$secret = defined('DOCUSEAL_WEBHOOK_SECRET') ? (string) DOCUSEAL_WEBHOOK_SECRET : '';
if ($secret !== '' && !hash_equals($secret, (string) ($_SERVER['HTTP_X_DOCUSEAL_SECRET'] ?? ''))) {
    http_response_code(401);
    exit('Unauthorized');
}

$event = json_decode((string) file_get_contents('php://input'), true);
$data = is_array($event['data'] ?? null) ? $event['data'] : [];
// submission.* liefert die Einreichung selbst, form.* einen Unterzeichner mit submission_id
$submissionId = (int) (str_starts_with((string) ($event['event_type'] ?? ''), 'submission.') ? ($data['id'] ?? 0) : ($data['submission_id'] ?? 0));
if ($submissionId <= 0) {
    http_response_code(200);
    exit('ignored');
}

try {
    contractDocsEnsureTable();
    $doc = getDB()->fetch("SELECT id FROM contract_documents WHERE docuseal_submission_id = ?", [$submissionId]);
    if (!$doc) {
        http_response_code(200);
        exit('unknown submission');
    }
    $updated = contractDocSync((int) $doc['id']);
    http_response_code(200);
    echo 'ok ' . ($updated['status'] ?? '?');
} catch (Throwable $e) {
    error_log('[DocuSeal Webhook] ' . $e->getMessage());
    // 500: DocuSeal stellt die Meldung erneut zu
    http_response_code(500);
    echo 'error';
}

<?php
/**
 * Lexware Invoice PDF – always downloads binary PDF directly from Lexware API.
 */
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/LexwareService.php';

if (!isLoggedIn()) {
    http_response_code(401);
    exit('Nicht autorisiert');
}

$invoiceId = $_GET['id'] ?? null;

if (!$invoiceId) {
    http_response_code(400);
    exit('Fehlende Rechnungs-ID');
}

if (!defined('LEXWARE_API_KEY') || empty(LEXWARE_API_KEY)) {
    http_response_code(500);
    exit('Lexware nicht konfiguriert');
}

$db  = getDB();
$uid = $_SESSION['user_id'];

// ── Ownership check ──────────────────────────────────────────────────────────
// Three independent paths – first match wins.
//
// Path A: manual_invoices table (admin-assigned invoices)
$userEmailRow = $db->fetch("SELECT email, lexware_contact_id FROM users WHERE id = ?", [$uid]);
$userEmail    = $userEmailRow['email']            ?? null;

$manualInvoice     = $db->fetch(
    "SELECT id FROM manual_invoices
     WHERE lexware_invoice_id = ?
       AND (user_id = ? OR customer_email = ?)",
    [$invoiceId, $uid, $userEmail]
);
$verifiedViaManual = !empty($manualInvoice);

// Path B: subscription invoice – invoices table joined to licenses.user_id
// Covers license-based recurring invoices created by the cron job.
$verifiedViaSubscription = false;
if (!$verifiedViaManual) {
    $subInvoice = $db->fetch(
        "SELECT i.id FROM invoices i
         JOIN licenses l ON l.id = i.license_id
         WHERE i.lexware_invoice_id = ?
           AND l.user_id = ?
           AND i.license_id IS NOT NULL",
        [$invoiceId, $uid]
    );
    $verifiedViaSubscription = !empty($subInvoice);
}

// Path C: regular order-based invoice – verify via stored Lexware contactId
$userContactId = null;
if (!$verifiedViaManual && !$verifiedViaSubscription) {
    $userContactId = $userEmailRow['lexware_contact_id'] ?? null;

    if (!$userContactId) {
        http_response_code(403);
        exit('Kein Zugriff auf diese Rechnung');
    }
}
// ─────────────────────────────────────────────────────────────────────────────

try {
    $lexware = new LexwareService();

    // For order-based invoices (Path C): verify contactId against Lexware
    if (!$verifiedViaManual && !$verifiedViaSubscription) {
        $invoiceResult = $lexware->getInvoice($invoiceId);
        if (!$invoiceResult['success']) {
            http_response_code(404);
            exit('Rechnung nicht gefunden');
        }
        $invoiceContactId = $invoiceResult['data']['address']['contactId'] ?? null;
        if ($invoiceContactId !== $userContactId) {
            error_log("Lexware PDF access denied: invoice contact $invoiceContactId != user contact $userContactId (uid=$uid)");
            http_response_code(403);
            exit('Zugriff verweigert');
        }
    }

    // Always download binary PDF directly from Lexware API
    $pdfResult = $lexware->downloadInvoicePdf($invoiceId);

    if ($pdfResult['success'] && !empty($pdfResult['content'])) {
        $filename = $pdfResult['filename'] ?? 'Rechnung.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdfResult['content']));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: private');
        echo $pdfResult['content'];
        exit;
    }

    error_log('Lexware PDF download failed for invoice: ' . $invoiceId . ' – ' . ($pdfResult['error'] ?? 'unknown'));
    http_response_code(502);
    exit('PDF konnte nicht von Lexware geladen werden. Bitte versuche es später erneut.');

} catch (Exception $e) {
    error_log('Lexware invoice PDF error: ' . $e->getMessage());
    http_response_code(500);
    exit('Fehler: ' . $e->getMessage());
}
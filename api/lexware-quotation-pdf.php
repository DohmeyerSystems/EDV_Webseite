<?php
/**
 * Lexware Quotation PDF / Document Link
 * Redirects to Lexware document view or downloads PDF
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/LexwareService.php';

// Ensure user is logged in
if (!isLoggedIn()) {
    http_response_code(401);
    exit('Nicht autorisiert');
}

$quotationId = $_GET['id'] ?? null;

if (!$quotationId) {
    http_response_code(400);
    exit('Fehlende Angebots-ID');
}

// Check Lexware configuration
if (!defined('LEXWARE_API_KEY') || empty(LEXWARE_API_KEY)) {
    http_response_code(500);
    exit('Lexware nicht konfiguriert');
}

$db = getDB();

// Verify the quotation belongs to this user (check orders table)
$order = $db->fetch(
    "SELECT id FROM orders WHERE lexware_quotation_id = ? AND user_id = ?",
    [$quotationId, $_SESSION['user_id']]
);

if (!$order) {
    http_response_code(403);
    exit('Zugriff verweigert');
}

try {
    $lexwareService = new LexwareService();

    // Get quotation details
    $quotationResult = $lexwareService->getQuotation($quotationId);

    if (!$quotationResult['success']) {
        error_log('Lexware quotation not found: ' . $quotationId . ' - ' . json_encode($quotationResult));
        http_response_code(404);
        exit('Angebot nicht gefunden');
    }

    // Check if quotation has a document link
    $documentLink = $quotationResult['data']['files']['documentLink'] ?? null;

    if ($documentLink) {
        // Redirect to the Lexware document link
        header('Location: ' . $documentLink);
        exit;
    }

    // Try to download PDF directly
    $pdfResult = $lexwareService->getQuotationPdf($quotationId);

    if ($pdfResult['success'] && !empty($pdfResult['content'])) {
        // Send PDF headers
        $filename = $pdfResult['filename'] ?? 'Angebot.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdfResult['content']));
        header('Cache-Control: private, max-age=0, must-revalidate');

        echo $pdfResult['content'];
        exit;
    }

    // If all else fails, show error with quotation details
    error_log('Lexware PDF not available for quotation: ' . $quotationId);
    http_response_code(500);

    // Show a simple HTML page with quotation info
    $quotationNumber = $quotationResult['data']['voucherNumber'] ?? 'Unbekannt';
    $quotationDate = $quotationResult['data']['voucherDate'] ?? '';
    $totalAmount = $quotationResult['data']['totalGrossAmount'] ?? $quotationResult['data']['totalAmount'] ?? 0;

    echo '<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>Angebot ' . htmlspecialchars($quotationNumber) . '</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 40px; max-width: 600px; margin: 0 auto; }
        .card { background: #f9f9f9; border-radius: 8px; padding: 24px; }
        h1 { color: #333; }
        .info { margin: 16px 0; }
        .label { color: #666; }
        .value { font-weight: bold; }
        .note { background: #fff3cd; padding: 12px; border-radius: 4px; margin-top: 20px; }
    </style>
</head>
<body>
    <div class="card">
        <h1>Angebot ' . htmlspecialchars($quotationNumber) . '</h1>
        <div class="info">
            <span class="label">Datum:</span>
            <span class="value">' . htmlspecialchars($quotationDate) . '</span>
        </div>
        <div class="info">
            <span class="label">Betrag:</span>
            <span class="value">' . number_format((float)$totalAmount, 2, ',', '.') . ' €</span>
        </div>
        <div class="note">
            <strong>Hinweis:</strong> Das PDF-Dokument konnte nicht geladen werden.
            Bitte kontaktieren Sie uns, um das Angebot per E-Mail zu erhalten.
        </div>
    </div>
</body>
</html>';
    exit;

} catch (Exception $e) {
    error_log('Lexware quotation PDF error: ' . $e->getMessage());
    http_response_code(500);
    exit('Fehler beim Laden des Angebots: ' . $e->getMessage());
}
<?php
/**
 * Invoice Payment API Endpoint
 * Initiates a Mollie payment for a Lexware invoice
 */

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/LexwareService.php';

// Check if this is an AJAX request
$isAjax = !empty($_GET['ajax']) ||
          (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
          (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

// Helper function to return JSON error for AJAX requests
function sendJsonError($message, $httpCode = 400) {
    http_response_code($httpCode);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => $message]);
    exit;
}

// Helper function to return JSON success for AJAX requests
function sendJsonSuccess($checkoutUrl) {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'checkout_url' => $checkoutUrl]);
    exit;
}

// Helper function to show error page
function showPaymentError($title, $message, $details = null) {
    global $isAjax;

    // For AJAX requests, return JSON error
    if ($isAjax) {
        sendJsonError($message);
    }
    ?>
    <!DOCTYPE html>
    <html lang="de">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Zahlungsfehler - Dohmeyer Systems</title>
        <script src="https://cdn.tailwindcss.com"></script>
    </head>
    <body class="bg-gray-100 min-h-screen flex items-center justify-center p-4">
        <div class="bg-white rounded-lg shadow-lg max-w-md w-full p-6">
            <div class="text-center">
                <div class="mx-auto flex items-center justify-center h-12 w-12 rounded-full bg-red-100 mb-4">
                    <svg class="h-6 w-6 text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                </div>
                <h2 class="text-xl font-bold text-gray-900 mb-2"><?php echo htmlspecialchars($title); ?></h2>
                <p class="text-gray-600 mb-4"><?php echo htmlspecialchars($message); ?></p>
                <?php if ($details && defined('DEBUG') && DEBUG): ?>
                <div class="bg-gray-100 rounded p-3 text-left text-xs text-gray-700 mb-4 overflow-auto max-h-40">
                    <pre><?php echo htmlspecialchars($details); ?></pre>
                </div>
                <?php endif; ?>
                <a href="/dashboard/invoices" class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                    </svg>
                    Zurück zu Rechnungen
                </a>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// Ensure user is logged in
if (!isLoggedIn()) {
    if ($isAjax) {
        sendJsonError('Nicht angemeldet', 401);
    }
    header('Location: /login?redirect=' . urlencode('/dashboard/invoices'));
    exit;
}

$lexwareInvoiceId = $_GET['lexware_id'] ?? $_GET['id'] ?? null;

if (!$lexwareInvoiceId) {
    showPaymentError('Fehlende Rechnung', 'Keine Rechnungs-ID angegeben.');
}

$db = getDB();

// Get user's Lexware contact ID to verify ownership
$user = $db->fetch("SELECT id, lexware_contact_id, email FROM users WHERE id = ?", [$_SESSION['user_id']]);
$userContactId = $user['lexware_contact_id'] ?? null;

if (!$userContactId) {
    showPaymentError('Kein Lexware-Konto', 'Ihr Benutzerkonto ist nicht mit Lexware verknüpft.');
}

// Check Lexware configuration
if (!defined('LEXWARE_API_KEY') || empty(LEXWARE_API_KEY)) {
    showPaymentError('Konfigurationsfehler', 'Lexware ist nicht konfiguriert. Bitte kontaktieren Sie den Support.');
}

// Check Mollie API key
$mollieApiKey = defined('MOLLIE_API_KEY') ? MOLLIE_API_KEY : '';
if (empty($mollieApiKey)) {
    error_log('Mollie API key not configured');
    showPaymentError('Zahlungssystem nicht verfügbar', 'Das Zahlungssystem ist derzeit nicht konfiguriert.');
}

try {
    $lexwareService = new LexwareService();

    // Get invoice from Lexware
    $invoiceResult = $lexwareService->getInvoice($lexwareInvoiceId);

    if (!$invoiceResult['success']) {
        error_log('Lexware invoice not found: ' . $lexwareInvoiceId . ' - ' . json_encode($invoiceResult));
        showPaymentError('Rechnung nicht gefunden', 'Die angeforderte Rechnung konnte nicht gefunden werden.', json_encode($invoiceResult, JSON_PRETTY_PRINT));
    }

    $lexwareInvoice = $invoiceResult['data'];

    // Verify the invoice belongs to this contact
    $invoiceContactId = $lexwareInvoice['address']['contactId'] ?? null;
    if ($invoiceContactId !== $userContactId) {
        error_log("Invoice access denied: invoice contact $invoiceContactId != user contact $userContactId");
        showPaymentError('Zugriff verweigert', 'Sie haben keinen Zugriff auf diese Rechnung.');
    }

    // Check if invoice is already paid
    $voucherStatus = $lexwareInvoice['voucherStatus'] ?? '';
    if (in_array($voucherStatus, ['paid', 'paidoff'])) {
        showPaymentError('Bereits bezahlt', 'Diese Rechnung wurde bereits bezahlt.');
    }

    // Check if invoice can be paid
    if (!in_array($voucherStatus, ['open', 'overdue'])) {
        showPaymentError('Ungültiger Status', 'Diese Rechnung kann nicht bezahlt werden (Status: ' . $voucherStatus . ').');
    }

    // Get invoice amount
    $totalAmount = 0;
    if (!empty($lexwareInvoice['totalGrossAmount'])) {
        $totalAmount = floatval($lexwareInvoice['totalGrossAmount']);
    } elseif (!empty($lexwareInvoice['totalPrice']['grossAmount'])) {
        $totalAmount = floatval($lexwareInvoice['totalPrice']['grossAmount']);
    } elseif (!empty($lexwareInvoice['totalPrice']['totalGrossAmount'])) {
        $totalAmount = floatval($lexwareInvoice['totalPrice']['totalGrossAmount']);
    }

    if ($totalAmount <= 0) {
        showPaymentError('Ungültiger Betrag', 'Der Rechnungsbetrag ist ungültig.', 'Betrag: ' . $totalAmount);
    }

    $invoiceNumber = $lexwareInvoice['voucherNumber'] ?? $lexwareInvoiceId;
    $invoiceTitle = $lexwareInvoice['title'] ?? 'Rechnung';

    // Create Mollie payment
    $amount = number_format($totalAmount, 2, '.', '');
    $description = 'Rechnung ' . $invoiceNumber . ' - ' . $invoiceTitle;

    $paymentData = [
        'amount' => [
            'currency' => 'EUR',
            'value' => $amount
        ],
        'description' => $description,
        'redirectUrl' => SITE_URL . '/dashboard/invoices?payment=success&invoice=' . urlencode($invoiceNumber),
        'webhookUrl' => SITE_URL . '/api/webhook/mollie.php',
        'metadata' => [
            'lexware_invoice_id' => $lexwareInvoiceId,
            'invoice_number' => $invoiceNumber,
            'user_id' => $_SESSION['user_id'],
            'type' => 'lexware_invoice_payment'
        ]
    ];

    error_log('Creating Mollie payment: ' . json_encode($paymentData));

    // Make Mollie API request
    $ch = curl_init('https://api.mollie.com/v2/payments');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($paymentData));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $mollieApiKey,
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($curlError) {
        error_log('Mollie cURL error: ' . $curlError);
        showPaymentError('Verbindungsfehler', 'Verbindung zum Zahlungsanbieter fehlgeschlagen.', $curlError);
    }

    if ($httpCode !== 201) {
        error_log('Mollie payment creation failed (HTTP ' . $httpCode . '): ' . $response);
        $errorData = json_decode($response, true);
        $errorMessage = $errorData['detail'] ?? $errorData['title'] ?? 'Unbekannter Fehler';
        showPaymentError('Zahlung fehlgeschlagen', $errorMessage, "HTTP $httpCode: $response");
    }

    $molliePayment = json_decode($response, true);

    if (!isset($molliePayment['_links']['checkout']['href'])) {
        error_log('Mollie checkout URL not found in response: ' . $response);
        showPaymentError('Zahlung fehlgeschlagen', 'Keine Checkout-URL erhalten.', $response);
    }

    error_log("Mollie payment created for Lexware invoice $invoiceNumber: " . $molliePayment['id']);

    $checkoutUrl = $molliePayment['_links']['checkout']['href'];

    // For AJAX requests, return JSON with checkout URL
    if ($isAjax) {
        sendJsonSuccess($checkoutUrl);
    }

    // Redirect to Mollie checkout (for non-AJAX requests)
    header('Location: ' . $checkoutUrl);
    exit;

} catch (Exception $e) {
    error_log('Invoice payment error: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
    showPaymentError('Fehler', 'Ein unerwarteter Fehler ist aufgetreten: ' . $e->getMessage(), $e->getTraceAsString());
}
<?php
/**
 * Invoice Payment API Endpoint
 * Initiates a Stripe Checkout payment for an invoice from the accounting system (Haben)
 */

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';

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
        <link rel="stylesheet" href="/assets/css/tailwind.css">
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

$invoiceId = $_GET['id'] ?? null;

if (!$invoiceId) {
    showPaymentError('Fehlende Rechnung', 'Keine Rechnungs-ID angegeben.');
}

require_once __DIR__ . '/../includes/payment-handlers.php';
if (!stripeConfigured()) {
    error_log('Stripe not configured');
    showPaymentError('Zahlungssystem nicht verfügbar', 'Das Zahlungssystem ist derzeit nicht konfiguriert.');
}

try {
    // Rechnung aus der Buchhaltung (Haben): gehört sie dem Nutzer, ist sie offen, welcher Betrag?
    $payable = habenPayableInvoice($invoiceId, $_SESSION['user_id']);
    if (!$payable['ok']) {
        showPaymentError($payable['error'][0], $payable['error'][1]);
    }

    $checkout = paymentCheckoutForHabenInvoice($payable, $_SESSION['user_id']);
    if (!$checkout['success']) {
        showPaymentError('Zahlung fehlgeschlagen', 'Die Zahlung konnte nicht gestartet werden.', $checkout['error'] ?? '');
    }
    $checkoutUrl = $checkout['url'];

    // For AJAX requests, return JSON with checkout URL
    if ($isAjax) {
        sendJsonSuccess($checkoutUrl);
    }

    // Redirect to Stripe Checkout (for non-AJAX requests)
    header('Location: ' . $checkoutUrl);
    exit;

} catch (Exception $e) {
    error_log('Invoice payment error: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
    showPaymentError('Fehler', 'Ein unerwarteter Fehler ist aufgetreten: ' . $e->getMessage(), $e->getTraceAsString());
}
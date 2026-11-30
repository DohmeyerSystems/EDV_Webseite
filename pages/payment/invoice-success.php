<?php
/**
 * Invoice Payment Success Page
 * Handles the return from Stripe Checkout after an invoice payment
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/functions.php';

$invoiceId = $_GET['invoice'] ?? null;
$invoiceNumber = $_GET['invoice_number'] ?? null;

// Debug logging
error_log("Invoice payment success page called - invoice_id: $invoiceId, invoice_number: $invoiceNumber");
error_log("GET params: " . print_r($_GET, true));

if (!$invoiceId) {
    header('Location: /dashboard/invoices?error=missing_invoice');
    exit;
}

// Ensure user is logged in
if (!isLoggedIn()) {
    header('Location: /login?redirect=' . urlencode('/payment/invoice-success?invoice=' . $invoiceId));
    exit;
}

$message = '';
$messageType = 'info';
$order = null;
$paymentStatus = 'unknown';

try {
    require_once __DIR__ . '/../../includes/payment-handlers.php';
    // Stand bei Stripe prüfen; ist sie bezahlt, verarbeitet derselbe Handler wie der Webhook sie gleich mit
    $state = paymentCheckReturn($_GET['session_id'] ?? null, 'haben_invoice', 'haben_invoice_id', (string) $invoiceId);

    $db = getDB();
    $stmt = $db->prepare("
        SELECT o.*, c.first_name, c.last_name, c.email as customer_email
        FROM orders o
        LEFT JOIN customer_info c ON o.id = c.order_id
        WHERE o.haben_invoice_id = ?
    ");
    $stmt->execute([$invoiceId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($state === 'paid' || ($order && $order['status'] === 'paid')) {
        $message = 'Zahlung erfolgreich! Ihre Rechnung wurde bezahlt.';
        $messageType = 'success';
        $paymentStatus = 'paid';
    } elseif ($state === 'failed') {
        $message = 'Zahlung fehlgeschlagen oder abgebrochen. Bitte versuchen Sie es erneut.';
        $messageType = 'error';
        $paymentStatus = 'failed';
    } else {
        // SEPA-Lastschrift: Die Bestätigung kommt erst nach einigen Tagen über den Webhook
        $message = 'Zahlung wird bearbeitet. Sie erhalten eine Bestätigung per E-Mail.';
        $messageType = 'info';
        $paymentStatus = 'pending';
    }
} catch (Exception $e) {
    error_log('Invoice payment success page error: ' . $e->getMessage());
    $message = 'Fehler beim Überprüfen des Zahlungsstatus.';
    $messageType = 'error';
}

$pageTitle = 'Zahlungsbestätigung - Dohmeyer Systems';
$pageDescription = 'Zahlungsbestätigung für Ihre Rechnung bei Dohmeyer Systems.';

ob_start();
?>

<div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="text-center mb-8">
        <?php if ($paymentStatus === 'paid'): ?>
            <div class="mx-auto flex items-center justify-center h-16 w-16 rounded-full bg-green-100 mb-4">
                <svg class="h-10 w-10 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
            </div>
            <h1 class="text-3xl font-bold text-gray-900">Zahlung erfolgreich!</h1>
        <?php elseif ($paymentStatus === 'failed'): ?>
            <div class="mx-auto flex items-center justify-center h-16 w-16 rounded-full bg-red-100 mb-4">
                <svg class="h-10 w-10 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </div>
            <h1 class="text-3xl font-bold text-gray-900">Zahlung fehlgeschlagen</h1>
        <?php else: ?>
            <div class="mx-auto flex items-center justify-center h-16 w-16 rounded-full bg-blue-100 mb-4">
                <svg class="h-10 w-10 text-blue-600 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
            </div>
            <h1 class="text-3xl font-bold text-gray-900">Zahlung wird verarbeitet</h1>
        <?php endif; ?>
    </div>

    <?php if ($message): ?>
        <div class="mb-8 rounded-lg p-4 <?php
            echo $messageType === 'success' ? 'bg-green-50 border border-green-200' :
                ($messageType === 'error' ? 'bg-red-50 border border-red-200' : 'bg-blue-50 border border-blue-200');
        ?>">
            <div class="flex">
                <?php if ($messageType === 'success'): ?>
                    <svg class="h-5 w-5 text-green-400 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                <?php elseif ($messageType === 'error'): ?>
                    <svg class="h-5 w-5 text-red-400 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                <?php else: ?>
                    <svg class="h-5 w-5 text-blue-400 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                <?php endif; ?>
                <div class="text-sm <?php
                    echo $messageType === 'success' ? 'text-green-800' :
                        ($messageType === 'error' ? 'text-red-800' : 'text-blue-800');
                ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($order): ?>
        <div class="bg-white shadow rounded-lg p-6 mb-6">
            <h2 class="text-xl font-semibold text-gray-900 mb-4">Rechnungsdetails</h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <?php if ($invoiceNumber): ?>
                <div>
                    <dt class="text-sm font-medium text-gray-500">Rechnungsnummer</dt>
                    <dd class="text-sm text-gray-900"><?php echo htmlspecialchars($invoiceNumber); ?></dd>
                </div>
                <?php endif; ?>
                <div>
                    <dt class="text-sm font-medium text-gray-500">Bestellung</dt>
                    <dd class="text-sm text-gray-900"><?php echo htmlspecialchars($order['order_id']); ?></dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-gray-500">Projekt</dt>
                    <dd class="text-sm text-gray-900"><?php echo htmlspecialchars($order['project_title'] ?? '-'); ?></dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-gray-500">Status</dt>
                    <dd class="text-sm">
                        <span class="inline-block px-2 py-1 text-xs font-semibold rounded
                            <?php
                            switch($order['status']) {
                                case 'paid': echo 'bg-green-100 text-green-800'; break;
                                case 'cancelled': echo 'bg-red-100 text-red-800'; break;
                                default: echo 'bg-yellow-100 text-yellow-800'; break;
                            }
                            ?>">
                            <?php
                            switch($order['status']) {
                                case 'paid': echo 'Bezahlt'; break;
                                case 'cancelled': echo 'Storniert'; break;
                                case 'payment_pending': echo 'Zahlung ausstehend'; break;
                                default: echo ucfirst($order['status']); break;
                            }
                            ?>
                        </span>
                    </dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-gray-500">Betrag</dt>
                    <dd class="text-sm text-gray-900 font-semibold"><?php echo formatPrice($order['total_amount'] ?? $order['quoted_amount'] ?? 0); ?></dd>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="text-center space-x-4">
        <a href="/dashboard/invoices" class="inline-block px-6 py-3 bg-primary-600 text-white rounded-md hover:bg-primary-700">
            Zu meinen Rechnungen
        </a>
        <a href="/dashboard" class="inline-block px-6 py-3 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50">
            Zum Dashboard
        </a>
    </div>

    <?php if ($paymentStatus === 'failed'): ?>
    <div class="mt-6 text-center">
        <a href="/checkout?invoice=<?php echo urlencode($invoiceId); ?>" class="text-primary-600 hover:text-primary-500 font-medium">
            Zahlung erneut versuchen →
        </a>
    </div>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
?>
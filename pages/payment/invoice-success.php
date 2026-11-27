<?php
/**
 * Invoice Payment Success Page
 * Handles redirect from Mollie after invoice payment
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
    $db = getDB();

    // Find the order with this lexware_invoice_id
    $stmt = $db->prepare("
        SELECT o.*, c.first_name, c.last_name, c.email as customer_email
        FROM orders o
        LEFT JOIN customer_info c ON o.id = c.order_id
        WHERE o.lexware_invoice_id = ?
    ");
    $stmt->execute([$invoiceId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($order) {
        // Check if payment was already processed (by webhook)
        if ($order['status'] === 'paid') {
            $message = 'Zahlung erfolgreich! Ihre Rechnung wurde bezahlt.';
            $messageType = 'success';
            $paymentStatus = 'paid';
        } elseif ($order['mollie_payment_id']) {
            // We have a Mollie payment ID, check status directly
            $mollieApiKey = defined('MOLLIE_API_KEY') ? MOLLIE_API_KEY : '';
            if ($mollieApiKey) {
                $ch = curl_init('https://api.mollie.com/v2/payments/' . $order['mollie_payment_id']);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'Authorization: Bearer ' . $mollieApiKey,
                    'Content-Type: application/json'
                ]);
                curl_setopt($ch, CURLOPT_TIMEOUT, 15);

                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($httpCode === 200) {
                    $mollieData = json_decode($response, true);
                    $mollieStatus = $mollieData['status'] ?? 'unknown';

                    error_log("Mollie payment status for {$order['mollie_payment_id']}: $mollieStatus");

                    if (in_array($mollieStatus, ['paid', 'completed'])) {
                        // Update order status
                        $stmt = $db->prepare("UPDATE orders SET status = 'paid', payment_status = 'paid', updated_at = NOW() WHERE lexware_invoice_id = ?");
                        $stmt->execute([$invoiceId]);
                        error_log("Order updated to paid for lexware_invoice_id: $invoiceId");

                        $message = 'Zahlung erfolgreich! Ihre Rechnung wurde bezahlt.';
                        $messageType = 'success';
                        $paymentStatus = 'paid';

                        $paymentAmount = floatval($mollieData['amount']['value'] ?? $order['total_amount'] ?? 0);

                        // Mark Lexware invoice as paid
                        if (defined('LEXWARE_API_KEY') && !empty(LEXWARE_API_KEY)) {
                            try {
                                require_once __DIR__ . '/../../includes/LexwareService.php';
                                $lexwareService = new LexwareService();
                                $lexwareService->markInvoicePaidWithDetails(
                                    $invoiceId,
                                    $paymentAmount,
                                    $order['mollie_payment_id'],
                                    'Mollie Zahlung'
                                );
                                error_log("Lexware invoice marked as paid: $invoiceId");
                            } catch (Exception $e) {
                                error_log("Failed to mark Lexware invoice as paid: " . $e->getMessage());
                            }
                        }

                        // Send payment confirmation email to customer
                        $customerEmail = $order['customer_email'] ?? null;
                        if (!$customerEmail && $order['user_id']) {
                            $stmt = $db->prepare("SELECT email FROM users WHERE id = ?");
                            $stmt->execute([$order['user_id']]);
                            $userRow = $stmt->fetch(PDO::FETCH_ASSOC);
                            $customerEmail = $userRow['email'] ?? null;
                        }

                        if ($customerEmail) {
                            try {
                                require_once __DIR__ . '/../../includes/EmailService.php';
                                $emailService = new EmailService($db->getPDO());
                                $userName = trim(($order['first_name'] ?? '') . ' ' . ($order['last_name'] ?? ''));
                                $orderDetails = [
                                    'order_id' => $order['order_id'],
                                    'service_name' => $order['project_title'] ?? 'Rechnung ' . $invoiceNumber,
                                    'amount' => $paymentAmount,
                                    'status' => 'paid'
                                ];
                                $emailService->sendPaymentConfirmationEmail($order['user_id'], $customerEmail, $userName, $orderDetails);
                                error_log("Payment confirmation email sent for invoice: $invoiceNumber");
                            } catch (Exception $e) {
                                error_log("Failed to send payment confirmation email: " . $e->getMessage());
                            }
                        }

                        // Send admin notification
                        try {
                            require_once __DIR__ . '/../../includes/EmailService.php';
                            $emailService = new EmailService($db->getPDO());
                            $paymentDetails = [
                                'invoice_number' => $invoiceNumber,
                                'amount' => $paymentAmount,
                                'mollie_payment_id' => $order['mollie_payment_id'],
                                'lexware_invoice_id' => $invoiceId,
                                'customer_name' => trim(($order['first_name'] ?? '') . ' ' . ($order['last_name'] ?? '')),
                                'order_id' => $order['order_id']
                            ];
                            $emailService->sendAdminPaymentReceivedNotification($paymentDetails);
                            error_log("Admin payment notification sent for invoice: $invoiceNumber");
                        } catch (Exception $e) {
                            error_log("Failed to send admin notification: " . $e->getMessage());
                        }

                        // Send Discord notification
                        try {
                            require_once __DIR__ . '/../../includes/DiscordService.php';
                            $discordService = new DiscordService();
                            if ($discordService->isConfigured()) {
                                $discordService->sendPaymentNotification([
                                    'invoice_number' => $invoiceNumber,
                                    'amount' => $paymentAmount,
                                    'mollie_payment_id' => $order['mollie_payment_id'],
                                    'customer_name' => trim(($order['first_name'] ?? '') . ' ' . ($order['last_name'] ?? ''))
                                ]);
                                error_log("Discord notification sent for invoice: $invoiceNumber");
                            }
                        } catch (Exception $e) {
                            error_log("Failed to send Discord notification: " . $e->getMessage());
                        }

                        // Refresh order data after update
                        $stmt = $db->prepare("
                            SELECT o.*, c.first_name, c.last_name, c.email as customer_email
                            FROM orders o
                            LEFT JOIN customer_info c ON o.id = c.order_id
                            WHERE o.lexware_invoice_id = ?
                        ");
                        $stmt->execute([$invoiceId]);
                        $order = $stmt->fetch(PDO::FETCH_ASSOC);
                    } elseif (in_array($mollieStatus, ['failed', 'canceled', 'cancelled', 'expired'])) {
                        $message = 'Zahlung fehlgeschlagen oder abgebrochen. Bitte versuchen Sie es erneut.';
                        $messageType = 'error';
                        $paymentStatus = 'failed';
                    } else {
                        $message = 'Zahlung wird bearbeitet. Sie erhalten eine Bestätigung per E-Mail.';
                        $messageType = 'info';
                        $paymentStatus = 'pending';
                    }
                } else {
                    error_log("Failed to get Mollie payment status. HTTP: $httpCode");
                    $message = 'Zahlungsstatus wird überprüft. Sie erhalten eine Bestätigung per E-Mail.';
                    $messageType = 'info';
                }
            }
        } else {
            // No mollie_payment_id yet, webhook might update it
            $message = 'Zahlung wird bearbeitet. Der Status wird in Kürze aktualisiert.';
            $messageType = 'info';
            $paymentStatus = 'pending';
        }
    } else {
        // No order found with this lexware_invoice_id
        // This might be an invoice without an associated order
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
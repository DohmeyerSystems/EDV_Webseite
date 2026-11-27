<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/mollie.php';
require_once __DIR__ . '/../../includes/invoice_service.php';

$orderId = $_GET['order'] ?? null;
$paymentId = $_GET['payment_id'] ?? null;
$molliePaymentId = $_GET['mollie_payment_id'] ?? null;

// Debug logging - show all GET parameters
error_log("Payment success page called with GET parameters: " . print_r($_GET, true));
error_log("Extracted values - order: $orderId, payment: $paymentId, mollie_payment: $molliePaymentId");

if (!$orderId) {
    header('Location: /');
    exit;
}

$message = '';
$messageType = 'info';
$order = null;
$payment = null;

try {
    // Get order from database with service and customer info
    $db = getDB();
    $stmt = $db->prepare("
        SELECT o.*, s.name as service_name, s.category as service_category,
               ci.first_name, ci.last_name, ci.email, ci.company, 
               ci.street, ci.city, ci.zip, ci.country
        FROM orders o 
        LEFT JOIN services s ON o.service_id = s.id
        LEFT JOIN customer_info ci ON o.id = ci.order_id
        WHERE o.order_id = ?
    ");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$order) {
        throw new Exception('Bestellung nicht gefunden');
    }
    
    // Always get mollie_payment_id from database as primary source
    $molliePaymentId = $order['mollie_payment_id'];
    
    // Use URL parameter as fallback if database value is empty
    if (!$molliePaymentId) {
        $molliePaymentId = $_GET['mollie_payment_id'] ?? $paymentId;
    }
    
    // Ensure we have a payment ID for API calls
    if (!$paymentId) {
        $paymentId = $molliePaymentId;
    }
    
    // Log the mollie_payment_id source for debugging
    error_log("mollie_payment_id from database: " . ($order['mollie_payment_id'] ?? 'null'));
    error_log("Final mollie_payment_id used: " . ($molliePaymentId ?? 'null'));
    
    // Check payment status directly with Mollie
    if ($molliePaymentId || $paymentId) {
        // Check if Mollie API key is configured
        if (empty(MOLLIE_API_KEY)) {
            $message = 'Mollie API-Schlüssel ist nicht konfiguriert.';
            $messageType = 'error';
        } else {
            $mollieService = new MollieService();
            $mollieId = $molliePaymentId ?: $paymentId;
            
            // Debug: Log the Mollie ID being checked
            error_log("Checking Mollie status for ID: " . $mollieId);
        
        try {
            // Determine if this is an order or payment
            $isOrder = strpos($mollieId, 'ord_') === 0;
            
            error_log("Mollie ID type: " . ($isOrder ? 'order' : 'payment') . " for ID: " . $mollieId);
            
            if ($isOrder) {
                $mollieData = $mollieService->getOrder($mollieId);
            } else {
                $mollieData = $mollieService->getPayment($mollieId);
            }
            
            if ($mollieData) {
                $status = $mollieData['status'];
                
                // Update order status based on Mollie status
                if ($status === 'paid' || $status === 'completed') {
                    if ($order['status'] !== 'paid') {
                        // Update order to paid
                        $stmt = $db->prepare("UPDATE orders SET status = 'paid', payment_status = 'paid', updated_at = NOW() WHERE order_id = ?");
                        $stmt->execute([$orderId]);
                        
                        // Create invoice if not exists
                        $invoiceService = new InvoiceService();
                        $invoiceService->createInvoiceForOrder($order['id']);
                        
                        $order['status'] = 'paid';
                        $message = 'Zahlung erfolgreich! Ihre Rechnung wurde automatisch erstellt.';
                        $messageType = 'success';
                    }
                } elseif (in_array($status, ['failed', 'canceled', 'cancelled', 'expired'])) {
                    $message = 'Zahlung fehlgeschlagen oder abgebrochen.';
                    $messageType = 'error';
                } else {
                    $message = 'Zahlung wird noch verarbeitet.';
                    $messageType = 'info';
                }
                
                $payment = $mollieData;
            }
        } catch (Exception $e) {
            error_log("Mollie status check failed: " . $e->getMessage());
            $message = 'Status konnte nicht überprüft werden: ' . $e->getMessage();
            $messageType = 'warning';
        }
        }
    }
    
    // Check Mollie Order status first (preferred method)
    if ($molliePaymentId) {
        try {
            $mollie = new MollieService();
            $mollieOrder = $mollie->getOrder($molliePaymentId);
            
            if ($mollieOrder) {
                $orderStatus = $mollieOrder['status'];
                $payments = $mollieOrder['_embedded']['payments'] ?? [];
                $latestPayment = !empty($payments) ? end($payments) : null;
                
                error_log("Mollie Order Status: $orderStatus for order $orderId");
                
                switch ($orderStatus) {
                    case 'paid':
                    case 'completed':
                        // Update order to paid
                        $stmt = $db->prepare("UPDATE orders SET status = 'paid', payment_status = 'paid', updated_at = NOW() WHERE order_id = ?");
                        $stmt->execute([$orderId]);
                        
                        // Create invoice using InvoiceService
                        $invoiceService = new InvoiceService();
                        try {
                            $invoiceNumber = $invoiceService->createInvoiceForOrder($orderId, $molliePaymentId, 'order');
                            error_log("Successfully created/found invoice $invoiceNumber for order $orderId");
                        } catch (Exception $e) {
                            error_log("Invoice creation failed for order $orderId: " . $e->getMessage());
                        }
                        
                        $message = 'Zahlung erfolgreich! Ihre Bestellung wurde bestätigt und bei Mollie registriert.';
                        $messageType = 'success';
                        break;
                        
                    case 'canceled':
                    case 'expired':
                        $stmt = $db->prepare("UPDATE orders SET status = 'cancelled', payment_status = 'cancelled', updated_at = NOW() WHERE order_id = ?");
                        $stmt->execute([$orderId]);
                        
                        $message = 'Bestellung wurde storniert oder ist abgelaufen.';
                        $messageType = 'error';
                        break;
                        
                    case 'pending':
                    case 'authorized':
                        $stmt = $db->prepare("UPDATE orders SET payment_status = 'pending', updated_at = NOW() WHERE order_id = ?");
                        $stmt->execute([$orderId]);
                        
                        $message = 'Ihre Bestellung wird bearbeitet. Sie erhalten eine Bestätigung per E-Mail.';
                        $messageType = 'info';
                        break;
                }
                
                // Store latest payment info if available
                if ($latestPayment) {
                    $payment = $latestPayment;
                    $paymentId = $payment['id'];
                }
            }
        } catch (Exception $e) {
            error_log('Mollie Order status check failed: ' . $e->getMessage());
        }
    }
    // Fallback to payment API if no order info available
    elseif ($paymentId) {
        try {
            $mollie = new MollieService();
            $payment = $mollie->getPayment($paymentId);
            
            if ($payment) {
                // Update order status based on payment status
                $paymentStatus = $payment['status'];
                $paymentMethod = $payment['method'] ?? 'unknown';
                
                switch ($paymentStatus) {
                    case 'paid':
                        // Update order to paid
                        $stmt = $db->prepare("UPDATE orders SET status = 'paid', payment_status = 'paid', mollie_payment_id = ?, payment_method = ?, updated_at = NOW() WHERE order_id = ?");
                        $stmt->execute([$paymentId, $paymentMethod, $orderId]);
                        
                        // Create invoice using InvoiceService
                        $invoiceService = new InvoiceService();
                        try {
                            $invoiceNumber = $invoiceService->createInvoiceForOrder($orderId, $paymentId, $paymentMethod);
                            error_log("Successfully created/found invoice $invoiceNumber for order $orderId");
                        } catch (Exception $e) {
                            error_log("Invoice creation failed for order $orderId: " . $e->getMessage());
                        }
                        
                        $message = 'Zahlung erfolgreich! Ihre Bestellung wurde bestätigt.';
                        $messageType = 'success';
                        break;
                        
                    case 'failed':
                    case 'canceled':
                    case 'expired':
                        $stmt = $db->prepare("UPDATE orders SET status = 'cancelled', payment_status = ?, mollie_payment_id = ?, payment_method = ?, updated_at = NOW() WHERE order_id = ?");
                        $stmt->execute([$paymentStatus, $paymentId, $paymentMethod, $orderId]);
                        
                        $message = 'Zahlung fehlgeschlagen. Bitte versuchen Sie es erneut.';
                        $messageType = 'error';
                        break;
                        
                    case 'pending':
                    case 'open':
                        $stmt = $db->prepare("UPDATE orders SET payment_status = ?, mollie_payment_id = ?, payment_method = ?, updated_at = NOW() WHERE order_id = ?");
                        $stmt->execute([$paymentStatus, $paymentId, $paymentMethod, $orderId]);
                        
                        $message = 'Zahlung wird bearbeitet. Sie erhalten eine Bestätigung per E-Mail.';
                        $messageType = 'info';
                        break;
                }
            }
        } catch (Exception $e) {
            error_log('Payment status check failed: ' . $e->getMessage());
            $message = 'Zahlungsstatus wird überprüft. Sie erhalten eine Bestätigung per E-Mail.';
            $messageType = 'info';
        }
    } else {
        // No payment ID available, but show order information
        if ($order['status'] === 'paid') {
            $message = 'Ihre Bestellung wurde erfolgreich bezahlt und bestätigt.';
            $messageType = 'success';
        } else {
            $message = 'Ihre Bestellung wurde aufgegeben. Die Zahlung wird bearbeitet.';
            $messageType = 'info';
        }
    }
    
    // Refresh order data with full details
    $stmt = $db->prepare("
        SELECT o.*, s.name as service_name, s.category as service_category,
               ci.first_name, ci.last_name, ci.email, ci.company, 
               ci.street, ci.city, ci.zip, ci.country
        FROM orders o 
        LEFT JOIN services s ON o.service_id = s.id
        LEFT JOIN customer_info ci ON o.id = ci.order_id
        WHERE o.order_id = ?
    ");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    error_log('Payment success page error: ' . $e->getMessage());
    $message = 'Fehler beim Abrufen der Bestellinformationen: ' . $e->getMessage();
    $messageType = 'error';
}

$pageTitle = 'Zahlungsbestätigung - Dohmeyer Systems';
$pageDescription = 'Zahlungsbestätigung für Ihre Bestellung bei Dohmeyer Systems.';

ob_start();
?>

<div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="text-center mb-8">
        <h1 class="text-3xl font-bold text-gray-900">Zahlungsbestätigung</h1>
    </div>
    
    <?php if ($message): ?>
        <div class="mb-8 rounded-md p-4 <?php echo $messageType === 'success' ? 'bg-green-50' : ($messageType === 'error' ? 'bg-red-50' : 'bg-blue-50'); ?>">
            <div class="text-sm <?php echo $messageType === 'success' ? 'text-green-800' : ($messageType === 'error' ? 'text-red-800' : 'text-blue-800'); ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        </div>
    <?php endif; ?>
    
    <?php if ($order): ?>
        <div class="bg-white shadow rounded-lg p-6 mb-6">
            <h2 class="text-xl font-semibold text-gray-900 mb-4">Bestelldetails</h2>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <dt class="text-sm font-medium text-gray-500">Bestell-Nr.</dt>
                    <dd class="text-sm text-gray-900"><?php echo htmlspecialchars($order['order_id']); ?></dd>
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
                                case 'pending': echo 'Ausstehend'; break;
                                default: echo ucfirst($order['status']); break;
                            }
                            ?>
                        </span>
                    </dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-gray-500">Projekt</dt>
                    <dd class="text-sm text-gray-900"><?php echo htmlspecialchars($order['project_title']); ?></dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-gray-500">Betrag</dt>
                    <dd class="text-sm text-gray-900"><?php echo number_format($order['total_amount'], 2, ',', '.'); ?> €</dd>
                </div>
                <?php if (!empty($order['payment_method'])): ?>
                <div>
                    <dt class="text-sm font-medium text-gray-500">Zahlungsart</dt>
                    <dd class="text-sm text-gray-900"><?php echo htmlspecialchars(ucfirst($order['payment_method'])); ?></dd>
                </div>
                <?php endif; ?>
                <div>
                    <dt class="text-sm font-medium text-gray-500">Erstellt am</dt>
                    <dd class="text-sm text-gray-900"><?php echo date('d.m.Y H:i', strtotime($order['created_at'])); ?></dd>
                </div>
            </div>
        </div>
        
        <?php if ($payment): ?>
        <div class="bg-white shadow rounded-lg p-6 mb-6">
            <h3 class="text-lg font-semibold text-gray-900 mb-4">Zahlungsdetails</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <dt class="text-sm font-medium text-gray-500">Zahlungs-ID</dt>
                    <dd class="text-sm text-gray-900 font-mono"><?php echo htmlspecialchars($payment['id']); ?></dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-gray-500">Status</dt>
                    <dd class="text-sm text-gray-900"><?php echo htmlspecialchars($payment['status']); ?></dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-gray-500">Betrag</dt>
                    <dd class="text-sm text-gray-900"><?php echo htmlspecialchars($payment['amount']['value']); ?> <?php echo htmlspecialchars($payment['amount']['currency']); ?></dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-gray-500">Methode</dt>
                    <dd class="text-sm text-gray-900"><?php echo htmlspecialchars(ucfirst($payment['method'] ?? 'Unbekannt')); ?></dd>
                </div>
            </div>
        </div>
        <?php endif; ?>
    <?php endif; ?>
    
    <div class="text-center space-x-4">
        <a href="/" class="inline-block px-6 py-3 bg-primary-600 text-white rounded-md hover:bg-primary-700">
            Zur Startseite
        </a>
        <?php if (isset($_SESSION['user_id'])): ?>
        <a href="/dashboard" class="inline-block px-6 py-3 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50">
            Zum Dashboard
        </a>
        <?php endif; ?>
    </div>
</div>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>
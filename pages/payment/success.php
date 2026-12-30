<?php
/**
 * Rücksprung von Stripe Checkout nach der Zahlung einer Bestellung (?order=…&session_id=cs_…).
 * Bezahlt verarbeitet derselbe Handler wie der Webhook die Zahlung sofort (wiederholbar); bei SEPA-Lastschrift kommt
 * die Bestätigung erst später über den Webhook.
 */
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/payment-handlers.php';

$orderId   = $_GET['order'] ?? null;
$sessionId = $_GET['session_id'] ?? null;

if (!$orderId) {
    header('Location: /');
    exit;
}

$message = '';
$messageType = 'info';
$order = null;
$payment = null;

try {
    $db = getDB();
    $state = paymentCheckReturn($sessionId, 'order', 'order_id', (string) $orderId);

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

    if ($order['status'] === 'paid' || $state === 'paid') {
        $message = 'Zahlung erfolgreich! Ihre Bestellung wurde bestätigt, die Rechnung erhalten Sie per E-Mail und im Kundenportal.';
        $messageType = 'success';
    } elseif ($state === 'failed' || $order['status'] === 'cancelled') {
        $message = 'Zahlung fehlgeschlagen oder abgebrochen.';
        $messageType = 'error';
    } else {
        $message = 'Ihre Bestellung wurde aufgegeben. Die Zahlung wird bearbeitet, Sie erhalten eine Bestätigung per E-Mail.';
        $messageType = 'info';
    }

    if (!empty($order['stripe_payment_intent_id'])) {
        $payment = [
            'id'     => $order['stripe_payment_intent_id'],
            'status' => $order['payment_status'] ?: $order['status'],
            'amount' => ['value' => number_format((float) $order['total_amount'], 2, '.', ''), 'currency' => 'EUR'],
            'method' => 'Stripe',
        ];
    }
    // Details nur für den Besitzer; sonst ließe sich jede Bestellnummer samt Betrag und Status abfragen
    if (!isLoggedIn() || empty($order['user_id']) || (string) $order['user_id'] !== (string) $_SESSION['user_id']) {
        $order = null;
        $payment = null;
    }
} catch (Exception $e) {
    error_log('Payment success page error: ' . $e->getMessage());
    $message = 'Fehler beim Abrufen der Bestellinformationen.';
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
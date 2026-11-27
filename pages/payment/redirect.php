<?php
require_once __DIR__ . '/../../includes/functions.php';

$orderId = $_GET['order'] ?? null;

if (!$orderId) {
    header('Location: /');
    exit;
}

// Get mollie_payment_id from database
$db = getDB();
$stmt = $db->prepare("SELECT mollie_payment_id FROM orders WHERE order_id = ?");
$stmt->execute([$orderId]);
$result = $stmt->fetch(PDO::FETCH_ASSOC);

$molliePaymentId = $result['mollie_payment_id'] ?? null;

// Redirect to success page with mollie_payment_id from database
$redirectUrl = "/payment/success?order=" . urlencode($orderId);
if ($molliePaymentId) {
    $redirectUrl .= "&mollie_payment_id=" . urlencode($molliePaymentId);
}

header('Location: ' . $redirectUrl);
exit;
?>
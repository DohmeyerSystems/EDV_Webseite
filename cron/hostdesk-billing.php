<?php
/**
 * Cron Job – HostDesk Monthly Billing
 * Triggers a recurring Mollie payment for each active HostDesk subscription
 * that is due today or overdue.
 *
 * Schedule: daily at 08:00
 *   0 8 * * * php /path/to/project/cron/hostdesk-billing.php
 */

define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/config/config.php';
require_once APP_ROOT . '/config/database.php';
require_once APP_ROOT . '/includes/mollie.php';

$db  = getDB();
$pdo = $db->getConnection();

error_log('[HostDesk Billing] Starting cron run at ' . date('Y-m-d H:i:s'));

// Find active subscriptions where next_billing_date <= today
$stmt = $pdo->query("
    SELECT * FROM hostdesk_subscriptions
    WHERE status = 'active'
      AND next_billing_date IS NOT NULL
      AND next_billing_date <= CURDATE()
");
$due = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($due)) {
    error_log('[HostDesk Billing] No subscriptions due. Exiting.');
    exit;
}

error_log('[HostDesk Billing] Found ' . count($due) . ' subscription(s) due for billing.');

try {
    $mollie = new MollieService();
} catch (\Exception $e) {
    error_log('[HostDesk Billing] Mollie init failed: ' . $e->getMessage());
    exit(1);
}

foreach ($due as $sub) {
    $subId = (int)$sub['id'];

    if (empty($sub['mollie_customer_id']) || empty($sub['mollie_mandate_id'])) {
        error_log("[HostDesk Billing] Subscription $subId: missing Mollie customer/mandate – skipping");
        continue;
    }

    // Check no pending payment already exists for this cycle
    $existing = $pdo->prepare("
        SELECT id FROM hostdesk_payments
        WHERE subscription_id = ? AND status = 'pending' AND created_at >= CURDATE()
    ");
    $existing->execute([$subId]);
    if ($existing->fetch()) {
        error_log("[HostDesk Billing] Subscription $subId: pending payment already exists – skipping");
        continue;
    }

    try {
        $paymentData = [
            'amount'       => ['currency' => 'EUR', 'value' => number_format((float)$sub['amount'], 2, '.', '')],
            'description'  => 'HostDesk Lizenz – ' . $sub['domain'] . ' (monatlich)',
            'webhookUrl'   => SITE_URL . '/api/webhook/hostdesk-payment.php',
            'metadata'     => [
                'type'            => 'hostdesk_subscription',
                'subscription_id' => $subId,
                'request_id'      => $sub['request_id'],
            ],
            'customerId'   => $sub['mollie_customer_id'],
            'mandateId'    => $sub['mollie_mandate_id'],
            'sequenceType' => 'recurring',
        ];

        $payment = $mollie->createPayment($paymentData);

        if (isset($payment['id'])) {
            $pdo->prepare("INSERT INTO hostdesk_payments (subscription_id, mollie_payment_id, amount, status) VALUES (?, ?, ?, 'pending')")
                ->execute([$subId, $payment['id'], $sub['amount']]);
            error_log("[HostDesk Billing] Subscription $subId: recurring payment {$payment['id']} created.");
        } else {
            error_log("[HostDesk Billing] Subscription $subId: unexpected Mollie response: " . json_encode($payment));
        }

    } catch (\Exception $e) {
        error_log("[HostDesk Billing] Subscription $subId: Mollie error – " . $e->getMessage());
    }
}

error_log('[HostDesk Billing] Cron run finished.');
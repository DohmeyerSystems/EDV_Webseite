<?php
/**
 * Mollie Webhook – Webspace Payments
 * Verifies payment, provisions Plesk account, creates the invoice in Haben.
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/mollie.php';
require_once __DIR__ . '/../../includes/PleskService.php';
require_once __DIR__ . '/../../includes/haben.php';

error_log('[Webspace Webhook] Received');

$paymentId = $_POST['id'] ?? null;
if (!$paymentId) {
    error_log('[Webspace Webhook] No payment ID');
    http_response_code(400);
    exit;
}

try {
    $db            = getDB();
    $mollieService = new MollieService();

    $payment = $mollieService->getPayment($paymentId);
    if (!$payment) {
        error_log('[Webspace Webhook] Payment not found: ' . $paymentId);
        http_response_code(404);
        exit;
    }

    $metadata = $payment['metadata'] ?? [];
    if (($metadata['type'] ?? '') !== 'webspace_subscription') {
        http_response_code(200);
        exit;
    }

    $subscriptionId = $metadata['subscription_id'] ?? null;
    $userId         = $metadata['user_id']         ?? null;
    $packageSlug    = $metadata['package']         ?? null;
    $domain         = $metadata['domain']          ?? null;

    if (!$subscriptionId || !$userId) {
        error_log('[Webspace Webhook] Missing metadata');
        http_response_code(400);
        exit;
    }

    $localPayment = $db->fetch(
        "SELECT * FROM webspace_payments WHERE mollie_payment_id = ?", [$paymentId]
    );
    if (!$localPayment) {
        error_log('[Webspace Webhook] Local payment record not found: ' . $paymentId);
        http_response_code(404);
        exit;
    }

    // Update payment status
    $db->execute(
        "UPDATE webspace_payments SET status = ?, paid_at = ? WHERE mollie_payment_id = ?",
        [$payment['status'], $payment['status'] === 'paid' ? date('Y-m-d H:i:s') : null, $paymentId]
    );

    if ($payment['status'] !== 'paid') {
        if (in_array($payment['status'], ['failed', 'expired', 'canceled'])) {
            $db->execute(
                "UPDATE webspace_subscriptions SET status = 'cancelled' WHERE id = ?",
                [$subscriptionId]
            );
        }
        http_response_code(200);
        exit;
    }

    error_log('[Webspace Webhook] Payment paid – provisioning subscription ' . $subscriptionId);

    // Update subscription billing dates
    $nextBilling = date('Y-m-d', strtotime('+1 month'));
    $db->execute(
        "UPDATE webspace_subscriptions
         SET mollie_mandate_id = ?, next_billing_date = ?, updated_at = NOW()
         WHERE id = ?",
        [$payment['mandateId'] ?? null, $nextBilling, $subscriptionId]
    );

    $sub  = $db->fetch("SELECT * FROM webspace_subscriptions WHERE id = ?", [$subscriptionId]);
    $user = $db->fetch("SELECT * FROM users WHERE id = ?", [$userId]);

    if (!$sub || !$user) {
        error_log('[Webspace Webhook] Missing sub/user data');
        http_response_code(500);
        exit;
    }

    // ── Plesk provisioning ────────────────────────────────────────────────────
    $packagePlanMap = [
        'starter'  => 'Starter',
        'medium'   => 'Medium',
        'business' => 'Business',
    ];
    $pleskPlanName = $packagePlanMap[$packageSlug] ?? $packageSlug;

    $plesk = new PleskService();
    if ($plesk->isConfigured() && empty($sub['plesk_sub_id'])) {
        try {
            $customerName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));

            // Get or create Plesk client
            $clientResult = $plesk->getOrCreateClient([
                'name'    => $customerName ?: $user['email'],
                'email'   => $user['email'],
                'user_id' => $userId,
            ]);

            if (!$clientResult['success']) {
                throw new \RuntimeException('Plesk client error: ' . ($clientResult['error'] ?? 'unknown'));
            }

            $pleskClientId = $clientResult['client_id'];
            $pleskUsername = $clientResult['username'];
            $pleskPassword = $clientResult['password']; // null for existing clients

            // If existing client with no returned password, generate a new one and reset
            if ($clientResult['existing'] && !$pleskPassword) {
                $resetResult = $plesk->resetPassword($pleskClientId);
                if ($resetResult['success']) {
                    $pleskPassword = $resetResult['password'];
                }
            }

            // FTP login: based on domain (unique per webspace, avoids system user conflicts)
            $ftpLogin    = 'ws_' . preg_replace('/[^a-z0-9]/', '', strtolower(explode('.', $sub['domain'])[0]));
            $ftpLogin    = substr($ftpLogin, 0, 20);
            $ftpPassword = $plesk->generatePassword();

            // Create hosting subscription
            $subResult = $plesk->createSubscription([
                'client_id'    => $pleskClientId,
                'domain'       => $sub['domain'],
                'plan_name'    => $pleskPlanName,
                'ftp_login'    => $ftpLogin,
                'ftp_password' => $ftpPassword,
            ]);

            if (!$subResult['success']) {
                throw new \RuntimeException('Plesk subscription error: ' . ($subResult['error'] ?? 'unknown'));
            }

            $pleskSubId = $subResult['subscription_id'];

            // Persist to DB
            $db->execute(
                "UPDATE webspace_subscriptions
                 SET status = 'active',
                     plesk_client_id    = ?,
                     plesk_sub_id       = ?,
                     plesk_username     = ?,
                     plesk_password     = ?,
                     plesk_ftp_login    = ?,
                     plesk_ftp_password = ?,
                     updated_at         = NOW()
                 WHERE id = ?",
                [$pleskClientId, $pleskSubId, $pleskUsername, $pleskPassword,
                 $ftpLogin, $ftpPassword, $subscriptionId]
            );

            error_log('[Webspace Webhook] Plesk provisioned: client=' . $pleskClientId . ' sub=' . $pleskSubId);

        } catch (\Exception $pleskEx) {
            error_log('[Webspace Webhook] Plesk error: ' . $pleskEx->getMessage());
            // Mark as active without Plesk ID so admin can retry
            $db->execute(
                "UPDATE webspace_subscriptions SET status = 'active', updated_at = NOW() WHERE id = ?",
                [$subscriptionId]
            );
        }
    } else {
        // Plesk not configured – still mark active
        $db->execute(
            "UPDATE webspace_subscriptions SET status = 'active', updated_at = NOW() WHERE id = ?",
            [$subscriptionId]
        );
    }

    // ── Rechnung in der Buchhaltung (Haben), bereits über Mollie bezahlt ─────
    try {
        $invoiceResult = habenCreatePaidInvoice($userId, [
            'items' => [[
                'name'     => 'Webspace ' . ($sub['package_name'] ?? $packageSlug) . ' – ' . $sub['domain'],
                'quantity' => 1,
                'price'    => (float) $sub['monthly_price'],
                'unit'     => 'Monat',
            ]],
            'service_from' => date('Y-m-d'),
            'service_to'   => date('Y-m-d', strtotime('+1 month -1 day')),
        ], $paymentId, 'Webspace ' . $sub['domain']);

        if ($invoiceResult['success'] && !empty($invoiceResult['invoice_id'])) {
            $db->execute(
                "UPDATE webspace_payments SET haben_invoice_id = ?, haben_invoice_number = ? WHERE mollie_payment_id = ?",
                [$invoiceResult['invoice_id'], $invoiceResult['invoice_number'], $paymentId]
            );
            error_log('[Webspace Webhook] Haben invoice: ' . ($invoiceResult['invoice_number'] ?? $invoiceResult['invoice_id']));
        }
    } catch (\Exception $habenEx) {
        error_log('[Webspace Webhook] Haben error: ' . $habenEx->getMessage());
    }

    http_response_code(200);
    exit;

} catch (\Exception $e) {
    error_log('[Webspace Webhook] Fatal: ' . $e->getMessage());
    http_response_code(500);
    exit;
}
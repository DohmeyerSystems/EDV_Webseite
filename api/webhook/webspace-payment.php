<?php
/**
 * Mollie Webhook – Webspace Payments
 * Verifies payment, provisions Plesk account, creates Lexware invoice.
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/mollie.php';
require_once __DIR__ . '/../../includes/PleskService.php';
require_once __DIR__ . '/../../includes/LexwareService.php';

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

    // ── Lexware invoice ───────────────────────────────────────────────────────
    if (defined('LEXWARE_API_KEY') && !empty(LEXWARE_API_KEY)) {
        try {
            $lexware     = new LexwareService();
            $customerName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
            $nameParts    = explode(' ', $customerName, 2);

            $billingAddr = $db->fetch(
                "SELECT street, zip, city, country FROM user_billing_addresses WHERE user_id = ? LIMIT 1",
                [$userId]
            );

            $invoiceData = [
                'date'       => date('Y-m-d'),
                'first_name' => $nameParts[0],
                'last_name'  => $nameParts[1] ?? '',
                'email'      => $user['email'],
                'street'     => $billingAddr['street'] ?? '',
                'zip'        => $billingAddr['zip']    ?? '',
                'city'       => $billingAddr['city']   ?? '',
                'country'    => $billingAddr['country'] ?? 'DE',
                'items'      => [[
                    'name'     => 'Webspace ' . ($sub['package_name'] ?? $packageSlug) . ' – ' . $sub['domain'],
                    'quantity' => 1,
                    'price'    => (float)$sub['monthly_price'],
                    'unit'     => 'Monat',
                ]],
                'payment_term_days' => 0,
            ];

            if (!empty($user['lexware_contact_id'])) {
                $verify = $lexware->getContact($user['lexware_contact_id']);
                if ($verify['success']) {
                    $invoiceData['contact_id'] = $user['lexware_contact_id'];
                }
            }

            $lxResult = $lexware->createInvoice($invoiceData, true);
            if ($lxResult['success'] && !empty($lxResult['invoice_id'])) {
                $lexInvoiceId = $lxResult['invoice_id'];
                $lexware->triggerInvoiceDocument($lexInvoiceId);
                $pdfUrl = '/api/lexware-invoice-pdf.php?id=' . urlencode($lexInvoiceId);

                $db->execute(
                    "UPDATE webspace_payments SET lexware_invoice_id = ? WHERE mollie_payment_id = ?",
                    [$lexInvoiceId, $paymentId]
                );

                error_log('[Webspace Webhook] Lexware invoice created: ' . $lexInvoiceId);
            }
        } catch (\Exception $lexEx) {
            error_log('[Webspace Webhook] Lexware error: ' . $lexEx->getMessage());
        }
    }

    http_response_code(200);
    exit;

} catch (\Exception $e) {
    error_log('[Webspace Webhook] Fatal: ' . $e->getMessage());
    http_response_code(500);
    exit;
}
<?php
/**
 * Mollie Webhook for Discord Bot Payments
 * Handles payment completion and server provisioning
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/mollie.php';
require_once __DIR__ . '/../../includes/PterodactylService.php';
require_once __DIR__ . '/../../includes/LexwareService.php';

// Log webhook call
error_log("[Discord Bot Webhook] Received webhook call");

// Get payment ID from Mollie
$paymentId = $_POST['id'] ?? null;

if (!$paymentId) {
    error_log("[Discord Bot Webhook] No payment ID received");
    http_response_code(400);
    exit;
}

try {
    $db = getDB();
    $mollieService = new MollieService();

    // Get payment details from Mollie
    $payment = $mollieService->getPayment($paymentId);

    if (!$payment) {
        error_log("[Discord Bot Webhook] Payment not found: " . $paymentId);
        http_response_code(404);
        exit;
    }

    error_log("[Discord Bot Webhook] Payment status: " . $payment['status']);

    // Check if this is a Discord Bot payment
    $metadata = $payment['metadata'] ?? [];
    if (($metadata['type'] ?? '') !== 'discord_bot_subscription') {
        error_log("[Discord Bot Webhook] Not a Discord Bot payment, ignoring");
        http_response_code(200);
        exit;
    }

    $subscriptionId = $metadata['subscription_id'] ?? null;
    $serverId = $metadata['server_id'] ?? null;
    $userId = $metadata['user_id'] ?? null;
    $planId = $metadata['plan_id'] ?? null;

    if (!$subscriptionId || !$serverId || !$userId) {
        error_log("[Discord Bot Webhook] Missing metadata");
        http_response_code(400);
        exit;
    }

    // Get local payment record
    $localPayment = $db->query("
        SELECT * FROM discord_bot_payments WHERE mollie_payment_id = ?
    ", [$paymentId])->fetch(PDO::FETCH_ASSOC);

    if (!$localPayment) {
        error_log("[Discord Bot Webhook] Local payment record not found");
        http_response_code(404);
        exit;
    }

    // Update payment status
    $db->query("
        UPDATE discord_bot_payments
        SET status = ?,
            payment_method = ?,
            paid_at = ?
        WHERE mollie_payment_id = ?
    ", [
        $payment['status'],
        $payment['method'] ?? null,
        $payment['status'] === 'paid' ? date('Y-m-d H:i:s') : null,
        $paymentId
    ]);

    // Handle paid payments
    if ($payment['status'] === 'paid') {
        error_log("[Discord Bot Webhook] Payment successful, provisioning server...");

        // Get subscription and server details
        $subscription = $db->query("SELECT * FROM discord_bot_subscriptions WHERE id = ?", [$subscriptionId])->fetch(PDO::FETCH_ASSOC);
        $server = $db->query("SELECT * FROM discord_bot_servers WHERE id = ?", [$serverId])->fetch(PDO::FETCH_ASSOC);
        $plan = $db->query("SELECT * FROM discord_bot_plans WHERE id = ?", [$planId])->fetch(PDO::FETCH_ASSOC);
        $user = $db->query("SELECT * FROM users WHERE id = ?", [$userId])->fetch(PDO::FETCH_ASSOC);

        if (!$subscription || !$server || !$plan || !$user) {
            error_log("[Discord Bot Webhook] Missing data for provisioning");
            http_response_code(500);
            exit;
        }

        // Update subscription status
        $nextBillingDate = date('Y-m-d', strtotime('+1 month'));
        $db->query("
            UPDATE discord_bot_subscriptions
            SET status = 'active',
                mollie_mandate_id = ?,
                current_period_start = NOW(),
                current_period_end = ?,
                next_billing_date = ?
            WHERE id = ?
        ", [
            $payment['mandateId'] ?? null,
            $nextBillingDate,
            $nextBillingDate,
            $subscriptionId
        ]);

        // Create Lexware invoice for the payment
        try {
            $lexwareService = new LexwareService();

            // Get customer info for invoice
            $customerInfo = $db->query("
                SELECT u.*, ci.company, ci.street, ci.city, ci.zip, ci.country
                FROM users u
                LEFT JOIN customer_info ci ON ci.user_id = u.id
                WHERE u.id = ?
                ORDER BY ci.id DESC
                LIMIT 1
            ", [$userId])->fetch(PDO::FETCH_ASSOC);

            // Create invoice data
            $invoiceData = [
                'date' => date('Y-m-d'),
                'first_name' => $customerInfo['first_name'] ?? '',
                'last_name' => $customerInfo['last_name'] ?? '',
                'company' => $customerInfo['company'] ?? '',
                'street' => $customerInfo['street'] ?? '',
                'city' => $customerInfo['city'] ?? '',
                'zip' => $customerInfo['zip'] ?? '',
                'country' => $customerInfo['country'] ?? 'DE',
                'email' => $customerInfo['email'] ?? $user['email'],
                'title' => 'Discord Bot Hosting - ' . $server['name'],
                'service_name' => $plan['name'] . ' Plan - ' . $server['name'],
                'description' => 'Discord Bot Hosting: ' . $plan['name'] . ' Plan (' . $plan['ram_mb'] . 'MB RAM, ' . $plan['cpu_percent'] . '% CPU)',
                'amount' => $localPayment['amount'],
                'payment_term_days' => 0, // Already paid
                'introduction' => 'Vielen Dank für Ihre Bestellung.',
                'remark' => 'Diese Rechnung wurde automatisch erstellt und ist bereits bezahlt.'
            ];

            // Create the invoice
            $invoiceResult = $lexwareService->createInvoice($invoiceData, true);

            if ($invoiceResult['success']) {
                $lexwareInvoiceId = $invoiceResult['invoice_id'];
                error_log("[Discord Bot Webhook] Lexware invoice created: " . $lexwareInvoiceId);

                // Get the receipt link
                $receiptLink = '/api/lexware-invoice-pdf.php?id=' . $lexwareInvoiceId;

                // Mark invoice as paid in Lexware
                $lexwareService->markInvoicePaidWithDetails(
                    $lexwareInvoiceId,
                    $localPayment['amount'],
                    $paymentId,
                    'Discord Bot: ' . $server['name']
                );

                // Update payment record with invoice info
                $db->query("
                    UPDATE discord_bot_payments
                    SET lexware_invoice_id = ?,
                        receipt_link = ?
                    WHERE mollie_payment_id = ?
                ", [$lexwareInvoiceId, $receiptLink, $paymentId]);

                error_log("[Discord Bot Webhook] Invoice marked as paid and linked");
            } else {
                error_log("[Discord Bot Webhook] Failed to create Lexware invoice: " . ($invoiceResult['error'] ?? 'Unknown error'));
            }
        } catch (Exception $e) {
            error_log("[Discord Bot Webhook] Lexware error: " . $e->getMessage());
            // Don't fail the entire process if Lexware fails
        }

        // Provision server in Pterodactyl if not already done
        if ($server['status'] === 'pending' && empty($server['pterodactyl_server_id'])) {
            $pterodactyl = new PterodactylService($db->getConnection());

            if ($pterodactyl->isConfigured()) {
                try {
                    // Create or get Pterodactyl user
                    $pterodactylUser = $pterodactyl->getOrCreateUser(
                        $userId,
                        $user['email'],
                        $user['first_name'] ?? 'User',
                        $user['last_name'] ?? ''
                    );

                    // Get egg configuration for the language
                    $eggConfig = $pterodactyl->getEggForLanguage($server['language']);

                    // Find available allocation
                    $nodes = $pterodactyl->getNodes();
                    $allocationId = null;
                    $nodeId = null;

                    foreach ($nodes as $node) {
                        $nodeId = $node['attributes']['id'];
                        $allocationId = $pterodactyl->getAvailableAllocation($nodeId);
                        if ($allocationId) break;
                    }

                    if (!$allocationId) {
                        error_log("[Discord Bot Webhook] No available allocations");
                        // Still activate but mark as pending allocation
                        $db->query("UPDATE discord_bot_servers SET status = 'installing' WHERE id = ?", [$serverId]);
                        http_response_code(200);
                        exit;
                    }

                    // Create server
                    $pterodactylServer = $pterodactyl->createServer([
                        'name' => $server['name'],
                        'pterodactyl_user_id' => $pterodactylUser['id'],
                        'egg_id' => $eggConfig['egg_id'],
                        'docker_image' => $eggConfig['docker_image'],
                        'startup' => $eggConfig['startup'],
                        'memory' => $plan['ram_mb'],
                        'cpu' => $plan['cpu_percent'],
                        'disk' => $plan['disk_mb'],
                        'databases' => $plan['database_limit'],
                        'backups' => $plan['backup_limit'],
                        'allocation_id' => $allocationId,
                        'node_id' => $nodeId,
                        'location_id' => PTERODACTYL_DEFAULT_LOCATION_ID,
                        'environment' => [
                            'STARTUP_CMD' => $eggConfig['startup']
                        ]
                    ]);

                    if ($pterodactylServer) {
                        // Get allocation details for IP/port
                        $allocation = null;
                        if (isset($pterodactylServer['allocation'])) {
                            $allocation = $pterodactylServer['allocation'];
                        }

                        // Update server record
                        $db->query("
                            UPDATE discord_bot_servers
                            SET status = 'active',
                                pterodactyl_server_id = ?,
                                pterodactyl_server_uuid = ?,
                                pterodactyl_server_identifier = ?,
                                pterodactyl_user_id = ?,
                                node_id = ?,
                                ip_address = ?,
                                port = ?
                            WHERE id = ?
                        ", [
                            $pterodactylServer['id'],
                            $pterodactylServer['uuid'],
                            $pterodactylServer['identifier'],
                            $pterodactylUser['id'],
                            $nodeId,
                            $allocation['ip'] ?? null,
                            $allocation['port'] ?? null,
                            $serverId
                        ]);

                        error_log("[Discord Bot Webhook] Server provisioned successfully: " . $pterodactylServer['identifier']);
                    }
                } catch (Exception $e) {
                    error_log("[Discord Bot Webhook] Pterodactyl error: " . $e->getMessage());
                    // Mark as installing so admin can manually provision
                    $db->query("UPDATE discord_bot_servers SET status = 'installing' WHERE id = ?", [$serverId]);
                }
            } else {
                error_log("[Discord Bot Webhook] Pterodactyl not configured");
                $db->query("UPDATE discord_bot_servers SET status = 'installing' WHERE id = ?", [$serverId]);
            }
        } else {
            // Server already exists - this is a renewal payment
            error_log("[Discord Bot Webhook] Server already exists, processing renewal...");

            // Check if server was suspended and needs to be unsuspended
            if ($server['status'] === 'suspended' && $server['pterodactyl_server_id']) {
                $pterodactyl = new PterodactylService($db->getConnection());

                if ($pterodactyl->isConfigured()) {
                    try {
                        $unsuspended = $pterodactyl->unsuspendServer($server['pterodactyl_server_id']);
                        if ($unsuspended) {
                            error_log("[Discord Bot Webhook] Server unsuspended in Pterodactyl");
                        } else {
                            error_log("[Discord Bot Webhook] Failed to unsuspend server in Pterodactyl");
                        }
                    } catch (Exception $e) {
                        error_log("[Discord Bot Webhook] Pterodactyl unsuspend error: " . $e->getMessage());
                    }
                }
            }

            // Activate server and clear cancellation
            $db->query("
                UPDATE discord_bot_servers
                SET status = 'active', updated_at = NOW()
                WHERE id = ?
            ", [$serverId]);

            // Clear cancelled_at if it was set (user renewed after cancelling)
            $db->query("
                UPDATE discord_bot_subscriptions
                SET cancelled_at = NULL, cancel_reason = NULL
                WHERE id = ?
            ", [$subscriptionId]);

            error_log("[Discord Bot Webhook] Server renewed and activated");
        }

        // Send confirmation email
        // TODO: Implement email notification

        error_log("[Discord Bot Webhook] Provisioning complete");
    } elseif (in_array($payment['status'], ['failed', 'canceled', 'expired'])) {
        // Payment failed
        error_log("[Discord Bot Webhook] Payment failed: " . $payment['status']);

        // Update subscription and server status
        $db->query("UPDATE discord_bot_subscriptions SET status = 'cancelled' WHERE id = ?", [$subscriptionId]);
        $db->query("UPDATE discord_bot_servers SET status = 'cancelled' WHERE id = ?", [$serverId]);
    }

    http_response_code(200);
    echo 'OK';

} catch (Exception $e) {
    error_log("[Discord Bot Webhook] Error: " . $e->getMessage());
    http_response_code(500);
}
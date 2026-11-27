<?php
/**
 * API Endpoint: Discord Bot Subscription Management
 * Handles subscription cancellation and management
 */

header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Check authentication
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Nicht autorisiert']);
    exit;
}

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Nur POST erlaubt']);
    exit;
}

$db = getDB();
$userId = $_SESSION['user_id'];

// Parse JSON input
$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? null;
$serverId = (int)($input['server_id'] ?? 0);

if (!$action) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Action erforderlich']);
    exit;
}

try {
    switch ($action) {
        case 'cancel':
            if (!$serverId) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Server-ID erforderlich']);
                exit;
            }

            // Get server with subscription
            $server = $db->query("
                SELECT dbs.*, dbsub.id as subscription_id, dbsub.status as subscription_status,
                       dbsub.cancelled_at, dbsub.next_billing_date
                FROM discord_bot_servers dbs
                LEFT JOIN discord_bot_subscriptions dbsub ON dbs.subscription_id = dbsub.id
                WHERE dbs.id = ? AND dbs.user_id = ?
            ", [$serverId, $userId])->fetch(PDO::FETCH_ASSOC);

            if (!$server) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Server nicht gefunden']);
                exit;
            }

            if (!$server['subscription_id']) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Keine aktive Subscription gefunden']);
                exit;
            }

            if ($server['cancelled_at']) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Subscription wurde bereits gekündigt']);
                exit;
            }

            if ($server['subscription_status'] !== 'active') {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Subscription ist nicht aktiv']);
                exit;
            }

            $cancelReason = $input['reason'] ?? 'Vom Kunden gekündigt';

            // Update subscription status
            $db->query("
                UPDATE discord_bot_subscriptions
                SET status = 'cancelled',
                    cancelled_at = NOW(),
                    cancel_reason = ?
                WHERE id = ?
            ", [$cancelReason, $server['subscription_id']]);

            // Server bleibt aktiv bis zum Ende des Abrechnungszeitraums
            // Der Cronjob wird den Server nach next_billing_date deaktivieren

            $endDate = $server['next_billing_date']
                ? date('d.m.Y', strtotime($server['next_billing_date']))
                : 'Ende des Abrechnungszeitraums';

            echo json_encode([
                'success' => true,
                'message' => 'Subscription erfolgreich gekündigt. Dein Server bleibt bis zum ' . $endDate . ' aktiv.'
            ]);
            break;

        case 'renew':
            if (!$serverId) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Server-ID erforderlich']);
                exit;
            }

            // Get server with subscription and plan details
            $server = $db->query("
                SELECT dbs.*, dbsub.id as subscription_id, dbsub.status as subscription_status,
                       dbsub.mollie_mandate_id, dbsub.next_billing_date,
                       dbp.name as plan_name, dbp.monthly_price,
                       dbp.ram_mb, dbp.cpu_percent
                FROM discord_bot_servers dbs
                LEFT JOIN discord_bot_subscriptions dbsub ON dbs.subscription_id = dbsub.id
                LEFT JOIN discord_bot_plans dbp ON dbs.plan_id = dbp.id
                WHERE dbs.id = ? AND dbs.user_id = ?
            ", [$serverId, $userId])->fetch(PDO::FETCH_ASSOC);

            if (!$server) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Server nicht gefunden']);
                exit;
            }

            if (!$server['subscription_id']) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Keine Subscription gefunden']);
                exit;
            }

            // Get user's Mollie customer ID
            $user = $db->query("SELECT * FROM users WHERE id = ?", [$userId])->fetch(PDO::FETCH_ASSOC);

            // Create Mollie payment for renewal
            require_once __DIR__ . '/../includes/mollie.php';
            $mollieService = new MollieService();

            // Ensure customer has Mollie ID
            $customerName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
            if (empty($user['mollie_customer_id'])) {
                $mollieCustomer = $mollieService->createCustomer($user['email'], $customerName);
                if ($mollieCustomer && isset($mollieCustomer['id'])) {
                    $db->query("UPDATE users SET mollie_customer_id = ? WHERE id = ?", [$mollieCustomer['id'], $userId]);
                    $user['mollie_customer_id'] = $mollieCustomer['id'];
                }
            }

            // Create payment data
            $paymentData = [
                'amount' => [
                    'currency' => 'EUR',
                    'value' => number_format($server['monthly_price'], 2, '.', '')
                ],
                'description' => 'Discord Bot Hosting Verlängerung: ' . $server['plan_name'] . ' - ' . $server['name'],
                'redirectUrl' => SITE_URL . '/dashboard/discord-bots/manage?id=' . $serverId . '&payment=success',
                'webhookUrl' => SITE_URL . '/api/webhook/discord-bot-payment.php',
                'metadata' => [
                    'type' => 'discord_bot_subscription',
                    'subscription_id' => $server['subscription_id'],
                    'server_id' => $serverId,
                    'user_id' => $userId,
                    'plan_id' => $server['plan_id'],
                    'is_renewal' => true
                ],
                'customerId' => $user['mollie_customer_id']
            ];

            // Use recurring if mandate exists, otherwise first payment
            if (!empty($server['mollie_mandate_id'])) {
                $paymentData['sequenceType'] = 'recurring';
                $paymentData['mandateId'] = $server['mollie_mandate_id'];
            } else {
                $paymentData['sequenceType'] = 'first';
            }

            try {
                $payment = $mollieService->createPayment($paymentData);
            } catch (Exception $mollieEx) {
                // If mandate issue, try with first payment type
                if (strpos($mollieEx->getMessage(), 'mandate') !== false ||
                    strpos($mollieEx->getMessage(), 'wrong mode') !== false) {
                    unset($paymentData['mandateId']);
                    $paymentData['sequenceType'] = 'first';

                    // Create new customer if needed
                    $mollieCustomer = $mollieService->createCustomer($user['email'], $customerName);
                    if ($mollieCustomer && isset($mollieCustomer['id'])) {
                        $db->query("UPDATE users SET mollie_customer_id = ? WHERE id = ?", [$mollieCustomer['id'], $userId]);
                        $paymentData['customerId'] = $mollieCustomer['id'];
                    }

                    $payment = $mollieService->createPayment($paymentData);
                } else {
                    throw $mollieEx;
                }
            }

            if ($payment && isset($payment['_links']['checkout']['href'])) {
                // Save payment record
                $db->query("
                    INSERT INTO discord_bot_payments
                    (subscription_id, user_id, mollie_payment_id, amount, status, created_at)
                    VALUES (?, ?, ?, ?, 'pending', NOW())
                ", [$server['subscription_id'], $userId, $payment['id'], $server['monthly_price']]);

                echo json_encode([
                    'success' => true,
                    'checkout_url' => $payment['_links']['checkout']['href']
                ]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Fehler beim Erstellen der Zahlung']);
            }
            break;

        case 'upgrade':
            if (!$serverId) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Server-ID erforderlich']);
                exit;
            }

            $newPlanId = (int)($input['plan_id'] ?? 0);
            if (!$newPlanId) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Plan-ID erforderlich']);
                exit;
            }

            // Get server with current plan
            $server = $db->query("
                SELECT dbs.*, dbp.monthly_price as current_price, dbp.name as current_plan_name,
                       dbsub.id as subscription_id, dbsub.status as subscription_status,
                       dbsub.current_period_start, dbsub.next_billing_date, dbsub.mollie_mandate_id
                FROM discord_bot_servers dbs
                JOIN discord_bot_plans dbp ON dbs.plan_id = dbp.id
                LEFT JOIN discord_bot_subscriptions dbsub ON dbs.subscription_id = dbsub.id
                WHERE dbs.id = ? AND dbs.user_id = ?
            ", [$serverId, $userId])->fetch(PDO::FETCH_ASSOC);

            if (!$server) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Server nicht gefunden']);
                exit;
            }

            // Get new plan
            $newPlan = $db->query("
                SELECT * FROM discord_bot_plans WHERE id = ? AND is_active = 1
            ", [$newPlanId])->fetch(PDO::FETCH_ASSOC);

            if (!$newPlan) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Plan nicht gefunden']);
                exit;
            }

            // Check if it's actually an upgrade
            if ($newPlan['monthly_price'] <= $server['current_price']) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Dieser Plan ist kein Upgrade. Nutze Downgrade stattdessen.']);
                exit;
            }

            // Calculate prorated amount
            $proratedAmount = 0;
            if ($server['next_billing_date'] && $server['current_period_start']) {
                $now = new DateTime();
                $periodStart = new DateTime($server['current_period_start']);
                $nextBilling = new DateTime($server['next_billing_date']);

                $totalDays = $periodStart->diff($nextBilling)->days;
                $remainingDays = $now->diff($nextBilling)->days;

                if ($totalDays > 0 && $remainingDays > 0) {
                    // Credit for unused time on current plan
                    $unusedCredit = ($server['current_price'] / $totalDays) * $remainingDays;
                    // Cost for remaining time on new plan
                    $newCost = ($newPlan['monthly_price'] / $totalDays) * $remainingDays;
                    // Prorated amount to pay now
                    $proratedAmount = max(0, $newCost - $unusedCredit);
                }
            }

            // Update server plan immediately
            $db->query("UPDATE discord_bot_servers SET plan_id = ? WHERE id = ?", [$newPlanId, $serverId]);

            // Update Pterodactyl server resources if needed
            require_once __DIR__ . '/../includes/PterodactylService.php';
            $pterodactyl = new PterodactylService($db->getConnection());

            if ($pterodactyl->isConfigured() && $server['pterodactyl_server_id']) {
                try {
                    $pterodactyl->updateServerResources(
                        $server['pterodactyl_server_id'],
                        $newPlan['ram_mb'],
                        $newPlan['cpu_percent'],
                        $newPlan['disk_mb']
                    );
                } catch (Exception $e) {
                    error_log("Failed to update Pterodactyl resources: " . $e->getMessage());
                }
            }

            // Update subscription next billing amount
            if ($server['subscription_id']) {
                $db->query("
                    UPDATE discord_bot_subscriptions
                    SET monthly_amount = ?
                    WHERE id = ?
                ", [$newPlan['monthly_price'], $server['subscription_id']]);
            }

            // If prorated amount > 0, create payment
            if ($proratedAmount > 0.01) {
                $user = $db->query("SELECT * FROM users WHERE id = ?", [$userId])->fetch(PDO::FETCH_ASSOC);

                require_once __DIR__ . '/../includes/mollie.php';
                $mollieService = new MollieService();

                // Ensure customer exists
                $customerName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
                if (empty($user['mollie_customer_id'])) {
                    $mollieCustomer = $mollieService->createCustomer($user['email'], $customerName);
                    if ($mollieCustomer && isset($mollieCustomer['id'])) {
                        $db->query("UPDATE users SET mollie_customer_id = ? WHERE id = ?", [$mollieCustomer['id'], $userId]);
                        $user['mollie_customer_id'] = $mollieCustomer['id'];
                    }
                }

                // Create payment
                $paymentData = [
                    'amount' => [
                        'currency' => 'EUR',
                        'value' => number_format($proratedAmount, 2, '.', '')
                    ],
                    'description' => 'Discord Bot Plan Upgrade: ' . $server['current_plan_name'] . ' → ' . $newPlan['name'],
                    'redirectUrl' => SITE_URL . '/dashboard/discord-bots/manage?id=' . $serverId . '&upgrade=success',
                    'webhookUrl' => SITE_URL . '/api/webhook/discord-bot-payment.php',
                    'metadata' => [
                        'type' => 'discord_bot_upgrade',
                        'subscription_id' => $server['subscription_id'],
                        'server_id' => $serverId,
                        'user_id' => $userId,
                        'old_plan_id' => $server['plan_id'],
                        'new_plan_id' => $newPlanId,
                        'prorated' => true
                    ],
                    'customerId' => $user['mollie_customer_id'],
                    'sequenceType' => 'oneoff'
                ];

                try {
                    $payment = $mollieService->createPayment($paymentData);

                    if ($payment && isset($payment['_links']['checkout']['href'])) {
                        // Save payment record
                        $db->query("
                            INSERT INTO discord_bot_payments
                            (subscription_id, user_id, mollie_payment_id, amount, status, created_at, description)
                            VALUES (?, ?, ?, ?, 'pending', NOW(), ?)
                        ", [
                            $server['subscription_id'],
                            $userId,
                            $payment['id'],
                            $proratedAmount,
                            'Plan Upgrade (anteilig)'
                        ]);

                        echo json_encode([
                            'success' => true,
                            'checkout_url' => $payment['_links']['checkout']['href'],
                            'prorated_amount' => $proratedAmount
                        ]);
                    } else {
                        echo json_encode(['success' => false, 'error' => 'Fehler beim Erstellen der Zahlung']);
                    }
                } catch (Exception $mollieEx) {
                    error_log("Mollie payment error: " . $mollieEx->getMessage());
                    echo json_encode(['success' => false, 'error' => 'Fehler bei der Zahlungsabwicklung']);
                }
            } else {
                // No payment needed
                echo json_encode([
                    'success' => true,
                    'message' => 'Plan erfolgreich upgegradet!'
                ]);
            }
            break;

        case 'downgrade':
            if (!$serverId) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Server-ID erforderlich']);
                exit;
            }

            $newPlanId = (int)($input['plan_id'] ?? 0);
            if (!$newPlanId) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Plan-ID erforderlich']);
                exit;
            }

            // Get server with current plan
            $server = $db->query("
                SELECT dbs.*, dbp.monthly_price as current_price, dbp.name as current_plan_name,
                       dbsub.id as subscription_id, dbsub.next_billing_date
                FROM discord_bot_servers dbs
                JOIN discord_bot_plans dbp ON dbs.plan_id = dbp.id
                LEFT JOIN discord_bot_subscriptions dbsub ON dbs.subscription_id = dbsub.id
                WHERE dbs.id = ? AND dbs.user_id = ?
            ", [$serverId, $userId])->fetch(PDO::FETCH_ASSOC);

            if (!$server) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Server nicht gefunden']);
                exit;
            }

            // Get new plan
            $newPlan = $db->query("
                SELECT * FROM discord_bot_plans WHERE id = ? AND is_active = 1
            ", [$newPlanId])->fetch(PDO::FETCH_ASSOC);

            if (!$newPlan) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Plan nicht gefunden']);
                exit;
            }

            // Check if it's actually a downgrade
            if ($newPlan['monthly_price'] >= $server['current_price']) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Dieser Plan ist kein Downgrade. Nutze Upgrade stattdessen.']);
                exit;
            }

            // Schedule downgrade for next billing period
            $db->query("
                UPDATE discord_bot_servers
                SET pending_plan_id = ?,
                    plan_change_at = ?
                WHERE id = ?
            ", [$newPlanId, $server['next_billing_date'], $serverId]);

            $nextBillingDate = $server['next_billing_date']
                ? date('d.m.Y', strtotime($server['next_billing_date']))
                : 'dem nächsten Abrechnungszeitraum';

            echo json_encode([
                'success' => true,
                'message' => 'Downgrade geplant! Der neue Plan wird am ' . $nextBillingDate . ' aktiv.'
            ]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Unbekannte Aktion: ' . $action]);
    }
} catch (Exception $e) {
    error_log("Discord Bot Subscription Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Ein Fehler ist aufgetreten: ' . $e->getMessage()]);
}
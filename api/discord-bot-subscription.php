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
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token
require_once __DIR__ . '/../includes/subscriptions.php';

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
                echo json_encode(['success' => false, 'error' => 'Zu diesem Bot gibt es kein aktives Abo.']);
                exit;
            }

            if ($server['cancelled_at']) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Das Abo ist bereits gekündigt.']);
                exit;
            }

            if ($server['subscription_status'] !== 'active') {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Das Abo ist nicht aktiv.']);
                exit;
            }

            $cancelReason = $input['reason'] ?? 'Vom Kunden gekündigt';

            // Stripe-Abo zum Ende der bezahlten Periode kündigen; der Server läuft bis dahin weiter
            $stripeSub = $db->query("SELECT stripe_subscription_id FROM discord_bot_subscriptions WHERE id = ?",
                [$server['subscription_id']])->fetchColumn();
            if ($stripeSub) {
                $cancelled = stripe()->updateSubscription($stripeSub, ['cancel_at_period_end' => true]);
                if (!$cancelled['success']) {
                    http_response_code(502);
                    error_log('Discord-Bot kündigen: ' . $cancelled['error']);
            echo json_encode(['success' => false, 'error' => 'Die Kündigung ließ sich gerade nicht speichern. Bitte versuchen Sie es noch einmal.']);
                    exit;
                }
            }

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
                'message' => 'Gekündigt. Ihr Bot läuft bis zum ' . $endDate . '.'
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
                       dbsub.stripe_subscription_id, dbsub.next_billing_date,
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

            // Läuft das Stripe-Abo noch und ist nur gekündigt, die Kündigung zurücknehmen
            $stripeSub = $db->query("SELECT stripe_subscription_id FROM discord_bot_subscriptions WHERE id = ?",
                [$server['subscription_id']])->fetchColumn();
            if ($stripeSub) {
                $current = stripe()->retrieveSubscription($stripeSub);
                if ($current['success'] && in_array($current['data']['status'] ?? '', ['active', 'trialing', 'past_due'], true)) {
                    if (!empty($current['data']['cancel_at_period_end'])) {
                        $resumed = stripe()->updateSubscription($stripeSub, ['cancel_at_period_end' => false]);
                        if (!$resumed['success']) {
                            error_log('Discord-Bot Kündigung zurücknehmen: ' . $resumed['error']);
                        echo json_encode(['success' => false, 'error' => 'Das hat nicht geklappt. Bitte versuchen Sie es noch einmal.']);
                            break;
                        }
                    }
                    $db->query("UPDATE discord_bot_subscriptions SET status = 'active', cancelled_at = NULL, cancel_reason = NULL WHERE id = ?",
                        [$server['subscription_id']]);
                    echo json_encode(['success' => true, 'message' => 'Ihr Abo läuft weiter und verlängert sich automatisch.']);
                    break;
                }
            }

            // Sonst neues Stripe-Abo (Altabo aus der Mollie-Zeit oder abgelaufen)
            $checkout = subscriptionStartCheckout('discord_bot', (int) $server['subscription_id']);
            if ($checkout['success']) {
                echo json_encode(['success' => true, 'checkout_url' => $checkout['url']]);
            } else {
                error_log('Discord-Bot verlängern: ' . $checkout['error']);
            echo json_encode(['success' => false, 'error' => 'Die Zahlung lässt sich gerade nicht starten. Bitte versuchen Sie es in ein paar Minuten noch einmal.']);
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
                       dbsub.current_period_start, dbsub.next_billing_date, dbsub.stripe_subscription_id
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
                echo json_encode(['success' => false, 'error' => 'Dieser Plan ist nicht größer als Ihr jetziger.']);
                exit;
            }

            // Ohne Stripe-Abo (Altabo aus der Mollie-Zeit) erst verlängern, dann wechseln
            if (empty($server['stripe_subscription_id'])) {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'Ihr Abo läuft noch über die alte Zahlungsart. Bitte schreiben Sie mir ein Ticket, dann stelle ich es um.']);
                break;
            }

            // Stripe bucht den Unterschied für die restliche Periode sofort anteilig ab (Rechnung in Haben über invoice.paid)
            $changed = subscriptionChangePrice($server['stripe_subscription_id'], (float) $newPlan['monthly_price'], 'always_invoice',
                'upgrade-' . $server['subscription_id'] . '-' . $newPlanId . '-' . date('YmdH'));
            if (!$changed['success']) {
                http_response_code(502);
                error_log('Discord-Bot Planwechsel: ' . $changed['error']);
            echo json_encode(['success' => false, 'error' => 'Der Wechsel ließ sich gerade nicht speichern. Bitte versuchen Sie es noch einmal.']);
                break;
            }

            // Update server plan immediately
            $db->query("UPDATE discord_bot_servers SET plan_id = ?, pending_plan_id = NULL, plan_change_at = NULL WHERE id = ?", [$newPlanId, $serverId]);

            require_once __DIR__ . '/../includes/PterodactylService.php';
            $pterodactyl = new PterodactylService($db->getConnection());
            if ($pterodactyl->isConfigured() && $server['pterodactyl_server_id']) {
                try {
                    $pterodactyl->updateServerResources($server['pterodactyl_server_id'], $newPlan['ram_mb'], $newPlan['cpu_percent'], $newPlan['disk_mb']);
                } catch (Exception $e) {
                    error_log("Failed to update Pterodactyl resources: " . $e->getMessage());
                }
            }

            $db->query("UPDATE discord_bot_subscriptions SET monthly_amount = ? WHERE id = ?", [$newPlan['monthly_price'], $server['subscription_id']]);

            echo json_encode([
                'success' => true,
                'message' => 'Gewechselt. Den anteiligen Betrag buche ich über Ihre hinterlegte Zahlungsart ab.'
            ]);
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
                       dbsub.id as subscription_id, dbsub.next_billing_date, dbsub.stripe_subscription_id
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
                echo json_encode(['success' => false, 'error' => 'Dieser Plan ist nicht kleiner als Ihr jetziger.']);
                exit;
            }

            // Stripe berechnet ab der nächsten Periode den neuen Preis (keine Erstattung für die laufende)
            if (!empty($server['stripe_subscription_id'])) {
                $changed = subscriptionChangePrice($server['stripe_subscription_id'], (float) $newPlan['monthly_price'], 'none');
                if (!$changed['success']) {
                    http_response_code(502);
                    error_log('Discord-Bot Planwechsel: ' . $changed['error']);
            echo json_encode(['success' => false, 'error' => 'Der Wechsel ließ sich gerade nicht speichern. Bitte versuchen Sie es noch einmal.']);
                    break;
                }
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
                'message' => 'Geplant. Der neue Plan gilt ab ' . $nextBillingDate . '.'
            ]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Unbekannte Aktion']);
    }
} catch (Exception $e) {
    error_log("Discord Bot Subscription Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Das hat nicht geklappt. Bitte versuchen Sie es noch einmal.']);
}
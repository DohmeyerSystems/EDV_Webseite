<?php
/**
 * Suspend Overdue Servers - Runs daily
 * Suspends Discord bot servers when payment is 1+ days overdue
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/PterodactylService.php';

// Allow CLI or authenticated HTTP requests
$isCliRequest = php_sapi_name() === 'cli';
$cronSecret = getenv('CRON_SECRET') ?: ($_ENV['CRON_SECRET'] ?? (defined('CRON_SECRET') ? CRON_SECRET : ''));
$providedSecret = $_GET['secret'] ?? $_SERVER['HTTP_X_CRON_SECRET'] ?? '';

if (!$isCliRequest) {
    // Verify secret token for HTTP requests
    if (empty($cronSecret) || empty($providedSecret) || !hash_equals($cronSecret, $providedSecret)) {
        http_response_code(403);
        die('Unauthorized');
    }
    // Set content type for HTTP response
    header('Content-Type: text/plain; charset=utf-8');
}

echo "[" . date('Y-m-d H:i:s') . "] Suspend Overdue Servers started\n";

try {
    $db = getDB();
    $pterodactyl = new PterodactylService($db->getConnection());

    if (!$pterodactyl->isConfigured()) {
        echo "ERROR: Pterodactyl is not configured\n";
        exit(1);
    }

    // Find servers with payment overdue by 1+ days that are still active
    $overdueServers = $db->query("
        SELECT
            dbs.id,
            dbs.name,
            dbs.pterodactyl_server_id,
            dbs.pterodactyl_server_identifier,
            dbs.status,
            dbs.user_id,
            dbsub.next_billing_date,
            DATEDIFF(NOW(), dbsub.next_billing_date) as days_overdue
        FROM discord_bot_servers dbs
        JOIN discord_bot_subscriptions dbsub ON dbs.subscription_id = dbsub.id
        WHERE dbs.status = 'active'
        AND dbsub.status = 'active'
        AND dbsub.next_billing_date < DATE_SUB(NOW(), INTERVAL 1 DAY)
    ")->fetchAll(PDO::FETCH_ASSOC);

    echo "Found: " . count($overdueServers) . " overdue servers to suspend\n";

    $suspendedCount = 0;

    foreach ($overdueServers as $server) {
        echo "\nProcessing server: {$server['name']} (ID: {$server['id']})\n";
        echo "  - Days overdue: {$server['days_overdue']}\n";
        echo "  - Pterodactyl Server ID: {$server['pterodactyl_server_id']}\n";

        try {
            // Suspend in Pterodactyl
            if ($server['pterodactyl_server_id']) {
                $suspended = $pterodactyl->suspendServer($server['pterodactyl_server_id']);

                if ($suspended) {
                    echo "  - Pterodactyl: Suspended successfully\n";
                } else {
                    echo "  - Pterodactyl: Failed to suspend\n";
                }
            }

            // Update database status
            $db->execute("
                UPDATE discord_bot_servers
                SET status = 'suspended', updated_at = NOW()
                WHERE id = ?
            ", [$server['id']]);

            echo "  - Database: Status updated to 'suspended'\n";
            $suspendedCount++;

        } catch (Exception $e) {
            echo "  - ERROR: " . $e->getMessage() . "\n";
            error_log("Suspend server error for ID {$server['id']}: " . $e->getMessage());
        }
    }

    echo "\n[" . date('Y-m-d H:i:s') . "] Completed: $suspendedCount servers suspended\n";

    // Delete servers that have been suspended for 3+ days (payment overdue 3+ days)
    echo "\n[" . date('Y-m-d H:i:s') . "] Checking for servers to delete (3+ days overdue)\n";

    $serversToDelete = $db->query("
        SELECT
            dbs.id,
            dbs.name,
            dbs.pterodactyl_server_id,
            dbs.pterodactyl_server_identifier,
            dbs.user_id,
            dbsub.id as subscription_id,
            dbsub.next_billing_date,
            DATEDIFF(NOW(), dbsub.next_billing_date) as days_overdue
        FROM discord_bot_servers dbs
        JOIN discord_bot_subscriptions dbsub ON dbs.subscription_id = dbsub.id
        WHERE dbs.status = 'suspended'
        AND dbsub.next_billing_date < DATE_SUB(NOW(), INTERVAL 3 DAY)
    ")->fetchAll(PDO::FETCH_ASSOC);

    echo "Found: " . count($serversToDelete) . " servers to delete\n";

    $deletedCount = 0;

    foreach ($serversToDelete as $server) {
        echo "\nDeleting server: {$server['name']} (ID: {$server['id']})\n";
        echo "  - Days overdue: {$server['days_overdue']}\n";
        echo "  - Pterodactyl Server ID: {$server['pterodactyl_server_id']}\n";

        try {
            // Delete from Pterodactyl first
            if ($server['pterodactyl_server_id']) {
                $deleted = $pterodactyl->deleteServer($server['pterodactyl_server_id']);

                if ($deleted) {
                    echo "  - Pterodactyl: Deleted successfully\n";
                } else {
                    echo "  - Pterodactyl: Failed to delete (may not exist)\n";
                }
            }

            // Delete subscription from database (payments are kept for accounting/auditing)
            $db->execute("
                DELETE FROM discord_bot_subscriptions
                WHERE id = ?
            ", [$server['subscription_id']]);

            // Delete server from database
            $db->execute("
                DELETE FROM discord_bot_servers
                WHERE id = ?
            ", [$server['id']]);

            echo "  - Database: Server and subscription deleted from database (payments retained)\n";
            $deletedCount++;

        } catch (Exception $e) {
            echo "  - ERROR: " . $e->getMessage() . "\n";
            error_log("Delete server error for ID {$server['id']}: " . $e->getMessage());
        }
    }

    echo "\n[" . date('Y-m-d H:i:s') . "] Completed: $deletedCount servers deleted\n";

} catch (Exception $e) {
    echo "FATAL ERROR: " . $e->getMessage() . "\n";
    error_log("Suspend overdue servers cron error: " . $e->getMessage());
    exit(1);
}
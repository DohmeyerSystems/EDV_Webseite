<?php
/**
 * Cron Job: Process Scheduled Plan Downgrades
 *
 * This script runs daily and processes any scheduled plan downgrades
 * that are due based on the plan_change_at timestamp.
 *
 * Schedule: Run daily at 02:00
 * Command: php /path/to/cron/process-plan-downgrades.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Nur über die Kommandozeile.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/PterodactylService.php';

$db = getDB();
$now = date('Y-m-d H:i:s');

echo "[" . date('Y-m-d H:i:s') . "] Processing scheduled plan downgrades...\n";

try {
    // Find servers with pending plan changes that are due
    $servers = $db->query("
        SELECT dbs.*,
               dbp_current.name as current_plan_name,
               dbp_current.monthly_price as current_price,
               dbp_pending.name as pending_plan_name,
               dbp_pending.monthly_price as pending_price,
               dbp_pending.ram_mb as pending_ram,
               dbp_pending.cpu_percent as pending_cpu,
               dbp_pending.disk_mb as pending_disk
        FROM discord_bot_servers dbs
        JOIN discord_bot_plans dbp_current ON dbs.plan_id = dbp_current.id
        JOIN discord_bot_plans dbp_pending ON dbs.pending_plan_id = dbp_pending.id
        WHERE dbs.pending_plan_id IS NOT NULL
          AND dbs.plan_change_at IS NOT NULL
          AND dbs.plan_change_at <= ?
          AND dbs.status = 'active'
    ", [$now])->fetchAll(PDO::FETCH_ASSOC);

    if (empty($servers)) {
        echo "No pending downgrades to process.\n";
        exit(0);
    }

    echo "Found " . count($servers) . " servers with pending downgrades.\n";

    $pterodactyl = new PterodactylService($db->getConnection());
    $processedCount = 0;
    $errorCount = 0;

    foreach ($servers as $server) {
        echo "\n[{$server['id']}] Processing: {$server['name']}\n";
        echo "  Plan change: {$server['current_plan_name']} → {$server['pending_plan_name']}\n";
        echo "  Price change: €{$server['current_price']} → €{$server['pending_price']}\n";

        try {
            // Update server plan
            $db->query("
                UPDATE discord_bot_servers
                SET plan_id = pending_plan_id,
                    pending_plan_id = NULL,
                    plan_change_at = NULL
                WHERE id = ?
            ", [$server['id']]);

            // Update Pterodactyl server resources if configured
            if ($pterodactyl->isConfigured() && $server['pterodactyl_server_id']) {
                try {
                    $pterodactyl->updateServerResources(
                        $server['pterodactyl_server_id'],
                        $server['pending_ram'],
                        $server['pending_cpu'],
                        $server['pending_disk']
                    );
                    echo "  ✓ Pterodactyl resources updated\n";
                } catch (Exception $e) {
                    echo "  ⚠ Failed to update Pterodactyl resources: " . $e->getMessage() . "\n";
                    error_log("Failed to update Pterodactyl resources for server {$server['id']}: " . $e->getMessage());
                }
            }

            // Update subscription monthly amount if exists
            if ($server['subscription_id']) {
                $db->query("
                    UPDATE discord_bot_subscriptions
                    SET monthly_amount = ?
                    WHERE id = ?
                ", [$server['pending_price'], $server['subscription_id']]);
                echo "  ✓ Subscription amount updated\n";
            }

            echo "  ✓ Plan downgrade completed successfully\n";
            $processedCount++;

        } catch (Exception $e) {
            echo "  ✗ Error: " . $e->getMessage() . "\n";
            error_log("Failed to process downgrade for server {$server['id']}: " . $e->getMessage());
            $errorCount++;
        }
    }

    echo "\n" . str_repeat('=', 50) . "\n";
    echo "Summary:\n";
    echo "  Processed: $processedCount\n";
    echo "  Errors: $errorCount\n";
    echo "  Total: " . count($servers) . "\n";
    echo str_repeat('=', 50) . "\n";

} catch (Exception $e) {
    echo "Fatal error: " . $e->getMessage() . "\n";
    error_log("Plan downgrade cron fatal error: " . $e->getMessage());
    exit(1);
}

echo "[" . date('Y-m-d H:i:s') . "] Finished.\n";
<?php
/**
 * DEBUG SCRIPT - Discord Bot Servers Status
 * Run this directly: php debug-discord-bots.php
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

echo "=================================================================\n";
echo "🐛 DISCORD BOT SERVERS DEBUG\n";
echo "=================================================================\n\n";

$db = getDB();

// Check if user is logged in
session_start();
if (!isset($_SESSION['user_id'])) {
    echo "❌ NO USER LOGGED IN!\n";
    echo "Please log in first, then run this script again.\n\n";

    // Show all users
    echo "Available users:\n";
    $users = $db->query("SELECT id, name, email FROM users LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($users as $user) {
        echo "  - ID: {$user['id']} | {$user['name']} | {$user['email']}\n";
    }
    exit(1);
}

$userId = $_SESSION['user_id'];

echo "✓ Logged in as User ID: $userId\n";
echo "  Type: " . gettype($userId) . "\n\n";

// Get ALL discord bot servers
echo "--- ALL DISCORD BOT SERVERS IN DATABASE ---\n";
$allServers = $db->query("
    SELECT
        dbs.id,
        dbs.user_id,
        dbs.name,
        dbs.status as server_status,
        dbs.subscription_id,
        dbs.created_at,
        dbsub.status as sub_status,
        dbsub.next_billing_date,
        CURDATE() as today
    FROM discord_bot_servers dbs
    LEFT JOIN discord_bot_subscriptions dbsub ON dbs.subscription_id = dbsub.id
    ORDER BY dbs.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

if (empty($allServers)) {
    echo "⚠️  NO SERVERS FOUND IN DATABASE!\n\n";
} else {
    echo "Found " . count($allServers) . " total servers:\n\n";
    foreach ($allServers as $s) {
        echo "Server ID: {$s['id']}\n";
        echo "  User ID: {$s['user_id']} " . ($s['user_id'] == $userId ? "✓ (THIS USER)" : "✗ (other user)") . "\n";
        echo "  Name: {$s['name']}\n";
        echo "  Server Status: {$s['server_status']}" . ($s['server_status'] === 'suspended' ? " 🚨 SUSPENDED!" : "") . "\n";
        echo "  Subscription ID: " . ($s['subscription_id'] ?? 'NULL') . "\n";
        echo "  Sub Status: " . ($s['sub_status'] ?? 'NULL') . "\n";
        echo "  Next Billing: " . ($s['next_billing_date'] ?? 'NULL') . "\n";
        echo "  Today: {$s['today']}\n";
        echo "  Created: {$s['created_at']}\n";
        echo "---\n";
    }
}

// Get servers for THIS user only
echo "\n--- SERVERS FOR LOGGED-IN USER (ID: $userId) ---\n";
$userServers = $db->query("
    SELECT
        dbs.id,
        dbs.name,
        dbs.status as server_status,
        dbs.subscription_id,
        dbsub.status as sub_status,
        dbsub.next_billing_date,
        CURDATE() as today,
        CASE WHEN dbsub.next_billing_date < CURDATE() THEN 'YES' ELSE 'NO' END as is_overdue
    FROM discord_bot_servers dbs
    LEFT JOIN discord_bot_subscriptions dbsub ON dbs.subscription_id = dbsub.id
    WHERE dbs.user_id = ?
", [$userId])->fetchAll(PDO::FETCH_ASSOC);

if (empty($userServers)) {
    echo "⚠️  NO SERVERS FOUND FOR THIS USER!\n";
    echo "This is why the alert banner doesn't show.\n\n";
} else {
    echo "Found " . count($userServers) . " servers for this user:\n\n";
    foreach ($userServers as $s) {
        echo "Server ID: {$s['id']} | Name: {$s['name']}\n";
        echo "  Server Status: {$s['server_status']}" . ($s['server_status'] === 'suspended' ? " 🚨" : "") . "\n";
        echo "  Sub Status: " . ($s['sub_status'] ?? 'NULL') . "\n";
        echo "  Next Billing: " . ($s['next_billing_date'] ?? 'NULL') . "\n";
        echo "  Is Overdue: " . ($s['is_overdue'] ?? 'N/A') . "\n";
        echo "---\n";
    }
}

// Test the query that triggers the alert
echo "\n--- TESTING ALERT QUERY (suspended OR overdue) ---\n";
$alertQuery = "
    SELECT
        dbs.id,
        dbs.name,
        dbs.status as server_status,
        dbsub.status as subscription_status,
        dbsub.next_billing_date,
        CASE
            WHEN dbsub.next_billing_date < CURDATE()
            THEN DATEDIFF(CURDATE(), dbsub.next_billing_date)
            ELSE 0
        END as days_overdue
    FROM discord_bot_servers dbs
    JOIN discord_bot_subscriptions dbsub ON dbs.subscription_id = dbsub.id
    WHERE dbs.user_id = ?
    AND (
        dbs.status = 'suspended'
        OR dbsub.next_billing_date < CURDATE()
    )
    ORDER BY
        CASE WHEN dbs.status = 'suspended' THEN 0 ELSE 1 END,
        dbsub.next_billing_date ASC
";

try {
    $stmt = $db->prepare($alertQuery);
    $stmt->execute([$userId]);
    $overdueServers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($overdueServers)) {
        echo "❌ Query returned 0 results - NO ALERT WILL BE SHOWN\n";
        echo "This means:\n";
        echo "  - No servers are suspended\n";
        echo "  - OR no servers have overdue billing\n";
        echo "  - OR servers don't have subscription_id set\n\n";
    } else {
        echo "✅ Query found " . count($overdueServers) . " servers - ALERT SHOULD SHOW!\n\n";
        foreach ($overdueServers as $s) {
            echo "  - {$s['name']}: Status={$s['server_status']}, Days Overdue={$s['days_overdue']}\n";
        }
        echo "\n";
    }
} catch (Exception $e) {
    echo "❌ QUERY ERROR: " . $e->getMessage() . "\n\n";
}

echo "=================================================================\n";
echo "DIAGNOSIS:\n";
echo "=================================================================\n";

if (empty($allServers)) {
    echo "🔴 NO DISCORD BOT SERVERS IN DATABASE AT ALL\n";
    echo "   → You need to create a Discord bot server first\n";
} elseif (empty($userServers)) {
    echo "🟡 SERVERS EXIST, BUT NOT FOR THIS USER (ID: $userId)\n";
    echo "   → The logged-in user doesn't own any Discord bot servers\n";
} elseif (empty($overdueServers)) {
    echo "🟡 USER HAS SERVERS, BUT NONE ARE SUSPENDED/OVERDUE\n";
    echo "   → Check if subscription_id is set correctly\n";
    echo "   → Check if server status should be 'suspended'\n";
    echo "   → Check if billing date is in the past\n";
} else {
    echo "🟢 QUERY WORKS! Alert should be visible\n";
    echo "   → If alert still doesn't show, there's a frontend/PHP issue\n";
}

echo "\n";
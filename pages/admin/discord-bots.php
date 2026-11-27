<?php
requireAuth();
requireRole('admin');

$pageTitle = 'Discord Bot Verwaltung - Admin';
$pageDescription = 'Verwalten Sie Discord Bot Server und Subscriptions';

$db = getDB();
require_once __DIR__ . '/../../includes/PterodactylService.php';

$pterodactyl = new PterodactylService($db);
$pterodactylConfigured = $pterodactyl->isConfigured();

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');

    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'create_server':
            $userId = trim($_POST['user_id'] ?? '');
            $planId = intval($_POST['plan_id'] ?? 0);
            $serverName = trim($_POST['server_name'] ?? '');
            $language = $_POST['language'] ?? 'nodejs';
            $createOnPterodactyl = isset($_POST['create_on_pterodactyl']);
            $isFree = isset($_POST['is_free']);

            // Manual Pterodactyl linking
            $pteroServerId = intval($_POST['pterodactyl_server_id'] ?? 0);
            $pteroServerUuid = trim($_POST['pterodactyl_server_uuid'] ?? '');
            $pteroServerIdentifier = trim($_POST['pterodactyl_server_identifier'] ?? '');

            if (empty($userId) || empty($planId) || empty($serverName)) {
                echo json_encode(['success' => false, 'error' => 'Bitte alle Pflichtfelder ausfüllen']);
                exit;
            }

            try {
                // Get plan info
                $plan = $db->fetch("SELECT * FROM discord_bot_plans WHERE id = ?", [$planId]);
                if (!$plan) {
                    throw new Exception('Plan nicht gefunden');
                }

                $pteroData = [
                    'server_id' => null,
                    'server_uuid' => null,
                    'server_identifier' => null,
                    'user_id' => null
                ];

                // Create on Pterodactyl if requested
                if ($createOnPterodactyl && $pterodactylConfigured) {
                    // Get user info
                    $user = $db->fetch("SELECT * FROM users WHERE id = ?", [$userId]);
                    if (!$user) {
                        throw new Exception('Benutzer nicht gefunden');
                    }

                    // Check/create Pterodactyl user (getOrCreateUser handles existing users)
                    $pteroUser = $db->fetch("SELECT * FROM pterodactyl_users WHERE user_id = ?", [$userId]);
                    if (!$pteroUser) {
                        $pteroUserResult = $pterodactyl->getOrCreateUser(
                            $userId,
                            $user['email'],
                            $user['first_name'] ?? 'User',
                            $user['last_name'] ?? $userId
                        );
                        $pteroData['user_id'] = $pteroUserResult['id'];
                    } else {
                        $pteroData['user_id'] = $pteroUser['pterodactyl_user_id'];
                    }

                    // Egg IDs for each language
                    $eggIds = [
                        'nodejs' => 15,
                        'python' => 16,
                        'java' => 17
                    ];
                    $eggId = $eggIds[$language] ?? $eggIds['nodejs'];
                    $nestId = PTERODACTYL_DEFAULT_NEST_ID ?? 1;

                    // Fetch egg configuration from Pterodactyl (includes variables, docker_image, startup)
                    $eggData = $pterodactyl->getEgg($nestId, $eggId);

                    if (empty($eggData)) {
                        throw new Exception('Egg nicht gefunden auf Pterodactyl (Nest: ' . $nestId . ', Egg: ' . $eggId . ')');
                    }

                    // Build environment from egg variables with their default values
                    $environment = [];
                    if (isset($eggData['relationships']['variables']['data'])) {
                        foreach ($eggData['relationships']['variables']['data'] as $variable) {
                            $var = $variable['attributes'];
                            $environment[$var['env_variable']] = $var['default_value'] ?? '';
                        }
                    }

                    // Create server using egg's docker_image and startup
                    $serverResult = $pterodactyl->createServer([
                        'name' => $serverName,
                        'pterodactyl_user_id' => $pteroData['user_id'],
                        'egg_id' => $eggId,
                        'docker_image' => $eggData['docker_image'] ?? 'ghcr.io/pterodactyl/yolks:nodejs_18',
                        'startup' => $eggData['startup'] ?? 'echo "No startup command"',
                        'environment' => $environment,
                        'memory' => $plan['ram_mb'],
                        'cpu' => $plan['cpu_percent'],
                        'disk' => $plan['disk_mb'],
                        'databases' => $plan['database_limit'] ?? 0,
                        'backups' => $plan['backup_limit'] ?? 2,
                        'allocation_id' => null // Auto-assign
                    ]);

                    $pteroData['server_id'] = $serverResult['id'];
                    $pteroData['server_uuid'] = $serverResult['uuid'];
                    $pteroData['server_identifier'] = $serverResult['identifier'];
                } elseif ($pteroServerId > 0) {
                    // Manual linking
                    $pteroData['server_id'] = $pteroServerId;
                    $pteroData['server_uuid'] = $pteroServerUuid;
                    $pteroData['server_identifier'] = $pteroServerIdentifier;
                }

                // Create server record
                $db->execute(
                    "INSERT INTO discord_bot_servers (user_id, plan_id, name, language, status, pterodactyl_server_id, pterodactyl_server_uuid, pterodactyl_server_identifier, pterodactyl_user_id) VALUES (?, ?, ?, ?, 'active', ?, ?, ?, ?)",
                    [$userId, $planId, $serverName, $language, $pteroData['server_id'], $pteroData['server_uuid'], $pteroData['server_identifier'], $pteroData['user_id']]
                );
                $serverId = $db->getConnection()->lastInsertId();

                // Always create subscription (free servers get amount = 0)
                $subscriptionAmount = $isFree ? 0 : $plan['monthly_price'];
                $db->execute(
                    "INSERT INTO discord_bot_subscriptions (user_id, server_id, plan_id, status, amount, current_period_start, current_period_end, next_billing_date) VALUES (?, ?, ?, 'active', ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 1 MONTH), DATE_ADD(CURDATE(), INTERVAL 1 MONTH))",
                    [$userId, $serverId, $planId, $subscriptionAmount]
                );
                $subscriptionId = $db->getConnection()->lastInsertId();

                $db->execute("UPDATE discord_bot_servers SET subscription_id = ? WHERE id = ?", [$subscriptionId, $serverId]);

                echo json_encode(['success' => true, 'server_id' => $serverId]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;

        case 'update_server':
            $id = intval($_POST['id'] ?? 0);
            $planId = intval($_POST['plan_id'] ?? 0);
            $serverName = trim($_POST['server_name'] ?? '');
            $status = $_POST['status'] ?? 'active';
            $language = $_POST['language'] ?? 'nodejs';

            try {
                $db->execute(
                    "UPDATE discord_bot_servers SET plan_id = ?, name = ?, status = ?, language = ?, updated_at = NOW() WHERE id = ?",
                    [$planId, $serverName, $status, $language, $id]
                );
                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;

        case 'suspend_server':
            $id = intval($_POST['id'] ?? 0);

            try {
                $server = $db->fetch("SELECT * FROM discord_bot_servers WHERE id = ?", [$id]);
                if (!$server) {
                    throw new Exception('Server nicht gefunden');
                }

                // Suspend on Pterodactyl
                if ($pterodactylConfigured && $server['pterodactyl_server_id']) {
                    $pterodactyl->suspendServer($server['pterodactyl_server_id']);
                }

                $db->execute("UPDATE discord_bot_servers SET status = 'suspended', updated_at = NOW() WHERE id = ?", [$id]);
                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;

        case 'unsuspend_server':
            $id = intval($_POST['id'] ?? 0);

            try {
                $server = $db->fetch("SELECT * FROM discord_bot_servers WHERE id = ?", [$id]);
                if (!$server) {
                    throw new Exception('Server nicht gefunden');
                }

                // Unsuspend on Pterodactyl
                if ($pterodactylConfigured && $server['pterodactyl_server_id']) {
                    $pterodactyl->unsuspendServer($server['pterodactyl_server_id']);
                }

                $db->execute("UPDATE discord_bot_servers SET status = 'active', updated_at = NOW() WHERE id = ?", [$id]);
                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;

        case 'delete_server':
            $id = intval($_POST['id'] ?? 0);
            $deleteOnPterodactyl = isset($_POST['delete_on_pterodactyl']);

            try {
                $server = $db->fetch("SELECT * FROM discord_bot_servers WHERE id = ?", [$id]);
                if (!$server) {
                    throw new Exception('Server nicht gefunden');
                }

                // Delete on Pterodactyl
                if ($deleteOnPterodactyl && $pterodactylConfigured && $server['pterodactyl_server_id']) {
                    $pterodactyl->deleteServer($server['pterodactyl_server_id']);
                }

                // Delete subscriptions and payments
                $db->execute("DELETE FROM discord_bot_payments WHERE subscription_id IN (SELECT id FROM discord_bot_subscriptions WHERE server_id = ?)", [$id]);
                $db->execute("DELETE FROM discord_bot_subscriptions WHERE server_id = ?", [$id]);
                $db->execute("DELETE FROM discord_bot_servers WHERE id = ?", [$id]);

                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;

        case 'update_subscription':
            $serverId = intval($_POST['server_id'] ?? 0);
            $status = $_POST['subscription_status'] ?? 'active';
            $amount = floatval($_POST['amount'] ?? 0);
            $nextBilling = $_POST['next_billing_date'] ?? null;

            try {
                $subscription = $db->fetch("SELECT * FROM discord_bot_subscriptions WHERE server_id = ?", [$serverId]);

                if ($subscription) {
                    // If status is set to active, also clear cancelled_at
                    if ($status === 'active') {
                        $db->execute(
                            "UPDATE discord_bot_subscriptions SET status = ?, amount = ?, next_billing_date = ?, cancelled_at = NULL, updated_at = NOW() WHERE server_id = ?",
                            [$status, $amount, $nextBilling, $serverId]
                        );
                    } else {
                        $db->execute(
                            "UPDATE discord_bot_subscriptions SET status = ?, amount = ?, next_billing_date = ?, updated_at = NOW() WHERE server_id = ?",
                            [$status, $amount, $nextBilling, $serverId]
                        );
                    }
                } else {
                    // Create new subscription
                    $server = $db->fetch("SELECT * FROM discord_bot_servers WHERE id = ?", [$serverId]);
                    if ($server) {
                        $db->execute(
                            "INSERT INTO discord_bot_subscriptions (user_id, server_id, plan_id, status, amount, current_period_start, next_billing_date) VALUES (?, ?, ?, ?, ?, CURDATE(), ?)",
                            [$server['user_id'], $serverId, $server['plan_id'], $status, $amount, $nextBilling]
                        );
                        $subscriptionId = $db->getConnection()->lastInsertId();
                        $db->execute("UPDATE discord_bot_servers SET subscription_id = ? WHERE id = ?", [$subscriptionId, $serverId]);
                    }
                }

                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;

        case 'add_manual_payment':
            $serverId = intval($_POST['server_id'] ?? 0);
            $amount = floatval($_POST['amount'] ?? 0);
            $description = trim($_POST['description'] ?? 'Manuelle Zahlung');

            try {
                $server = $db->fetch("SELECT s.*, sub.id as subscription_id FROM discord_bot_servers s LEFT JOIN discord_bot_subscriptions sub ON s.subscription_id = sub.id WHERE s.id = ?", [$serverId]);

                if (!$server) {
                    throw new Exception('Server nicht gefunden');
                }

                $subscriptionId = $server['subscription_id'];

                // Create subscription if doesn't exist
                if (!$subscriptionId) {
                    $db->execute(
                        "INSERT INTO discord_bot_subscriptions (user_id, server_id, plan_id, status, amount, current_period_start, next_billing_date) VALUES (?, ?, ?, 'active', ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 1 MONTH))",
                        [$server['user_id'], $serverId, $server['plan_id'], $amount]
                    );
                    $subscriptionId = $db->getConnection()->lastInsertId();
                    $db->execute("UPDATE discord_bot_servers SET subscription_id = ? WHERE id = ?", [$subscriptionId, $serverId]);
                }

                // Add payment
                $db->execute(
                    "INSERT INTO discord_bot_payments (subscription_id, user_id, amount, status, description, paid_at) VALUES (?, ?, ?, 'paid', ?, NOW())",
                    [$subscriptionId, $server['user_id'], $amount, $description]
                );

                // Extend subscription
                $db->execute(
                    "UPDATE discord_bot_subscriptions SET next_billing_date = DATE_ADD(COALESCE(next_billing_date, CURDATE()), INTERVAL 1 MONTH), current_period_end = DATE_ADD(COALESCE(current_period_end, CURDATE()), INTERVAL 1 MONTH) WHERE id = ?",
                    [$subscriptionId]
                );

                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;

        case 'update_resources':
            $id = intval($_POST['id'] ?? 0);
            $ramMb = intval($_POST['ram_mb'] ?? 512);
            $cpuPercent = intval($_POST['cpu_percent'] ?? 100);
            $diskMb = intval($_POST['disk_mb'] ?? 5120);

            try {
                $server = $db->fetch("SELECT * FROM discord_bot_servers WHERE id = ?", [$id]);
                if (!$server) {
                    throw new Exception('Server nicht gefunden');
                }

                // Update on Pterodactyl
                if ($pterodactylConfigured && $server['pterodactyl_server_id']) {
                    // Get current server info to get allocation
                    $pteroServer = $pterodactyl->getServer($server['pterodactyl_server_id']);
                    $allocationId = $pteroServer['allocation'] ?? null;

                    if (!$allocationId) {
                        throw new Exception('Pterodactyl Allocation nicht gefunden');
                    }

                    $pterodactyl->updateServerBuild($server['pterodactyl_server_id'], [
                        'allocation_id' => $allocationId,
                        'memory' => $ramMb,
                        'cpu' => $cpuPercent,
                        'disk' => $diskMb
                    ]);
                }

                echo json_encode(['success' => true, 'message' => 'Ressourcen auf Pterodactyl aktualisiert']);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;
    }
}

// Get all servers with user and plan info
$servers = $db->fetchAll("
    SELECT s.*,
           u.email as user_email,
           CONCAT(u.first_name, ' ', u.last_name) as user_name,
           p.name as plan_name,
           p.monthly_price,
           p.ram_mb,
           p.cpu_percent,
           p.disk_mb,
           sub.status as subscription_status,
           sub.next_billing_date,
           sub.amount as subscription_amount
    FROM discord_bot_servers s
    LEFT JOIN users u ON s.user_id = u.id
    LEFT JOIN discord_bot_plans p ON s.plan_id = p.id
    LEFT JOIN discord_bot_subscriptions sub ON s.subscription_id = sub.id
    ORDER BY s.created_at DESC
");

// Get all users for dropdown
$users = $db->fetchAll("SELECT id, email, first_name, last_name FROM users ORDER BY email");

// Get all plans
$plans = $db->fetchAll("SELECT * FROM discord_bot_plans WHERE is_active = 1 ORDER BY sort_order");

// Stats
$stats = [
    'total' => count($servers),
    'active' => count(array_filter($servers, fn($s) => $s['status'] === 'active')),
    'suspended' => count(array_filter($servers, fn($s) => $s['status'] === 'suspended')),
    'revenue' => array_sum(array_map(fn($s) => $s['subscription_amount'] ?? 0, array_filter($servers, fn($s) => $s['subscription_status'] === 'active')))
];

// Status labels
$statusLabels = [
    'pending' => ['label' => 'Ausstehend', 'class' => 'bg-yellow-100 text-yellow-800'],
    'installing' => ['label' => 'Installiert', 'class' => 'bg-blue-100 text-blue-800'],
    'active' => ['label' => 'Aktiv', 'class' => 'bg-green-100 text-green-800'],
    'suspended' => ['label' => 'Gesperrt', 'class' => 'bg-red-100 text-red-800'],
    'cancelled' => ['label' => 'Gekündigt', 'class' => 'bg-gray-100 text-gray-800']
];

$languageLabels = [
    'nodejs' => ['label' => 'Node.js', 'icon' => 'fab fa-node-js', 'color' => 'text-green-600'],
    'python' => ['label' => 'Python', 'icon' => 'fab fa-python', 'color' => 'text-blue-600'],
    'java' => ['label' => 'Java', 'icon' => 'fab fa-java', 'color' => 'text-red-600']
];

ob_start();
?>

<div class="max-w-7xl mx-auto px-4 py-8">
    <!-- Header -->
    <div class="flex items-center justify-between mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-900">Discord Bot Verwaltung</h1>
            <p class="text-gray-600">Verwalten Sie alle Discord Bot Server und Subscriptions</p>
        </div>
        <div class="flex gap-3">
            <?php if (!$pterodactylConfigured): ?>
                <div class="px-4 py-2 bg-yellow-100 text-yellow-800 rounded-lg text-sm">
                    <i class="fas fa-exclamation-triangle mr-2"></i>
                    Pterodactyl nicht konfiguriert
                </div>
            <?php endif; ?>
            <button onclick="openCreateModal()"
                    class="px-6 py-3 bg-gradient-to-r from-purple-500 to-purple-600 text-white rounded-xl font-semibold hover:from-purple-600 hover:to-purple-700 shadow-lg">
                <i class="fas fa-plus mr-2"></i>
                Server erstellen
            </button>
        </div>
    </div>

    <!-- Stats -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div class="bg-white rounded-xl shadow-lg p-6 border-l-4 border-purple-500">
            <div class="flex items-center">
                <div class="p-3 bg-purple-100 rounded-xl">
                    <i class="fas fa-robot text-purple-600 text-xl"></i>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Gesamt Server</h3>
                    <p class="text-2xl font-bold text-gray-900"><?= $stats['total'] ?></p>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-xl shadow-lg p-6 border-l-4 border-green-500">
            <div class="flex items-center">
                <div class="p-3 bg-green-100 rounded-xl">
                    <i class="fas fa-check-circle text-green-600 text-xl"></i>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Aktiv</h3>
                    <p class="text-2xl font-bold text-gray-900"><?= $stats['active'] ?></p>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-xl shadow-lg p-6 border-l-4 border-red-500">
            <div class="flex items-center">
                <div class="p-3 bg-red-100 rounded-xl">
                    <i class="fas fa-ban text-red-600 text-xl"></i>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Gesperrt</h3>
                    <p class="text-2xl font-bold text-gray-900"><?= $stats['suspended'] ?></p>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-xl shadow-lg p-6 border-l-4 border-blue-500">
            <div class="flex items-center">
                <div class="p-3 bg-blue-100 rounded-xl">
                    <i class="fas fa-euro-sign text-blue-600 text-xl"></i>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Monatl. Umsatz</h3>
                    <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['revenue'], 2) ?>€</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Server Table -->
    <div class="bg-white shadow-xl rounded-xl overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 bg-gradient-to-r from-purple-500 to-purple-600">
            <h2 class="text-lg font-bold text-white">
                <i class="fas fa-server mr-2"></i>
                Alle Discord Bot Server
            </h2>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Server</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Kunde</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Plan</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Sprache</th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Subscription</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Pterodactyl</th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Aktionen</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php if (empty($servers)): ?>
                        <tr>
                            <td colspan="8" class="px-6 py-12 text-center text-gray-500">
                                <i class="fas fa-robot text-4xl mb-4 text-gray-300"></i>
                                <p>Noch keine Discord Bot Server vorhanden</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($servers as $server): ?>
                            <tr class="hover:bg-purple-50 transition-colors">
                                <td class="px-6 py-4">
                                    <div class="text-sm font-bold text-gray-900"><?= htmlspecialchars($server['name']) ?></div>
                                    <div class="text-xs text-gray-500">ID: <?= $server['id'] ?></div>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="text-sm text-gray-900"><?= htmlspecialchars($server['user_name'] ?? 'N/A') ?></div>
                                    <div class="text-xs text-gray-500"><?= htmlspecialchars($server['user_email'] ?? $server['user_id']) ?></div>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="text-sm font-medium text-gray-900"><?= htmlspecialchars($server['plan_name'] ?? 'N/A') ?></div>
                                    <div class="text-xs text-gray-500">
                                        <?= $server['ram_mb'] ?? 0 ?>MB RAM | <?= $server['cpu_percent'] ?? 0 ?>% CPU
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <?php $lang = $languageLabels[$server['language']] ?? $languageLabels['nodejs']; ?>
                                    <span class="<?= $lang['color'] ?>">
                                        <i class="<?= $lang['icon'] ?> mr-1"></i>
                                        <?= $lang['label'] ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <?php $status = $statusLabels[$server['status']] ?? $statusLabels['pending']; ?>
                                    <span class="px-3 py-1 text-xs font-semibold rounded-full <?= $status['class'] ?>">
                                        <?= $status['label'] ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4">
                                    <?php if ($server['subscription_status']): ?>
                                        <div class="text-sm font-medium text-gray-900">
                                            <?= number_format($server['subscription_amount'] ?? 0, 2) ?>€/Monat
                                        </div>
                                        <div class="text-xs text-gray-500">
                                            Nächste: <?= $server['next_billing_date'] ? date('d.m.Y', strtotime($server['next_billing_date'])) : 'N/A' ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-xs text-gray-400">Keine Subscription</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4">
                                    <?php if ($server['pterodactyl_server_id']): ?>
                                        <span class="text-xs text-green-600">
                                            <i class="fas fa-link mr-1"></i>
                                            ID: <?= $server['pterodactyl_server_id'] ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-xs text-gray-400">Nicht verknüpft</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <div class="flex justify-center gap-1">
                                        <button onclick='openEditModal(<?= json_encode($server) ?>)'
                                                class="p-2 bg-blue-100 text-blue-600 rounded-lg hover:bg-blue-200" title="Bearbeiten">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button onclick='openSubscriptionModal(<?= json_encode($server) ?>)'
                                                class="p-2 bg-green-100 text-green-600 rounded-lg hover:bg-green-200" title="Subscription">
                                            <i class="fas fa-credit-card"></i>
                                        </button>
                                        <?php if ($server['status'] === 'active'): ?>
                                            <button onclick="suspendServer(<?= $server['id'] ?>)"
                                                    class="p-2 bg-yellow-100 text-yellow-600 rounded-lg hover:bg-yellow-200" title="Sperren">
                                                <i class="fas fa-pause"></i>
                                            </button>
                                        <?php elseif ($server['status'] === 'suspended'): ?>
                                            <button onclick="unsuspendServer(<?= $server['id'] ?>)"
                                                    class="p-2 bg-green-100 text-green-600 rounded-lg hover:bg-green-200" title="Entsperren">
                                                <i class="fas fa-play"></i>
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($server['pterodactyl_server_id'] && $pterodactylConfigured): ?>
                                            <button onclick='openResourcesModal(<?= json_encode($server) ?>)'
                                                    class="p-2 bg-purple-100 text-purple-600 rounded-lg hover:bg-purple-200" title="Ressourcen">
                                                <i class="fas fa-sliders-h"></i>
                                            </button>
                                        <?php endif; ?>
                                        <button onclick="deleteServer(<?= $server['id'] ?>, '<?= htmlspecialchars($server['name']) ?>', <?= $server['pterodactyl_server_id'] ? 'true' : 'false' ?>)"
                                                class="p-2 bg-red-100 text-red-600 rounded-lg hover:bg-red-200" title="Löschen">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Create Server Modal -->
<div id="createModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full max-h-[90vh] overflow-y-auto">
        <div class="p-6 border-b border-gray-200 flex items-center justify-between">
            <h3 class="text-xl font-bold text-gray-900">Server erstellen</h3>
            <button onclick="closeModal('createModal')" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times text-2xl"></i>
            </button>
        </div>

        <form id="createForm" class="p-6">
            <input type="hidden" name="action" value="create_server">

            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Kunde *</label>
                    <select name="user_id" required class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-purple-500">
                        <option value="">Kunde auswählen...</option>
                        <?php foreach ($users as $user): ?>
                            <option value="<?= htmlspecialchars($user['id']) ?>">
                                <?= htmlspecialchars($user['email']) ?> (<?= htmlspecialchars(trim($user['first_name'] . ' ' . $user['last_name'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Server Name *</label>
                    <input type="text" name="server_name" required
                           class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-purple-500"
                           placeholder="Mein Discord Bot">
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Plan *</label>
                        <select name="plan_id" required class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-purple-500">
                            <?php foreach ($plans as $plan): ?>
                                <option value="<?= $plan['id'] ?>"><?= htmlspecialchars($plan['name']) ?> (<?= number_format($plan['monthly_price'], 2) ?>€)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Sprache</label>
                        <select name="language" class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-purple-500">
                            <option value="nodejs">Node.js</option>
                            <option value="python">Python</option>
                            <option value="java">Java</option>
                        </select>
                    </div>
                </div>

                <div class="border-t pt-4 mt-4">
                    <h4 class="text-sm font-bold text-gray-700 mb-3">Pterodactyl Integration</h4>

                    <?php if ($pterodactylConfigured): ?>
                        <label class="flex items-center mb-3">
                            <input type="checkbox" name="create_on_pterodactyl" id="createOnPterodactyl"
                                   class="w-5 h-5 text-purple-600 border-2 border-gray-300 rounded"
                                   onchange="togglePterodactylFields()">
                            <span class="ml-2 text-sm text-gray-700">Server auf Pterodactyl erstellen</span>
                        </label>
                    <?php endif; ?>

                    <div id="manualPterodactylFields" class="space-y-3 mt-3 p-4 bg-gray-50 rounded-lg">
                        <p class="text-xs text-gray-500 mb-2">Oder existierenden Pterodactyl Server verknüpfen:</p>
                        <div class="grid grid-cols-3 gap-2">
                            <div>
                                <label class="block text-xs text-gray-600 mb-1">Server ID</label>
                                <input type="number" name="pterodactyl_server_id"
                                       class="w-full border border-gray-300 rounded px-2 py-1.5 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs text-gray-600 mb-1">UUID</label>
                                <input type="text" name="pterodactyl_server_uuid"
                                       class="w-full border border-gray-300 rounded px-2 py-1.5 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs text-gray-600 mb-1">Identifier</label>
                                <input type="text" name="pterodactyl_server_identifier"
                                       class="w-full border border-gray-300 rounded px-2 py-1.5 text-sm">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="border-t pt-4">
                    <label class="flex items-center">
                        <input type="checkbox" name="is_free" class="w-5 h-5 text-purple-600 border-2 border-gray-300 rounded">
                        <span class="ml-2 text-sm text-gray-700">Kostenloser Server (keine Subscription)</span>
                    </label>
                </div>
            </div>

            <div class="mt-6 flex gap-3">
                <button type="button" onclick="closeModal('createModal')"
                        class="flex-1 px-6 py-3 bg-gray-200 text-gray-700 rounded-lg font-semibold hover:bg-gray-300">
                    Abbrechen
                </button>
                <button type="submit"
                        class="flex-1 px-6 py-3 bg-gradient-to-r from-purple-500 to-purple-600 text-white rounded-lg font-semibold hover:from-purple-600 hover:to-purple-700 shadow-lg">
                    <i class="fas fa-plus mr-2"></i>
                    Erstellen
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Server Modal -->
<div id="editModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full max-h-[90vh] overflow-y-auto">
        <div class="p-6 border-b border-gray-200 flex items-center justify-between">
            <h3 class="text-xl font-bold text-gray-900">Server bearbeiten</h3>
            <button onclick="closeModal('editModal')" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times text-2xl"></i>
            </button>
        </div>

        <form id="editForm" class="p-6">
            <input type="hidden" name="action" value="update_server">
            <input type="hidden" name="id" id="edit-id">

            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Server Name *</label>
                    <input type="text" name="server_name" id="edit-name" required
                           class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-purple-500">
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Plan</label>
                        <select name="plan_id" id="edit-plan" class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-purple-500">
                            <?php foreach ($plans as $plan): ?>
                                <option value="<?= $plan['id'] ?>"><?= htmlspecialchars($plan['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Sprache</label>
                        <select name="language" id="edit-language" class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-purple-500">
                            <option value="nodejs">Node.js</option>
                            <option value="python">Python</option>
                            <option value="java">Java</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Status</label>
                    <select name="status" id="edit-status" class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-purple-500">
                        <option value="pending">Ausstehend</option>
                        <option value="installing">Installiert</option>
                        <option value="active">Aktiv</option>
                        <option value="suspended">Gesperrt</option>
                        <option value="cancelled">Gekündigt</option>
                    </select>
                </div>
            </div>

            <div class="mt-6 flex gap-3">
                <button type="button" onclick="closeModal('editModal')"
                        class="flex-1 px-6 py-3 bg-gray-200 text-gray-700 rounded-lg font-semibold hover:bg-gray-300">
                    Abbrechen
                </button>
                <button type="submit"
                        class="flex-1 px-6 py-3 bg-gradient-to-r from-purple-500 to-purple-600 text-white rounded-lg font-semibold hover:from-purple-600 hover:to-purple-700 shadow-lg">
                    <i class="fas fa-save mr-2"></i>
                    Speichern
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Subscription Modal -->
<div id="subscriptionModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full max-h-[90vh] overflow-y-auto">
        <div class="p-6 border-b border-gray-200 flex items-center justify-between">
            <h3 class="text-xl font-bold text-gray-900">Subscription verwalten</h3>
            <button onclick="closeModal('subscriptionModal')" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times text-2xl"></i>
            </button>
        </div>

        <div class="p-6">
            <input type="hidden" id="sub-server-id">

            <!-- Update Subscription -->
            <form id="subscriptionForm" class="space-y-4 border-b pb-6 mb-6">
                <input type="hidden" name="action" value="update_subscription">
                <input type="hidden" name="server_id" id="sub-form-server-id">

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Status</label>
                        <select name="subscription_status" id="sub-status" class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-purple-500">
                            <option value="pending">Ausstehend</option>
                            <option value="active">Aktiv</option>
                            <option value="paused">Pausiert</option>
                            <option value="cancelled">Gekündigt</option>
                            <option value="expired">Abgelaufen</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Betrag (€)</label>
                        <input type="number" name="amount" id="sub-amount" step="0.01" min="0"
                               class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-purple-500">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Nächste Abrechnung</label>
                    <input type="date" name="next_billing_date" id="sub-next-billing"
                           class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-purple-500">
                </div>

                <button type="submit"
                        class="w-full px-6 py-3 bg-blue-600 text-white rounded-lg font-semibold hover:bg-blue-700">
                    <i class="fas fa-save mr-2"></i>
                    Subscription aktualisieren
                </button>
            </form>

            <!-- Add Manual Payment -->
            <form id="paymentForm" class="space-y-4">
                <input type="hidden" name="action" value="add_manual_payment">
                <input type="hidden" name="server_id" id="payment-server-id">

                <h4 class="font-bold text-gray-700">Manuelle Zahlung hinzufügen</h4>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Betrag (€)</label>
                        <input type="number" name="amount" step="0.01" min="0" required
                               class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-purple-500">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Beschreibung</label>
                        <input type="text" name="description" value="Manuelle Zahlung"
                               class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-purple-500">
                    </div>
                </div>

                <button type="submit"
                        class="w-full px-6 py-3 bg-green-600 text-white rounded-lg font-semibold hover:bg-green-700">
                    <i class="fas fa-plus mr-2"></i>
                    Zahlung hinzufügen (+1 Monat)
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Resources Modal -->
<div id="resourcesModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full">
        <div class="p-6 border-b border-gray-200 flex items-center justify-between">
            <h3 class="text-xl font-bold text-gray-900">Ressourcen anpassen</h3>
            <button onclick="closeModal('resourcesModal')" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times text-2xl"></i>
            </button>
        </div>

        <form id="resourcesForm" class="p-6">
            <input type="hidden" name="action" value="update_resources">
            <input type="hidden" name="id" id="res-id">

            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">RAM (MB)</label>
                    <input type="number" name="ram_mb" id="res-ram" min="128" step="128"
                           class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-purple-500">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">CPU (%)</label>
                    <input type="number" name="cpu_percent" id="res-cpu" min="25" step="25"
                           class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-purple-500">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Disk (MB)</label>
                    <input type="number" name="disk_mb" id="res-disk" min="512" step="512"
                           class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-purple-500">
                </div>
            </div>

            <div class="mt-6 flex gap-3">
                <button type="button" onclick="closeModal('resourcesModal')"
                        class="flex-1 px-6 py-3 bg-gray-200 text-gray-700 rounded-lg font-semibold hover:bg-gray-300">
                    Abbrechen
                </button>
                <button type="submit"
                        class="flex-1 px-6 py-3 bg-gradient-to-r from-purple-500 to-purple-600 text-white rounded-lg font-semibold hover:from-purple-600 hover:to-purple-700 shadow-lg">
                    <i class="fas fa-save mr-2"></i>
                    Aktualisieren
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openCreateModal() {
    document.getElementById('createForm').reset();
    document.getElementById('createModal').classList.remove('hidden');
}

function openEditModal(server) {
    document.getElementById('edit-id').value = server.id;
    document.getElementById('edit-name').value = server.name;
    document.getElementById('edit-plan').value = server.plan_id;
    document.getElementById('edit-language').value = server.language;
    document.getElementById('edit-status').value = server.status;
    document.getElementById('editModal').classList.remove('hidden');
}

function openSubscriptionModal(server) {
    document.getElementById('sub-server-id').value = server.id;
    document.getElementById('sub-form-server-id').value = server.id;
    document.getElementById('payment-server-id').value = server.id;
    document.getElementById('sub-status').value = server.subscription_status || 'pending';
    document.getElementById('sub-amount').value = server.subscription_amount || server.monthly_price || 0;
    document.getElementById('sub-next-billing').value = server.next_billing_date || '';
    document.getElementById('subscriptionModal').classList.remove('hidden');
}

function openResourcesModal(server) {
    document.getElementById('res-id').value = server.id;
    document.getElementById('res-ram').value = server.ram_mb || 512;
    document.getElementById('res-cpu').value = server.cpu_percent || 100;
    document.getElementById('res-disk').value = server.disk_mb || 5120;
    document.getElementById('resourcesModal').classList.remove('hidden');
}

function closeModal(id) {
    document.getElementById(id).classList.add('hidden');
}

function togglePterodactylFields() {
    const checked = document.getElementById('createOnPterodactyl').checked;
    document.getElementById('manualPterodactylFields').style.display = checked ? 'none' : 'block';
}

async function suspendServer(id) {
    const confirmed = await customModal.confirm('Server wirklich sperren?', 'Server sperren');
    if (!confirmed) return;

    const formData = new FormData();
    formData.append('action', 'suspend_server');
    formData.append('id', id);

    fetch('/admin/discord-bots', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                customModal.success('Server gesperrt!').then(() => location.reload());
            } else {
                customModal.error(data.error || 'Fehler beim Sperren');
            }
        });
}

async function unsuspendServer(id) {
    const formData = new FormData();
    formData.append('action', 'unsuspend_server');
    formData.append('id', id);

    fetch('/admin/discord-bots', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                customModal.success('Server entsperrt!').then(() => location.reload());
            } else {
                customModal.error(data.error || 'Fehler beim Entsperren');
            }
        });
}

async function deleteServer(id, name, hasPterodactyl) {
    let message = `Server "${name}" wirklich löschen?`;
    if (hasPterodactyl) {
        message += '\n\nSoll der Server auch auf Pterodactyl gelöscht werden?';
    }

    const confirmed = await customModal.confirm(message, 'Server löschen', {
        confirmText: 'Löschen',
        cancelText: 'Abbrechen'
    });

    if (!confirmed) return;

    const formData = new FormData();
    formData.append('action', 'delete_server');
    formData.append('id', id);
    if (hasPterodactyl) {
        formData.append('delete_on_pterodactyl', '1');
    }

    fetch('/admin/discord-bots', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                customModal.success('Server gelöscht!').then(() => location.reload());
            } else {
                customModal.error(data.error || 'Fehler beim Löschen');
            }
        });
}

// Form handlers
['createForm', 'editForm', 'subscriptionForm', 'paymentForm', 'resourcesForm'].forEach(formId => {
    document.getElementById(formId).addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(this);

        fetch('/admin/discord-bots', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    customModal.success('Erfolgreich gespeichert!').then(() => location.reload());
                } else {
                    customModal.error(data.error || 'Fehler beim Speichern');
                }
            })
            .catch(() => customModal.error('Fehler beim Speichern'));
    });
});

// Close modals on outside click
['createModal', 'editModal', 'subscriptionModal', 'resourcesModal'].forEach(id => {
    document.getElementById(id).addEventListener('click', function(e) {
        if (e.target === this) closeModal(id);
    });
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>
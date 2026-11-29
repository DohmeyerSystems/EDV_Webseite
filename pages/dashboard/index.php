<?php
if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$pageTitle = 'Dashboard - Dohmeyer Systems';
$pageDescription = 'Verwalten Sie Ihre Bestellungen und Projekte.';

// Get dashboard data
$db = getDB();
$userId = $_SESSION['user_id'];

$orders = getUserOrders($userId);
$invoices = getUserInvoices($userId);

$activeOrders = array_filter($orders, function($order) {
    return in_array($order['status'], ['pending', 'processing', 'paid']);
});

$pendingInvoices = array_values(array_filter($invoices, function($invoice) {
    return $invoice['status'] === 'pending';
}));

// Include open manual invoices (admin-created) in the pending count
// Use email as fallback for legacy rows where user_id was stored as NULL
try {
    $userEmailRow = $db->fetch("SELECT email FROM users WHERE id = ?", [$userId]);
    $userEmailForManual = $userEmailRow['email'] ?? null;
    if ($userEmailForManual) {
        $manualPending = $db->fetchAll(
            "SELECT total_amount as amount FROM manual_invoices
             WHERE (user_id = ? OR customer_email = ?)
               AND status = 'open'",
            [$userId, $userEmailForManual]
        );
        $pendingInvoices = array_merge($pendingInvoices, $manualPending);
    }
} catch (Exception $e) {
    error_log('Dashboard manual invoice count error: ' . $e->getMessage());
}

$totalSpent = array_sum(array_map(function($invoice) {
    return $invoice['status'] === 'paid' ? $invoice['amount'] : 0;
}, $invoices));

// Get overdue Discord bot subscriptions
$overdueDiscordBots = [];
$debugInfo = ['query_executed' => true]; // Always show debug panel
try {
    // First, get all bots for this user to understand what we're working with
    $debugSql = "
        SELECT dbs.id, dbs.name, dbs.user_id, dbs.status as server_status,
               dbs.subscription_id,
               dbsub.status as sub_status, dbsub.next_billing_date, CURDATE() as today,
               CASE WHEN dbsub.next_billing_date < CURDATE() THEN 'YES' ELSE 'NO' END as is_overdue,
               CASE
                   WHEN dbsub.next_billing_date < CURDATE()
                   THEN DATEDIFF(CURDATE(), dbsub.next_billing_date)
                   ELSE 0
               END as days_overdue
        FROM discord_bot_servers dbs
        LEFT JOIN discord_bot_subscriptions dbsub ON dbs.subscription_id = dbsub.id
        WHERE dbs.user_id = ?
    ";
    $debugStmt = $db->prepare($debugSql);
    $debugStmt->execute([$userId]);
    $debugBots = $debugStmt->fetchAll(PDO::FETCH_ASSOC);
    $debugInfo['total_bots'] = count($debugBots);
    $debugInfo['all_bots'] = $debugBots;
    $debugInfo['user_id'] = $userId;

    // Show alert for suspended servers OR overdue billing
    // Use database status instead of API to avoid errors on suspended servers
    $botSql = "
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
    $stmt = $db->prepare($botSql);
    $stmt->execute([$userId]);
    $overdueDiscordBots = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $debugInfo['overdue_bots'] = count($overdueDiscordBots);
    $debugInfo['overdue_bots_data'] = $overdueDiscordBots;
    $debugInfo['hasAlerts_value'] = !empty($overdueDiscordBots) || !empty($pendingInvoices);

    error_log("Dashboard debug - User ID: '$userId' (type: " . gettype($userId) . "), Found " . count($overdueDiscordBots) . " overdue bots, Total bots: " . count($debugBots) . ", Details: " . json_encode($debugBots));
} catch (Exception $e) {
    error_log('Dashboard overdue bots query error: ' . $e->getMessage());
    $debugInfo['error'] = $e->getMessage();
    $debugInfo['exception'] = get_class($e);
}

// Check for any alerts (overdue bots or pending invoices)
$hasAlerts = !empty($overdueDiscordBots) || !empty($pendingInvoices);

// Handle page routing
$subpage = $_GET['sub'] ?? 'overview';

ob_start();
?>

<div class="min-h-screen bg-gray-100">
    <!-- QUICK DEBUG (always visible) -->
    <div class="bg-yellow-100 border-l-4 border-yellow-500 p-4 mb-4">
        <p class="font-mono text-sm"><strong>DEBUG:</strong> $subpage = "<?php echo htmlspecialchars($subpage ?? 'UNDEFINED'); ?>" | $hasAlerts = <?php echo $hasAlerts ? 'TRUE' : 'FALSE'; ?> | Overdue Bots: <?php echo count($overdueDiscordBots ?? []); ?></p>
    </div>

    <!-- Dashboard Navigation -->
    <div class="bg-white shadow">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <nav class="flex space-x-8" aria-label="Tabs">
                <a href="/dashboard" 
                   class="<?php echo $subpage === 'overview' ? 'border-primary-500 text-primary-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'; ?> whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm">
                    Übersicht
                </a>
                <a href="/dashboard?sub=orders" 
                   class="<?php echo $subpage === 'orders' ? 'border-primary-500 text-primary-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'; ?> whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm">
                    Bestellungen
                </a>
                <a href="/dashboard?sub=invoices" 
                   class="<?php echo $subpage === 'invoices' ? 'border-primary-500 text-primary-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'; ?> whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm">
                    Rechnungen
                </a>
                <a href="/dashboard?sub=profile" 
                   class="<?php echo $subpage === 'profile' ? 'border-primary-500 text-primary-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'; ?> whitespace-nowrap py-4 px-1 border-b-2 font-medium text-sm">
                    Profil
                </a>
            </nav>
        </div>
    </div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <?php if ($subpage === 'overview'): ?>
            <!-- Overview Page -->
            <div class="mb-8">
                <h1 class="text-3xl font-bold text-gray-900">Willkommen zurück, <?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Benutzer'); ?>!</h1>
                <p class="text-gray-600 mt-2">Hier ist eine Übersicht Ihrer Aktivitäten</p>
            </div>

            <?php if ($hasAlerts): ?>
            <!-- Alert Banner -->
            <div class="mb-8 space-y-4">
                <?php if (!empty($overdueDiscordBots)): ?>
                <!-- Overdue Discord Bots Alert -->
                <div class="bg-red-50 border-l-4 border-red-500 rounded-lg shadow-sm overflow-hidden">
                    <div class="p-4">
                        <div class="flex items-start">
                            <div class="flex-shrink-0">
                                <svg class="h-6 w-6 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                                </svg>
                            </div>
                            <div class="ml-3 flex-1">
                                <h3 class="text-sm font-semibold text-red-800">
                                    Discord Bot Zahlungen überfällig
                                </h3>
                                <div class="mt-2 text-sm text-red-700">
                                    <p>Folgende Discord Bots haben überfällige Zahlungen:</p>
                                    <ul class="mt-2 space-y-1">
                                        <?php foreach ($overdueDiscordBots as $bot): ?>
                                        <li class="flex items-center justify-between">
                                            <span class="flex items-center">
                                                <svg class="w-4 h-4 text-indigo-500 mr-2" fill="currentColor" viewBox="0 0 24 24">
                                                    <path d="M19.27 5.33C17.94 4.71 16.5 4.26 15 4a.09.09 0 0 0-.07.03c-.18.33-.39.76-.53 1.09a16.09 16.09 0 0 0-4.8 0c-.14-.34-.35-.76-.54-1.09c-.01-.02-.04-.03-.07-.03c-1.5.26-2.93.71-4.27 1.33c-.01 0-.02.01-.03.02c-2.72 4.07-3.47 8.03-3.1 11.95c0 .02.01.04.03.05c1.8 1.32 3.53 2.12 5.24 2.65c.03.01.06 0 .07-.02c.4-.55.76-1.13 1.07-1.74c.02-.04 0-.08-.04-.09c-.57-.22-1.11-.48-1.64-.78c-.04-.02-.04-.08-.01-.11c.11-.08.22-.17.33-.25c.02-.02.05-.02.07-.01c3.44 1.57 7.15 1.57 10.55 0c.02-.01.05-.01.07.01c.11.09.22.17.33.26c.04.03.04.09-.01.11c-.52.31-1.07.56-1.64.78c-.04.01-.05.06-.04.09c.32.61.68 1.19 1.07 1.74c.03.01.06.02.09.01c1.72-.53 3.45-1.33 5.25-2.65c.02-.01.03-.03.03-.05c.44-4.53-.73-8.46-3.1-11.95c-.01-.01-.02-.02-.04-.02zM8.52 14.91c-1.03 0-1.89-.95-1.89-2.12s.84-2.12 1.89-2.12c1.06 0 1.9.96 1.89 2.12c0 1.17-.84 2.12-1.89 2.12zm6.97 0c-1.03 0-1.89-.95-1.89-2.12s.84-2.12 1.89-2.12c1.06 0 1.9.96 1.89 2.12c0 1.17-.83 2.12-1.89 2.12z"/>
                                                </svg>
                                                <strong><?php echo htmlspecialchars($bot['name']); ?></strong>
                                                <?php if ($bot['server_status'] === 'suspended'): ?>
                                                    <span class="ml-2 px-1.5 py-0.5 text-xs bg-red-200 text-red-800 rounded">Gesperrt</span>
                                                <?php endif; ?>
                                            </span>
                                            <span class="text-red-600 font-medium">
                                                <?php echo $bot['days_overdue']; ?> <?php echo $bot['days_overdue'] == 1 ? 'Tag' : 'Tage'; ?> überfällig
                                            </span>
                                        </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                                <div class="mt-4">
                                    <a href="/dashboard?sub=orders" class="inline-flex items-center px-4 py-2 bg-red-600 text-white text-sm font-medium rounded-lg hover:bg-red-700 transition-colors">
                                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                                        </svg>
                                        Zahlungen verwalten
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (!empty($pendingInvoices)): ?>
                <!-- Pending Invoices Alert -->
                <div class="bg-amber-50 border-l-4 border-amber-500 rounded-lg shadow-sm overflow-hidden">
                    <div class="p-4">
                        <div class="flex items-start">
                            <div class="flex-shrink-0">
                                <svg class="h-6 w-6 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                            </div>
                            <div class="ml-3 flex-1">
                                <h3 class="text-sm font-semibold text-amber-800">
                                    <?php echo count($pendingInvoices); ?> offene <?php echo count($pendingInvoices) == 1 ? 'Rechnung' : 'Rechnungen'; ?>
                                </h3>
                                <div class="mt-2 text-sm text-amber-700">
                                    <p>Sie haben unbezahlte Rechnungen in Höhe von <strong><?php echo formatPrice(array_sum(array_column($pendingInvoices, 'amount'))); ?></strong>.</p>
                                </div>
                                <div class="mt-4">
                                    <a href="/dashboard?sub=invoices" class="inline-flex items-center px-4 py-2 bg-amber-600 text-white text-sm font-medium rounded-lg hover:bg-amber-700 transition-colors">
                                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                        </svg>
                                        Rechnungen anzeigen
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
                <!-- Stats Cards -->
                <div class="bg-white overflow-hidden shadow rounded-lg">
                    <div class="p-5">
                        <div class="flex items-center">
                            <div class="flex-shrink-0">
                                <svg class="h-6 w-6 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                            </div>
                            <div class="ml-5 w-0 flex-1">
                                <dl>
                                    <dt class="text-sm font-medium text-gray-500 truncate">Aktive Bestellungen</dt>
                                    <dd class="text-lg font-medium text-gray-900"><?php echo count($activeOrders); ?></dd>
                                </dl>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="bg-white overflow-hidden shadow rounded-lg">
                    <div class="p-5">
                        <div class="flex items-center">
                            <div class="flex-shrink-0">
                                <svg class="h-6 w-6 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                                </svg>
                            </div>
                            <div class="ml-5 w-0 flex-1">
                                <dl>
                                    <dt class="text-sm font-medium text-gray-500 truncate">Offene Rechnungen</dt>
                                    <dd class="text-lg font-medium text-gray-900"><?php echo count($pendingInvoices); ?></dd>
                                </dl>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="bg-white overflow-hidden shadow rounded-lg">
                    <div class="p-5">
                        <div class="flex items-center">
                            <div class="flex-shrink-0">
                                <svg class="h-6 w-6 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                                </svg>
                            </div>
                            <div class="ml-5 w-0 flex-1">
                                <dl>
                                    <dt class="text-sm font-medium text-gray-500 truncate">Gesamtumsatz</dt>
                                    <dd class="text-lg font-medium text-gray-900"><?php echo formatPrice($totalSpent); ?></dd>
                                </dl>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Actions and Recent Activity -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                <div class="bg-white shadow rounded-lg">
                    <div class="px-6 py-4 border-b border-gray-200">
                        <h2 class="text-lg font-medium text-gray-900">Schnellaktionen</h2>
                    </div>
                    <div class="p-6">
                        <div class="space-y-4">
                            <a href="/services" class="flex items-center p-3 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors">
                                <div class="flex-shrink-0">
                                    <svg class="h-5 w-5 text-primary-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                                    </svg>
                                </div>
                                <div class="ml-3">
                                    <p class="text-sm font-medium text-gray-900">Neues Projekt beauftragen</p>
                                    <p class="text-sm text-gray-500">Starten Sie ein neues Entwicklungsprojekt</p>
                                </div>
                            </a>
                            
                            <a href="/dashboard/invoices" class="flex items-center p-3 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors">
                                <div class="flex-shrink-0">
                                    <svg class="h-5 w-5 text-primary-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                </div>
                                <div class="ml-3">
                                    <p class="text-sm font-medium text-gray-900">Rechnungen einsehen</p>
                                    <p class="text-sm text-gray-500">Verwalten Sie Ihre Rechnungen und Zahlungen</p>
                                </div>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Recent Orders -->
                <div class="bg-white shadow rounded-lg">
                    <div class="px-6 py-4 border-b border-gray-200">
                        <h2 class="text-lg font-medium text-gray-900">Letzte Bestellungen</h2>
                    </div>
                    <div class="p-6">
                        <?php if (empty($orders)): ?>
                            <p class="text-gray-500 text-sm">Noch keine Bestellungen vorhanden.</p>
                        <?php else: ?>
                            <div class="space-y-4 text-sm">
                                <?php foreach (array_slice($orders, 0, 3) as $order): ?>
                                <div class="flex items-start justify-between">
                                    <div>
                                        <p class="text-gray-900 font-medium"><?php echo htmlspecialchars($order['project_title']); ?></p>
                                        <p class="text-gray-500"><?php echo htmlspecialchars($order['service_name'] ?? 'Unbekannter Service'); ?></p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-gray-900 font-medium"><?php echo formatPrice($order['total_amount']); ?></p>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">
                                            <?php echo ucfirst($order['status']); ?>
                                        </span>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        <?php elseif ($subpage === 'orders'): ?>
            <!-- Orders Page -->
            <?php 
            $pageContent = 'orders.php';
            if (file_exists(__DIR__ . '/' . $pageContent)) {
                include $pageContent;
            } else {
                echo '<p class="text-red-500">Bestellungsseite wird geladen...</p>';
            }
            ?>

        <?php elseif ($subpage === 'invoices'): ?>
            <!-- Invoices Page -->
            <?php 
            $pageContent = 'invoices.php';
            if (file_exists(__DIR__ . '/' . $pageContent)) {
                include $pageContent;
            } else {
                echo '<p class="text-red-500">Rechnungsseite wird geladen...</p>';
            }
            ?>

        <?php elseif ($subpage === 'profile'): ?>
            <!-- Profile Page -->
            <?php 
            $pageContent = 'profile.php';
            if (file_exists(__DIR__ . '/' . $pageContent)) {
                include $pageContent;
            } else {
                echo '<p class="text-red-500">Profilseite wird geladen...</p>';
            }
            ?>

        <?php endif; ?>
    </div>
</div>

<?php if ($subpage === 'overview' && !empty($debugInfo)): ?>
<!-- Debug Information (remove in production) -->
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
    <div class="bg-gray-800 text-white p-4 rounded-lg font-mono text-xs">
        <h3 class="text-lg font-bold mb-2 text-yellow-400">🐛 DEBUG INFO</h3>
        <p><strong>User ID:</strong> <?php echo htmlspecialchars($userId ?? 'UNDEFINED'); ?> (Type: <?php echo gettype($userId ?? null); ?>)</p>
        <p><strong>Total Bots:</strong> <?php echo $debugInfo['total_bots'] ?? 0; ?></p>
        <p><strong>Overdue Bots Found:</strong> <?php echo $debugInfo['overdue_bots'] ?? 0; ?></p>
        <p><strong>$hasAlerts:</strong> <span class="<?php echo ($hasAlerts ?? false) ? 'text-green-400' : 'text-red-400'; ?>"><?php echo ($hasAlerts ?? false) ? 'TRUE ✓' : 'FALSE ✗'; ?></span></p>
        <p><strong>Pending Invoices:</strong> <?php echo count($pendingInvoices ?? []); ?></p>

        <?php if (!empty($debugInfo['all_bots'])): ?>
            <h4 class="font-bold mt-3 mb-1 text-blue-300">📋 All Bots for User:</h4>
            <?php foreach ($debugInfo['all_bots'] as $bot): ?>
                <div class="ml-4 mb-2 p-2 bg-gray-700 rounded <?php echo $bot['server_status'] === 'suspended' ? 'border-2 border-red-500' : ''; ?>">
                    <p><strong>ID:</strong> <?php echo $bot['id']; ?> | <strong>Name:</strong> <?php echo htmlspecialchars($bot['name']); ?></p>
                    <p><strong>Server Status:</strong> <span class="<?php echo $bot['server_status'] === 'suspended' ? 'text-red-400 font-bold' : 'text-green-400'; ?>"><?php echo strtoupper($bot['server_status']); ?></span> | <strong>Sub Status:</strong> <?php echo $bot['sub_status'] ?? 'NULL'; ?></p>
                    <p><strong>Next Billing:</strong> <?php echo $bot['next_billing_date'] ?? 'NULL'; ?> | <strong>Today:</strong> <?php echo $bot['today']; ?></p>
                    <p><strong>Is Overdue:</strong> <?php echo $bot['is_overdue']; ?> | <strong>Days:</strong> <?php echo $bot['days_overdue']; ?></p>
                    <p><strong>Subscription ID:</strong> <?php echo $bot['subscription_id'] ?? 'NULL'; ?></p>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p class="text-yellow-400 mt-3">⚠️ No bots found for this user!</p>
        <?php endif; ?>

        <?php if (!empty($debugInfo['overdue_bots_data'])): ?>
            <h4 class="font-bold mt-3 mb-1 text-red-300">🚨 Overdue Bots (will trigger alert):</h4>
            <pre class="text-xs bg-gray-900 p-2 rounded overflow-auto"><?php echo json_encode($debugInfo['overdue_bots_data'], JSON_PRETTY_PRINT); ?></pre>
        <?php endif; ?>

        <?php if (!empty($debugInfo['error'])): ?>
            <p class="text-red-400 mt-3"><strong>❌ Error:</strong> <?php echo htmlspecialchars($debugInfo['error']); ?></p>
            <?php if (!empty($debugInfo['exception'])): ?>
                <p class="text-red-400"><strong>Exception Type:</strong> <?php echo htmlspecialchars($debugInfo['exception']); ?></p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';
?>
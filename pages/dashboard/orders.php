<?php
if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$pageTitle = t('orders.page_title');
$pageDescription = t('orders.page_description');

$db = getDB();
$success = '';
$error = '';

// Handle quote acceptance/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $orderId = $_POST['order_id'] ?? null;
    $action = $_POST['action'];

    if ($orderId) {
        // Verify the order belongs to the current user
        $order = $db->fetch(
            "SELECT * FROM orders WHERE id = ? AND user_id = ?",
            [$orderId, $_SESSION['user_id']]
        );

        if ($order && $order['status'] === 'quote_sent') {
            try {
                if ($action === 'accept_quote') {
                    // Accept quote and create invoice
                    $result = acceptQuoteAndCreateInvoice($orderId);
                    if ($result['success']) {
                        $success = !empty($result['needs_review']) ? t('orders.quote_accepted_review')
                            : t(!empty($result['invoice_mailed']) ? 'orders.quote_accepted_mailed' : 'orders.quote_accepted',
                                ['number' => $result['invoice_number']]);
                    }
                } elseif ($action === 'reject_quote') {
                    // Reject quote
                    $db->execute(
                        "UPDATE orders SET status = 'quote_rejected', updated_at = NOW() WHERE id = ?",
                        [$orderId]
                    );
                    // Antwort des Kunden auch am Angebot in Haben vermerken
                    if (!empty($order['haben_quote_id']) && habenConfigured()) {
                        $decision = haben()->setQuoteDecision($order['haben_quote_id'], 'abgelehnt');
                        if (!$decision['success']) {
                            error_log("Haben quote decision failed for order $orderId: " . ($decision['error'] ?? ''));
                        }
                    }
                    $success = t('orders.quote_rejected');
                }
            } catch (Exception $e) {
                $error = t('orders.error_generic') . ' ' . $e->getMessage();
                error_log('Quote action error: ' . $e->getMessage());
            }
        } else {
            $error = t('orders.error_invalid_order');
        }
    }
}

// Handle filters and sorting
$status = $_GET['status'] ?? '';
$sortBy = $_GET['sort'] ?? 'created_at';
$sortOrder = $_GET['order'] ?? 'DESC';
$search = $_GET['search'] ?? '';

// Get user orders with filters - Direct database implementation
// Links auf die entfernten Lexware-Endpunkte (/api/lexware-…) funktionieren nicht mehr und werden ausgeblendet
$sql = "SELECT o.*,
               CASE WHEN o.receipt_link LIKE '/api/lexware-%' THEN NULL ELSE o.receipt_link END AS receipt_link,
               CASE WHEN o.quoted_link LIKE '/api/lexware-%' THEN NULL ELSE o.quoted_link END AS quoted_link,
               s.name as service_name, s.category as service_category,
               c.first_name, c.last_name, c.email
        FROM orders o
        LEFT JOIN services s ON o.service_id = s.id
        LEFT JOIN customer_info c ON o.id = c.order_id
        WHERE o.user_id = ?";

$params = [$_SESSION['user_id']];

if (!empty($status)) {
    $sql .= " AND o.status = ?";
    $params[] = $status;
}

if (!empty($search)) {
    $sql .= " AND (o.order_id LIKE ? OR o.project_title LIKE ? OR s.name LIKE ?)";
    $searchTerm = '%' . $search . '%';
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

// Validate and apply sorting
$validSortColumns = ['created_at', 'order_id', 'project_title', 'total_amount', 'status'];
$validSortOrders = ['ASC', 'DESC'];

if (!in_array($sortBy, $validSortColumns)) {
    $sortBy = 'created_at';
}
if (!in_array($sortOrder, $validSortOrders)) {
    $sortOrder = 'DESC';
}

$sql .= " ORDER BY o.$sortBy $sortOrder";

try {
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Orders query error: ' . $e->getMessage());
    $orders = [];
}

// Also get Discord Bot subscriptions
$discordBots = [];
try {
    $discordSql = "
        SELECT
            dbs.id,
            dbs.name as project_title,
            dbs.status as server_status,
            dbs.created_at,
            dbp.name as plan_name,
            dbp.monthly_price,
            dbsub.id as subscription_id,
            dbsub.status as subscription_status,
            dbsub.amount as total_amount,
            dbsub.current_period_start,
            dbsub.next_billing_date,
            CASE
                WHEN dbsub.next_billing_date < NOW()
                THEN DATEDIFF(NOW(), dbsub.next_billing_date)
                ELSE 0
            END as days_overdue,
            (SELECT CASE WHEN receipt_link LIKE '/api/lexware-%' THEN NULL ELSE receipt_link END
               FROM discord_bot_payments WHERE subscription_id = dbsub.id AND status = 'paid' ORDER BY created_at DESC LIMIT 1) as receipt_link,
            (SELECT haben_invoice_id FROM discord_bot_payments WHERE subscription_id = dbsub.id AND status = 'paid' ORDER BY created_at DESC LIMIT 1) as haben_invoice_id
        FROM discord_bot_servers dbs
        JOIN discord_bot_plans dbp ON dbs.plan_id = dbp.id
        LEFT JOIN discord_bot_subscriptions dbsub ON dbs.subscription_id = dbsub.id
        WHERE dbs.user_id = ?
        ORDER BY dbs.created_at DESC
    ";
    $stmt = $db->prepare($discordSql);
    $stmt->execute([$_SESSION['user_id']]);
    $discordBots = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Discord bots query error: ' . $e->getMessage());
    $discordBots = [];
}

// Calculate statistics (including Discord Bots)
$totalOrders = count($orders) + count($discordBots);
$pendingOrders = count(array_filter($orders, fn($order) => $order['status'] === 'pending'));
$paidOrders = count(array_filter($orders, fn($order) => $order['status'] === 'paid'));
$completedOrders = count(array_filter($orders, fn($order) => $order['status'] === 'completed'));
$activeDiscordBots = count(array_filter($discordBots, fn($bot) => $bot['server_status'] === 'active'));
$totalAmount = array_sum(array_column($orders, 'total_amount')) + array_sum(array_column($discordBots, 'total_amount'));

ob_start();
?>

<div class="min-h-screen bg-gray-50 py-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <!-- Header -->
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-900"><?php echo t('orders.title'); ?></h1>
            <p class="text-gray-600 mt-2"><?php echo t('orders.subtitle'); ?></p>
        </div>

        <!-- Back to Dashboard -->
        <div class="mb-6">
            <a href="/dashboard" class="text-primary-600 hover:text-primary-700 flex items-center">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                <?php echo t('orders.back_to_dashboard'); ?>
            </a>
        </div>

        <?php if ($success): ?>
            <div class="mb-6 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative">
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="mb-6 bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
            <div class="bg-white overflow-hidden shadow rounded-lg">
                <div class="p-5">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <svg class="h-6 w-6 text-blue-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                            </svg>
                        </div>
                        <div class="ml-5 w-0 flex-1">
                            <dl>
                                <dt class="text-sm font-medium text-gray-500 truncate"><?php echo t('orders.stats_total'); ?></dt>
                                <dd class="text-lg font-medium text-gray-900"><?php echo $totalOrders; ?></dd>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bg-white overflow-hidden shadow rounded-lg">
                <div class="p-5">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <svg class="h-6 w-6 text-yellow-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <div class="ml-5 w-0 flex-1">
                            <dl>
                                <dt class="text-sm font-medium text-gray-500 truncate"><?php echo t('orders.stats_pending'); ?></dt>
                                <dd class="text-lg font-medium text-gray-900"><?php echo $pendingOrders; ?></dd>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bg-white overflow-hidden shadow rounded-lg">
                <div class="p-5">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <svg class="h-6 w-6 text-green-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <div class="ml-5 w-0 flex-1">
                            <dl>
                                <dt class="text-sm font-medium text-gray-500 truncate"><?php echo t('orders.stats_completed'); ?></dt>
                                <dd class="text-lg font-medium text-gray-900"><?php echo $completedOrders; ?></dd>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bg-white overflow-hidden shadow rounded-lg">
                <div class="p-5">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <svg class="h-6 w-6 text-purple-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1" />
                            </svg>
                        </div>
                        <div class="ml-5 w-0 flex-1">
                            <dl>
                                <dt class="text-sm font-medium text-gray-500 truncate"><?php echo t('orders.stats_total_value'); ?></dt>
                                <dd class="text-lg font-medium text-gray-900"><?php echo formatPrice($totalAmount); ?></dd>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters and Search -->
        <div class="bg-white shadow rounded-lg p-6 mb-8">
            <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label for="search" class="block text-sm font-medium text-gray-700"><?php echo t('orders.search'); ?></label>
                    <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search); ?>"
                           placeholder="<?php echo t('orders.search_placeholder'); ?>"
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500">
                </div>

                <div>
                    <label for="status" class="block text-sm font-medium text-gray-700"><?php echo t('orders.status'); ?></label>
                    <select id="status" name="status" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500">
                        <option value=""><?php echo t('orders.all_status'); ?></option>
                        <option value="quote_requested" <?php echo $status === 'quote_requested' ? 'selected' : ''; ?>><?php echo t('orders.status_quote_requested'); ?></option>
                        <option value="quote_sent" <?php echo $status === 'quote_sent' ? 'selected' : ''; ?>><?php echo t('orders.status_quote_sent'); ?></option>
                        <option value="quote_accepted" <?php echo $status === 'quote_accepted' ? 'selected' : ''; ?>><?php echo t('orders.status_quote_accepted'); ?></option>
                        <option value="quote_rejected" <?php echo $status === 'quote_rejected' ? 'selected' : ''; ?>><?php echo t('orders.status_quote_rejected'); ?></option>
                        <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>><?php echo t('orders.status_pending'); ?></option>
                        <option value="paid" <?php echo $status === 'paid' ? 'selected' : ''; ?>><?php echo t('orders.status_paid'); ?></option>
                        <option value="processing" <?php echo $status === 'processing' ? 'selected' : ''; ?>><?php echo t('orders.status_processing'); ?></option>
                        <option value="completed" <?php echo $status === 'completed' ? 'selected' : ''; ?>><?php echo t('orders.status_completed'); ?></option>
                        <option value="cancelled" <?php echo $status === 'cancelled' ? 'selected' : ''; ?>><?php echo t('orders.status_cancelled'); ?></option>
                    </select>
                </div>

                <div>
                    <label for="sort" class="block text-sm font-medium text-gray-700"><?php echo t('orders.sort_by'); ?></label>
                    <select id="sort" name="sort" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500">
                        <option value="created_at" <?php echo $sortBy === 'created_at' ? 'selected' : ''; ?>><?php echo t('orders.sort_date'); ?></option>
                        <option value="order_id" <?php echo $sortBy === 'order_id' ? 'selected' : ''; ?>><?php echo t('orders.sort_order_id'); ?></option>
                        <option value="project_title" <?php echo $sortBy === 'project_title' ? 'selected' : ''; ?>><?php echo t('orders.sort_project'); ?></option>
                        <option value="total_amount" <?php echo $sortBy === 'total_amount' ? 'selected' : ''; ?>><?php echo t('orders.sort_amount'); ?></option>
                        <option value="status" <?php echo $sortBy === 'status' ? 'selected' : ''; ?>><?php echo t('orders.sort_status'); ?></option>
                    </select>
                </div>

                <div class="flex items-end space-x-2">
                    <button type="submit" class="bg-primary-600 text-white px-4 py-2 rounded-md hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500">
                        <?php echo t('orders.filter'); ?>
                    </button>
                    <a href="/orders" class="bg-gray-300 text-gray-700 px-4 py-2 rounded-md hover:bg-gray-400 focus:outline-none focus:ring-2 focus:ring-gray-500">
                        <?php echo t('orders.reset'); ?>
                    </a>
                </div>
            </form>
        </div>

        <!-- Orders Table -->
        <?php if (empty($orders)): ?>
            <div class="bg-white rounded-lg shadow p-6 text-center">
                <div class="text-gray-500 mb-4">
                    <svg class="mx-auto h-16 w-16" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2 2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"/>
                    </svg>
                </div>
                <h3 class="text-lg font-medium text-gray-900 mb-2"><?php echo t('orders.no_orders'); ?></h3>
                <p class="text-gray-500 mb-4"><?php echo t('orders.no_orders_desc'); ?></p>
                <a href="/services" class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md text-white bg-primary-600 hover:bg-primary-700">
                    <?php echo t('orders.new_order'); ?>
                </a>
            </div>
        <?php else: ?>
            <div class="bg-white shadow overflow-hidden sm:rounded-md">
                <ul class="divide-y divide-gray-200">
                    <?php foreach ($orders as $order): ?>
                        <li class="px-6 py-4">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="flex-shrink-0">
                                        <?php
                                        $statusColors = [
                                            'quote_requested' => 'bg-orange-100 text-orange-800',
                                            'quote_sent' => 'bg-indigo-100 text-indigo-800',
                                            'quote_accepted' => 'bg-teal-100 text-teal-800',
                                            'quote_rejected' => 'bg-red-100 text-red-800',
                                            'invoice_sent' => 'bg-blue-100 text-blue-800',
                                            'payment_pending' => 'bg-amber-100 text-amber-800',
                                            'pending' => 'bg-yellow-100 text-yellow-800',
                                            'paid' => 'bg-blue-100 text-blue-800',
                                            'processing' => 'bg-purple-100 text-purple-800',
                                            'completed' => 'bg-green-100 text-green-800',
                                            'cancelled' => 'bg-red-100 text-red-800'
                                        ];
                                        $statusTexts = [
                                            'quote_requested' => t('orders.status_quote_requested'),
                                            'quote_sent' => t('orders.status_quote_sent'),
                                            'quote_accepted' => t('orders.status_quote_accepted'),
                                            'quote_rejected' => t('orders.status_quote_rejected'),
                                            'invoice_sent' => t('orders.status_invoice_sent'),
                                            'payment_pending' => t('orders.status_payment_pending'),
                                            'pending' => t('orders.status_pending'),
                                            'paid' => t('orders.status_paid'),
                                            'processing' => t('orders.status_processing'),
                                            'completed' => t('orders.status_completed'),
                                            'cancelled' => t('orders.status_cancelled')
                                        ];
                                        $statusClass = $statusColors[$order['status']] ?? 'bg-gray-100 text-gray-800';
                                        $statusText = $statusTexts[$order['status']] ?? ucfirst($order['status']);
                                        ?>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                            <?php echo $statusText; ?>
                                        </span>
                                    </div>
                                    <div class="ml-4">
                                        <div class="text-sm font-medium text-gray-900">
                                            <?php echo htmlspecialchars($order['project_title']); ?>
                                        </div>
                                        <div class="text-sm text-gray-500">
                                            <?php echo t('orders.order_prefix'); ?><?php echo htmlspecialchars($order['order_id']); ?>
                                            • <?php echo htmlspecialchars($order['service_name'] ?? t('orders.unknown_service')); ?>
                                        </div>
                                        <div class="text-sm text-gray-500">
                                            <?php echo date('d.m.Y H:i', strtotime($order['created_at'])); ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="flex items-center space-x-4">
                                    <div class="text-right">
                                        <div class="text-sm font-medium text-gray-900">
                                            <?php
                                            // Show quoted amount for quote_sent orders, otherwise total_amount
                                            $displayAmount = ($order['status'] === 'quote_sent' && !empty($order['quoted_amount']))
                                                ? $order['quoted_amount']
                                                : $order['total_amount'];
                                            echo formatPrice($displayAmount);
                                            ?>
                                        </div>
                                        <?php if ($order['status'] === 'pending' || $order['status'] === 'payment_pending'): ?>
                                            <div class="text-xs text-amber-600 font-medium"><?php echo t('orders.payment_pending_hint'); ?></div>
                                        <?php elseif ($order['status'] === 'quote_sent'): ?>
                                            <div class="text-xs text-indigo-600 font-medium"><?php echo t('orders.check_quote_hint'); ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex space-x-2">
                                        <?php if ($order['status'] === 'quote_sent'): ?>
                                            <button onclick="viewQuoteDetails(<?php echo $order['id']; ?>)"
                                               class="inline-flex items-center px-3 py-1 border border-transparent text-xs font-medium rounded text-white bg-indigo-600 hover:bg-indigo-700">
                                                <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                                </svg>
                                                <?php echo t('orders.view_quote'); ?>
                                            </button>
                                        <?php elseif ($order['status'] === 'payment_pending' && !empty($order['haben_invoice_id']) && !empty($order['receipt_link'])): ?>
                                            <?php /* Rechnung aus dem Angebot: genau diese Rechnung in Haben bezahlen, keine zweite anlegen */ ?>
                                            <a href="/checkout?invoice=<?php echo urlencode($order['haben_invoice_id']); ?>"
                                               class="inline-flex items-center px-3 py-1 border border-transparent text-xs font-medium rounded text-white bg-primary-600 hover:bg-primary-700">
                                                <?php echo t('orders.pay'); ?>
                                            </a>
                                        <?php elseif ($order['status'] === 'pending'): ?>
                                            <a href="/checkout?order=<?php echo urlencode($order['order_id']); ?>"
                                               class="inline-flex items-center px-3 py-1 border border-transparent text-xs font-medium rounded text-white bg-primary-600 hover:bg-primary-700">
                                                <?php echo t('orders.pay'); ?>
                                            </a>
                                        <?php endif; ?>
                                        
                                        <?php if ($order['service_category'] === 'minecraft' && $order['status'] === 'completed'): ?>
                                            <button onclick="downloadPlugin(<?php echo $order['id']; ?>, '<?php echo htmlspecialchars($order['project_title'], ENT_QUOTES); ?>')" 
                                                    class="inline-flex items-center px-3 py-1 border border-transparent text-xs font-medium rounded text-white bg-green-600 hover:bg-green-700">
                                                <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                                </svg>
                                                <?php echo t('orders.download'); ?>
                                            </button>
                                        <?php endif; ?>

                                        <button onclick="viewOrderDetails(<?php echo $order['id']; ?>)"
                                                class="inline-flex items-center px-3 py-1 border border-gray-300 text-xs font-medium rounded text-gray-700 bg-white hover:bg-gray-50">
                                            <?php echo t('orders.details'); ?>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- Discord Bot Subscriptions -->
        <?php if (!empty($discordBots)): ?>
        <div class="mt-8">
            <h2 class="text-xl font-bold text-gray-900 mb-4 flex items-center">
                <svg class="w-6 h-6 mr-2 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                </svg>
                Discord Bot Hosting
            </h2>
            <div class="bg-white shadow overflow-hidden sm:rounded-md">
                <ul class="divide-y divide-gray-200">
                    <?php foreach ($discordBots as $bot): ?>
                        <li class="px-6 py-4">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="flex-shrink-0">
                                        <?php
                                        $botStatusColors = [
                                            'active' => 'bg-green-100 text-green-800',
                                            'pending' => 'bg-yellow-100 text-yellow-800',
                                            'installing' => 'bg-blue-100 text-blue-800',
                                            'suspended' => 'bg-red-100 text-red-800',
                                            'overdue' => 'bg-orange-100 text-orange-800',
                                            'cancelled' => 'bg-gray-100 text-gray-800'
                                        ];
                                        $botStatusTexts = [
                                            'active' => 'Aktiv',
                                            'pending' => 'Ausstehend',
                                            'installing' => 'Wird installiert',
                                            'suspended' => 'Gesperrt',
                                            'overdue' => 'Überfällig',
                                            'cancelled' => 'Gekündigt'
                                        ];
                                        $botStatus = $bot['server_status'] ?? 'pending';
                                        // Show overdue status if payment is overdue but server not yet suspended
                                        if ($bot['days_overdue'] > 0 && $botStatus === 'active') {
                                            $botStatus = 'overdue';
                                        }
                                        $botStatusClass = $botStatusColors[$botStatus] ?? 'bg-gray-100 text-gray-800';
                                        $botStatusText = $botStatusTexts[$botStatus] ?? ucfirst($botStatus);
                                        ?>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $botStatusClass; ?>">
                                            <?php echo $botStatusText; ?>
                                        </span>
                                    </div>
                                    <div class="ml-4">
                                        <div class="flex items-center">
                                            <svg class="w-5 h-5 text-indigo-500 mr-2" fill="currentColor" viewBox="0 0 24 24">
                                                <path d="M19.27 5.33C17.94 4.71 16.5 4.26 15 4a.09.09 0 0 0-.07.03c-.18.33-.39.76-.53 1.09a16.09 16.09 0 0 0-4.8 0c-.14-.34-.35-.76-.54-1.09c-.01-.02-.04-.03-.07-.03c-1.5.26-2.93.71-4.27 1.33c-.01 0-.02.01-.03.02c-2.72 4.07-3.47 8.03-3.1 11.95c0 .02.01.04.03.05c1.8 1.32 3.53 2.12 5.24 2.65c.03.01.06 0 .07-.02c.4-.55.76-1.13 1.07-1.74c.02-.04 0-.08-.04-.09c-.57-.22-1.11-.48-1.64-.78c-.04-.02-.04-.08-.01-.11c.11-.08.22-.17.33-.25c.02-.02.05-.02.07-.01c3.44 1.57 7.15 1.57 10.55 0c.02-.01.05-.01.07.01c.11.09.22.17.33.26c.04.03.04.09-.01.11c-.52.31-1.07.56-1.64.78c-.04.01-.05.06-.04.09c.32.61.68 1.19 1.07 1.74c.03.01.06.02.09.01c1.72-.53 3.45-1.33 5.25-2.65c.02-.01.03-.03.03-.05c.44-4.53-.73-8.46-3.1-11.95c-.01-.01-.02-.02-.04-.02zM8.52 14.91c-1.03 0-1.89-.95-1.89-2.12s.84-2.12 1.89-2.12c1.06 0 1.9.96 1.89 2.12c0 1.17-.84 2.12-1.89 2.12zm6.97 0c-1.03 0-1.89-.95-1.89-2.12s.84-2.12 1.89-2.12c1.06 0 1.9.96 1.89 2.12c0 1.17-.83 2.12-1.89 2.12z"/>
                                            </svg>
                                            <span class="text-sm font-medium text-gray-900">
                                                <?php echo htmlspecialchars($bot['project_title']); ?>
                                            </span>
                                        </div>
                                        <div class="text-sm text-gray-500">
                                            <?php echo htmlspecialchars($bot['plan_name']); ?> Plan
                                            • <?php echo date('d.m.Y', strtotime($bot['created_at'])); ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="flex items-center space-x-4">
                                    <div class="text-right">
                                        <div class="text-sm font-medium text-gray-900">
                                            <?php echo number_format($bot['total_amount'] ?? $bot['monthly_price'] ?? 0, 2, ',', '.'); ?> €/Monat
                                        </div>
                                        <?php if ($bot['days_overdue'] > 0): ?>
                                            <div class="text-xs text-red-600 font-medium">
                                                Zahlung <?php echo $bot['days_overdue']; ?> <?php echo $bot['days_overdue'] == 1 ? 'Tag' : 'Tage'; ?> überfällig
                                            </div>
                                        <?php elseif ($bot['next_billing_date']): ?>
                                            <div class="text-xs text-gray-500">
                                                Nächste Zahlung: <?php echo date('d.m.Y', strtotime($bot['next_billing_date'])); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex space-x-2">
                                        <?php if (!empty($bot['receipt_link'])): ?>
                                            <a href="<?php echo htmlspecialchars($bot['receipt_link']); ?>"
                                               target="_blank"
                                               class="inline-flex items-center px-3 py-1 border border-transparent text-xs font-medium rounded text-white bg-indigo-600 hover:bg-indigo-700">
                                                <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                                </svg>
                                                Rechnung
                                            </a>
                                        <?php endif; ?>
                                        <a href="/dashboard/discord-bots/manage?id=<?php echo $bot['id']; ?>"
                                           class="inline-flex items-center px-3 py-1 border border-gray-300 text-xs font-medium rounded text-gray-700 bg-white hover:bg-gray-50">
                                            Verwalten
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <?php if ($bot['days_overdue'] > 0): ?>
                                <?php
                                $daysUntilDeletion = max(0, 3 - $bot['days_overdue']);
                                $isSuspended = $bot['server_status'] === 'suspended';
                                $bannerBg = $isSuspended ? 'bg-red-50 border-red-200' : 'bg-orange-50 border-orange-200';
                                $iconColor = $isSuspended ? 'text-red-500' : 'text-orange-500';
                                $titleColor = $isSuspended ? 'text-red-800' : 'text-orange-800';
                                $textColor = $isSuspended ? 'text-red-700' : 'text-orange-700';
                                ?>
                                <div class="mt-3 px-4 py-3 <?php echo $bannerBg; ?> border rounded-lg">
                                    <div class="flex items-start">
                                        <svg class="w-5 h-5 <?php echo $iconColor; ?> mr-2 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                                        </svg>
                                        <div class="flex-1">
                                            <p class="text-sm <?php echo $titleColor; ?> font-medium">
                                                <?php if ($isSuspended): ?>
                                                    Bot gesperrt wegen fälliger Zahlung
                                                <?php else: ?>
                                                    Zahlung überfällig - Bot wird bald gesperrt
                                                <?php endif; ?>
                                            </p>
                                            <p class="text-xs <?php echo $textColor; ?> mt-1">
                                                <?php if ($isSuspended): ?>
                                                    <?php if ($daysUntilDeletion > 0): ?>
                                                        Der Bot wird in <?php echo $daysUntilDeletion; ?> <?php echo $daysUntilDeletion == 1 ? 'Tag' : 'Tagen'; ?> automatisch gelöscht, wenn keine Zahlung erfolgt.
                                                    <?php else: ?>
                                                        Der Bot wird in Kürze automatisch gelöscht. Bitte zahlen Sie umgehend, um den Bot zu behalten.
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    Bitte bezahlen Sie die offene Rechnung, um eine Sperrung Ihres Bots zu vermeiden.
                                                <?php endif; ?>
                                            </p>
                                            <a href="/dashboard/discord-bot-manage?id=<?php echo $bot['id']; ?>"
                                               class="inline-flex items-center mt-2 px-3 py-1.5 bg-green-600 text-white text-xs font-medium rounded-lg hover:bg-green-700 transition-colors">
                                                <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                                                </svg>
                                                Jetzt bezahlen
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Order Details Modal -->
<div id="orderModal" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-11/12 md:w-3/4 lg:w-1/2 shadow-lg rounded-md bg-white">
        <div class="mt-3">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-bold text-gray-900"><?php echo t('orders.order_details'); ?></h3>
                <button onclick="closeOrderModal()" class="text-gray-400 hover:text-gray-600">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div id="orderContent">
                <!-- Content will be loaded here -->
            </div>
        </div>
    </div>
</div>

<!-- Quote Details Modal -->
<div id="quoteModal" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-10 mx-auto p-5 border w-11/12 md:w-3/4 lg:w-1/2 shadow-lg rounded-md bg-white">
        <div class="mt-3">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-bold text-gray-900">
                    <svg class="w-6 h-6 inline mr-2 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                    <?php echo t('orders.quote'); ?>
                </h3>
                <button onclick="closeQuoteModal()" class="text-gray-400 hover:text-gray-600">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div id="quoteContent">
                <!-- Quote content will be loaded here -->
            </div>
        </div>
    </div>
</div>

<!-- Confirmation Modal -->
<div id="confirmModal" class="hidden fixed inset-0 z-[60] overflow-y-auto">
    <!-- Backdrop -->
    <div class="fixed inset-0 bg-black bg-opacity-50 transition-opacity" onclick="closeConfirmModal()"></div>

    <!-- Modal Content -->
    <div class="fixed inset-0 flex items-center justify-center p-4 pointer-events-none">
        <div class="relative transform overflow-hidden rounded-2xl bg-white shadow-2xl transition-all w-full max-w-md pointer-events-auto">
            <!-- Icon Header -->
            <div id="confirmIconWrapper" class="mx-auto flex h-20 w-20 items-center justify-center rounded-full mt-6">
                <!-- Icon will be inserted here -->
            </div>

            <!-- Content -->
            <div class="px-6 pt-4 pb-6 text-center">
                <h3 id="confirmTitle" class="text-xl font-bold text-gray-900 mb-2"></h3>
                <p id="confirmMessage" class="text-gray-600 mb-2"></p>
                <div id="confirmDetails" class="bg-gray-50 rounded-lg p-3 mb-6 text-left">
                    <!-- Details will be inserted here -->
                </div>

                <!-- Buttons -->
                <div class="flex flex-col sm:flex-row gap-3 justify-center">
                    <button id="confirmCancelBtn" onclick="closeConfirmModal()"
                            class="px-6 py-3 border-2 border-gray-300 rounded-xl text-gray-700 font-medium hover:bg-gray-50 hover:border-gray-400 transition-all duration-200">
                        <?php echo t('orders.cancel'); ?>
                    </button>
                    <button id="confirmActionBtn" onclick="executeConfirmAction()"
                            class="px-6 py-3 rounded-xl font-medium transition-all duration-200 shadow-lg hover:shadow-xl">
                        <!-- Button text will be set dynamically -->
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Store order data for JavaScript access
const orderData = <?= json_encode($orders) ?>;

function viewOrderDetails(orderId) {
    const order = orderData.find(o => o.id == orderId);
    
    if (order) {
        displayOrderDetails(order);
    } else {
        alert('Bestellung nicht gefunden');
    }
}

function displayOrderDetails(order) {
    const content = `
        <div class="space-y-6">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <h4 class="text-lg font-semibold text-gray-900 mb-4">Bestellinformationen</h4>
                    <div class="space-y-2">
                        <p><span class="font-medium">Bestell-ID:</span> ${order.order_id || 'N/A'}</p>
                        <p><span class="font-medium">Projekt:</span> ${order.project_title || 'N/A'}</p>
                        <p><span class="font-medium">Service:</span> ${order.service_name || 'Unbekannt'}</p>
                        <p><span class="font-medium">Kategorie:</span> ${order.service_category || 'Unbekannt'}</p>
                        <p><span class="font-medium">Status:</span> <span class="px-2 py-1 text-xs rounded-full ${getStatusColor(order.status)}">${getStatusText(order.status)}</span></p>
                        <p><span class="font-medium">Betrag:</span> ${parseFloat(order.total_amount || 0).toFixed(2)}€</p>
                        <p><span class="font-medium">Erstellt:</span> ${formatDate(order.created_at)}</p>
                    </div>
                </div>
                <div>
                    <h4 class="text-lg font-semibold text-gray-900 mb-4">Kundeninformationen</h4>
                    <div class="space-y-2">
                        ${order.company ? `<p><span class="font-medium">Firma:</span> ${order.company}</p>` : ''}
                        <p><span class="font-medium">Name:</span> ${order.first_name || ''} ${order.last_name || ''}</p>
                        <p><span class="font-medium">E-Mail:</span> ${order.email || 'N/A'}</p>
                    </div>
                </div>
            </div>
            
            ${order.service_category === 'minecraft' && order.status === 'completed' ? `
            <div class="border-t pt-4">
                <h4 class="text-lg font-semibold text-gray-900 mb-4">Plugin Download</h4>
                <div class="bg-green-50 rounded-lg p-4">
                    <p class="text-sm text-green-800 mb-3">Ihr individuelles Minecraft Plugin ist bereit zum Download.</p>
                    <button onclick="downloadPlugin(${order.id}, '${(order.project_title || 'Plugin').replace(/'/g, '\\\'')}')" 
                            class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700 transition-colors">
                        <svg class="w-4 h-4 inline mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        Plugin herunterladen
                    </button>
                </div>
            </div>
            ` : ''}
            
            ${order.status === 'pending' ? `
            <div class="border-t pt-4">
                <h4 class="text-lg font-semibold text-gray-900 mb-4">Zahlung</h4>
                <div class="bg-yellow-50 rounded-lg p-4">
                    <p class="text-sm text-yellow-800 mb-3">Diese Bestellung wartet noch auf die Zahlung.</p>
                    <a href="/checkout?order=${order.order_id}" 
                       class="bg-yellow-600 text-white px-4 py-2 rounded-lg hover:bg-yellow-700 transition-colors">
                        Jetzt bezahlen
                    </a>
                </div>
            </div>
            ` : ''}
        </div>
    `;
    
    document.getElementById('orderContent').innerHTML = content;
    document.getElementById('orderModal').classList.remove('hidden');
    document.getElementById('orderModal').classList.add('flex');
}

function closeOrderModal() {
    document.getElementById('orderModal').classList.add('hidden');
    document.getElementById('orderModal').classList.remove('flex');
}

function downloadPlugin(orderId, projectTitle) {
    // Find the order and check for admin-provided download link
    const order = orderData.find(o => o.id == orderId);
    
    if (order && order.download_link) {
        // Use admin-provided download link
        const link = document.createElement('a');
        link.href = order.download_link;
        link.download = `${projectTitle.replace(/[^a-zA-Z0-9]/g, '_')}_plugin.jar`;
        link.target = '_blank';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        
        alert('Download gestartet! Ihr individuelles Minecraft Plugin wird heruntergeladen.');
    } else {
        // Fallback to generated plugin
        const downloadUrl = `/api/download-plugin.php?order_id=${orderId}`;
        
        const link = document.createElement('a');
        link.href = downloadUrl;
        link.download = `${projectTitle.replace(/[^a-zA-Z0-9]/g, '_')}_plugin.jar`;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        
        alert('Download gestartet! Ihr individuelles Minecraft Plugin wird heruntergeladen.');
    }
}

function formatDate(dateString) {
    if (!dateString) return 'N/A';
    const date = new Date(dateString);
    return date.toLocaleDateString('de-DE');
}

function getStatusColor(status) {
    switch (status) {
        case 'completed': return 'bg-green-100 text-green-800';
        case 'processing': return 'bg-purple-100 text-purple-800';
        case 'paid': return 'bg-blue-100 text-blue-800';
        case 'pending': return 'bg-yellow-100 text-yellow-800';
        case 'cancelled': return 'bg-red-100 text-red-800';
        default: return 'bg-gray-100 text-gray-800';
    }
}

function getStatusText(status) {
    switch (status) {
        case 'completed': return 'Abgeschlossen';
        case 'processing': return 'In Bearbeitung';
        case 'paid': return 'Bezahlt';
        case 'pending': return 'Ausstehend';
        case 'cancelled': return 'Storniert';
        case 'quote_requested': return 'Angebot angefragt';
        case 'quote_sent': return 'Angebot erhalten';
        case 'quote_accepted': return 'Angebot angenommen';
        case 'quote_rejected': return 'Angebot abgelehnt';
        case 'invoice_sent': return 'Rechnung gesendet';
        default: return 'Unbekannt';
    }
}

// Quote Modal Functions
function viewQuoteDetails(orderId) {
    const order = orderData.find(o => o.id == orderId);

    if (order) {
        displayQuoteDetails(order);
    } else {
        alert('Bestellung nicht gefunden');
    }
}

function displayQuoteDetails(order) {
    const quotedAmount = parseFloat(order.quoted_amount || 0);
    const quoteSentDate = order.quote_sent_at ? formatDate(order.quote_sent_at) : formatDate(order.updated_at);
    const validUntil = order.quote_sent_at
        ? new Date(new Date(order.quote_sent_at).getTime() + 30 * 24 * 60 * 60 * 1000).toLocaleDateString('de-DE')
        : new Date(Date.now() + 30 * 24 * 60 * 60 * 1000).toLocaleDateString('de-DE');

    const content = `
        <div class="space-y-6">
            <!-- Quote Header -->
            <div class="bg-indigo-50 rounded-lg p-4 border border-indigo-200">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-indigo-600 font-medium">Angebotspreis</p>
                        <p class="text-3xl font-bold text-indigo-700">${quotedAmount.toFixed(2).replace('.', ',')} €</p>
                        <p class="text-xs text-indigo-500 mt-1">inkl. 19% MwSt.</p>
                    </div>
                    <div class="text-right">
                        <p class="text-sm text-gray-600">Angebot vom: <span class="font-medium">${quoteSentDate}</span></p>
                        <p class="text-sm text-gray-600">Gültig bis: <span class="font-medium">${validUntil}</span></p>
                    </div>
                </div>
            </div>

            <!-- Project Details -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <h4 class="text-lg font-semibold text-gray-900 mb-4">Projektdetails</h4>
                    <div class="space-y-3">
                        <div>
                            <p class="text-sm text-gray-500">Projekt</p>
                            <p class="font-medium text-gray-900">${order.project_title || 'Nicht angegeben'}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">Service</p>
                            <p class="font-medium text-gray-900">${order.service_name || 'Unbekannt'}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">Bestellnummer</p>
                            <p class="font-medium text-gray-900">${order.order_id || 'N/A'}</p>
                        </div>
                        ${order.project_description ? `
                        <div>
                            <p class="text-sm text-gray-500">Beschreibung</p>
                            <p class="text-gray-700">${order.project_description}</p>
                        </div>
                        ` : ''}
                    </div>
                </div>
                <div>
                    <h4 class="text-lg font-semibold text-gray-900 mb-4">Ihre Daten</h4>
                    <div class="space-y-3">
                        <div>
                            <p class="text-sm text-gray-500">Name</p>
                            <p class="font-medium text-gray-900">${order.first_name || ''} ${order.last_name || ''}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">E-Mail</p>
                            <p class="font-medium text-gray-900">${order.email || 'N/A'}</p>
                        </div>
                        ${order.company ? `
                        <div>
                            <p class="text-sm text-gray-500">Firma</p>
                            <p class="font-medium text-gray-900">${order.company}</p>
                        </div>
                        ` : ''}
                    </div>
                </div>
            </div>

            <!-- Quotation PDF Link - only show if quoted_link is stored in database -->
            ${order.quoted_link ? `
            <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                <div class="flex items-center justify-between">
                    <div class="flex items-center">
                        <svg class="w-5 h-5 text-blue-500 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        <span class="text-sm text-blue-800 font-medium">Angebot als PDF verfügbar</span>
                    </div>
                    <a href="${order.quoted_link}"
                       target="_blank"
                       class="inline-flex items-center px-3 py-1.5 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 transition-colors">
                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                        </svg>
                        PDF ansehen
                    </a>
                </div>
            </div>
            ` : ''}

            <!-- Info Box -->
            <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
                <div class="flex">
                    <svg class="w-5 h-5 text-yellow-400 mr-3 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <div>
                        <p class="text-sm text-yellow-800">
                            <strong>Hinweis:</strong> Mit der Annahme dieses Angebots beauftragen Sie uns mit der Durchführung des Projekts.
                            Sie erhalten anschließend eine Rechnung zur Zahlung.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="border-t pt-6">
                <div class="flex flex-col sm:flex-row gap-3 justify-end">
                    <button onclick="closeQuoteModal()"
                            class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                        Später entscheiden
                    </button>
                    <button onclick="showRejectConfirmation(${order.id}, '${(order.project_title || 'Projekt').replace(/'/g, "\\'")}', ${quotedAmount})"
                            class="w-full sm:w-auto px-4 py-2 border border-red-300 rounded-lg text-red-700 hover:bg-red-50 transition-colors">
                        <svg class="w-4 h-4 inline mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                        Angebot ablehnen
                    </button>
                    <button onclick="showAcceptConfirmation(${order.id}, '${(order.project_title || 'Projekt').replace(/'/g, "\\'")}', ${quotedAmount})"
                            class="w-full sm:w-auto px-6 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-colors font-medium">
                        <svg class="w-4 h-4 inline mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                        </svg>
                        Angebot annehmen
                    </button>
                </div>
            </div>

            <!-- Hidden forms for submission -->
            <form id="acceptForm_${order.id}" method="POST" class="hidden">
                <input type="hidden" name="order_id" value="${order.id}">
                <input type="hidden" name="action" value="accept_quote">
            </form>
            <form id="rejectForm_${order.id}" method="POST" class="hidden">
                <input type="hidden" name="order_id" value="${order.id}">
                <input type="hidden" name="action" value="reject_quote">
            </form>
        </div>
    `;

    document.getElementById('quoteContent').innerHTML = content;
    document.getElementById('quoteModal').classList.remove('hidden');
    document.getElementById('quoteModal').classList.add('flex');
}

function closeQuoteModal() {
    document.getElementById('quoteModal').classList.add('hidden');
    document.getElementById('quoteModal').classList.remove('flex');
}

// Confirmation Modal State
let confirmModalState = {
    action: null,
    orderId: null
};

function showAcceptConfirmation(orderId, projectTitle, amount) {
    confirmModalState = { action: 'accept', orderId: orderId };

    // Set icon (green checkmark)
    document.getElementById('confirmIconWrapper').className = 'mx-auto flex h-20 w-20 items-center justify-center rounded-full mt-6 bg-green-100';
    document.getElementById('confirmIconWrapper').innerHTML = `
        <svg class="h-10 w-10 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
        </svg>
    `;

    // Set content
    document.getElementById('confirmTitle').textContent = 'Angebot annehmen?';
    document.getElementById('confirmMessage').textContent = 'Mit der Annahme beauftragen Sie uns mit der Durchführung des Projekts.';

    // Set details
    document.getElementById('confirmDetails').innerHTML = `
        <div class="space-y-2">
            <div class="flex justify-between">
                <span class="text-gray-500">Projekt:</span>
                <span class="font-medium text-gray-900">${projectTitle}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">Betrag:</span>
                <span class="font-bold text-green-600">${amount.toFixed(2).replace('.', ',')} €</span>
            </div>
        </div>
        <div class="mt-3 pt-3 border-t border-gray-200">
            <p class="text-xs text-gray-500">
                <svg class="w-4 h-4 inline mr-1 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                Sie erhalten eine Rechnung zur Zahlung per E-Mail.
            </p>
        </div>
    `;

    // Style the action button
    const actionBtn = document.getElementById('confirmActionBtn');
    actionBtn.className = 'px-6 py-3 rounded-xl font-medium transition-all duration-200 shadow-lg hover:shadow-xl bg-green-600 hover:bg-green-700 text-white';
    actionBtn.innerHTML = `
        <svg class="w-5 h-5 inline mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
        </svg>
        Ja, Angebot annehmen
    `;

    openConfirmModal();
}

function showRejectConfirmation(orderId, projectTitle, amount) {
    confirmModalState = { action: 'reject', orderId: orderId };

    // Set icon (red X)
    document.getElementById('confirmIconWrapper').className = 'mx-auto flex h-20 w-20 items-center justify-center rounded-full mt-6 bg-red-100';
    document.getElementById('confirmIconWrapper').innerHTML = `
        <svg class="h-10 w-10 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
        </svg>
    `;

    // Set content
    document.getElementById('confirmTitle').textContent = 'Angebot ablehnen?';
    document.getElementById('confirmMessage').textContent = 'Möchten Sie dieses Angebot wirklich ablehnen?';

    // Set details
    document.getElementById('confirmDetails').innerHTML = `
        <div class="space-y-2">
            <div class="flex justify-between">
                <span class="text-gray-500">Projekt:</span>
                <span class="font-medium text-gray-900">${projectTitle}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">Betrag:</span>
                <span class="font-medium text-gray-900">${amount.toFixed(2).replace('.', ',')} €</span>
            </div>
        </div>
        <div class="mt-3 pt-3 border-t border-gray-200">
            <p class="text-xs text-gray-500">
                <svg class="w-4 h-4 inline mr-1 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                Diese Aktion kann nicht rückgängig gemacht werden.
            </p>
        </div>
    `;

    // Style the action button
    const actionBtn = document.getElementById('confirmActionBtn');
    actionBtn.className = 'px-6 py-3 rounded-xl font-medium transition-all duration-200 shadow-lg hover:shadow-xl bg-red-600 hover:bg-red-700 text-white';
    actionBtn.innerHTML = `
        <svg class="w-5 h-5 inline mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
        </svg>
        Ja, ablehnen
    `;

    openConfirmModal();
}

function openConfirmModal() {
    document.getElementById('confirmModal').classList.remove('hidden');
    document.getElementById('confirmModal').classList.add('flex');
    // Add animation
    document.body.style.overflow = 'hidden';
}

function closeConfirmModal() {
    document.getElementById('confirmModal').classList.add('hidden');
    document.getElementById('confirmModal').classList.remove('flex');
    document.body.style.overflow = '';
    confirmModalState = { action: null, orderId: null };
}

function executeConfirmAction() {
    if (!confirmModalState.action || !confirmModalState.orderId) return;

    const formId = confirmModalState.action === 'accept'
        ? `acceptForm_${confirmModalState.orderId}`
        : `rejectForm_${confirmModalState.orderId}`;

    const form = document.getElementById(formId);
    if (form) {
        form.submit();
    }
    closeConfirmModal();
}

// Close confirmation modal with Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeConfirmModal();
    }
});

// Close modal when clicking outside
document.getElementById('orderModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeOrderModal();
    }
});

// Close quote modal when clicking outside
document.getElementById('quoteModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeQuoteModal();
    }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';
?>
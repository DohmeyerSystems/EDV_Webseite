<?php
if (!isLoggedIn()) { header('Location: /login'); exit; }

$pageTitle = t('dashboard.page_title');
$pageDescription = t('dashboard.page_description');
$user = getCurrentUser();
$db   = getDB();

// Active orders
try {
    $activeOrders = $db->query(
        "SELECT o.*, s.name as service_name
         FROM orders o LEFT JOIN services s ON o.service_id = s.id
         WHERE o.user_id = ? AND o.status NOT IN ('completed','cancelled')
         ORDER BY o.created_at DESC",
        [$_SESSION['user_id']]
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) { $activeOrders = []; }

// All orders for stats
try {
    $allOrders = $db->query("SELECT * FROM orders WHERE user_id = ?", [$_SESSION['user_id']])->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) { $allOrders = []; }

$totalSpent       = array_sum(array_column($allOrders, 'total_amount'));
$completedOrders  = count(array_filter($allOrders, fn($o) => $o['status'] === 'completed'));

// Pending invoices
$pendingInvoices = [];
try {
    $pendingInvoices = $db->query(
        "SELECT i.*, o.project_title FROM invoices i JOIN orders o ON i.order_id = o.id
         WHERE o.user_id = ? AND i.status NOT IN ('paid','cancelled') ORDER BY i.created_at DESC",
        [$_SESSION['user_id']]
    )->fetchAll(PDO::FETCH_ASSOC);

    $pendingOrders = $db->query(
        "SELECT o.id, o.project_title, o.total_amount as amount, o.created_at, CONCAT('ORD-',o.order_id) as invoice_number
         FROM orders o LEFT JOIN invoices i ON o.id = i.order_id
         WHERE o.user_id = ? AND o.status IN ('pending','pending_payment','payment_pending','awaiting_payment') AND i.id IS NULL
         ORDER BY o.created_at DESC",
        [$_SESSION['user_id']]
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($pendingOrders as $po) {
        $pendingInvoices[] = ['id' => null, 'order_id' => $po['id'], 'invoice_number' => $po['invoice_number'],
            'project_title' => $po['project_title'], 'amount' => $po['amount'],
            'created_at' => $po['created_at'], 'status' => 'pending', 'is_order' => true];
    }
} catch (Exception $e) { error_log('Dashboard invoices: '.$e->getMessage()); }

try {
    $userEmail = $db->fetch("SELECT email FROM users WHERE id = ?", [$_SESSION['user_id']])['email'] ?? null;
    if ($userEmail) {
        foreach ($db->fetchAll(
            "SELECT total_amount as amount, COALESCE(haben_invoice_number, lexware_voucher_number) as invoice_number, title as project_title, created_at
             FROM manual_invoices WHERE (user_id = ? OR customer_email = ?) AND status = 'open'",
            [$_SESSION['user_id'], $userEmail]
        ) as $mi) {
            $pendingInvoices[] = ['id' => null, 'invoice_number' => $mi['invoice_number'] ?? '–',
                'project_title' => $mi['project_title'] ?? 'Manuelle Rechnung',
                'amount' => $mi['amount'], 'created_at' => $mi['created_at'], 'status' => 'pending', 'is_manual' => true];
        }
    }
} catch (Exception $e) {}

// Overdue Discord bots
$overdueDiscordBots = [];
try {
    $overdueDiscordBots = $db->query("
        SELECT dbs.id, dbs.name, dbs.status as server_status,
               dbsub.next_billing_date,
               CASE WHEN dbsub.next_billing_date < CURDATE() THEN DATEDIFF(CURDATE(), dbsub.next_billing_date) ELSE 0 END as days_overdue
        FROM discord_bot_servers dbs
        JOIN discord_bot_subscriptions dbsub ON dbs.subscription_id = dbsub.id
        WHERE dbs.user_id = ? AND (dbs.status = 'suspended' OR dbsub.next_billing_date < CURDATE())
        ORDER BY CASE WHEN dbs.status = 'suspended' THEN 0 ELSE 1 END, dbsub.next_billing_date ASC",
        [$_SESSION['user_id']]
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// Active services count
$activeServices = 0;
try {
    $wsCount = (int)($db->fetch("SELECT COUNT(*) as c FROM webspace_subscriptions WHERE user_id = ? AND status = 'active'", [$_SESSION['user_id']])['c'] ?? 0);
    $botCount = (int)($db->fetch("SELECT COUNT(*) as c FROM discord_bot_servers dbs JOIN discord_bot_subscriptions s ON dbs.subscription_id = s.id WHERE dbs.user_id = ? AND s.status = 'active'", [$_SESSION['user_id']])['c'] ?? 0);
    $domCount = (int)($db->fetch("SELECT COUNT(*) as c FROM domain_orders WHERE user_id = ? AND status = 'active'", [$_SESSION['user_id']])['c'] ?? 0);
    $activeServices = $wsCount + $botCount + $domCount;
} catch (Exception $e) {}

$firstName = htmlspecialchars($user['first_name'] ?? 'Nutzer');
$hour = (int)date('H');
$greeting = $hour < 12 ? 'Guten Morgen' : ($hour < 18 ? 'Guten Tag' : 'Guten Abend');

$statusColors = [
    'pending'         => 'bg-yellow-100 text-yellow-700',
    'pending_payment' => 'bg-yellow-100 text-yellow-700',
    'payment_pending' => 'bg-yellow-100 text-yellow-700',
    'awaiting_payment'=> 'bg-yellow-100 text-yellow-700',
    'processing'      => 'bg-blue-100 text-blue-700',
    'completed'       => 'bg-green-100 text-green-700',
    'cancelled'       => 'bg-gray-100 text-gray-500',
    'quote_sent'      => 'bg-purple-100 text-purple-700',
    'quote_accepted'  => 'bg-indigo-100 text-indigo-700',
];
$statusLabels = [
    'pending'         => 'Ausstehend',
    'pending_payment' => 'Zahlung ausstehend',
    'payment_pending' => 'Zahlung ausstehend',
    'awaiting_payment'=> 'Zahlung erwartet',
    'processing'      => 'In Bearbeitung',
    'completed'       => 'Abgeschlossen',
    'cancelled'       => 'Storniert',
    'quote_sent'      => 'Angebot gesendet',
    'quote_accepted'  => 'Angebot akzeptiert',
];

ob_start();
?>

<!-- Alert banners -->
<?php if (!empty($overdueDiscordBots)): ?>
<div class="mb-5 bg-red-50 border border-red-200 rounded-xl p-4 flex items-start gap-3">
    <div class="w-8 h-8 rounded-lg bg-red-100 flex items-center justify-center flex-shrink-0 mt-0.5">
        <i class="fas fa-exclamation-triangle text-red-500 text-sm"></i>
    </div>
    <div class="flex-1 min-w-0">
        <p class="font-semibold text-red-800 text-sm">Discord Bot<?= count($overdueDiscordBots) > 1 ? 's' : '' ?> mit offener Zahlung</p>
        <p class="text-red-600 text-xs mt-0.5">
            <?= implode(', ', array_map(fn($b) => htmlspecialchars($b['name']).' ('.$b['days_overdue'].'d)', $overdueDiscordBots)) ?>
        </p>
    </div>
    <a href="/dashboard/discord-bots" class="flex-shrink-0 text-xs font-semibold text-red-700 bg-red-100 hover:bg-red-200 px-3 py-1.5 rounded-lg transition-colors">
        Verwalten
    </a>
</div>
<?php endif; ?>

<?php if (!empty($pendingInvoices)): ?>
<div class="mb-5 bg-amber-50 border border-amber-200 rounded-xl p-4 flex items-start gap-3">
    <div class="w-8 h-8 rounded-lg bg-amber-100 flex items-center justify-center flex-shrink-0 mt-0.5">
        <i class="fas fa-file-invoice text-amber-500 text-sm"></i>
    </div>
    <div class="flex-1 min-w-0">
        <p class="font-semibold text-amber-800 text-sm"><?= count($pendingInvoices) ?> offene <?= count($pendingInvoices) === 1 ? 'Rechnung' : 'Rechnungen' ?></p>
        <p class="text-amber-600 text-xs mt-0.5">Bitte prüfe deine Rechnungen und begleiche offene Beträge.</p>
    </div>
    <a href="/dashboard/invoices" class="flex-shrink-0 text-xs font-semibold text-amber-700 bg-amber-100 hover:bg-amber-200 px-3 py-1.5 rounded-lg transition-colors">
        Anzeigen
    </a>
</div>
<?php endif; ?>

<!-- Page header -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-7">
    <div>
        <h1 class="text-2xl font-bold text-gray-900"><?= $greeting ?>, <?= $firstName ?> 👋</h1>
        <p class="text-sm text-gray-500 mt-0.5"><?= date('l, j. F Y') ?></p>
    </div>
    <a href="/services"
       class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg transition-colors shadow-sm">
        <i class="fas fa-plus text-xs"></i> Neuen Service bestellen
    </a>
</div>

<!-- Stats row -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-7">
    <?php foreach ([
        ['Aktive Aufträge', count($activeOrders),             'fas fa-shopping-bag', 'blue',  '/dashboard/orders'],
        ['Offene Rechnungen', count($pendingInvoices),        'fas fa-file-invoice', 'amber', '/dashboard/invoices'],
        ['Aktive Services',  $activeServices,                 'fas fa-server',       'green', '/dashboard/webspaces'],
        ['Ausgaben gesamt',  formatPrice($totalSpent),        'fas fa-euro-sign',    'purple','/dashboard/invoices'],
    ] as [$label, $val, $icon, $color, $link]): ?>
    <?php
        $bg = ['blue'=>'bg-blue-50','amber'=>'bg-amber-50','green'=>'bg-green-50','purple'=>'bg-purple-50'][$color];
        $iconBg = ['blue'=>'bg-blue-100 text-blue-600','amber'=>'bg-amber-100 text-amber-600','green'=>'bg-green-100 text-green-600','purple'=>'bg-purple-100 text-purple-600'][$color];
    ?>
    <a href="<?= $link ?>" class="<?= $bg ?> rounded-xl p-4 flex items-center gap-3 hover:shadow-md transition-shadow group border border-white">
        <div class="w-10 h-10 rounded-lg <?= $iconBg ?> flex items-center justify-center flex-shrink-0 group-hover:scale-105 transition-transform">
            <i class="<?= $icon ?> text-base"></i>
        </div>
        <div class="min-w-0">
            <div class="text-xl font-bold text-gray-900 leading-none"><?= $val ?></div>
            <div class="text-xs text-gray-500 mt-0.5 truncate"><?= $label ?></div>
        </div>
    </a>
    <?php endforeach; ?>
</div>

<!-- Services quick access -->
<div class="mb-7">
    <h2 class="text-sm font-semibold text-gray-500 uppercase tracking-wider mb-3">Meine Services</h2>
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        <?php foreach ([
            ['fas fa-server',      'Webspaces',     '/dashboard/webspaces',    'blue'],
            ['fab fa-discord',     'Discord Bots',  '/dashboard/discord-bots', 'indigo'],
            ['fas fa-globe',       'Domains',       '/dashboard/domains',      'teal'],
            ['fas fa-key',         'Lizenzen',      '/dashboard/licenses',     'violet'],
        ] as [$icon, $name, $href, $c]): ?>
        <?php
            $cc = ['blue'=>['bg'=>'bg-blue-600','hover'=>'hover:bg-blue-700'],
                   'indigo'=>['bg'=>'bg-indigo-600','hover'=>'hover:bg-indigo-700'],
                   'teal'=>['bg'=>'bg-teal-600','hover'=>'hover:bg-teal-700'],
                   'violet'=>['bg'=>'bg-violet-600','hover'=>'hover:bg-violet-700']][$c];
        ?>
        <a href="<?= $href ?>"
           class="<?= $cc['bg'] ?> <?= $cc['hover'] ?> text-white rounded-xl p-4 flex flex-col items-center gap-2 transition-colors shadow-sm group">
            <i class="<?= $icon ?> text-xl opacity-90 group-hover:scale-110 transition-transform"></i>
            <span class="text-xs font-semibold"><?= $name ?></span>
        </a>
        <?php endforeach; ?>
    </div>
</div>

<!-- Recent activity -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">

    <!-- Recent orders -->
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
            <h2 class="font-semibold text-gray-800 text-sm">Aktuelle Aufträge</h2>
            <a href="/dashboard/orders" class="text-xs text-blue-600 hover:text-blue-700 font-medium">Alle anzeigen →</a>
        </div>
        <?php if (empty($activeOrders)): ?>
        <div class="flex flex-col items-center justify-center py-10 text-center px-5">
            <div class="w-12 h-12 rounded-full bg-gray-100 flex items-center justify-center mb-3">
                <i class="fas fa-inbox text-gray-400 text-lg"></i>
            </div>
            <p class="text-sm text-gray-500">Keine aktiven Aufträge</p>
            <a href="/services" class="mt-3 text-xs font-semibold text-blue-600 hover:text-blue-700">Jetzt bestellen →</a>
        </div>
        <?php else: ?>
        <ul class="divide-y divide-gray-100">
            <?php foreach (array_slice($activeOrders, 0, 4) as $order): ?>
            <?php
                $st = $order['status'];
                $badge = $statusColors[$st] ?? 'bg-gray-100 text-gray-600';
                $lbl   = $statusLabels[$st] ?? ucfirst($st);
            ?>
            <li class="flex items-center justify-between px-5 py-3 hover:bg-gray-50 transition-colors">
                <div class="min-w-0 mr-3">
                    <p class="text-sm font-medium text-gray-800 truncate"><?= htmlspecialchars($order['project_title']) ?></p>
                    <p class="text-xs text-gray-400 mt-0.5"><?= htmlspecialchars($order['service_name'] ?? '–') ?> · <?= date('d.m.Y', strtotime($order['created_at'])) ?></p>
                </div>
                <div class="flex items-center gap-2 flex-shrink-0">
                    <span class="text-sm font-semibold text-gray-700"><?= formatPrice($order['total_amount']) ?></span>
                    <span class="text-xs px-2 py-0.5 rounded-full font-medium <?= $badge ?>"><?= $lbl ?></span>
                </div>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>

    <!-- Pending invoices -->
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
            <h2 class="font-semibold text-gray-800 text-sm">Offene Rechnungen</h2>
            <a href="/dashboard/invoices" class="text-xs text-blue-600 hover:text-blue-700 font-medium">Alle anzeigen →</a>
        </div>
        <?php if (empty($pendingInvoices)): ?>
        <div class="flex flex-col items-center justify-center py-10 text-center px-5">
            <div class="w-12 h-12 rounded-full bg-green-50 flex items-center justify-center mb-3">
                <i class="fas fa-check-circle text-green-500 text-lg"></i>
            </div>
            <p class="text-sm text-gray-500">Keine offenen Rechnungen</p>
            <p class="text-xs text-gray-400 mt-0.5">Alles bezahlt – gut gemacht!</p>
        </div>
        <?php else: ?>
        <ul class="divide-y divide-gray-100">
            <?php foreach (array_slice($pendingInvoices, 0, 4) as $inv): ?>
            <?php
                $isOrder = !empty($inv['is_order']);
                $payUrl  = $isOrder ? '/dashboard/orders?pay='.$inv['order_id'] : '/api/invoices/'.$inv['id'].'/pay';
            ?>
            <li class="flex items-center justify-between px-5 py-3 hover:bg-gray-50 transition-colors">
                <div class="min-w-0 mr-3">
                    <p class="text-sm font-medium text-gray-800 truncate"><?= htmlspecialchars($inv['project_title']) ?></p>
                    <p class="text-xs text-gray-400 mt-0.5"><?= htmlspecialchars($inv['invoice_number']) ?> · <?= date('d.m.Y', strtotime($inv['created_at'])) ?></p>
                </div>
                <div class="flex items-center gap-2 flex-shrink-0">
                    <span class="text-sm font-semibold text-gray-700"><?= formatPrice($inv['amount']) ?></span>
                    <a href="<?= $payUrl ?>"
                       class="text-xs px-2.5 py-1 bg-red-600 hover:bg-red-700 text-white rounded-lg font-semibold transition-colors">
                        Bezahlen
                    </a>
                </div>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>

</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';
?>
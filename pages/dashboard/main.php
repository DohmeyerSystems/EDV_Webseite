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

// Offene Rechnungen: dieselbe Quelle wie /dashboard/invoices, damit beide Seiten das Gleiche zeigen
require_once __DIR__ . '/../../includes/customer-invoices.php';
$pendingInvoices = array_values(array_filter(customerInvoices((string) $_SESSION['user_id'])['invoices'], fn($i) => $i['status'] === 'pending'));

// Aufträge, die auf die Zahlung warten (Kauf ohne Rechnung, z. B. abgebrochener Checkout)
$awaitingPayment = array_values(array_filter($activeOrders, fn($o) => in_array($o['status'], ['pending_payment', 'payment_pending', 'awaiting_payment'], true)));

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

$firstName = htmlspecialchars($user['first_name'] ?? 'Nutzer');
$hour = (int)date('H');
$greeting = $hour < 12 ? 'Guten Morgen' : ($hour < 18 ? 'Guten Tag' : 'Guten Abend');

// Statustexte wie auf der Seite „Anfragen & Aufträge“
$statusLabel = function (string $status): string {
    $text = t('orders.status_' . $status);
    return $text === 'orders.status_' . $status ? t('orders.status_unknown') : $text;
};

ob_start();
?>

<?php
$wd = ['Sonntag','Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag'][(int) date('w')];
$mo = ['Januar','Februar','März','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'][(int) date('n') - 1];
$dateDe = $wd . ', ' . date('j') . '. ' . $mo . ' ' . date('Y');
$badgeClass = function (string $st): string {
    if (in_array($st, ['pending', 'pending_payment', 'payment_pending', 'awaiting_payment', 'quote_sent'], true)) return 'ds-status--open';
    if ($st === 'completed') return 'ds-status--ok';
    if ($st === 'cancelled') return 'ds-status--muted';
    return '';
};
?>

<!-- Begrüßung: eine Zeile; der nächste Schritt steht in den Hinweisen darunter -->
<header class="mb-5 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
    <h1 class="font-display font-extrabold text-2xl md:text-[28px] leading-tight"><?= $greeting ?>, <?= $firstName ?>.</h1>
    <p class="text-sm" style="color:var(--ds-muted)"><?= $dateDe ?></p>
</header>

<!-- Hinweise -->
<?php if (!empty($overdueDiscordBots)): ?>
<div class="mb-4 rounded-xl p-4 flex flex-col sm:flex-row sm:items-start gap-3" role="alert" style="background:var(--ds-danger-bg);border:1px solid var(--ds-danger-border)">
    <div class="flex items-start gap-3 flex-1 min-w-0">
        <span class="w-9 h-9 rounded-lg grid place-items-center flex-shrink-0" style="background:var(--ds-danger-tint);color:var(--ds-danger)"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i></span>
        <div class="flex-1 min-w-0">
            <p class="font-semibold text-sm" style="color:var(--ds-danger-ink)">Discord-Bot<?= count($overdueDiscordBots) > 1 ? 's' : '' ?> mit offener Zahlung</p>
            <p class="text-xs mt-0.5" style="color:var(--ds-danger)"><?= implode(', ', array_map(fn($bt) => htmlspecialchars($bt['name']) . ' (' . (int) $bt['days_overdue'] . ' Tage)', $overdueDiscordBots)) ?></p>
        </div>
    </div>
    <a href="/dashboard/discord-bots" class="self-start sm:self-center ds-btn ds-btn--sm" style="background:var(--ds-danger);color:#fff;border-color:var(--ds-danger)">Verwalten</a>
</div>
<?php endif; ?>

<?php $openQuotes = array_values(array_filter($activeOrders, fn($o) => $o['status'] === 'quote_sent')); ?>
<?php if (!empty($openQuotes)): ?>
<div class="mb-4 rounded-xl p-4 flex flex-col sm:flex-row sm:items-start gap-3" role="status" style="background:var(--ds-info-bg);border:1px solid var(--ds-line-light)">
    <div class="flex items-start gap-3 flex-1 min-w-0">
        <span class="w-9 h-9 rounded-lg grid place-items-center flex-shrink-0" style="background:var(--ds-navy-tint);color:var(--ds-navy-600)"><i class="fas fa-file-signature" aria-hidden="true"></i></span>
        <div class="flex-1 min-w-0">
            <p class="font-semibold text-sm" style="color:var(--ds-navy-700)"><?= count($openQuotes) === 1 ? 'Ein Angebot wartet' : count($openQuotes) . ' Angebote warten' ?> auf Ihre Antwort</p>
            <p class="text-xs mt-0.5" style="color:var(--ds-ink-soft)"><?= implode(', ', array_map(fn($q) => htmlspecialchars($q['project_title'] ?: ($q['service_name'] ?? 'Projekt')) . ' (' . formatPrice($q['quoted_amount']) . ')', $openQuotes)) ?>. Mit der Annahme erhalten Sie die Rechnung per E-Mail.</p>
        </div>
    </div>
    <a href="/dashboard/orders<?= count($openQuotes) === 1 ? '?angebot=' . (int) $openQuotes[0]['id'] : '?status=quote_sent' ?>" class="self-start sm:self-center ds-btn ds-btn--gold ds-btn--sm">Prüfen und annehmen</a>
</div>
<?php endif; ?>

<?php if ($pendingInvoices || $awaitingPayment):
    $openCount = count($pendingInvoices) + count($awaitingPayment);
    $openSum   = array_sum(array_column($pendingInvoices, 'amount')) + array_sum(array_map(fn($o) => (float) $o['total_amount'], $awaitingPayment));
    $overdue   = count(array_filter($pendingInvoices, fn($i) => $i['display_status'] === 'overdue'));
?>
<div class="mb-4 rounded-xl p-4 flex flex-col sm:flex-row sm:items-start gap-3" role="status" style="background:var(--ds-note-bg);border:1px solid var(--ds-note-border)">
    <div class="flex items-start gap-3 flex-1 min-w-0">
        <span class="w-9 h-9 rounded-lg grid place-items-center flex-shrink-0" style="background:var(--ds-gold-tint);color:var(--ds-gold-dark)"><i class="fas fa-file-invoice" aria-hidden="true"></i></span>
        <div class="flex-1 min-w-0">
            <p class="font-semibold text-sm" style="color:var(--ds-note-ink)"><?= $openCount === 1 ? 'Eine Zahlung ist offen' : $openCount . ' Zahlungen sind offen' ?> (<span class="whitespace-nowrap tabular-nums"><?= formatPrice($openSum) ?></span>)<?= $overdue ? ', davon ' . $overdue . ' überfällig' : '' ?></p>
            <p class="text-xs mt-0.5" style="color:var(--ds-gold-ink)">Bitte prüfen Sie Ihre Rechnungen und begleichen Sie offene Beträge.</p>
        </div>
    </div>
    <a href="<?= $pendingInvoices ? '/dashboard/invoices?status=pending' : '/dashboard/orders' ?>" class="self-start sm:self-center ds-btn <?= empty($openQuotes) ? 'ds-btn--gold' : 'ds-btn--navy' ?> ds-btn--sm"><?= $pendingInvoices ? 'Offene Rechnungen' : 'Zu den Aufträgen' ?></a>
</div>
<?php endif; ?>

<?php if (!$overdueDiscordBots && !$openQuotes && !$pendingInvoices && !$awaitingPayment): ?>
<p class="ds-card px-5 py-4 mb-6 flex items-center gap-3 text-[15px]" role="status">
    <span class="w-9 h-9 rounded-lg grid place-items-center flex-shrink-0" style="background:var(--ds-success-bg);color:var(--ds-success)"><i class="fas fa-check" aria-hidden="true"></i></span>
    <span><strong class="font-semibold">Alles erledigt.</strong> <span style="color:var(--ds-muted)">Gerade wartet nichts auf Sie.</span></span>
</p>
<?php endif; ?>

<!-- Services -->
<?php
$usage = customerProductUsage((string) $_SESSION['user_id']);
$usedProducts = array_values(array_filter([
    ['fas fa-server',  'Webspaces',    'Plesk, Domains, E-Mail', '/dashboard/webspaces'],
    ['fab fa-discord', 'Discord Bots', 'Konsole, Dateien, Backups', '/dashboard/discord-bots'],
    ['fas fa-globe',   'Domains',      'DNS und Verlängerung', '/dashboard/domains'],
    ['fas fa-key',     'Lizenzen',     'HostDesk und Plugins', '/dashboard/licenses'],
    ['fas fa-repeat',  'Service-Abos', 'Monatspakete und Wartung', '/dashboard/abos'],
], fn($p) => ($usage[basename($p[3])] ?? 0) > 0));
?>
<section class="mb-6" aria-labelledby="h-services">
    <h2 id="h-services" class="font-display font-bold text-lg mb-3">Meine Leistungen</h2>
    <?php if (!$usedProducts): ?>
    <p class="ds-card px-5 py-4 text-sm" style="color:var(--ds-muted)">Sie nutzen noch kein Hosting und keine Monatspakete. <a href="/services#monatspakete" class="font-semibold underline underline-offset-2" style="color:var(--ds-navy-600)">Monatspakete ansehen</a> oder <a href="/webspace" class="font-semibold underline underline-offset-2" style="color:var(--ds-navy-600)">Webspace</a>.</p>
    <?php else: ?>
    <div class="grid gap-3" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));">
        <?php foreach ($usedProducts as [$icon, $name, $sub, $href]): ?>
        <a href="<?= $href ?>" class="ds-card p-4 flex items-center gap-3 group">
            <span class="w-10 h-10 rounded-lg grid place-items-center flex-shrink-0 text-white" style="background:var(--ds-navy-800)"><i class="<?= $icon ?>" aria-hidden="true"></i></span>
            <span class="min-w-0 flex-1">
                <span class="block font-semibold text-[15px]"><?= $name ?></span>
                <span class="block text-xs" style="color:var(--ds-muted)"><?= $sub ?></span>
            </span>
            <i class="fas fa-arrow-right text-xs transition-transform group-hover:translate-x-0.5" style="color:var(--ds-gold-dark)" aria-hidden="true"></i>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>

<!-- Aktivität -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">

    <section class="ds-card overflow-hidden" aria-labelledby="h-orders">
        <div class="flex items-center justify-between px-5 py-4" style="border-bottom:1px solid var(--ds-border)">
            <h2 id="h-orders" class="font-display font-bold text-[16px]">Aktuelle Anfragen & Aufträge</h2>
            <a href="/dashboard/orders" class="text-sm font-semibold whitespace-nowrap" style="color:var(--ds-navy-600)">Alle anzeigen <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i></a>
        </div>
        <?php if (empty($activeOrders)): ?>
        <div class="flex flex-col items-center justify-center py-10 text-center px-5">
            <span class="w-12 h-12 rounded-full grid place-items-center mb-3" style="background:var(--ds-surface-muted);color:var(--ds-muted)"><i class="fas fa-inbox" aria-hidden="true"></i></span>
            <p class="text-sm" style="color:var(--ds-muted)">Keine aktiven Aufträge</p>
            <a href="/order" class="mt-3 text-sm font-semibold" style="color:var(--ds-navy-600)">Projekt anfragen <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i></a>
        </div>
        <?php else: ?>
        <ul>
            <?php foreach (array_slice($activeOrders, 0, 5) as $order): $st = $order['status']; ?>
            <li class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1.5 sm:gap-3 px-5 py-3.5" style="border-top:1px solid var(--ds-surface-muted)">
                <div class="min-w-0">
                    <p class="text-sm font-semibold sm:truncate"><?= htmlspecialchars($order['project_title'] ?: ($order['service_name'] ?? 'Anfrage')) ?></p>
                    <p class="text-xs mt-0.5" style="color:var(--ds-muted)"><?= $order['service_name'] ? htmlspecialchars($order['service_name']) . ' · ' : '' ?><?= date('d.m.Y', strtotime($order['created_at'])) ?></p>
                </div>
                <div class="flex items-center gap-2 flex-shrink-0">
                    <?php if ($st === 'quote_requested'): // Budget aus der Anfrage, kein Preis ?>
                    <span class="text-sm tabular-nums" style="color:var(--ds-muted)">Budget <?= htmlspecialchars(orderBudgetLabel($order['total_amount'])) ?></span>
                    <?php else: ?>
                    <span class="text-sm font-semibold tabular-nums"><?= htmlspecialchars(formatPrice(!empty($order['quoted_amount']) ? $order['quoted_amount'] : $order['total_amount'])) ?></span>
                    <?php endif; ?>
                    <span class="ds-status <?= $badgeClass($st) ?>"><?= htmlspecialchars($statusLabel($st)) ?></span>
                </div>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>

    <section class="ds-card overflow-hidden" aria-labelledby="h-invoices">
        <div class="flex items-center justify-between px-5 py-4" style="border-bottom:1px solid var(--ds-border)">
            <h2 id="h-invoices" class="font-display font-bold text-[16px]">Offene Rechnungen</h2>
            <a href="/dashboard/invoices" class="text-sm font-semibold whitespace-nowrap" style="color:var(--ds-navy-600)">Alle anzeigen <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i></a>
        </div>
        <?php if (empty($pendingInvoices)): ?>
        <div class="flex flex-col items-center justify-center py-10 text-center px-5">
            <span class="w-12 h-12 rounded-full grid place-items-center mb-3" style="background:var(--ds-success-bg);color:var(--ds-success)"><i class="fas fa-circle-check" aria-hidden="true"></i></span>
            <p class="text-sm" style="color:var(--ds-muted)">Keine offenen Rechnungen</p>
            <p class="text-xs mt-0.5" style="color:var(--ds-muted)">Alles bezahlt.</p>
        </div>
        <?php else: ?>
        <ul>
            <?php foreach (array_slice($pendingInvoices, 0, 5) as $inv):
                $payUrl = !empty($inv['is_haben']) ? '/checkout?invoice=' . urlencode($inv['id']) : null;
            ?>
            <li class="flex items-center justify-between gap-3 px-5 py-3.5" style="border-top:1px solid var(--ds-surface-muted)">
                <div class="min-w-0">
                    <p class="text-sm font-semibold truncate"><?= htmlspecialchars($inv['project_title']) ?></p>
                    <p class="text-xs mt-0.5" style="color:var(--ds-muted)"><?= implode(' · ', array_filter([
                        $inv['invoice_number'] !== '' ? 'Nr. ' . htmlspecialchars($inv['invoice_number']) : '',
                        $inv['display_status'] === 'overdue' ? 'überfällig' : ($inv['due_date'] ? 'fällig am ' . date('d.m.Y', strtotime($inv['due_date'])) : ''),
                    ])) ?></p>
                </div>
                <div class="flex items-center gap-2 flex-shrink-0">
                    <span class="text-sm font-semibold tabular-nums whitespace-nowrap"><?= formatPrice($inv['amount']) ?></span>
                    <?php if ($payUrl): ?><a href="<?= htmlspecialchars($payUrl) ?>" class="ds-btn ds-btn--navy ds-btn--sm">Bezahlen</a><?php endif; ?>
                </div>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>

</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';
?>
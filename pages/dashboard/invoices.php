<?php
if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

require_once __DIR__ . '/../../includes/customer-invoices.php';

$pageTitle = t('invoices.page_title');
$pageDescription = t('invoices.page_description');

// Handle filters
$statusFilter = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';

$uid = (string) $_SESSION['user_id'];
['invoices' => $invoices, 'error' => $accountingError] = customerInvoices($uid);

/** Filter und Suche der Seite auf einen Eintrag anwenden */
$passesFilter = function (array $row) use ($statusFilter, $search): bool {
    if ($statusFilter === 'pending'   && $row['status'] !== 'pending')        return false;
    if ($statusFilter === 'paid'      && $row['status'] !== 'paid')           return false;
    if ($statusFilter === 'overdue'   && $row['display_status'] !== 'overdue') return false;
    if ($statusFilter === 'cancelled' && $row['status'] !== 'cancelled')      return false;
    if ($search !== '') {
        $needle = mb_strtolower($search);
        return str_contains(mb_strtolower((string) $row['invoice_number']), $needle)
            || str_contains(mb_strtolower((string) $row['project_title']), $needle);
    }
    return true;
};

// Zahlen für Kopfzeile und Filter (immer über alle Rechnungen, nicht nur die gefilterten)
$countBy   = fn(callable $f) => count(array_filter($invoices, $f));
$openRows  = array_filter($invoices, fn($i) => $i['status'] === 'pending');
$openSum   = array_sum(array_column($openRows, 'amount'));
$paidSum   = array_sum(array_column(array_filter($invoices, fn($i) => $i['status'] === 'paid'), 'amount'));
$overdueCount = $countBy(fn($i) => $i['display_status'] === 'overdue');
$filters = array_filter([
    ''          => ['Alle', count($invoices)],
    'pending'   => ['Offen', count($openRows)],
    'paid'      => ['Bezahlt', $countBy(fn($i) => $i['status'] === 'paid')],
    'cancelled' => ['Storniert', $countBy(fn($i) => $i['status'] === 'cancelled')],
], fn($f, $key) => $key === '' || $f[1] > 0 || $key === $statusFilter, ARRAY_FILTER_USE_BOTH);
$shown = array_values(array_filter($invoices, $passesFilter));
$filterUrl = function (string $status) use ($search): string {
    $q = array_filter(['status' => $status, 'search' => $search], fn($v) => $v !== '');
    return '/dashboard/invoices' . ($q ? '?' . http_build_query($q) : '');
};
$fmtDate = fn($d) => $d ? date('d.m.Y', strtotime($d)) : '';
$statusChip = function (array $inv): array {
    return match (true) {
        $inv['display_status'] === 'overdue' => ['ds-status--danger', 'Überfällig'],
        $inv['status'] === 'pending'         => ['ds-status--open', 'Offen'],
        $inv['status'] === 'paid'            => ['ds-status--ok', 'Bezahlt'],
        $inv['status'] === 'cancelled'       => ['ds-status--muted', 'Storniert'],
        default                              => ['ds-status--muted', ucfirst($inv['status'])],
    };
};
$stripePortal = defined('STRIPE_SECRET_KEY') && STRIPE_SECRET_KEY !== '';

ob_start();
?>

<header class="mb-6 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
    <div>
        <h1 class="font-display font-extrabold text-3xl">Rechnungen</h1>
        <?php if ($invoices): ?>
        <p class="text-[15px] mt-1" style="color:var(--ds-muted)">
            <?php if ($openRows): ?>
            <?= count($openRows) === 1 ? 'Eine Rechnung ist offen' : count($openRows) . ' Rechnungen sind offen' ?> (<span class="whitespace-nowrap tabular-nums"><?= formatPrice($openSum) ?></span>)<?= $overdueCount ? ', davon ' . $overdueCount . ' überfällig' : '' ?>.
            <?php else: ?>
            Alles bezahlt.
            <?php endif; ?>
            Bezahlt insgesamt <span class="whitespace-nowrap tabular-nums font-semibold" style="color:var(--ds-ink)"><?= formatPrice($paidSum) ?></span>.
        </p>
        <?php endif; ?>
    </div>
    <?php if ($stripePortal): ?>
    <a href="/api/stripe-portal.php" class="ds-btn ds-btn--light ds-btn--sm self-start sm:self-auto"><i class="fas fa-credit-card text-xs" aria-hidden="true"></i> Zahlungsmethoden verwalten</a>
    <?php endif; ?>
</header>

<?php if ($stripePortal && ($_GET['portal'] ?? '') === 'error'): ?>
<div class="ds-alert ds-alert--error mb-5" role="alert"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span><?= t('invoices.portal_error') ?></span></div>
<?php endif; ?>
<?php if ($accountingError): ?>
<div class="ds-alert ds-alert--info mb-5" role="status"><i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i><span><?= htmlspecialchars($accountingError) ?></span></div>
<?php endif; ?>

<?php if (!$invoices): ?>
<div class="ds-card p-10 md:p-14 text-center">
    <span class="w-14 h-14 rounded-xl grid place-items-center mx-auto mb-4" style="background:var(--ds-gold-tint);color:var(--ds-gold-dark)"><i class="fas fa-file-invoice text-xl" aria-hidden="true"></i></span>
    <h2 class="font-display font-bold text-[21px]">Noch keine Rechnungen</h2>
    <p class="text-[15px] mt-2 max-w-md mx-auto" style="color:var(--ds-muted)">Sobald Sie ein Angebot annehmen oder ein Monatspaket buchen, finden Sie die Rechnung hier und per E-Mail.</p>
    <a href="/order" class="ds-btn ds-btn--navy mt-6">Projekt anfragen</a>
</div>
<?php else: ?>

<?php if (count($invoices) > 1): ?>
<nav class="flex flex-wrap items-center gap-2 mb-4" aria-label="Rechnungen filtern">
    <?php foreach ($filters as $key => [$label, $count]): ?>
    <a href="<?= htmlspecialchars($filterUrl($key)) ?>" class="ds-filter"<?= $statusFilter === $key ? ' aria-current="true"' : '' ?>><?= $label ?> <span class="ds-filter__count"><?= $count ?></span></a>
    <?php endforeach; ?>
    <?php if (count($invoices) > 8 || $search !== ''): ?>
    <form method="GET" action="/dashboard/invoices" class="w-full sm:w-auto sm:ml-auto" role="search">
        <?php if ($statusFilter !== ''): ?><input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>"><?php endif; ?>
        <label for="search" class="sr-only">Rechnungen durchsuchen</label>
        <input type="search" id="search" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Nummer oder Titel" class="sm:w-64">
    </form>
    <?php endif; ?>
</nav>
<?php endif; ?>

<?php if (!$shown): ?>
<div class="ds-card px-6 py-10 text-center">
    <p class="text-[15px]" style="color:var(--ds-muted)">Keine Rechnungen<?= $search !== '' ? ' zu „' . htmlspecialchars($search) . '“' : '' ?><?= isset($filters[$statusFilter]) && $statusFilter !== '' ? ' mit dem Status „' . $filters[$statusFilter][0] . '“' : '' ?>.</p>
    <a href="/dashboard/invoices" class="ds-btn ds-btn--light ds-btn--sm mt-4">Alle Rechnungen zeigen</a>
</div>
<?php else: ?>
<ul class="ds-card divide-y overflow-hidden" style="border-color:var(--ds-border)" aria-label="Rechnungen">
    <?php foreach ($shown as $inv):
        [$chipClass, $chipText] = $statusChip($inv);
        $pdf = $inv['receipt_link'] ?? null;
        $isOpen = $inv['status'] === 'pending';
        $meta = array_filter([
            $inv['invoice_number'] !== '' ? 'Nr. ' . htmlspecialchars($inv['invoice_number']) : '',
            !empty($inv['is_hostdesk']) ? 'HostDesk' : (!empty($inv['is_subscription']) ? 'Lizenz-Abo' : ''),
            $isOpen && $inv['due_date'] ? 'fällig am ' . $fmtDate($inv['due_date'])
                : ($inv['status'] === 'paid' && !empty($inv['paid_at']) ? 'bezahlt am ' . $fmtDate($inv['paid_at'])
                : ($inv['created_at'] ? 'vom ' . $fmtDate($inv['created_at']) : '')),
        ]);
    ?>
    <li class="px-5 sm:px-6 py-4 flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-6" style="border-color:var(--ds-border)">
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                <p class="font-semibold text-[15px]"><?= htmlspecialchars($inv['project_title']) ?></p>
                <span class="ds-status <?= $chipClass ?>"><?= $chipText ?></span>
            </div>
            <p class="text-sm mt-1" style="color:var(--ds-muted)"><?= implode(' · ', $meta) ?></p>
            <?php if (!empty($inv['license_key'])): ?>
            <p class="text-xs mt-1.5 font-mono break-all" style="color:var(--ds-muted)">Lizenz <?= htmlspecialchars($inv['license_key']) ?></p>
            <?php endif; ?>
        </div>
        <div class="flex flex-wrap items-center justify-between sm:justify-end gap-x-4 gap-y-2 flex-shrink-0">
            <span class="font-semibold text-[15px] tabular-nums whitespace-nowrap"><?= formatPrice($inv['amount']) ?></span>
            <div class="flex items-center gap-2">
                <?php if (!empty($inv['is_legacy'])): ?>
                <span class="text-sm" style="color:var(--ds-muted)">PDF auf Anfrage</span>
                <?php elseif (!empty($inv['is_unbilled'])): ?>
                <?php if ($pdf): ?><a href="<?= htmlspecialchars($pdf) ?>" class="ds-btn ds-btn--light ds-btn--sm" target="_blank" rel="noopener">Zahlungsbeleg</a><?php endif; ?>
                <a href="/ticket" class="text-sm font-semibold underline underline-offset-2" style="color:var(--ds-navy-600)">Rechnung anfordern</a>
                <?php elseif ($pdf): ?>
                <a href="<?= htmlspecialchars($pdf) ?>" class="ds-btn ds-btn--light ds-btn--sm" target="_blank" rel="noopener" aria-label="<?= htmlspecialchars(trim('PDF ansehen: ' . $inv['project_title'] . ' ' . $inv['invoice_number'])) ?>"><i class="fas fa-file-pdf text-xs" aria-hidden="true"></i> PDF ansehen</a>
                <?php else: ?>
                <span class="text-sm" style="color:var(--ds-muted)">PDF folgt</span>
                <?php endif; ?>
                <?php if (!empty($inv['is_haben']) && $isOpen): // Online bezahlen nur für offene Rechnungen aus Haben; Abos laufen über das Mandat ?>
                <a href="/checkout?invoice=<?= urlencode($inv['id']) ?>" class="ds-btn ds-btn--navy ds-btn--sm">Jetzt bezahlen</a>
                <?php endif; ?>
            </div>
        </div>
    </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

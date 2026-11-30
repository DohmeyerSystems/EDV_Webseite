<?php
if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

require_once __DIR__ . '/../../includes/haben.php';

$pageTitle = t('invoices.page_title');
$pageDescription = t('invoices.page_description');

// Handle filters
$statusFilter = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';

$db = getDB();
$uid = $_SESSION['user_id'];
$invoices = [];
$accountingError = null;

// haben_contact_id fehlt, solange scripts/run-haben-migration.php nicht gelaufen ist –
// dann ohne Buchhaltungs-Kontakt weitermachen statt mit Fehler 500 abzubrechen.
try {
    $user = $db->fetch("SELECT haben_contact_id, email FROM users WHERE id = ?", [$uid]);
} catch (\Throwable $e) {
    error_log('Dashboard invoices: users.haben_contact_id fehlt – Migration ausführen (php scripts/run-haben-migration.php). ' . $e->getMessage());
    $user = $db->fetch("SELECT email FROM users WHERE id = ?", [$uid]);
}
$habenContactId   = $user['haben_contact_id'] ?? null;
$currentUserEmail = $user['email'] ?? null;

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

/** Eine Abfrage, die auf einer älteren Installation an einer fehlenden Spalte scheitern darf */
$safeFetchAll = function (string $sql, array $params) use ($db): array {
    try {
        return $db->fetchAll($sql, $params) ?: [];
    } catch (\Exception $e) {
        error_log('Dashboard invoices: ' . $e->getMessage());
        return [];
    }
};

// ── Lokaler Stand je Haben-Rechnung ──────────────────────────────────────────
// Haben sieht eine Stripe-Zahlung erst nach dem Bankabgleich; der lokale Stand zeigt sie sofort als bezahlt.
$localPaid = [];
$paidRows = array_merge(
    $safeFetchAll("SELECT haben_invoice_id AS id, status, payment_status FROM orders
                   WHERE user_id = ? AND haben_invoice_id IS NOT NULL", [$uid]),
    $safeFetchAll("SELECT p.haben_invoice_id AS id, p.status, p.status AS payment_status FROM discord_bot_payments p
                   JOIN discord_bot_subscriptions s ON p.subscription_id = s.id
                   WHERE s.user_id = ? AND p.haben_invoice_id IS NOT NULL", [$uid]),
    $safeFetchAll("SELECT haben_invoice_id AS id, status, status AS payment_status FROM webspace_payments
                   WHERE user_id = ? AND haben_invoice_id IS NOT NULL", [$uid]),
    $safeFetchAll("SELECT haben_invoice_id AS id, status, status AS payment_status FROM service_subscription_payments
                   WHERE user_id = ? AND haben_invoice_id IS NOT NULL", [$uid]),
    $safeFetchAll("SELECT haben_invoice_id AS id, status, status AS payment_status FROM manual_invoices
                   WHERE (user_id = ? OR customer_email = ?) AND haben_invoice_id IS NOT NULL", [$uid, $currentUserEmail])
);
foreach ($paidRows as $row) {
    if ($row['status'] === 'paid' || $row['payment_status'] === 'paid') {
        $localPaid[$row['id']] = true;
    }
}

// HostDesk- und Lizenz-Rechnungen haben eigene Blöcke (mit Lizenzschlüssel); dort nicht doppelt zeigen
$hdPayments = $currentUserEmail ? $safeFetchAll("
    SELECT hp.id, hp.amount, hp.status,
           hp.haben_invoice_id, hp.haben_invoice_number, hp.lexware_voucher_number, hp.pdf_url, hp.paid_at, hp.created_at,
           hs.domain, hs.license_key
    FROM hostdesk_payments hp
    JOIN hostdesk_subscriptions hs ON hs.id = hp.subscription_id
    WHERE hs.user_id = ? OR hs.email = ?
    ORDER BY hp.created_at DESC
", [$uid, $currentUserEmail]) : [];
$subInvoices = $safeFetchAll("
    SELECT i.id AS local_id, i.invoice_number, i.amount, i.status, i.billing_period, i.due_date, i.created_at,
           i.haben_invoice_id, lp.name AS product_name, l.license_key
    FROM   invoices i
    JOIN   licenses l   ON l.id  = i.license_id
    JOIN   license_products lp ON lp.id = l.product_id
    WHERE  l.user_id = ? AND i.license_id IS NOT NULL
    ORDER  BY i.created_at DESC
", [$uid]);
$ownBlockIds = array_filter(array_merge(array_column($hdPayments, 'haben_invoice_id'), array_column($subInvoices, 'haben_invoice_id')));

// ── Rechnungen aus der Buchhaltung (Haben) ───────────────────────────────────
if (!habenConfigured()) {
    $accountingError = t('invoices.error_api_not_configured');
} elseif ($habenContactId) try {
    $result = haben()->getContactInvoices($habenContactId);
    if (!$result['success']) {
        $accountingError = t('invoices.error_loading') . ' ' . ($result['error'] ?? t('invoices.error_unknown'));
    }
    foreach ($result['invoices'] ?? [] as $habenInvoice) {
        if (in_array($habenInvoice['id'], $ownBlockIds, true) || $habenInvoice['kind'] !== 'rechnung') {
            continue;
        }
        $display = HabenService::displayStatus($habenInvoice);
        if (isset($localPaid[$habenInvoice['id']])) {
            $display = 'paid';
        }
        $row = [
            'id'             => $habenInvoice['id'],
            'invoice_number' => $habenInvoice['number'] ?? '',
            'amount'         => $habenInvoice['gross'],
            'status'         => match ($display) { 'paid' => 'paid', 'cancelled' => 'cancelled', default => 'pending' },
            'display_status' => $display,
            'created_at'     => $habenInvoice['issue_date'] ?? '',
            'due_date'       => $habenInvoice['due_date'] ?? '',
            'project_title'  => $habenInvoice['title'] ?? 'Rechnung',
            'is_haben'       => true,
            'receipt_link'   => habenPdfLink('invoice', $habenInvoice['id']),
        ];
        if ($passesFilter($row)) {
            $invoices[] = $row;
        }
    }
} catch (\Throwable $e) {
    // Unerwartete Antwort der Buchhaltung: Seite trotzdem anzeigen, Ursache ins Fehlerprotokoll
    error_log('Dashboard invoices (Haben): ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    $accountingError = t('invoices.error_loading') . ' ' . t('invoices.error_unknown');
}

// ── HostDesk-Abo ─────────────────────────────────────────────────────────────
foreach ($hdPayments as $hdp) {
    $localStatus = match ($hdp['status']) {
        'paid'      => 'paid',
        'failed',
        'cancelled' => 'cancelled',
        default     => 'pending',
    };
    $row = [
        'id'             => 'hd-' . $hdp['id'],
        'invoice_number' => $hdp['haben_invoice_number'] ?: ($hdp['lexware_voucher_number'] ?: ('HD-' . str_pad($hdp['id'], 5, '0', STR_PAD_LEFT))),
        'amount'         => (float) $hdp['amount'],
        'status'         => $localStatus,
        'display_status' => $localStatus === 'paid' ? 'paid' : 'open',
        'created_at'     => $hdp['paid_at'] ?: $hdp['created_at'],
        'due_date'       => '',
        'project_title'  => 'HostDesk Lizenz – ' . $hdp['domain'],
        'is_hostdesk'    => true,
        'license_key'    => $hdp['license_key'],
        'receipt_link'   => !empty($hdp['haben_invoice_id']) ? habenPdfLink('invoice', $hdp['haben_invoice_id'])
                                                             : usableReceiptLink($hdp['pdf_url'] ?? null),
    ];
    if ($passesFilter($row)) {
        $invoices[] = $row;
    }
}

// ── Lizenz-Abos (lokale Tabelle invoices, auch wenn Haben beim Abrechnen nicht erreichbar war) ──
$months = ['01'=>'Jan','02'=>'Feb','03'=>'Mär','04'=>'Apr','05'=>'Mai','06'=>'Jun',
           '07'=>'Jul','08'=>'Aug','09'=>'Sep','10'=>'Okt','11'=>'Nov','12'=>'Dez'];
foreach ($subInvoices as $si) {
    $localStatus = match ($si['status']) {
        'paid'      => 'paid',
        'cancelled' => 'cancelled',
        default     => 'pending',
    };
    $title = $si['product_name'];
    if (!empty($si['billing_period'])) {
        [$yr, $mo] = explode('-', $si['billing_period'] . '-00');
        $title .= ' – ' . ($months[$mo] ?? $mo) . ' ' . $yr;
    }
    $row = [
        'id'             => 'sub-' . $si['local_id'],
        'invoice_number' => $si['invoice_number'],
        'amount'         => (float) $si['amount'],
        'status'         => $localStatus,
        'display_status' => $localStatus === 'paid' ? 'paid' : 'open',
        'created_at'     => $si['created_at'],
        'due_date'       => $si['due_date'] ?? '',
        'project_title'  => $title,
        'is_subscription'=> true,
        'license_key'    => $si['license_key'],
        'receipt_link'   => habenPdfLink('invoice', $si['haben_invoice_id'] ?? null),
    ];
    if ($passesFilter($row)) {
        $invoices[] = $row;
    }
}

// ── Altbestand aus Lexware Office: nur noch die lokalen Daten, ohne PDF ──────
$legacyRows = array_merge(
    $safeFetchAll("SELECT id, project_title AS title, total_amount AS amount, status, payment_status, updated_at AS created_at
                   FROM orders WHERE user_id = ? AND lexware_invoice_id IS NOT NULL AND haben_invoice_id IS NULL", [$uid]),
    $safeFetchAll("SELECT id, COALESCE(title, 'Rechnung') AS title, total_amount AS amount, status, status AS payment_status, created_at,
                          lexware_voucher_number AS number
                   FROM manual_invoices WHERE (user_id = ? OR customer_email = ?) AND lexware_invoice_id IS NOT NULL AND haben_invoice_id IS NULL",
                  [$uid, $currentUserEmail])
);
foreach ($legacyRows as $legacy) {
    $paid = $legacy['status'] === 'paid' || $legacy['payment_status'] === 'paid';
    $row = [
        'id'             => 'legacy-' . $legacy['id'],
        'invoice_number' => $legacy['number'] ?? ('#' . $legacy['id']),
        'amount'         => (float) $legacy['amount'],
        'status'         => $paid ? 'paid' : ($legacy['status'] === 'cancelled' ? 'cancelled' : 'pending'),
        'display_status' => $paid ? 'paid' : 'open',
        'created_at'     => $legacy['created_at'],
        'due_date'       => '',
        'project_title'  => $legacy['title'] ?: 'Rechnung',
        'is_legacy'      => true,
        'receipt_link'   => null,
    ];
    if ($passesFilter($row)) {
        $invoices[] = $row;
    }
}

// Sort by date descending
usort($invoices, function($a, $b) {
    return strtotime($b['created_at']) - strtotime($a['created_at']);
});

// Calculate statistics
$totalInvoices = count($invoices);
$paidInvoices = count(array_filter($invoices, fn($inv) => $inv['status'] === 'paid'));
$pendingInvoices = count(array_filter($invoices, fn($inv) => $inv['status'] === 'pending'));
$overdueInvoices = count(array_filter($invoices, fn($inv) => $inv['display_status'] === 'overdue'));
$totalAmount = array_sum(array_column($invoices, 'amount'));

ob_start();
?>

<div class="min-h-screen bg-gray-50 py-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <!-- Header -->
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-900"><?php echo t('invoices.title'); ?></h1>
            <p class="text-gray-600 mt-2"><?php echo t('invoices.subtitle'); ?></p>
            <?php if (defined('STRIPE_SECRET_KEY') && STRIPE_SECRET_KEY !== ''): ?>
            <a href="/api/stripe-portal.php" class="inline-flex items-center mt-3 text-sm text-primary-600 hover:text-primary-700">
                <i class="fas fa-credit-card mr-2"></i><?php echo t('invoices.manage_payment_methods'); ?>
            </a>
            <?php if (($_GET['portal'] ?? '') === 'error'): ?>
            <p class="text-sm text-red-600 mt-1"><?php echo t('invoices.portal_error'); ?></p>
            <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- Back to Dashboard -->
        <div class="mb-6">
            <a href="/dashboard" class="text-primary-600 hover:text-primary-700 flex items-center">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                <?php echo t('invoices.back_to_dashboard'); ?>
            </a>
        </div>

        <!-- Statistics Cards -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
            <div class="bg-white overflow-hidden shadow rounded-lg">
                <div class="p-5">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <svg class="h-6 w-6 text-blue-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                        </div>
                        <div class="ml-5 w-0 flex-1">
                            <dl>
                                <dt class="text-sm font-medium text-gray-500 truncate"><?php echo t('invoices.stats_total'); ?></dt>
                                <dd class="text-lg font-medium text-gray-900"><?php echo $totalInvoices; ?></dd>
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
                                <dt class="text-sm font-medium text-gray-500 truncate"><?php echo t('invoices.stats_paid'); ?></dt>
                                <dd class="text-lg font-medium text-gray-900"><?php echo $paidInvoices; ?></dd>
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
                                <dt class="text-sm font-medium text-gray-500 truncate"><?php echo t('invoices.stats_pending'); ?></dt>
                                <dd class="text-lg font-medium text-gray-900"><?php echo $pendingInvoices; ?></dd>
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
                                <dt class="text-sm font-medium text-gray-500 truncate"><?php echo t('invoices.stats_total_amount'); ?></dt>
                                <dd class="text-lg font-medium text-gray-900"><?php echo formatPrice($totalAmount); ?></dd>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($accountingError): ?>
        <div class="mb-6 rounded-md bg-yellow-50 p-4">
            <div class="text-sm text-yellow-800"><?php echo htmlspecialchars($accountingError); ?></div>
        </div>
        <?php endif; ?>

        <!-- Filters and Search -->
        <div class="bg-white shadow rounded-lg p-6 mb-8">
            <form method="GET" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label for="search" class="block text-sm font-medium text-gray-700"><?php echo t('invoices.search'); ?></label>
                    <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search); ?>"
                           placeholder="<?php echo t('invoices.search_placeholder'); ?>"
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500">
                </div>

                <div>
                    <label for="status" class="block text-sm font-medium text-gray-700"><?php echo t('invoices.status'); ?></label>
                    <select id="status" name="status" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500">
                        <option value=""><?php echo t('invoices.all_status'); ?></option>
                        <option value="pending" <?php echo $statusFilter === 'pending' ? 'selected' : ''; ?>><?php echo t('invoices.status_pending'); ?></option>
                        <option value="paid" <?php echo $statusFilter === 'paid' ? 'selected' : ''; ?>><?php echo t('invoices.status_paid'); ?></option>
                        <option value="overdue" <?php echo $statusFilter === 'overdue' ? 'selected' : ''; ?>><?php echo t('invoices.status_overdue'); ?></option>
                        <option value="cancelled" <?php echo $statusFilter === 'cancelled' ? 'selected' : ''; ?>><?php echo t('invoices.status_cancelled'); ?></option>
                    </select>
                </div>

                <div class="flex items-end space-x-2">
                    <button type="submit" class="bg-primary-600 text-white px-4 py-2 rounded-md hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500">
                        <?php echo t('invoices.filter'); ?>
                    </button>
                    <a href="/invoices" class="bg-gray-300 text-gray-700 px-4 py-2 rounded-md hover:bg-gray-400 focus:outline-none focus:ring-2 focus:ring-gray-500">
                        <?php echo t('invoices.reset'); ?>
                    </a>
                </div>
            </form>
        </div>

        <!-- Invoices Table -->
        <?php if (empty($invoices)): ?>
            <div class="bg-white rounded-lg shadow p-6 text-center">
                <div class="text-gray-500 mb-4">
                    <svg class="mx-auto h-16 w-16" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                </div>
                <h3 class="text-lg font-medium text-gray-900 mb-2"><?php echo t('invoices.no_invoices'); ?></h3>
                <p class="text-gray-500 mb-4"><?php echo t('invoices.no_invoices_desc'); ?></p>
                <a href="/services" class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md text-white bg-primary-600 hover:bg-primary-700">
                    <?php echo t('invoices.new_order'); ?>
                </a>
            </div>
        <?php else: ?>
            <div class="bg-white shadow overflow-hidden sm:rounded-md">
                <ul class="divide-y divide-gray-200">
                    <?php foreach ($invoices as $invoice): ?>
                        <?php
                        $displayStatus = $invoice['display_status'] ?? $invoice['status'];
                        $statusColors = [
                            'pending' => 'bg-yellow-100 text-yellow-800',
                            'paid' => 'bg-green-100 text-green-800',
                            'cancelled' => 'bg-gray-100 text-gray-800'
                        ];
                        // Overdue gets special treatment
                        if ($displayStatus === 'overdue') {
                            $statusClass = 'bg-red-100 text-red-800';
                            $statusText = t('invoices.status_overdue');
                        } else {
                            $statusClass = $statusColors[$invoice['status']] ?? 'bg-gray-100 text-gray-800';
                            $statusText = match($invoice['status']) {
                                'pending' => t('invoices.status_pending'),
                                'paid' => t('invoices.status_paid'),
                                'cancelled' => t('invoices.status_cancelled'),
                                default => ucfirst($invoice['status'])
                            };
                        }
                        ?>
                        <li class="px-6 py-4">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="flex-shrink-0">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                            <?php echo $statusText; ?>
                                        </span>
                                    </div>
                                    <div class="ml-4">
                                        <div class="text-sm font-medium text-gray-900">
                                            <?php echo t('invoices.invoice'); ?> <?php echo htmlspecialchars($invoice['invoice_number']); ?>
                                        </div>
                                        <div class="text-sm text-gray-500 flex items-center gap-2">
                                            <?php echo htmlspecialchars($invoice['project_title']); ?>
                                            <?php if (!empty($invoice['is_hostdesk'])): ?>
                                                <span class="text-xs bg-sky-100 text-sky-700 px-1.5 py-0.5 rounded font-medium">HostDesk</span>
                                            <?php endif; ?>
                                            <?php if (!empty($invoice['is_subscription'])): ?>
                                                <span class="text-xs bg-purple-100 text-purple-700 px-1.5 py-0.5 rounded font-medium">Lizenz-Abo</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ((!empty($invoice['is_hostdesk']) || !empty($invoice['is_subscription'])) && !empty($invoice['license_key'])): ?>
                                        <div class="text-xs text-gray-500 mt-0.5 font-mono bg-gray-50 border border-gray-200 rounded px-2 py-0.5 inline-block">
                                            🔑 <?php echo htmlspecialchars($invoice['license_key']); ?>
                                        </div>
                                        <?php endif; ?>
                                        <div class="text-sm text-gray-500">
                                            <?php echo t('invoices.created'); ?> <?php echo date('d.m.Y', strtotime($invoice['created_at'])); ?>
                                            <?php if (!empty($invoice['due_date'])): ?>
                                                • <?php echo t('invoices.due'); ?> <?php echo date('d.m.Y', strtotime($invoice['due_date'])); ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="flex items-center space-x-4">
                                    <div class="text-right">
                                        <div class="text-sm font-medium text-gray-900">
                                            <?php echo formatPrice($invoice['amount']); ?>
                                        </div>
                                        <?php if ($invoice['status'] === 'pending'): ?>
                                            <div class="text-xs text-yellow-600"><?php echo t('invoices.status_pending'); ?></div>
                                        <?php elseif ($invoice['status'] === 'paid'): ?>
                                            <div class="text-xs text-green-500"><?php echo t('invoices.status_paid'); ?></div>
                                        <?php elseif ($displayStatus === 'overdue'): ?>
                                            <div class="text-xs text-red-600 font-semibold"><?php echo t('invoices.overdue_warning'); ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex space-x-2">
                                        <?php
                                        // PDF nur für Rechnungen aus Haben; der Lexware-Altbestand hat keins mehr
                                        $pdfViewUrl = $invoice['receipt_link'] ?? null;
                                        ?>
                                        <?php if (!empty($invoice['is_legacy'])): ?>
                                        <span class="inline-flex items-center px-3 py-1 border border-gray-200 text-xs rounded text-gray-400 bg-gray-50" title="Rechnung aus Lexware Office (Altbestand); PDF auf Anfrage">Altbestand</span>
                                        <?php elseif (!$pdfViewUrl): ?>
                                        <span class="inline-flex items-center px-3 py-1 border border-gray-200 text-xs rounded text-gray-400 bg-gray-50 cursor-not-allowed" title="Rechnung wird nach Verarbeitung verfügbar">PDF folgt</span>
                                        <?php else: ?>
                                        <a href="<?php echo htmlspecialchars($pdfViewUrl); ?>"
                                           class="inline-flex items-center px-3 py-1 border border-gray-300 text-xs font-medium rounded text-gray-700 bg-white hover:bg-gray-50"
                                           target="_blank">
                                            <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                            </svg>
                                            <?php echo t('invoices.view_pdf'); ?>
                                        </a>
                                        <?php endif; /* end !$isHostdeskNoPdf */ ?>
                                        <?php if (empty($invoice['is_haben'])): ?>
                                            <?php /* Online bezahlen nur für offene Rechnungen aus Haben; Abos laufen über Mandat */ ?>
                                        <?php elseif ($invoice['status'] === 'pending' || $displayStatus === 'overdue'): ?>
                                        <a href="/checkout?invoice=<?php echo urlencode($invoice['id']); ?>"
                                           class="inline-flex items-center px-3 py-1 border border-transparent text-xs font-medium rounded text-white bg-green-600 hover:bg-green-700">
                                            <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                                            </svg>
                                            <?php echo t('invoices.pay_now'); ?>
                                        </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';
?>
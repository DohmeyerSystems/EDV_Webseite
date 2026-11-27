<?php
if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

require_once __DIR__ . '/../../includes/LexwareService.php';

$pageTitle = t('invoices.page_title');
$pageDescription = t('invoices.page_description');

// Handle filters
$statusFilter = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';

$db = getDB();
$invoices = [];
$lexwareError = null;

// Get user's Lexware contact ID and email
$user = $db->fetch("SELECT lexware_contact_id, email FROM users WHERE id = ?", [$_SESSION['user_id']]);
$lexwareContactId = $user['lexware_contact_id'] ?? null;
$currentUserEmail = $user['email'] ?? null;

// Load stored receipt links and payment status from orders table (indexed by lexware_invoice_id)
$storedReceiptLinks = [];
$localPaymentStatus = [];
$ordersWithLinks = $db->fetchAll(
    "SELECT lexware_invoice_id, receipt_link, status, payment_status, mollie_payment_id FROM orders WHERE user_id = ? AND lexware_invoice_id IS NOT NULL",
    [$_SESSION['user_id']]
);
foreach ($ordersWithLinks as $orderLink) {
    $lexId = $orderLink['lexware_invoice_id'];
    if (!empty($orderLink['receipt_link'])) {
        $storedReceiptLinks[$lexId] = $orderLink['receipt_link'];
    }
    // Store local payment status to override Lexware status if paid locally
    $localPaymentStatus[$lexId] = [
        'status' => $orderLink['status'],
        'payment_status' => $orderLink['payment_status'],
        'mollie_payment_id' => $orderLink['mollie_payment_id']
    ];
}

// Load pdf_url from manual_invoices (admin-created invoices assigned to this user)
// Falls back to email match for legacy rows where user_id was stored as NULL
$manualInvoicePdfUrls = [];
if ($currentUserEmail) {
    $manualInvoiceRows = $db->fetchAll(
        "SELECT lexware_invoice_id, pdf_url FROM manual_invoices
         WHERE (user_id = ? OR customer_email = ?)
           AND lexware_invoice_id IS NOT NULL AND pdf_url IS NOT NULL",
        [$_SESSION['user_id'], $currentUserEmail]
    );
    foreach ($manualInvoiceRows as $mi) {
        $manualInvoicePdfUrls[$mi['lexware_invoice_id']] = $mi['pdf_url'];
    }
}

// Also load receipt links from Discord Bot payments
$discordBotPayments = $db->fetchAll(
    "SELECT dbp.lexware_invoice_id, dbp.receipt_link, dbp.status, dbp.mollie_payment_id
     FROM discord_bot_payments dbp
     JOIN discord_bot_subscriptions dbsub ON dbp.subscription_id = dbsub.id
     WHERE dbsub.user_id = ? AND dbp.lexware_invoice_id IS NOT NULL",
    [$_SESSION['user_id']]
);
foreach ($discordBotPayments as $dbPayment) {
    $lexId = $dbPayment['lexware_invoice_id'];
    if (!empty($dbPayment['receipt_link'])) {
        $storedReceiptLinks[$lexId] = $dbPayment['receipt_link'];
    }
    // Store payment status - Discord bot payments use 'paid' status directly
    $localPaymentStatus[$lexId] = [
        'status' => $dbPayment['status'],
        'payment_status' => $dbPayment['status'],
        'mollie_payment_id' => $dbPayment['mollie_payment_id']
    ];
}

// Pre-load HostDesk Lexware invoice IDs to avoid duplicates in Lexware block
$hdLexwareIds = [];
try {
    $userEmail = $db->fetch("SELECT email FROM users WHERE id = ?", [$_SESSION['user_id']])['email'] ?? null;
    if ($userEmail) {
        $hdIdRows = $db->fetchAll("
            SELECT hp.lexware_invoice_id
            FROM hostdesk_payments hp
            JOIN hostdesk_subscriptions hs ON hs.id = hp.subscription_id
            WHERE (hs.user_id = ? OR hs.email = ?) AND hp.lexware_invoice_id IS NOT NULL
        ", [$_SESSION['user_id'], $userEmail]);
        $hdLexwareIds = array_column($hdIdRows, 'lexware_invoice_id');
    }
} catch (\Exception $e) { /* ignore */ }

// Fetch invoices from Lexware if contact ID exists
if ($lexwareContactId && defined('LEXWARE_API_KEY') && !empty(LEXWARE_API_KEY)) {
    try {
        $lexwareService = new LexwareService();
        $result = $lexwareService->getContactInvoices($lexwareContactId);

        // Debug logging
        error_log("Lexware invoice fetch for contact $lexwareContactId: " . json_encode($result));

        if ($result['success'] && !empty($result['invoices'])) {
            foreach ($result['invoices'] as $lexwareInvoice) {
                $lexwareId = $lexwareInvoice['id'];

                // Skip invoices already shown via HostDesk payments block
                if (in_array($lexwareId, $hdLexwareIds)) continue;

                // Map Lexware status to local status
                $voucherStatus = $lexwareInvoice['voucherStatus'] ?? 'draft';
                $localStatus = match($voucherStatus) {
                    'open', 'overdue' => 'pending',
                    'paid', 'paidoff' => 'paid',
                    'voided' => 'cancelled',
                    default => 'pending'
                };

                // IMPORTANT: Override with local database status if paid locally (Mollie payment confirmed)
                // This ensures the UI shows "Bezahlt" even if Lexware hasn't been updated yet
                if (isset($localPaymentStatus[$lexwareId])) {
                    $dbStatus = $localPaymentStatus[$lexwareId]['status'];
                    $dbPaymentStatus = $localPaymentStatus[$lexwareId]['payment_status'];
                    if ($dbStatus === 'paid' || $dbPaymentStatus === 'paid') {
                        $localStatus = 'paid';
                        $voucherStatus = 'paid'; // Also update voucherStatus for display consistency
                    }
                }

                // Apply status filter
                if (!empty($statusFilter)) {
                    if ($statusFilter === 'pending' && $localStatus !== 'pending') continue;
                    if ($statusFilter === 'paid' && $localStatus !== 'paid') continue;
                    if ($statusFilter === 'overdue' && $voucherStatus !== 'overdue') continue;
                    if ($statusFilter === 'cancelled' && $localStatus !== 'cancelled') continue;
                }

                // Calculate total from line items
                $totalAmount = 0;
                if (!empty($lexwareInvoice['totalGrossAmount'])) {
                    $totalAmount = floatval($lexwareInvoice['totalGrossAmount']);
                } elseif (!empty($lexwareInvoice['totalAmount'])) {
                    $totalAmount = floatval($lexwareInvoice['totalAmount']);
                }

                // Build invoice object
                $invoice = [
                    'id' => $lexwareId,
                    'invoice_number' => $lexwareInvoice['voucherNumber'] ?? '',
                    'amount' => $totalAmount,
                    'status' => $localStatus,
                    'lexware_status' => $voucherStatus,
                    'created_at' => $lexwareInvoice['voucherDate'] ?? $lexwareInvoice['createdDate'] ?? '',
                    'due_date' => $lexwareInvoice['dueDate'] ?? '',
                    'project_title' => $lexwareInvoice['title'] ?? 'Rechnung',
                    'is_lexware' => true,
                    // Manual invoices: prefer the pdf_url stored in manual_invoices
                    'receipt_link' => $manualInvoicePdfUrls[$lexwareId]
                        ?? $storedReceiptLinks[$lexwareId]
                        ?? null
                ];

                // Apply search filter
                if (!empty($search)) {
                    $searchLower = strtolower($search);
                    $matchesSearch = str_contains(strtolower($invoice['invoice_number']), $searchLower)
                        || str_contains(strtolower($invoice['project_title']), $searchLower);
                    if (!$matchesSearch) continue;
                }

                $invoices[] = $invoice;
            }
        }
        // If no invoices returned but request was successful, that's okay
        if ($result['success'] && empty($result['invoices'])) {
            error_log("Lexware: No invoices found for contact $lexwareContactId");
        }

        // If request failed, show error
        if (!$result['success']) {
            $lexwareError = t('invoices.error_loading') . ' ' . ($result['error'] ?? t('invoices.error_unknown'));
            error_log('Lexware invoice error: ' . ($result['error'] ?? 'Unknown'));
        }
    } catch (Exception $e) {
        error_log('Lexware invoice fetch error: ' . $e->getMessage());
        $lexwareError = t('invoices.error_lexware') . ' ' . $e->getMessage();
    }
} else {
    if (!$lexwareContactId) {
        $lexwareError = t('invoices.error_no_contact');
    } else {
        $lexwareError = t('invoices.error_api_not_configured');
    }
}

// ── Load HostDesk subscription payments for this user ────────────────────────
try {
    if ($userEmail) {
        $hdPayments = $db->fetchAll("
            SELECT hp.id, hp.mollie_payment_id, hp.amount, hp.status,
                   hp.lexware_invoice_id, hp.lexware_voucher_number, hp.pdf_url, hp.paid_at, hp.created_at,
                   hs.domain, hs.license_key
            FROM hostdesk_payments hp
            JOIN hostdesk_subscriptions hs ON hs.id = hp.subscription_id
            WHERE hs.user_id = ? OR hs.email = ?
            ORDER BY hp.created_at DESC
        ", [$_SESSION['user_id'], $userEmail]);

        foreach ($hdPayments as $hdp) {
            $localStatus = match($hdp['status']) {
                'paid'      => 'paid',
                'failed',
                'cancelled' => 'cancelled',
                default     => 'pending',
            };

            if (!empty($statusFilter)) {
                if ($statusFilter === 'pending' && $localStatus !== 'pending') continue;
                if ($statusFilter === 'paid'    && $localStatus !== 'paid')    continue;
            }

            $title = 'HostDesk Lizenz – ' . $hdp['domain'];
            if (!empty($search) && stripos($title, $search) === false
                && stripos((string)$hdp['lexware_voucher_number'], $search) === false) {
                continue;
            }

            $invoices[] = [
                'id'                => 'hd-' . $hdp['id'],
                'invoice_number'    => $hdp['lexware_voucher_number'] ?: ('HD-' . str_pad($hdp['id'], 5, '0', STR_PAD_LEFT)),
                'amount'            => (float)$hdp['amount'],
                'status'            => $localStatus,
                'lexware_status'    => $localStatus === 'paid' ? 'paid' : 'open',
                'created_at'        => $hdp['paid_at'] ?: $hdp['created_at'],
                'due_date'          => '',
                'project_title'     => $title,
                'is_hostdesk'       => true,
                'license_key'       => $hdp['license_key'],
                'lexware_invoice_id'=> $hdp['lexware_invoice_id'] ?? null,
                'receipt_link'      => $hdp['pdf_url'] ?? null,
            ];
        }
    }
} catch (\Exception $e) {
    error_log('HostDesk invoice load error: ' . $e->getMessage());
}

// ── Load subscription invoices (license-based) from local invoices table ─────
// Covers two scenarios:
//   1. User has no lexware_contact_id → invoices never appear via Lexware API fetch.
//   2. Lexware was temporarily unavailable → cron created a local-only fallback invoice.
// Invoices that ARE already visible via the Lexware contact fetch are skipped to
// avoid duplicates (matched by lexware_invoice_id).
$shownLexwareIds = [];
foreach ($invoices as $inv) {
    // Lexware-fetched invoices use the Lexware UUID as 'id'
    if (!empty($inv['is_lexware']) && !empty($inv['id']))           $shownLexwareIds[] = $inv['id'];
    if (!empty($inv['lexware_invoice_id']))                          $shownLexwareIds[] = $inv['lexware_invoice_id'];
}

try {
    $subInvoices = $db->fetchAll("
        SELECT i.id          AS local_id,
               i.invoice_number,
               i.amount,
               i.status,
               i.billing_period,
               i.due_date,
               i.created_at,
               i.lexware_invoice_id,
               lp.name       AS product_name,
               l.license_key
        FROM   invoices i
        JOIN   licenses l   ON l.id  = i.license_id
        JOIN   license_products lp ON lp.id = l.product_id
        WHERE  l.user_id = ?
          AND  i.license_id IS NOT NULL
        ORDER  BY i.created_at DESC
    ", [$_SESSION['user_id']]);

    foreach ($subInvoices as $si) {
        // Skip if already shown via Lexware contact fetch
        if (!empty($si['lexware_invoice_id']) && in_array($si['lexware_invoice_id'], $shownLexwareIds, true)) {
            continue;
        }

        $localStatus = match($si['status']) {
            'paid'      => 'paid',
            'cancelled' => 'cancelled',
            default     => 'pending',
        };

        if (!empty($statusFilter)) {
            if ($statusFilter === 'pending' && $localStatus !== 'pending') continue;
            if ($statusFilter === 'paid'    && $localStatus !== 'paid')    continue;
        }

        $title = $si['product_name'];
        if (!empty($si['billing_period'])) {
            // Convert YYYY-MM to German month label for display
            $months = ['01'=>'Jan','02'=>'Feb','03'=>'Mär','04'=>'Apr','05'=>'Mai','06'=>'Jun',
                       '07'=>'Jul','08'=>'Aug','09'=>'Sep','10'=>'Okt','11'=>'Nov','12'=>'Dez'];
            [$yr, $mo] = explode('-', $si['billing_period'] . '-00');
            $title .= ' – ' . ($months[$mo] ?? $mo) . ' ' . $yr;
        }

        if (!empty($search)) {
            $s = strtolower($search);
            if (!str_contains(strtolower($title), $s) && !str_contains(strtolower($si['invoice_number']), $s)) {
                continue;
            }
        }

        // PDF available only when Lexware invoice ID is stored
        $pdfUrl = !empty($si['lexware_invoice_id'])
            ? '/api/lexware-invoice-pdf.php?id=' . urlencode($si['lexware_invoice_id'])
            : null;

        $invoices[] = [
            'id'                 => $si['lexware_invoice_id'] ?? ('sub-' . $si['local_id']),
            'invoice_number'     => $si['invoice_number'],
            'amount'             => (float)$si['amount'],
            'status'             => $localStatus,
            'lexware_status'     => $localStatus === 'paid' ? 'paid' : 'open',
            'created_at'         => $si['created_at'],
            'due_date'           => $si['due_date'] ?? '',
            'project_title'      => $title,
            'is_subscription'    => true,
            'license_key'        => $si['license_key'],
            'lexware_invoice_id' => $si['lexware_invoice_id'],
            'receipt_link'       => $pdfUrl,
        ];
    }
} catch (\Exception $e) {
    error_log('Subscription invoice load error: ' . $e->getMessage());
}

// Sort by date descending
usort($invoices, function($a, $b) {
    return strtotime($b['created_at']) - strtotime($a['created_at']);
});

// Calculate statistics
$totalInvoices = count($invoices);
$paidInvoices = count(array_filter($invoices, fn($inv) => $inv['status'] === 'paid'));
$pendingInvoices = count(array_filter($invoices, fn($inv) => $inv['status'] === 'pending'));
$overdueInvoices = count(array_filter($invoices, fn($inv) => $inv['lexware_status'] === 'overdue'));
$totalAmount = array_sum(array_column($invoices, 'amount'));

ob_start();
?>

<div class="min-h-screen bg-gray-50 py-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <!-- Header -->
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-900"><?php echo t('invoices.title'); ?></h1>
            <p class="text-gray-600 mt-2"><?php echo t('invoices.subtitle'); ?></p>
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

        <?php if ($lexwareError): ?>
        <div class="mb-6 rounded-md bg-yellow-50 p-4">
            <div class="text-sm text-yellow-800"><?php echo htmlspecialchars($lexwareError); ?></div>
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
                        $lexwareStatus = $invoice['lexware_status'] ?? $invoice['status'];
                        $statusColors = [
                            'pending' => 'bg-yellow-100 text-yellow-800',
                            'paid' => 'bg-green-100 text-green-800',
                            'cancelled' => 'bg-gray-100 text-gray-800'
                        ];
                        // Overdue gets special treatment
                        if ($lexwareStatus === 'overdue') {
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
                                        <?php elseif ($lexwareStatus === 'overdue'): ?>
                                            <div class="text-xs text-red-600 font-semibold"><?php echo t('invoices.overdue_warning'); ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex space-x-2">
                                        <?php
                                        // No PDF available yet for entries without a linked Lexware invoice
                                        $noPdf = (
                                            (!empty($invoice['is_hostdesk'])     && empty($invoice['receipt_link']) && empty($invoice['lexware_invoice_id'])) ||
                                            (!empty($invoice['is_subscription']) && empty($invoice['receipt_link']))
                                        );
                                        $lexPdfId   = !empty($invoice['lexware_invoice_id']) ? $invoice['lexware_invoice_id'] : $invoice['id'];
                                        $pdfViewUrl = !empty($invoice['receipt_link'])
                                            ? $invoice['receipt_link']
                                            : '/api/lexware-invoice-pdf.php?id=' . urlencode($lexPdfId);
                                        ?>
                                        <?php if ($noPdf): ?>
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
                                        <?php if (!empty($invoice['is_hostdesk']) || !empty($invoice['is_subscription'])): ?>
                                            <?php /* Recurring invoices: no manual checkout – billed via mandate / subscription */ ?>
                                        <?php elseif ($invoice['status'] === 'pending' || $lexwareStatus === 'overdue'): ?>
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
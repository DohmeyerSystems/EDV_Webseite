<?php
requireAuth();
requireRole('admin');

$pageTitle = 'Rechnungsverwaltung - Dohmeyer Systems';
$pageDescription = 'Verwaltung aller Rechnungen';

$db  = getDB();
$pdo = $db->getConnection();

// ── Auto-migrate manual_invoices table ───────────────────────────────────────
$pdo->exec("CREATE TABLE IF NOT EXISTS `manual_invoices` (
    `id`                     INT AUTO_INCREMENT PRIMARY KEY,
    `user_id`                INT NULL,
    `customer_name`          VARCHAR(255) NOT NULL,
    `customer_email`         VARCHAR(255) NOT NULL,
    `customer_company`       VARCHAR(255) NULL,
    `street`                 VARCHAR(255) NULL,
    `zip`                    VARCHAR(20)  NULL,
    `city`                   VARCHAR(100) NULL,
    `country`                VARCHAR(5)   DEFAULT 'DE',
    `title`                  VARCHAR(25)  NULL,
    `items`                  JSON         NOT NULL,
    `total_amount`           DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `payment_term_days`      INT          NOT NULL DEFAULT 14,
    `introduction`           TEXT         NULL,
    `remark`                 TEXT         NULL,
    `lexware_invoice_id`     VARCHAR(255) NULL,
    `lexware_voucher_number` VARCHAR(255) NULL,
    `pdf_url`                TEXT         NULL,
    `status`                 ENUM('draft','open','paid','cancelled') DEFAULT 'open',
    `created_at`             TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Add pdf_url column to existing installations
$pdo->exec("ALTER TABLE `manual_invoices` ADD COLUMN IF NOT EXISTS `pdf_url` TEXT NULL AFTER `lexware_voucher_number`");

// Ensure user_id is VARCHAR so string IDs (USER_xxxx) are stored correctly
$pdo->exec("ALTER TABLE `manual_invoices` MODIFY COLUMN `user_id` VARCHAR(50) NULL");

// Back-fill user_id for rows that were stored with NULL (old bug: (int) cast on string IDs)
$pdo->exec("
    UPDATE manual_invoices mi
    JOIN users u ON u.email = mi.customer_email
    SET mi.user_id = u.id
    WHERE (mi.user_id IS NULL OR mi.user_id = '' OR mi.user_id = '0')
      AND mi.customer_email IS NOT NULL
      AND mi.customer_email != ''
");

// ── Handle manual invoice creation ───────────────────────────────────────────
$miSuccess = '';
$miError   = '';

// ── Handle manual invoice status update ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_mi_status') {
    $miId      = (int)($_POST['mi_id'] ?? 0);
    $newStatus = $_POST['new_status'] ?? '';
    if ($miId > 0 && in_array($newStatus, ['open', 'paid', 'draft', 'cancelled'])) {
        $pdo->prepare("UPDATE manual_invoices SET status = ? WHERE id = ?")
            ->execute([$newStatus, $miId]);
        $miSuccess = 'Status aktualisiert.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_manual_invoice') {
    require_once __DIR__ . '/../../includes/LexwareService.php';

    $userId      = trim($_POST['mi_user_id'] ?? '');
    $custName    = trim($_POST['mi_name']    ?? '');
    $custEmail   = trim($_POST['mi_email']   ?? '');
    $custCompany = trim($_POST['mi_company'] ?? '');
    $street      = trim($_POST['mi_street']  ?? '');
    $zip         = trim($_POST['mi_zip']     ?? '');
    $city        = trim($_POST['mi_city']    ?? '');
    $country     = trim($_POST['mi_country'] ?? 'DE') ?: 'DE';
    $title       = mb_substr(trim($_POST['mi_title'] ?? ''), 0, 25);
    $payDays     = max(0, (int)($_POST['mi_payment_days'] ?? 14));
    $intro       = trim($_POST['mi_introduction'] ?? '');
    $remark      = trim($_POST['mi_remark']       ?? '');

    // Line items: arrays from form
    $itemNames   = $_POST['item_name']   ?? [];
    $itemDescs   = $_POST['item_desc']   ?? [];
    $itemAmounts = $_POST['item_amount'] ?? [];
    $itemQtys    = $_POST['item_qty']    ?? [];

    $items = [];
    $total = 0.0;
    foreach ($itemNames as $k => $name) {
        $name   = trim($name);
        $amount = floatval(str_replace(',', '.', $itemAmounts[$k] ?? '0'));
        $qty    = max(1, (int)($itemQtys[$k] ?? 1));
        if ($name === '' || $amount <= 0) continue;
        $items[] = [
            'name'        => $name,
            'description' => trim($itemDescs[$k] ?? ''),
            'price'       => $amount,
            'quantity'    => $qty,
            'unit'        => 'Stück',
        ];
        $total += $amount * $qty;
    }

    if (empty($custName) || empty($custEmail)) {
        $miError = 'Name und E-Mail sind Pflichtfelder.';
    } elseif (empty($items)) {
        $miError = 'Mindestens eine Rechnungsposition erforderlich.';
    } else {
        // ── Pull user data when a known user is selected ──────────────────
        $lexContactId = null;
        if (!empty($userId)) {
            $uStmt = $pdo->prepare("SELECT u.*, b.street, b.zip, b.city, b.country
                FROM users u LEFT JOIN user_billing_addresses b ON b.user_id = u.id
                WHERE u.id = ? LIMIT 1");
            $uStmt->execute([$userId]);
            $uRow = $uStmt->fetch(PDO::FETCH_ASSOC);
            if ($uRow) {
                $custName     = trim(($uRow['first_name'] ?? '') . ' ' . ($uRow['last_name'] ?? '')) ?: $custName;
                $custEmail    = $uRow['email'];
                $street       = $uRow['street']  ?? $street;
                $zip          = $uRow['zip']     ?? $zip;
                $city         = $uRow['city']    ?? $city;
                $country      = $uRow['country'] ?? $country ?: 'DE';
                $lexContactId = $uRow['lexware_contact_id'] ?? null;
            }
        }

        // ── Resolve Lexware contact (verify → find by email → create) ─────
        $lexware = new LexwareService();

        // Verify existing contact ID is still valid in Lexware
        if ($lexContactId) {
            $verify = $lexware->getContact($lexContactId);
            if (!$verify['success']) {
                $lexContactId = null; // stale / deleted in Lexware
            }
        }

        // If still no valid contact, find or create via email
        if (!$lexContactId && !empty($custEmail)) {
            $nameParts2 = explode(' ', $custName, 2);
            $contactResult = $lexware->findOrCreateContact([
                'first_name' => $nameParts2[0],
                'last_name'  => $nameParts2[1] ?? '',
                'email'      => $custEmail,
                'company'    => $custCompany,
                'street'     => $street,
                'zip'        => $zip,
                'city'       => $city,
                'country'    => $country ?: 'DE',
            ]);
            if ($contactResult['success']) {
                $lexContactId = $contactResult['contact_id'];
                // Persist the contact ID to the user record so we don't re-create next time
                if (!empty($userId)) {
                    $pdo->prepare("UPDATE users SET lexware_contact_id = ? WHERE id = ?")
                        ->execute([$lexContactId, $userId]);
                }
            }
        }

        // ── Build and send invoice to Lexware ─────────────────────────────
        $nameParts = explode(' ', $custName, 2);

        $invoiceData = [
            'date'              => date('Y-m-d'),
            'first_name'        => $nameParts[0],
            'last_name'         => $nameParts[1] ?? '',
            'company'           => $custCompany,
            'email'             => $custEmail,
            'street'            => $street,
            'zip'               => $zip,
            'city'              => $city,
            'country'           => $country ?: 'DE',
            'items'             => $items,
            'payment_term_days' => $payDays,
        ];
        if (!empty($title))       $invoiceData['title']         = $title;
        if (!empty($intro))       $invoiceData['introduction']  = $intro;
        if (!empty($remark))      $invoiceData['remark']        = $remark;
        if ($lexContactId)        $invoiceData['contact_id']    = $lexContactId;

        $lexInvoiceId = null;
        $voucherNum   = null;
        $pdfUrl       = null;
        try {
            $lxResult = $lexware->createInvoice($invoiceData, true);

            if ($lxResult['success'] && !empty($lxResult['invoice_id'])) {
                $lexInvoiceId = $lxResult['invoice_id'];
                $voucherNum   = $lxResult['voucher_number'] ?? null;

                // Fetch voucher number if missing from create response
                if (empty($voucherNum)) {
                    $fetch = $lexware->getInvoice($lexInvoiceId);
                    if ($fetch['success']) {
                        $voucherNum = $fetch['data']['voucherNumber'] ?? null;
                    }
                }

                // Trigger PDF generation so document is immediately available
                $lexware->triggerInvoiceDocument($lexInvoiceId);
                $pdfUrl = '/api/lexware-invoice-pdf.php?id=' . urlencode($lexInvoiceId);

                $miSuccess = 'Rechnung ' . htmlspecialchars($voucherNum ?? $lexInvoiceId)
                    . ' erfolgreich erstellt. <a href="' . $pdfUrl . '" target="_blank" class="underline font-semibold">PDF anzeigen</a>';
            } else {
                $miError = 'Lexware-Fehler: ' . ($lxResult['error'] ?? 'Unbekannt');
            }
        } catch (\Exception $e) {
            $miError = 'Fehler: ' . $e->getMessage();
        }

        if ($lexInvoiceId) {
            $pdo->prepare("INSERT INTO manual_invoices
                (user_id, customer_name, customer_email, customer_company, street, zip, city, country,
                 title, items, total_amount, payment_term_days, introduction, remark,
                 lexware_invoice_id, lexware_voucher_number, pdf_url, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'open')")
                ->execute([
                    $userId ?: null, $custName, $custEmail, $custCompany ?: null,
                    $street ?: null, $zip ?: null, $city ?: null, $country,
                    $title ?: null, json_encode($items), $total, $payDays,
                    $intro ?: null, $remark ?: null,
                    $lexInvoiceId, $voucherNum, $pdfUrl,
                ]);
        }
    }
}

// Load manual invoices
$manualInvoices = $pdo->query("
    SELECT mi.*, u.first_name, u.last_name
    FROM manual_invoices mi
    LEFT JOIN users u ON mi.user_id IS NOT NULL AND mi.user_id != '' AND u.id = mi.user_id
    ORDER BY mi.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Users for dropdown
$allUsers = $pdo->query("
    SELECT u.id, u.first_name, u.last_name, u.email,
           b.street, b.zip, b.city, b.country
    FROM users u
    LEFT JOIN user_billing_addresses b ON b.user_id = u.id
    ORDER BY u.first_name, u.last_name
")->fetchAll(PDO::FETCH_ASSOC);

// Filter parameters
$statusFilter = $_GET['status'] ?? '';
$searchQuery = $_GET['search'] ?? '';

// Build query for orders with invoices (lexware_invoice_id is set)
$whereConditions = ["o.lexware_invoice_id IS NOT NULL"];
$params = [];

if ($statusFilter) {
    $whereConditions[] = "o.status = ?";
    $params[] = $statusFilter;
}

if ($searchQuery) {
    $whereConditions[] = "(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR o.project_title LIKE ? OR o.id LIKE ?)";
    $searchParam = "%{$searchQuery}%";
    $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam, $searchParam]);
}

$whereClause = implode(' AND ', $whereConditions);

// Statistics
$stats = [
    'total' => $db->fetch("SELECT COUNT(*) as count FROM orders WHERE lexware_invoice_id IS NOT NULL")['count'] ?? 0,
    'paid' => $db->fetch("SELECT COUNT(*) as count FROM orders WHERE lexware_invoice_id IS NOT NULL AND status = 'paid'")['count'] ?? 0,
    'payment_pending' => $db->fetch("SELECT COUNT(*) as count FROM orders WHERE lexware_invoice_id IS NOT NULL AND status = 'payment_pending'")['count'] ?? 0,
    'total_revenue' => $db->fetch("SELECT SUM(total_amount) as total FROM orders WHERE lexware_invoice_id IS NOT NULL AND status = 'paid'")['total'] ?? 0,
];

// Get all invoices (orders with lexware_invoice_id)
$invoices = $db->fetchAll("
    SELECT o.*,
           u.first_name, u.last_name, u.email,
           ci.company,
           s.name as service_name
    FROM orders o
    LEFT JOIN users u ON o.user_id = u.id
    LEFT JOIN customer_info ci ON o.id = ci.order_id
    LEFT JOIN services s ON o.service_id = s.id
    WHERE {$whereClause}
    ORDER BY o.updated_at DESC
", $params);

ob_start();
?>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <!-- Breadcrumb Navigation -->
    <nav class="mb-6">
        <ol class="flex items-center space-x-2 text-sm text-gray-600">
            <li><a href="/admin" class="hover:text-orange-600">Admin Dashboard</a></li>
            <li><span class="text-gray-400">/</span></li>
            <li class="text-gray-900">Rechnungsverwaltung</li>
        </ol>
    </nav>

    <div class="mb-8 flex items-center justify-between gap-4 flex-wrap">
        <div>
            <h1 class="text-3xl font-bold text-gray-900">Rechnungsverwaltung</h1>
            <p class="text-gray-600">Übersicht aller Rechnungen von allen Kunden</p>
        </div>
        <button onclick="document.getElementById('miModal').classList.remove('hidden')"
                class="bg-orange-500 hover:bg-orange-600 text-white px-5 py-2.5 rounded-lg font-semibold text-sm flex items-center gap-2">
            <i class="fas fa-plus"></i> Manuelle Rechnung erstellen
        </button>
    </div>

    <?php if ($miSuccess): ?>
    <div class="mb-6 bg-green-50 border border-green-200 text-green-800 rounded-lg px-4 py-3 text-sm"><?= $miSuccess ?></div>
    <?php endif; ?>
    <?php if ($miError): ?>
    <div class="mb-6 bg-red-50 border border-red-200 text-red-800 rounded-lg px-4 py-3 text-sm"><?= htmlspecialchars($miError) ?></div>
    <?php endif; ?>

    <!-- Statistiken -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div class="bg-white rounded-xl shadow-lg p-6 border-l-4 border-blue-500">
            <div class="flex items-center">
                <div class="p-3 bg-blue-100 rounded-xl">
                    <i class="fas fa-file-invoice text-blue-600 text-xl"></i>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Gesamt Rechnungen</h3>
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
                    <h3 class="text-sm font-medium text-gray-500">Bezahlt</h3>
                    <p class="text-2xl font-bold text-gray-900"><?= $stats['paid'] ?></p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-lg p-6 border-l-4 border-yellow-500">
            <div class="flex items-center">
                <div class="p-3 bg-yellow-100 rounded-xl">
                    <i class="fas fa-clock text-yellow-600 text-xl"></i>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Ausstehend</h3>
                    <p class="text-2xl font-bold text-gray-900"><?= $stats['payment_pending'] ?></p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-lg p-6 border-l-4 border-purple-500">
            <div class="flex items-center">
                <div class="p-3 bg-purple-100 rounded-xl">
                    <i class="fas fa-euro-sign text-purple-600 text-xl"></i>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Gesamtumsatz</h3>
                    <p class="text-2xl font-bold text-gray-900"><?= number_format($stats['total_revenue'], 2) ?>€</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Manuelle Rechnungen -->
    <?php if (!empty($manualInvoices)): ?>
    <div class="bg-white shadow-xl rounded-xl overflow-hidden mb-8">
        <div class="px-6 py-4 border-b border-gray-200 bg-gradient-to-r from-violet-500 to-violet-600">
            <h2 class="text-lg font-bold text-white"><i class="fas fa-pen mr-2"></i>Manuell erstellte Rechnungen (<?= count($manualInvoices) ?>)</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Rechnung</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Kunde</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Positionen</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Betrag</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Erstellt</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">PDF</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-100">
                <?php foreach ($manualInvoices as $mi):
                    $miItems = json_decode($mi['items'] ?? '[]', true) ?: [];
                    $miStatusMap = ['open'=>['Offen','yellow'],'paid'=>['Bezahlt','green'],'draft'=>['Entwurf','gray'],'cancelled'=>['Storniert','red']];
                    [$miLbl, $miColor] = $miStatusMap[$mi['status']] ?? ['Offen','yellow'];
                ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <?php if ($mi['lexware_voucher_number']): ?>
                                <span class="font-mono font-semibold text-gray-800"><?= htmlspecialchars($mi['lexware_voucher_number']) ?></span>
                            <?php elseif ($mi['lexware_invoice_id']): ?>
                                <span class="text-xs text-gray-400 font-mono"><?= htmlspecialchars(substr($mi['lexware_invoice_id'], 0, 8)) ?>…</span>
                            <?php else: ?>
                                <span class="text-gray-300">–</span>
                            <?php endif; ?>
                            <?php if ($mi['title']): ?>
                                <div class="text-xs text-gray-400"><?= htmlspecialchars($mi['title']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-900"><?= htmlspecialchars($mi['customer_name']) ?></div>
                            <div class="text-xs text-gray-400"><?= htmlspecialchars($mi['customer_email']) ?></div>
                            <?php if ($mi['customer_company']): ?>
                                <div class="text-xs text-gray-400"><?= htmlspecialchars($mi['customer_company']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600">
                            <?php foreach (array_slice($miItems, 0, 2) as $it): ?>
                                <div><?= htmlspecialchars($it['name']) ?> (<?= $it['quantity'] ?> × <?= number_format($it['price'], 2) ?> €)</div>
                            <?php endforeach; ?>
                            <?php if (count($miItems) > 2): ?>
                                <div class="text-gray-400">+<?= count($miItems) - 2 ?> weitere</div>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3 font-semibold text-gray-900"><?= number_format($mi['total_amount'], 2) ?> €</td>
                        <td class="px-4 py-3">
                            <form method="POST" class="flex items-center gap-1">
                                <input type="hidden" name="action" value="update_mi_status">
                                <input type="hidden" name="mi_id" value="<?= $mi['id'] ?>">
                                <select name="new_status"
                                        class="text-xs border border-gray-300 rounded px-1.5 py-1 bg-<?= $miColor ?>-50 text-<?= $miColor ?>-700 focus:ring-1 focus:ring-violet-400">
                                    <option value="open"      <?= $mi['status']==='open'      ? 'selected':'' ?>>Offen</option>
                                    <option value="paid"      <?= $mi['status']==='paid'      ? 'selected':'' ?>>Bezahlt</option>
                                    <option value="draft"     <?= $mi['status']==='draft'     ? 'selected':'' ?>>Entwurf</option>
                                    <option value="cancelled" <?= $mi['status']==='cancelled' ? 'selected':'' ?>>Storniert</option>
                                </select>
                                <button type="submit" class="text-xs px-2 py-1 bg-violet-600 hover:bg-violet-700 text-white rounded-lg" title="Speichern">
                                    <i class="fas fa-check"></i>
                                </button>
                            </form>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-500"><?= date('d.m.Y', strtotime($mi['created_at'])) ?></td>
                        <td class="px-4 py-3">
                            <?php
                            $pdfHref = $mi['pdf_url'] ?: ($mi['lexware_invoice_id'] ? '/api/lexware-invoice-pdf.php?id=' . urlencode($mi['lexware_invoice_id']) : null);
                            ?>
                            <?php if ($pdfHref): ?>
                            <a href="<?= htmlspecialchars($pdfHref) ?>" target="_blank"
                               class="text-xs text-violet-600 hover:underline font-medium">PDF</a>
                            <?php else: ?>
                            <span class="text-gray-300 text-xs">–</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Filter -->
    <div class="bg-white rounded-xl shadow-lg p-6 mb-6">
        <form method="GET" class="flex flex-wrap gap-4 items-end">
            <div class="flex-1 min-w-[200px]">
                <label class="block text-sm font-medium text-gray-700 mb-2">Suche</label>
                <input type="text" name="search" value="<?= htmlspecialchars($searchQuery) ?>"
                       placeholder="Name, E-Mail, Projekt..."
                       class="w-full border-2 border-gray-300 rounded-lg px-4 py-2 focus:border-orange-500 focus:ring-2 focus:ring-orange-200">
            </div>
            <div class="w-48">
                <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                <select name="status" class="w-full border-2 border-gray-300 rounded-lg px-4 py-2 focus:border-orange-500 focus:ring-2 focus:ring-orange-200">
                    <option value="">Alle Status</option>
                    <option value="payment_pending" <?= $statusFilter === 'payment_pending' ? 'selected' : '' ?>>Zahlung ausstehend</option>
                    <option value="paid" <?= $statusFilter === 'paid' ? 'selected' : '' ?>>Bezahlt</option>
                    <option value="processing" <?= $statusFilter === 'processing' ? 'selected' : '' ?>>In Bearbeitung</option>
                    <option value="completed" <?= $statusFilter === 'completed' ? 'selected' : '' ?>>Abgeschlossen</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="px-6 py-2 bg-gradient-to-r from-orange-500 to-orange-600 text-white rounded-lg hover:from-orange-600 hover:to-orange-700 font-semibold">
                    <i class="fas fa-search mr-2"></i>Filtern
                </button>
                <?php if ($searchQuery || $statusFilter): ?>
                    <a href="/admin/invoices" class="px-6 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 font-semibold">
                        <i class="fas fa-times mr-2"></i>Zurücksetzen
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Rechnungsliste -->
    <div class="bg-white shadow-xl rounded-xl overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 bg-gradient-to-r from-orange-500 to-orange-600">
            <h2 class="text-lg font-bold text-white">
                <i class="fas fa-file-invoice mr-2"></i>
                Alle Rechnungen (<?= count($invoices) ?>)
            </h2>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Bestell-ID</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Kunde</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Projekt</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Betrag</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Datum</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Aktionen</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php if (empty($invoices)): ?>
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center text-gray-500">
                                <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                                    <i class="fas fa-file-invoice text-gray-400 text-2xl"></i>
                                </div>
                                <p class="font-medium">Keine Rechnungen gefunden</p>
                                <p class="text-sm text-gray-400 mt-1">
                                    <?php if ($searchQuery || $statusFilter): ?>
                                        Versuchen Sie andere Filterkriterien
                                    <?php else: ?>
                                        Rechnungen werden erstellt, wenn Angebote akzeptiert werden
                                    <?php endif; ?>
                                </p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($invoices as $invoice): ?>
                            <tr class="hover:bg-orange-50 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-bold text-gray-900">#<?= $invoice['id'] ?></div>
                                    <div class="text-xs text-gray-500">Lexware: <?= htmlspecialchars(substr($invoice['lexware_invoice_id'], 0, 8)) ?>...</div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <div class="w-10 h-10 bg-gradient-to-br from-orange-500 to-orange-600 rounded-full flex items-center justify-center text-white font-bold text-sm">
                                            <?= strtoupper(substr($invoice['first_name'] ?? 'U', 0, 1) . substr($invoice['last_name'] ?? 'N', 0, 1)) ?>
                                        </div>
                                        <div class="ml-3">
                                            <div class="text-sm font-medium text-gray-900">
                                                <?php if ($invoice['company']): ?>
                                                    <?= htmlspecialchars($invoice['company']) ?>
                                                <?php else: ?>
                                                    <?= htmlspecialchars(($invoice['first_name'] ?? '') . ' ' . ($invoice['last_name'] ?? '')) ?>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-sm text-gray-500"><?= htmlspecialchars($invoice['email'] ?? 'Keine E-Mail') ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="text-sm font-medium text-gray-900"><?= htmlspecialchars($invoice['project_title'] ?? 'Kein Titel') ?></div>
                                    <div class="text-sm text-gray-500"><?= htmlspecialchars($invoice['service_name'] ?? '') ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-lg font-bold text-gray-900"><?= number_format($invoice['total_amount'] ?? 0, 2) ?>€</div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php
                                    $statusColors = [
                                        'payment_pending' => 'bg-yellow-100 text-yellow-800',
                                        'paid' => 'bg-green-100 text-green-800',
                                        'processing' => 'bg-blue-100 text-blue-800',
                                        'completed' => 'bg-purple-100 text-purple-800',
                                    ];
                                    $statusLabels = [
                                        'payment_pending' => 'Zahlung ausstehend',
                                        'paid' => 'Bezahlt',
                                        'processing' => 'In Bearbeitung',
                                        'completed' => 'Abgeschlossen',
                                    ];
                                    $statusColor = $statusColors[$invoice['status']] ?? 'bg-gray-100 text-gray-800';
                                    $statusLabel = $statusLabels[$invoice['status']] ?? ucfirst($invoice['status']);
                                    ?>
                                    <span class="inline-flex px-3 py-1 text-xs font-semibold rounded-full <?= $statusColor ?>">
                                        <?= $statusLabel ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <?= date('d.m.Y', strtotime($invoice['updated_at'])) ?>
                                    <br>
                                    <span class="text-xs"><?= date('H:i', strtotime($invoice['updated_at'])) ?> Uhr</span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <?php if ($invoice['receipt_link']): ?>
                                            <a href="<?= htmlspecialchars($invoice['receipt_link']) ?>" target="_blank"
                                               class="p-2 bg-green-100 text-green-600 rounded-lg hover:bg-green-200 transition-colors"
                                               title="Rechnung anzeigen">
                                                <i class="fas fa-file-pdf"></i>
                                            </a>
                                        <?php endif; ?>
                                        <a href="/admin/orders?id=<?= $invoice['id'] ?>"
                                           class="p-2 bg-blue-100 text-blue-600 rounded-lg hover:bg-blue-200 transition-colors"
                                           title="Bestellung anzeigen">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="mailto:<?= htmlspecialchars($invoice['email'] ?? '') ?>"
                                           class="p-2 bg-purple-100 text-purple-600 rounded-lg hover:bg-purple-200 transition-colors"
                                           title="E-Mail senden">
                                            <i class="fas fa-envelope"></i>
                                        </a>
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

<!-- ── Manuelle Rechnung Modal ─────────────────────────────────────────────── -->
<div id="miModal" class="hidden fixed inset-0 bg-black/60 z-50 flex items-start justify-center p-4 overflow-y-auto">
  <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl my-8">
    <div class="flex items-center justify-between px-6 py-4 border-b bg-gradient-to-r from-violet-500 to-violet-600 rounded-t-2xl">
      <h2 class="text-lg font-bold text-white"><i class="fas fa-pen mr-2"></i>Manuelle Rechnung erstellen</h2>
      <button onclick="document.getElementById('miModal').classList.add('hidden')" class="text-white/70 hover:text-white text-2xl leading-none">&times;</button>
    </div>
    <form method="POST" class="p-6 space-y-5">
      <input type="hidden" name="action" value="create_manual_invoice">

      <!-- Kundenauswahl -->
      <div>
        <label class="block text-sm font-semibold text-gray-700 mb-1">Bestehenden Kunden wählen <span class="font-normal text-gray-400">(optional – füllt Felder automatisch)</span></label>
        <select id="miUserSelect" onchange="miSelectUser(this)" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white">
          <option value="">– Manuell eintragen –</option>
          <?php foreach ($allUsers as $u): ?>
          <option value="<?= $u['id'] ?>"
                  data-name="<?= htmlspecialchars(trim($u['first_name'].' '.$u['last_name'])) ?>"
                  data-email="<?= htmlspecialchars($u['email']) ?>"
                  data-street="<?= htmlspecialchars($u['street'] ?? '') ?>"
                  data-zip="<?= htmlspecialchars($u['zip'] ?? '') ?>"
                  data-city="<?= htmlspecialchars($u['city'] ?? '') ?>"
                  data-country="<?= htmlspecialchars($u['country'] ?? 'DE') ?>">
            <?= htmlspecialchars(trim($u['first_name'].' '.$u['last_name'])) ?> (<?= htmlspecialchars($u['email']) ?>)
          </option>
          <?php endforeach; ?>
        </select>
        <input type="hidden" name="mi_user_id" id="miUserId" value="">
      </div>

      <!-- Kundendaten -->
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Name <span class="text-red-500">*</span></label>
          <input type="text" name="mi_name" id="miName" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Max Mustermann">
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">E-Mail <span class="text-red-500">*</span></label>
          <input type="email" name="mi_email" id="miEmail" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="max@example.com">
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Firma</label>
          <input type="text" name="mi_company" id="miCompany" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Muster GmbH">
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Land</label>
          <input type="text" name="mi_country" id="miCountry" value="DE" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Straße</label>
          <input type="text" name="mi_street" id="miStreet" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Musterstraße 1">
        </div>
        <div class="grid grid-cols-2 gap-2">
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">PLZ</label>
            <input type="text" name="mi_zip" id="miZip" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="12345">
          </div>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Ort</label>
            <input type="text" name="mi_city" id="miCity" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Berlin">
          </div>
        </div>
      </div>

      <!-- Rechnungsdetails -->
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Titel <span class="text-gray-400">(max. 25 Zeichen)</span></label>
          <input type="text" name="mi_title" maxlength="25" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Rechnung für Hosting">
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Zahlungsziel (Tage)</label>
          <input type="number" name="mi_payment_days" value="14" min="0" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-xs font-medium text-gray-600 mb-1">Einleitungstext</label>
          <input type="text" name="mi_introduction" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Vielen Dank für Ihren Auftrag.">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-xs font-medium text-gray-600 mb-1">Schlusstext</label>
          <input type="text" name="mi_remark" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Bitte überweisen Sie den Betrag innerhalb von…">
        </div>
      </div>

      <!-- Positionen -->
      <div>
        <div class="flex items-center justify-between mb-2">
          <label class="block text-sm font-semibold text-gray-700">Positionen <span class="text-red-500">*</span></label>
          <button type="button" onclick="miAddItem()" class="text-xs text-violet-600 hover:underline font-medium">+ Position hinzufügen</button>
        </div>
        <div id="miItems" class="space-y-2">
          <!-- initial row -->
          <div class="mi-item grid grid-cols-12 gap-2 items-start">
            <div class="col-span-4">
              <input type="text" name="item_name[]" required placeholder="Bezeichnung" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-sm">
            </div>
            <div class="col-span-4">
              <input type="text" name="item_desc[]" placeholder="Beschreibung" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-sm">
            </div>
            <div class="col-span-2">
              <input type="number" name="item_qty[]" value="1" min="1" placeholder="Menge" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-sm text-center">
            </div>
            <div class="col-span-1">
              <input type="text" name="item_amount[]" required placeholder="€" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-sm text-right">
            </div>
            <div class="col-span-1 flex items-center justify-center pt-1">
              <button type="button" onclick="this.closest('.mi-item').remove()" class="text-red-400 hover:text-red-600 text-lg leading-none">×</button>
            </div>
          </div>
          <div class="grid grid-cols-12 gap-2 text-xs text-gray-400 px-0.5">
            <div class="col-span-4">Bezeichnung</div>
            <div class="col-span-4">Beschreibung</div>
            <div class="col-span-2 text-center">Menge</div>
            <div class="col-span-1 text-right">Preis €</div>
          </div>
        </div>
      </div>

      <div class="flex gap-3 pt-2 border-t">
        <button type="submit" class="flex-1 bg-violet-600 hover:bg-violet-700 text-white py-2.5 rounded-lg font-semibold text-sm">
          <i class="fas fa-paper-plane mr-1"></i>Rechnung in Lexware erstellen
        </button>
        <button type="button" onclick="document.getElementById('miModal').classList.add('hidden')"
                class="border border-gray-300 text-gray-700 px-5 py-2.5 rounded-lg text-sm hover:bg-gray-50">Abbrechen</button>
      </div>
    </form>
  </div>
</div>

<script>
function miSelectUser(sel) {
    const opt = sel.options[sel.selectedIndex];
    document.getElementById('miUserId').value   = sel.value || '';
    document.getElementById('miName').value     = opt.dataset.name    || '';
    document.getElementById('miEmail').value    = opt.dataset.email   || '';
    document.getElementById('miStreet').value   = opt.dataset.street  || '';
    document.getElementById('miZip').value      = opt.dataset.zip     || '';
    document.getElementById('miCity').value     = opt.dataset.city    || '';
    document.getElementById('miCountry').value  = opt.dataset.country || 'DE';
}

function miAddItem() {
    const row = document.createElement('div');
    row.className = 'mi-item grid grid-cols-12 gap-2 items-start';
    row.innerHTML = `
      <div class="col-span-4"><input type="text" name="item_name[]" required placeholder="Bezeichnung" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-sm"></div>
      <div class="col-span-4"><input type="text" name="item_desc[]" placeholder="Beschreibung" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-sm"></div>
      <div class="col-span-2"><input type="number" name="item_qty[]" value="1" min="1" placeholder="Menge" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-sm text-center"></div>
      <div class="col-span-1"><input type="text" name="item_amount[]" required placeholder="€" class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-sm text-right"></div>
      <div class="col-span-1 flex items-center justify-center pt-1"><button type="button" onclick="this.closest('.mi-item').remove()" class="text-red-400 hover:text-red-600 text-lg leading-none">×</button></div>
    `;
    document.getElementById('miItems').insertBefore(row, document.getElementById('miItems').lastElementChild);
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>
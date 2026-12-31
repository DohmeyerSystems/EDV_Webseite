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
require_once __DIR__ . '/../../includes/quote-items.php';
// Fehler beim Annehmen erscheinen im Dialog des Angebots, der dafür wieder geöffnet wird
$quoteErrors = [];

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
                if ($action === 'accept_quote' && !quoteItemsOf($order) && !usableReceiptLink($order['quoted_link'] ?? null)) {
                    // Ohne Positionen und ohne PDF weiß der Kunde nicht, was er annimmt
                    $quoteErrors[(int) $orderId] = 'Zu diesem Angebot fehlen hier die Positionen. Bitte melden Sie sich kurz, ich schicke sie Ihnen.';
                } elseif ($action === 'accept_quote' && (empty($_POST['accept_terms']) || empty($_POST['accept_start']))) {
                    $quoteErrors[(int) $orderId] = 'Bitte bestätigen Sie die AGB und den Beginn vor Ende der Widerrufsfrist.';
                } elseif ($action === 'accept_quote') {
                    // Annahme mit Zustimmung zu AGB und vorzeitigem Beginn (beide Häkchen geprüft, Zeitpunkt = quote_accepted_at)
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
                    // Grund (optional) geht an mich, damit ich nachfragen oder nachbessern kann
                    $reason = trim(mb_substr((string) ($_POST['reject_reason'] ?? ''), 0, 1000));
                    try {
                        require_once __DIR__ . '/../../includes/EmailService.php';
                        (new EmailService($db->getPDO()))->sendAdminQuoteRejectedNotification($order, $reason);
                    } catch (Throwable $e) {
                        error_log("Quote rejected mail failed for order $orderId: " . $e->getMessage());
                    }
                    $success = t('orders.quote_rejected');
                }
            } catch (Exception $e) {
                $quoteErrors[(int) $orderId] = t('orders.error_generic') . ' ' . $e->getMessage();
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
               c.first_name, c.last_name, c.email, c.company, c.street, c.zip, c.city, c.country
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

// ── Darstellung ───────────────────────────────────────────────────────────────
// Status je Bestellung: Text aus den Sprachdateien, Farbe aus der Bedeutung (wartet auf Sie / läuft / erledigt / beendet)
$statusTone = [
    'quote_sent'      => 'background:var(--ds-note-bg);color:var(--ds-gold-ink)',   // Ihre Antwort ist gefragt
    'payment_pending' => 'background:var(--ds-note-bg);color:var(--ds-gold-ink)',
    'pending'         => 'background:var(--ds-note-bg);color:var(--ds-gold-ink)',
    'quote_requested' => 'background:var(--ds-navy-tint);color:var(--ds-navy-700)',   // ich bin dran
    'quote_accepted'  => 'background:var(--ds-navy-tint);color:var(--ds-navy-700)',
    'invoice_sent'    => 'background:var(--ds-navy-tint);color:var(--ds-navy-700)',
    'paid'            => 'background:var(--ds-navy-tint);color:var(--ds-navy-700)',
    'processing'      => 'background:var(--ds-navy-tint);color:var(--ds-navy-700)',
    'completed'       => 'background:var(--ds-success-bg);color:var(--ds-success)',
    'quote_rejected'  => 'background:var(--ds-surface-muted);color:var(--ds-muted)',
    'cancelled'       => 'background:var(--ds-surface-muted);color:var(--ds-muted)',
];
$statusLabel = function (string $status): string {
    $text = t('orders.status_' . $status);
    return $text === 'orders.status_' . $status ? t('orders.status_unknown') : $text;
};
$euro = fn($v) => number_format((float) $v, 2, ',', '.') . ' €';
$date = fn($d) => $d ? date('d.m.Y', strtotime($d)) : '–';
// Filter erst, wenn es etwas zu filtern gibt (oder einer aktiv ist)
$filtersActive = $status !== '' || $search !== '';
$showFilters   = $filtersActive || count($orders) > 5;

ob_start();
?>

<!-- „Projekt anfragen“ steht in der Kopfzeile, hier nicht noch einmal -->
<div class="mb-6">
    <h1 class="font-display font-extrabold text-3xl"><?php echo t('orders.title'); ?></h1>
    <p class="text-[15px] mt-1" style="color:var(--ds-muted)">Ihre Anfragen, Angebote und Aufträge – mit Stand und den nächsten Schritten.</p>
</div>

<?php if ($success): ?>
    <div class="ds-alert ds-alert--success mb-5" role="status"><i class="fas fa-circle-check mt-0.5" aria-hidden="true"></i><span><?php echo htmlspecialchars($success); ?></span></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="ds-alert ds-alert--error mb-5" role="alert">
        <i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i>
        <span><?php echo htmlspecialchars($error); ?>
            <?php if (str_contains($error, t('orders.error_address_missing'))): ?> <a href="/dashboard/profile" class="font-semibold underline">Zum Profil</a><?php endif; ?></span>
    </div>
<?php endif; ?>

<?php if ($showFilters): ?>
    <form method="GET" class="ds-card p-4 sm:p-5 mb-6 grid gap-4 sm:grid-cols-[2fr_1fr_1fr_auto] items-end">
        <div>
            <label for="search" class="ds-label"><?php echo t('orders.search'); ?></label>
            <input type="search" id="search" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="<?php echo t('orders.search_placeholder'); ?>">
        </div>
        <div>
            <label for="status" class="ds-label"><?php echo t('orders.status'); ?></label>
            <select id="status" name="status">
                <option value=""><?php echo t('orders.all_status'); ?></option>
                <?php foreach (['quote_requested', 'quote_sent', 'quote_accepted', 'quote_rejected', 'invoice_sent', 'payment_pending', 'pending', 'paid', 'processing', 'completed', 'cancelled'] as $st): ?>
                    <option value="<?php echo $st; ?>" <?php echo $status === $st ? 'selected' : ''; ?>><?php echo htmlspecialchars($statusLabel($st)); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="sort" class="ds-label"><?php echo t('orders.sort_by'); ?></label>
            <select id="sort" name="sort">
                <?php foreach (['created_at' => 'orders.sort_date', 'project_title' => 'orders.sort_project', 'total_amount' => 'orders.sort_amount', 'status' => 'orders.sort_status'] as $value => $key): ?>
                    <option value="<?php echo $value; ?>" <?php echo $sortBy === $value ? 'selected' : ''; ?>><?php echo t($key); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="ds-btn ds-btn--navy ds-btn--sm"><?php echo t('orders.filter'); ?></button>
            <?php if ($filtersActive): ?><a href="/dashboard/orders" class="ds-btn ds-btn--light ds-btn--sm"><?php echo t('orders.reset'); ?></a><?php endif; ?>
        </div>
    </form>
<?php endif; ?>

<?php if (empty($orders)): ?>
    <div class="ds-card p-10 md:p-14 text-center">
        <span class="w-14 h-14 rounded-xl grid place-items-center mx-auto mb-4" style="background:var(--ds-gold-tint);color:var(--ds-gold-dark)"><i class="fas fa-file-signature text-xl" aria-hidden="true"></i></span>
        <h2 class="font-display text-xl font-bold mb-2"><?php echo $filtersActive ? 'Keine Treffer' : 'Noch keine Anfragen'; ?></h2>
        <p class="text-[15px] mb-6 mx-auto" style="color:var(--ds-muted);max-width:44ch"><?php echo $filtersActive ? 'Mit diesen Filtern gibt es keine Anfragen oder Aufträge.' : 'Sobald Sie ein Projekt anfragen, finden Sie hier Angebot, Stand und Rechnung.'; ?></p>
        <?php if ($filtersActive): ?>
            <a href="/dashboard/orders" class="ds-btn ds-btn--light">Filter zurücksetzen</a>
        <?php else: ?>
            <a href="/order" class="ds-btn ds-btn--navy"><?php echo t('orders.new_order'); ?></a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <ul class="ds-card divide-y overflow-hidden" style="--tw-divide-opacity:1;border-color:var(--ds-border)" aria-label="<?php echo t('orders.title'); ?>">
        <?php foreach ($orders as $order):
            $id      = (int) $order['id'];
            $st      = $order['status'];
            $isQuote = $st === 'quote_sent' && !empty($order['quoted_amount']);
            $amount  = $st === 'quote_requested' ? orderBudgetLabel($order['total_amount'])
                     : $euro(!empty($order['quoted_amount']) ? $order['quoted_amount'] : $order['total_amount']);
            $payUrl  = null;
            if ($st === 'payment_pending' && !empty($order['haben_invoice_id']) && usableReceiptLink($order['receipt_link'] ?? null)) {
                $payUrl = '/checkout?invoice=' . urlencode($order['haben_invoice_id']);
            } elseif ($st === 'pending') {
                $payUrl = '/checkout?order=' . urlencode($order['order_id']);
            }
            // Plugin-Download nur mit hinterlegtem Link (früher ein erzeugtes Demo-JAR ohne Inhalt)
            $plugin = $order['service_category'] === 'minecraft' && $st === 'completed' && !empty($order['download_link'])
                ? $order['download_link'] : null;
        ?>
            <li class="p-5 sm:px-6 flex flex-col md:flex-row md:items-center gap-4" style="border-color:var(--ds-border)">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2 mb-1">
                        <span class="text-xs font-semibold px-2.5 py-1 rounded-full" style="<?php echo $statusTone[$st] ?? 'background:var(--ds-surface-muted);color:var(--ds-muted)'; ?>"><?php echo htmlspecialchars($statusLabel($st)); ?></span>
                        <span class="text-xs" style="color:var(--ds-muted)"><?php echo htmlspecialchars($order['order_id']); ?> · <?php echo $date($order['created_at']); ?></span>
                    </div>
                    <h2 class="font-semibold text-[16px] truncate"><?php echo htmlspecialchars($order['project_title'] ?: ($order['service_name'] ?? 'Projekt')); ?></h2>
                    <?php if ($isQuote): ?>
                        <p class="text-sm mt-0.5" style="color:var(--ds-gold-ink)">Ihr Angebot liegt bereit – bitte prüfen und annehmen oder ablehnen.</p>
                    <?php elseif ($payUrl): ?>
                        <p class="text-sm mt-0.5" style="color:var(--ds-gold-ink)">Die Rechnung ist da – Sie können sie direkt online bezahlen.</p>
                    <?php elseif ($st === 'quote_requested'): ?>
                        <p class="text-sm mt-0.5" style="color:var(--ds-muted)"><?php echo htmlspecialchars(quoteRequestPromise($order['created_at'])); ?></p>
                    <?php endif; ?>
                </div>
                <div class="flex flex-wrap items-center gap-x-5 gap-y-3 md:justify-end">
                    <?php if ($st === 'quote_requested'): // Budget aus der Anfrage, noch kein Preis ?>
                        <span class="text-[15px] tabular-nums" style="color:var(--ds-muted)">Budget <?php echo htmlspecialchars($amount); ?></span>
                    <?php else: ?>
                        <span class="text-[15px] font-semibold tabular-nums"><?php echo htmlspecialchars($amount); ?></span>
                    <?php endif; ?>
                    <div class="flex flex-wrap gap-2">
                        <?php if ($isQuote): ?>
                            <button type="button" class="ds-btn ds-btn--navy ds-btn--sm" onclick="document.getElementById('quote-<?php echo $id; ?>').showModal()">Prüfen und annehmen</button>
                        <?php endif; ?>
                        <?php if ($payUrl): ?>
                            <a href="<?php echo htmlspecialchars($payUrl); ?>" class="ds-btn ds-btn--navy ds-btn--sm"><?php echo t('orders.pay'); ?></a>
                        <?php endif; ?>
                        <?php if ($receipt = usableReceiptLink($order['receipt_link'] ?? null)): ?>
                            <a href="<?php echo htmlspecialchars($receipt); ?>" class="ds-btn ds-btn--light ds-btn--sm" aria-label="Rechnung zu <?php echo htmlspecialchars($order['project_title']); ?> als PDF"><i class="fas fa-file-pdf text-xs" aria-hidden="true"></i> Rechnung</a>
                        <?php endif; ?>
                        <?php if ($plugin): ?>
                            <a href="<?php echo htmlspecialchars($plugin); ?>" class="ds-btn ds-btn--light ds-btn--sm" download><i class="fas fa-download text-xs" aria-hidden="true"></i> Plugin</a>
                        <?php endif; ?>
                        <button type="button" class="ds-btn ds-btn--light ds-btn--sm" onclick="document.getElementById('order-<?php echo $id; ?>').showModal()"
                                aria-label="Details zu <?php echo htmlspecialchars($order['project_title']); ?>">Details</button>
                    </div>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php if (!empty($discordBots)): ?>
    <section class="mt-10" aria-labelledby="bots-title">
        <h2 id="bots-title" class="font-display font-bold text-xl mb-4">Discord-Bot-Hosting</h2>
        <ul class="ds-card divide-y overflow-hidden" style="border-color:var(--ds-border)">
            <?php foreach ($discordBots as $bot):
                $botStatus = $bot['server_status'] ?? 'pending';
                if ($bot['days_overdue'] > 0 && $botStatus === 'active') $botStatus = 'overdue';
                [$botText, $botTone] = [
                    'active' => ['Aktiv', 'background:var(--ds-success-bg);color:var(--ds-success)'], 'pending' => ['Ausstehend', 'background:var(--ds-note-bg);color:var(--ds-gold-ink)'],
                    'installing' => ['Wird eingerichtet', 'background:var(--ds-navy-tint);color:var(--ds-navy-700)'], 'suspended' => ['Gesperrt', 'background:var(--ds-danger-bg);color:var(--ds-danger-ink)'],
                    'overdue' => ['Zahlung überfällig', 'background:var(--ds-warn-bg);color:var(--ds-warn)'], 'cancelled' => ['Gekündigt', 'background:var(--ds-surface-muted);color:var(--ds-muted)'],
                ][$botStatus] ?? [ucfirst($botStatus), 'background:var(--ds-surface-muted);color:var(--ds-muted)'];
            ?>
                <li class="p-5 sm:px-6 flex flex-col md:flex-row md:items-center gap-4" style="border-color:var(--ds-border)">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2 mb-1">
                            <span class="text-xs font-semibold px-2.5 py-1 rounded-full" style="<?php echo $botTone; ?>"><?php echo $botText; ?></span>
                            <span class="text-xs" style="color:var(--ds-muted)"><?php echo htmlspecialchars($bot['plan_name']); ?> · seit <?php echo $date($bot['created_at']); ?></span>
                        </div>
                        <h3 class="font-semibold text-[16px] truncate"><?php echo htmlspecialchars($bot['project_title']); ?></h3>
                        <?php if ($bot['days_overdue'] > 0): ?>
                            <p class="text-sm mt-0.5" style="color:var(--ds-warn)">Zahlung seit <?php echo (int) $bot['days_overdue']; ?> <?php echo $bot['days_overdue'] == 1 ? 'Tag' : 'Tagen'; ?> überfällig<?php echo $botStatus === 'suspended' ? ' – der Server ist gesperrt.' : ' – bitte begleichen Sie den Betrag, sonst wird der Server gesperrt.'; ?></p>
                        <?php elseif ($bot['next_billing_date']): ?>
                            <p class="text-sm mt-0.5" style="color:var(--ds-muted)">Nächste Abbuchung am <?php echo $date($bot['next_billing_date']); ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-5 gap-y-3 md:justify-end">
                        <span class="text-[15px] font-semibold tabular-nums"><?php echo $euro($bot['total_amount'] ?? $bot['monthly_price'] ?? 0); ?> / Monat</span>
                        <div class="flex flex-wrap gap-2">
                            <?php if ($receipt = usableReceiptLink($bot['receipt_link'] ?? null)): ?>
                                <a href="<?php echo htmlspecialchars($receipt); ?>" class="ds-btn ds-btn--light ds-btn--sm"><i class="fas fa-file-pdf text-xs" aria-hidden="true"></i> Rechnung</a>
                            <?php endif; ?>
                            <a href="/dashboard/discord-bots/manage?id=<?php echo (int) $bot['id']; ?>" class="ds-btn ds-btn--navy ds-btn--sm">Verwalten</a>
                        </div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php foreach ($orders as $order):
    $id = (int) $order['id'];
    $customer = trim(($order['first_name'] ?? '') . ' ' . ($order['last_name'] ?? ''));
?>
    <!-- Details: native dialog (Fokus, Escape und Modal-Semantik übernimmt der Browser) -->
    <dialog id="order-<?php echo $id; ?>" class="ds-dialog" aria-labelledby="order-<?php echo $id; ?>-title">
        <div class="ds-dialog__head">
            <h2 id="order-<?php echo $id; ?>-title" class="font-display font-bold text-xl"><?php echo htmlspecialchars($order['project_title'] ?: 'Anfrage'); ?></h2>
            <form method="dialog"><button class="ds-dialog__close" aria-label="Schließen"><i class="fas fa-xmark" aria-hidden="true"></i></button></form>
        </div>
        <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2.5 text-[15px]">
            <dt style="color:var(--ds-muted)">Nummer</dt><dd><?php echo htmlspecialchars($order['order_id']); ?></dd>
            <dt style="color:var(--ds-muted)">Leistung</dt><dd><?php echo htmlspecialchars($order['service_name'] ?? '–'); ?></dd>
            <dt style="color:var(--ds-muted)">Stand</dt><dd><?php echo htmlspecialchars($statusLabel($order['status'])); ?></dd>
            <dt style="color:var(--ds-muted)">Betrag</dt><dd class="tabular-nums"><?php echo htmlspecialchars($order['status'] === 'quote_requested' ? 'Budgetrahmen: ' . orderBudgetLabel($order['total_amount']) : $euro(!empty($order['quoted_amount']) ? $order['quoted_amount'] : $order['total_amount'])); ?></dd>
            <dt style="color:var(--ds-muted)">Angefragt am</dt><dd><?php echo $date($order['created_at']); ?></dd>
            <dt style="color:var(--ds-muted)">Kontakt</dt><dd><?php echo htmlspecialchars(trim(($order['company'] ? $order['company'] . ', ' : '') . $customer)); ?><br><span style="color:var(--ds-muted)"><?php echo htmlspecialchars($order['email'] ?? ''); ?></span></dd>
        </dl>
        <?php if (!empty($order['project_description'])): ?>
            <h3 class="font-semibold mt-5 mb-1.5">Beschreibung</h3>
            <p class="text-[15px] whitespace-pre-line" style="color:var(--ds-line-navy)"><?php echo htmlspecialchars(html_entity_decode($order['project_description'], ENT_QUOTES, 'UTF-8')); ?></p>
        <?php endif; ?>
    </dialog>

    <?php if ($order['status'] === 'quote_sent' && !empty($order['quoted_amount'])):
        $address = quoteBillingAddress($order);
        $validUntil = !empty($order['quote_sent_at']) ? date('d.m.Y', strtotime($order['quote_sent_at'] . ' +30 days')) : null;
        $items = quoteItemsOf($order);
        $pdf = usableReceiptLink($order['quoted_link'] ?? null);
        // Annehmen nur, wenn der Umfang sichtbar ist (Positionen oder PDF) und die Rechnungsanschrift vorliegt
        $canAccept = $address && ($items || $pdf);
        $profileLink = '/dashboard/profile?return=' . rawurlencode('/dashboard/orders?angebot=' . $id) . '#rechnungsanschrift';
    ?>
        <!-- Angebot: ein Dialog mit allem, was für die Entscheidung nötig ist; keine zweite Bestätigung -->
        <dialog id="quote-<?php echo $id; ?>" class="ds-dialog" aria-labelledby="quote-<?php echo $id; ?>-title" aria-describedby="quote-<?php echo $id; ?>-note"<?php echo isset($quoteErrors[$id]) ? ' data-open' : ''; ?>>
            <div class="ds-dialog__head">
                <div>
                    <span class="text-sm" style="color:var(--ds-muted)">Angebot<?php echo !empty($order['haben_quote_number']) ? ' ' . htmlspecialchars($order['haben_quote_number']) : ''; ?></span>
                    <h2 id="quote-<?php echo $id; ?>-title" class="font-display font-bold text-xl" tabindex="-1" autofocus><?php echo htmlspecialchars($order['project_title']); ?></h2>
                </div>
                <form method="dialog"><button class="ds-dialog__close" aria-label="Schließen"><i class="fas fa-xmark" aria-hidden="true"></i></button></form>
            </div>
            <?php if (isset($quoteErrors[$id])): ?>
                <div class="ds-alert ds-alert--error mb-5" role="alert"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span><?php echo htmlspecialchars($quoteErrors[$id]); ?></span></div>
            <?php endif; ?>
            <div class="rounded-xl p-5 mb-5" style="background:var(--ds-info-bg)">
                <span class="block text-sm" style="color:var(--ds-muted)">Angebotspreis</span>
                <strong class="font-display text-[32px] leading-tight tabular-nums"><?php echo $euro($order['quoted_amount']); ?></strong>
                <span class="block text-sm" style="color:var(--ds-muted)"><?php echo htmlspecialchars(priceTaxNote()); ?><?php echo $validUntil ? ' · gültig bis ' . $validUntil : ''; ?></span>
            </div>
            <?php if ($items): ?>
                <h3 class="font-semibold mb-2">Leistungen</h3>
                <ul class="mb-4 text-[15px]" style="border-top:1px solid var(--ds-border)">
                    <?php foreach ($items as $item): ?>
                        <li class="flex items-baseline justify-between gap-4 py-2.5" style="border-bottom:1px solid var(--ds-border)">
                            <span class="min-w-0" style="overflow-wrap:anywhere">
                                <?php echo htmlspecialchars($item['name']); ?>
                                <span class="block text-sm tabular-nums" style="color:var(--ds-muted)"><?php echo htmlspecialchars(quoteQuantityLabel($item)); ?> × <?php echo $euro($item['price']); ?></span>
                            </span>
                            <span class="tabular-nums font-semibold whitespace-nowrap"><?php echo $euro(quoteLineCents($item) / 100); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if (trim((string) ($order['quote_note'] ?? '')) !== ''): ?>
                <p class="text-[15px] mb-3 rounded-lg px-4 py-3" style="background:var(--ds-info-bg);color:var(--ds-line-navy)"><strong>Hinweis zum Angebot:</strong> <?php echo nl2br(htmlspecialchars($order['quote_note'])); ?></p>
            <?php endif; ?>
            <?php if ($pdf): ?>
                <a href="<?php echo htmlspecialchars($pdf); ?>" class="inline-flex items-center gap-2 font-semibold text-[15px] min-h-[44px]" style="color:var(--ds-navy-600)"><i class="fas fa-file-pdf" aria-hidden="true"></i> Angebot als PDF ansehen</a>
            <?php endif; ?>
            <?php if (!$items && !$pdf): ?>
                <div class="ds-alert ds-alert--info"><i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i>
                    <span>Zu diesem Angebot fehlen hier die Positionen. Antworten Sie kurz auf die Angebots-Mail oder <a href="/ticket" class="font-semibold underline">schreiben Sie mir</a>, dann schicke ich sie Ihnen.</span></div>
            <?php endif; ?>
            <h3 class="font-semibold mt-4 mb-1">Nach der Annahme</h3>
            <ul id="quote-<?php echo $id; ?>-note" class="text-[15px] flex flex-col gap-1 list-disc pl-5" style="color:var(--ds-line-navy)">
                <li>Sie beauftragen mich verbindlich zu diesem Preis.</li>
                <li>Die Rechnung kommt per E-Mail, zahlbar innerhalb von 14 Tagen, auch online.</li>
                <li>Den Starttermin stimme ich danach mit Ihnen ab.</li>
            </ul>
            <a href="mailto:<?php echo SITE_EMAIL; ?>?subject=<?php echo rawurlencode('Frage zum Angebot ' . ($order['haben_quote_number'] ?: $order['order_id'])); ?>"
               class="inline-flex items-center gap-2 font-semibold text-[15px] min-h-[44px] mt-1" style="color:var(--ds-navy-600)"><i class="fas fa-envelope" aria-hidden="true"></i> Frage zum Angebot stellen</a>
            <?php if ($address):
                // Die Anschrift aus der Anfrage geht vor; nur eine aus dem Profil lässt sich dort ändern
                $recipient = trim(($order['company'] ? $order['company'] . ', ' : '') . $customer);
                $fromProfile = trim((string) ($order['street'] ?? '')) === ''; ?>
                <p class="text-[15px] mt-4 rounded-lg px-4 py-3" style="border:1px solid var(--ds-border)">
                    <span class="block text-sm" style="color:var(--ds-muted)">Rechnung an</span>
                    <span style="overflow-wrap:anywhere"><?php echo htmlspecialchars(($recipient !== '' ? $recipient . ', ' : '') . $address['street'] . ', ' . $address['zip'] . ' ' . $address['city']); ?></span>
                    <?php if ($fromProfile): ?> · <a href="<?php echo htmlspecialchars($profileLink); ?>" class="font-semibold underline whitespace-nowrap" style="color:var(--ds-navy-600)">ändern</a><?php endif; ?>
                </p>
            <?php else: ?>
                <div class="ds-alert ds-alert--info mt-4"><i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i>
                    <span>Für die Rechnung brauche ich noch Ihre Anschrift. <a href="<?php echo htmlspecialchars($profileLink); ?>" class="font-semibold underline">Anschrift ergänzen</a>, danach kommen Sie hierher zurück.</span></div>
            <?php endif; ?>
            <?php if ($canAccept): ?>
                <div class="ds-form flex flex-col gap-3 mt-5 text-sm" data-quote-consent>
                    <label class="flex gap-2.5 items-start">
                        <input type="checkbox" name="accept_terms" value="1" required form="accept-<?php echo $id; ?>">
                        <span>Ich akzeptiere die <a href="/agb" target="_blank" class="underline">AGB</a> und habe die <a href="/datenschutz" target="_blank" class="underline">Datenschutzerklärung</a> gelesen.</span>
                    </label>
                    <label class="flex gap-2.5 items-start">
                        <input type="checkbox" name="accept_start" value="1" required form="accept-<?php echo $id; ?>">
                        <span>Ich verlange ausdrücklich, dass Dohmeyer Systems vor Ende der <a href="/widerruf" target="_blank" class="underline">Widerrufsfrist</a> mit der Leistung beginnt.
                            Mir ist bekannt, dass ich bei einem Widerruf für die bis dahin erbrachten Leistungen anteilig Wertersatz leiste.</span>
                    </label>
                </div>
            <?php endif; ?>
            <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3 mt-6" data-quote-actions>
                <button type="button" class="text-sm font-semibold min-h-[44px] px-2 self-start sm:self-auto" style="color:var(--ds-danger-ink)"
                        onclick="toggleReject(this, true)" aria-expanded="false" aria-controls="reject-<?php echo $id; ?>">Angebot ablehnen</button>
                <form method="POST" id="accept-<?php echo $id; ?>">
                    <input type="hidden" name="order_id" value="<?php echo $id; ?>">
                    <input type="hidden" name="action" value="accept_quote">
                    <button type="submit" class="ds-btn ds-btn--gold w-full sm:w-auto" <?php echo $canAccept ? '' : 'disabled'; ?>>Angebot zahlungspflichtig annehmen</button>
                </form>
            </div>
            <!-- Ablehnen ist endgültig: Rückfrage im selben Dialog (ein zweites Modal läge unter dem Top-Layer des Dialogs) -->
            <form method="POST" id="reject-<?php echo $id; ?>" class="ds-alert ds-alert--error mt-6 flex-col items-stretch gap-3" hidden>
                <input type="hidden" name="order_id" value="<?php echo $id; ?>">
                <input type="hidden" name="action" value="reject_quote">
                <p class="font-semibold">Angebot wirklich ablehnen? Das lässt sich nicht rückgängig machen.</p>
                <div>
                    <label for="reject-reason-<?php echo $id; ?>" class="block text-sm font-semibold mb-1" style="color:var(--ds-ink)">Was passt nicht? <span class="font-normal" style="color:var(--ds-muted)">(optional)</span></label>
                    <textarea id="reject-reason-<?php echo $id; ?>" name="reject_reason" rows="3" maxlength="1000"
                              placeholder="z. B. Preis, Umfang oder Zeitpunkt – dann kann ich nachbessern."></textarea>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="ds-btn ds-btn--sm" style="background:var(--ds-danger);border-color:var(--ds-danger);color:#fff">Ja, ablehnen</button>
                    <button type="button" class="ds-btn ds-btn--light ds-btn--sm" onclick="toggleReject(this, false)">Zurück</button>
                </div>
            </form>
        </dialog>
    <?php endif; ?>
<?php endforeach; ?>

<script>
// Rückfrage zum Ablehnen ein- und ausblenden; der Fokus springt mit, damit Tastatur und Screenreader folgen
function toggleReject(button, show) {
    var dialog = button.closest('dialog');
    var actions = dialog.querySelector('[data-quote-actions]');
    var confirm = dialog.querySelector('form[id^="reject-"]');
    var consent = dialog.querySelector('[data-quote-consent]');
    actions.hidden = show;
    if (consent) consent.hidden = show;
    confirm.hidden = !show;
    (show ? confirm.querySelector('button[type="submit"]') : actions.querySelector('[aria-controls]')).focus();
}
// Klick auf den Hintergrund schließt einen Dialog
document.querySelectorAll('dialog.ds-dialog').forEach(function (dialog) {
    dialog.addEventListener('click', function (e) { if (e.target === dialog) dialog.close(); });
    dialog.addEventListener('close', function () {
        var confirm = dialog.querySelector('form[id^="reject-"]');
        if (confirm && !confirm.hidden) {
            confirm.hidden = true;
            dialog.querySelector('[data-quote-actions]').hidden = false;
            var consent = dialog.querySelector('[data-quote-consent]');
            if (consent) consent.hidden = false;
        }
    });
});
// Aus der Startseite oder per Mail: ?angebot=<id> öffnet das Angebot direkt
(function () {
    var id = new URLSearchParams(location.search).get('angebot');
    var dialog = document.querySelector('dialog[data-open]') || (id && document.getElementById('quote-' + id));
    if (dialog) dialog.showModal();
})();
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

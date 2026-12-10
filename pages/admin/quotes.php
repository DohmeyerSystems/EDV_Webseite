<?php
require_once __DIR__ . '/../../includes/functions.php';

// Check if user is admin
requireRole('admin');

$db = getDB();

// Handle quote approval and pricing
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $orderId = $_POST['order_id'] ?? null;
    $action = $_POST['action'];

    if ($orderId) {
        try {
            if ($action === 'approve_quote') {
                // Positionen, z. B. „Webentwicklung 12 Std. × 85 €“; jede Zeile wird eine Position in Haben
                require_once __DIR__ . '/../../includes/quote-items.php';
                $parsed = quoteItemsFromInput($_POST['items'] ?? null);
                $items  = $parsed['items'];
                $quoteNote = trim(mb_substr((string) ($_POST['quote_note'] ?? ''), 0, 1000));
                // Was der Kunde zahlt; nach dem Festschreiben gilt der Betrag aus Haben
                $quotedAmount = quoteItemsGross($items);

                if ($parsed['errors']) {
                    $error = implode(' ', $parsed['errors']);
                } elseif ($quotedAmount <= 0) {
                    $error = 'Die Summe des Angebots muss größer als 0 sein.';
                } elseif ($quoteNote === '' && quoteRateDeviates($items)) {
                    $error = 'Der Stundensatz weicht vom Listenpreis (' . number_format(quoteHourlyRate(), 2, ',', '.') . ' €) ab. Bitte im Hinweis für den Kunden begründen.';
                } else {
                    // Get order details
                    $order = $db->fetch(
                        "SELECT o.*, s.name as service_name, s.description as service_description,
                                ci.first_name, ci.last_name, ci.email, ci.company, ci.street, ci.city, ci.zip, ci.country, ci.phone
                         FROM orders o
                         LEFT JOIN services s ON o.service_id = s.id
                         LEFT JOIN customer_info ci ON o.id = ci.order_id
                         WHERE o.id = ?",
                        [$orderId]
                    );

                    if ($order) {
                        // Angebot in der Buchhaltung (Haben) anlegen und festschreiben: Nummer und PDF kommen von dort
                        $habenQuoteId = null;
                        $quotedLink   = null;
                        $quoteError   = null;
                        if (habenConfigured()) {
                            try {
                                $contactId = habenEnsureUserContact($order['user_id'], [
                                    'first_name' => $order['first_name'] ?? '',
                                    'last_name'  => $order['last_name'] ?? '',
                                    'company'    => $order['company'] ?? '',
                                    'email'      => $order['email'] ?? '',
                                    'street'     => $order['street'] ?? '',
                                    'zip'        => $order['zip'] ?? '',
                                    'city'       => $order['city'] ?? '',
                                    'country'    => $order['country'] ?? 'DE',
                                ]);
                                $quoteResult = haben()->createQuote([
                                    'contact_id'      => $contactId,
                                    'items'           => quoteItemsForHaben($items, (string) ($order['project_description'] ?? '')),
                                    'expiration_date' => date('Y-m-d', strtotime('+30 days')),
                                    'order_reference' => 'Auftrag ' . $orderId,
                                    'remark'          => $quoteNote,
                                ]);

                                if ($quoteResult['success'] && !empty($quoteResult['finalized'])) {
                                    $habenQuoteId = $quoteResult['quote_id'];
                                    $quotedLink   = habenPdfLink('quote', $habenQuoteId);
                                    if (isset($quoteResult['data']['gross'])) {
                                        $quotedAmount = HabenService::toEuro($quoteResult['data']['gross']);
                                    }
                                } else {
                                    $quoteError = $quoteResult['error'] ?? 'Unbekannter Fehler';
                                    error_log("Haben quote creation failed for order $orderId: " . $quoteError);
                                }
                            } catch (Exception $e) {
                                $quoteError = $e->getMessage();
                                error_log("Haben quote creation error: " . $quoteError);
                            }
                        }

                        if ($habenQuoteId) {
                            $db->execute(
                                "UPDATE orders SET status = 'quote_sent', quote_sent_at = NOW(), quoted_amount = ?, haben_quote_id = ?, haben_quote_number = ?,
                                        quoted_link = ?, updated_at = NOW() WHERE id = ?",
                                [$quotedAmount, $habenQuoteId, $quoteResult['quote_number'] ?? null, $quotedLink, $orderId]
                            );
                        } else {
                            $db->execute(
                                "UPDATE orders SET status = 'quote_sent', quote_sent_at = NOW(), quoted_amount = ?, updated_at = NOW() WHERE id = ?",
                                [$quotedAmount, $orderId]
                            );
                        }

                        // Positionen am Auftrag: der Kunde sieht sie im Kundenbereich vor der Annahme
                        quoteItemsStore((int) $orderId, $items);
                        quoteNoteStore((int) $orderId, $quoteNote);

                        // Angebot an den Kunden: über Haben (Vorlage, PDF, Mail-Protokoll am Angebot) mit dem Link zum
                        // Annehmen im Kundenbereich, sonst als Mail der Website mit dem PDF
                        require_once __DIR__ . '/../../includes/quote-mail.php';
                        $mail = quoteSendToCustomer($order, $habenQuoteId, $quotedAmount, $items);
                        if ($mail['sent']) {
                            $success = $mail['via'] === 'haben'
                                ? 'Angebot wurde erstellt und aus Haben per E-Mail an den Kunden gesendet.'
                                : 'Angebot wurde erstellt und per E-Mail der Website versendet.';
                        } else {
                            $success = 'Angebot wurde erstellt. E-Mail-Versand fehlgeschlagen (' . ($mail['error'] ?? 'unbekannt') . ').';
                        }
                        if ($habenQuoteId) {
                            $success .= ' (Angebot ' . ($quoteResult['quote_number'] ?? $habenQuoteId) . ' in Haben)';
                        } elseif ($quoteError) {
                            $success .= ' Achtung: Angebot in Haben fehlgeschlagen (' . $quoteError . ').';
                        }
                    }
                }
            } elseif ($action === 'reject_quote') {
                $db->execute(
                    "UPDATE orders SET status = 'quote_rejected', updated_at = NOW() WHERE id = ?",
                    [$orderId]
                );
                $success = 'Anfrage wurde abgelehnt.';
            }
        } catch (Exception $e) {
            $error = 'Fehler: ' . $e->getMessage();
            error_log('Quote approval error: ' . $e->getMessage());
        }
    }
}

// Get all quote requests
$quoteRequests = $db->fetchAll(
    "SELECT o.*, s.name as service_name, s.category as service_category, s.description as service_description,
            ci.first_name, ci.last_name, ci.email, ci.company, ci.phone
     FROM orders o
     LEFT JOIN services s ON o.service_id = s.id
     LEFT JOIN customer_info ci ON o.id = ci.order_id
     WHERE o.status IN ('quote_requested', 'quote_sent', 'quote_rejected')
     ORDER BY o.created_at DESC"
);

$pageTitle = 'Angebotsanfragen - Admin - Dohmeyer Systems';
ob_start();
?>

<div class="container mx-auto px-4 py-8">
    <div class="mb-8">
        <h1 class="text-3xl font-bold text-gray-900">Angebotsanfragen verwalten</h1>
        <p class="text-gray-600 mt-2">Prüfen Sie Anfragen, legen Sie Preise fest und versenden Sie Angebote</p>
    </div>

    <?php if (isset($error)): ?>
        <div class="mb-6 rounded-md bg-red-50 p-4">
            <div class="text-sm text-red-800"><?php echo htmlspecialchars($error); ?></div>
        </div>
    <?php endif; ?>

    <?php if (isset($success)): ?>
        <div class="mb-6 rounded-md bg-green-50 p-4">
            <div class="text-sm text-green-800"><?php echo htmlspecialchars($success); ?></div>
        </div>
    <?php endif; ?>

    <div class="bg-white shadow-md rounded-lg overflow-hidden">
        <div class="px-4 py-5 sm:px-6 bg-gray-50">
            <h3 class="text-lg leading-6 font-medium text-gray-900">
                Angebotsanfragen (<?php echo count($quoteRequests); ?>)
            </h3>
        </div>

        <?php if (empty($quoteRequests)): ?>
            <div class="px-4 py-8 text-center text-gray-500">
                Keine Angebotsanfragen vorhanden
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Anfrage-ID</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Projekt</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Kunde</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Service</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Budget</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Datum</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($quoteRequests as $quote): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-mono">
                                    <?php echo htmlspecialchars($quote['order_id']); ?>
                                </td>
                                <td class="px-6 py-4 text-sm">
                                    <div class="font-medium text-gray-900"><?php echo htmlspecialchars($quote['project_title'] ?? ''); ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <div class="text-gray-900"><?php echo htmlspecialchars($quote['first_name'] . ' ' . $quote['last_name']); ?></div>
                                    <div class="text-gray-500"><?php echo htmlspecialchars($quote['email'] ?? ''); ?></div>
                                    <?php if ($quote['company']): ?>
                                        <div class="text-gray-500"><?php echo htmlspecialchars($quote['company']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full bg-blue-100 text-blue-800">
                                        <?php echo htmlspecialchars($quote['service_name'] ?? 'Etwas anderes'); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                    <?php echo htmlspecialchars(orderBudgetLabel($quote['total_amount'])); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php
                                    $statusColors = [
                                        'quote_requested' => 'bg-yellow-100 text-yellow-800',
                                        'quote_sent' => 'bg-blue-100 text-blue-800',
                                        'quote_rejected' => 'bg-red-100 text-red-800'
                                    ];
                                    $statusLabels = [
                                        'quote_requested' => 'Neu',
                                        'quote_sent' => 'Gesendet',
                                        'quote_rejected' => 'Abgelehnt'
                                    ];
                                    $statusColor = $statusColors[$quote['status']] ?? 'bg-gray-100 text-gray-800';
                                    $statusLabel = $statusLabels[$quote['status']] ?? $quote['status'];
                                    ?>
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full <?php echo $statusColor; ?>">
                                        <?php echo htmlspecialchars($statusLabel); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <?php echo date('d.m.Y H:i', strtotime($quote['created_at'])); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <?php if ($quote['status'] === 'quote_requested'): ?>
                                        <button onclick="showQuoteModal(<?php echo htmlspecialchars(json_encode($quote + ['budget_label' => orderBudgetLabel($quote['total_amount'])])); ?>)"
                                                class="text-primary-600 hover:text-primary-900 mr-3">
                                            Angebot erstellen
                                        </button>
                                    <?php elseif ($quote['status'] === 'quote_sent'): ?>
                                        <span class="text-green-600">✓ Gesendet</span>
                                    <?php endif; ?>
                                    <a href="/admin/orders" class="text-gray-600 hover:text-gray-900">Details</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Quote Approval Modal -->
<div id="quoteModal" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-10 mx-auto p-5 border w-full max-w-3xl shadow-lg rounded-md bg-white">
        <div class="mt-3">
            <h3 class="text-lg leading-6 font-medium text-gray-900 mb-4">Angebot erstellen</h3>

            <form method="POST" id="quoteForm">
                <input type="hidden" name="action" value="approve_quote">
                <input type="hidden" name="order_id" id="modal_order_id">

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Projekt</label>
                    <div class="text-sm text-gray-900" id="modal_project_title"></div>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kunde</label>
                    <div class="text-sm text-gray-900" id="modal_customer_name"></div>
                </div>

                <div class="mb-4" id="modal_project_description_container" style="display:none;">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Projektbeschreibung</label>
                    <div class="text-sm text-gray-600 bg-gray-50 p-3 rounded border border-gray-200" id="modal_project_description"></div>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Budgetrahmen (vom Kunden)</label>
                    <div class="text-sm text-gray-900" id="modal_estimated_budget"></div>
                </div>

                <?php
                require_once __DIR__ . '/../../includes/quote-items.php';
                $quoteTaxRate   = defined('HABEN_TAX_RATE') ? (int) HABEN_TAX_RATE : 0;
                $quotePriceMode = defined('HABEN_PRICE_MODE') ? HABEN_PRICE_MODE : 'netto';
                ?>
                <fieldset class="mb-4">
                    <legend class="block text-sm font-medium text-gray-700 mb-2">Positionen *</legend>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="text-left text-xs text-gray-500">
                                    <th class="pb-1 pr-2 font-medium">Bezeichnung</th>
                                    <th class="pb-1 pr-2 font-medium w-24">Menge</th>
                                    <th class="pb-1 pr-2 font-medium w-28">Einheit</th>
                                    <th class="pb-1 pr-2 font-medium w-32">Preis je Einheit (€)</th>
                                    <th class="pb-1 pr-2 font-medium w-28 text-right">Betrag</th>
                                    <th class="pb-1 w-8"><span class="sr-only">Entfernen</span></th>
                                </tr>
                            </thead>
                            <tbody id="quoteItems"></tbody>
                        </table>
                    </div>
                    <button type="button" onclick="addQuoteItem()" class="mt-2 text-sm font-medium text-primary-600 hover:text-primary-800">+ Position hinzufügen</button>
                    <div class="mt-3 flex justify-end">
                        <div class="text-sm text-right">
                            <div><span class="text-gray-600"><?php echo $quoteTaxRate > 0 ? 'Summe (' . $quotePriceMode . ')' : 'Summe'; ?>:</span>
                                <strong id="quoteTotal">0,00 €</strong></div>
                            <?php if ($quoteTaxRate > 0 && $quotePriceMode === 'netto'): ?>
                                <div class="text-xs text-gray-500">zzgl. <?php echo number_format($quoteTaxRate / 100, 0, ',', '.'); ?> % USt, brutto <span id="quoteGross">0,00 €</span></div>
                            <?php elseif ($quoteTaxRate === 0): ?>
                                <div class="text-xs text-gray-500">Kleinunternehmer, ohne USt</div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <p class="mt-1 text-xs text-gray-500">Jede Zeile wird eine Position im Angebot in Haben. Menge mit Komma möglich (z. B. 1,5 Std.).
                        Die Projektbeschreibung steht unter der ersten Position.</p>
                </fieldset>

                <div class="mb-4">
                    <label for="quote_note" class="block text-sm font-medium text-gray-700 mb-1">Hinweis für den Kunden (optional)</label>
                    <textarea id="quote_note" name="quote_note" rows="2" maxlength="1000" aria-describedby="quote_note_hint"
                              class="block w-full border-gray-300 rounded-md shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm"
                              placeholder="z. B. Eilauftrag: Umsetzung am Wochenende, daher 85 €/Std. statt 60 €/Std."></textarea>
                    <p id="quote_note_hint" class="mt-1 text-xs text-gray-500">Steht im Kundenbereich unter den Positionen und als Bemerkung im PDF.
                        <strong id="quote_note_required" class="text-amber-700" hidden>Der Stundensatz weicht vom Listenpreis ab: hier bitte begründen.</strong></p>
                </div>

                <div class="flex justify-end space-x-3 mt-6">
                    <button type="button" onclick="closeQuoteModal()"
                            class="px-4 py-2 bg-gray-300 text-gray-700 rounded-md hover:bg-gray-400">
                        Abbrechen
                    </button>
                    <button type="submit"
                            class="px-4 py-2 bg-primary-600 text-white rounded-md hover:bg-primary-700">
                        Angebot erstellen & versenden
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function showQuoteModal(quote) {
    document.getElementById('modal_order_id').value = quote.id;
    document.getElementById('modal_project_title').textContent = quote.project_title;
    document.getElementById('modal_customer_name').textContent = quote.first_name + ' ' + quote.last_name;

    // Show project description if available
    const descriptionContainer = document.getElementById('modal_project_description_container');
    const descriptionElement = document.getElementById('modal_project_description');
    if (quote.project_description && quote.project_description.trim() !== '') {
        descriptionElement.textContent = quote.project_description;
        descriptionContainer.style.display = 'block';
    } else {
        descriptionContainer.style.display = 'none';
    }

    document.getElementById('modal_estimated_budget').textContent = quote.budget_label;
    document.getElementById('quoteItems').innerHTML = '';
    addQuoteItem({ name: quote.project_title || '', unit: 'Std.', price: QUOTE_HOURLY_RATE });
    document.getElementById('quoteModal').classList.remove('hidden');
}

function closeQuoteModal() {
    document.getElementById('quoteModal').classList.add('hidden');
    document.getElementById('quoteForm').reset();
    document.getElementById('quoteItems').innerHTML = '';
}

// ── Positionen ──────────────────────────────────────────────────────────────
const QUOTE_UNITS = <?php echo json_encode(QUOTE_UNITS, JSON_UNESCAPED_UNICODE); ?>;
const QUOTE_HOURLY_RATE = <?php echo json_encode(quoteHourlyRate()); ?>;
const QUOTE_TAX_RATE = <?php echo (int) $quoteTaxRate; ?>;
const QUOTE_NETTO = <?php echo $quotePriceMode === 'netto' ? 'true' : 'false'; ?>;
const euro = (v) => new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' }).format(v);
/** „1.234,50“ oder „1234.5“ als Zahl, wie quoteParseNumber() auf dem Server */
function parseNumber(value) {
    let s = String(value || '').replace(/[\s\u00A0€]/g, '');
    if (s === '') return NaN;
    if (s.includes(',')) s = s.replace(/\./g, '').replace(',', '.');
    return Number(s);
}
/** Cent je Zeile wie in Haben: Menge in Tausendsteln × Preis in Cent, gerundet */
function lineCents(qty, price) {
    if (!(qty > 0) || !(price >= 0)) return 0;
    return Math.round(Math.round(qty * 1000) * Math.round(price * 100) / 1000);
}
let quoteRowIndex = 0;
function addQuoteItem(values = {}) {
    const i = quoteRowIndex++;
    const unit = values.unit || 'Std.';
    const tr = document.createElement('tr');
    tr.className = 'align-top';
    const input = 'block w-full border-gray-300 rounded-md shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm';
    tr.innerHTML = `
        <td class="pr-2 pb-2"><input type="text" name="items[${i}][name]" required maxlength="200" class="${input}" aria-label="Bezeichnung"></td>
        <td class="pr-2 pb-2"><input type="text" inputmode="decimal" name="items[${i}][quantity]" required class="${input}" aria-label="Menge" placeholder="z. B. 12"></td>
        <td class="pr-2 pb-2"><select name="items[${i}][unit]" class="${input}" aria-label="Einheit">${
            Object.entries(QUOTE_UNITS).map(([v, l]) => `<option value="${v}"${v === unit ? ' selected' : ''}>${l}</option>`).join('')}</select></td>
        <td class="pr-2 pb-2"><input type="text" inputmode="decimal" name="items[${i}][price]" required class="${input}" aria-label="Preis je Einheit"></td>
        <td class="pr-2 pb-2 pt-2 text-right whitespace-nowrap" data-line>0,00 €</td>
        <td class="pb-2 pt-1"><button type="button" class="text-gray-400 hover:text-red-600 px-1" aria-label="Position entfernen" title="Position entfernen">✕</button></td>`;
    tr.querySelector('[name$="[name]"]').value = values.name || '';
    tr.querySelector('[name$="[quantity]"]').value = values.quantity || '';
    tr.querySelector('[name$="[price]"]').value = values.price ? String(values.price).replace('.', ',') : '';
    // Beim Wechsel auf Stunden den Standardsatz vorschlagen, wenn noch kein Preis steht
    tr.querySelector('select').addEventListener('change', (e) => {
        const price = tr.querySelector('[name$="[price]"]');
        if (e.target.value === 'Std.' && price.value.trim() === '' && QUOTE_HOURLY_RATE > 0) price.value = String(QUOTE_HOURLY_RATE).replace('.', ',');
        updateQuoteTotal();
    });
    tr.querySelector('button').addEventListener('click', () => {
        if (document.querySelectorAll('#quoteItems tr').length > 1) { tr.remove(); updateQuoteTotal(); }
    });
    tr.addEventListener('input', updateQuoteTotal);
    document.getElementById('quoteItems').appendChild(tr);
    updateQuoteTotal();
    if (!values.name) tr.querySelector('[name$="[name]"]').focus();
}
function updateQuoteTotal() {
    let cents = 0;
    let deviates = false;   // Stundensatz ≠ Listenpreis: Hinweis wird Pflicht (wie auf dem Server)
    document.querySelectorAll('#quoteItems tr').forEach((tr) => {
        const c = lineCents(parseNumber(tr.querySelector('[name$="[quantity]"]').value), parseNumber(tr.querySelector('[name$="[price]"]').value));
        tr.querySelector('[data-line]').textContent = euro(c / 100);
        if (tr.querySelector('select').value === 'Std.' && QUOTE_HOURLY_RATE > 0 && Math.abs(parseNumber(tr.querySelector('[name$="[price]"]').value) - QUOTE_HOURLY_RATE) >= 0.005) deviates = true;
        cents += c;
    });
    document.getElementById('quoteTotal').textContent = euro(cents / 100);
    const gross = document.getElementById('quoteGross');
    if (gross) gross.textContent = euro((QUOTE_NETTO ? cents + Math.round(cents * QUOTE_TAX_RATE / 10000) : cents) / 100);
    const req = document.getElementById('quote_note_required');
    if (req) { req.hidden = !deviates; document.getElementById('quote_note').required = deviates; }
}

// Close modal on outside click
document.getElementById('quoteModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeQuoteModal();
    }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>
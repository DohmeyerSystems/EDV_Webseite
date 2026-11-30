<?php
requireAuth();
requireRole('admin');

$pageTitle = 'Domain-Bestellungen - Admin';
$pageDescription = 'Verwalten Sie Domain-Bestellungen';

$db = getDB();

// Handle status filter
$statusFilter = $_GET['status'] ?? 'all';
$validStatuses = ['all', 'pending', 'payment_pending', 'processing', 'active', 'error', 'payment_failed'];
if (!in_array($statusFilter, $validStatuses)) {
    $statusFilter = 'all';
}

// Build query
$whereClause = '';
$params = [];
if ($statusFilter !== 'all') {
    $whereClause = 'WHERE do.status = ?';
    $params[] = $statusFilter;
}

// Get domain orders with user info
$orders = $db->fetchAll("
    SELECT do.*,
           COALESCE(do.tld, dt.tld) as tld,
           u.email as user_email,
           u.first_name as user_first_name,
           u.last_name as user_last_name
    FROM domain_orders do
    LEFT JOIN domain_tlds dt ON do.tld_id = dt.id
    LEFT JOIN users u ON do.user_id = u.id
    {$whereClause}
    ORDER BY do.created_at DESC
", $params);

// Get stats
$stats = $db->fetch("
    SELECT
        COUNT(*) as total,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'payment_pending' THEN 1 ELSE 0 END) as payment_pending,
        SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
        SUM(CASE WHEN status = 'error' THEN 1 ELSE 0 END) as error,
        SUM(CASE WHEN status = 'payment_failed' THEN 1 ELSE 0 END) as payment_failed
    FROM domain_orders
");

// Status labels and colors
$statusLabels = [
    'pending' => ['label' => 'Ausstehend', 'color' => 'gray'],
    'payment_pending' => ['label' => 'Zahlung ausstehend', 'color' => 'yellow'],
    'processing' => ['label' => 'In Bearbeitung', 'color' => 'blue'],
    'active' => ['label' => 'Aktiv', 'color' => 'green'],
    'error' => ['label' => 'Fehler', 'color' => 'red'],
    'payment_failed' => ['label' => 'Zahlung fehlgeschlagen', 'color' => 'red'],
    'completed' => ['label' => 'Abgeschlossen', 'color' => 'green'],
    'pending_manual' => ['label' => 'Manuell prüfen', 'color' => 'orange']
];

ob_start();
?>

<div class="max-w-7xl mx-auto px-4 py-8">
    <!-- Header -->
    <div class="flex items-center justify-between mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-900">Domain-Bestellungen</h1>
            <p class="text-gray-600">Verwalten und bearbeiten Sie Domain-Bestellungen</p>
        </div>
        <a href="/admin/domains" class="px-6 py-3 bg-gray-200 text-gray-700 rounded-xl font-semibold hover:bg-gray-300">
            <i class="fas fa-cog mr-2"></i>
            TLD-Verwaltung
        </a>
    </div>

    <!-- Stats -->
    <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-7 gap-4 mb-8">
        <a href="?status=all" class="bg-white rounded-xl shadow p-4 border-l-4 border-gray-500 hover:shadow-lg transition <?= $statusFilter === 'all' ? 'ring-2 ring-blue-500' : '' ?>">
            <div class="text-sm text-gray-500">Gesamt</div>
            <div class="text-2xl font-bold"><?= $stats['total'] ?? 0 ?></div>
        </a>
        <a href="?status=pending" class="bg-white rounded-xl shadow p-4 border-l-4 border-gray-400 hover:shadow-lg transition <?= $statusFilter === 'pending' ? 'ring-2 ring-blue-500' : '' ?>">
            <div class="text-sm text-gray-500">Ausstehend</div>
            <div class="text-2xl font-bold"><?= $stats['pending'] ?? 0 ?></div>
        </a>
        <a href="?status=payment_pending" class="bg-white rounded-xl shadow p-4 border-l-4 border-yellow-500 hover:shadow-lg transition <?= $statusFilter === 'payment_pending' ? 'ring-2 ring-blue-500' : '' ?>">
            <div class="text-sm text-gray-500">Zahlung</div>
            <div class="text-2xl font-bold"><?= $stats['payment_pending'] ?? 0 ?></div>
        </a>
        <a href="?status=processing" class="bg-white rounded-xl shadow p-4 border-l-4 border-blue-500 hover:shadow-lg transition <?= $statusFilter === 'processing' ? 'ring-2 ring-blue-500' : '' ?>">
            <div class="text-sm text-gray-500">In Bearbeitung</div>
            <div class="text-2xl font-bold"><?= $stats['processing'] ?? 0 ?></div>
        </a>
        <a href="?status=active" class="bg-white rounded-xl shadow p-4 border-l-4 border-green-500 hover:shadow-lg transition <?= $statusFilter === 'active' ? 'ring-2 ring-blue-500' : '' ?>">
            <div class="text-sm text-gray-500">Aktiv</div>
            <div class="text-2xl font-bold"><?= $stats['active'] ?? 0 ?></div>
        </a>
        <a href="?status=error" class="bg-white rounded-xl shadow p-4 border-l-4 border-red-500 hover:shadow-lg transition <?= $statusFilter === 'error' ? 'ring-2 ring-blue-500' : '' ?>">
            <div class="text-sm text-gray-500">Fehler</div>
            <div class="text-2xl font-bold"><?= $stats['error'] ?? 0 ?></div>
        </a>
        <a href="?status=payment_failed" class="bg-white rounded-xl shadow p-4 border-l-4 border-red-400 hover:shadow-lg transition <?= $statusFilter === 'payment_failed' ? 'ring-2 ring-blue-500' : '' ?>">
            <div class="text-sm text-gray-500">Zahlung fehlg.</div>
            <div class="text-2xl font-bold"><?= $stats['payment_failed'] ?? 0 ?></div>
        </a>
    </div>

    <!-- Orders Table -->
    <div class="bg-white shadow-xl rounded-xl overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 bg-gradient-to-r from-blue-600 to-blue-700">
            <h2 class="text-lg font-bold text-white">
                <i class="fas fa-globe mr-2"></i>
                Domain-Bestellungen
                <?php if ($statusFilter !== 'all'): ?>
                    <span class="ml-2 px-3 py-1 bg-white/20 rounded-full text-sm">
                        <?= $statusLabels[$statusFilter]['label'] ?? $statusFilter ?>
                    </span>
                <?php endif; ?>
            </h2>
        </div>

        <?php if (empty($orders)): ?>
            <div class="p-12 text-center text-gray-500">
                <i class="fas fa-inbox text-4xl mb-4"></i>
                <p>Keine Domain-Bestellungen gefunden.</p>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">ID</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Domain</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Kunde</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Typ</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Betrag</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Zahlung</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Skrime</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Datum</th>
                            <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($orders as $order):
                            $status = $statusLabels[$order['status']] ?? ['label' => $order['status'], 'color' => 'gray'];
                            $fullDomain = $order['domain_name'] . $order['tld'];
                            $contactData = json_decode($order['contact_data'] ?? '{}', true);
                        ?>
                            <tr class="hover:bg-blue-50 transition-colors">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="font-mono text-sm">#<?= $order['id'] ?></span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-bold text-blue-600"><?= htmlspecialchars($fullDomain) ?></div>
                                    <div class="text-xs text-gray-500"><?= $order['years'] ?> Jahr(e)</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="text-sm font-medium"><?= htmlspecialchars(($order['user_first_name'] ?? '') . ' ' . ($order['user_last_name'] ?? '')) ?></div>
                                    <div class="text-xs text-gray-500"><?= htmlspecialchars($order['user_email'] ?? '') ?></div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="px-2 py-1 text-xs font-semibold rounded-full <?= $order['order_type'] === 'transfer' ? 'bg-purple-100 text-purple-700' : 'bg-blue-100 text-blue-700' ?>">
                                        <?= $order['order_type'] === 'transfer' ? 'Transfer' : 'Neu' ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="font-bold"><?= number_format($order['total_amount'], 2) ?>€</span>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="px-3 py-1 text-xs font-semibold rounded-full bg-<?= $status['color'] ?>-100 text-<?= $status['color'] ?>-700">
                                        <?= $status['label'] ?>
                                    </span>
                                    <?php if (!empty($order['error_message'])): ?>
                                        <div class="text-xs text-red-600 mt-1 max-w-xs truncate" title="<?= htmlspecialchars($order['error_message']) ?>">
                                            <?= htmlspecialchars($order['error_message']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <?php $payRef = $order['stripe_payment_intent_id'] ?? null ?: ($order['mollie_payment_id'] ?? null); ?>
                                    <?php if ($payRef): ?>
                                        <span class="text-xs font-mono text-green-600" title="<?= htmlspecialchars($payRef) ?>">
                                            <i class="fas fa-check-circle mr-1"></i>
                                            <?= htmlspecialchars(substr($payRef, 0, 12)) ?>...
                                        </span>
                                    <?php else: ?>
                                        <span class="text-xs text-gray-400">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <?php if ($order['skrime_order_id']): ?>
                                        <span class="text-xs font-mono text-green-600" title="<?= htmlspecialchars($order['skrime_order_id']) ?>">
                                            <i class="fas fa-check-circle mr-1"></i>
                                            <?= substr($order['skrime_order_id'], 0, 12) ?>...
                                        </span>
                                    <?php else: ?>
                                        <span class="text-xs text-gray-400">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500">
                                    <?= date('d.m.Y H:i', strtotime($order['created_at'])) ?>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-center">
                                    <div class="flex items-center justify-center gap-1">
                                        <!-- View Details -->
                                        <button onclick='showOrderDetails(<?= json_encode($order) ?>)'
                                                class="p-2 bg-blue-100 text-blue-600 rounded-lg hover:bg-blue-200 transition-colors"
                                                title="Details anzeigen">
                                            <i class="fas fa-eye"></i>
                                        </button>

                                        <?php if ($payRef && !$order['skrime_order_id'] && in_array($order['status'], ['processing', 'error', 'pending_manual'], true)): ?>
                                            <!-- Register at Skrime (paid but not registered) -->
                                            <button onclick="registerAtSkrime(<?= $order['id'] ?>, '<?= htmlspecialchars($fullDomain) ?>')"
                                                    class="p-2 bg-green-100 text-green-600 rounded-lg hover:bg-green-200 transition-colors"
                                                    title="Bei Skrime registrieren">
                                                <i class="fas fa-cloud-upload-alt"></i>
                                            </button>
                                        <?php endif; ?>

                                        <?php if ($order['status'] === 'error' || $order['status'] === 'pending_manual'): ?>
                                            <!-- Retry registration -->
                                            <button onclick="registerAtSkrime(<?= $order['id'] ?>, '<?= htmlspecialchars($fullDomain) ?>')"
                                                    class="p-2 bg-orange-100 text-orange-600 rounded-lg hover:bg-orange-200 transition-colors"
                                                    title="Erneut versuchen">
                                                <i class="fas fa-redo"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Order Details Modal -->
<div id="orderDetailsModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
        <div class="p-6 border-b border-gray-200 flex items-center justify-between bg-gradient-to-r from-blue-600 to-blue-700 rounded-t-2xl">
            <h3 class="text-xl font-bold text-white">Bestelldetails</h3>
            <button onclick="closeDetailsModal()" class="text-white/80 hover:text-white">
                <i class="fas fa-times text-2xl"></i>
            </button>
        </div>
        <div id="orderDetailsContent" class="p-6">
            <!-- Content will be populated by JavaScript -->
        </div>
    </div>
</div>

<script>
function showOrderDetails(order) {
    const contact = order.contact_data ? JSON.parse(order.contact_data) : {};
    const fullDomain = order.domain_name + order.tld;

    const content = `
        <div class="space-y-6">
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <h4 class="font-semibold text-gray-700 mb-2">Domain</h4>
                    <p class="text-xl font-bold text-blue-600">${fullDomain}</p>
                    <p class="text-sm text-gray-500">${order.order_type === 'transfer' ? 'Transfer' : 'Registrierung'} - ${order.years} Jahr(e)</p>
                </div>
                <div>
                    <h4 class="font-semibold text-gray-700 mb-2">Betrag</h4>
                    <p class="text-xl font-bold text-green-600">${parseFloat(order.total_amount).toFixed(2)} €</p>
                </div>
            </div>

            <div class="border-t pt-4">
                <h4 class="font-semibold text-gray-700 mb-2">Kontaktdaten</h4>
                <div class="grid grid-cols-2 gap-2 text-sm">
                    ${contact.company ? `<div><span class="text-gray-500">Firma:</span> ${contact.company}</div>` : ''}
                    <div><span class="text-gray-500">Name:</span> ${contact.firstname || ''} ${contact.lastname || ''}</div>
                    <div><span class="text-gray-500">Straße:</span> ${contact.street || ''} ${contact.number || ''}</div>
                    <div><span class="text-gray-500">PLZ/Ort:</span> ${contact.postcode || ''} ${contact.city || ''}</div>
                    <div><span class="text-gray-500">Land:</span> ${contact.country || 'DE'}</div>
                    <div><span class="text-gray-500">E-Mail:</span> ${contact.email || ''}</div>
                    <div><span class="text-gray-500">Telefon:</span> ${contact.phone || ''}</div>
                </div>
            </div>

            <div class="border-t pt-4">
                <h4 class="font-semibold text-gray-700 mb-2">Technische Details</h4>
                <div class="grid grid-cols-2 gap-2 text-sm font-mono">
                    <div><span class="text-gray-500">Bestell-ID:</span> #${order.id}</div>
                    <div><span class="text-gray-500">Status:</span> ${order.status}</div>
                    <div><span class="text-gray-500">Zahlung:</span> ${order.stripe_payment_intent_id || order.mollie_payment_id || '-'}</div>
                    <div><span class="text-gray-500">Skrime ID:</span> ${order.skrime_order_id || '-'}</div>
                    ${order.auth_code ? `<div class="col-span-2"><span class="text-gray-500">Auth-Code:</span> ${order.auth_code}</div>` : ''}
                    ${order.error_message ? `<div class="col-span-2 text-red-600"><span class="text-gray-500">Fehler:</span> ${order.error_message}</div>` : ''}
                </div>
            </div>

            ${order.expires_at ? `
            <div class="border-t pt-4">
                <h4 class="font-semibold text-gray-700 mb-2">Gültigkeit</h4>
                <p class="text-sm">Läuft ab am: <strong>${new Date(order.expires_at).toLocaleDateString('de-DE')}</strong></p>
            </div>
            ` : ''}
        </div>
    `;

    document.getElementById('orderDetailsContent').innerHTML = content;
    document.getElementById('orderDetailsModal').classList.remove('hidden');
}

function closeDetailsModal() {
    document.getElementById('orderDetailsModal').classList.add('hidden');
}

async function registerAtSkrime(orderId, domain) {
    const confirmed = await customModal.confirm(
        `Möchten Sie die Domain "${domain}" jetzt bei Skrime registrieren?`,
        'Domain registrieren',
        { confirmText: 'Registrieren', cancelText: 'Abbrechen' }
    );

    if (!confirmed) return;

    // Show loading
    customModal.alert('Domain wird bei Skrime registriert...', 'Bitte warten');

    try {
        const response = await fetch('/api/admin/domain-register.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ order_id: orderId })
        });

        const text = await response.text();
        console.log('API Response:', response.status, text);

        if (!text) {
            throw new Error('Leere Antwort vom Server (Status: ' + response.status + ')');
        }

        let data;
        try {
            data = JSON.parse(text);
        } catch (e) {
            throw new Error('Ungültige JSON-Antwort: ' + text.substring(0, 200));
        }

        if (data.success) {
            await customModal.success(`Domain "${domain}" wurde erfolgreich bei Skrime registriert!`);
            location.reload();
        } else {
            await customModal.error('Fehler: ' + (data.error || 'Unbekannter Fehler'));
        }
    } catch (error) {
        console.error('Error:', error);
        await customModal.error('Fehler bei der Registrierung: ' + error.message);
    }
}

// Close modal on outside click
document.getElementById('orderDetailsModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeDetailsModal();
    }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>
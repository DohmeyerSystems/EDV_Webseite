<?php
requireAuth();
requireRole('admin');

$pageTitle = 'Domain-Verwaltung - Admin';
$pageDescription = 'Verwalten Sie Domain-Endungen und Preise';

$db = getDB();

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');

    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'add_tld':
            $tld = trim($_POST['tld'] ?? '');
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $priceYearly = floatval($_POST['price_yearly'] ?? 0);
            $priceTransfer = floatval($_POST['price_transfer'] ?? $priceYearly);
            $priceRenewal = floatval($_POST['price_renewal'] ?? $priceYearly);
            $category = $_POST['category'] ?? 'generic';
            $popular = isset($_POST['popular']) ? 1 : 0;

            // Ensure TLD starts with a dot
            if (!str_starts_with($tld, '.')) {
                $tld = '.' . $tld;
            }

            try {
                $db->execute(
                    "INSERT INTO domain_tlds (tld, name, description, price_yearly, price_transfer, price_renewal, category, popular) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                    [$tld, $name, $description, $priceYearly, $priceTransfer, $priceRenewal, $category, $popular]
                );
                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;

        case 'update_tld':
            $id = intval($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $priceYearly = floatval($_POST['price_yearly'] ?? 0);
            $priceTransfer = floatval($_POST['price_transfer'] ?? $priceYearly);
            $priceRenewal = floatval($_POST['price_renewal'] ?? $priceYearly);
            $category = $_POST['category'] ?? 'generic';
            $popular = isset($_POST['popular']) ? 1 : 0;
            $active = isset($_POST['active']) ? 1 : 0;

            try {
                $db->execute(
                    "UPDATE domain_tlds SET name = ?, description = ?, price_yearly = ?, price_transfer = ?, price_renewal = ?, category = ?, popular = ?, active = ?, updated_at = NOW() WHERE id = ?",
                    [$name, $description, $priceYearly, $priceTransfer, $priceRenewal, $category, $popular, $active, $id]
                );
                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;

        case 'delete_tld':
            $id = intval($_POST['id'] ?? 0);

            try {
                $db->execute("DELETE FROM domain_tlds WHERE id = ?", [$id]);
                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;

        case 'toggle_active':
            $id = intval($_POST['id'] ?? 0);
            $active = intval($_POST['active'] ?? 0);

            try {
                $db->execute("UPDATE domain_tlds SET active = ?, updated_at = NOW() WHERE id = ?", [$active, $id]);
                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;

        case 'toggle_popular':
            $id = intval($_POST['id'] ?? 0);
            $popular = intval($_POST['popular'] ?? 0);

            try {
                $db->execute("UPDATE domain_tlds SET popular = ?, updated_at = NOW() WHERE id = ?", [$popular, $id]);
                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;
    }
}

// Get all TLDs
$tlds = $db->fetchAll("SELECT * FROM domain_tlds ORDER BY category, tld");

// Get stats
$stats = [
    'total' => count($tlds),
    'active' => count(array_filter($tlds, fn($t) => $t['active'])),
    'popular' => count(array_filter($tlds, fn($t) => $t['popular'])),
];

// Category labels
$categoryLabels = [
    'generic' => 'Generisch',
    'country' => 'Länder',
    'business' => 'Business',
    'tech' => 'Technologie',
    'new' => 'Neue TLDs',
    'creative' => 'Kreativ',
    'entertainment' => 'Entertainment'
];

ob_start();
?>

<div class="max-w-7xl mx-auto px-4 py-8">
    <!-- Header -->
    <div class="flex items-center justify-between mb-8">
        <div>
            <h1 class="text-3xl font-bold text-gray-900">Domain-Verwaltung</h1>
            <p class="text-gray-600">Verwalten Sie Domain-Endungen und Preise</p>
        </div>
        <div class="flex gap-3">
            <a href="/admin/domain-orders" class="px-6 py-3 bg-blue-600 text-white rounded-xl font-semibold hover:bg-blue-700 shadow-lg">
                <i class="fas fa-shopping-cart mr-2"></i>
                Bestellungen
            </a>
            <button onclick="openAddModal()"
                    class="px-6 py-3 bg-gradient-to-r from-orange-500 to-orange-600 text-white rounded-xl font-semibold hover:from-orange-600 hover:to-orange-700 shadow-lg">
                <i class="fas fa-plus mr-2"></i>
                Neue TLD hinzufügen
            </button>
        </div>
    </div>

    <!-- Stats -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
        <div class="bg-white rounded-xl shadow-lg p-6 border-l-4 border-blue-500">
            <div class="flex items-center">
                <div class="p-3 bg-blue-100 rounded-xl">
                    <i class="fas fa-globe text-blue-600 text-xl"></i>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Gesamt TLDs</h3>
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
                    <h3 class="text-sm font-medium text-gray-500">Aktiv</h3>
                    <p class="text-2xl font-bold text-gray-900"><?= $stats['active'] ?></p>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-xl shadow-lg p-6 border-l-4 border-yellow-500">
            <div class="flex items-center">
                <div class="p-3 bg-yellow-100 rounded-xl">
                    <i class="fas fa-star text-yellow-600 text-xl"></i>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Beliebt</h3>
                    <p class="text-2xl font-bold text-gray-900"><?= $stats['popular'] ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- TLD Table -->
    <div class="bg-white shadow-xl rounded-xl overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 bg-gradient-to-r from-orange-500 to-orange-600">
            <h2 class="text-lg font-bold text-white">
                <i class="fas fa-list mr-2"></i>
                Alle Domain-Endungen
            </h2>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">TLD</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Name</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Kategorie</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Preis/Jahr</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Transfer</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Verlängerung</th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Beliebt</th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Aktiv</th>
                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Aktionen</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php foreach ($tlds as $tld): ?>
                        <tr class="hover:bg-orange-50 transition-colors <?= !$tld['active'] ? 'opacity-50' : '' ?>">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="text-lg font-bold text-blue-600"><?= htmlspecialchars($tld['tld']) ?></span>
                            </td>
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900"><?= htmlspecialchars($tld['name']) ?></div>
                                <div class="text-xs text-gray-500 truncate max-w-xs"><?= htmlspecialchars($tld['description']) ?></div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="px-3 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-700">
                                    <?= htmlspecialchars($categoryLabels[$tld['category']] ?? $tld['category']) ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="text-lg font-bold text-gray-900"><?= number_format($tld['price_yearly'], 2) ?>€</span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                <?= number_format($tld['price_transfer'] ?? $tld['price_yearly'], 2) ?>€
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                <?= number_format($tld['price_renewal'] ?? $tld['price_yearly'], 2) ?>€
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                <button onclick="togglePopular(<?= $tld['id'] ?>, <?= $tld['popular'] ? '0' : '1' ?>)"
                                        class="p-2 rounded-lg transition-colors <?= $tld['popular'] ? 'bg-yellow-100 text-yellow-600' : 'bg-gray-100 text-gray-400' ?>">
                                    <i class="fas fa-star"></i>
                                </button>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                <button onclick="toggleActive(<?= $tld['id'] ?>, <?= $tld['active'] ? '0' : '1' ?>)"
                                        class="p-2 rounded-lg transition-colors <?= $tld['active'] ? 'bg-green-100 text-green-600' : 'bg-red-100 text-red-600' ?>">
                                    <i class="fas <?= $tld['active'] ? 'fa-check' : 'fa-times' ?>"></i>
                                </button>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                <button onclick='openEditModal(<?= json_encode($tld) ?>)'
                                        class="p-2 bg-blue-100 text-blue-600 rounded-lg hover:bg-blue-200 transition-colors mr-1">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button onclick="deleteTld(<?= $tld['id'] ?>, '<?= htmlspecialchars($tld['tld']) ?>')"
                                        class="p-2 bg-red-100 text-red-600 rounded-lg hover:bg-red-200 transition-colors">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add/Edit TLD Modal -->
<div id="tldModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full max-h-[90vh] overflow-y-auto">
        <div class="p-6 border-b border-gray-200 flex items-center justify-between">
            <h3 id="modalTitle" class="text-xl font-bold text-gray-900">TLD hinzufügen</h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times text-2xl"></i>
            </button>
        </div>

        <form id="tldForm" class="p-6">
            <input type="hidden" id="tld-id" name="id">
            <input type="hidden" id="tld-action" name="action" value="add_tld">

            <div class="space-y-4">
                <div id="tld-input-container">
                    <label class="block text-sm font-semibold text-gray-700 mb-2">TLD *</label>
                    <input type="text" id="tld-tld" name="tld" required
                           class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-orange-500 focus:ring-2 focus:ring-orange-200"
                           placeholder=".de">
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Name *</label>
                    <input type="text" id="tld-name" name="name" required
                           class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-orange-500 focus:ring-2 focus:ring-orange-200"
                           placeholder="Deutschland">
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Beschreibung</label>
                    <textarea id="tld-description" name="description" rows="2"
                              class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-orange-500 focus:ring-2 focus:ring-orange-200"
                              placeholder="Beschreibung der Domain-Endung..."></textarea>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Kategorie</label>
                    <select id="tld-category" name="category"
                            class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-orange-500 focus:ring-2 focus:ring-orange-200">
                        <?php foreach ($categoryLabels as $key => $label): ?>
                            <option value="<?= $key ?>"><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grid grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Preis/Jahr *</label>
                        <input type="number" id="tld-price-yearly" name="price_yearly" step="0.01" min="0" required
                               class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-orange-500 focus:ring-2 focus:ring-orange-200"
                               placeholder="9.99">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Transfer</label>
                        <input type="number" id="tld-price-transfer" name="price_transfer" step="0.01" min="0"
                               class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-orange-500 focus:ring-2 focus:ring-orange-200"
                               placeholder="9.99">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Verlängerung</label>
                        <input type="number" id="tld-price-renewal" name="price_renewal" step="0.01" min="0"
                               class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-orange-500 focus:ring-2 focus:ring-orange-200"
                               placeholder="9.99">
                    </div>
                </div>

                <div class="flex gap-6">
                    <label class="flex items-center">
                        <input type="checkbox" id="tld-popular" name="popular" class="w-5 h-5 text-orange-600 border-2 border-gray-300 rounded focus:ring-orange-500">
                        <span class="ml-2 text-sm font-medium text-gray-700">Beliebt</span>
                    </label>
                    <label class="flex items-center" id="active-checkbox-container">
                        <input type="checkbox" id="tld-active" name="active" class="w-5 h-5 text-orange-600 border-2 border-gray-300 rounded focus:ring-orange-500" checked>
                        <span class="ml-2 text-sm font-medium text-gray-700">Aktiv</span>
                    </label>
                </div>
            </div>

            <div class="mt-6 flex gap-3">
                <button type="button" onclick="closeModal()"
                        class="flex-1 px-6 py-3 bg-gray-200 text-gray-700 rounded-lg font-semibold hover:bg-gray-300">
                    Abbrechen
                </button>
                <button type="submit"
                        class="flex-1 px-6 py-3 bg-gradient-to-r from-orange-500 to-orange-600 text-white rounded-lg font-semibold hover:from-orange-600 hover:to-orange-700 shadow-lg">
                    <i class="fas fa-save mr-2"></i>
                    Speichern
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openAddModal() {
    document.getElementById('modalTitle').textContent = 'Neue TLD hinzufügen';
    document.getElementById('tld-action').value = 'add_tld';
    document.getElementById('tld-id').value = '';
    document.getElementById('tldForm').reset();
    document.getElementById('tld-input-container').style.display = 'block';
    document.getElementById('active-checkbox-container').style.display = 'none';
    document.getElementById('tld-active').checked = true;
    document.getElementById('tldModal').classList.remove('hidden');
}

function openEditModal(tld) {
    document.getElementById('modalTitle').textContent = 'TLD bearbeiten: ' + tld.tld;
    document.getElementById('tld-action').value = 'update_tld';
    document.getElementById('tld-id').value = tld.id;
    document.getElementById('tld-tld').value = tld.tld;
    document.getElementById('tld-name').value = tld.name;
    document.getElementById('tld-description').value = tld.description || '';
    document.getElementById('tld-category').value = tld.category;
    document.getElementById('tld-price-yearly').value = tld.price_yearly;
    document.getElementById('tld-price-transfer').value = tld.price_transfer || '';
    document.getElementById('tld-price-renewal').value = tld.price_renewal || '';
    document.getElementById('tld-popular').checked = tld.popular == 1;
    document.getElementById('tld-active').checked = tld.active == 1;
    document.getElementById('tld-input-container').style.display = 'none';
    document.getElementById('active-checkbox-container').style.display = 'flex';
    document.getElementById('tldModal').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('tldModal').classList.add('hidden');
}

document.getElementById('tldForm').addEventListener('submit', function(e) {
    e.preventDefault();

    const formData = new FormData(this);

    fetch('/admin/domains', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            customModal.success('TLD erfolgreich gespeichert!').then(() => {
                location.reload();
            });
        } else {
            customModal.error('Fehler: ' + (data.error || 'Unbekannter Fehler'));
        }
    })
    .catch(error => {
        console.error('Error:', error);
        customModal.error('Fehler beim Speichern');
    });
});

function toggleActive(id, active) {
    const formData = new FormData();
    formData.append('action', 'toggle_active');
    formData.append('id', id);
    formData.append('active', active);

    fetch('/admin/domains', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            customModal.error('Fehler beim Aktualisieren');
        }
    });
}

function togglePopular(id, popular) {
    const formData = new FormData();
    formData.append('action', 'toggle_popular');
    formData.append('id', id);
    formData.append('popular', popular);

    fetch('/admin/domains', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            customModal.error('Fehler beim Aktualisieren');
        }
    });
}

async function deleteTld(id, tld) {
    const confirmed = await customModal.confirm(
        `Möchten Sie die TLD "${tld}" wirklich löschen?`,
        'TLD löschen',
        { confirmText: 'Löschen', cancelText: 'Abbrechen' }
    );

    if (!confirmed) return;

    const formData = new FormData();
    formData.append('action', 'delete_tld');
    formData.append('id', id);

    fetch('/admin/domains', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            customModal.success('TLD erfolgreich gelöscht!').then(() => {
                location.reload();
            });
        } else {
            customModal.error('Fehler: ' + (data.error || 'Unbekannter Fehler'));
        }
    });
}

// Close modal on outside click
document.getElementById('tldModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeModal();
    }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>
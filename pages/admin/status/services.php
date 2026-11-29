<?php
requireAuth();
requireRole('admin');

require_once __DIR__ . '/../../../includes/StatusService.php';

$statusService = new StatusService();
$db = getDB();

$message = '';
$messageType = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        try {
            $data = [
                'name' => $_POST['name'] ?? '',
                'description' => $_POST['description'] ?? '',
                'category' => $_POST['category'] ?? 'core',
                'check_type' => $_POST['check_type'] ?? 'manual',
                'check_url' => $_POST['check_url'] ?? null,
                'check_interval' => intval($_POST['check_interval'] ?? 60),
                'timeout' => intval($_POST['timeout'] ?? 30),
                'expected_status_code' => intval($_POST['expected_status_code'] ?? 200),
                'is_public' => isset($_POST['is_public']),
                'is_active' => isset($_POST['is_active']),
                'display_order' => intval($_POST['display_order'] ?? 0)
            ];

            $statusService->createService($data);
            $message = 'Dienst erfolgreich erstellt.';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Fehler beim Erstellen: ' . $e->getMessage();
            $messageType = 'error';
        }
    }

    if ($action === 'update') {
        try {
            $id = intval($_POST['id'] ?? 0);
            $data = [
                'name' => $_POST['name'] ?? '',
                'description' => $_POST['description'] ?? '',
                'category' => $_POST['category'] ?? 'core',
                'check_type' => $_POST['check_type'] ?? 'manual',
                'check_url' => $_POST['check_url'] ?? null,
                'check_interval' => intval($_POST['check_interval'] ?? 60),
                'timeout' => intval($_POST['timeout'] ?? 30),
                'expected_status_code' => intval($_POST['expected_status_code'] ?? 200),
                'is_public' => isset($_POST['is_public']) ? 1 : 0,
                'is_active' => isset($_POST['is_active']) ? 1 : 0,
                'display_order' => intval($_POST['display_order'] ?? 0)
            ];

            $statusService->updateService($id, $data);
            $message = 'Dienst erfolgreich aktualisiert.';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Fehler beim Aktualisieren: ' . $e->getMessage();
            $messageType = 'error';
        }
    }

    if ($action === 'delete') {
        try {
            $id = intval($_POST['id'] ?? 0);
            $statusService->deleteService($id);
            $message = 'Dienst erfolgreich gelöscht.';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Fehler beim Löschen: ' . $e->getMessage();
            $messageType = 'error';
        }
    }

    if ($action === 'update_status') {
        try {
            $id = intval($_POST['id'] ?? 0);
            $status = $_POST['status'] ?? 'operational';
            $statusService->updateServiceStatus($id, $status);
            $message = 'Status erfolgreich aktualisiert.';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Fehler beim Aktualisieren: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}

// Get all services
$services = $statusService->getAllServices(false, false);

$categoryLabels = [
    'core' => 'Kernsysteme',
    'infrastructure' => 'Infrastruktur',
    'integrations' => 'Integrationen',
    'other' => 'Sonstige'
];

$checkTypeLabels = [
    'http' => 'HTTP Check',
    'ping' => 'Ping',
    'tcp' => 'TCP Port',
    'manual' => 'Manuell'
];

$pageTitle = 'Dienste verwalten - Status Admin';
$pageDescription = 'Verwaltung der überwachten Dienste';

ob_start();
?>

<!-- Header -->
<div class="mb-8">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="flex items-center mb-2">
                <a href="/admin/status" class="text-gray-500 hover:text-gray-700 mr-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                </a>
                <h1 class="text-3xl md:text-4xl font-bold text-gray-900">
                    Dienste <span class="bg-gradient-to-r from-admin-600 to-admin-700 bg-clip-text text-transparent">verwalten</span>
                </h1>
            </div>
            <p class="text-gray-600">Überwachte Services konfigurieren und verwalten</p>
        </div>
        <button onclick="openCreateModal()" class="mt-4 sm:mt-0 inline-flex items-center px-4 py-2 bg-admin-600 text-white rounded-lg hover:bg-admin-700 transition-colors">
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
            </svg>
            Neuer Dienst
        </button>
    </div>
</div>

<!-- Message -->
<?php if ($message): ?>
    <div class="mb-6 p-4 rounded-lg <?php echo $messageType === 'success' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>">
        <?php echo htmlspecialchars($message); ?>
    </div>
<?php endif; ?>

<!-- Services Table -->
<div class="bg-white rounded-2xl shadow-xl border border-gray-100 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="min-w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="text-left py-4 px-6 text-xs font-semibold text-gray-500 uppercase tracking-wider">Dienst</th>
                    <th class="text-left py-4 px-6 text-xs font-semibold text-gray-500 uppercase tracking-wider">Kategorie</th>
                    <th class="text-left py-4 px-6 text-xs font-semibold text-gray-500 uppercase tracking-wider">Check-Typ</th>
                    <th class="text-left py-4 px-6 text-xs font-semibold text-gray-500 uppercase tracking-wider">Status</th>
                    <th class="text-left py-4 px-6 text-xs font-semibold text-gray-500 uppercase tracking-wider">Uptime</th>
                    <th class="text-left py-4 px-6 text-xs font-semibold text-gray-500 uppercase tracking-wider">Letzter Check</th>
                    <th class="text-center py-4 px-6 text-xs font-semibold text-gray-500 uppercase tracking-wider">Sichtbar</th>
                    <th class="text-right py-4 px-6 text-xs font-semibold text-gray-500 uppercase tracking-wider">Aktionen</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php if (empty($services)): ?>
                    <tr>
                        <td colspan="8" class="text-center py-12 text-gray-500">
                            <svg class="w-12 h-12 mx-auto text-gray-300 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01"></path>
                            </svg>
                            <p>Keine Dienste vorhanden</p>
                            <button onclick="openCreateModal()" class="mt-4 text-admin-600 hover:text-admin-700 font-medium">
                                Ersten Dienst erstellen
                            </button>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($services as $service): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="py-4 px-6">
                                <div class="flex items-center">
                                    <div class="w-3 h-3 rounded-full mr-3 <?php
                                        echo match($service['current_status']) {
                                            'operational' => 'bg-green-500',
                                            'degraded' => 'bg-yellow-500',
                                            'partial_outage' => 'bg-orange-500',
                                            'major_outage' => 'bg-red-500',
                                            'maintenance' => 'bg-blue-500',
                                            default => 'bg-gray-500'
                                        };
                                    ?>"></div>
                                    <div>
                                        <p class="font-semibold text-gray-900"><?php echo htmlspecialchars($service['name']); ?></p>
                                        <?php if ($service['description']): ?>
                                            <p class="text-sm text-gray-500"><?php echo htmlspecialchars(substr($service['description'], 0, 50)); ?></p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td class="py-4 px-6">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">
                                    <?php echo $categoryLabels[$service['category']] ?? $service['category']; ?>
                                </span>
                            </td>
                            <td class="py-4 px-6 text-gray-600">
                                <?php echo $checkTypeLabels[$service['check_type']] ?? $service['check_type']; ?>
                            </td>
                            <td class="py-4 px-6">
                                <select onchange="updateStatus(<?php echo $service['id']; ?>, this.value)" class="text-sm rounded-lg border-gray-300 focus:ring-admin-500 focus:border-admin-500 <?php
                                    echo match($service['current_status']) {
                                        'operational' => 'bg-green-50 text-green-700',
                                        'degraded' => 'bg-yellow-50 text-yellow-700',
                                        'partial_outage' => 'bg-orange-50 text-orange-700',
                                        'major_outage' => 'bg-red-50 text-red-700',
                                        'maintenance' => 'bg-blue-50 text-blue-700',
                                        default => 'bg-gray-50 text-gray-700'
                                    };
                                ?>">
                                    <?php foreach (StatusService::STATUS_LABELS as $status => $label): ?>
                                        <option value="<?php echo $status; ?>" <?php echo $service['current_status'] === $status ? 'selected' : ''; ?>>
                                            <?php echo $label; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td class="py-4 px-6">
                                <span class="font-medium"><?php echo number_format($service['uptime_percentage'] ?? 100, 2); ?>%</span>
                            </td>
                            <td class="py-4 px-6 text-gray-600 text-sm">
                                <?php echo $service['last_check_at'] ? date('d.m.Y H:i', strtotime($service['last_check_at'])) : '-'; ?>
                            </td>
                            <td class="py-4 px-6 text-center">
                                <?php if ($service['is_public']): ?>
                                    <span class="inline-flex items-center justify-center w-6 h-6 bg-green-100 rounded-full">
                                        <svg class="w-4 h-4 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                        </svg>
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center justify-center w-6 h-6 bg-gray-100 rounded-full">
                                        <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                        </svg>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="py-4 px-6 text-right">
                                <div class="flex items-center justify-end space-x-2">
                                    <button onclick='openEditModal(<?php echo json_encode($service); ?>)' class="p-2 text-gray-400 hover:text-admin-600 transition-colors" title="Bearbeiten">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                        </svg>
                                    </button>
                                    <button onclick="deleteService(<?php echo $service['id']; ?>, '<?php echo htmlspecialchars($service['name'], ENT_QUOTES); ?>')" class="p-2 text-gray-400 hover:text-red-600 transition-colors" title="Löschen">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                        </svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Create/Edit Modal -->
<div id="serviceModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
        <form id="serviceForm" method="POST">
            <input type="hidden" name="action" id="formAction" value="create">
            <input type="hidden" name="id" id="serviceId" value="">

            <div class="p-6 border-b border-gray-200">
                <div class="flex items-center justify-between">
                    <h3 id="modalTitle" class="text-xl font-bold text-gray-900">Neuen Dienst erstellen</h3>
                    <button type="button" onclick="closeModal()" class="text-gray-400 hover:text-gray-600">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
            </div>

            <div class="p-6 space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Name *</label>
                        <input type="text" name="name" id="serviceName" required
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Kategorie</label>
                        <select name="category" id="serviceCategory"
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                            <option value="core">Kernsysteme</option>
                            <option value="infrastructure">Infrastruktur</option>
                            <option value="integrations">Integrationen</option>
                            <option value="other">Sonstige</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Beschreibung</label>
                    <textarea name="description" id="serviceDescription" rows="2"
                              class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500"></textarea>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Check-Typ</label>
                        <select name="check_type" id="serviceCheckType" onchange="toggleCheckUrl()"
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                            <option value="manual">Manuell</option>
                            <option value="http">HTTP Check</option>
                            <option value="ping">Ping</option>
                            <option value="tcp">TCP Port</option>
                        </select>
                    </div>
                    <div id="checkUrlContainer" class="hidden">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Check URL</label>
                        <input type="url" name="check_url" id="serviceCheckUrl"
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500"
                               placeholder="https://example.com">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Check-Intervall (Sek.)</label>
                        <input type="number" name="check_interval" id="serviceCheckInterval" value="60" min="10"
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Timeout (Sek.)</label>
                        <input type="number" name="timeout" id="serviceTimeout" value="30" min="1"
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Erwarteter HTTP Code</label>
                        <input type="number" name="expected_status_code" id="serviceExpectedCode" value="200"
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Anzeigereihenfolge</label>
                    <input type="number" name="display_order" id="serviceDisplayOrder" value="0"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                </div>

                <div class="flex items-center space-x-6">
                    <label class="flex items-center">
                        <input type="checkbox" name="is_active" id="serviceIsActive" checked
                               class="w-4 h-4 text-admin-600 border-gray-300 rounded focus:ring-admin-500">
                        <span class="ml-2 text-gray-700">Aktiv</span>
                    </label>
                    <label class="flex items-center">
                        <input type="checkbox" name="is_public" id="serviceIsPublic" checked
                               class="w-4 h-4 text-admin-600 border-gray-300 rounded focus:ring-admin-500">
                        <span class="ml-2 text-gray-700">Öffentlich sichtbar</span>
                    </label>
                </div>
            </div>

            <div class="p-6 border-t border-gray-200 flex justify-end space-x-4">
                <button type="button" onclick="closeModal()" class="px-4 py-2 text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors">
                    Abbrechen
                </button>
                <button type="submit" class="px-4 py-2 text-white bg-admin-600 rounded-lg hover:bg-admin-700 transition-colors">
                    Speichern
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full">
        <form method="POST">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" id="deleteServiceId" value="">

            <div class="p-6">
                <div class="flex items-center justify-center w-12 h-12 mx-auto bg-red-100 rounded-full mb-4">
                    <svg class="w-6 h-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                    </svg>
                </div>
                <h3 class="text-lg font-bold text-gray-900 text-center mb-2">Dienst löschen</h3>
                <p class="text-gray-600 text-center">
                    Möchten Sie den Dienst "<span id="deleteServiceName" class="font-medium"></span>" wirklich löschen?
                    Diese Aktion kann nicht rückgängig gemacht werden.
                </p>
            </div>

            <div class="p-6 border-t border-gray-200 flex justify-end space-x-4">
                <button type="button" onclick="closeDeleteModal()" class="px-4 py-2 text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors">
                    Abbrechen
                </button>
                <button type="submit" class="px-4 py-2 text-white bg-red-600 rounded-lg hover:bg-red-700 transition-colors">
                    Löschen
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Status Update Form (Hidden) -->
<form id="statusForm" method="POST" class="hidden">
    <input type="hidden" name="action" value="update_status">
    <input type="hidden" name="id" id="statusServiceId" value="">
    <input type="hidden" name="status" id="statusValue" value="">
</form>

<script>
function openCreateModal() {
    document.getElementById('formAction').value = 'create';
    document.getElementById('modalTitle').textContent = 'Neuen Dienst erstellen';
    document.getElementById('serviceForm').reset();
    document.getElementById('serviceId').value = '';
    toggleCheckUrl();
    document.getElementById('serviceModal').classList.remove('hidden');
}

function openEditModal(service) {
    document.getElementById('formAction').value = 'update';
    document.getElementById('modalTitle').textContent = 'Dienst bearbeiten';
    document.getElementById('serviceId').value = service.id;
    document.getElementById('serviceName').value = service.name;
    document.getElementById('serviceDescription').value = service.description || '';
    document.getElementById('serviceCategory').value = service.category;
    document.getElementById('serviceCheckType').value = service.check_type;
    document.getElementById('serviceCheckUrl').value = service.check_url || '';
    document.getElementById('serviceCheckInterval').value = service.check_interval;
    document.getElementById('serviceTimeout').value = service.timeout;
    document.getElementById('serviceExpectedCode').value = service.expected_status_code;
    document.getElementById('serviceDisplayOrder').value = service.display_order;
    document.getElementById('serviceIsActive').checked = service.is_active == 1;
    document.getElementById('serviceIsPublic').checked = service.is_public == 1;
    toggleCheckUrl();
    document.getElementById('serviceModal').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('serviceModal').classList.add('hidden');
}

function toggleCheckUrl() {
    const checkType = document.getElementById('serviceCheckType').value;
    const container = document.getElementById('checkUrlContainer');
    if (checkType !== 'manual') {
        container.classList.remove('hidden');
    } else {
        container.classList.add('hidden');
    }
}

function deleteService(id, name) {
    document.getElementById('deleteServiceId').value = id;
    document.getElementById('deleteServiceName').textContent = name;
    document.getElementById('deleteModal').classList.remove('hidden');
}

function closeDeleteModal() {
    document.getElementById('deleteModal').classList.add('hidden');
}

function updateStatus(id, status) {
    document.getElementById('statusServiceId').value = id;
    document.getElementById('statusValue').value = status;
    document.getElementById('statusForm').submit();
}

// Close modal on outside click
document.getElementById('serviceModal').addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});
document.getElementById('deleteModal').addEventListener('click', function(e) {
    if (e.target === this) closeDeleteModal();
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../../templates/admin-layout.php';
?>
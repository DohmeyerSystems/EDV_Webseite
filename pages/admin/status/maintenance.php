<?php
requireAuth();
requireRole('admin');

require_once __DIR__ . '/../../../includes/StatusService.php';

$statusService = new StatusService();
$db = getDB();
$user = getCurrentUser();

$message = '';
$messageType = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        try {
            $data = [
                'title' => $_POST['title'] ?? '',
                'description' => $_POST['description'] ?? '',
                'status' => $_POST['status'] ?? 'scheduled',
                'scheduled_start' => $_POST['scheduled_start'] ?? '',
                'scheduled_end' => $_POST['scheduled_end'] ?? '',
                'is_public' => isset($_POST['is_public']),
                'notify_subscribers' => isset($_POST['notify_subscribers']),
                'auto_update_status' => isset($_POST['auto_update_status'])
            ];

            $serviceIds = $_POST['services'] ?? [];
            $statusService->createMaintenance($data, $serviceIds, $user['id']);
            $message = 'Wartung erfolgreich erstellt.';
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
                'title' => $_POST['title'] ?? '',
                'description' => $_POST['description'] ?? '',
                'status' => $_POST['status'] ?? 'scheduled',
                'scheduled_start' => $_POST['scheduled_start'] ?? '',
                'scheduled_end' => $_POST['scheduled_end'] ?? '',
                'is_public' => isset($_POST['is_public']) ? 1 : 0
            ];

            $statusService->updateMaintenance($id, $data, $user['id']);
            $message = 'Wartung erfolgreich aktualisiert.';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Fehler beim Aktualisieren: ' . $e->getMessage();
            $messageType = 'error';
        }
    }

    if ($action === 'start') {
        try {
            $id = intval($_POST['id'] ?? 0);
            $statusService->updateMaintenance($id, ['status' => 'in_progress'], $user['id']);
            $message = 'Wartung gestartet.';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Fehler: ' . $e->getMessage();
            $messageType = 'error';
        }
    }

    if ($action === 'complete') {
        try {
            $id = intval($_POST['id'] ?? 0);
            $statusService->updateMaintenance($id, ['status' => 'completed'], $user['id']);
            $message = 'Wartung abgeschlossen.';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Fehler: ' . $e->getMessage();
            $messageType = 'error';
        }
    }

    if ($action === 'cancel') {
        try {
            $id = intval($_POST['id'] ?? 0);
            $statusService->updateMaintenance($id, ['status' => 'cancelled'], $user['id']);
            $message = 'Wartung abgebrochen.';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Fehler: ' . $e->getMessage();
            $messageType = 'error';
        }
    }

    if ($action === 'delete') {
        try {
            $id = intval($_POST['id'] ?? 0);
            $statusService->deleteMaintenance($id);
            $message = 'Wartung erfolgreich gelöscht.';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Fehler beim Löschen: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}

// Get all maintenance
$showCompleted = isset($_GET['show_completed']);
$maintenanceList = $statusService->getAllMaintenance($showCompleted, 100);

// Get all services for selection
$services = $statusService->getAllServices(true, false);

$pageTitle = 'Wartungen verwalten - Status Admin';
$pageDescription = 'Verwaltung von geplanten Wartungsarbeiten';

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
                    Wartungen <span class="bg-gradient-to-r from-admin-600 to-admin-700 bg-clip-text text-transparent">verwalten</span>
                </h1>
            </div>
            <p class="text-gray-600">Geplante Wartungsarbeiten erstellen und verwalten</p>
        </div>
        <div class="flex items-center space-x-4 mt-4 sm:mt-0">
            <a href="?<?php echo $showCompleted ? '' : 'show_completed=1'; ?>" class="inline-flex items-center px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition-colors">
                <?php echo $showCompleted ? 'Aktive anzeigen' : 'Alle anzeigen'; ?>
            </a>
            <button onclick="openCreateModal()" class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                </svg>
                Wartung planen
            </button>
        </div>
    </div>
</div>

<!-- Message -->
<?php if ($message): ?>
    <div class="mb-6 p-4 rounded-lg <?php echo $messageType === 'success' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>">
        <?php echo htmlspecialchars($message); ?>
    </div>
<?php endif; ?>

<!-- Maintenance List -->
<div class="space-y-6">
    <?php if (empty($maintenanceList)): ?>
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-12 text-center">
            <svg class="w-16 h-16 mx-auto text-blue-500 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
            </svg>
            <h3 class="text-xl font-bold text-gray-900 mb-2">Keine Wartungen geplant</h3>
            <p class="text-gray-500 mb-4">Es sind keine Wartungsarbeiten anstehend.</p>
            <button onclick="openCreateModal()" class="text-admin-600 hover:text-admin-700 font-medium">
                Wartung planen
            </button>
        </div>
    <?php else: ?>
        <?php foreach ($maintenanceList as $maintenance): ?>
            <?php
            $maintenanceServices = $statusService->getMaintenanceServices($maintenance['id']);
            $isUpcoming = strtotime($maintenance['scheduled_start']) > time();
            $isActive = $maintenance['status'] === 'in_progress';
            ?>
            <div class="bg-white rounded-2xl shadow-xl border border-gray-100 overflow-hidden">
                <!-- Maintenance Header -->
                <div class="p-6 border-b border-gray-200 <?php echo $isActive ? 'bg-blue-50' : ''; ?>">
                    <div class="flex flex-col md:flex-row md:items-center md:justify-between">
                        <div class="flex items-start">
                            <div class="w-10 h-10 rounded-lg flex items-center justify-center mr-4 <?php
                                echo match($maintenance['status']) {
                                    'scheduled' => 'bg-blue-100 text-blue-600',
                                    'in_progress' => 'bg-yellow-100 text-yellow-600',
                                    'completed' => 'bg-green-100 text-green-600',
                                    'cancelled' => 'bg-gray-100 text-gray-600',
                                    default => 'bg-gray-100 text-gray-600'
                                };
                            ?>">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-lg font-bold text-gray-900"><?php echo htmlspecialchars($maintenance['title']); ?></h3>
                                <div class="flex flex-wrap items-center gap-2 mt-2">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php
                                        echo match($maintenance['status']) {
                                            'scheduled' => 'bg-blue-100 text-blue-800',
                                            'in_progress' => 'bg-yellow-100 text-yellow-800',
                                            'completed' => 'bg-green-100 text-green-800',
                                            'cancelled' => 'bg-gray-100 text-gray-800',
                                            default => 'bg-gray-100 text-gray-800'
                                        };
                                    ?>">
                                        <?php echo StatusService::MAINTENANCE_STATUS_LABELS[$maintenance['status']] ?? $maintenance['status']; ?>
                                    </span>
                                    <?php if ($maintenance['affected_services']): ?>
                                        <span class="text-sm text-gray-500">
                                            Betrifft: <?php echo htmlspecialchars($maintenance['affected_services']); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center space-x-2 mt-4 md:mt-0">
                            <?php if ($maintenance['status'] === 'scheduled'): ?>
                                <form method="POST" class="inline">
                                    <input type="hidden" name="action" value="start">
                                    <input type="hidden" name="id" value="<?php echo $maintenance['id']; ?>">
                                    <button type="submit" class="px-3 py-1 bg-yellow-500 text-white rounded-lg hover:bg-yellow-600 transition-colors text-sm">
                                        Starten
                                    </button>
                                </form>
                            <?php endif; ?>
                            <?php if ($maintenance['status'] === 'in_progress'): ?>
                                <form method="POST" class="inline">
                                    <input type="hidden" name="action" value="complete">
                                    <input type="hidden" name="id" value="<?php echo $maintenance['id']; ?>">
                                    <button type="submit" class="px-3 py-1 bg-green-500 text-white rounded-lg hover:bg-green-600 transition-colors text-sm">
                                        Abschließen
                                    </button>
                                </form>
                            <?php endif; ?>
                            <?php if (in_array($maintenance['status'], ['scheduled', 'in_progress'])): ?>
                                <form method="POST" class="inline">
                                    <input type="hidden" name="action" value="cancel">
                                    <input type="hidden" name="id" value="<?php echo $maintenance['id']; ?>">
                                    <button type="submit" class="px-3 py-1 bg-gray-500 text-white rounded-lg hover:bg-gray-600 transition-colors text-sm">
                                        Abbrechen
                                    </button>
                                </form>
                            <?php endif; ?>
                            <button onclick='openEditModal(<?php echo json_encode($maintenance); ?>)' class="p-2 text-gray-400 hover:text-admin-600 transition-colors" title="Bearbeiten">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                </svg>
                            </button>
                            <button onclick="deleteMaintenance(<?php echo $maintenance['id']; ?>, '<?php echo htmlspecialchars($maintenance['title'], ENT_QUOTES); ?>')" class="p-2 text-gray-400 hover:text-red-600 transition-colors" title="Löschen">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Schedule Info -->
                <div class="p-6 bg-gray-50 border-b border-gray-200">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <p class="text-sm text-gray-500">Geplanter Start</p>
                            <p class="font-medium text-gray-900"><?php echo date('d.m.Y H:i', strtotime($maintenance['scheduled_start'])); ?> Uhr</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">Geplantes Ende</p>
                            <p class="font-medium text-gray-900"><?php echo date('d.m.Y H:i', strtotime($maintenance['scheduled_end'])); ?> Uhr</p>
                        </div>
                        <?php if ($maintenance['actual_start']): ?>
                            <div>
                                <p class="text-sm text-gray-500">Tatsächlicher Start</p>
                                <p class="font-medium text-gray-900"><?php echo date('d.m.Y H:i', strtotime($maintenance['actual_start'])); ?> Uhr</p>
                            </div>
                        <?php endif; ?>
                        <?php if ($maintenance['actual_end']): ?>
                            <div>
                                <p class="text-sm text-gray-500">Tatsächliches Ende</p>
                                <p class="font-medium text-gray-900"><?php echo date('d.m.Y H:i', strtotime($maintenance['actual_end'])); ?> Uhr</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Description -->
                <?php if ($maintenance['description']): ?>
                    <div class="p-6">
                        <p class="text-gray-700 whitespace-pre-wrap"><?php echo nl2br(htmlspecialchars($maintenance['description'])); ?></p>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Create Modal -->
<div id="createModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
        <form method="POST">
            <input type="hidden" name="action" value="create">

            <div class="p-6 border-b border-gray-200">
                <div class="flex items-center justify-between">
                    <h3 class="text-xl font-bold text-gray-900">Wartung planen</h3>
                    <button type="button" onclick="closeCreateModal()" class="text-gray-400 hover:text-gray-600">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
            </div>

            <div class="p-6 space-y-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Titel *</label>
                    <input type="text" name="title" required
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500"
                           placeholder="z.B. Datenbank-Update">
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Geplanter Start *</label>
                        <input type="datetime-local" name="scheduled_start" required
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Geplantes Ende *</label>
                        <input type="datetime-local" name="scheduled_end" required
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Betroffene Dienste</label>
                    <div class="grid grid-cols-2 gap-2 max-h-40 overflow-y-auto p-3 bg-gray-50 rounded-lg">
                        <?php foreach ($services as $service): ?>
                            <label class="flex items-center">
                                <input type="checkbox" name="services[]" value="<?php echo $service['id']; ?>"
                                       class="w-4 h-4 text-admin-600 border-gray-300 rounded focus:ring-admin-500">
                                <span class="ml-2 text-sm text-gray-700"><?php echo htmlspecialchars($service['name']); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Beschreibung *</label>
                    <textarea name="description" rows="4" required
                              class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500"
                              placeholder="Was wird gewartet und warum..."></textarea>
                </div>

                <div class="flex flex-wrap items-center gap-6">
                    <label class="flex items-center">
                        <input type="checkbox" name="is_public" checked
                               class="w-4 h-4 text-admin-600 border-gray-300 rounded focus:ring-admin-500">
                        <span class="ml-2 text-gray-700">Öffentlich sichtbar</span>
                    </label>
                    <label class="flex items-center">
                        <input type="checkbox" name="notify_subscribers" checked
                               class="w-4 h-4 text-admin-600 border-gray-300 rounded focus:ring-admin-500">
                        <span class="ml-2 text-gray-700">Abonnenten benachrichtigen</span>
                    </label>
                    <label class="flex items-center">
                        <input type="checkbox" name="auto_update_status" checked
                               class="w-4 h-4 text-admin-600 border-gray-300 rounded focus:ring-admin-500">
                        <span class="ml-2 text-gray-700">Status automatisch aktualisieren</span>
                    </label>
                </div>
            </div>

            <div class="p-6 border-t border-gray-200 flex justify-end space-x-4">
                <button type="button" onclick="closeCreateModal()" class="px-4 py-2 text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors">
                    Abbrechen
                </button>
                <button type="submit" class="px-4 py-2 text-white bg-blue-600 rounded-lg hover:bg-blue-700 transition-colors">
                    Wartung planen
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Modal -->
<div id="editModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
        <form method="POST">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="editMaintenanceId" value="">

            <div class="p-6 border-b border-gray-200">
                <div class="flex items-center justify-between">
                    <h3 class="text-xl font-bold text-gray-900">Wartung bearbeiten</h3>
                    <button type="button" onclick="closeEditModal()" class="text-gray-400 hover:text-gray-600">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
            </div>

            <div class="p-6 space-y-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Titel</label>
                    <input type="text" name="title" id="editTitle" required
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                    <select name="status" id="editStatus" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                        <?php foreach (StatusService::MAINTENANCE_STATUS_LABELS as $status => $label): ?>
                            <option value="<?php echo $status; ?>"><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Geplanter Start</label>
                        <input type="datetime-local" name="scheduled_start" id="editScheduledStart"
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Geplantes Ende</label>
                        <input type="datetime-local" name="scheduled_end" id="editScheduledEnd"
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Beschreibung</label>
                    <textarea name="description" id="editDescription" rows="4"
                              class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500"></textarea>
                </div>

                <label class="flex items-center">
                    <input type="checkbox" name="is_public" id="editIsPublic"
                           class="w-4 h-4 text-admin-600 border-gray-300 rounded focus:ring-admin-500">
                    <span class="ml-2 text-gray-700">Öffentlich sichtbar</span>
                </label>
            </div>

            <div class="p-6 border-t border-gray-200 flex justify-end space-x-4">
                <button type="button" onclick="closeEditModal()" class="px-4 py-2 text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors">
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
            <input type="hidden" name="id" id="deleteMaintenanceId" value="">

            <div class="p-6">
                <div class="flex items-center justify-center w-12 h-12 mx-auto bg-red-100 rounded-full mb-4">
                    <svg class="w-6 h-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                    </svg>
                </div>
                <h3 class="text-lg font-bold text-gray-900 text-center mb-2">Wartung löschen</h3>
                <p class="text-gray-600 text-center">
                    Möchten Sie die Wartung "<span id="deleteMaintenanceName" class="font-medium"></span>" wirklich löschen?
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

<script>
function openCreateModal() {
    document.getElementById('createModal').classList.remove('hidden');
}

function closeCreateModal() {
    document.getElementById('createModal').classList.add('hidden');
}

function openEditModal(maintenance) {
    document.getElementById('editMaintenanceId').value = maintenance.id;
    document.getElementById('editTitle').value = maintenance.title;
    document.getElementById('editStatus').value = maintenance.status;
    document.getElementById('editDescription').value = maintenance.description || '';
    document.getElementById('editIsPublic').checked = maintenance.is_public == 1;

    // Format datetime for input
    if (maintenance.scheduled_start) {
        document.getElementById('editScheduledStart').value = maintenance.scheduled_start.replace(' ', 'T').substring(0, 16);
    }
    if (maintenance.scheduled_end) {
        document.getElementById('editScheduledEnd').value = maintenance.scheduled_end.replace(' ', 'T').substring(0, 16);
    }

    document.getElementById('editModal').classList.remove('hidden');
}

function closeEditModal() {
    document.getElementById('editModal').classList.add('hidden');
}

function deleteMaintenance(id, title) {
    document.getElementById('deleteMaintenanceId').value = id;
    document.getElementById('deleteMaintenanceName').textContent = title;
    document.getElementById('deleteModal').classList.remove('hidden');
}

function closeDeleteModal() {
    document.getElementById('deleteModal').classList.add('hidden');
}

// Close modals on outside click
['createModal', 'editModal', 'deleteModal'].forEach(modalId => {
    document.getElementById(modalId).addEventListener('click', function(e) {
        if (e.target === this) {
            this.classList.add('hidden');
        }
    });
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../../templates/admin-layout.php';
?>
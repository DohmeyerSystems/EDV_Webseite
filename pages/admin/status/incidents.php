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
                'status' => $_POST['status'] ?? 'investigating',
                'impact' => $_POST['impact'] ?? 'minor',
                'message' => $_POST['message'] ?? '',
                'started_at' => $_POST['started_at'] ?? date('Y-m-d H:i:s'),
                'is_public' => isset($_POST['is_public']),
                'notify_subscribers' => isset($_POST['notify_subscribers']),
                'service_status' => $_POST['service_status'] ?? 'degraded'
            ];

            $serviceIds = $_POST['services'] ?? [];
            $statusService->createIncident($data, $serviceIds, $user['id']);
            $message = 'Vorfall erfolgreich erstellt.';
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
                'status' => $_POST['status'] ?? 'investigating',
                'impact' => $_POST['impact'] ?? 'minor',
                'message' => $_POST['message'] ?? '',
                'is_public' => isset($_POST['is_public']) ? 1 : 0,
                'update_message' => $_POST['update_message'] ?? ''
            ];

            $statusService->updateIncident($id, $data, $user['id']);
            $message = 'Vorfall erfolgreich aktualisiert.';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Fehler beim Aktualisieren: ' . $e->getMessage();
            $messageType = 'error';
        }
    }

    if ($action === 'add_update') {
        try {
            $id = intval($_POST['id'] ?? 0);
            $status = $_POST['status'] ?? 'investigating';
            $updateMessage = $_POST['update_message'] ?? '';
            $notify = isset($_POST['notify_subscribers']);

            $statusService->addIncidentUpdate($id, $status, $updateMessage, $user['id'], $notify);
            $message = 'Update erfolgreich hinzugefügt.';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Fehler: ' . $e->getMessage();
            $messageType = 'error';
        }
    }

    if ($action === 'delete') {
        try {
            $id = intval($_POST['id'] ?? 0);
            $statusService->deleteIncident($id);
            $message = 'Vorfall erfolgreich gelöscht.';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Fehler beim Löschen: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}

// Get all incidents
$showResolved = isset($_GET['show_resolved']);
$incidents = $statusService->getAllIncidents($showResolved, 100);

// Get all services for selection
$services = $statusService->getAllServices(true, false);

$pageTitle = 'Vorfälle verwalten - Status Admin';
$pageDescription = 'Verwaltung von Incidents und Störungen';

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
                    Vorfälle <span class="bg-gradient-to-r from-admin-600 to-admin-700 bg-clip-text text-transparent">verwalten</span>
                </h1>
            </div>
            <p class="text-gray-600">Incidents und Störungen erstellen und verwalten</p>
        </div>
        <div class="flex items-center space-x-4 mt-4 sm:mt-0">
            <a href="?<?php echo $showResolved ? '' : 'show_resolved=1'; ?>" class="inline-flex items-center px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition-colors">
                <?php echo $showResolved ? 'Aktive anzeigen' : 'Alle anzeigen'; ?>
            </a>
            <button onclick="openCreateModal()" class="inline-flex items-center px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                </svg>
                Vorfall melden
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

<!-- Incidents List -->
<div class="space-y-6">
    <?php if (empty($incidents)): ?>
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-12 text-center">
            <svg class="w-16 h-16 mx-auto text-green-500 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
            </svg>
            <h3 class="text-xl font-bold text-gray-900 mb-2">Keine aktiven Vorfälle</h3>
            <p class="text-gray-500 mb-4">Alle Systeme laufen einwandfrei.</p>
            <button onclick="openCreateModal()" class="text-admin-600 hover:text-admin-700 font-medium">
                Vorfall manuell erstellen
            </button>
        </div>
    <?php else: ?>
        <?php foreach ($incidents as $incident): ?>
            <?php
            $incidentServices = $statusService->getIncidentServices($incident['id']);
            $incidentUpdates = $statusService->getIncidentUpdates($incident['id']);
            ?>
            <div class="bg-white rounded-2xl shadow-xl border border-gray-100 overflow-hidden">
                <!-- Incident Header -->
                <div class="p-6 border-b border-gray-200">
                    <div class="flex flex-col md:flex-row md:items-center md:justify-between">
                        <div class="flex items-start">
                            <div class="w-4 h-4 rounded-full mt-1 mr-3 <?php
                                echo match($incident['impact']) {
                                    'critical' => 'bg-red-500',
                                    'major' => 'bg-orange-500',
                                    'minor' => 'bg-yellow-500',
                                    default => 'bg-gray-500'
                                };
                            ?>"></div>
                            <div>
                                <h3 class="text-lg font-bold text-gray-900"><?php echo htmlspecialchars($incident['title']); ?></h3>
                                <div class="flex flex-wrap items-center gap-2 mt-2">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php
                                        echo match($incident['status']) {
                                            'investigating' => 'bg-yellow-100 text-yellow-800',
                                            'identified' => 'bg-orange-100 text-orange-800',
                                            'monitoring' => 'bg-blue-100 text-blue-800',
                                            'resolved' => 'bg-green-100 text-green-800',
                                            default => 'bg-gray-100 text-gray-800'
                                        };
                                    ?>">
                                        <?php echo StatusService::INCIDENT_STATUS_LABELS[$incident['status']] ?? $incident['status']; ?>
                                    </span>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php
                                        echo match($incident['impact']) {
                                            'critical' => 'bg-red-100 text-red-800',
                                            'major' => 'bg-orange-100 text-orange-800',
                                            'minor' => 'bg-yellow-100 text-yellow-800',
                                            default => 'bg-gray-100 text-gray-800'
                                        };
                                    ?>">
                                        <?php echo StatusService::IMPACT_LABELS[$incident['impact']] ?? $incident['impact']; ?>
                                    </span>
                                    <?php if ($incident['affected_services']): ?>
                                        <span class="text-sm text-gray-500">
                                            Betrifft: <?php echo htmlspecialchars($incident['affected_services']); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center space-x-2 mt-4 md:mt-0">
                            <span class="text-sm text-gray-500">
                                <?php echo date('d.m.Y H:i', strtotime($incident['started_at'])); ?>
                            </span>
                            <button onclick='openEditModal(<?php echo json_encode($incident); ?>)' class="p-2 text-gray-400 hover:text-admin-600 transition-colors" title="Bearbeiten">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                </svg>
                            </button>
                            <button onclick="openUpdateModal(<?php echo $incident['id']; ?>, '<?php echo $incident['status']; ?>')" class="p-2 text-gray-400 hover:text-blue-600 transition-colors" title="Update hinzufügen">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path>
                                </svg>
                            </button>
                            <button onclick="deleteIncident(<?php echo $incident['id']; ?>, '<?php echo htmlspecialchars($incident['title'], ENT_QUOTES); ?>')" class="p-2 text-gray-400 hover:text-red-600 transition-colors" title="Löschen">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Incident Message -->
                <div class="p-6 bg-gray-50">
                    <p class="text-gray-700 whitespace-pre-wrap"><?php echo nl2br(htmlspecialchars($incident['message'])); ?></p>
                </div>

                <!-- Updates Timeline -->
                <?php if (!empty($incidentUpdates)): ?>
                    <div class="p-6 border-t border-gray-200">
                        <h4 class="font-semibold text-gray-900 mb-4">Updates</h4>
                        <div class="space-y-4">
                            <?php foreach ($incidentUpdates as $update): ?>
                                <div class="flex items-start">
                                    <div class="w-2 h-2 rounded-full mt-2 mr-3 <?php
                                        echo match($update['status']) {
                                            'investigating' => 'bg-yellow-500',
                                            'identified' => 'bg-orange-500',
                                            'monitoring' => 'bg-blue-500',
                                            'resolved' => 'bg-green-500',
                                            default => 'bg-gray-500'
                                        };
                                    ?>"></div>
                                    <div class="flex-1">
                                        <div class="flex items-center justify-between">
                                            <span class="font-medium text-gray-900">
                                                <?php echo StatusService::INCIDENT_STATUS_LABELS[$update['status']] ?? $update['status']; ?>
                                            </span>
                                            <span class="text-sm text-gray-500">
                                                <?php echo date('d.m.Y H:i', strtotime($update['created_at'])); ?>
                                            </span>
                                        </div>
                                        <p class="text-gray-600 mt-1"><?php echo nl2br(htmlspecialchars($update['message'])); ?></p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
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
                    <h3 class="text-xl font-bold text-gray-900">Vorfall melden</h3>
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
                           placeholder="z.B. API-Verbindungsprobleme">
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                        <select name="status" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                            <?php foreach (StatusService::INCIDENT_STATUS_LABELS as $status => $label): ?>
                                <option value="<?php echo $status; ?>"><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Auswirkung</label>
                        <select name="impact" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                            <?php foreach (StatusService::IMPACT_LABELS as $impact => $label): ?>
                                <option value="<?php echo $impact; ?>"><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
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
                    <label class="block text-sm font-medium text-gray-700 mb-2">Service-Status bei Vorfall</label>
                    <select name="service_status" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                        <option value="degraded">Eingeschränkt</option>
                        <option value="partial_outage">Teilausfall</option>
                        <option value="major_outage">Schwerer Ausfall</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Beschreibung *</label>
                    <textarea name="message" rows="4" required
                              class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500"
                              placeholder="Beschreiben Sie das Problem..."></textarea>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Startzeitpunkt</label>
                    <input type="datetime-local" name="started_at" value="<?php echo date('Y-m-d\TH:i'); ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                </div>

                <div class="flex items-center space-x-6">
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
                </div>
            </div>

            <div class="p-6 border-t border-gray-200 flex justify-end space-x-4">
                <button type="button" onclick="closeCreateModal()" class="px-4 py-2 text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors">
                    Abbrechen
                </button>
                <button type="submit" class="px-4 py-2 text-white bg-red-600 rounded-lg hover:bg-red-700 transition-colors">
                    Vorfall melden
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
            <input type="hidden" name="id" id="editIncidentId" value="">

            <div class="p-6 border-b border-gray-200">
                <div class="flex items-center justify-between">
                    <h3 class="text-xl font-bold text-gray-900">Vorfall bearbeiten</h3>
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

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                        <select name="status" id="editStatus" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                            <?php foreach (StatusService::INCIDENT_STATUS_LABELS as $status => $label): ?>
                                <option value="<?php echo $status; ?>"><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Auswirkung</label>
                        <select name="impact" id="editImpact" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                            <?php foreach (StatusService::IMPACT_LABELS as $impact => $label): ?>
                                <option value="<?php echo $impact; ?>"><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Beschreibung</label>
                    <textarea name="message" id="editMessage" rows="4"
                              class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500"></textarea>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Update-Nachricht (optional)</label>
                    <textarea name="update_message" rows="2"
                              class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500"
                              placeholder="Nachricht für das Update-Log..."></textarea>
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

<!-- Add Update Modal -->
<div id="updateModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full">
        <form method="POST">
            <input type="hidden" name="action" value="add_update">
            <input type="hidden" name="id" id="updateIncidentId" value="">

            <div class="p-6 border-b border-gray-200">
                <div class="flex items-center justify-between">
                    <h3 class="text-xl font-bold text-gray-900">Update hinzufügen</h3>
                    <button type="button" onclick="closeUpdateModal()" class="text-gray-400 hover:text-gray-600">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
            </div>

            <div class="p-6 space-y-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                    <select name="status" id="updateStatus" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                        <?php foreach (StatusService::INCIDENT_STATUS_LABELS as $status => $label): ?>
                            <option value="<?php echo $status; ?>"><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Update-Nachricht *</label>
                    <textarea name="update_message" rows="4" required
                              class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500"
                              placeholder="Beschreiben Sie den aktuellen Stand..."></textarea>
                </div>

                <label class="flex items-center">
                    <input type="checkbox" name="notify_subscribers" checked
                           class="w-4 h-4 text-admin-600 border-gray-300 rounded focus:ring-admin-500">
                    <span class="ml-2 text-gray-700">Abonnenten benachrichtigen</span>
                </label>
            </div>

            <div class="p-6 border-t border-gray-200 flex justify-end space-x-4">
                <button type="button" onclick="closeUpdateModal()" class="px-4 py-2 text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors">
                    Abbrechen
                </button>
                <button type="submit" class="px-4 py-2 text-white bg-blue-600 rounded-lg hover:bg-blue-700 transition-colors">
                    Update posten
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
            <input type="hidden" name="id" id="deleteIncidentId" value="">

            <div class="p-6">
                <div class="flex items-center justify-center w-12 h-12 mx-auto bg-red-100 rounded-full mb-4">
                    <svg class="w-6 h-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                    </svg>
                </div>
                <h3 class="text-lg font-bold text-gray-900 text-center mb-2">Vorfall löschen</h3>
                <p class="text-gray-600 text-center">
                    Möchten Sie den Vorfall "<span id="deleteIncidentName" class="font-medium"></span>" wirklich löschen?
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

function openEditModal(incident) {
    document.getElementById('editIncidentId').value = incident.id;
    document.getElementById('editTitle').value = incident.title;
    document.getElementById('editStatus').value = incident.status;
    document.getElementById('editImpact').value = incident.impact;
    document.getElementById('editMessage').value = incident.message;
    document.getElementById('editIsPublic').checked = incident.is_public == 1;
    document.getElementById('editModal').classList.remove('hidden');
}

function closeEditModal() {
    document.getElementById('editModal').classList.add('hidden');
}

function openUpdateModal(id, currentStatus) {
    document.getElementById('updateIncidentId').value = id;
    document.getElementById('updateStatus').value = currentStatus;
    document.getElementById('updateModal').classList.remove('hidden');
}

function closeUpdateModal() {
    document.getElementById('updateModal').classList.add('hidden');
}

function deleteIncident(id, title) {
    document.getElementById('deleteIncidentId').value = id;
    document.getElementById('deleteIncidentName').textContent = title;
    document.getElementById('deleteModal').classList.remove('hidden');
}

function closeDeleteModal() {
    document.getElementById('deleteModal').classList.add('hidden');
}

// Close modals on outside click
['createModal', 'editModal', 'updateModal', 'deleteModal'].forEach(modalId => {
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
<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/ProjectManager.php';

if (!isLoggedIn() || !in_array($_SESSION['user_role'], ['admin', 'project_manager'])) {
    header('Location: /login');
    exit;
}

$pageTitle = 'Projekt-Management - Admin';
$pageDescription = 'Verwalten Sie Projektmeilensteine, Kommunikation und Dateien.';

$db = Database::getInstance();
$conn = $db->getConnection();
$projectManager = new ProjectManager($conn);
$currentUserId = $_SESSION['user_id'];
$currentTab = $_GET['tab'] ?? 'overview';

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');

    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'update_milestone':
            $milestoneId = $_POST['milestone_id'] ?? 0;
            $status = $_POST['status'] ?? '';
            $notes = $_POST['notes'] ?? '';

            $result = $projectManager->updateMilestoneStatus($milestoneId, $status, $notes);

            // Send notification if milestone completed
            if ($result && $status === 'completed') {
                // Queue email notification (will be implemented)
            }

            echo json_encode(['success' => $result]);
            exit;

        case 'add_update':
            $orderId = $_POST['order_id'] ?? 0;
            $title = $_POST['title'] ?? '';
            $description = $_POST['description'] ?? '';

            $result = $projectManager->addProjectUpdate($orderId, $title, $description, $currentUserId);
            echo json_encode(['success' => $result]);
            exit;

        case 'create_milestones':
            error_log("=== AJAX create_milestones REQUEST ===");
            $orderId = $_POST['order_id'] ?? 0;
            $serviceType = $_POST['service_type'] ?? '';
            error_log("DEBUG AJAX: Received order_id: " . $orderId);
            error_log("DEBUG AJAX: Received service_type: '" . $serviceType . "'");
            error_log("DEBUG AJAX: service_type length: " . strlen($serviceType));
            error_log("DEBUG AJAX: service_type is empty: " . (empty($serviceType) ? 'YES' : 'NO'));
            error_log("DEBUG AJAX: POST data: " . json_encode(array_diff_key($_POST, ['csrf_token' => 1])));

            if (empty($serviceType)) {
                error_log("DEBUG AJAX: ERROR - service_type is empty!");
                echo json_encode(['success' => false, 'error' => 'Service-Type ist leer']);
                exit;
            }

            $result = $projectManager->autoCreateMilestones($orderId, $serviceType);
            error_log("DEBUG AJAX: autoCreateMilestones returned: " . ($result ? 'true' : 'false'));
            error_log("=== AJAX create_milestones END ===");

            // Return detailed debug info
            $normalizedType = strtolower(str_replace(' ', '_', trim($serviceType)));
            echo json_encode([
                'success' => $result,
                'debug' => [
                    'original_service_type' => $serviceType,
                    'normalized_service_type' => $normalizedType,
                    'order_id' => $orderId
                ]
            ]);
            exit;

        case 'assign_pm':
            $orderId = $_POST['order_id'] ?? 0;
            $pmId = $_POST['pm_id'] ?? '';
            $notes = $_POST['notes'] ?? '';

            $result = $projectManager->assignProjectManager($orderId, $pmId, $currentUserId, $notes);
            echo json_encode(['success' => $result]);
            exit;

        case 'add_milestone':
            $orderId = $_POST['order_id'] ?? 0;
            $title = $_POST['title'] ?? '';
            $description = $_POST['description'] ?? '';
            $estimatedCompletion = $_POST['estimated_completion'] ?? '';

            $result = $projectManager->addSingleMilestone($orderId, $title, $description, $estimatedCompletion);
            echo json_encode(['success' => $result ? true : false, 'milestone_id' => $result]);
            exit;

        case 'edit_milestone':
            $milestoneId = $_POST['milestone_id'] ?? 0;
            $title = $_POST['title'] ?? '';
            $description = $_POST['description'] ?? '';
            $estimatedCompletion = $_POST['estimated_completion'] ?? '';

            $result = $projectManager->updateMilestone($milestoneId, $title, $description, $estimatedCompletion);
            echo json_encode(['success' => $result]);
            exit;

        case 'delete_milestone':
            $milestoneId = $_POST['milestone_id'] ?? 0;

            $result = $projectManager->deleteMilestone($milestoneId);
            echo json_encode(['success' => $result]);
            exit;
    }
}

// Get orders with project tracking
$stmt = $conn->prepare("
    SELECT o.*, s.name as service_name, s.category,
           u.first_name as customer_first_name, u.last_name as customer_last_name, u.email as customer_email,
           COUNT(DISTINCT pm.id) as milestone_count,
           SUM(CASE WHEN pm.status = 'completed' THEN 1 ELSE 0 END) as completed_milestones,
           pma.project_manager_id,
           pmuser.first_name as pm_first_name, pmuser.last_name as pm_last_name
    FROM orders o
    LEFT JOIN services s ON o.service_id = s.id
    LEFT JOIN users u ON o.user_id = u.id
    LEFT JOIN project_milestones pm ON o.id = pm.order_id
    LEFT JOIN project_manager_assignments pma ON o.id = pma.order_id
    LEFT JOIN users pmuser ON pma.project_manager_id = pmuser.id
    WHERE o.status IN ('paid', 'processing', 'completed')
    GROUP BY o.id
    ORDER BY o.created_at DESC
");
$stmt->execute();
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$selectedOrderId = $_GET['order_id'] ?? null;
$selectedOrder = null;
$milestones = [];
$updates = [];
$messages = [];
$files = [];
$progress = 0;
$assignedPM = null;
$unreadCount = 0;
$availablePMs = [];

if ($selectedOrderId) {
    $stmt = $conn->prepare("
        SELECT o.*, s.name as service_name, s.category,
               u.first_name as customer_first_name, u.last_name as customer_last_name,
               u.email as customer_email, u.id as customer_id
        FROM orders o
        LEFT JOIN services s ON o.service_id = s.id
        LEFT JOIN users u ON o.user_id = u.id
        WHERE o.id = ?
    ");
    $stmt->execute([$selectedOrderId]);
    $selectedOrder = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($selectedOrder) {
        $milestones = $projectManager->getProjectMilestones($selectedOrderId);
        $updates = $projectManager->getProjectUpdates($selectedOrderId);
        $progress = $projectManager->getProjectProgress($selectedOrderId);
        $messages = $projectManager->getMessages($selectedOrderId);
        $files = $projectManager->getProjectFiles($selectedOrderId);
        $assignedPM = $projectManager->getAssignedProjectManager($selectedOrderId);
        $availablePMs = $projectManager->getAvailableProjectManagers();
        $unreadCount = $projectManager->getUnreadCount($selectedOrderId, $currentUserId);

        // Mark messages as read when viewing messages tab
        if ($currentTab === 'messages') {
            $projectManager->markMessagesAsRead($selectedOrderId, $currentUserId);
            $unreadCount = 0;
        }
    }
}

ob_start();
?>

<style>
.tab-button {
    position: relative;
    padding: 0.75rem 1.5rem;
    font-weight: 500;
    color: #6b7280;
    border-bottom: 2px solid transparent;
    transition: all 0.2s;
}

.tab-button:hover {
    color: #f97316;
}

.tab-button.active {
    color: #f97316;
    border-bottom-color: #f97316;
}

.tab-button .badge {
    position: absolute;
    top: 0.5rem;
    right: 0.5rem;
    background: #ef4444;
    color: white;
    font-size: 0.75rem;
    padding: 0.125rem 0.375rem;
    border-radius: 9999px;
    font-weight: 600;
}

.tab-content {
    display: none;
}

.tab-content.active {
    display: block;
}

.message-bubble {
    max-width: 70%;
    padding: 0.75rem 1rem;
    border-radius: 1rem;
    margin-bottom: 0.75rem;
}

.message-bubble.sent {
    margin-left: auto;
    background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
    color: white;
    border-bottom-right-radius: 0.25rem;
}

.message-bubble.received {
    margin-right: auto;
    background: #f3f4f6;
    color: #1f2937;
    border-bottom-left-radius: 0.25rem;
}

.file-card {
    transition: all 0.2s;
}

.file-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
}
</style>

<div class="max-w-7xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-3xl font-bold text-gray-900">Projekt-Management</h1>
            <p class="text-gray-600 mt-1">Verwalten Sie alle Kundenprojekte zentral</p>
        </div>
        <span class="px-4 py-2 bg-gradient-to-r from-orange-500 to-orange-600 text-white rounded-lg font-semibold shadow-lg">
            <i class="fas fa-user-tie mr-2"></i>
            <?= $_SESSION['user_role'] === 'admin' ? 'Admin' : 'Projekt-Manager' ?>
        </span>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
        <!-- Projects List Sidebar -->
        <div class="lg:col-span-1">
            <div class="bg-white shadow-xl rounded-2xl overflow-hidden sticky top-6">
                <div class="p-4 bg-gradient-to-r from-orange-600 to-orange-700 text-white">
                    <h2 class="text-lg font-bold">Alle Projekte</h2>
                    <p class="text-sm text-orange-100"><?= count($orders) ?> Projekt<?= count($orders) != 1 ? 'e' : '' ?></p>
                </div>
                <div class="divide-y divide-gray-200 max-h-[600px] overflow-y-auto">
                    <?php foreach ($orders as $order): ?>
                        <?php
                        $orderProgress = 0;
                        if ($order['milestone_count'] > 0) {
                            $orderProgress = round(($order['completed_milestones'] / $order['milestone_count']) * 100, 1);
                        }
                        $isActive = $selectedOrderId == $order['id'];
                        ?>
                        <div class="p-4 hover:bg-orange-50 cursor-pointer transition-colors duration-200 <?= $isActive ? 'bg-orange-50 border-r-4 border-orange-500' : '' ?>"
                             onclick="window.location.href='/admin/projects?order_id=<?= $order['id'] ?>'">
                            <div class="flex items-start justify-between mb-2">
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-bold text-gray-900">
                                        #<?= $order['id'] ?> - <?= htmlspecialchars($order['customer_first_name']) ?>
                                    </p>
                                    <p class="text-xs text-gray-600 truncate">
                                        <?= htmlspecialchars($order['service_name']) ?>
                                    </p>
                                    <?php if ($order['pm_first_name']): ?>
                                        <p class="text-xs text-orange-600 mt-1">
                                            <i class="fas fa-user-tie mr-1"></i>
                                            <?= htmlspecialchars($order['pm_first_name']) ?>
                                        </p>
                                    <?php else: ?>
                                        <p class="text-xs text-red-600 mt-1">
                                            <i class="fas fa-exclamation-circle mr-1"></i>
                                            Kein PM
                                        </p>
                                    <?php endif; ?>
                                </div>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium
                                    <?php
                                    switch($order['status']) {
                                        case 'completed': echo 'bg-green-100 text-green-800'; break;
                                        case 'processing': echo 'bg-blue-100 text-blue-800'; break;
                                        case 'paid': echo 'bg-yellow-100 text-yellow-800'; break;
                                        default: echo 'bg-gray-100 text-gray-800';
                                    }
                                    ?>">
                                    <?php
                                    switch($order['status']) {
                                        case 'completed': echo 'Fertig'; break;
                                        case 'processing': echo 'Aktiv'; break;
                                        case 'paid': echo 'Neu'; break;
                                        default: echo ucfirst($order['status']);
                                    }
                                    ?>
                                </span>
                            </div>
                            <div class="w-full bg-gray-200 rounded-full h-1.5">
                                <div class="bg-gradient-to-r from-orange-500 to-orange-600 h-1.5 rounded-full transition duration-300"
                                     style="width: <?= $orderProgress ?>%"></div>
                            </div>
                            <p class="text-xs text-gray-500 mt-1"><?= $orderProgress ?>% abgeschlossen</p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Project Details with Tabs -->
        <div class="lg:col-span-3">
            <?php if ($selectedOrder): ?>
                <!-- Project Header -->
                <div class="bg-white shadow-xl rounded-2xl p-6 mb-6">
                    <div class="flex items-center justify-between">
                        <div class="flex-1">
                            <div class="flex items-center gap-3 mb-2">
                                <div class="w-12 h-12 bg-gradient-to-br from-orange-500 to-orange-700 rounded-xl flex items-center justify-center">
                                    <i class="fas fa-project-diagram text-white text-xl"></i>
                                </div>
                                <div>
                                    <h2 class="text-2xl font-bold text-gray-900">
                                        <?= htmlspecialchars($selectedOrder['service_name']) ?>
                                    </h2>
                                    <p class="text-sm text-gray-500">
                                        Auftrag #<?= $selectedOrder['id'] ?> • Kunde: <?= htmlspecialchars($selectedOrder['customer_first_name'] . ' ' . $selectedOrder['customer_last_name']) ?>
                                    </p>
                                </div>
                            </div>

                            <!-- PM Assignment Info -->
                            <div class="flex items-center gap-2 mt-3">
                                <?php if ($assignedPM): ?>
                                    <div class="flex items-center gap-2 p-3 bg-orange-50 rounded-lg border border-orange-100 flex-1">
                                        <div class="w-10 h-10 bg-gradient-to-br from-orange-500 to-orange-700 rounded-full flex items-center justify-center">
                                            <span class="text-white font-bold text-sm">
                                                <?= strtoupper(substr($assignedPM['first_name'], 0, 1) . substr($assignedPM['last_name'], 0, 1)) ?>
                                            </span>
                                        </div>
                                        <div class="flex-1">
                                            <p class="text-xs text-orange-600 font-semibold">Zugewiesener PM</p>
                                            <p class="text-sm font-bold text-gray-900">
                                                <?= htmlspecialchars($assignedPM['first_name'] . ' ' . $assignedPM['last_name']) ?>
                                            </p>
                                        </div>
                                        <button onclick="showAssignPMModal()"
                                                class="px-3 py-1.5 text-xs bg-white border border-orange-300 text-orange-600 rounded-lg hover:bg-orange-50">
                                            <i class="fas fa-edit mr-1"></i>Ändern
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <div class="flex items-center gap-2 p-3 bg-red-50 rounded-lg border border-red-200 flex-1">
                                        <i class="fas fa-exclamation-circle text-red-600 text-2xl"></i>
                                        <div class="flex-1">
                                            <p class="text-sm font-bold text-red-900">Kein Projekt-Manager zugewiesen</p>
                                            <p class="text-xs text-red-600">Bitte weisen Sie einen PM zu</p>
                                        </div>
                                        <button onclick="showAssignPMModal()"
                                                class="px-4 py-2 bg-gradient-to-r from-orange-600 to-orange-700 text-white rounded-lg hover:from-orange-700 hover:to-orange-800 text-sm font-semibold shadow-lg">
                                            <i class="fas fa-user-plus mr-1"></i>PM zuweisen
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="text-4xl font-bold bg-gradient-to-r from-orange-600 to-orange-700 bg-clip-text text-transparent">
                                <?= $progress ?>%
                            </div>
                            <div class="text-sm text-gray-500 font-medium">Fortschritt</div>
                            <div class="text-lg font-bold text-gray-900 mt-2">
                                €<?= number_format($selectedOrder['total_amount'], 2) ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab Navigation -->
                <div class="bg-white shadow-xl rounded-2xl overflow-hidden">
                    <div class="border-b border-gray-200">
                        <nav class="flex -mb-px">
                            <button onclick="switchTab('overview')"
                                    class="tab-button <?= $currentTab === 'overview' ? 'active' : '' ?>">
                                <i class="fas fa-tasks mr-2"></i>
                                Übersicht
                            </button>
                            <button onclick="switchTab('messages')"
                                    class="tab-button <?= $currentTab === 'messages' ? 'active' : '' ?>">
                                <i class="fas fa-comments mr-2"></i>
                                Nachrichten
                                <?php if ($unreadCount > 0): ?>
                                    <span class="badge"><?= $unreadCount ?></span>
                                <?php endif; ?>
                            </button>
                            <button onclick="switchTab('files')"
                                    class="tab-button <?= $currentTab === 'files' ? 'active' : '' ?>">
                                <i class="fas fa-folder mr-2"></i>
                                Dateien
                                <?php if (count($files) > 0): ?>
                                    <span class="ml-1 text-xs text-gray-500">(<?= count($files) ?>)</span>
                                <?php endif; ?>
                            </button>
                            <button onclick="switchTab('details')"
                                    class="tab-button <?= $currentTab === 'details' ? 'active' : '' ?>">
                                <i class="fas fa-info-circle mr-2"></i>
                                Details
                            </button>
                        </nav>
                    </div>

                    <div class="p-6">
                        <!-- Tab 1: Overview (Milestones & Updates) -->
                        <div id="tab-overview" class="tab-content <?= $currentTab === 'overview' ? 'active' : '' ?>">
                            <?php if (empty($milestones)): ?>
                                <div class="text-center py-12 bg-gradient-to-br from-yellow-50 to-orange-50 rounded-xl border-2 border-dashed border-yellow-300">
                                    <div class="w-20 h-20 bg-yellow-100 rounded-full flex items-center justify-center mx-auto mb-4">
                                        <i class="fas fa-exclamation-triangle text-yellow-600 text-3xl"></i>
                                    </div>
                                    <h3 class="text-lg font-bold text-gray-900 mb-2">Keine Meilensteine definiert</h3>
                                    <p class="text-gray-600 mb-6">Erstellen Sie Standard-Meilensteine für dieses Projekt</p>
                                    <button onclick="createDefaultMilestones(<?= $selectedOrder['id'] ?>, '<?= $selectedOrder['category'] ?>')"
                                            class="px-6 py-3 bg-gradient-to-r from-orange-600 to-orange-700 text-white rounded-xl hover:from-orange-700 hover:to-orange-800 shadow-lg font-semibold">
                                        <i class="fas fa-magic mr-2"></i>
                                        Standard-Meilensteine erstellen
                                    </button>
                                </div>
                            <?php else: ?>
                                <!-- Progress Stats -->
                                <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
                                    <div class="bg-gray-50 p-4 rounded-xl text-center">
                                        <div class="text-3xl font-bold text-gray-900"><?= count($milestones) ?></div>
                                        <div class="text-sm text-gray-600">Meilensteine</div>
                                    </div>
                                    <div class="bg-green-50 p-4 rounded-xl text-center">
                                        <div class="text-3xl font-bold text-green-600">
                                            <?= count(array_filter($milestones, function($m) { return $m['status'] === 'completed'; })) ?>
                                        </div>
                                        <div class="text-sm text-green-600 font-medium">Abgeschlossen</div>
                                    </div>
                                    <div class="bg-blue-50 p-4 rounded-xl text-center">
                                        <div class="text-3xl font-bold text-blue-600">
                                            <?= count(array_filter($milestones, function($m) { return $m['status'] === 'in_progress'; })) ?>
                                        </div>
                                        <div class="text-sm text-blue-600 font-medium">In Bearbeitung</div>
                                    </div>
                                    <div class="bg-yellow-50 p-4 rounded-xl text-center">
                                        <div class="text-3xl font-bold text-yellow-600">
                                            <?= count(array_filter($milestones, function($m) { return $m['status'] === 'pending'; })) ?>
                                        </div>
                                        <div class="text-sm text-yellow-600 font-medium">Ausstehend</div>
                                    </div>
                                </div>

                                <!-- Progress Bar -->
                                <div class="mb-6">
                                    <div class="w-full bg-gray-200 rounded-full h-3">
                                        <div class="bg-gradient-to-r from-orange-500 to-orange-600 h-3 rounded-full transition duration-300"
                                             style="width: <?= $progress ?>%"></div>
                                    </div>
                                </div>

                                <!-- Add Milestone Button -->
                                <div class="mb-6 flex justify-between items-center">
                                    <span class="text-xs text-gray-500">✓ Version mit Edit/Delete-Buttons geladen</span>
                                    <button onclick="openAddMilestoneModal(<?= $selectedOrder['id'] ?>)"
                                            class="px-6 py-3 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-xl hover:from-green-700 hover:to-green-800 shadow-lg font-semibold transition">
                                        <i class="fas fa-plus mr-2"></i>
                                        Neuen Meilenstein hinzufügen
                                    </button>
                                </div>

                                <!-- Milestones List -->
                                <div class="space-y-4 mb-8">
                                    <?php foreach ($milestones as $index => $milestone): ?>
                                        <div class="bg-gray-50 border border-gray-200 rounded-xl p-5 hover:shadow-md transition-shadow duration-200">
                                            <div class="flex items-start gap-4">
                                                <div class="flex-shrink-0">
                                                    <div class="w-12 h-12 rounded-full flex items-center justify-center shadow-lg
                                                        <?php
                                                        switch($milestone['status']) {
                                                            case 'completed': echo 'bg-gradient-to-br from-green-400 to-green-600 text-white'; break;
                                                            case 'in_progress': echo 'bg-gradient-to-br from-blue-500 to-blue-700 text-white'; break;
                                                            case 'blocked': echo 'bg-gradient-to-br from-red-400 to-red-600 text-white'; break;
                                                            default: echo 'bg-gradient-to-br from-gray-300 to-gray-400 text-gray-700';
                                                        }
                                                        ?>">
                                                        <?php
                                                        switch($milestone['status']) {
                                                            case 'completed': echo '<i class="fas fa-check text-lg"></i>'; break;
                                                            case 'in_progress': echo '<i class="fas fa-spinner fa-spin text-lg"></i>'; break;
                                                            case 'blocked': echo '<i class="fas fa-pause text-lg"></i>'; break;
                                                            default: echo '<i class="fas fa-clock text-lg"></i>';
                                                        }
                                                        ?>
                                                    </div>
                                                </div>
                                                <div class="flex-1">
                                                    <div class="flex items-center justify-between mb-2">
                                                        <h4 class="text-lg font-bold text-gray-900">
                                                            <?= htmlspecialchars($milestone['title']) ?>
                                                        </h4>
                                                        <div class="flex items-center gap-2">
                                                            <select onchange="updateMilestoneStatus(<?= $milestone['id'] ?>, this.value)"
                                                                    class="text-sm border-2 border-gray-300 rounded-lg px-3 py-2 font-semibold focus:border-orange-500 focus:ring-2 focus:ring-orange-200">
                                                                <option value="pending" <?= $milestone['status'] === 'pending' ? 'selected' : '' ?>>Ausstehend</option>
                                                                <option value="in_progress" <?= $milestone['status'] === 'in_progress' ? 'selected' : '' ?>>In Bearbeitung</option>
                                                                <option value="completed" <?= $milestone['status'] === 'completed' ? 'selected' : '' ?>>Abgeschlossen</option>
                                                                <option value="blocked" <?= $milestone['status'] === 'blocked' ? 'selected' : '' ?>>Blockiert</option>
                                                            </select>
                                                            <button type="button" onclick='openEditMilestoneModal(<?= json_encode($milestone["id"]) ?>, <?= json_encode($milestone["title"]) ?>, <?= json_encode($milestone["description"]) ?>, <?= json_encode($milestone["estimated_completion"]) ?>)'
                                                                    class="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition-colors border border-blue-300"
                                                                    title="Meilenstein bearbeiten">
                                                                <i class="fas fa-edit"></i>
                                                            </button>
                                                            <button type="button" onclick="deleteMilestone(<?= $milestone['id'] ?>)"
                                                                    class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition-colors border border-red-300"
                                                                    title="Meilenstein löschen">
                                                                <i class="fas fa-trash"></i>
                                                            </button>
                                                        </div>
                                                    </div>
                                                    <p class="text-gray-700 mb-3"><?= htmlspecialchars($milestone['description']) ?></p>

                                                    <div class="flex items-center gap-4 text-sm text-gray-600">
                                                        <?php if ($milestone['estimated_completion']): ?>
                                                            <span class="flex items-center">
                                                                <i class="fas fa-calendar mr-2 text-orange-500"></i>
                                                                Geplant: <?= date('d.m.Y', strtotime($milestone['estimated_completion'])) ?>
                                                            </span>
                                                        <?php endif; ?>

                                                        <?php if ($milestone['completed_at']): ?>
                                                            <span class="flex items-center text-green-600 font-medium">
                                                                <i class="fas fa-check-circle mr-2"></i>
                                                                Fertig: <?= date('d.m.Y', strtotime($milestone['completed_at'])) ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>

                                                    <?php if ($milestone['notes']): ?>
                                                        <div class="mt-3 p-3 bg-white rounded-lg border-l-4 border-orange-500">
                                                            <div class="font-semibold text-gray-900 mb-1 text-sm">
                                                                <i class="fas fa-sticky-note mr-2 text-orange-500"></i>Notizen:
                                                            </div>
                                                            <p class="text-sm text-gray-700"><?= nl2br(htmlspecialchars($milestone['notes'])) ?></p>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <!-- Project Updates Section -->
                            <div class="bg-gradient-to-r from-orange-50 to-orange-100 rounded-xl p-6 border border-orange-200">
                                <h3 class="text-lg font-bold text-gray-900 mb-4">
                                    <i class="fas fa-bell mr-2 text-orange-600"></i>
                                    Projekt-Updates
                                </h3>

                                <!-- Add Update Form -->
                                <form onsubmit="addProjectUpdate(event, <?= $selectedOrder['id'] ?>)" class="mb-6">
                                    <div class="space-y-3">
                                        <input type="text" name="title" placeholder="Update-Titel" required
                                               class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 text-sm focus:border-orange-500 focus:ring-2 focus:ring-orange-200">
                                        <textarea name="description" placeholder="Beschreibung des Updates" rows="3" required
                                                  class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 text-sm focus:border-orange-500 focus:ring-2 focus:ring-orange-200"></textarea>
                                        <button type="submit" class="px-6 py-3 bg-gradient-to-r from-orange-600 to-orange-700 text-white rounded-lg hover:from-orange-700 hover:to-orange-800 text-sm font-semibold shadow-lg">
                                            <i class="fas fa-plus mr-2"></i>
                                            Update hinzufügen
                                        </button>
                                    </div>
                                </form>

                                <!-- Updates List -->
                                <div class="space-y-3" id="updates-list">
                                    <?php if (empty($updates)): ?>
                                        <p class="text-sm text-gray-600 text-center py-4">Noch keine Updates vorhanden</p>
                                    <?php else: ?>
                                        <?php foreach ($updates as $update): ?>
                                            <div class="border-l-4 border-orange-500 pl-4 bg-white p-4 rounded-r-xl shadow-sm">
                                                <div class="flex items-center justify-between mb-2">
                                                    <h4 class="text-sm font-bold text-gray-900">
                                                        <?= htmlspecialchars($update['title']) ?>
                                                    </h4>
                                                    <span class="text-xs text-gray-500">
                                                        <?= date('d.m.Y H:i', strtotime($update['created_at'])) ?>
                                                    </span>
                                                </div>
                                                <p class="text-sm text-gray-700">
                                                    <?= nl2br(htmlspecialchars($update['description'])) ?>
                                                </p>
                                                <?php if ($update['first_name']): ?>
                                                    <p class="text-xs text-gray-500 mt-2">
                                                        <i class="fas fa-user mr-1"></i>
                                                        <?= htmlspecialchars($update['first_name'] . ' ' . $update['last_name']) ?>
                                                    </p>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Tab 2: Messages (Chat) -->
                        <div id="tab-messages" class="tab-content <?= $currentTab === 'messages' ? 'active' : '' ?>">
                            <div class="flex flex-col h-[600px]">
                                <!-- Messages Container -->
                                <div id="messages-container" class="flex-1 overflow-y-auto p-4 space-y-3 bg-gray-50 rounded-lg mb-4">
                                    <?php if (empty($messages)): ?>
                                        <div class="text-center py-12">
                                            <div class="w-20 h-20 bg-orange-100 rounded-full flex items-center justify-center mx-auto mb-4">
                                                <i class="fas fa-comments text-orange-600 text-3xl"></i>
                                            </div>
                                            <h3 class="text-lg font-bold text-gray-900 mb-2">Keine Nachrichten</h3>
                                            <p class="text-gray-600">Starten Sie eine Unterhaltung mit dem Kunden.</p>
                                        </div>
                                    <?php else: ?>
                                        <?php foreach ($messages as $message): ?>
                                            <?php $isSent = $message['role'] !== 'user'; ?>
                                            <div class="flex <?= $isSent ? 'justify-end' : 'justify-start' ?>">
                                                <div class="message-bubble <?= $isSent ? 'sent' : 'received' ?>">
                                                    <?php if (!$isSent): ?>
                                                        <div class="flex items-center gap-2 mb-2">
                                                            <div class="w-6 h-6 bg-gradient-to-br from-blue-500 to-blue-700 rounded-full flex items-center justify-center">
                                                                <span class="text-white text-xs font-bold">
                                                                    <?= strtoupper(substr($message['first_name'], 0, 1)) ?>
                                                                </span>
                                                            </div>
                                                            <span class="text-xs font-semibold"><?= htmlspecialchars($message['first_name'] . ' ' . $message['last_name']) ?></span>
                                                            <span class="text-xs text-gray-500">(Kunde)</span>
                                                        </div>
                                                    <?php endif; ?>
                                                    <p class="whitespace-pre-wrap break-words"><?= nl2br(htmlspecialchars($message['message'])) ?></p>

                                                    <?php if (!empty($message['attachments'])): ?>
                                                        <div class="mt-2 pt-2 border-t <?= $isSent ? 'border-orange-400' : 'border-gray-300' ?>">
                                                            <?php foreach ($message['attachments'] as $attachment): ?>
                                                                <a href="/api/download-attachment.php?id=<?= $attachment['id'] ?>"
                                                                   class="flex items-center gap-2 text-sm <?= $isSent ? 'text-orange-100 hover:text-white' : 'text-blue-600 hover:text-blue-800' ?>">
                                                                    <i class="fas fa-paperclip"></i>
                                                                    <span><?= htmlspecialchars($attachment['filename']) ?></span>
                                                                </a>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    <?php endif; ?>

                                                    <div class="text-xs mt-2 <?= $isSent ? 'text-orange-200' : 'text-gray-500' ?>">
                                                        <?= date('d.m.Y H:i', strtotime($message['created_at'])) ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>

                                <!-- Message Input Form -->
                                <form id="message-form" action="/api/send-message.php" method="POST" enctype="multipart/form-data" class="bg-white border-t border-gray-200 pt-4">
                                    <input type="hidden" name="order_id" value="<?= $selectedOrderId ?>">

                                    <div class="flex gap-3">
                                        <div class="flex-1">
                                            <textarea name="message"
                                                      id="message-input"
                                                      rows="2"
                                                      placeholder="Schreiben Sie eine Nachricht an den Kunden..."
                                                      class="w-full border-2 border-gray-300 rounded-lg p-3 focus:border-orange-500 focus:ring-2 focus:ring-orange-200 resize-none"
                                                      required></textarea>
                                            <div class="mt-2 flex items-center gap-2">
                                                <label class="cursor-pointer text-sm text-gray-600 hover:text-orange-600 flex items-center gap-1">
                                                    <i class="fas fa-paperclip"></i>
                                                    <span>Anhang</span>
                                                    <input type="file" name="attachments[]" multiple class="hidden" id="file-input" onchange="showSelectedFiles()">
                                                </label>
                                                <div id="selected-files" class="text-xs text-gray-600"></div>
                                            </div>
                                        </div>
                                        <button type="submit"
                                                class="self-end px-6 py-3 bg-gradient-to-r from-orange-600 to-orange-700 text-white rounded-lg hover:from-orange-700 hover:to-orange-800 transition duration-200 shadow-lg hover:shadow-xl font-semibold">
                                            <i class="fas fa-paper-plane mr-2"></i>
                                            Senden
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Tab 3: Files -->
                        <div id="tab-files" class="tab-content <?= $currentTab === 'files' ? 'active' : '' ?>">
                            <!-- Upload Section First -->
                            <div class="mb-8 p-6 bg-gradient-to-r from-orange-50 to-orange-100 rounded-xl border-2 border-dashed border-orange-300">
                                <h3 class="text-lg font-bold text-gray-900 mb-2">
                                    <i class="fas fa-cloud-upload-alt mr-2 text-orange-600"></i>
                                    Dateien hochladen
                                </h3>
                                <p class="text-sm text-gray-600 mb-4">Laden Sie Deliverables, Quellcode oder Dokumentation für den Kunden hoch</p>
                                <form id="file-upload-form" action="/api/upload-project-file.php" method="POST" enctype="multipart/form-data" class="flex gap-3">
                                    <input type="hidden" name="order_id" value="<?= $selectedOrderId ?>">
                                    <select name="category" required class="border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-orange-500 focus:ring-2 focus:ring-orange-200">
                                        <option value="deliverable">Lieferung</option>
                                        <option value="source_code">Quellcode</option>
                                        <option value="documentation">Dokumentation</option>
                                        <option value="asset">Asset</option>
                                    </select>
                                    <label id="upload-label" class="cursor-pointer flex-1 inline-flex items-center justify-center px-6 py-3 bg-gradient-to-r from-orange-600 to-orange-700 text-white rounded-xl hover:from-orange-700 hover:to-orange-800 shadow-lg font-semibold">
                                        <i class="fas fa-upload mr-2"></i>
                                        <span id="upload-text">Dateien auswählen</span>
                                        <input type="file" id="file-input" name="files[]" multiple class="hidden" onchange="handleFileUpload(this)">
                                    </label>
                                </form>
                            </div>

                            <!-- Files List -->
                            <?php if (empty($files)): ?>
                                <div class="text-center py-12">
                                    <div class="w-20 h-20 bg-purple-100 rounded-full flex items-center justify-center mx-auto mb-4">
                                        <i class="fas fa-folder-open text-purple-600 text-3xl"></i>
                                    </div>
                                    <h3 class="text-lg font-bold text-gray-900 mb-2">Keine Dateien vorhanden</h3>
                                    <p class="text-gray-600">Laden Sie oben Dateien für den Kunden hoch.</p>
                                </div>
                            <?php else: ?>
                                <?php
                                $categories = [
                                    'deliverable' => ['name' => 'Lieferungen', 'icon' => 'fa-box', 'color' => 'blue'],
                                    'source_code' => ['name' => 'Quellcode', 'icon' => 'fa-code', 'color' => 'green'],
                                    'documentation' => ['name' => 'Dokumentation', 'icon' => 'fa-file-alt', 'color' => 'purple'],
                                    'feedback' => ['name' => 'Kunden-Feedback', 'icon' => 'fa-comment', 'color' => 'yellow'],
                                    'asset' => ['name' => 'Assets', 'icon' => 'fa-images', 'color' => 'pink']
                                ];

                                $filesByCategory = [];
                                foreach ($files as $file) {
                                    $cat = $file['category'] ?? 'deliverable';
                                    if (!isset($filesByCategory[$cat])) {
                                        $filesByCategory[$cat] = [];
                                    }
                                    $filesByCategory[$cat][] = $file;
                                }
                                ?>

                                <?php foreach ($filesByCategory as $catKey => $catFiles): ?>
                                    <?php if (empty($catFiles)) continue; ?>
                                    <?php $catInfo = $categories[$catKey] ?? ['name' => 'Sonstiges', 'icon' => 'fa-file', 'color' => 'gray']; ?>

                                    <div class="mb-8">
                                        <h3 class="text-lg font-bold text-gray-900 mb-4 flex items-center gap-2">
                                            <i class="fas <?= $catInfo['icon'] ?> text-<?= $catInfo['color'] ?>-600"></i>
                                            <?= $catInfo['name'] ?>
                                            <span class="text-sm font-normal text-gray-500">(<?= count($catFiles) ?>)</span>
                                        </h3>

                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                            <?php foreach ($catFiles as $file): ?>
                                                <div class="file-card bg-white border-2 border-gray-200 rounded-xl p-4 hover:border-<?= $catInfo['color'] ?>-500">
                                                    <div class="flex items-start gap-4">
                                                        <div class="w-12 h-12 bg-gradient-to-br from-<?= $catInfo['color'] ?>-500 to-<?= $catInfo['color'] ?>-700 rounded-lg flex items-center justify-center flex-shrink-0">
                                                            <i class="fas <?= $catInfo['icon'] ?> text-white text-xl"></i>
                                                        </div>
                                                        <div class="flex-1 min-w-0">
                                                            <h4 class="font-bold text-gray-900 truncate mb-1">
                                                                <?= htmlspecialchars($file['original_filename']) ?>
                                                            </h4>
                                                            <div class="flex items-center gap-3 text-xs text-gray-600 mb-2">
                                                                <span>Version <?= $file['version'] ?></span>
                                                                <span>•</span>
                                                                <span><?= number_format($file['file_size'] / (1024 * 1024), 2) ?> MB</span>
                                                                <span>•</span>
                                                                <span><?= date('d.m.Y', strtotime($file['created_at'])) ?></span>
                                                            </div>
                                                            <?php if ($file['uploader_first_name']): ?>
                                                                <p class="text-xs text-gray-500 mb-2">
                                                                    <i class="fas fa-user mr-1"></i>
                                                                    Von: <?= htmlspecialchars($file['uploader_first_name'] . ' ' . $file['uploader_last_name']) ?>
                                                                </p>
                                                            <?php endif; ?>
                                                            <div class="flex gap-2">
                                                                <a href="/api/download-file.php?id=<?= $file['id'] ?>"
                                                                   class="inline-flex items-center px-3 py-1.5 bg-gradient-to-r from-<?= $catInfo['color'] ?>-600 to-<?= $catInfo['color'] ?>-700 text-white rounded-lg hover:from-<?= $catInfo['color'] ?>-700 hover:to-<?= $catInfo['color'] ?>-800 text-sm">
                                                                    <i class="fas fa-download mr-2"></i>
                                                                    Download
                                                                </a>
                                                                <?php if ($file['version_count'] > 1): ?>
                                                                    <button class="inline-flex items-center px-3 py-1.5 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 text-sm">
                                                                        <i class="fas fa-history mr-2"></i>
                                                                        Versionen (<?= $file['version_count'] ?>)
                                                                    </button>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <!-- Tab 4: Details -->
                        <div id="tab-details" class="tab-content <?= $currentTab === 'details' ? 'active' : '' ?>">
                            <div class="space-y-6">
                                <!-- Customer Information -->
                                <div class="bg-gradient-to-r from-blue-50 to-blue-100 rounded-xl p-6 border border-blue-200">
                                    <h3 class="text-lg font-bold text-gray-900 mb-4">
                                        <i class="fas fa-user mr-2 text-blue-600"></i>
                                        Kundeninformationen
                                    </h3>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <label class="text-sm font-semibold text-gray-700">Name</label>
                                            <p class="text-gray-900"><?= htmlspecialchars($selectedOrder['customer_first_name'] . ' ' . $selectedOrder['customer_last_name']) ?></p>
                                        </div>
                                        <div>
                                            <label class="text-sm font-semibold text-gray-700">E-Mail</label>
                                            <p class="text-gray-900">
                                                <a href="mailto:<?= htmlspecialchars($selectedOrder['customer_email']) ?>" class="text-blue-600 hover:underline">
                                                    <?= htmlspecialchars($selectedOrder['customer_email']) ?>
                                                </a>
                                            </p>
                                        </div>
                                        <div>
                                            <label class="text-sm font-semibold text-gray-700">Kunden-ID</label>
                                            <p class="text-gray-900 font-mono">#<?= $selectedOrder['customer_id'] ?></p>
                                        </div>
                                        <div>
                                            <label class="text-sm font-semibold text-gray-700">Bestelldatum</label>
                                            <p class="text-gray-900"><?= date('d.m.Y H:i', strtotime($selectedOrder['created_at'])) ?> Uhr</p>
                                        </div>
                                    </div>
                                </div>

                                <!-- Order Information -->
                                <div class="bg-gradient-to-r from-orange-50 to-orange-100 rounded-xl p-6 border border-orange-200">
                                    <h3 class="text-lg font-bold text-gray-900 mb-4">
                                        <i class="fas fa-file-invoice mr-2 text-orange-600"></i>
                                        Bestellinformationen
                                    </h3>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <label class="text-sm font-semibold text-gray-700">Bestell-ID</label>
                                            <p class="text-gray-900 font-mono">#<?= $selectedOrder['id'] ?></p>
                                        </div>
                                        <div>
                                            <label class="text-sm font-semibold text-gray-700">Service</label>
                                            <p class="text-gray-900"><?= htmlspecialchars($selectedOrder['service_name']) ?></p>
                                        </div>
                                        <div>
                                            <label class="text-sm font-semibold text-gray-700">Kategorie</label>
                                            <p class="text-gray-900"><?= htmlspecialchars($selectedOrder['category']) ?></p>
                                        </div>
                                        <div>
                                            <label class="text-sm font-semibold text-gray-700">Betrag</label>
                                            <p class="text-2xl font-bold text-orange-600">€<?= number_format($selectedOrder['total_amount'], 2) ?></p>
                                        </div>
                                        <div class="col-span-2">
                                            <label class="text-sm font-semibold text-gray-700">Projekttitel</label>
                                            <p class="text-gray-900"><?= htmlspecialchars($selectedOrder['project_title'] ?? 'Nicht angegeben') ?></p>
                                        </div>
                                    </div>
                                </div>

                                <!-- Project Stats -->
                                <div class="bg-white rounded-xl p-6 border border-gray-200">
                                    <h3 class="text-lg font-bold text-gray-900 mb-4">
                                        <i class="fas fa-chart-bar mr-2 text-green-600"></i>
                                        Projektstatistiken
                                    </h3>
                                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                                        <div class="text-center p-3 bg-gray-50 rounded-lg">
                                            <div class="text-2xl font-bold text-gray-900"><?= count($milestones) ?></div>
                                            <div class="text-xs text-gray-600">Meilensteine</div>
                                        </div>
                                        <div class="text-center p-3 bg-orange-50 rounded-lg">
                                            <div class="text-2xl font-bold text-orange-600"><?= count($messages) ?></div>
                                            <div class="text-xs text-orange-600">Nachrichten</div>
                                        </div>
                                        <div class="text-center p-3 bg-purple-50 rounded-lg">
                                            <div class="text-2xl font-bold text-purple-600"><?= count($files) ?></div>
                                            <div class="text-xs text-purple-600">Dateien</div>
                                        </div>
                                        <div class="text-center p-3 bg-blue-50 rounded-lg">
                                            <div class="text-2xl font-bold text-blue-600"><?= count($updates) ?></div>
                                            <div class="text-xs text-blue-600">Updates</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="bg-white shadow-xl rounded-2xl p-12 text-center">
                    <div class="w-24 h-24 bg-gradient-to-br from-gray-200 to-gray-300 rounded-full flex items-center justify-center mx-auto mb-4">
                        <i class="fas fa-arrow-left text-gray-600 text-3xl"></i>
                    </div>
                    <h3 class="text-xl font-bold text-gray-900 mb-2">Projekt auswählen</h3>
                    <p class="text-gray-600">Wählen Sie ein Projekt aus der Liste links aus, um Details anzuzeigen.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- PM Assignment Modal -->
<div id="assignPMModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-6">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-xl font-bold text-gray-900">Projekt-Manager zuweisen</h3>
            <button onclick="closeAssignPMModal()" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times text-2xl"></i>
            </button>
        </div>

        <form onsubmit="assignPM(event, <?= $selectedOrderId ?? 0 ?>)">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Projekt-Manager auswählen</label>
                    <select name="pm_id" required class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-orange-500 focus:ring-2 focus:ring-orange-200">
                        <option value="">-- Bitte wählen --</option>
                        <?php foreach ($availablePMs as $pm): ?>
                            <option value="<?= $pm['id'] ?>" <?= ($assignedPM && $assignedPM['project_manager_id'] === $pm['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($pm['first_name'] . ' ' . $pm['last_name']) ?>
                                (<?= $pm['active_projects'] ?> aktive Projekte)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Notizen (optional)</label>
                    <textarea name="notes" rows="3" placeholder="Besondere Hinweise zur Zuweisung..."
                              class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-orange-500 focus:ring-2 focus:ring-orange-200"></textarea>
                </div>

                <div class="flex gap-3">
                    <button type="button" onclick="closeAssignPMModal()"
                            class="flex-1 px-4 py-3 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 font-semibold">
                        Abbrechen
                    </button>
                    <button type="submit"
                            class="flex-1 px-4 py-3 bg-gradient-to-r from-orange-600 to-orange-700 text-white rounded-lg hover:from-orange-700 hover:to-orange-800 font-semibold shadow-lg">
                        Zuweisen
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Add Milestone Modal -->
<div id="addMilestoneModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full p-6">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-xl font-bold text-gray-900">Neuen Meilenstein hinzufügen</h3>
            <button onclick="closeAddMilestoneModal()" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times text-2xl"></i>
            </button>
        </div>

        <form onsubmit="addMilestone(event)" id="addMilestoneForm">
            <input type="hidden" name="order_id" id="addMilestone_orderId">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Titel *</label>
                    <input type="text" name="title" required
                           class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-green-500 focus:ring-2 focus:ring-green-200">
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Beschreibung *</label>
                    <textarea name="description" rows="3" required
                              class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-green-500 focus:ring-2 focus:ring-green-200"></textarea>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Geplante Fertigstellung *</label>
                    <input type="date" name="estimated_completion" required
                           class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-green-500 focus:ring-2 focus:ring-green-200">
                </div>

                <div class="flex gap-3">
                    <button type="button" onclick="closeAddMilestoneModal()"
                            class="flex-1 px-4 py-3 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 font-semibold">
                        Abbrechen
                    </button>
                    <button type="submit"
                            class="flex-1 px-4 py-3 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-lg hover:from-green-700 hover:to-green-800 font-semibold shadow-lg">
                        Hinzufügen
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Edit Milestone Modal -->
<div id="editMilestoneModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full p-6">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-xl font-bold text-gray-900">Meilenstein bearbeiten</h3>
            <button onclick="closeEditMilestoneModal()" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times text-2xl"></i>
            </button>
        </div>

        <form onsubmit="editMilestone(event)" id="editMilestoneForm">
            <input type="hidden" name="milestone_id" id="editMilestone_id">
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Titel *</label>
                    <input type="text" name="title" id="editMilestone_title" required
                           class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-blue-500 focus:ring-2 focus:ring-blue-200">
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Beschreibung *</label>
                    <textarea name="description" id="editMilestone_description" rows="3" required
                              class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-blue-500 focus:ring-2 focus:ring-blue-200"></textarea>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Geplante Fertigstellung *</label>
                    <input type="date" name="estimated_completion" id="editMilestone_estimatedCompletion" required
                           class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-blue-500 focus:ring-2 focus:ring-blue-200">
                </div>

                <div class="flex gap-3">
                    <button type="button" onclick="closeEditMilestoneModal()"
                            class="flex-1 px-4 py-3 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 font-semibold">
                        Abbrechen
                    </button>
                    <button type="submit"
                            class="flex-1 px-4 py-3 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:from-blue-700 hover:to-blue-800 font-semibold shadow-lg">
                        Speichern
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
function switchTab(tabName) {
    const url = new URL(window.location);
    url.searchParams.set('tab', tabName);
    window.history.pushState({}, '', url);

    document.querySelectorAll('.tab-content').forEach(tab => {
        tab.classList.remove('active');
    });

    document.querySelectorAll('.tab-button').forEach(btn => {
        btn.classList.remove('active');
    });

    document.getElementById('tab-' + tabName).classList.add('active');
    event.target.closest('.tab-button').classList.add('active');

    if (tabName === 'messages') {
        setTimeout(() => {
            const container = document.getElementById('messages-container');
            if (container) {
                container.scrollTop = container.scrollHeight;
            }
        }, 100);
    }
}

function showSelectedFiles() {
    const input = document.getElementById('file-input');
    const display = document.getElementById('selected-files');
    const files = Array.from(input.files).map(f => f.name).join(', ');
    display.textContent = files ? `Ausgewählt: ${files}` : '';
}

async function updateMilestoneStatus(milestoneId, status) {
    const notes = await customModal.prompt(
        'Notizen zu diesem Status-Update (optional):',
        'Meilenstein-Status aktualisieren',
        '',
        { placeholder: 'Optionale Notizen...', required: false, type: 'textarea' }
    );

    if (notes === null) return; // User cancelled

    const formData = new FormData();
    formData.append('action', 'update_milestone');
    formData.append('milestone_id', milestoneId);
    formData.append('status', status);
    formData.append('notes', notes || '');

    fetch('/admin/projects', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            customModal.error('Fehler beim Aktualisieren des Meilenstein-Status');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        customModal.error('Fehler beim Aktualisieren des Meilenstein-Status');
    });
}

function addProjectUpdate(event, orderId) {
    event.preventDefault();

    const form = event.target;
    const formData = new FormData(form);
    formData.append('action', 'add_update');
    formData.append('order_id', orderId);

    fetch('/admin/projects', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            customModal.error('Fehler beim Hinzufügen des Updates');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        customModal.error('Fehler beim Hinzufügen des Updates');
    });
}

async function createDefaultMilestones(orderId, serviceType) {
    console.log("=== createDefaultMilestones JS START ===");
    console.log("DEBUG JS: orderId:", orderId);
    console.log("DEBUG JS: serviceType:", serviceType);

    const confirmed = await customModal.confirm(
        'Möchten Sie Standard-Meilensteine für dieses Projekt erstellen?',
        'Meilensteine erstellen',
        { confirmText: 'Erstellen', cancelText: 'Abbrechen' }
    );

    if (!confirmed) {
        console.log("DEBUG JS: User cancelled");
        return;
    }

    const formData = new FormData();
    formData.append('action', 'create_milestones');
    formData.append('order_id', orderId);
    formData.append('service_type', serviceType);

    console.log("DEBUG JS: FormData prepared, sending request to /admin/projects");
    console.log("DEBUG JS: FormData contents:");
    for (let pair of formData.entries()) {
        console.log("  " + pair[0] + ": " + pair[1]);
    }

    fetch('/admin/projects', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        console.log("DEBUG JS: Response status:", response.status);
        return response.json();
    })
    .then(data => {
        console.log("DEBUG JS: Response data:", data);
        if (data.debug) {
            console.log("DEBUG JS: Server Debug Info:");
            console.log("  - Original service type:", data.debug.original_service_type);
            console.log("  - Normalized service type:", data.debug.normalized_service_type);
            console.log("  - Order ID:", data.debug.order_id);
        }
        if (data.success) {
            console.log("DEBUG JS: Milestones created successfully! Reloading page...");
            customModal.success('Meilensteine erfolgreich erstellt!').then(() => {
                location.reload();
            });
        } else {
            console.error("DEBUG JS: Server returned success=false");
            if (data.error) {
                console.error("DEBUG JS: Error message:", data.error);
                customModal.error('Fehler beim Erstellen der Meilensteine: ' + data.error);
            } else {
                customModal.error('Fehler beim Erstellen der Meilensteine - siehe Browser-Console (F12) für Details');
            }
        }
    })
    .catch(error => {
        console.error("DEBUG JS: Fetch error caught:", error);
        console.error("DEBUG JS: Error message:", error.message);
        console.error("DEBUG JS: Error stack:", error.stack);
        customModal.error('Fehler beim Erstellen der Meilensteine - siehe Browser-Console für Details');
    });
}

function showAssignPMModal() {
    document.getElementById('assignPMModal').classList.remove('hidden');
}

function closeAssignPMModal() {
    document.getElementById('assignPMModal').classList.add('hidden');
}

function assignPM(event, orderId) {
    event.preventDefault();

    const form = event.target;
    const formData = new FormData(form);
    formData.append('action', 'assign_pm');
    formData.append('order_id', orderId);

    fetch('/admin/projects', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            customModal.error('Fehler beim Zuweisen des Projekt-Managers');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        customModal.error('Fehler beim Zuweisen des Projekt-Managers');
    });
}

// Auto-scroll messages to bottom on page load
document.addEventListener('DOMContentLoaded', function() {
    const container = document.getElementById('messages-container');
    if (container) {
        container.scrollTop = container.scrollHeight;
    }
});

// Handle message form submission with AJAX
document.getElementById('message-form')?.addEventListener('submit', function(e) {
    e.preventDefault();

    const formData = new FormData(this);

    fetch('/api/send-message.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            customModal.error('Fehler beim Senden der Nachricht: ' + (data.error || 'Unbekannter Fehler'));
        }
    })
    .catch(error => {
        customModal.error('Fehler beim Senden der Nachricht');
        console.error(error);
    });
});

// Milestone Management Functions
function openAddMilestoneModal(orderId) {
    document.getElementById('addMilestone_orderId').value = orderId;
    document.getElementById('addMilestoneForm').reset();
    document.getElementById('addMilestone_orderId').value = orderId; // Set again after reset
    document.getElementById('addMilestoneModal').classList.remove('hidden');
}

function closeAddMilestoneModal() {
    document.getElementById('addMilestoneModal').classList.add('hidden');
}

function openEditMilestoneModal(id, title, description, estimatedCompletion) {
    document.getElementById('editMilestone_id').value = id;
    document.getElementById('editMilestone_title').value = title;
    document.getElementById('editMilestone_description').value = description;
    document.getElementById('editMilestone_estimatedCompletion').value = estimatedCompletion;
    document.getElementById('editMilestoneModal').classList.remove('hidden');
}

function closeEditMilestoneModal() {
    document.getElementById('editMilestoneModal').classList.add('hidden');
}

function addMilestone(event) {
    event.preventDefault();

    const formData = new FormData(event.target);
    formData.append('action', 'add_milestone');

    fetch('/admin/projects', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            customModal.success('Meilenstein erfolgreich hinzugefügt!').then(() => {
                location.reload();
            });
        } else {
            customModal.error('Fehler beim Hinzufügen des Meilensteins');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        customModal.error('Fehler beim Hinzufügen des Meilensteins');
    });
}

function editMilestone(event) {
    event.preventDefault();

    const formData = new FormData(event.target);
    formData.append('action', 'edit_milestone');

    fetch('/admin/projects', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            customModal.success('Meilenstein erfolgreich aktualisiert!').then(() => {
                location.reload();
            });
        } else {
            customModal.error('Fehler beim Aktualisieren des Meilensteins');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        customModal.error('Fehler beim Aktualisieren des Meilensteins');
    });
}

async function deleteMilestone(milestoneId) {
    const confirmed = await customModal.confirm(
        'Möchten Sie diesen Meilenstein wirklich löschen?',
        'Meilenstein löschen',
        { confirmText: 'Löschen', cancelText: 'Abbrechen' }
    );

    if (!confirmed) {
        return;
    }

    const formData = new FormData();
    formData.append('action', 'delete_milestone');
    formData.append('milestone_id', milestoneId);

    fetch('/admin/projects', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            customModal.success('Meilenstein erfolgreich gelöscht!').then(() => {
                location.reload();
            });
        } else {
            customModal.error('Fehler beim Löschen des Meilensteins');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        customModal.error('Fehler beim Löschen des Meilensteins');
    });
}

// File upload handling with duplicate prevention
let isUploading = false;

function handleFileUpload(input) {
    console.log('handleFileUpload() called');

    // Prevent multiple submissions
    if (isUploading) {
        console.warn('Upload already in progress, ignoring duplicate request');
        return;
    }

    // Check if files were selected
    if (!input.files || input.files.length === 0) {
        console.warn('No files selected');
        return;
    }

    console.log(`Starting upload for ${input.files.length} file(s):`, Array.from(input.files).map(f => f.name));

    isUploading = true;

    // Update UI to show uploading state
    const uploadLabel = document.getElementById('upload-label');
    const uploadText = document.getElementById('upload-text');
    const fileInput = document.getElementById('file-input');

    if (uploadLabel && uploadText) {
        uploadLabel.classList.add('opacity-75', 'cursor-not-allowed');
        uploadLabel.classList.remove('hover:from-orange-700', 'hover:to-orange-800');
        uploadText.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Wird hochgeladen...';
        fileInput.disabled = true;
    }

    // Use AJAX instead of form submit for better control
    const form = document.getElementById('file-upload-form');
    const formData = new FormData(form);

    console.log('Sending AJAX request to /api/upload-project-file.php');

    fetch('/api/upload-project-file.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        console.log('Upload response status:', response.status, 'redirected:', response.redirected);

        if (response.redirected) {
            console.log('Following redirect to:', response.url);
            window.location.href = response.url;
        } else if (response.ok) {
            console.log('Upload successful, reloading page');
            window.location.reload();
        } else {
            throw new Error('Upload failed with status: ' + response.status);
        }
    })
    .catch(error => {
        console.error('Upload error:', error);
        customModal.error('Fehler beim Hochladen der Dateien: ' + error.message);

        // Reset UI
        isUploading = false;
        if (uploadLabel && uploadText) {
            uploadLabel.classList.remove('opacity-75', 'cursor-not-allowed');
            uploadLabel.classList.add('hover:from-orange-700', 'hover:to-orange-800');
            uploadText.innerHTML = 'Dateien auswählen';
            fileInput.disabled = false;
            fileInput.value = ''; // Clear file input
        }

        console.log('UI reset, isUploading flag:', isUploading);
    });
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>
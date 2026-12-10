<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/ProjectManager.php';

if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$pageTitle = 'Meine Projekte - Dashboard';
$pageDescription = 'Verfolgen Sie den Fortschritt Ihrer Projekte und Meilensteine.';

$db = Database::getInstance();
$conn = $db->getConnection();
$projectManager = new ProjectManager($conn);
$userId = $_SESSION['user_id'];
$currentTab = $_GET['tab'] ?? 'overview';

// Get user's orders with project tracking
$stmt = $conn->prepare("
    SELECT o.*, s.name as service_name, s.category,
           COUNT(pm.id) as milestone_count,
           SUM(CASE WHEN pm.status = 'completed' THEN 1 ELSE 0 END) as completed_milestones
    FROM orders o
    LEFT JOIN services s ON o.service_id = s.id
    LEFT JOIN project_milestones pm ON o.id = pm.order_id
    WHERE o.user_id = ? AND o.status IN ('paid', 'processing', 'completed')
    GROUP BY o.id
    ORDER BY o.created_at DESC
");
$stmt->execute([$userId]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$selectedOrderId = $_GET['order_id'] ?? null;
$selectedOrder = null;
$milestones = [];
$updates = [];
$messages = [];
$files = [];
$progress = 0;
$projectManager_info = null;
$unreadCount = 0;

if ($selectedOrderId) {
    $stmt = $conn->prepare("
        SELECT o.*, s.name as service_name, s.category
        FROM orders o
        LEFT JOIN services s ON o.service_id = s.id
        WHERE o.id = ? AND o.user_id = ?
    ");
    $stmt->execute([$selectedOrderId, $userId]);
    $selectedOrder = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($selectedOrder) {
        $milestones = $projectManager->getProjectMilestones($selectedOrderId);
        $updates = $projectManager->getProjectUpdates($selectedOrderId);
        $progress = $projectManager->getProjectProgress($selectedOrderId);
        $messages = $projectManager->getMessages($selectedOrderId);
        $files = $projectManager->getProjectFiles($selectedOrderId);
        $projectManager_info = $projectManager->getAssignedProjectManager($selectedOrderId);
        $unreadCount = $projectManager->getUnreadCount($selectedOrderId, $userId);

        // Mark messages as read when viewing messages tab
        if ($currentTab === 'messages') {
            $projectManager->markMessagesAsRead($selectedOrderId, $userId);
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
    color: var(--ds-muted);
    border-bottom: 2px solid transparent;
    transition: color .15s ease, border-color .15s ease;
}

.tab-button:hover {
    color: var(--ds-navy-700);
}

.tab-button.active {
    color: var(--ds-ink);
    border-bottom-color: var(--ds-navy-700);
}

.tab-button .badge {
    position: absolute;
    top: 0.5rem;
    right: 0.5rem;
    background: var(--ds-danger);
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
    background: var(--ds-navy-700);
    color: white;
    border-bottom-right-radius: 0.25rem;
}

.message-bubble.received {
    margin-right: auto;
    background: var(--ds-surface-muted);
    color: var(--ds-ink);
    border-bottom-left-radius: 0.25rem;
}

.file-card {
    transition: transform .2s var(--ease-out), box-shadow .2s var(--ease-out);
}

@media (hover: hover) and (pointer: fine) {
    .file-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 15px -3px rgba(15, 29, 51, 0.1);
    }
}
</style>

<div class="max-w-7xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-3xl font-bold text-gray-900">Meine Projekte</h1>
    </div>

    <?php if (empty($orders)): ?>
        <div class="bg-white shadow-xl rounded-2xl p-8 text-center">
            <div class="w-20 h-20 bg-gradient-to-br from-blue-100 to-blue-200 rounded-full flex items-center justify-center mx-auto mb-4">
                <i class="fas fa-project-diagram text-3xl text-blue-600"></i>
            </div>
            <h3 class="text-xl font-bold text-gray-900 mb-2">Keine Projekte vorhanden</h3>
            <p class="text-gray-500 mb-6">Sie haben noch keine Projekte beauftragt.</p>
            <a href="/services" class="inline-flex items-center px-6 py-3 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-xl hover:from-blue-700 hover:to-blue-800 transition duration-200 shadow-lg hover:shadow-xl">
                <i class="fas fa-plus mr-2"></i>
                Projekt beauftragen
            </a>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
            <!-- Projects List Sidebar -->
            <div class="lg:col-span-1">
                <div class="bg-white shadow-xl rounded-2xl overflow-hidden sticky top-6">
                    <div class="p-4 bg-gradient-to-r from-blue-600 to-blue-700 text-white">
                        <h2 class="text-lg font-bold">Ihre Projekte</h2>
                        <p class="text-sm text-blue-100"><?= count($orders) ?> Projekt<?= count($orders) != 1 ? 'e' : '' ?></p>
                    </div>
                    <div class="divide-y divide-gray-200 max-h-96 overflow-y-auto">
                        <?php foreach ($orders as $order): ?>
                            <?php
                            $orderProgress = 0;
                            if ($order['milestone_count'] > 0) {
                                $orderProgress = round(($order['completed_milestones'] / $order['milestone_count']) * 100, 1);
                            }
                            $isActive = $selectedOrderId == $order['id'];
                            ?>
                            <div class="p-4 hover:bg-blue-50 cursor-pointer transition-colors duration-200 <?= $isActive ? 'bg-blue-50 border-r-4 border-blue-500' : '' ?>"
                                 onclick="window.location.href='/dashboard/projects?order_id=<?= $order['id'] ?>'">
                                <div class="flex items-start justify-between mb-2">
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-bold text-gray-900 truncate">
                                            #<?= $order['id'] ?>
                                        </p>
                                        <p class="text-xs text-gray-600 truncate">
                                            <?= htmlspecialchars($order['service_name']) ?>
                                        </p>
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
                                    <div class="bg-gradient-to-r from-blue-500 to-blue-600 h-1.5 rounded-full transition duration-300"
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
                                    <div class="w-12 h-12 bg-gradient-to-br from-blue-500 to-blue-700 rounded-xl flex items-center justify-center">
                                        <i class="fas fa-project-diagram text-white text-xl"></i>
                                    </div>
                                    <div>
                                        <h2 class="text-2xl font-bold text-gray-900">
                                            <?= htmlspecialchars($selectedOrder['service_name']) ?>
                                        </h2>
                                        <p class="text-sm text-gray-500">
                                            Auftrag #<?= $selectedOrder['id'] ?> • Bestellt am <?= date('d.m.Y', strtotime($selectedOrder['created_at'])) ?>
                                        </p>
                                    </div>
                                </div>

                                <?php if ($projectManager_info): ?>
                                    <div class="flex items-center gap-2 mt-3 p-3 bg-blue-50 rounded-lg border border-blue-100">
                                        <div class="w-10 h-10 bg-gradient-to-br from-blue-500 to-blue-700 rounded-full flex items-center justify-center">
                                            <span class="text-white font-bold text-sm">
                                                <?= strtoupper(substr($projectManager_info['first_name'], 0, 1) . substr($projectManager_info['last_name'], 0, 1)) ?>
                                            </span>
                                        </div>
                                        <div>
                                            <p class="text-xs text-blue-600 font-semibold">Ihr Projekt-Manager</p>
                                            <p class="text-sm font-bold text-gray-900">
                                                <?= htmlspecialchars($projectManager_info['first_name'] . ' ' . $projectManager_info['last_name']) ?>
                                            </p>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="text-right">
                                <div class="text-4xl font-bold bg-gradient-to-r from-blue-600 to-blue-700 bg-clip-text text-transparent">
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
                                <button onclick="switchTab('downloads')"
                                        class="tab-button <?= $currentTab === 'downloads' ? 'active' : '' ?>">
                                    <i class="fas fa-download mr-2"></i>
                                    Downloads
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
                            <!-- Tab 1: Overview (Milestones) -->
                            <div id="tab-overview" class="tab-content <?= $currentTab === 'overview' ? 'active' : '' ?>">
                                <?php if (empty($milestones)): ?>
                                    <div class="text-center py-12">
                                        <div class="w-20 h-20 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-4">
                                            <i class="fas fa-info-circle text-blue-600 text-3xl"></i>
                                        </div>
                                        <h3 class="text-lg font-bold text-gray-900 mb-2">Projektplanung läuft</h3>
                                        <p class="text-gray-600">
                                            Ihr Projekt-Manager erstellt gerade die Meilensteine für Ihr Projekt.
                                            Sie werden in Kürze hier angezeigt.
                                        </p>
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
                                            <div class="bg-gradient-to-r from-blue-500 to-blue-600 h-3 rounded-full transition duration-300"
                                                 style="width: <?= $progress ?>%"></div>
                                        </div>
                                    </div>

                                    <!-- Milestones Timeline -->
                                    <div class="space-y-6">
                                        <?php foreach ($milestones as $index => $milestone): ?>
                                            <div class="relative">
                                                <?php if ($index < count($milestones) - 1): ?>
                                                    <div class="absolute left-6 top-14 w-0.5 h-20 <?= $milestone['status'] === 'completed' ? 'bg-green-400' : 'bg-gray-300' ?>"></div>
                                                <?php endif; ?>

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
                                                    <div class="flex-1 bg-gray-50 rounded-xl p-5 hover:shadow-md transition-shadow duration-200">
                                                        <div class="flex items-center justify-between mb-3">
                                                            <h4 class="text-lg font-bold text-gray-900">
                                                                <?= htmlspecialchars($milestone['title']) ?>
                                                            </h4>
                                                            <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-semibold
                                                                <?php
                                                                switch($milestone['status']) {
                                                                    case 'completed': echo 'bg-green-100 text-green-800'; break;
                                                                    case 'in_progress': echo 'bg-blue-100 text-blue-800'; break;
                                                                    case 'blocked': echo 'bg-red-100 text-red-800'; break;
                                                                    default: echo 'bg-gray-100 text-gray-800';
                                                                }
                                                                ?>">
                                                                <?php
                                                                switch($milestone['status']) {
                                                                    case 'pending': echo 'Ausstehend'; break;
                                                                    case 'in_progress': echo 'In Bearbeitung'; break;
                                                                    case 'completed': echo 'Abgeschlossen'; break;
                                                                    case 'blocked': echo 'Blockiert'; break;
                                                                }
                                                                ?>
                                                            </span>
                                                        </div>
                                                        <p class="text-gray-700 mb-3">
                                                            <?= htmlspecialchars($milestone['description']) ?>
                                                        </p>

                                                        <div class="flex items-center gap-4 text-sm text-gray-600">
                                                            <?php if ($milestone['estimated_completion']): ?>
                                                                <span class="flex items-center">
                                                                    <i class="fas fa-calendar mr-2 text-blue-500"></i>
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
                                                            <div class="mt-4 p-3 bg-white rounded-lg border-l-4 border-blue-500">
                                                                <div class="font-semibold text-gray-900 mb-1 text-sm">
                                                                    <i class="fas fa-sticky-note mr-2 text-blue-500"></i>Notizen:
                                                                </div>
                                                                <p class="text-sm text-gray-700"><?= nl2br(htmlspecialchars($milestone['notes'])) ?></p>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>

                                    <!-- Project Updates -->
                                    <?php if (!empty($updates)): ?>
                                        <div class="mt-8">
                                            <h3 class="text-lg font-bold text-gray-900 mb-4">
                                                <i class="fas fa-bell mr-2 text-blue-600"></i>
                                                Projekt-Updates
                                            </h3>
                                            <div class="space-y-3">
                                                <?php foreach ($updates as $update): ?>
                                                    <div class="border-l-4 border-blue-500 pl-4 bg-blue-50 p-4 rounded-r-xl hover:shadow-md transition-shadow duration-200">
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
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>

                            <!-- Tab 2: Messages (Chat) -->
                            <div id="tab-messages" class="tab-content <?= $currentTab === 'messages' ? 'active' : '' ?>">
                                <div class="flex flex-col h-[600px]">
                                    <!-- Messages Container -->
                                    <div id="messages-container" class="flex-1 overflow-y-auto p-4 space-y-3 bg-gray-50 rounded-lg mb-4">
                                        <?php if (empty($messages)): ?>
                                            <div class="text-center py-12">
                                                <div class="w-20 h-20 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-4">
                                                    <i class="fas fa-comments text-blue-600 text-3xl"></i>
                                                </div>
                                                <h3 class="text-lg font-bold text-gray-900 mb-2">Keine Nachrichten</h3>
                                                <p class="text-gray-600">Starten Sie eine Unterhaltung mit Ihrem Projekt-Manager.</p>
                                            </div>
                                        <?php else: ?>
                                            <?php foreach ($messages as $message): ?>
                                                <?php $isSent = $message['sender_id'] === $userId; ?>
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
                                                            </div>
                                                        <?php endif; ?>
                                                        <p class="whitespace-pre-wrap break-words"><?= nl2br(htmlspecialchars($message['message'])) ?></p>

                                                        <?php if (!empty($message['attachments'])): ?>
                                                            <div class="mt-2 pt-2 border-t <?= $isSent ? 'border-blue-400' : 'border-gray-300' ?>">
                                                                <?php foreach ($message['attachments'] as $attachment): ?>
                                                                    <a href="/api/download-attachment.php?id=<?= $attachment['id'] ?>"
                                                                       class="flex items-center gap-2 text-sm <?= $isSent ? 'text-blue-100 hover:text-white' : 'text-blue-600 hover:text-blue-800' ?>">
                                                                        <i class="fas fa-paperclip"></i>
                                                                        <span><?= htmlspecialchars($attachment['filename']) ?></span>
                                                                        <span class="text-xs">(<?= number_format($attachment['file_size'] / 1024, 1) ?> KB)</span>
                                                                    </a>
                                                                <?php endforeach; ?>
                                                            </div>
                                                        <?php endif; ?>

                                                        <div class="text-xs mt-2 <?= $isSent ? 'text-blue-200' : 'text-gray-500' ?>">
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
                                                          placeholder="Schreiben Sie eine Nachricht..."
                                                          class="w-full border border-gray-300 rounded-lg p-3 focus:ring-2 focus:ring-blue-500 focus:border-transparent resize-none"
                                                          required></textarea>
                                                <div class="mt-2 flex items-center gap-2">
                                                    <label class="cursor-pointer text-sm text-gray-600 hover:text-blue-600 flex items-center gap-1">
                                                        <i class="fas fa-paperclip"></i>
                                                        <span>Anhang</span>
                                                        <input type="file" name="attachments[]" multiple class="hidden" id="file-input" onchange="showSelectedFiles()">
                                                    </label>
                                                    <div id="selected-files" class="text-xs text-gray-600"></div>
                                                </div>
                                            </div>
                                            <button type="submit"
                                                    class="self-end px-6 py-3 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:from-blue-700 hover:to-blue-800 transition duration-200 shadow-lg hover:shadow-xl">
                                                <i class="fas fa-paper-plane mr-2"></i>
                                                Senden
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <!-- Tab 3: Downloads -->
                            <div id="tab-downloads" class="tab-content <?= $currentTab === 'downloads' ? 'active' : '' ?>">
                                <?php if (empty($files)): ?>
                                    <div class="text-center py-12">
                                        <div class="w-20 h-20 bg-purple-100 rounded-full flex items-center justify-center mx-auto mb-4">
                                            <i class="fas fa-file-download text-purple-600 text-3xl"></i>
                                        </div>
                                        <h3 class="text-lg font-bold text-gray-900 mb-2">Keine Dateien vorhanden</h3>
                                        <p class="text-gray-600 mb-6">Sobald Projekt-Dateien verfügbar sind, werden sie hier angezeigt.</p>

                                        <!-- Upload Form for Customers -->
                                        <form action="/api/upload-project-file.php" method="POST" enctype="multipart/form-data" class="max-w-md mx-auto">
                                            <input type="hidden" name="order_id" value="<?= $selectedOrderId ?>">
                                            <input type="hidden" name="category" value="feedback">

                                            <div class="border-2 border-dashed border-gray-300 rounded-xl p-8 hover:border-blue-500 transition-colors">
                                                <label class="cursor-pointer block">
                                                    <i class="fas fa-cloud-upload-alt text-4xl text-gray-400 mb-2"></i>
                                                    <p class="text-sm text-gray-600 mb-1">Dateien hochladen</p>
                                                    <p class="text-xs text-gray-500">Feedback, Screenshots, Dokumente</p>
                                                    <input type="file" name="files[]" multiple class="hidden" onchange="this.form.submit()">
                                                </label>
                                            </div>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <!-- File Categories -->
                                    <?php
                                    $categories = [
                                        'deliverable' => ['name' => 'Lieferungen', 'icon' => 'fa-box', 'color' => 'blue'],
                                        'source_code' => ['name' => 'Quellcode', 'icon' => 'fa-code', 'color' => 'green'],
                                        'documentation' => ['name' => 'Dokumentation', 'icon' => 'fa-file-alt', 'color' => 'purple'],
                                        'feedback' => ['name' => 'Feedback', 'icon' => 'fa-comment', 'color' => 'orange'],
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
                                                    <div class="file-card bg-white border border-gray-200 rounded-xl p-4 hover:border-<?= $catInfo['color'] ?>-500">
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
                                                                <?php if ($file['description']): ?>
                                                                    <p class="text-sm text-gray-600 mb-2"><?= htmlspecialchars($file['description']) ?></p>
                                                                <?php endif; ?>
                                                                <div class="flex gap-2">
                                                                    <a href="/api/download-file.php?id=<?= $file['id'] ?>"
                                                                       class="inline-flex items-center px-3 py-1.5 bg-gradient-to-r from-<?= $catInfo['color'] ?>-600 to-<?= $catInfo['color'] ?>-700 text-white rounded-lg hover:from-<?= $catInfo['color'] ?>-700 hover:to-<?= $catInfo['color'] ?>-800 text-sm">
                                                                        <i class="fas fa-download mr-2"></i>
                                                                        Download
                                                                    </a>
                                                                    <?php if ($file['version_count'] > 1): ?>
                                                                        <a href="/dashboard/projects?order_id=<?= $selectedOrderId ?>&tab=downloads&file_versions=<?= $file['id'] ?>"
                                                                           class="inline-flex items-center px-3 py-1.5 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 text-sm">
                                                                            <i class="fas fa-history mr-2"></i>
                                                                            Versionen (<?= $file['version_count'] ?>)
                                                                        </a>
                                                                    <?php endif; ?>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>

                                    <!-- Upload Section -->
                                    <div class="mt-8 p-6 bg-gradient-to-r from-blue-50 to-purple-50 rounded-xl border-2 border-dashed border-blue-200">
                                        <h3 class="text-lg font-bold text-gray-900 mb-2">
                                            <i class="fas fa-cloud-upload-alt mr-2 text-blue-600"></i>
                                            Dateien hochladen
                                        </h3>
                                        <p class="text-sm text-gray-600 mb-4">Laden Sie Feedback, Screenshots oder Dokumente hoch</p>
                                        <form action="/api/upload-project-file.php" method="POST" enctype="multipart/form-data">
                                            <input type="hidden" name="order_id" value="<?= $selectedOrderId ?>">
                                            <input type="hidden" name="category" value="feedback">
                                            <label class="cursor-pointer inline-flex items-center px-6 py-3 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-xl hover:from-blue-700 hover:to-blue-800 shadow-lg">
                                                <i class="fas fa-upload mr-2"></i>
                                                Dateien auswählen
                                                <input type="file" name="files[]" multiple class="hidden" onchange="this.form.submit()">
                                            </label>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Tab 4: Details -->
                            <div id="tab-details" class="tab-content <?= $currentTab === 'details' ? 'active' : '' ?>">
                                <div class="space-y-6">
                                    <!-- Order Information -->
                                    <div class="bg-gradient-to-r from-blue-50 to-blue-100 rounded-xl p-6 border border-blue-200">
                                        <h3 class="text-lg font-bold text-gray-900 mb-4">
                                            <i class="fas fa-file-invoice mr-2 text-blue-600"></i>
                                            Bestellinformationen
                                        </h3>
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                            <div>
                                                <label class="text-sm font-semibold text-gray-700">Bestell-ID</label>
                                                <p class="text-gray-900 font-mono">#<?= $selectedOrder['id'] ?></p>
                                            </div>
                                            <div>
                                                <label class="text-sm font-semibold text-gray-700">Bestelldatum</label>
                                                <p class="text-gray-900"><?= date('d.m.Y H:i', strtotime($selectedOrder['created_at'])) ?> Uhr</p>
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
                                                <label class="text-sm font-semibold text-gray-700">Projekttitel</label>
                                                <p class="text-gray-900"><?= htmlspecialchars($selectedOrder['project_title']) ?></p>
                                            </div>
                                            <div>
                                                <label class="text-sm font-semibold text-gray-700">Betrag</label>
                                                <p class="text-2xl font-bold text-blue-600">€<?= number_format($selectedOrder['total_amount'], 2) ?></p>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Status & Progress -->
                                    <div class="bg-white rounded-xl p-6 border border-gray-200">
                                        <h3 class="text-lg font-bold text-gray-900 mb-4">
                                            <i class="fas fa-chart-line mr-2 text-green-600"></i>
                                            Status & Fortschritt
                                        </h3>
                                        <div class="space-y-4">
                                            <div>
                                                <div class="flex items-center justify-between mb-2">
                                                    <label class="text-sm font-semibold text-gray-700">Projekt-Status</label>
                                                    <span class="px-3 py-1 rounded-full text-sm font-semibold
                                                        <?php
                                                        switch($selectedOrder['status']) {
                                                            case 'completed': echo 'bg-green-100 text-green-800'; break;
                                                            case 'processing': echo 'bg-blue-100 text-blue-800'; break;
                                                            case 'paid': echo 'bg-yellow-100 text-yellow-800'; break;
                                                            default: echo 'bg-gray-100 text-gray-800';
                                                        }
                                                        ?>">
                                                        <?php
                                                        switch($selectedOrder['status']) {
                                                            case 'completed': echo 'Abgeschlossen'; break;
                                                            case 'processing': echo 'In Bearbeitung'; break;
                                                            case 'paid': echo 'Bezahlt'; break;
                                                            default: echo ucfirst($selectedOrder['status']);
                                                        }
                                                        ?>
                                                    </span>
                                                </div>
                                                <div class="w-full bg-gray-200 rounded-full h-4">
                                                    <div class="bg-gradient-to-r from-blue-500 to-blue-600 h-4 rounded-full flex items-center justify-center text-xs text-white font-bold"
                                                         style="width: <?= $progress ?>%">
                                                        <?= $progress ?>%
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="grid grid-cols-3 gap-4 pt-4">
                                                <div class="text-center p-3 bg-gray-50 rounded-lg">
                                                    <div class="text-2xl font-bold text-gray-900"><?= count($milestones) ?></div>
                                                    <div class="text-xs text-gray-600">Meilensteine</div>
                                                </div>
                                                <div class="text-center p-3 bg-blue-50 rounded-lg">
                                                    <div class="text-2xl font-bold text-blue-600"><?= count($messages) ?></div>
                                                    <div class="text-xs text-blue-600">Nachrichten</div>
                                                </div>
                                                <div class="text-center p-3 bg-purple-50 rounded-lg">
                                                    <div class="text-2xl font-bold text-purple-600"><?= count($files) ?></div>
                                                    <div class="text-xs text-purple-600">Dateien</div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Project Manager Info -->
                                    <?php if ($projectManager_info): ?>
                                        <div class="bg-gradient-to-r from-purple-50 to-purple-100 rounded-xl p-6 border border-purple-200">
                                            <h3 class="text-lg font-bold text-gray-900 mb-4">
                                                <i class="fas fa-user-tie mr-2 text-purple-600"></i>
                                                Ihr Projekt-Manager
                                            </h3>
                                            <div class="flex items-center gap-4">
                                                <div class="w-16 h-16 bg-gradient-to-br from-purple-500 to-purple-700 rounded-full flex items-center justify-center">
                                                    <span class="text-white font-bold text-2xl">
                                                        <?= strtoupper(substr($projectManager_info['first_name'], 0, 1) . substr($projectManager_info['last_name'], 0, 1)) ?>
                                                    </span>
                                                </div>
                                                <div>
                                                    <h4 class="text-xl font-bold text-gray-900">
                                                        <?= htmlspecialchars($projectManager_info['first_name'] . ' ' . $projectManager_info['last_name']) ?>
                                                    </h4>
                                                    <p class="text-gray-600"><?= htmlspecialchars($projectManager_info['email']) ?></p>
                                                    <p class="text-sm text-gray-500 mt-1">
                                                        Zugewiesen am <?= date('d.m.Y', strtotime($projectManager_info['assigned_at'])) ?>
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Support Info -->
                                    <div class="bg-gradient-to-r from-gray-50 to-gray-100 rounded-xl p-6 border border-gray-200">
                                        <h3 class="text-lg font-bold text-gray-900 mb-2">
                                            <i class="fas fa-question-circle mr-2 text-gray-600"></i>
                                            Brauchen Sie Hilfe?
                                        </h3>
                                        <p class="text-gray-600 mb-4">
                                            Bei Fragen zu Ihrem Projekt können Sie jederzeit eine Nachricht an Ihren Projekt-Manager senden.
                                        </p>
                                        <a href="/dashboard/projects?order_id=<?= $selectedOrderId ?>&tab=messages"
                                           class="inline-flex items-center px-4 py-2 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:from-blue-700 hover:to-blue-800">
                                            <i class="fas fa-comments mr-2"></i>
                                            Nachricht senden
                                        </a>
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
    <?php endif; ?>
</div>

<script>
function switchTab(tabName) {
    // Update URL
    const url = new URL(window.location);
    url.searchParams.set('tab', tabName);
    window.history.pushState({}, '', url);

    // Hide all tabs
    document.querySelectorAll('.tab-content').forEach(tab => {
        tab.classList.remove('active');
    });

    // Remove active from all buttons
    document.querySelectorAll('.tab-button').forEach(btn => {
        btn.classList.remove('active');
    });

    // Show selected tab
    document.getElementById('tab-' + tabName).classList.add('active');

    // Add active to clicked button
    event.target.closest('.tab-button').classList.add('active');

    // Scroll messages to bottom when switching to messages tab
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

// Auto-scroll messages to bottom on page load
document.addEventListener('DOMContentLoaded', function() {
    const container = document.getElementById('messages-container');
    if (container) {
        container.scrollTop = container.scrollHeight;
    }

    // Auto-refresh messages every 30 seconds if on messages tab
    setInterval(() => {
        const messagesTab = document.getElementById('tab-messages');
        if (messagesTab && messagesTab.classList.contains('active')) {
            // Reload page to get new messages
            // In production, use AJAX to fetch new messages
            const url = new URL(window.location);
            if (url.searchParams.get('tab') === 'messages') {
                location.reload();
            }
        }
    }, 30000);
});

// Handle message form submission with AJAX (optional enhancement)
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
            // Reload page to show new message
            location.reload();
        } else {
            alert('Fehler beim Senden der Nachricht: ' + (data.error || 'Unbekannter Fehler'));
        }
    })
    .catch(error => {
        alert('Fehler beim Senden der Nachricht');
        console.error(error);
    });
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';
?>
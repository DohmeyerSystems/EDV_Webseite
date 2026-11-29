<?php
requireAuth();
requireRole('admin');

$db = getDB();

// Handle AJAX requests and status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if ($action === 'get_order_details' && isset($_POST['order_id'])) {
        header('Content-Type: application/json');
        
        $orderId = $_POST['order_id'];
        $stmt = $db->prepare("
            SELECT o.*, s.name as service_name, s.category as service_category,
                   ci.first_name, ci.last_name, ci.email, ci.company, 
                   ci.street, ci.city, ci.zip, ci.country
            FROM orders o
            LEFT JOIN services s ON o.service_id = s.id
            LEFT JOIN customer_info ci ON o.id = ci.order_id
            WHERE o.id = ?
        ");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($order) {
            echo json_encode(['success' => true, 'order' => $order]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Order not found']);
        }
        exit;
    }
    
    if ($action === 'update_status' && isset($_POST['orderId'])) {
        $orderId = $_POST['orderId'];
        $newStatus = $_POST['status'] ?? '';
        if (!empty($newStatus)) {
            $db->execute(
                "UPDATE orders SET status = ?, updated_at = NOW() WHERE id = ?",
                [$newStatus, $orderId]
            );
            $success = 'Status erfolgreich aktualisiert';
        }
    }
    
    if ($action === 'update_download_link' && isset($_POST['orderId'])) {
        $orderId = $_POST['orderId'];
        $downloadLink = $_POST['download_link'] ?? '';
        
        $stmt = $db->prepare("UPDATE orders SET download_link = ? WHERE id = ?");
        $stmt->execute([$downloadLink, $orderId]);
        
        echo json_encode(['success' => true, 'message' => 'Download-Link erfolgreich aktualisiert']);
        exit;
    }
}

// Get all orders with customer info
$orders = $db->fetchAll(
    "SELECT o.*, s.name as service_name, s.category as service_category,
            CONCAT(ci.first_name, ' ', ci.last_name) as customer_name,
            ci.email as customer_email, ci.company
     FROM orders o 
     LEFT JOIN services s ON o.service_id = s.id
     LEFT JOIN customer_info ci ON o.id = ci.order_id
     ORDER BY o.created_at DESC"
);

$pageTitle = 'Bestellungen verwalten - Admin - Dohmeyer Systems';

ob_start();
?>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <!-- Breadcrumb Navigation -->
    <nav class="mb-6">
        <ol class="flex items-center space-x-2 text-sm text-gray-600">
            <li><a href="/admin" class="hover:text-blue-600">Admin Dashboard</a></li>
            <li><span class="text-gray-400">/</span></li>
            <li class="text-gray-900">Bestellungen</li>
        </ol>
    </nav>

    <div class="mb-8">
        <h1 class="text-3xl font-bold text-gray-900">Bestellungen verwalten</h1>
        <p class="text-gray-600">Übersicht und Verwaltung aller Kundenbestellungen</p>
    </div>
    
    <?php if (isset($success)): ?>
        <div class="mb-6 rounded-md bg-green-50 p-4">
            <div class="text-sm text-green-800"><?php echo htmlspecialchars($success); ?></div>
        </div>
    <?php endif; ?>
    
    <!-- Statistics -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <?php
        $stats = [
            'total' => count($orders),
            'pending' => count(array_filter($orders, fn($o) => $o['status'] === 'pending')),
            'paid' => count(array_filter($orders, fn($o) => $o['status'] === 'paid')),
            'cancelled' => count(array_filter($orders, fn($o) => $o['status'] === 'cancelled'))
        ];
        ?>
        
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="p-2 bg-blue-100 rounded-lg">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-600">Gesamt</p>
                    <p class="text-2xl font-semibold text-gray-900"><?php echo $stats['total']; ?></p>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="p-2 bg-yellow-100 rounded-lg">
                    <svg class="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-600">Ausstehend</p>
                    <p class="text-2xl font-semibold text-gray-900"><?php echo $stats['pending']; ?></p>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="p-2 bg-green-100 rounded-lg">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-600">Bezahlt</p>
                    <p class="text-2xl font-semibold text-gray-900"><?php echo $stats['paid']; ?></p>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="p-2 bg-red-100 rounded-lg">
                    <svg class="w-6 h-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-600">Storniert</p>
                    <p class="text-2xl font-semibold text-gray-900"><?php echo $stats['cancelled']; ?></p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Orders Table -->
    <div class="bg-white shadow rounded-lg">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-lg font-semibold text-gray-900">Alle Bestellungen</h2>
        </div>
        
        <?php if (empty($orders)): ?>
            <div class="p-6 text-center">
                <p class="text-gray-500">Keine Bestellungen vorhanden.</p>
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ID</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Kunde</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Projekt</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Service</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Betrag</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Datum</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($orders as $order): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-mono text-gray-900">
                                    #<?php echo htmlspecialchars($order['order_id']); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($order['customer_name'] ?? 'Unbekannt'); ?></div>
                                    <div class="text-sm text-gray-500"><?php echo htmlspecialchars($order['customer_email'] ?? ''); ?></div>
                                    <?php if ($order['company']): ?>
                                        <div class="text-xs text-gray-400"><?php echo htmlspecialchars($order['company']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="text-sm text-gray-900"><?php echo htmlspecialchars($order['project_title']); ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm text-gray-900"><?php echo htmlspecialchars($order['service_name'] ?? 'Unbekannt'); ?></div>
                                    <div class="text-sm text-gray-500"><?php echo htmlspecialchars($order['service_category'] ?? ''); ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <form method="POST" class="inline">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="orderId" value="<?php echo $order['id']; ?>">
                                        <select name="status" onchange="this.form.submit()" 
                                                class="text-xs rounded-full px-2 py-1 font-semibold border-0 focus:ring-2 focus:ring-primary-500 
                                                <?php
                                                $statusColors = [
                                                    'pending' => 'bg-yellow-100 text-yellow-800',
                                                    'pending_payment' => 'bg-blue-100 text-blue-800',
                                                    'paid' => 'bg-green-100 text-green-800',
                                                    'cancelled' => 'bg-red-100 text-red-800',
                                                    'completed' => 'bg-purple-100 text-purple-800'
                                                ];
                                                echo $statusColors[$order['status']] ?? 'bg-gray-100 text-gray-800';
                                                ?>">
                                            <option value="pending" <?php echo $order['status'] === 'pending' ? 'selected' : ''; ?>>Ausstehend</option>
                                            <option value="pending_payment" <?php echo $order['status'] === 'pending_payment' ? 'selected' : ''; ?>>Zahlung ausstehend</option>
                                            <option value="paid" <?php echo $order['status'] === 'paid' ? 'selected' : ''; ?>>Bezahlt</option>
                                            <option value="completed" <?php echo $order['status'] === 'completed' ? 'selected' : ''; ?>>Abgeschlossen</option>
                                            <option value="cancelled" <?php echo $order['status'] === 'cancelled' ? 'selected' : ''; ?>>Storniert</option>
                                        </select>
                                    </form>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                    <?php echo formatPrice($order['total_amount']); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <?php echo formatDate($order['created_at']); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <button onclick="viewOrderDetails(<?= $order['id'] ?>)" 
                                            class="text-blue-600 hover:text-blue-900 mr-3">Details</button>
                                    
                                    <?php if ($order['status'] !== 'completed' && $order['status'] !== 'cancelled'): ?>
                                        <button onclick="completeProject('<?= $order['id'] ?>', '<?= htmlspecialchars($order['project_title']) ?>')" 
                                                class="text-green-600 hover:text-green-900 mr-3">
                                            <i class="fas fa-check-circle mr-1"></i>Abschließen
                                        </button>
                                    <?php endif; ?>
                                    
                                    <?php if ($order['service_category'] === 'minecraft' && $order['status'] === 'completed'): ?>
                                        <button onclick="showDownloadLink(<?= $order['id'] ?>, '<?= htmlspecialchars($order['project_title']) ?>')" 
                                                class="text-indigo-600 hover:text-indigo-900 mr-3">
                                            <i class="fas fa-download mr-1"></i>Download
                                        </button>
                                    <?php endif; ?>
                                    
                                    <?php if ($order['payment_id']): ?>
                                        <button onclick="viewPayment('<?php echo htmlspecialchars($order['payment_id']); ?>')" 
                                                class="text-purple-600 hover:text-purple-900">
                                            <i class="fas fa-credit-card mr-1"></i>Zahlung
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Toast Container -->
<div id="toastContainer" class="fixed top-4 right-4 z-[100] flex flex-col gap-2 pointer-events-none"></div>

<!-- Order Details Modal -->
<div id="orderModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden items-center justify-center z-50">
    <div class="bg-white rounded-xl shadow-2xl max-w-4xl w-full mx-4 max-h-[90vh] overflow-y-auto">
        <div class="px-6 py-4 border-b border-gray-200 flex justify-between items-center sticky top-0 bg-white rounded-t-xl">
            <h3 class="text-lg font-semibold text-gray-900" id="orderModalTitle">Bestellungsdetails</h3>
            <button onclick="closeOrderModal()" class="text-gray-400 hover:text-gray-600 hover:bg-gray-100 rounded-lg p-1.5 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>
        <div id="orderContent" class="p-6">
            <!-- Order content will be loaded here -->
        </div>
    </div>
</div>

<!-- Download Modal -->
<div id="downloadModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden items-center justify-center z-50">
    <div class="bg-white rounded-xl shadow-2xl max-w-lg w-full mx-4">
        <div class="px-6 py-4 border-b border-gray-200 flex justify-between items-center">
            <h3 class="text-lg font-semibold text-gray-900">Plugin Download</h3>
            <button onclick="closeDownloadModal()" class="text-gray-400 hover:text-gray-600 hover:bg-gray-100 rounded-lg p-1.5 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>
        <div class="p-6">
            <div class="text-center">
                <div class="mx-auto flex items-center justify-center h-14 w-14 rounded-full bg-green-100 mb-4">
                    <svg class="h-7 w-7 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M9 19l3 3m0 0l3-3m-3 3V10"></path>
                    </svg>
                </div>
                <h4 class="text-lg font-semibold text-gray-900 mb-1" id="downloadTitle">Plugin herunterladen</h4>
                <p class="text-sm text-gray-500 mb-6" id="downloadDescription">Laden Sie Ihr individuelles Minecraft Plugin herunter.</p>
                <div class="flex justify-center gap-3">
                    <button onclick="downloadPlugin()" class="inline-flex items-center gap-2 bg-green-600 text-white px-5 py-2.5 rounded-lg hover:bg-green-700 font-medium transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                        </svg>
                        Herunterladen
                    </button>
                    <button onclick="closeDownloadModal()" class="px-5 py-2.5 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium transition-colors">
                        Abbrechen
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Complete Project Confirm Modal -->
<div id="completeModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm hidden items-center justify-center z-50">
    <div class="bg-white rounded-xl shadow-2xl max-w-md w-full mx-4">
        <div class="p-6">
            <div class="flex items-start gap-4">
                <div class="flex-shrink-0 flex items-center justify-center h-12 w-12 rounded-full bg-green-100">
                    <svg class="h-6 w-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="flex-1 min-w-0">
                    <h3 class="text-base font-semibold text-gray-900">Projekt abschließen</h3>
                    <p class="text-sm text-gray-500 mt-1">Möchten Sie <span id="completeProjectName" class="font-medium text-gray-800"></span> wirklich als abgeschlossen markieren?</p>
                    <ul class="mt-3 space-y-1 text-sm text-gray-600">
                        <li class="flex items-center gap-2">
                            <svg class="w-3.5 h-3.5 text-green-500 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                            Status wird auf „Abgeschlossen" gesetzt
                        </li>
                        <li class="flex items-center gap-2">
                            <svg class="w-3.5 h-3.5 text-green-500 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                            Mollie-Auftrag wird aktualisiert
                        </li>
                        <li class="flex items-center gap-2">
                            <svg class="w-3.5 h-3.5 text-green-500 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                            Bestätigungs-E-Mail an den Kunden
                        </li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="px-6 pb-6 flex justify-end gap-3">
            <button onclick="closeCompleteModal()" id="completeCancelBtn"
                    class="px-4 py-2 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50 text-sm font-medium transition-colors">
                Abbrechen
            </button>
            <button onclick="confirmCompleteProject()" id="completeConfirmBtn"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-green-600 hover:bg-green-700 text-white text-sm font-medium transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                </svg>
                Ja, abschließen
            </button>
        </div>
    </div>
</div>

<script>
let currentOrderId = null;
let pendingCompleteOrderId = null;

// Store order data for JavaScript access
const orderData = <?= json_encode($orders) ?>;

// ── Toast Notifications ──────────────────────────────────────────────────────

function showToast(message, type = 'success') {
    const container = document.getElementById('toastContainer');
    const icons = {
        success: `<svg class="w-5 h-5 text-green-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>`,
        error:   `<svg class="w-5 h-5 text-red-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>`,
        info:    `<svg class="w-5 h-5 text-blue-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>`,
    };
    const borders = { success: 'border-green-200', error: 'border-red-200', info: 'border-blue-200' };

    const toast = document.createElement('div');
    toast.className = `pointer-events-auto flex items-start gap-3 bg-white border ${borders[type]} rounded-xl shadow-lg px-4 py-3 max-w-sm w-full transition-all duration-300 opacity-0 translate-x-4`;
    toast.innerHTML = `${icons[type]}<p class="text-sm text-gray-800 leading-snug flex-1">${message}</p><button onclick="this.closest('[data-toast]').remove()" class="text-gray-400 hover:text-gray-600 ml-1 flex-shrink-0"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>`;
    toast.dataset.toast = '';
    container.appendChild(toast);

    requestAnimationFrame(() => {
        toast.classList.replace('opacity-0', 'opacity-100');
        toast.classList.replace('translate-x-4', 'translate-x-0');
    });

    setTimeout(() => {
        toast.classList.replace('opacity-100', 'opacity-0');
        toast.classList.replace('translate-x-0', 'translate-x-4');
        setTimeout(() => toast.remove(), 300);
    }, 4500);
}

// ── Order Details Modal ──────────────────────────────────────────────────────

function viewOrderDetails(orderId) {
    const order = orderData.find(o => o.id == orderId);
    if (order) {
        displayOrderDetails(order);
    } else {
        showToast('Bestellung nicht gefunden', 'error');
    }
}

function displayOrderDetails(order) {
    const content = `
        <div class="space-y-6">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                <div>
                    <h4 class="text-sm font-semibold text-gray-500 uppercase tracking-wide mb-3">Bestellinformationen</h4>
                    <div class="space-y-2 text-sm">
                        <div class="flex justify-between"><span class="text-gray-500">Bestell-ID</span><span class="font-mono font-medium">${order.order_id || 'N/A'}</span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Projekt</span><span class="font-medium text-right max-w-[60%]">${order.project_title || 'N/A'}</span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Service</span><span>${order.service_name || 'Unbekannt'}</span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Kategorie</span><span>${order.service_category || 'Unbekannt'}</span></div>
                        <div class="flex justify-between items-center"><span class="text-gray-500">Status</span><span class="px-2 py-0.5 text-xs rounded-full font-medium ${getStatusColor(order.status)}">${getStatusText(order.status)}</span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Betrag</span><span class="font-semibold">${parseFloat(order.total_amount || 0).toFixed(2)} €</span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Erstellt</span><span>${formatDate(order.created_at)}</span></div>
                    </div>
                </div>
                <div>
                    <h4 class="text-sm font-semibold text-gray-500 uppercase tracking-wide mb-3">Kundeninformationen</h4>
                    <div class="space-y-2 text-sm">
                        ${order.company ? `<div class="flex justify-between"><span class="text-gray-500">Firma</span><span>${order.company}</span></div>` : ''}
                        <div class="flex justify-between"><span class="text-gray-500">Name</span><span>${order.customer_name || 'Unbekannt'}</span></div>
                        <div class="flex justify-between"><span class="text-gray-500">E-Mail</span><span>${order.customer_email || 'N/A'}</span></div>
                    </div>
                </div>
            </div>

            ${order.service_category === 'minecraft' ? `
            <div class="border-t pt-5">
                <h4 class="text-sm font-semibold text-gray-500 uppercase tracking-wide mb-3">Minecraft Plugin Management</h4>
                <div class="bg-blue-50 border border-blue-100 rounded-xl p-4 space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Download-Link</label>
                        <div class="flex gap-2">
                            <input type="url" id="downloadLink_${order.id}"
                                   value="${order.download_link || ''}"
                                   placeholder="https://example.com/plugin.jar"
                                   class="flex-1 rounded-lg border-gray-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                            <button onclick="updateDownloadLink(${order.id})"
                                    class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm hover:bg-blue-700 transition-colors font-medium">
                                Speichern
                            </button>
                        </div>
                        <p class="text-xs text-gray-500 mt-1">Direkter Download-Link für das fertige Plugin</p>
                    </div>
                    ${order.download_link ? `
                    <div class="bg-green-50 border border-green-200 rounded-lg p-3 flex items-center justify-between gap-3">
                        <span class="text-sm text-green-700 font-medium flex items-center gap-1.5">
                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                            Download-Link verfügbar
                        </span>
                        <div class="flex gap-2">
                            <a href="${order.download_link}" target="_blank"
                               class="text-xs bg-green-600 text-white px-3 py-1.5 rounded-lg hover:bg-green-700 transition-colors">
                                Testen
                            </a>
                            <button onclick="copyDownloadLink('${order.download_link}')"
                                    class="text-xs bg-white border border-gray-300 text-gray-700 px-3 py-1.5 rounded-lg hover:bg-gray-50 transition-colors">
                                Kopieren
                            </button>
                        </div>
                    </div>
                    ` : `
                    <div class="bg-amber-50 border border-amber-200 rounded-lg p-3">
                        <p class="text-sm text-amber-700 flex items-center gap-1.5">
                            <svg class="w-4 h-4 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
                            Kein Download-Link – Kunde kann das Plugin noch nicht herunterladen
                        </p>
                    </div>
                    `}
                </div>
            </div>
            ` : ''}
        </div>
    `;

    document.getElementById('orderContent').innerHTML = content;
    document.getElementById('orderModal').classList.remove('hidden');
    document.getElementById('orderModal').classList.add('flex');
}

// ── Helpers ──────────────────────────────────────────────────────────────────

function formatDate(dateString) {
    if (!dateString) return 'N/A';
    return new Date(dateString).toLocaleDateString('de-DE');
}

function getStatusColor(status) {
    const map = {
        completed:       'bg-purple-100 text-purple-800',
        paid:            'bg-green-100 text-green-800',
        pending_payment: 'bg-blue-100 text-blue-800',
        cancelled:       'bg-red-100 text-red-800',
        pending:         'bg-yellow-100 text-yellow-800',
    };
    return map[status] ?? 'bg-gray-100 text-gray-800';
}

function getStatusText(status) {
    const map = {
        completed:       'Abgeschlossen',
        paid:            'Bezahlt',
        pending_payment: 'Zahlung ausstehend',
        cancelled:       'Storniert',
        pending:         'Ausstehend',
    };
    return map[status] ?? status;
}

// ── Download Link ────────────────────────────────────────────────────────────

function updateDownloadLink(orderId) {
    const linkInput = document.getElementById(`downloadLink_${orderId}`);
    const downloadLink = linkInput.value.trim();

    fetch('/admin/orders', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=update_download_link&orderId=${orderId}&download_link=${encodeURIComponent(downloadLink)}`
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showToast('Download-Link erfolgreich gespeichert');
            const order = orderData.find(o => o.id == orderId);
            if (order) { order.download_link = downloadLink; displayOrderDetails(order); }
        } else {
            showToast('Fehler beim Speichern des Download-Links', 'error');
        }
    })
    .catch(() => showToast('Netzwerkfehler beim Speichern', 'error'));
}

function copyDownloadLink(downloadLink) {
    navigator.clipboard.writeText(downloadLink)
        .then(() => showToast('Link in die Zwischenablage kopiert'))
        .catch(() => {
            const ta = document.createElement('textarea');
            ta.value = downloadLink;
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            ta.remove();
            showToast('Link in die Zwischenablage kopiert');
        });
}

// ── Plugin Download Modal ────────────────────────────────────────────────────

function showDownloadLink(orderId, projectTitle) {
    currentOrderId = orderId;
    document.getElementById('downloadTitle').textContent = projectTitle;
    document.getElementById('downloadDescription').textContent = `Laden Sie das Plugin „${projectTitle}" herunter.`;
    document.getElementById('downloadModal').classList.remove('hidden');
    document.getElementById('downloadModal').classList.add('flex');
}

function downloadPlugin() {
    if (currentOrderId) {
        window.open(`/api/download/plugin/${currentOrderId}`, '_blank');
        closeDownloadModal();
    }
}

// ── Complete Project Modal ───────────────────────────────────────────────────

function completeProject(orderId, projectTitle) {
    pendingCompleteOrderId = orderId;
    document.getElementById('completeProjectName').textContent = `„${projectTitle}"`;
    document.getElementById('completeModal').classList.remove('hidden');
    document.getElementById('completeModal').classList.add('flex');
}

function closeCompleteModal() {
    document.getElementById('completeModal').classList.add('hidden');
    document.getElementById('completeModal').classList.remove('flex');
    pendingCompleteOrderId = null;
}

function confirmCompleteProject() {
    const orderId = pendingCompleteOrderId;
    if (!orderId) return;

    const confirmBtn = document.getElementById('completeConfirmBtn');
    const cancelBtn  = document.getElementById('completeCancelBtn');
    confirmBtn.innerHTML = `<svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/></svg> Wird abgeschlossen…`;
    confirmBtn.disabled = true;
    cancelBtn.disabled  = true;

    fetch('/api/complete-project.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ order_id: orderId })
    })
    .then(r => r.json())
    .then(data => {
        closeCompleteModal();
        if (data.success) {
            showToast('Projekt erfolgreich abgeschlossen – der Kunde wurde per E-Mail benachrichtigt.');
            setTimeout(() => window.location.reload(), 1800);
        } else {
            showToast(data.error || 'Fehler beim Abschließen des Projekts', 'error');
        }
    })
    .catch(() => {
        closeCompleteModal();
        showToast('Netzwerkfehler – bitte erneut versuchen', 'error');
    })
    .finally(() => {
        confirmBtn.disabled = false;
        cancelBtn.disabled  = false;
    });
}

// ── Modal close helpers ──────────────────────────────────────────────────────

function closeOrderModal() {
    document.getElementById('orderModal').classList.add('hidden');
    document.getElementById('orderModal').classList.remove('flex');
}

function closeDownloadModal() {
    document.getElementById('downloadModal').classList.add('hidden');
    document.getElementById('downloadModal').classList.remove('flex');
    currentOrderId = null;
}

function viewPayment(paymentId) {
    showToast(`Zahlungs-ID: ${paymentId}`, 'info');
}

// Close modals on backdrop click
['orderModal', 'downloadModal', 'completeModal'].forEach(id => {
    document.getElementById(id).addEventListener('click', function(e) {
        if (e.target === this) this.querySelector('button[onclick^="close"]')?.click();
    });
});

// Close modals on Escape
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        closeOrderModal();
        closeDownloadModal();
        closeCompleteModal();
    }
});

<?php if (!empty($_GET['order_id']) && is_numeric($_GET['order_id'])): ?>
document.addEventListener('DOMContentLoaded', function() {
    viewOrderDetails(<?= (int)$_GET['order_id'] ?>);
});
<?php endif; ?>
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>
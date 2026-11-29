<?php
require_once 'includes/functions.php';

// Check if user is admin
if (!isLoggedIn() || !isAdmin()) {
    header('Location: /login');
    exit();
}

$error = '';
$success = '';

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_status') {
    $orderId = $_POST['order_id'] ?? '';
    $newStatus = $_POST['new_status'] ?? '';
    
    if ($orderId && $newStatus) {
        try {
            $db = getDB();
            
            // Get order details
            $stmt = $db->prepare("SELECT * FROM orders WHERE order_id = ?");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($order) {
                $oldStatus = $order['status'];
                
                // Update order status in database
                $stmt = $db->prepare("UPDATE orders SET status = ?, updated_at = NOW() WHERE order_id = ?");
                $stmt->execute([$newStatus, $orderId]);
                
                // Update Mollie order status for all status changes
                if ($order['mollie_payment_id']) {
                    try {
                        require_once 'includes/mollie.php';
                        $mollieService = new MollieService();
                        $mollieService->updateOrderStatus($order['mollie_payment_id'], $newStatus);
                        error_log("Mollie order {$order['mollie_payment_id']} status updated to {$newStatus}");
                    } catch (Exception $e) {
                        error_log('Mollie update error: ' . $e->getMessage());
                        // Continue with local update even if Mollie update fails
                    }
                }
                
                // Send email notification if status changed
                if ($oldStatus !== $newStatus) {
                    // Get customer email
                    $customerEmail = '';
                    $userName = 'Kunde';
                    
                    // Try customer_info first
                    $customerStmt = $db->prepare("SELECT * FROM customer_info WHERE order_id = ?");
                    $customerStmt->execute([$order['id']]);
                    $customerInfo = $customerStmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($customerInfo) {
                        $customerEmail = $customerInfo['email'];
                        $userName = trim($customerInfo['first_name'] . ' ' . $customerInfo['last_name']);
                    } elseif ($order['user_id']) {
                        // Try users table
                        $userStmt = $db->prepare("SELECT * FROM users WHERE id = ?");
                        $userStmt->execute([$order['user_id']]);
                        $userInfo = $userStmt->fetch(PDO::FETCH_ASSOC);
                        
                        if ($userInfo) {
                            $customerEmail = $userInfo['email'];
                            $userName = trim($userInfo['first_name'] . ' ' . $userInfo['last_name']);
                        }
                    }
                    
                    // Send email if we have an address
                    if ($customerEmail) {
                        require_once 'includes/EmailService.php';
                        $emailService = new EmailService($db->getPDO());
                        
                        $orderDetails = [
                            'order_id' => $orderId,
                            'service_name' => $order['project_title'] ?? 'Custom Development Service',
                            'amount' => $order['total_amount'],
                            'status' => $newStatus
                        ];
                        
                        $userId = $order['user_id'] ?? $orderId;
                        $emailResult = $emailService->sendOrderStatusUpdateEmail($userId, $customerEmail, $userName, $orderDetails, $newStatus);
                        
                        if ($emailResult) {
                            $success = "Status erfolgreich aktualisiert und E-Mail versendet.";
                        } else {
                            $success = "Status aktualisiert, aber E-Mail-Versand fehlgeschlagen.";
                        }
                    } else {
                        $success = "Status erfolgreich aktualisiert.";
                    }
					
					
                    // Send Discord notification for status change
                    try {
                        require_once 'includes/DiscordWebhook.php';
                        $discord = new DiscordWebhook();

                        $discordOrderDetails = [
                            'order_id' => $orderId,
                            'customer_name' => $userName,
                            'service_name' => $order['project_title'] ?? 'Custom Development Service',
                            'project_title' => $order['project_title'] ?? 'Kein Titel',
                            'total_amount' => $order['total_amount'],
                            'status' => $newStatus
                        ];

                        $discord->sendOrderStatusUpdateNotification($discordOrderDetails, $oldStatus, $newStatus);
                    } catch (Exception $e) {
                        error_log("Discord: Benachrichtigung für Statusänderung fehlgeschlagen - " . $e->getMessage());
                        // Don't fail the status update if Discord notification fails
                    }
					
                } else {
                    $success = "Status bereits aktuell.";
                }
            } else {
                $error = "Bestellung nicht gefunden.";
            }
        } catch (Exception $e) {
            error_log('Order status update error: ' . $e->getMessage());
            $error = 'Fehler beim Aktualisieren des Status: ' . $e->getMessage();
        }
    } else {
        $error = 'Ungültige Parameter.';
    }
}

// Get all orders
$db = getDB();
$stmt = $db->prepare("SELECT * FROM orders ORDER BY created_at DESC");
$stmt->execute();
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Bestellverwaltung - Admin';
$pageDescription = 'Verwalten Sie alle Bestellungen und deren Status';

ob_start();
?>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <!-- Header with same style as admin dashboard -->
    <div class="mb-8">
        <h1 class="text-3xl font-bold text-gray-900">Bestellverwaltung</h1>
        <p class="text-gray-600">Verwalten Sie alle Bestellungen und deren Status</p>
    </div>

    <!-- Quick Navigation -->
    <div class="mb-8">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <a href="/admin" class="flex items-center p-3 border border-gray-200 rounded-lg hover:border-primary-300 hover:bg-primary-50 transition-colors">
                <div class="p-2 bg-blue-100 rounded-lg mr-3">
                    <i class="fas fa-home text-blue-600"></i>
                </div>
                <div>
                    <h3 class="font-medium text-gray-900">Dashboard</h3>
                    <p class="text-sm text-gray-500">Zurück zur Übersicht</p>
                </div>
            </a>
            
            <a href="/admin/users" class="flex items-center p-3 border border-gray-200 rounded-lg hover:border-primary-300 hover:bg-primary-50 transition-colors">
                <div class="p-2 bg-indigo-100 rounded-lg mr-3">
                    <i class="fas fa-users text-indigo-600"></i>
                </div>
                <div>
                    <h3 class="font-medium text-gray-900">Benutzer</h3>
                    <p class="text-sm text-gray-500">Verwalten</p>
                </div>
            </a>
            
            <a href="/admin/services" class="flex items-center p-3 border border-gray-200 rounded-lg hover:border-primary-300 hover:bg-primary-50 transition-colors">
                <div class="p-2 bg-green-100 rounded-lg mr-3">
                    <i class="fas fa-tools text-green-600"></i>
                </div>
                <div>
                    <h3 class="font-medium text-gray-900">Services</h3>
                    <p class="text-sm text-gray-500">Bearbeiten</p>
                </div>
            </a>
            
            <a href="/admin/invoices" class="flex items-center p-3 border border-gray-200 rounded-lg hover:border-primary-300 hover:bg-primary-50 transition-colors">
                <div class="p-2 bg-purple-100 rounded-lg mr-3">
                    <i class="fas fa-file-invoice text-purple-600"></i>
                </div>
                <div>
                    <h3 class="font-medium text-gray-900">Rechnungen</h3>
                    <p class="text-sm text-gray-500">Verwalten</p>
                </div>
            </a>
        </div>
    </div>

    <!-- Messages -->
    <?php if ($error): ?>
        <div class="mb-4 bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="mb-4 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded">
            <?php echo htmlspecialchars($success); ?>
        </div>
    <?php endif; ?>

                <div class="bg-white shadow overflow-hidden sm:rounded-md">
                    <div class="px-4 py-5 sm:px-6">
                        <h3 class="text-lg leading-6 font-medium text-gray-900">Alle Bestellungen</h3>
                        <p class="mt-1 max-w-2xl text-sm text-gray-500">Übersicht aller eingegangenen Bestellungen</p>
                    </div>
                    
                    <?php if (empty($orders)): ?>
                        <div class="px-4 py-5 sm:px-6 text-center text-gray-500">
                            Keine Bestellungen vorhanden.
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Bestellung</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Kunde</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Service</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Betrag</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Aktionen</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Datum</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($orders as $order): ?>
                                        <tr>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($order['order_id']); ?></div>
                                                <?php if ($order['mollie_payment_id']): ?>
                                                    <div class="text-xs text-gray-500">Mollie: <?php echo htmlspecialchars($order['mollie_payment_id']); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="text-sm text-gray-900"><?php echo htmlspecialchars($order['order_id']); ?></div>
                                                <div class="text-xs text-gray-500">Kunde</div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="text-sm text-gray-900"><?php echo htmlspecialchars($order['project_title'] ?? 'N/A'); ?></div>
                                                <div class="text-xs text-gray-500"><?php echo htmlspecialchars($order['service_category'] ?? ''); ?></div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="text-sm font-medium text-gray-900"><?php echo formatPrice($order['total_amount']); ?></div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <?php
                                                $statusColors = [
                                                    'pending' => 'bg-yellow-100 text-yellow-800',
                                                    'pending_payment' => 'bg-orange-100 text-orange-800',
                                                    'paid' => 'bg-green-100 text-green-800',
                                                    'in_progress' => 'bg-blue-100 text-blue-800',
                                                    'completed' => 'bg-emerald-100 text-emerald-800',
                                                    'delivered' => 'bg-purple-100 text-purple-800',
                                                    'cancelled' => 'bg-red-100 text-red-800'
                                                ];
                                                $statusColor = $statusColors[$order['status']] ?? 'bg-gray-100 text-gray-800';
                                                ?>
                                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?php echo $statusColor; ?>">
                                                    <?php echo htmlspecialchars($order['status']); ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <form method="POST" class="flex items-center space-x-2">
                                                    <input type="hidden" name="action" value="update_status">
                                                    <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($order['order_id']); ?>">
                                                    <select name="new_status" class="text-xs border-gray-300 rounded">
                                                        <option value="pending" <?php echo $order['status'] === 'pending' ? 'selected' : ''; ?>>Ausstehend</option>
                                                        <option value="paid" <?php echo $order['status'] === 'paid' ? 'selected' : ''; ?>>Bezahlt</option>
                                                        <option value="in_progress" <?php echo $order['status'] === 'in_progress' ? 'selected' : ''; ?>>In Bearbeitung</option>
                                                        <option value="completed" <?php echo $order['status'] === 'completed' ? 'selected' : ''; ?>>Abgeschlossen</option>
                                                        <option value="delivered" <?php echo $order['status'] === 'delivered' ? 'selected' : ''; ?>>Ausgeliefert</option>
                                                        <option value="cancelled" <?php echo $order['status'] === 'cancelled' ? 'selected' : ''; ?>>Storniert</option>
                                                    </select>
                                                    <button type="submit" class="text-xs bg-blue-600 text-white px-2 py-1 rounded hover:bg-blue-700">
                                                        Aktualisieren
                                                    </button>
                                                </form>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                <?php echo date('d.m.Y H:i', strtotime($order['created_at'])); ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>
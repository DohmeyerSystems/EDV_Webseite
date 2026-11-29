<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/MollieOrderManager.php';
require_once __DIR__ . '/../includes/EmailService.php';

session_start();

if (!isLoggedIn() || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Zugriff verweigert']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$orderId = $input['order_id'] ?? '';

if (empty($orderId)) {
    http_response_code(400);
    echo json_encode(['error' => 'Order ID ist erforderlich']);
    exit;
}

try {
    $db = getDB();
    
    // Get order details
    $order = $db->fetch("
        SELECT o.*, u.email, u.first_name, u.last_name, s.name as service_name 
        FROM orders o 
        LEFT JOIN users u ON o.user_id = u.id 
        LEFT JOIN services s ON o.service_id = s.id 
        WHERE o.id = ?
    ", [$orderId]);
    
    if (!$order) {
        http_response_code(404);
        echo json_encode(['error' => 'Bestellung nicht gefunden']);
        exit;
    }
    
    if ($order['status'] === 'completed') {
        http_response_code(400);
        echo json_encode(['error' => 'Projekt ist bereits abgeschlossen']);
        exit;
    }
    
    // Update order status to completed
    $db->execute("
        UPDATE orders 
        SET status = 'completed', updated_at = NOW() 
        WHERE id = ?
    ", [$orderId]);
    
    // Use MollieOrderManager to complete order and send emails
    $mollieManager = new MollieOrderManager($db->getPDO());
    $result = $mollieManager->completeOrder($orderId);
    
    if ($result) {
        echo json_encode([
            'success' => true,
            'message' => 'Projekt erfolgreich abgeschlossen',
            'order_id' => $orderId
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'message' => 'Projekt abgeschlossen (Mollie-Aktualisierung fehlgeschlagen)',
            'order_id' => $orderId
        ]);
    }
    
} catch (Exception $e) {
    error_log('Error completing project: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Fehler beim Abschließen des Projekts']);
}
?>
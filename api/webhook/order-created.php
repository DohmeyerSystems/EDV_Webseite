<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/ProjectManager.php';

/**
 * Webhook to automatically create project milestones for new orders
 * Called when a new order is created and paid
 */

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

try {
    $input = json_decode(file_get_contents('php://input'), true);
    $orderId = $input['order_id'] ?? null;
    
    if (!$orderId) {
        http_response_code(400);
        echo json_encode(['error' => 'Order ID required']);
        exit;
    }
    
    $db = getDB();
    $projectManager = new ProjectManager($db->getConnection());
    
    // Get order and service details
    $order = $db->fetch("
        SELECT o.*, s.category
        FROM orders o
        LEFT JOIN services s ON o.service_id = s.id
        WHERE o.id = ? AND o.status = 'paid'
    ", [$orderId])[0] ?? null;
    
    if (!$order) {
        http_response_code(404);
        echo json_encode(['error' => 'Order not found or not paid']);
        exit;
    }
    
    // Only create milestones for custom development services
    if (!in_array($order['category'], ['web_development', 'minecraft_plugin'])) {
        echo json_encode([
            'success' => true,
            'message' => 'No milestones needed for this service type'
        ]);
        exit;
    }
    
    // Check if milestones already exist
    $existingMilestones = $projectManager->getProjectMilestones($orderId);
    if (!empty($existingMilestones)) {
        echo json_encode([
            'success' => true,
            'message' => 'Milestones already exist for this order'
        ]);
        exit;
    }
    
    // Create default milestones
    $result = $projectManager->autoCreateMilestones($orderId, $order['category']);
    
    if ($result) {
        // Add initial project update
        $projectManager->addProjectUpdate(
            $orderId,
            'Projekt gestartet',
            'Das Projekt wurde erfolgreich gestartet. Die Meilensteine wurden erstellt und die Entwicklung kann beginnen.',
            null
        );
        
        echo json_encode([
            'success' => true,
            'message' => 'Project milestones created successfully'
        ]);
    } else {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => 'Failed to create milestones'
        ]);
    }
    
} catch (Exception $e) {
    error_log('Error in order-created webhook: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Internal server error'
    ]);
}
?>
<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Check authentication
session_start();
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$path = $_SERVER['REQUEST_URI'];
$pathParts = explode('/', trim($path, '/'));

try {
    $db = getDB();
    
    if ($method === 'GET') {
        // GET /api/order/{id} - Get order details
        if (isset($pathParts[2]) && is_numeric($pathParts[2])) {
            $orderId = $pathParts[2];
            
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
                echo json_encode([
                    'success' => true,
                    'order' => $order
                ]);
            } else {
                http_response_code(404);
                echo json_encode([
                    'success' => false,
                    'error' => 'Order not found'
                ]);
            }
        } else {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => 'Invalid order ID'
            ]);
        }
        
    } else {
        http_response_code(405);
        echo json_encode([
            'success' => false,
            'error' => 'Method not allowed'
        ]);
    }
    
} catch (Exception $e) {
    error_log("Order API Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Internal server error'
    ]);
}
?>
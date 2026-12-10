<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Check authentication
session_start();
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token
if (!isLoggedIn()) {
    http_response_code(401);
    echo 'Unauthorized';
    exit;
}

$path = $_SERVER['REQUEST_URI'];
$pathParts = explode('/', trim($path, '/'));

// Extract order ID from URL pattern: /api/download/plugin/{id}
if (!isset($pathParts[3]) || !is_numeric($pathParts[3])) {
    http_response_code(400);
    echo 'Invalid order ID';
    exit;
}

$orderId = $pathParts[3];

try {
    $db = getDB();
    
    // Get order details with verification
    $stmt = $db->prepare("
        SELECT o.*, s.name as service_name, s.category as service_category,
               ci.email as customer_email
        FROM orders o
        LEFT JOIN services s ON o.service_id = s.id
        LEFT JOIN customer_info ci ON o.id = ci.order_id
        WHERE o.id = ? AND s.category = 'minecraft' AND o.status = 'completed'
    ");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$order) {
        http_response_code(404);
        echo 'Plugin not found or not available for download';
        exit;
    }
    
    // Check if user is admin or the customer who ordered
    $isAdmin = hasRole('admin');
    $isCustomer = (!$isAdmin && isset($_SESSION['user_email']) && $_SESSION['user_email'] === $order['customer_email']);
    
    if (!$isAdmin && !$isCustomer) {
        http_response_code(403);
        echo 'Access denied';
        exit;
    }
    
    // Generate plugin file (in production, this would be the actual compiled plugin)
    $pluginName = sanitizeFilename($order['project_title']);
    $fileName = $pluginName . '.jar';
    
    // Set download headers
    header('Content-Type: application/java-archive');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    header('Content-Length: ' . strlen(generateDemoPlugin($order)));
    
    // Output plugin content
    echo generateDemoPlugin($order);
    
    // Log download
    $stmt = $db->prepare("
        INSERT INTO download_log (order_id, downloaded_at, downloaded_by) 
        VALUES (?, NOW(), ?)
    ");
    try {
        $stmt->execute([$orderId, $_SESSION['user_id'] ?? 'unknown']);
    } catch (Exception $e) {
        // Table might not exist, ignore logging error
    }
    
} catch (Exception $e) {
    error_log("Plugin Download Error: " . $e->getMessage());
    http_response_code(500);
    echo 'Error generating plugin download';
}

function sanitizeFilename($filename) {
    // Remove or replace invalid characters
    $filename = preg_replace('/[^a-zA-Z0-9_-]/', '_', $filename);
    return substr($filename, 0, 50); // Limit length
}

function generateDemoPlugin($order) {
    // In production, this would generate or retrieve the actual plugin file
    // For demo purposes, create a simple text file with order information
    $content = "# Minecraft Plugin - " . $order['project_title'] . "\n\n";
    $content .= "Bestellung: " . $order['order_id'] . "\n";
    $content .= "Service: " . $order['service_name'] . "\n";
    $content .= "Erstellt: " . date('Y-m-d H:i:s') . "\n\n";
    $content .= "Dies ist ein Demo-Plugin für Dohmeyer-Systems.\n";
    $content .= "In der Produktionsversion würde hier die echte Plugin-JAR-Datei heruntergeladen.\n\n";
    $content .= "Vielen Dank für Ihr Vertrauen!\n";
    $content .= "Dohmeyer-Systems Team";
    
    return $content;
}
?>
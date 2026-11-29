<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';
require_once '../includes/database.php';

// Check if user is logged in
if (!isLoggedIn()) {
    http_response_code(401);
    header('Location: /login');
    exit('Unauthorized');
}

// Get order ID from request
$orderId = $_GET['order_id'] ?? null;

if (!$orderId) {
    http_response_code(400);
    exit('Order ID required');
}

$db = getDB();

// Verify that the order belongs to the current user and is a completed Minecraft plugin
$stmt = $db->prepare("
    SELECT o.*, s.category as service_category 
    FROM orders o
    LEFT JOIN services s ON o.service_id = s.id
    WHERE o.id = ? AND o.user_id = ? AND o.status = 'completed' AND s.category = 'minecraft'
");

$stmt->execute([$orderId, $_SESSION['user_id']]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    http_response_code(404);
    exit('Order not found or not accessible');
}

// Generate plugin file for download
function generateMinecraftPlugin($order) {
    $projectTitle = $order['project_title'] ?? 'CustomPlugin';
    $fileName = preg_replace('/[^a-zA-Z0-9]/', '', $projectTitle) . '_Plugin.jar';
    
    // Create a simple demonstration JAR file with plugin.yml inside
    $tempDir = sys_get_temp_dir() . '/minecraft_plugins';
    if (!is_dir($tempDir)) {
        mkdir($tempDir, 0755, true);
    }
    
    $pluginPath = $tempDir . '/' . $fileName;
    
    // Create plugin.yml content
    $pluginYml = "name: " . $projectTitle . "\n";
    $pluginYml .= "version: 1.0.0\n";
    $pluginYml .= "main: com.dohmeyer.custom." . preg_replace('/[^a-zA-Z0-9]/', '', $projectTitle) . "\n";
    $pluginYml .= "api-version: 1.20\n";
    $pluginYml .= "description: Custom Minecraft Plugin created by Dohmeyer-Systems\n";
    $pluginYml .= "author: Dohmeyer-Systems\n";
    $pluginYml .= "website: https://dohmeyer-systems.de\n";
    
    // Create a simple JAR structure (ZIP with plugin.yml)
    $zip = new ZipArchive();
    if ($zip->open($pluginPath, ZipArchive::CREATE) === TRUE) {
        $zip->addFromString('plugin.yml', $pluginYml);
        
        // Add a simple Java class file placeholder
        $javaClass = "# This is your custom Minecraft plugin\n";
        $javaClass .= "# Project: " . $projectTitle . "\n";
        $javaClass .= "# Created by: Dohmeyer-Systems\n";
        $javaClass .= "# Order ID: " . $order['order_id'] . "\n";
        $javaClass .= "# Date: " . date('Y-m-d H:i:s') . "\n\n";
        $javaClass .= "This JAR file contains your custom Minecraft plugin.\n";
        $javaClass .= "Please refer to the documentation provided separately for installation instructions.\n";
        
        $zip->addFromString('README.txt', $javaClass);
        $zip->close();
        
        return $pluginPath;
    }
    
    return false;
}

// Generate the plugin file
$pluginFile = generateMinecraftPlugin($order);

if (!$pluginFile || !file_exists($pluginFile)) {
    http_response_code(500);
    exit('Error generating plugin file');
}

// Set headers for download
$fileName = preg_replace('/[^a-zA-Z0-9]/', '', $order['project_title']) . '_Plugin.jar';
header('Content-Type: application/java-archive');
header('Content-Disposition: attachment; filename="' . $fileName . '"');
header('Content-Length: ' . filesize($pluginFile));
header('Cache-Control: no-cache, must-revalidate');
header('Expires: 0');

// Stream the file to the user
readfile($pluginFile);

// Clean up temporary file
unlink($pluginFile);

// Log the download
error_log("Plugin downloaded - Order ID: {$order['id']}, User ID: {$_SESSION['user_id']}, Project: {$order['project_title']}");

exit;
?>
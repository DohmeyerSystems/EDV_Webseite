<?php
/**
 * API Endpoint: Discord Bot Server Resources
 * Returns live status and resource usage for a server
 */

header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token
require_once __DIR__ . '/../includes/PterodactylService.php';

// Check authentication
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Nicht autorisiert']);
    exit;
}

// Only accept GET
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Nur GET erlaubt']);
    exit;
}

$identifier = $_GET['identifier'] ?? null;

if (!$identifier) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Identifier erforderlich']);
    exit;
}

$db = getDB();
$userId = $_SESSION['user_id'];

// Verify user owns this server
$server = $db->query("
    SELECT * FROM discord_bot_servers
    WHERE pterodactyl_server_identifier = ? AND user_id = ?
", [$identifier, $userId])->fetch(PDO::FETCH_ASSOC);

if (!$server) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Server nicht gefunden oder keine Berechtigung']);
    exit;
}

// Check if server is suspended in database - skip API call
if ($server['status'] === 'suspended') {
    echo json_encode([
        'success' => true,
        'status' => 'suspended',
        'error_type' => 'suspended',
        'message' => 'Dieser Server ist aufgrund ausstehender Zahlungen suspendiert. Bitte erneuern Sie Ihr Abonnement, um den Server wieder zu aktivieren.',
        'resources' => [
            'cpu_absolute' => 0,
            'memory_bytes' => 0,
            'disk_bytes' => 0
        ]
    ]);
    exit;
}

// Initialize Pterodactyl service
$pterodactyl = new PterodactylService($db->getConnection());

if (!$pterodactyl->isConfigured()) {
    http_response_code(500);
    error_log('Discord-Bot: Pterodactyl ist nicht konfiguriert');
    echo json_encode(['success' => false, 'error' => 'Die Bot-Steuerung ist gerade nicht erreichbar. Bitte versuchen Sie es später noch einmal.']);
    exit;
}

try {
    $resourcesData = $pterodactyl->getServerResources($identifier);

    // Extract status and resources in the format expected by the frontend
    $status = $resourcesData['current_state'] ?? 'unknown';
    $resources = $resourcesData['resources'] ?? [];

    echo json_encode([
        'success' => true,
        'status' => $status,
        'resources' => [
            'cpu_absolute' => $resources['cpu_absolute'] ?? 0,
            'memory_bytes' => $resources['memory_bytes'] ?? 0,
            'disk_bytes' => $resources['disk_bytes'] ?? 0
        ]
    ]);
} catch (Exception $e) {
    error_log("Discord Bot Resources Error: " . $e->getMessage());

    // Check if this is a server suspended error (409)
    if (strpos($e->getMessage(), 'SERVER_SUSPENDED:') === 0) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'error' => 'Server ist suspendiert',
            'error_type' => 'suspended',
            'status' => 'suspended',
            'message' => 'Dieser Server ist aufgrund ausstehender Zahlungen suspendiert. Bitte erneuern Sie Ihr Abonnement, um den Server wieder zu aktivieren.'
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Das hat nicht geklappt. Bitte versuchen Sie es noch einmal.']);
    }
}
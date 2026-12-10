<?php
/**
 * Discord Bot WebSocket Credentials API
 * Returns fresh WebSocket credentials for the console
 */

// Start session for authentication
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token
require_once __DIR__ . '/../includes/PterodactylService.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Nicht angemeldet']);
    exit;
}

$identifier = $_GET['identifier'] ?? '';

if (empty($identifier)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Server-Identifier fehlt']);
    exit;
}

try {
    $db = getDB();
    $userId = $_SESSION['user_id'];

    // Verify user owns this server
    $server = $db->query("
        SELECT dbs.*
        FROM discord_bot_servers dbs
        WHERE dbs.pterodactyl_server_identifier = ?
        AND dbs.user_id = ?
    ", [$identifier, $userId])->fetch(PDO::FETCH_ASSOC);

    if (!$server) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Server nicht gefunden oder keine Berechtigung']);
        exit;
    }

    // Get fresh WebSocket credentials from Pterodactyl
    $pterodactyl = new PterodactylService($db->getConnection());

    if (!$pterodactyl->isConfigured()) {
        echo json_encode([
            'success' => false,
            'error' => 'Pterodactyl nicht konfiguriert'
        ]);
        exit;
    }

    $wsCredentials = $pterodactyl->getWebsocketCredentials($identifier);

    if (empty($wsCredentials['data']['socket']) || empty($wsCredentials['data']['token'])) {
        echo json_encode([
            'success' => false,
            'error' => 'WebSocket-Credentials nicht verfügbar'
        ]);
        exit;
    }

    echo json_encode([
        'success' => true,
        'socket' => $wsCredentials['data']['socket'],
        'token' => $wsCredentials['data']['token']
    ]);

} catch (Exception $e) {
    error_log("Discord Bot WebSocket API Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Fehler beim Abrufen der WebSocket-Credentials',
        'debug' => ENVIRONMENT === 'development' ? $e->getMessage() : null
    ]);
}
<?php
/**
 * API Endpoint: Discord Bot Server Actions
 * Handles power control, commands, backups, and file operations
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

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Nur POST erlaubt']);
    exit;
}

$db = getDB();
$userId = $_SESSION['user_id'];

// Parse JSON input
$input = json_decode(file_get_contents('php://input'), true);
$identifier = $input['identifier'] ?? null;
$action = $input['action'] ?? null;

if (!$identifier || !$action) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Identifier und Action erforderlich']);
    exit;
}

// Verify user owns this server and get subscription details
$server = $db->query("
    SELECT dbs.*, dbsub.next_billing_date
    FROM discord_bot_servers dbs
    LEFT JOIN discord_bot_subscriptions dbsub ON dbs.subscription_id = dbsub.id
    WHERE dbs.pterodactyl_server_identifier = ? AND dbs.user_id = ?
", [$identifier, $userId])->fetch(PDO::FETCH_ASSOC);

if (!$server) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Server nicht gefunden oder keine Berechtigung']);
    exit;
}

// Check server is active
if ($server['status'] !== 'active') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Server ist nicht aktiv']);
    exit;
}

// Check if payment is overdue (more than 1 day)
if ($server['next_billing_date']) {
    $nextBilling = new DateTime($server['next_billing_date']);
    $now = new DateTime();
    if ($nextBilling < $now) {
        $daysOverdue = $now->diff($nextBilling)->days;
        if ($daysOverdue >= 1) {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'error' => 'Gesperrt, weil eine Zahlung offen ist. Unter „Verwalten“ können Sie sie begleichen.'
            ]);
            exit;
        }
    }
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
    switch ($action) {
        // Power actions
        case 'start':
        case 'stop':
        case 'restart':
        case 'kill':
            $result = $pterodactyl->sendPowerAction($identifier, $action);
            echo json_encode(['success' => $result]);
            break;

        // Send command
        case 'command':
            $command = $input['command'] ?? '';
            if (empty($command)) {
                echo json_encode(['success' => false, 'error' => 'Kein Befehl angegeben']);
                exit;
            }
            $result = $pterodactyl->sendCommand($identifier, $command);
            echo json_encode(['success' => $result]);
            break;

        // Backup actions
        case 'backup_create':
            $name = $input['name'] ?? null;
            $backup = $pterodactyl->createBackup($identifier, $name);
            echo json_encode(['success' => true, 'backup' => $backup]);
            break;

        case 'backup_restore':
            $backupUuid = $input['backup_uuid'] ?? null;
            if (!is_string($backupUuid) || !PterodactylService::isBackupUuid($backupUuid)) {
                echo json_encode(['success' => false, 'error' => 'Backup UUID erforderlich']);
                exit;
            }
            $result = $pterodactyl->restoreBackup($identifier, $backupUuid, true);
            echo json_encode(['success' => $result]);
            break;

        case 'backup_delete':
            $backupUuid = $input['backup_uuid'] ?? null;
            if (!is_string($backupUuid) || !PterodactylService::isBackupUuid($backupUuid)) {
                echo json_encode(['success' => false, 'error' => 'Backup UUID erforderlich']);
                exit;
            }
            $result = $pterodactyl->deleteBackup($identifier, $backupUuid);
            echo json_encode(['success' => $result]);
            break;

        case 'backup_download':
            $backupUuid = $input['backup_uuid'] ?? null;
            if (!is_string($backupUuid) || !PterodactylService::isBackupUuid($backupUuid)) {
                echo json_encode(['success' => false, 'error' => 'Backup UUID erforderlich']);
                exit;
            }
            $url = $pterodactyl->getBackupDownloadUrl($identifier, $backupUuid);
            echo json_encode(['success' => true, 'url' => $url]);
            break;

        // File actions
        case 'files_list':
            $directory = $input['directory'] ?? '/';
            $files = $pterodactyl->listFiles($identifier, $directory);
            echo json_encode(['success' => true, 'files' => $files]);
            break;

        case 'file_read':
            $file = $input['file'] ?? null;
            if (!$file) {
                echo json_encode(['success' => false, 'error' => 'Dateiname erforderlich']);
                exit;
            }
            $content = $pterodactyl->getFileContents($identifier, $file);
            echo json_encode(['success' => true, 'content' => $content]);
            break;

        case 'file_write':
            $file = $input['file'] ?? null;
            $content = $input['content'] ?? '';
            if (!$file) {
                echo json_encode(['success' => false, 'error' => 'Dateiname erforderlich']);
                exit;
            }
            $result = $pterodactyl->writeFile($identifier, $file, $content);
            echo json_encode(['success' => $result]);
            break;

        case 'files_delete':
            $directory = $input['directory'] ?? '/';
            $files = $input['files'] ?? [];
            if (empty($files)) {
                echo json_encode(['success' => false, 'error' => 'Dateien erforderlich']);
                exit;
            }
            $result = $pterodactyl->deleteFiles($identifier, $directory, $files);
            echo json_encode(['success' => $result]);
            break;

        case 'folder_create':
            $directory = $input['directory'] ?? '/';
            $name = $input['name'] ?? null;
            if (!$name) {
                echo json_encode(['success' => false, 'error' => 'Ordnername erforderlich']);
                exit;
            }
            $result = $pterodactyl->createDirectory($identifier, $directory, $name);
            echo json_encode(['success' => $result]);
            break;

        case 'file_download':
            $file = $input['file'] ?? null;
            if (!$file) {
                echo json_encode(['success' => false, 'error' => 'Dateiname erforderlich']);
                exit;
            }
            $url = $pterodactyl->getDownloadUrl($identifier, $file);
            echo json_encode(['success' => true, 'url' => $url]);
            break;

        case 'file_upload_url':
            $url = $pterodactyl->getUploadUrl($identifier);
            echo json_encode(['success' => true, 'url' => $url]);
            break;

        // Get resources/status
        case 'resources':
            $resources = $pterodactyl->getServerResources($identifier);
            echo json_encode(['success' => true, 'resources' => $resources]);
            break;

        // Get WebSocket credentials
        case 'websocket':
            $credentials = $pterodactyl->getWebsocketCredentials($identifier);
            echo json_encode(['success' => true, 'credentials' => $credentials]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Unbekannte Aktion: ' . $action]);
    }
} catch (Exception $e) {
    error_log("Discord Bot Action Error: " . $e->getMessage());

    // Check if this is a server suspended error (409)
    if (strpos($e->getMessage(), 'SERVER_SUSPENDED:') === 0) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'error' => 'Server ist suspendiert',
            'error_type' => 'suspended',
            'message' => 'Dieser Server ist aufgrund ausstehender Zahlungen suspendiert. Bitte erneuern Sie Ihr Abonnement, um den Server wieder zu aktivieren.'
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Das hat nicht geklappt. Bitte versuchen Sie es noch einmal.']);
    }
}
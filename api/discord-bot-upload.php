<?php
/**
 * Discord Bot File Upload API
 * Handles file uploads to Pterodactyl server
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

// Check for file upload
if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    $errorMessages = [
        UPLOAD_ERR_INI_SIZE => 'Die Datei überschreitet die maximale Upload-Größe',
        UPLOAD_ERR_FORM_SIZE => 'Die Datei überschreitet die maximale Formulargröße',
        UPLOAD_ERR_PARTIAL => 'Die Datei wurde nur teilweise hochgeladen',
        UPLOAD_ERR_NO_FILE => 'Keine Datei hochgeladen',
        UPLOAD_ERR_NO_TMP_DIR => 'Temporäres Verzeichnis fehlt',
        UPLOAD_ERR_CANT_WRITE => 'Datei konnte nicht geschrieben werden',
        UPLOAD_ERR_EXTENSION => 'Upload durch Erweiterung gestoppt'
    ];
    $errorCode = $_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE;
    echo json_encode([
        'success' => false,
        'error' => $errorMessages[$errorCode] ?? 'Upload-Fehler'
    ]);
    exit;
}

$identifier = $_POST['identifier'] ?? '';
$path = $_POST['path'] ?? '/';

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

    $pterodactyl = new PterodactylService($db->getConnection());

    if (!$pterodactyl->isConfigured()) {
        echo json_encode([
            'success' => false,
            'error' => 'Pterodactyl nicht konfiguriert'
        ]);
        exit;
    }

    // Get upload URL from Pterodactyl
    $uploadUrl = $pterodactyl->getUploadUrl($identifier);

    if (empty($uploadUrl)) {
        echo json_encode([
            'success' => false,
            'error' => 'Upload-URL konnte nicht abgerufen werden'
        ]);
        exit;
    }

    // Upload file to Pterodactyl Wings server
    $file = $_FILES['file'];
    $fileName = basename($file['name']);
    $filePath = $file['tmp_name'];

    // Build the full upload URL with directory parameter
    $directory = rtrim($path, '/');
    if (empty($directory)) {
        $directory = '/';
    }
    $fullUploadUrl = $uploadUrl . '&directory=' . urlencode($directory);

    // Use cURL to upload the file
    $ch = curl_init();

    $cfile = new CURLFile($filePath, $file['type'] ?? 'application/octet-stream', $fileName);

    curl_setopt($ch, CURLOPT_URL, $fullUploadUrl);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, ['files' => $cfile]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 120);
    $verifyTls = !defined('PTERODACTYL_WINGS_VERIFY_TLS') || PTERODACTYL_WINGS_VERIFY_TLS; // aus nur bei selbst signiertem Zertifikat
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $verifyTls);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verifyTls ? 2 : 0);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        echo json_encode([
            'success' => false,
            'error' => 'Upload fehlgeschlagen: ' . $error
        ]);
        exit;
    }

    if ($httpCode >= 200 && $httpCode < 300) {
        echo json_encode([
            'success' => true,
            'message' => 'Datei erfolgreich hochgeladen'
        ]);
    } else {
        $decoded = json_decode($response, true);
        $errorMsg = $decoded['errors'][0]['detail'] ?? 'Upload fehlgeschlagen (HTTP ' . $httpCode . ')';
        echo json_encode([
            'success' => false,
            'error' => $errorMsg
        ]);
    }

} catch (Exception $e) {
    error_log("Discord Bot Upload API Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Fehler beim Hochladen der Datei',
        'debug' => ENVIRONMENT === 'development' ? $e->getMessage() : null
    ]);
}
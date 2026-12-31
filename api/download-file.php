<?php
/**
 * API Endpoint: Download Project File
 * Handles secure file downloads with access control
 */

// Start session first
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token
require_once __DIR__ . '/../includes/ProjectManager.php';

// Check if user is logged in
if (!isLoggedIn()) {
    http_response_code(401);
    die('Nicht angemeldet');
}

try {
    $db = getDB();
    $projectManager = new ProjectManager($db->getConnection());
    $userId = $_SESSION['user_id'];

    // Get file ID
    $fileId = $_GET['id'] ?? null;

    if (!$fileId) {
        http_response_code(400);
        die('Datei-ID ist erforderlich');
    }

    // Get file information
    $file = $projectManager->getFile($fileId);

    if (!$file) {
        http_response_code(404);
        die('Datei nicht gefunden');
    }

    // Get order and PM assignment
    $order = $db->fetch("
        SELECT o.*, pma.project_manager_id
        FROM orders o
        LEFT JOIN project_manager_assignments pma ON o.id = pma.order_id
        WHERE o.id = ?
    ", [$file['order_id']]);

    if (!$order) {
        http_response_code(404);
        die('Bestellung nicht gefunden');
    }

    // Check access rights
    $hasAccess = false;

    // Customer can download files from their own orders
    if ($order['user_id'] === $userId) {
        $hasAccess = true;
    }

    // Assigned PM can download
    if ($order['project_manager_id'] === $userId) {
        $hasAccess = true;
    }

    // Admin can download everything
    // Admin alles; Projektmanager nur zugewiesene Aufträge (Prüfung oben über project_manager_id)
    if (($_SESSION['user_role'] ?? '') === 'admin') {
        $hasAccess = true;
    }

    // Additional check: public files can be downloaded by customer
    if ($file['is_public'] && $order['user_id'] === $userId) {
        $hasAccess = true;
    }

    if (!$hasAccess) {
        http_response_code(403);
        die('Keine Berechtigung für diese Datei');
    }

    // Check if file exists
    if (!file_exists($file['file_path'])) {
        http_response_code(404);
        die('Datei nicht gefunden auf dem Server');
    }

    // Set headers for download
    header('Content-Type: ' . $file['mime_type']);
    require_once __DIR__ . '/../includes/upload-guard.php';
    header(uploadContentDisposition((string) $file['original_filename']));
    header('Content-Length: ' . $file['file_size']);
    header('Cache-Control: no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');

    // Output file
    readfile($file['file_path']);
    exit;

} catch (Exception $e) {
    error_log('Error in download-file.php: ' . $e->getMessage());
    http_response_code(500);
    die('Serverfehler beim Download');
}
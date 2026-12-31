<?php
/**
 * API Endpoint: Download Message Attachment
 * Handles secure download of message attachments with access control
 */

// Start session first
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token

// Check if user is logged in
if (!isLoggedIn()) {
    http_response_code(401);
    die('Nicht angemeldet');
}

try {
    $db = getDB();
    $userId = $_SESSION['user_id'];

    // Get attachment ID
    $attachmentId = $_GET['id'] ?? null;

    if (!$attachmentId) {
        http_response_code(400);
        die('Anhang-ID ist erforderlich');
    }

    // Get attachment information
    $attachment = $db->fetch("
        SELECT ma.*, pm.order_id
        FROM message_attachments ma
        JOIN project_messages pm ON ma.message_id = pm.id
        WHERE ma.id = ?
    ", [$attachmentId]);

    if (!$attachment) {
        http_response_code(404);
        die('Anhang nicht gefunden');
    }

    // Get order and PM assignment
    $order = $db->fetch("
        SELECT o.*, pma.project_manager_id
        FROM orders o
        LEFT JOIN project_manager_assignments pma ON o.id = pma.order_id
        WHERE o.id = ?
    ", [$attachment['order_id']]);

    if (!$order) {
        http_response_code(404);
        die('Bestellung nicht gefunden');
    }

    // Check access rights
    $hasAccess = false;

    // Customer can download attachments from their own order messages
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

    if (!$hasAccess) {
        http_response_code(403);
        die('Keine Berechtigung für diesen Anhang');
    }

    // Check if file exists
    if (!file_exists($attachment['file_path'])) {
        http_response_code(404);
        die('Datei nicht gefunden auf dem Server');
    }

    // Set headers for download
    header('Content-Type: ' . $attachment['mime_type']);
    require_once __DIR__ . '/../includes/upload-guard.php';
    header(uploadContentDisposition((string) $attachment['original_filename']));
    header('Content-Length: ' . $attachment['file_size']);
    header('Cache-Control: no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');

    // Output file
    readfile($attachment['file_path']);
    exit;

} catch (Exception $e) {
    error_log('Error in download-attachment.php: ' . $e->getMessage());
    http_response_code(500);
    die('Serverfehler beim Download');
}
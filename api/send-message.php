<?php
/**
 * API Endpoint: Send Project Message
 * Handles sending messages in project chat with optional file attachments
 */

// Start session first
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token
require_once __DIR__ . '/../includes/ProjectManager.php';

// Check if user is logged in
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Nicht angemeldet']);
    exit;
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Nur POST-Requests erlaubt']);
    exit;
}

try {
    $db = Database::getInstance();
    $conn = $db->getConnection();
    $projectManager = new ProjectManager($conn);
    $userId = $_SESSION['user_id'];

    // Validate input
    $orderId = $_POST['order_id'] ?? null;
    $message = trim($_POST['message'] ?? '');

    if (!$orderId || empty($message)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Order-ID und Nachricht sind erforderlich']);
        exit;
    }

    // Verify user has access to this order
    $stmt = $conn->prepare("
        SELECT o.*, pma.project_manager_id
        FROM orders o
        LEFT JOIN project_manager_assignments pma ON o.id = pma.order_id
        WHERE o.id = ?
    ");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Bestellung nicht gefunden']);
        exit;
    }

    // Check access rights
    $hasAccess = false;

    // Customer can access their own orders
    if ($order['user_id'] === $userId) {
        $hasAccess = true;
    }

    // Assigned PM can access
    if ($order['project_manager_id'] === $userId) {
        $hasAccess = true;
    }

    // Admin can access everything
    if (in_array($_SESSION['user_role'], ['admin'])) {
        $hasAccess = true;
    }

    if (!$hasAccess) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Keine Berechtigung für diese Bestellung']);
        exit;
    }

    // Handle file attachments
    $attachments = [];

    if (isset($_FILES['attachments']) && !empty($_FILES['attachments']['name'][0])) {
        $uploadDir = __DIR__ . '/../uploads/message-attachments/';

        // Create directory if it doesn't exist
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $fileCount = count($_FILES['attachments']['name']);

        for ($i = 0; $i < $fileCount; $i++) {
            if ($_FILES['attachments']['error'][$i] === UPLOAD_ERR_OK) {
                $originalFilename = basename($_FILES['attachments']['name'][$i]);
                $tmpName = $_FILES['attachments']['tmp_name'][$i];
                $fileSize = $_FILES['attachments']['size'][$i];
                $mimeType = $_FILES['attachments']['type'][$i];

                // Generate unique filename
                $extension = pathinfo($originalFilename, PATHINFO_EXTENSION);
                $filename = uniqid('attachment_') . '_' . time() . '.' . $extension;
                $filePath = $uploadDir . $filename;

                // Security check - validate file type
                $allowedMimeTypes = [
                    'image/jpeg', 'image/png', 'image/gif', 'image/webp',
                    'application/pdf',
                    'application/zip', 'application/x-zip-compressed',
                    'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'text/plain', 'text/csv'
                ];

                if (!in_array($mimeType, $allowedMimeTypes)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'Dateityp nicht erlaubt: ' . $mimeType]);
                    exit;
                }

                // Check file size (max 10MB per file)
                if ($fileSize > 10 * 1024 * 1024) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'Datei zu groß (max 10MB): ' . $originalFilename]);
                    exit;
                }

                // Move uploaded file
                if (move_uploaded_file($tmpName, $filePath)) {
                    $attachments[] = [
                        'filename' => $filename,
                        'original_filename' => $originalFilename,
                        'file_path' => $filePath,
                        'file_size' => $fileSize,
                        'mime_type' => $mimeType
                    ];
                }
            }
        }
    }

    // Send message
    $messageId = $projectManager->sendMessage($orderId, $userId, $message, $attachments);

    if ($messageId) {
        // Queue email notification to the other party
        $customerEmail = null;
        $pmEmail = null;

        // Get customer email
        $stmt = $conn->prepare("SELECT email, first_name, last_name FROM users WHERE id = ?");
        $stmt->execute([$order['user_id']]);
        $customer = $stmt->fetch(PDO::FETCH_ASSOC);

        // Get PM email if assigned
        $pm = null;
        if ($order['project_manager_id']) {
            $stmt = $conn->prepare("SELECT email, first_name, last_name FROM users WHERE id = ?");
            $stmt->execute([$order['project_manager_id']]);
            $pm = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        // Determine who to notify
        if ($userId === $order['user_id']) {
            // Customer sent message -> notify PM
            if ($order['project_manager_id'] && isset($pm)) {
                $projectManager->queueEmailNotification(
                    $pm['email'],
                    $pm['first_name'] . ' ' . $pm['last_name'],
                    'Neue Nachricht zu Projekt #' . $orderId,
                    'Der Kunde ' . ($customer['first_name'] ?? '') . ' hat eine neue Nachricht zu Projekt #' . $orderId . ' gesendet.',
                    'new_message',
                    $orderId
                );
            }
        } else {
            // PM/Admin sent message -> notify customer
            if ($customer) {
                $projectManager->queueEmailNotification(
                    $customer['email'],
                    $customer['first_name'] . ' ' . $customer['last_name'],
                    'Neue Nachricht zu Ihrem Projekt #' . $orderId,
                    'Sie haben eine neue Nachricht zu Ihrem Projekt #' . $orderId . ' erhalten.',
                    'new_message',
                    $orderId
                );
            }
        }

        echo json_encode([
            'success' => true,
            'message_id' => $messageId,
            'attachments_count' => count($attachments)
        ]);
    } else {
        throw new Exception('Fehler beim Senden der Nachricht');
    }

} catch (Exception $e) {
    error_log('Error in send-message.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Serverfehler: ' . $e->getMessage()]);
}
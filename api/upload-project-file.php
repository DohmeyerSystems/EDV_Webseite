<?php
/**
 * API Endpoint: Upload Project File
 * Handles file uploads for project deliverables with automatic versioning
 */

// Start session first
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Debug logging - Track each request
$debugRequestId = $_POST['debug_request_id'] ?? 'UNKNOWN';
$requestTime = date('Y-m-d H:i:s.u');
$debugLogFile = __DIR__ . '/../uploads/upload-debug.log';

// Helper function for debug logging
function debugLog($message) {
    global $debugLogFile;
    $timestamp = date('Y-m-d H:i:s.u');
    file_put_contents($debugLogFile, "[$timestamp] $message\n", FILE_APPEND);
    error_log($message); // Also log to error_log
}

debugLog("========================================");
debugLog("[UPLOAD DEBUG] Request received at $requestTime");
debugLog("[UPLOAD DEBUG] Client Request ID: $debugRequestId");
debugLog("[UPLOAD DEBUG] PHP Request ID: " . uniqid('req_', true));
debugLog("[UPLOAD DEBUG] Method: {$_SERVER['REQUEST_METHOD']}");
debugLog("[UPLOAD DEBUG] User Agent: " . ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'));

header('Content-Type: application/json');

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token
require_once __DIR__ . '/../includes/ProjectManager.php';

// Check if user is logged in
if (!isLoggedIn()) {
    debugLog("[UPLOAD DEBUG $debugRequestId] User not logged in - redirecting");
    header('Location: /login');
    exit;
}

error_log("[UPLOAD DEBUG $debugRequestId] User logged in: " . ($_SESSION['user_id'] ?? 'unknown'));

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    debugLog("[UPLOAD DEBUG $debugRequestId] Invalid method: {$_SERVER['REQUEST_METHOD']}");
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
    $category = $_POST['category'] ?? 'deliverable';
    $description = trim($_POST['description'] ?? '');

    if (!$orderId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Order-ID ist erforderlich']);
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

    // Customer can upload to their own orders (feedback files)
    if ($order['user_id'] === $userId) {
        $hasAccess = true;
        // Force category to feedback for customers
        $category = 'feedback';
    }

    // Assigned PM can upload
    if ($order['project_manager_id'] === $userId) {
        $hasAccess = true;
    }

    // Admin can upload to everything
    if (in_array($_SESSION['user_role'], ['admin', 'project_manager'])) {
        $hasAccess = true;
    }

    if (!$hasAccess) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Keine Berechtigung für diese Bestellung']);
        exit;
    }

    // Validate category
    $validCategories = ['deliverable', 'source_code', 'documentation', 'asset', 'feedback'];
    if (!in_array($category, $validCategories)) {
        $category = 'deliverable';
    }

    // Check if POST data was too large (post_max_size exceeded)
    // When this happens, both $_POST and $_FILES will be empty
    if (empty($_POST) && empty($_FILES) && isset($_SERVER['CONTENT_LENGTH']) && $_SERVER['CONTENT_LENGTH'] > 0) {
        $postMaxSize = ini_get('post_max_size');
        debugLog("[UPLOAD DEBUG $debugRequestId] POST data exceeded post_max_size ($postMaxSize)");
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => "Die Datei ist zu groß. Maximale Upload-Größe: $postMaxSize. Bitte wählen Sie eine kleinere Datei."
        ]);
        exit;
    }

    // Check if files were uploaded
    if (!isset($_FILES['files']) || empty($_FILES['files']['name'][0])) {
        debugLog("[UPLOAD DEBUG $debugRequestId] No files in request. FILES: " . print_r($_FILES, true));
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Keine Dateien hochgeladen']);
        exit;
    }

    $uploadDir = __DIR__ . '/../uploads/project-files/';

    // Create directory if it doesn't exist
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $uploadedFiles = [];
    $fileCount = count($_FILES['files']['name']);

    // Debug: Log upload attempt
    debugLog("[UPLOAD DEBUG $debugRequestId] ========== PROCESSING FILES ==========");
    debugLog("[UPLOAD DEBUG $debugRequestId] Order ID: $orderId");
    debugLog("[UPLOAD DEBUG $debugRequestId] User ID: $userId");
    debugLog("[UPLOAD DEBUG $debugRequestId] Category: $category");
    debugLog("[UPLOAD DEBUG $debugRequestId] File count: $fileCount");
    error_log("[UPLOAD DEBUG $debugRequestId] Files array: " . print_r($_FILES['files']['name'], true));

    // Deduplication: Track files by hash to prevent duplicate uploads in same request
    $processedHashes = [];

    // PHP upload error messages
    $uploadErrorMessages = [
        UPLOAD_ERR_INI_SIZE => 'Die Datei überschreitet die maximale Upload-Größe des Servers (upload_max_filesize)',
        UPLOAD_ERR_FORM_SIZE => 'Die Datei überschreitet die maximale Formulargröße',
        UPLOAD_ERR_PARTIAL => 'Die Datei wurde nur teilweise hochgeladen',
        UPLOAD_ERR_NO_FILE => 'Keine Datei wurde hochgeladen',
        UPLOAD_ERR_NO_TMP_DIR => 'Temporäres Verzeichnis fehlt auf dem Server',
        UPLOAD_ERR_CANT_WRITE => 'Fehler beim Schreiben der Datei auf die Festplatte',
        UPLOAD_ERR_EXTENSION => 'Eine PHP-Erweiterung hat den Upload gestoppt'
    ];

    for ($i = 0; $i < $fileCount; $i++) {
        debugLog("[UPLOAD DEBUG $debugRequestId] --- Processing file #$i ---");

        $uploadError = $_FILES['files']['error'][$i];
        $originalFilename = basename($_FILES['files']['name'][$i]);

        // Check for PHP upload errors first
        if ($uploadError !== UPLOAD_ERR_OK) {
            $errorMsg = $uploadErrorMessages[$uploadError] ?? 'Unbekannter Upload-Fehler (Code: ' . $uploadError . ')';
            debugLog("[UPLOAD DEBUG $debugRequestId] Upload error for $originalFilename: $errorMsg");
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $errorMsg . ': ' . $originalFilename]);
            exit;
        }

        // File upload is OK, process it
        $tmpName = $_FILES['files']['tmp_name'][$i];
        $fileSize = $_FILES['files']['size'][$i];
        $mimeType = mime_content_type($tmpName);

        debugLog("[UPLOAD DEBUG $debugRequestId] File #$i: $originalFilename");
        debugLog("[UPLOAD DEBUG $debugRequestId] Size: $fileSize bytes");
        debugLog("[UPLOAD DEBUG $debugRequestId] MIME: $mimeType");

        // Generate hash to detect duplicates in this request
        $fileHash = md5_file($tmpName);
        $fileKey = $fileHash . '_' . $originalFilename . '_' . $fileSize;

        debugLog("[UPLOAD DEBUG $debugRequestId] File hash: $fileHash");
        debugLog("[UPLOAD DEBUG $debugRequestId] File key: $fileKey");

        // Skip if this exact file was already processed in this request
        if (isset($processedHashes[$fileKey])) {
            debugLog("[UPLOAD DEBUG $debugRequestId] SKIPPING - Duplicate file in same request: $originalFilename");
            continue;
        }
        $processedHashes[$fileKey] = true;
        debugLog("[UPLOAD DEBUG $debugRequestId] File is unique, proceeding with upload");

        // Additional check for common executable extensions to block
        $extension = strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION));
        $blockedExtensions = ['exe', 'bat', 'cmd', 'sh', 'php', 'phtml', 'asp', 'aspx', 'jsp'];

        if (in_array($extension, $blockedExtensions)) {
            debugLog("[UPLOAD DEBUG $debugRequestId] Blocked extension: $extension");
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Dateityp nicht erlaubt: .' . $extension]);
            exit;
        }

        // Check file size (max 100MB per file)
        if ($fileSize > 100 * 1024 * 1024) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Datei zu groß (max 100MB): ' . $originalFilename]);
            exit;
        }

        // Generate unique filename
        $filename = uniqid('project_') . '_' . time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $originalFilename);
        $filePath = $uploadDir . $filename;

        // Move uploaded file
        debugLog("[UPLOAD DEBUG $debugRequestId] Moving file from $tmpName to $filePath");

        if (move_uploaded_file($tmpName, $filePath)) {
            debugLog("[UPLOAD DEBUG $debugRequestId] File moved successfully");

            $fileData = [
                'filename' => $filename,
                'original_filename' => $originalFilename,
                'file_path' => $filePath,
                'file_size' => $fileSize,
                'mime_type' => $mimeType,
                'description' => $description
            ];

            debugLog("[UPLOAD DEBUG $debugRequestId] Calling uploadProjectFile()");
            $fileId = $projectManager->uploadProjectFile($orderId, $fileData, $userId, $category);

            if ($fileId) {
                debugLog("[UPLOAD DEBUG $debugRequestId] File inserted into DB with ID: $fileId");

                $uploadedFiles[] = [
                    'id' => $fileId,
                    'filename' => $originalFilename,
                    'size' => $fileSize
                ];

                debugLog("[UPLOAD DEBUG $debugRequestId] File added to uploadedFiles array");

                // Queue email notification to customer if admin/PM uploaded
                if ($userId !== $order['user_id']) {
                    $stmt = $conn->prepare("SELECT email, first_name, last_name FROM users WHERE id = ?");
                    $stmt->execute([$order['user_id']]);
                    $customer = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($customer) {
                        $projectManager->queueEmailNotification(
                            $customer['email'],
                            $customer['first_name'] . ' ' . $customer['last_name'],
                            'Neue Datei für Projekt #' . $orderId,
                            'Eine neue Datei wurde zu Ihrem Projekt #' . $orderId . ' hochgeladen: ' . $originalFilename,
                            'file_uploaded',
                            $orderId
                        );
                    }
                } else {
                    // Customer uploaded feedback -> notify PM
                    if ($order['project_manager_id']) {
                        $stmt = $conn->prepare("SELECT email, first_name, last_name FROM users WHERE id = ?");
                        $stmt->execute([$order['project_manager_id']]);
                        $pm = $stmt->fetch(PDO::FETCH_ASSOC);
                        if ($pm) {
                            $projectManager->queueEmailNotification(
                                $pm['email'],
                                $pm['first_name'] . ' ' . $pm['last_name'],
                                'Kunden-Feedback zu Projekt #' . $orderId,
                                'Der Kunde hat eine Feedback-Datei zu Projekt #' . $orderId . ' hochgeladen: ' . $originalFilename,
                                'customer_feedback',
                                $orderId
                            );
                        }
                    }
                }
            }
        } else {
            debugLog("[UPLOAD DEBUG $debugRequestId] Failed to move uploaded file");
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Fehler beim Speichern der Datei: ' . $originalFilename]);
            exit;
        }
    }

    debugLog("[UPLOAD DEBUG $debugRequestId] ========== UPLOAD COMPLETE ==========");
    error_log("[UPLOAD DEBUG $debugRequestId] Total files processed: " . count($uploadedFiles));
    error_log("[UPLOAD DEBUG $debugRequestId] Uploaded files: " . print_r($uploadedFiles, true));

    if (count($uploadedFiles) > 0) {
        // Redirect back to appropriate page based on role
        $redirectUrl = '';
        if ($_SESSION['user_role'] === 'admin') {
            $redirectUrl = '/admin/projects?order_id=' . $orderId . '&tab=files';
        } elseif ($_SESSION['user_role'] === 'project_manager') {
            $redirectUrl = '/pm/projects?order_id=' . $orderId . '&tab=files';
        } else {
            $redirectUrl = '/dashboard/projects?order_id=' . $orderId . '&tab=downloads';
        }

        debugLog("[UPLOAD DEBUG $debugRequestId] Redirecting to: $redirectUrl");
        header('Location: ' . $redirectUrl);
        exit;
    } else {
        debugLog("[UPLOAD DEBUG $debugRequestId] ERROR: No files were uploaded");
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Keine Dateien konnten hochgeladen werden']);
    }

} catch (Exception $e) {
    error_log("[UPLOAD DEBUG $debugRequestId] EXCEPTION: " . $e->getMessage());
    error_log("[UPLOAD DEBUG $debugRequestId] Stack trace: " . $e->getTraceAsString());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Serverfehler: ' . $e->getMessage()]);
}
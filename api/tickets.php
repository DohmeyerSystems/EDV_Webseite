<?php
// api/tickets.php – Support Ticket API
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token
require_once __DIR__ . '/../includes/EmailService.php';

header('Content-Type: application/json');

$db     = getDB();
$pdo    = $db->getConnection();
$method = $_SERVER['REQUEST_METHOD'];
$route  = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');

// Ensure table exists (idempotent)
$pdo->exec("CREATE TABLE IF NOT EXISTS `support_tickets` (
    `id`          INT AUTO_INCREMENT PRIMARY KEY,
    `ticket_hash` VARCHAR(64) NOT NULL UNIQUE,
    `name`        VARCHAR(100) NOT NULL,
    `email`       VARCHAR(255) NOT NULL,
    `email_hash`  VARCHAR(64) NOT NULL,
    `phone`       VARCHAR(50) NULL,
    `company`     VARCHAR(100) NULL,
    `subject`     VARCHAR(255) NOT NULL,
    `priority`    ENUM('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
    `message`     TEXT NOT NULL,
    `status`      ENUM('open','in_progress','waiting','resolved','closed') NOT NULL DEFAULT 'open',
    `admin_notes` TEXT NULL,
    `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_email_hash` (`email_hash`),
    INDEX `idx_status`     (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// ─── POST /api/tickets → create ticket ───────────────────────────────────────
if ($method === 'POST' && $route === 'api/tickets') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

    $name     = trim($input['name']     ?? '');
    $email    = trim($input['email']    ?? '');
    $phone    = trim($input['phone']    ?? '');
    $company  = trim($input['company']  ?? '');
    $subject  = trim($input['subject']  ?? '');
    $priority = trim($input['priority'] ?? 'medium');
    $message  = trim($input['message']  ?? '');

    // Validation
    $errors = [];
    if (empty($name))    $errors[] = 'Name ist erforderlich.';
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Gültige E-Mail-Adresse erforderlich.';
    if (empty($subject)) $errors[] = 'Betreff ist erforderlich.';
    if (empty($message)) $errors[] = 'Nachricht ist erforderlich.';
    if (!in_array($priority, ['low', 'medium', 'high', 'urgent'])) $priority = 'medium';

    if (!empty($errors)) {
        echo json_encode(['success' => false, 'errors' => $errors]);
        exit;
    }

    // Generate unique ticket hash (64 hex chars)
    $ticketHash = bin2hex(random_bytes(32));
    $emailHash  = hash('sha256', strtolower($email));

    $stmt = $pdo->prepare("
        INSERT INTO support_tickets
            (ticket_hash, name, email, email_hash, phone, company, subject, priority, message)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $ticketHash,
        $name,
        $email,
        $emailHash,
        $phone ?: null,
        $company ?: null,
        $subject,
        $priority,
        $message,
    ]);

    // Send emails
    $emailService = new EmailService($pdo);
    $ticketData   = compact('ticket_hash', 'name', 'email', 'phone', 'company', 'subject', 'priority', 'message');
    $ticketData['ticket_hash'] = $ticketHash;

    $emailService->sendTicketConfirmationEmail($email, $name, $ticketData);
    $emailService->sendTicketAdminNotification($ticketData);

    echo json_encode([
        'success'     => true,
        'ticket_hash' => $ticketHash,
        'ticket_id'   => strtoupper(substr($ticketHash, 0, 8)),
    ]);
    exit;
}

// ─── GET /api/tickets/lookup?hash=… → fetch ticket ───────────────────────────
if ($method === 'GET' && $route === 'api/tickets/lookup') {
    $hash = trim($_GET['hash'] ?? '');

    if (empty($hash)) {
        echo json_encode(['success' => false, 'error' => 'Hash fehlt.']);
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT ticket_hash, name, subject, priority, status, message, created_at, updated_at
        FROM support_tickets
        WHERE ticket_hash = ?
        LIMIT 1
    ");
    $stmt->execute([$hash]);
    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$ticket) {
        echo json_encode(['success' => false, 'error' => 'Ticket nicht gefunden.']);
        exit;
    }

    echo json_encode(['success' => true, 'ticket' => $ticket]);
    exit;
}

// ─── Admin: PATCH /api/tickets/admin → update status / notes ─────────────────
if ($method === 'POST' && $route === 'api/tickets/admin') {
    if (!isLoggedIn() || ($_SESSION['user_role'] ?? '') !== 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Nicht autorisiert.']);
        exit;
    }

    $input  = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $id     = (int)($input['id'] ?? 0);
    $status = trim($input['status'] ?? '');
    $notes  = trim($input['admin_notes'] ?? '');

    if (!$id) {
        echo json_encode(['success' => false, 'error' => 'ID fehlt.']);
        exit;
    }

    $allowed = ['open', 'in_progress', 'waiting', 'resolved', 'closed'];
    if (!in_array($status, $allowed)) {
        echo json_encode(['success' => false, 'error' => 'Ungültiger Status.']);
        exit;
    }

    $stmt = $pdo->prepare("UPDATE support_tickets SET status = ?, admin_notes = ? WHERE id = ?");
    $stmt->execute([$status, $notes ?: null, $id]);

    echo json_encode(['success' => true]);
    exit;
}

http_response_code(404);
echo json_encode(['success' => false, 'error' => 'Route nicht gefunden.']);
<?php
require_once 'config/database.php';
require_once 'config/config.php';
require_once 'includes/functions.php';
require_once 'includes/payment-handlers.php';

// Get the API route
$request = $_SERVER['REQUEST_URI'];
$path = parse_url($request, PHP_URL_PATH);
$route = str_replace('/api/', '', $path);
$method = $_SERVER['REQUEST_METHOD'];

// Set JSON content type for all API responses
header('Content-Type: application/json');

// Parse JSON input for POST/PUT/PATCH requests
$input = null;
$_rawBody = file_get_contents('php://input');
if (!empty($_rawBody)) {
    $input = json_decode($_rawBody, true);
}

try {
    switch ($route) {
        // Health Check
        case 'health':
            $health = [
                'status' => 'ok',
                'timestamp' => date('c'),
                'version' => '1.0.0'
            ];

            // Check database connection
            try {
                $db = getDB();
                $db->query("SELECT 1");
                $health['database'] = 'connected';
            } catch (Exception $e) {
                $health['status'] = 'degraded';
                $health['database'] = 'error';
            }

            $httpCode = $health['status'] === 'ok' ? 200 : 503;
            http_response_code($httpCode);
            sendJsonResponse($health);
            break;

        // Authentication routes
        case 'auth/login':
            if ($method !== 'POST') {
                sendErrorResponse('Method not allowed', 405);
            }
            
            $email = $input['email'] ?? '';
            $password = $input['password'] ?? '';
            
            if (empty($email) || empty($password)) {
                sendErrorResponse('Email und Passwort sind erforderlich');
            }
            
            $loginResult = login($email, $password);
            if ($loginResult === true) {
                sendJsonResponse(['message' => 'Login erfolgreich', 'user' => getCurrentUser()]);
            } elseif ($loginResult === 'require_2fa') {
                sendErrorResponse('Zwei-Faktor-Code erforderlich. Bitte über /login anmelden.', 401);
            } elseif ($loginResult === 'email_not_verified') {
                sendErrorResponse('E-Mail-Adresse noch nicht bestätigt', 403);
            } else {
                sendErrorResponse('Ungültige Anmeldedaten', 401);
            }
            break;
            
        case 'auth/register':
            if ($method !== 'POST') {
                sendErrorResponse('Method not allowed', 405);
            }
            
            $firstName = $input['firstName'] ?? '';
            $lastName = $input['lastName'] ?? '';
            $email = $input['email'] ?? '';
            $password = $input['password'] ?? '';
            
            $errors = validateRequired(['firstName', 'lastName', 'email', 'password'], $input);
            if (!empty($errors)) {
                sendErrorResponse(implode(', ', $errors));
            }
            
            if (!validateEmail($email)) {
                sendErrorResponse('Ungültige E-Mail-Adresse');
            }
            
            if (register($firstName, $lastName, $email, $password)) {
                sendJsonResponse(['message' => 'Registrierung erfolgreich']);
            } else {
                sendErrorResponse('Registrierung fehlgeschlagen. E-Mail bereits vorhanden?');
            }
            break;
            
        case 'auth/user':
            if (!isLoggedIn()) {
                sendErrorResponse('Nicht authentifiziert', 401);
            }
            sendJsonResponse(getCurrentUser());
            break;
            
        case 'auth/logout':
            logout();
            sendJsonResponse(['message' => 'Logout erfolgreich']);
            break;
            
        // Services routes
        case 'services':
            if ($method === 'GET') {
                sendJsonResponse(getServices());
            } else if ($method === 'POST') {
                requireAuth();
                requireRole('admin');
                
                $name = $input['name'] ?? '';
                $description = $input['description'] ?? '';
                $basePrice = $input['basePrice'] ?? '';
                $category = $input['category'] ?? '';
                $features = $input['features'] ?? [];
                
                $errors = validateRequired(['name', 'description', 'basePrice', 'category'], $input);
                if (!empty($errors)) {
                    sendErrorResponse(implode(', ', $errors));
                }
                
                $db = getDB();
                $db->execute(
                    "INSERT INTO services (name, description, base_price, category, features, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, NOW(), NOW())",
                    [$name, $description, $basePrice, $category, json_encode($features)]
                );
                
                sendJsonResponse(['message' => 'Service erstellt', 'id' => $db->lastInsertId()]);
            }
            break;
            
        // Orders routes
        case 'orders':
            if ($method === 'GET') {
                requireAuth();
                $orders = getUserOrders($_SESSION['user_id']);
                sendJsonResponse($orders);
            } else if ($method === 'POST') {
                $serviceId = $input['serviceId'] ?? null;
                $projectTitle = $input['projectTitle'] ?? '';
                $amount = $input['amount'] ?? 0;
                $customerInfo = $input['customerInfo'] ?? [];
                
                $errors = validateRequired(['serviceId', 'projectTitle', 'amount'], $input);
                if (!empty($errors)) {
                    sendErrorResponse(implode(', ', $errors));
                }
                
                $customerErrors = validateRequired(['firstName', 'lastName', 'email', 'street', 'city', 'zip', 'country'], $customerInfo);
                if (!empty($customerErrors)) {
                    sendErrorResponse('Kundeninformationen unvollständig: ' . implode(', ', $customerErrors));
                }
                
                $userId = isLoggedIn() ? $_SESSION['user_id'] : null;
                $result = createOrderRecord($serviceId, $projectTitle, $amount, $customerInfo, $userId);
                
                // Bezahlt wird anschließend über payments/create bzw. /checkout?order=… (Stripe Checkout)
                sendJsonResponse([
                    'message' => 'Bestellung erstellt',
                    'orderId' => $result['orderId']
                ]);
            }
            break;
            
        // Payment routes
        case 'payments/create':
            if ($method !== 'POST') {
                sendErrorResponse('Method not allowed', 405);
            }
            
            $orderId = $input['orderId'] ?? '';
            $amount = $input['amount'] ?? 0;
            $description = $input['description'] ?? 'Dohmeyer Systems Service';
            
            if (empty($orderId) || $amount <= 0) {
                sendErrorResponse('Ungültige Zahlungsdaten');
            }
            
            $order = getOrder($orderId);
            if (!$order) {
                sendErrorResponse('Bestellung nicht gefunden');
            }
            
            // Betrag und Kunde kommen aus der Bestellung, nicht aus der Anfrage
            $checkout = paymentCheckoutForOrder($order);
            if (!$checkout['success']) {
                sendErrorResponse('Zahlung konnte nicht erstellt werden: ' . $checkout['error']);
            }
            sendJsonResponse([
                'paymentUrl' => $checkout['url'],
                'paymentId' => $checkout['id']
            ]);
            break;
            
        // Webhook routes: Zahlungen meldet Stripe direkt an /api/webhook/stripe.php
        case 'webhooks/mollie':
            sendErrorResponse('Mollie wird nicht mehr verwendet; Stripe meldet Zahlungen an /api/webhook/stripe.php', 410);
            break;
            
        // Invoice routes
        case 'invoices':
            requireAuth();
            if ($method === 'GET') {
                $invoices = getUserInvoices($_SESSION['user_id']);
                sendJsonResponse($invoices);
            }
            break;
            
        case (preg_match('/^invoices\/(\d+)\/download$/', $route, $matches) ? $route : null):
            requireAuth();
            $invoiceId = $matches[1];
            
            // Verify invoice belongs to user
            $db = getDB();
            $invoice = $db->fetch(
                "SELECT i.*, o.user_id FROM invoices i 
                 JOIN orders o ON i.order_id = o.id 
                 WHERE i.id = ?", 
                [$invoiceId]
            );
            
            if (!$invoice || $invoice['user_id'] !== $_SESSION['user_id']) {
                sendErrorResponse('Rechnung nicht gefunden', 404);
            }
            
            // Generate and serve PDF
            require_once 'includes/invoice_generator.php';
            try {
                $invoiceGenerator = new InvoiceGenerator();
                $pdfPath = $invoiceGenerator->generateInvoicePDF($invoiceId);
                
                if (file_exists($pdfPath)) {
                    header('Content-Type: application/pdf');
                    header('Content-Disposition: attachment; filename="rechnung-' . $invoice['invoice_number'] . '.pdf"');
                    header('Content-Length: ' . filesize($pdfPath));
                    readfile($pdfPath);
                    unlink($pdfPath); // Clean up temp file
                    exit;
                } else {
                    sendErrorResponse('PDF konnte nicht generiert werden');
                }
            } catch (Exception $e) {
                sendErrorResponse('Fehler beim Generieren der PDF: ' . $e->getMessage());
            }
            break;
            
        case (preg_match('/^invoices\/(\d+)\/pay$/', $route, $matches) ? $route : null):
            requireAuth();
            if ($method !== 'POST') {
                sendErrorResponse('Method not allowed', 405);
            }
            
            $invoiceId = $matches[1];
            
            // Verify invoice belongs to user and is unpaid
            $db = getDB();
            $invoice = $db->fetch(
                "SELECT i.*, o.user_id, o.order_id as order_identifier
                 FROM invoices i 
                 JOIN orders o ON i.order_id = o.id 
                 WHERE i.id = ? AND i.status = 'pending'", 
                [$invoiceId]
            );
            
            if (!$invoice || $invoice['user_id'] !== $_SESSION['user_id']) {
                sendErrorResponse('Rechnung nicht gefunden oder bereits bezahlt', 404);
            }
            
            try {
                if (!empty($invoice['haben_invoice_id'])) {
                    $payable = habenPayableInvoice($invoice['haben_invoice_id'], $_SESSION['user_id']);
                    if (!$payable['ok']) {
                        sendErrorResponse($payable['error'][1], 409);
                    }
                    $checkout = paymentCheckoutForHabenInvoice($payable, $_SESSION['user_id']);
                } else {
                    $checkout = stripeCheckoutPayment([
                        'amount'      => (float) $invoice['amount'],
                        'name'        => 'Rechnung #' . $invoice['invoice_number'],
                        'metadata'    => ['type' => 'order', 'order_id' => $invoice['order_identifier'], 'user_id' => $_SESSION['user_id']],
                        'customer'    => stripeCustomerForUser($_SESSION['user_id']),
                        'success_url' => stripeReturnUrl('/payment/success', ['order' => $invoice['order_identifier']]),
                        'cancel_url'  => SITE_URL . '/dashboard/invoices?payment=cancelled',
                    ]);
                }
                if (!$checkout['success']) {
                    throw new Exception($checkout['error'] ?? 'Keine Checkout-URL');
                }
                sendJsonResponse([
                    'paymentUrl' => $checkout['url'],
                    'paymentId' => $checkout['id']
                ]);
            } catch (Exception $e) {
                sendErrorResponse('Fehler beim Erstellen der Zahlung: ' . $e->getMessage());
            }
            break;

        // Admin routes
        case 'admin/orders':
            requireAuth();
            requireRole('admin');
            
            if ($method === 'GET') {
                $orders = getUserOrders(); // All orders for admin
                sendJsonResponse($orders);
            }
            break;
            
        case 'admin/dashboard':
            requireAuth();
            requireRole('admin');
            
            $db = getDB();
            $stats = [
                'totalOrders' => $db->fetch("SELECT COUNT(*) as count FROM orders")['count'],
                'paidOrders' => $db->fetch("SELECT COUNT(*) as count FROM orders WHERE status = 'paid'")['count'],
                'pendingOrders' => $db->fetch("SELECT COUNT(*) as count FROM orders WHERE status IN ('pending', 'pending_payment')")['count'],
                'totalRevenue' => $db->fetch("SELECT SUM(total_amount) as total FROM orders WHERE status = 'paid'")['total'] ?? 0,
                'recentOrders' => $db->fetchAll("SELECT o.*, s.name as service_name FROM orders o LEFT JOIN services s ON o.service_id = s.id ORDER BY o.created_at DESC LIMIT 10")
            ];
            
            sendJsonResponse($stats);
            break;
            
        // Invoice routes
        case 'invoices':
            requireAuth();
            
            $db = getDB();
            if ($_SESSION['user_role'] === 'admin') {
                $invoices = $db->fetchAll("SELECT i.*, o.project_title FROM invoices i LEFT JOIN orders o ON i.order_id = o.id ORDER BY i.created_at DESC");
            } else {
                $invoices = $db->fetchAll("SELECT i.*, o.project_title FROM invoices i LEFT JOIN orders o ON i.order_id = o.id WHERE o.user_id = ? ORDER BY i.created_at DESC", [$_SESSION['user_id']]);
            }
            
            sendJsonResponse($invoices);
            break;
            
        case 'complete-project':
            requireAuth();
            requireRole('admin');
            
            if ($method !== 'POST') {
                sendErrorResponse('Method not allowed', 405);
            }
            
            $orderId = $input['order_id'] ?? '';
            
            if (empty($orderId)) {
                sendErrorResponse('Order ID ist erforderlich');
            }
            
            try {
                $db = getDB();
                
                // Get order details
                $order = $db->fetch("
                    SELECT o.*, u.email, u.first_name, u.last_name, s.name as service_name 
                    FROM orders o 
                    LEFT JOIN users u ON o.user_id = u.id 
                    LEFT JOIN services s ON o.service_id = s.id 
                    WHERE o.id = ?
                ", [$orderId]);
                
                if (!$order) {
                    sendErrorResponse('Bestellung nicht gefunden', 404);
                }
                
                if ($order['status'] === 'completed') {
                    sendErrorResponse('Projekt ist bereits abgeschlossen');
                }
                
                // Update order status to completed
                $db->execute("
                    UPDATE orders 
                    SET status = 'completed', updated_at = NOW() 
                    WHERE id = ?
                ", [$orderId]);
                
                // Abschluss vermerken und Kunden benachrichtigen
                completeOrderAndNotify($db->getPDO(), $orderId);
                sendJsonResponse([
                    'success' => true,
                    'message' => 'Projekt erfolgreich abgeschlossen',
                    'order_id' => $orderId
                ]);
                
            } catch (Exception $e) {
                error_log('Error completing project: ' . $e->getMessage());
                sendErrorResponse('Fehler beim Abschließen des Projekts');
            }
            break;

        case 'cookie-consent':
            if ($method !== 'POST') {
                sendErrorResponse('Method not allowed', 405);
            }

            try {
                $consentId = $input['consent_id'] ?? '';
                $necessary = $input['necessary'] ?? true;
                $analytics = $input['analytics'] ?? false;
                $marketing = $input['marketing'] ?? false;

                if (empty($consentId)) {
                    sendErrorResponse('Consent ID ist erforderlich');
                }

                $db = getDB();
                $userId = $_SESSION['user_id'] ?? null;
                $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
                $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;

                // Check if consent_id already exists
                $existing = $db->fetch(
                    "SELECT id FROM cookie_consent WHERE consent_id = ?",
                    [$consentId]
                );

                if ($existing) {
                    // Update existing consent
                    $db->query(
                        "UPDATE cookie_consent
                         SET user_id = ?, necessary = ?, analytics = ?, marketing = ?,
                             ip_address = ?, user_agent = ?, updated_at = NOW()
                         WHERE consent_id = ?",
                        [$userId, $necessary, $analytics, $marketing, $ipAddress, $userAgent, $consentId]
                    );
                } else {
                    // Insert new consent
                    $db->query(
                        "INSERT INTO cookie_consent
                         (consent_id, user_id, necessary, analytics, marketing, ip_address, user_agent, created_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
                        [$consentId, $userId, $necessary, $analytics, $marketing, $ipAddress, $userAgent]
                    );
                }

                sendJsonResponse([
                    'success' => true,
                    'message' => 'Cookie-Einstellungen gespeichert',
                    'consent_id' => $consentId
                ]);

            } catch (Exception $e) {
                error_log('Error saving cookie consent: ' . $e->getMessage());
                sendErrorResponse('Fehler beim Speichern der Cookie-Einstellungen');
            }
            break;

        // =========================================
        // TICKET ROUTES
        // =========================================

        case 'tickets':
            if ($method !== 'POST') {
                sendErrorResponse('Method not allowed', 405);
            }

            $isMultipart = isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'multipart') !== false;
            $src = $isMultipart ? $_POST : $input;

            $name     = trim($src['name']     ?? '');
            $email    = trim($src['email']    ?? '');
            $phone    = trim($src['phone']    ?? '');
            $company  = trim($src['company']  ?? '');
            $subject  = trim($src['subject']  ?? '');
            $priority = trim($src['priority'] ?? 'medium');
            $message  = trim($src['message']  ?? '');

            $errors = [];
            if (empty($name))    $errors[] = 'Name ist erforderlich.';
            if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Gültige E-Mail-Adresse erforderlich.';
            if (empty($subject)) $errors[] = 'Betreff ist erforderlich.';
            if (empty($message)) $errors[] = 'Nachricht ist erforderlich.';
            if (!in_array($priority, ['low', 'medium', 'high', 'urgent'])) $priority = 'medium';

            if (!empty($errors)) {
                sendJsonResponse(['success' => false, 'errors' => $errors]);
                break;
            }

            $db  = getDB();
            $pdo = $db->getConnection();

            $pdo->exec("CREATE TABLE IF NOT EXISTS `support_tickets` (
                `id`          INT AUTO_INCREMENT PRIMARY KEY,
                `ticket_hash` VARCHAR(64) NOT NULL UNIQUE,
                `ticket_ref`  VARCHAR(8)  NOT NULL UNIQUE,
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
                INDEX `idx_ticket_ref`  (`ticket_ref`),
                INDEX `idx_email_hash`  (`email_hash`),
                INDEX `idx_status`      (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            // Add ticket_ref to existing installations that predate this column
            $pdo->exec("ALTER TABLE `support_tickets` ADD COLUMN IF NOT EXISTS `ticket_ref` VARCHAR(8) NULL AFTER `ticket_hash`");
            $pdo->exec("UPDATE `support_tickets` SET `ticket_ref` = UPPER(LEFT(`ticket_hash`, 8)) WHERE `ticket_ref` IS NULL");

            $pdo->exec("CREATE TABLE IF NOT EXISTS `support_ticket_attachments` (
                `id`            INT AUTO_INCREMENT PRIMARY KEY,
                `ticket_id`     INT NOT NULL,
                `message_id`    INT NULL,
                `original_name` VARCHAR(255) NOT NULL,
                `stored_name`   VARCHAR(255) NOT NULL,
                `mime_type`     VARCHAR(100) NOT NULL,
                `file_size`     INT NOT NULL,
                `created_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_ticket_id`  (`ticket_id`),
                INDEX `idx_message_id` (`message_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $ticketHash = bin2hex(random_bytes(32));
            $ticketRef  = strtoupper(substr($ticketHash, 0, 8));
            $emailHash  = hash('sha256', strtolower($email));

            $stmt = $pdo->prepare("INSERT INTO support_tickets
                (ticket_hash, ticket_ref, name, email, email_hash, phone, company, subject, priority, message)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$ticketHash, $ticketRef, $name, $email, $emailHash, $phone ?: null, $company ?: null, $subject, $priority, $message]);
            $ticketId = (int)$pdo->lastInsertId();

            // Handle initial attachments (message_id = NULL = ticket-level)
            $uploadDir  = __DIR__ . '/../uploads/tickets/';
            $allowedExt = ['jpg','jpeg','png','gif','webp','pdf','doc','docx','xls','xlsx','txt','zip','7z'];
            $maxBytes   = 10 * 1024 * 1024;

            if (!empty($_FILES['attachments'])) {
                $raw = $_FILES['attachments'];
                $normalized = [];
                if (!is_array($raw['name'])) {
                    $normalized[] = ['name'=>$raw['name'],'type'=>$raw['type'],'tmp_name'=>$raw['tmp_name'],'error'=>$raw['error'],'size'=>$raw['size']];
                } else {
                    for ($i = 0; $i < count($raw['name']); $i++) {
                        $normalized[] = ['name'=>$raw['name'][$i],'type'=>$raw['type'][$i],'tmp_name'=>$raw['tmp_name'][$i],'error'=>$raw['error'][$i],'size'=>$raw['size'][$i]];
                    }
                }
                foreach ($normalized as $file) {
                    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
                    if (($file['size'] ?? 0) > $maxBytes) continue;
                    $origName = basename($file['name'] ?? 'file');
                    $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                    if (!in_array($ext, $allowedExt)) continue;
                    $stored = $ticketId . '_' . uniqid() . '.' . $ext;
                    if (move_uploaded_file($file['tmp_name'], $uploadDir . $stored)) {
                        $stmt2 = $pdo->prepare("INSERT INTO support_ticket_attachments (ticket_id, message_id, original_name, stored_name, mime_type, file_size) VALUES (?,NULL,?,?,?,?)");
                        $stmt2->execute([$ticketId, $origName, $stored, $file['type'], $file['size']]);
                    }
                }
            }

            require_once __DIR__ . '/../includes/EmailService.php';
            $emailService = new EmailService($pdo);
            $ticketData   = compact('name', 'email', 'phone', 'company', 'subject', 'priority', 'message');
            $ticketData['ticket_hash'] = $ticketHash;
            $ticketData['ticket_ref']  = $ticketRef;
            $emailService->sendTicketConfirmationEmail($email, $name, $ticketData);
            $emailService->sendTicketAdminNotification($ticketData);

            require_once __DIR__ . '/../includes/DiscordService.php';
            (new DiscordService())->sendNewTicketNotification($ticketData);

            sendJsonResponse([
                'success'     => true,
                'ticket_hash' => $ticketHash,
                'ticket_ref'  => $ticketRef,
            ]);
            break;

        case 'tickets/lookup':
            if ($method !== 'GET') {
                sendErrorResponse('Method not allowed', 405);
            }

            $hash = strtolower(trim($_GET['hash'] ?? ''));
            if (empty($hash)) {
                sendErrorResponse('Hash oder Ticket-Referenz fehlt', 400);
            }

            $db  = getDB();
            $pdo = $db->getConnection();

            // Accept ticket_ref (≤8 chars) or full ticket_hash (64 chars)
            if (strlen($hash) <= 8) {
                $stmt = $pdo->prepare("SELECT ticket_hash, ticket_ref, name, subject, priority, status, message, created_at, updated_at FROM support_tickets WHERE ticket_ref = UPPER(?) LIMIT 1");
            } else {
                $stmt = $pdo->prepare("SELECT ticket_hash, ticket_ref, name, subject, priority, status, message, created_at, updated_at FROM support_tickets WHERE ticket_hash = ? LIMIT 1");
            }
            $stmt->execute([$hash]);
            $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$ticket) {
                sendErrorResponse('Ticket nicht gefunden. Bitte prüfen Sie die Referenz oder den vollständigen Hash.', 404);
            }
            sendJsonResponse(['success' => true, 'ticket' => $ticket]);
            break;

        case 'tickets/admin':
            requireAuth();
            requireRole('admin');

            if ($method !== 'POST') {
                sendErrorResponse('Method not allowed', 405);
            }

            $id     = (int)($input['id']         ?? 0);
            $status = trim($input['status']      ?? '');
            $notes  = trim($input['admin_notes'] ?? '');

            if (!$id) sendErrorResponse('ID fehlt', 400);
            if (!in_array($status, ['open','in_progress','waiting','resolved','closed'])) {
                sendErrorResponse('Ungültiger Status', 400);
            }

            $db  = getDB();
            $pdo = $db->getConnection();

            // Fetch ticket before update to detect status change and get customer info
            $stmtOld = $pdo->prepare("SELECT * FROM support_tickets WHERE id = ? LIMIT 1");
            $stmtOld->execute([$id]);
            $ticket = $stmtOld->fetch(PDO::FETCH_ASSOC);
            if (!$ticket) sendErrorResponse('Ticket nicht gefunden', 404);

            $oldStatus = $ticket['status'];

            $stmt = $pdo->prepare("UPDATE support_tickets SET status = ?, admin_notes = ? WHERE id = ?");
            $stmt->execute([$status, $notes ?: null, $id]);

            // Send status-change email to customer when status actually changed
            if ($oldStatus !== $status) {
                require_once __DIR__ . '/../includes/EmailService.php';
                $emailService = new EmailService($pdo);
                $emailService->sendTicketStatusChangeNotification($ticket, $oldStatus, $status);
            }

            sendJsonResponse(['success' => true]);
            break;

        // ── POST /api/tickets/message ──────────────────────────────────────────
        // Customer: provide hash. Admin: session auth + ticket_id.
        // Supports both JSON and multipart/form-data (for file uploads).
        case 'tickets/message':
            if ($method !== 'POST') {
                sendErrorResponse('Method not allowed', 405);
            }

            $isMultipart = isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'multipart') !== false;

            if ($isMultipart) {
                $msgText  = trim($_POST['message']   ?? '');
                $hash     = trim($_POST['hash']      ?? '');
                $ticketId = (int)($_POST['ticket_id'] ?? 0);
            } else {
                $msgText  = trim($input['message']   ?? '');
                $hash     = trim($input['hash']      ?? '');
                $ticketId = (int)($input['ticket_id'] ?? 0);
            }

            // Use admin path only when ticket_id is explicitly provided AND user is logged in as admin.
            // If hash is provided (customer portal), always use customer path regardless of session.
            $isTicketAdmin = !empty($ticketId) && empty($hash) && isLoggedIn() && ($_SESSION['user_role'] ?? '') === 'admin';

            if (empty($msgText)) sendErrorResponse('Nachricht darf nicht leer sein', 400);

            $db  = getDB();
            $pdo = $db->getConnection();

            // Auto-create messaging tables if not exist
            $pdo->exec("CREATE TABLE IF NOT EXISTS `support_ticket_messages` (
                `id` INT AUTO_INCREMENT PRIMARY KEY, `ticket_id` INT NOT NULL,
                `sender_type` ENUM('customer','admin') NOT NULL DEFAULT 'customer',
                `sender_name` VARCHAR(100) NULL, `message` TEXT NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_ticket_id` (`ticket_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS `support_ticket_attachments` (
                `id` INT AUTO_INCREMENT PRIMARY KEY, `ticket_id` INT NOT NULL,
                `message_id` INT NULL, `original_name` VARCHAR(255) NOT NULL,
                `stored_name` VARCHAR(255) NOT NULL, `mime_type` VARCHAR(100) NOT NULL,
                `file_size` INT NOT NULL, `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_ticket_id` (`ticket_id`), INDEX `idx_message_id` (`message_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            if ($isTicketAdmin) {
                if (!$ticketId) sendErrorResponse('Ticket-ID fehlt', 400);
                $stmt = $pdo->prepare("SELECT * FROM support_tickets WHERE id = ? LIMIT 1");
                $stmt->execute([$ticketId]);
                $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$ticket) sendErrorResponse('Ticket nicht gefunden', 404);
                $senderType = 'admin';
                $senderName = $_SESSION['user_name'] ?? 'Support-Team';
            } else {
                if (empty($hash)) sendErrorResponse('Hash fehlt', 400);
                $stmt = $pdo->prepare("SELECT * FROM support_tickets WHERE ticket_hash = ? LIMIT 1");
                $stmt->execute([$hash]);
                $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$ticket) sendErrorResponse('Ticket nicht gefunden', 404);
                $ticketId   = $ticket['id'];
                $senderType = 'customer';
                $senderName = $ticket['name'];
            }

            // Insert message
            $stmt = $pdo->prepare("INSERT INTO support_ticket_messages (ticket_id, sender_type, sender_name, message) VALUES (?, ?, ?, ?)");
            $stmt->execute([$ticketId, $senderType, $senderName, $msgText]);
            $messageId = $pdo->lastInsertId();

            // Handle file uploads
            $uploadDir  = __DIR__ . '/../uploads/tickets/';
            $uploaded   = [];
            $allowedExt = ['jpg','jpeg','png','gif','webp','pdf','doc','docx','xls','xlsx','txt','zip','7z'];
            $maxBytes   = 10 * 1024 * 1024; // 10 MB per file

            if (!empty($_FILES['attachments'])) {
                $raw = $_FILES['attachments'];
                // Normalize PHP's grouped $_FILES format into array-of-files.
                // Single file: values are scalars. Multiple files: values are arrays.
                $normalized = [];
                if (!is_array($raw['name'])) {
                    $normalized[] = [
                        'name'     => $raw['name'],
                        'type'     => $raw['type'],
                        'tmp_name' => $raw['tmp_name'],
                        'error'    => $raw['error'],
                        'size'     => $raw['size'],
                    ];
                } else {
                    for ($i = 0; $i < count($raw['name']); $i++) {
                        $normalized[] = [
                            'name'     => $raw['name'][$i],
                            'type'     => $raw['type'][$i],
                            'tmp_name' => $raw['tmp_name'][$i],
                            'error'    => $raw['error'][$i],
                            'size'     => $raw['size'][$i],
                        ];
                    }
                }

                foreach ($normalized as $file) {
                    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
                    if (($file['size'] ?? 0) > $maxBytes) continue;

                    $origName = basename($file['name'] ?? 'file');
                    $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                    if (!in_array($ext, $allowedExt)) continue;

                    $stored = $ticketId . '_' . uniqid() . '.' . $ext;
                    if (move_uploaded_file($file['tmp_name'], $uploadDir . $stored)) {
                        $stmt2 = $pdo->prepare("INSERT INTO support_ticket_attachments (ticket_id, message_id, original_name, stored_name, mime_type, file_size) VALUES (?,?,?,?,?,?)");
                        $stmt2->execute([$ticketId, $messageId, $origName, $stored, $file['type'], $file['size']]);
                        $uploaded[] = ['id' => $pdo->lastInsertId(), 'name' => $origName, 'size' => $file['size']];
                    }
                }
            }

            // Email notification
            require_once __DIR__ . '/../includes/EmailService.php';
            $emailService = new EmailService($pdo);
            $guestId = 'guest:' . substr($ticket['ticket_hash'], 0, 16);
            if ($senderType === 'admin') {
                $emailService->sendTicketReplyNotification($ticket['email'], $ticket['name'], $ticket, $msgText, $guestId);
            } else {
                $emailService->sendTicketCustomerReplyNotification($ticket, $msgText, $guestId);
                require_once __DIR__ . '/../includes/DiscordService.php';
                (new DiscordService())->sendCustomerReplyNotification($ticket, $msgText);
            }

            sendJsonResponse(['success' => true, 'message_id' => (int)$messageId, 'attachments' => $uploaded]);
            break;

        // ── GET /api/tickets/messages?hash=…  or  ?ticket_id=… (admin) ────────
        case 'tickets/messages':
            if ($method !== 'GET') {
                sendErrorResponse('Method not allowed', 405);
            }

            $isTicketAdmin = isLoggedIn() && ($_SESSION['user_role'] ?? '') === 'admin';
            $db  = getDB();
            $pdo = $db->getConnection();

            if ($isTicketAdmin && isset($_GET['ticket_id'])) {
                $ticketId = (int)$_GET['ticket_id'];
                $chk = $pdo->prepare("SELECT id FROM support_tickets WHERE id = ? LIMIT 1");
                $chk->execute([$ticketId]);
                if (!$chk->fetch()) sendErrorResponse('Ticket nicht gefunden', 404);
            } else {
                $hash = trim($_GET['hash'] ?? '');
                if (empty($hash)) sendErrorResponse('Hash fehlt', 400);
                $chk = $pdo->prepare("SELECT id FROM support_tickets WHERE ticket_hash = ? LIMIT 1");
                $chk->execute([$hash]);
                $row = $chk->fetch(PDO::FETCH_ASSOC);
                if (!$row) sendErrorResponse('Ticket nicht gefunden', 404);
                $ticketId = $row['id'];
            }

            $msgs = $pdo->prepare("SELECT id, sender_type, sender_name, message, created_at FROM support_ticket_messages WHERE ticket_id = ? ORDER BY created_at ASC");
            $msgs->execute([$ticketId]);
            $messages = $msgs->fetchAll(PDO::FETCH_ASSOC);

            $atts = $pdo->prepare("SELECT id, message_id, original_name, file_size, mime_type FROM support_ticket_attachments WHERE ticket_id = ? ORDER BY created_at ASC");
            $atts->execute([$ticketId]);
            $attachments = $atts->fetchAll(PDO::FETCH_ASSOC);

            // Group attachments by message_id
            $attsByMsg = [];
            foreach ($attachments as $a) {
                $attsByMsg[(int)$a['message_id']][] = $a;
            }
            foreach ($messages as &$m) {
                $m['attachments'] = $attsByMsg[(int)$m['id']] ?? [];
            }

            sendJsonResponse(['success' => true, 'messages' => $messages]);
            break;

        // ── POST /api/tickets/delete  (admin only) ────────────────────────────
        case 'tickets/delete':
            if ($method !== 'POST') sendErrorResponse('Method not allowed', 405);
            if (!isLoggedIn() || ($_SESSION['user_role'] ?? '') !== 'admin') sendErrorResponse('Forbidden', 403);

            $input    = json_decode(file_get_contents('php://input'), true) ?? [];
            $ticketId = (int)($input['ticket_id'] ?? 0);
            if (!$ticketId) sendErrorResponse('Ticket-ID fehlt', 400);

            $db  = getDB();
            $pdo = $db->getConnection();

            $chk = $pdo->prepare("SELECT id FROM support_tickets WHERE id = ? LIMIT 1");
            $chk->execute([$ticketId]);
            if (!$chk->fetch()) sendErrorResponse('Ticket nicht gefunden', 404);

            $pdo->prepare("DELETE FROM support_ticket_messages WHERE ticket_id = ?")->execute([$ticketId]);
            $pdo->prepare("DELETE FROM support_ticket_attachments WHERE ticket_id = ?")->execute([$ticketId]);
            $pdo->prepare("DELETE FROM support_tickets WHERE id = ?")->execute([$ticketId]);

            sendJsonResponse(['success' => true]);
            break;

        // ── GET /api/tickets/download?id=…&hash=…  (or admin session) ─────────
        case 'tickets/download':
            if ($method !== 'GET') {
                sendErrorResponse('Method not allowed', 405);
            }

            $attId = (int)($_GET['id'] ?? 0);
            $hash  = trim($_GET['hash'] ?? '');
            $isTicketAdmin = isLoggedIn() && ($_SESSION['user_role'] ?? '') === 'admin';

            if (!$attId) sendErrorResponse('Attachment-ID fehlt', 400);

            $db  = getDB();
            $pdo = $db->getConnection();

            $stmt = $pdo->prepare("SELECT a.*, t.ticket_hash FROM support_ticket_attachments a JOIN support_tickets t ON a.ticket_id = t.id WHERE a.id = ? LIMIT 1");
            $stmt->execute([$attId]);
            $att = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$att) sendErrorResponse('Datei nicht gefunden', 404);
            if (!$isTicketAdmin && $att['ticket_hash'] !== $hash) {
                sendErrorResponse('Nicht autorisiert', 403);
            }

            $filePath = __DIR__ . '/../uploads/tickets/' . $att['stored_name'];
            if (!file_exists($filePath)) sendErrorResponse('Datei nicht mehr verfügbar', 404);

            header('Content-Type: ' . $att['mime_type']);
            header('Content-Disposition: attachment; filename="' . rawurlencode($att['original_name']) . '"');
            header('Content-Length: ' . filesize($filePath));
            header('X-Content-Type-Options: nosniff');
            readfile($filePath);
            exit;

        case 'status/run-checks':
            // Check if this is an admin request or a cron request
            $isAdmin = false;
            $isCron = false;

            // Check for cron secret token
            $cronToken = $_SERVER['HTTP_X_CRON_TOKEN'] ?? $_GET['cron_token'] ?? '';
            $expectedToken = getenv('STATUS_CRON_TOKEN') ?: 'your-secret-cron-token';

            if ($cronToken === $expectedToken) {
                $isCron = true;
            }

            // Check for admin session
            if (!$isCron) {
                try {
                    $user = getCurrentUser();
                    if ($user && ($user['role'] === 'admin' || $user['role'] === 'super_admin')) {
                        $isAdmin = true;
                    }
                } catch (Exception $e) {
                    // Not logged in
                }
            }

            if (!$isAdmin && !$isCron) {
                sendErrorResponse('Unauthorized', 403);
            }

            try {
                require_once __DIR__ . '/../includes/StatusService.php';
                $statusService = new StatusService();
                $results = $statusService->runAllHealthChecks();

                $summary = [
                    'total' => count($results),
                    'operational' => 0,
                    'degraded' => 0,
                    'partial_outage' => 0,
                    'major_outage' => 0
                ];

                foreach ($results as $result) {
                    if ($result && isset($result['status'])) {
                        $summary[$result['status']] = ($summary[$result['status']] ?? 0) + 1;
                    }
                }

                sendJsonResponse([
                    'success' => true,
                    'timestamp' => date('c'),
                    'summary' => $summary,
                    'results' => $results
                ]);

            } catch (Exception $e) {
                sendErrorResponse($e->getMessage(), 500);
            }
            break;

        // =========================================
        // STATUS API - Public Endpoints
        // =========================================

        case 'status/summary':
            require_once __DIR__ . '/../includes/StatusService.php';
            $statusService = new StatusService();
            $summary = $statusService->getStatusSummary();
            sendJsonResponse($summary);
            break;

        case 'status/services':
            require_once __DIR__ . '/../includes/StatusService.php';
            $statusService = new StatusService();
            $services = $statusService->getAllServices(true, true);

            // Add uptime percentage for each service
            foreach ($services as &$service) {
                $service['uptime_percentage'] = $service['uptime_percentage'] ?? 100;
            }

            sendJsonResponse(['services' => $services]);
            break;

        case (preg_match('/^status\/services\/([a-z0-9-]+)$/', $route, $matches) ? $route : null):
            require_once __DIR__ . '/../includes/StatusService.php';
            $statusService = new StatusService();
            $slug = $matches[1];

            $service = $statusService->getServiceBySlug($slug);
            if (!$service) {
                sendErrorResponse('Dienst nicht gefunden', 404);
            }

            // Get uptime history
            $uptimeHistory = $statusService->getUptimeHistory($service['id'], 90);

            sendJsonResponse([
                'service' => $service,
                'uptime_history' => $uptimeHistory
            ]);
            break;

        case 'status/incidents':
            require_once __DIR__ . '/../includes/StatusService.php';
            $statusService = new StatusService();

            $status = $_GET['status'] ?? null;
            $limit = min(intval($_GET['limit'] ?? 50), 100);
            $includeResolved = $status === 'resolved' || isset($_GET['include_resolved']);

            $incidents = $statusService->getAllIncidents($includeResolved, $limit);

            // Add updates for each incident
            foreach ($incidents as &$incident) {
                $incident['updates'] = $statusService->getIncidentUpdates($incident['id']);
                $incident['affected_services'] = $incident['affected_services']
                    ? explode(',', $incident['affected_services'])
                    : [];
            }

            sendJsonResponse(['incidents' => $incidents]);
            break;

        case (preg_match('/^status\/incidents\/([a-z0-9-]+)$/', $route, $matches) ? $route : null):
            require_once __DIR__ . '/../includes/StatusService.php';
            $statusService = new StatusService();
            $slug = $matches[1];

            $incident = $statusService->getIncidentBySlug($slug);
            if (!$incident) {
                sendErrorResponse('Vorfall nicht gefunden', 404);
            }

            $incident['updates'] = $statusService->getIncidentUpdates($incident['id']);
            $incident['services'] = $statusService->getIncidentServices($incident['id']);

            sendJsonResponse(['incident' => $incident]);
            break;

        case 'status/maintenance':
            require_once __DIR__ . '/../includes/StatusService.php';
            $statusService = new StatusService();

            $includeCompleted = isset($_GET['include_completed']);
            $maintenance = $statusService->getAllMaintenance($includeCompleted, 50);

            foreach ($maintenance as &$m) {
                $m['affected_services'] = $m['affected_services']
                    ? explode(',', $m['affected_services'])
                    : [];
            }

            sendJsonResponse(['maintenance' => $maintenance]);
            break;

        // =========================================
        // STATUS API - Authenticated Endpoints
        // =========================================

        case 'status/incidents/create':
            if ($method !== 'POST') {
                sendErrorResponse('Method not allowed', 405);
            }

            // Check API key
            $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';
            $expectedKey = getenv('STATUS_API_KEY') ?: '';

            if (empty($expectedKey) || $apiKey !== $expectedKey) {
                // Fallback to session auth
                try {
                    $user = getCurrentUser();
                    if (!$user || !in_array($user['role'], ['admin', 'super_admin'])) {
                        sendErrorResponse('Unauthorized', 403);
                    }
                } catch (Exception $e) {
                    sendErrorResponse('Unauthorized', 403);
                }
            }

            require_once __DIR__ . '/../includes/StatusService.php';
            $statusService = new StatusService();

            $title = $input['title'] ?? '';
            $message = $input['message'] ?? '';

            if (empty($title) || empty($message)) {
                sendErrorResponse('Titel und Nachricht sind erforderlich');
            }

            try {
                $data = [
                    'title' => $title,
                    'status' => $input['status'] ?? 'investigating',
                    'impact' => $input['impact'] ?? 'minor',
                    'message' => $message,
                    'is_public' => $input['is_public'] ?? true,
                    'notify_subscribers' => $input['notify_subscribers'] ?? true,
                    'service_status' => $input['service_status'] ?? 'degraded'
                ];

                $serviceIds = $input['service_ids'] ?? [];
                $incidentId = $statusService->createIncident($data, $serviceIds);

                sendJsonResponse([
                    'success' => true,
                    'incident_id' => $incidentId,
                    'message' => 'Vorfall erfolgreich erstellt'
                ]);
            } catch (Exception $e) {
                sendErrorResponse($e->getMessage(), 500);
            }
            break;

        case (preg_match('/^status\/incidents\/(\d+)\/update$/', $route, $matches) ? $route : null):
            if ($method !== 'POST') {
                sendErrorResponse('Method not allowed', 405);
            }

            // Check API key or session
            $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';
            $expectedKey = getenv('STATUS_API_KEY') ?: '';

            if (empty($expectedKey) || $apiKey !== $expectedKey) {
                try {
                    $user = getCurrentUser();
                    if (!$user || !in_array($user['role'], ['admin', 'super_admin'])) {
                        sendErrorResponse('Unauthorized', 403);
                    }
                } catch (Exception $e) {
                    sendErrorResponse('Unauthorized', 403);
                }
            }

            require_once __DIR__ . '/../includes/StatusService.php';
            $statusService = new StatusService();

            $incidentId = intval($matches[1]);
            $status = $input['status'] ?? '';
            $updateMessage = $input['message'] ?? '';

            if (empty($status) || empty($updateMessage)) {
                sendErrorResponse('Status und Nachricht sind erforderlich');
            }

            try {
                $statusService->addIncidentUpdate($incidentId, $status, $updateMessage, null, $input['notify'] ?? true);

                sendJsonResponse([
                    'success' => true,
                    'message' => 'Update erfolgreich hinzugefügt'
                ]);
            } catch (Exception $e) {
                sendErrorResponse($e->getMessage(), 500);
            }
            break;

        case (preg_match('/^status\/services\/(\d+)\/status$/', $route, $matches) ? $route : null):
            if ($method !== 'PUT' && $method !== 'POST') {
                sendErrorResponse('Method not allowed', 405);
            }

            // Check API key or session
            $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';
            $expectedKey = getenv('STATUS_API_KEY') ?: '';

            if (empty($expectedKey) || $apiKey !== $expectedKey) {
                try {
                    $user = getCurrentUser();
                    if (!$user || !in_array($user['role'], ['admin', 'super_admin'])) {
                        sendErrorResponse('Unauthorized', 403);
                    }
                } catch (Exception $e) {
                    sendErrorResponse('Unauthorized', 403);
                }
            }

            require_once __DIR__ . '/../includes/StatusService.php';
            $statusService = new StatusService();

            $serviceId = intval($matches[1]);
            $newStatus = $input['status'] ?? '';

            $validStatuses = ['operational', 'degraded', 'partial_outage', 'major_outage', 'maintenance'];
            if (!in_array($newStatus, $validStatuses)) {
                sendErrorResponse('Ungültiger Status. Erlaubt: ' . implode(', ', $validStatuses));
            }

            try {
                $statusService->updateServiceStatus($serviceId, $newStatus);

                sendJsonResponse([
                    'success' => true,
                    'message' => 'Status erfolgreich aktualisiert'
                ]);
            } catch (Exception $e) {
                sendErrorResponse($e->getMessage(), 500);
            }
            break;

        // Status Badge
        case 'status/badge':
            require_once __DIR__ . '/../includes/StatusService.php';
            $statusService = new StatusService();
            $overallStatus = $statusService->getOverallStatus();

            $colors = [
                'operational' => '22c55e',
                'degraded' => 'eab308',
                'partial_outage' => 'f97316',
                'major_outage' => 'ef4444',
                'maintenance' => '3b82f6'
            ];

            $labels = [
                'operational' => 'Operational',
                'degraded' => 'Degraded',
                'partial_outage' => 'Partial Outage',
                'major_outage' => 'Major Outage',
                'maintenance' => 'Maintenance'
            ];

            $color = $colors[$overallStatus] ?? '6b7280';
            $label = $labels[$overallStatus] ?? 'Unknown';

            // Redirect to shields.io badge
            $badgeUrl = "https://img.shields.io/badge/status-" . urlencode($label) . "-" . $color . "?style=flat-square";
            header("Location: $badgeUrl");
            exit;
            break;

        case 'status/badge/uptime':
            require_once __DIR__ . '/../includes/StatusService.php';
            $statusService = new StatusService();
            $uptime = $statusService->calculateOverallUptime(90);

            $color = $uptime >= 99.9 ? '22c55e' : ($uptime >= 99 ? 'eab308' : 'ef4444');

            $badgeUrl = "https://img.shields.io/badge/uptime-" . number_format($uptime, 2) . "%25-" . $color . "?style=flat-square";
            header("Location: $badgeUrl");
            exit;
            break;

        case (preg_match('/^status\/badge\/([a-z0-9-]+)$/', $route, $matches) ? $route : null):
            require_once __DIR__ . '/../includes/StatusService.php';
            $statusService = new StatusService();
            $slug = $matches[1];

            $service = $statusService->getServiceBySlug($slug);
            if (!$service) {
                sendErrorResponse('Dienst nicht gefunden', 404);
            }

            $colors = [
                'operational' => '22c55e',
                'degraded' => 'eab308',
                'partial_outage' => 'f97316',
                'major_outage' => 'ef4444',
                'maintenance' => '3b82f6'
            ];

            $color = $colors[$service['current_status']] ?? '6b7280';

            $badgeUrl = "https://img.shields.io/badge/" . urlencode($service['name']) . "-" . urlencode(ucfirst(str_replace('_', ' ', $service['current_status']))) . "-" . $color . "?style=flat-square";
            header("Location: $badgeUrl");
            exit;
            break;

        // Discord Overview (for external triggers)
        case 'status/discord/send':
            if ($method !== 'POST') {
                sendErrorResponse('Method not allowed', 405);
            }

            // Check API key or session
            $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';
            $expectedKey = getenv('STATUS_API_KEY') ?: '';

            if (empty($expectedKey) || $apiKey !== $expectedKey) {
                try {
                    $user = getCurrentUser();
                    if (!$user || !in_array($user['role'], ['admin', 'super_admin'])) {
                        sendErrorResponse('Unauthorized', 403);
                    }
                } catch (Exception $e) {
                    sendErrorResponse('Unauthorized', 403);
                }
            }

            require_once __DIR__ . '/../includes/StatusService.php';
            $statusService = new StatusService();

            try {
                $result = $statusService->sendDiscordStatusOverview();
                sendJsonResponse([
                    'success' => $result,
                    'message' => $result ? 'Discord-Nachricht gesendet' : 'Discord ist nicht konfiguriert'
                ]);
            } catch (Exception $e) {
                sendErrorResponse($e->getMessage(), 500);
            }
            break;

        // ── GET  /api/licenses/public-key  – embedded public key (RSA PEM) ──────
        case 'licenses/public-key':
            if ($method !== 'GET') sendErrorResponse('Method not allowed', 405);
            require_once __DIR__ . '/../includes/LicenseCrypto.php';
            sendJsonResponse(['public_key' => LicenseCrypto::getPublicKeyPem()]);
            break;

        // ── POST /api/licenses/validate  – online license check ───────────────
        case 'licenses/validate':
            if ($method !== 'POST') sendErrorResponse('Method not allowed', 405);
            require_once __DIR__ . '/../includes/LicenseService.php';
            $db  = getDB(); $pdo = $db->getConnection();
            $svc = new LicenseService($pdo);

            $licenseKey  = trim($input['license_key']  ?? '');
            $productSlug = trim($input['product_slug'] ?? '');
            $domain      = trim($input['domain']       ?? ($_SERVER['HTTP_HOST'] ?? ''));
            // Nur die tatsächliche Absender-Adresse zählt: eine vom Client gesendete IP
            // (früher server_ip) ließe sich frei wählen und höbe die IP-Bindung auf.
            $ip          = $_SERVER['REMOTE_ADDR'] ?? '';
            $clientInfo  = trim($input['client_info']  ?? '');

            if (!$licenseKey || !$productSlug) sendErrorResponse('license_key und product_slug erforderlich', 400);

            $result = $svc->validateOnline($licenseKey, $productSlug, $domain ?: null, $ip ?: null);
            sendJsonResponse($result);
            break;

        // ── POST /api/licenses/verify-offline  – verify offline token ─────────
        case 'licenses/verify-offline':
            if ($method !== 'POST') sendErrorResponse('Method not allowed', 405);
            require_once __DIR__ . '/../includes/LicenseService.php';
            $db  = getDB(); $pdo = $db->getConnection();
            $svc = new LicenseService($pdo);

            $token       = trim($input['offline_token'] ?? '');
            $productSlug = trim($input['product_slug']  ?? '');
            if (!$token || !$productSlug) sendErrorResponse('offline_token und product_slug erforderlich', 400);

            sendJsonResponse($svc->verifyOfflineToken($token, $productSlug));
            break;

        // ── POST /api/licenses/update-check  – Software fragt nach Updates ──────
        // Prüft die Lizenz wie validate (Bindung, Ablauf) und liefert die neueste Version mit einem Download-Link,
        // der LICENSE_DOWNLOAD_TOKEN_TTL Sekunden gilt. Ohne gültige Lizenz: 403, kein Link.
        case 'licenses/update-check':
            if ($method !== 'POST') sendErrorResponse('Method not allowed', 405);
            require_once __DIR__ . '/../includes/license-subscriptions.php';
            $licenseKey  = trim($input['license_key']     ?? '');
            $productSlug = trim($input['product_slug']    ?? '');
            $domain      = trim($input['domain']          ?? ($_SERVER['HTTP_HOST'] ?? ''));
            // Nur die tatsächliche Absender-Adresse zählt: eine vom Client gesendete IP
            // (früher server_ip) ließe sich frei wählen und höbe die IP-Bindung auf.
            $ip          = $_SERVER['REMOTE_ADDR'] ?? '';
            $current     = trim($input['current_version'] ?? '');
            if (!$licenseKey || !$productSlug) sendErrorResponse('license_key und product_slug erforderlich', 400);
            [$status, $body] = licenseUpdateCheck($licenseKey, $productSlug, $domain ?: null, $ip ?: null, $current);
            sendJsonResponse($body, $status);
            break;

        // ── GET /api/licenses/download?token=…  – Download aus der Update-Prüfung ──
        case 'licenses/download':
            if ($method !== 'GET') sendErrorResponse('Method not allowed', 405);
            require_once __DIR__ . '/../includes/license-subscriptions.php';
            $resolved = licenseResolveDownloadToken((string) ($_GET['token'] ?? ''));
            if (isset($resolved['error'])) sendErrorResponse($resolved['error'], $resolved['status']);
            licenseService()->logActivation((int) $resolved['license']['id'], $_SERVER['REMOTE_ADDR'] ?? null, null, 'validate', 'download ' . $resolved['release']['version']);
            licenseSendRelease($resolved['release']);

        // ── GET /api/licenses/{id}/download[?release=…]  – Download im Kundenbereich ──
        case (preg_match('#^licenses/(\d+)/download$#', $route, $m) ? $route : '!!'):
            if ($method !== 'GET') sendErrorResponse('Method not allowed', 405);
            if (!isLoggedIn()) sendErrorResponse('Nicht authentifiziert', 401);
            require_once __DIR__ . '/../includes/license-subscriptions.php';
            $lic = licenseService()->getLicenseById((int) $m[1]);
            if (!$lic || (string) $lic['user_id'] !== (string) $_SESSION['user_id']) sendErrorResponse('Lizenz nicht gefunden', 404);
            if (!licenseIsUsable($lic)) sendErrorResponse('Downloads gibt es nur mit gültiger Lizenz.', 403);
            $release = isset($_GET['release']) ? licenseReleaseById((int) $_GET['release']) : licenseLatestRelease((int) $lic['product_id']);
            if (!$release || !$release['published'] || (int) $release['product_id'] !== (int) $lic['product_id']) sendErrorResponse('Version nicht gefunden', 404);
            licenseService()->logActivation((int) $lic['id'], $_SERVER['REMOTE_ADDR'] ?? null, null, 'validate', 'download ' . $release['version'] . ' (Kundenbereich)');
            licenseSendRelease($release);

        // ── GET /api/licenses/mine  – customer's own licenses ─────────────────
        case 'licenses/mine':
            if ($method !== 'GET') sendErrorResponse('Method not allowed', 405);
            if (!isLoggedIn()) sendErrorResponse('Nicht authentifiziert', 401);
            require_once __DIR__ . '/../includes/LicenseService.php';
            $db  = getDB(); $pdo = $db->getConnection();
            $svc = new LicenseService($pdo);
            sendJsonResponse(['licenses' => $svc->myLicenses((string)$_SESSION['user_id'])]);
            break;

        // ── PUT /api/licenses/{id}/binding – customer updates own domain/IP ────
        case (preg_match('#^licenses/(\d+)/binding$#', $route, $m) ? $route : '!!'):
            if ($method !== 'PUT') sendErrorResponse('Method not allowed', 405);
            if (!isLoggedIn()) sendErrorResponse('Nicht authentifiziert', 401);
            require_once __DIR__ . '/../includes/LicenseService.php';
            $db  = getDB(); $pdo = $db->getConnection();
            $svc = new LicenseService($pdo);
            $lid = (int)$m[1];

            // Verify ownership
            $lic = $svc->getLicenseById($lid);
            if (!$lic || (string)$lic['user_id'] !== (string)$_SESSION['user_id']) {
                sendErrorResponse('Lizenz nicht gefunden', 404);
            }
            if (in_array($lic['status'], ['suspended', 'expired'])) {
                sendErrorResponse('Diese Lizenz kann nicht bearbeitet werden', 403);
            }

            // HostDesk licenses: domain/IP changes only via support ticket
            if (($lic['product_slug'] ?? '') === 'hostdesk') {
                sendErrorResponse('Domain- und IP-Änderungen bei HostDesk-Lizenzen sind nur per Support-Ticket möglich.', 403);
            }

            $input = json_decode(file_get_contents('php://input'), true) ?? [];

            // Validate domain
            $domain = trim($input['domain'] ?? '');
            if ($domain !== '' && !preg_match('/^(?:[a-zA-Z0-9](?:[a-zA-Z0-9\-]{0,61}[a-zA-Z0-9])?\.)+[a-zA-Z]{2,}$/', $domain)) {
                sendErrorResponse('Ungültige Domain (Beispiel: example.com)', 422);
            }

            // Validate IPs (accept comma/newline separated string or array)
            $rawIps = $input['allowed_ips'] ?? [];
            if (is_string($rawIps)) {
                $rawIps = array_filter(array_map('trim', preg_split('/[\s,]+/', $rawIps)));
            }
            $validIps = [];
            foreach ((array)$rawIps as $ip) {
                $ip = trim($ip);
                if ($ip === '') continue;
                if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                    sendErrorResponse("Ungültige IP-Adresse: " . htmlspecialchars($ip), 422);
                }
                $validIps[] = $ip;
            }

            // Wechsel der Bindung: höchstens LICENSE_BINDING_CHANGES_PER_30_DAYS in 30 Tagen (das erste Eintragen zählt nicht)
            require_once __DIR__ . '/../includes/license-subscriptions.php';
            if (!licenseBindingChangeAllowed($lic, $domain !== '' ? $domain : null, $validIps)) {
                $nextFree = licenseBindingNextFreeAt($lid);
                sendErrorResponse('Sie haben die Bindung in den letzten 30 Tagen schon ' . LICENSE_BINDING_CHANGES_PER_30_DAYS . '-mal geändert. '
                    . ($nextFree ? 'Die nächste Änderung ist ab ' . date('d.m.Y', strtotime($nextFree)) . ' möglich. ' : '')
                    . 'Eilt es, schreiben Sie mir ein Ticket.', 429);
            }
            licenseRecordBindingChange($lic, $domain !== '' ? $domain : null, $validIps, $_SESSION['user_id']);
            $svc->updateLicense($lid, [
                'domain'      => $domain !== '' ? $domain : null,
                'allowed_ips' => !empty($validIps) ? $validIps : null,
            ]);
            sendJsonResponse(['success' => true]);
            break;

        // ── GET  /api/admin/licenses          – list all (admin) ─────────────
        // ── POST /api/admin/licenses          – create (admin) ───────────────
        // ── PUT  /api/admin/licenses/{id}     – update (admin) ───────────────
        // ── DELETE /api/admin/licenses/{id}   – delete (admin) ───────────────
        case (preg_match('#^admin/licenses(/\d+)?$#', $route, $m) ? $route : ''):
            if (!isLoggedIn() || ($_SESSION['user_role'] ?? '') !== 'admin') {
                sendErrorResponse('Unauthorized', 403);
            }
            require_once __DIR__ . '/../includes/LicenseService.php';
            $db  = getDB(); $pdo = $db->getConnection();
            $svc = new LicenseService($pdo);
            $lid = isset($m[1]) ? (int)ltrim($m[1], '/') : null;

            if ($method === 'GET' && !$lid) {
                $filters = ['status' => $_GET['status'] ?? '', 'product_id' => $_GET['product_id'] ?? '', 'q' => $_GET['q'] ?? ''];
                sendJsonResponse(['licenses' => $svc->adminList($filters), 'stats' => $svc->stats(), 'products' => $svc->getProducts()]);
            } elseif ($method === 'POST' && !$lid) {
                $result = $svc->createLicense($input ?? []);
                if (!$result['success']) sendErrorResponse($result['error'], 400);
                // Send license email if user_id provided
                if (!empty($input['user_id'])) {
                    $license = $svc->getLicenseById($result['license_id']);
                    $product = $svc->getProduct((int)($input['product_id']));
                    $stmt    = $pdo->prepare("SELECT email, CONCAT(first_name,' ',last_name) AS name FROM users WHERE id=?");
                    $stmt->execute([(int)$input['user_id']]);
                    $user    = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($user && $license && $product) {
                        require_once __DIR__ . '/../includes/EmailService.php';
                        (new EmailService($pdo))->sendLicenseCreatedEmail($user['email'], $user['name'], $license, $product);
                        require_once __DIR__ . '/../includes/DiscordService.php';
                        $ds = new DiscordService();
                        if ($ds->isConfigured()) $ds->sendLicenseCreatedNotification($license, $product, $user);
                    }
                }
                sendJsonResponse($result, 201);
            } elseif ($method === 'PUT' && $lid) {
                sendJsonResponse($svc->updateLicense($lid, $input ?? []));
            } elseif ($method === 'DELETE' && $lid) {
                $svc->deleteLicense($lid);
                sendJsonResponse(['success' => true]);
            } else {
                sendErrorResponse('Not found', 404);
            }
            break;

        // ── GET /api/admin/license-products          – list products (admin) ──
        // ── POST /api/admin/license-products         – create product (admin) ─
        // ── PUT  /api/admin/license-products/{id}    – update product (admin) ─
        case (preg_match('#^admin/license-products(/\d+)?$#', $route, $mp) ? $route : '!'):
            if (!isLoggedIn() || ($_SESSION['user_role'] ?? '') !== 'admin') {
                sendErrorResponse('Unauthorized', 403);
            }
            require_once __DIR__ . '/../includes/LicenseService.php';
            $db  = getDB(); $pdo = $db->getConnection();
            $svc = new LicenseService($pdo);
            $pid = isset($mp[1]) ? (int)ltrim($mp[1], '/') : null;

            if ($method === 'GET' && !$pid) {
                sendJsonResponse(['products' => $svc->getProducts()]);
            } elseif ($method === 'POST' && !$pid) {
                $newId = $svc->createProduct($input ?? []);
                sendJsonResponse(['success' => true, 'id' => $newId], 201);
            } elseif ($method === 'PUT' && $pid) {
                $svc->updateProduct($pid, $input ?? []);
                sendJsonResponse(['success' => true]);
            } else {
                sendErrorResponse('Not found', 404);
            }
            break;

        // ── GET    /api/admin/banners          – list all banners (admin) ───────
        // ── POST   /api/admin/banners          – create banner (admin) ─────────
        // ── PUT    /api/admin/banners/{id}     – update banner (admin) ─────────
        // ── POST   /api/admin/banners/{id}/toggle – toggle active (admin) ──────
        // ── DELETE /api/admin/banners/{id}     – delete banner (admin) ─────────
        case (preg_match('#^admin/banners(?:/(\d+)(?:/(toggle))?)?$#', $route, $mb) ? $route : '!!'):
            if (!isLoggedIn() || ($_SESSION['user_role'] ?? '') !== 'admin') {
                sendErrorResponse('Unauthorized', 403);
            }
            $db   = getDB(); $pdo = $db->getConnection();
            $bsvc = new BannerService($pdo);
            $bid  = !empty($mb[1]) ? (int)$mb[1] : null;
            $bact = $mb[2] ?? null; // 'toggle' or null

            if ($method === 'GET' && !$bid) {
                sendJsonResponse(['banners' => $bsvc->getAll()]);
            } elseif ($method === 'POST' && !$bid) {
                sendJsonResponse($bsvc->create($input ?? [], $_SESSION['user_id'] ?? ''), 201);
            } elseif ($method === 'PUT' && $bid && !$bact) {
                sendJsonResponse($bsvc->update($bid, $input ?? []));
            } elseif ($method === 'POST' && $bid && $bact === 'toggle') {
                sendJsonResponse($bsvc->toggle($bid));
            } elseif ($method === 'DELETE' && $bid) {
                $bsvc->delete($bid);
                sendJsonResponse(['success' => true]);
            } else {
                sendErrorResponse('Not found', 404);
            }
            break;

        default:
            sendErrorResponse('API-Endpoint nicht gefunden', 404);
            break;
    }
    
} catch (Exception $e) {
    if (DEBUG) {
        sendErrorResponse($e->getMessage() . ' in ' . $e->getFile() . ' on line ' . $e->getLine(), 500);
    } else {
        sendErrorResponse('Interner Server-Fehler', 500);
    }
}
?>
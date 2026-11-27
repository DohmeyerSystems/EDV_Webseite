<?php
// Mollie Webhook Handler for Dohmeyer-Systems
// Based on Mollie best practices example

// Load configuration
require_once __DIR__ . '/../../config/config.php';

// Database configuration (fallback if config.php not available)
if (!defined('DB_HOST')) {
    define('DB_HOST', 'localhost');
    define('DB_NAME', 'dh_systems');
    define('DB_USER', 'dh_systems');
    define('DB_PASS', '21232f29!');
}

// Get Mollie API key
$mollieApiKey = defined('MOLLIE_API_KEY') ? MOLLIE_API_KEY : getenv('MOLLIE_API_KEY');
if (!$mollieApiKey) {
    http_response_code(500);
    exit("Mollie API Key nicht konfiguriert");
}

// Database connection function
function getDB() {
    try {
        $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8", DB_USER, DB_PASS);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    } catch (PDOException $e) {
        http_response_code(500);
        exit("Database connection failed");
    }
}

// Handle GET requests for Mollie webhook validation
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    http_response_code(200);
    exit("Mollie Webhook OK");
}

// Process POST requests for actual webhooks
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("Method not allowed");
}

// Get Mollie ID from POST parameters or JSON body
$mollieId = $_POST["id"] ?? null;

// If no POST parameter, try JSON body (for webhook tests)
if (!$mollieId) {
    $jsonInput = file_get_contents('php://input');
    $data = json_decode($jsonInput, true);
    
    // Handle Mollie webhook test ping
    if ($data && isset($data['type']) && $data['type'] === 'hook.ping') {
        http_response_code(200);
        exit("Webhook test successful");
    }
    
    // Try to get ID from JSON
    $mollieId = $data['id'] ?? null;
}

if (!$mollieId) {
    http_response_code(400);
    exit("Fehlende ID");
}

// Determine if this is an order or payment
$isOrder = strpos($mollieId, 'ord_') === 0;
$endpoint = $isOrder ? "orders/" : "payments/";

try {
    // cURL-Aufruf an Mollie API
    $ch = curl_init("https://api.mollie.com/v2/" . $endpoint . $mollieId);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer " . $mollieApiKey,
        "Content-Type: application/json",
    ]);

    $response = curl_exec($ch);
    $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($statusCode !== 200) {
        http_response_code(500);
        exit("Fehler beim Abrufen der Zahlung/Bestellung");
    }

    $mollieData = json_decode($response, true);
    $status = $mollieData['status'];

    // Get database connection
    $db = getDB();

    // Check payment type from metadata
    $paymentType = $mollieData['metadata']['type'] ?? 'order_payment';
    $lexwareInvoiceId = $mollieData['metadata']['lexware_invoice_id'] ?? null;
    $orderId = $mollieData['metadata']['order_id'] ?? null;
    $domainOrderId = $mollieData['metadata']['domain_order_id'] ?? null;

    // ============================================================
    // Handle Domain Order Payment
    // ============================================================
    if ($domainOrderId) {
        error_log("=== MOLLIE WEBHOOK: DOMAIN ORDER START ===");
        error_log("Mollie webhook: Processing domain order payment - ID: {$domainOrderId}, Status: {$status}");
        error_log("Mollie webhook: Full metadata: " . json_encode($mollieData['metadata'] ?? []));

        // Get domain order - TLD can be in tld column or via tld_id join
        $stmt = $db->prepare("
            SELECT do.*, COALESCE(do.tld, dt.tld) as tld
            FROM domain_orders do
            LEFT JOIN domain_tlds dt ON do.tld_id = dt.id
            WHERE do.id = ?
        ");
        $stmt->execute([$domainOrderId]);
        $domainOrder = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$domainOrder) {
            error_log("Mollie webhook: Domain order not found: {$domainOrderId}");
            http_response_code(200);
            exit;
        }

        error_log("Mollie webhook: Found order - Domain: " . $domainOrder['domain_name'] . $domainOrder['tld'] . ", Current status: " . $domainOrder['status']);

        // Check if already processed - but allow retry for 'processing' status
        if (in_array($domainOrder['status'], ['active', 'completed'])) {
            error_log("Mollie webhook: Domain order already completed: {$domainOrderId}");
            http_response_code(200);
            exit;
        }

        $fullDomain = $domainOrder['domain_name'] . $domainOrder['tld'];

        if ($status === 'paid' || $status === 'completed') {
            error_log("Mollie webhook: Payment successful for domain order {$domainOrderId}, proceeding with Skrime registration");

            // Update status to processing
            $stmt = $db->prepare("UPDATE domain_orders SET status = 'processing', updated_at = NOW() WHERE id = ?");
            $stmt->execute([$domainOrderId]);

            // Get contact data
            $contactData = json_decode($domainOrder['contact_data'] ?? '{}', true);
            error_log("Mollie webhook: Contact data: " . json_encode($contactData));

            if (empty($contactData)) {
                error_log("Mollie webhook: ERROR - No contact data for domain order {$domainOrderId}");
                $stmt = $db->prepare("UPDATE domain_orders SET status = 'error', error_message = 'No contact data', updated_at = NOW() WHERE id = ?");
                $stmt->execute([$domainOrderId]);
                http_response_code(200);
                exit;
            }

            // Register domain via Skrime API
            error_log("Mollie webhook: Loading SkrimeService...");
            require_once __DIR__ . '/../../includes/SkrimeService.php';
            $skrime = new SkrimeService();

            if (!$skrime->isConfigured()) {
                error_log("Mollie webhook: ERROR - Skrime API not configured (API key missing)");
                $stmt = $db->prepare("UPDATE domain_orders SET status = 'pending_manual', error_message = 'Skrime API not configured', updated_at = NOW() WHERE id = ?");
                $stmt->execute([$domainOrderId]);
                http_response_code(200);
                exit;
            }

            error_log("Mollie webhook: Skrime API configured, calling orderDomain for: {$fullDomain}");

            $authCode = $domainOrder['auth_code'] ?? null;
            $result = $skrime->orderDomain($fullDomain, $contactData, $authCode);

            error_log("Mollie webhook: Skrime orderDomain result: " . json_encode($result));

            if ($result['success']) {
                error_log("Mollie webhook: SUCCESS - Domain registered at Skrime: {$fullDomain}");

                // Calculate expiry date
                $expiresAt = $result['expires_at'] ?? date('Y-m-d H:i:s', strtotime('+' . $domainOrder['years'] . ' years'));

                // Update order with Skrime data
                $stmt = $db->prepare("
                    UPDATE domain_orders
                    SET status = 'active',
                        skrime_order_id = ?,
                        expires_at = ?,
                        error_message = NULL,
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([
                    $result['order_id'] ?? null,
                    $expiresAt,
                    $domainOrderId
                ]);

                // Send confirmation email
                sendDomainConfirmationEmail($db, $domainOrder, $fullDomain, $expiresAt);
                error_log("Mollie webhook: Domain order completed successfully: {$domainOrderId}");

            } else {
                error_log("Mollie webhook: ERROR - Failed to register domain at Skrime: " . ($result['error'] ?? 'Unknown error'));
                $stmt = $db->prepare("
                    UPDATE domain_orders
                    SET status = 'error',
                        error_message = ?,
                        updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([$result['error'] ?? 'Domain registration failed', $domainOrderId]);
            }

        } elseif (in_array($status, ['expired', 'failed', 'canceled', 'cancelled'])) {
            error_log("Mollie webhook: Domain payment failed/canceled for order {$domainOrderId}");
            $stmt = $db->prepare("UPDATE domain_orders SET status = 'payment_failed', updated_at = NOW() WHERE id = ?");
            $stmt->execute([$domainOrderId]);
        } else {
            error_log("Mollie webhook: Unhandled status '{$status}' for domain order {$domainOrderId}");
        }

        error_log("=== MOLLIE WEBHOOK: DOMAIN ORDER END ===");
        http_response_code(200);
        echo "OK";
        exit;
    }

    // ============================================================
    // Handle Lexware invoice direct payment
    // ============================================================
    if ($paymentType === 'lexware_invoice_payment' && $lexwareInvoiceId) {
        if ($status === 'paid' || $status === 'completed') {
            $paymentAmount = floatval($mollieData['amount']['value'] ?? 0);
            $invoiceNumber = $mollieData['metadata']['invoice_number'] ?? $lexwareInvoiceId;
            $userId = $mollieData['metadata']['user_id'] ?? null;

            // Find and update the order with this lexware_invoice_id (join customer_info for name/email)
            $stmt = $db->prepare("
                SELECT o.*, c.first_name, c.last_name, c.email as customer_email
                FROM orders o
                LEFT JOIN customer_info c ON o.id = c.order_id
                WHERE o.lexware_invoice_id = ?
            ");
            $stmt->execute([$lexwareInvoiceId]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($order) {
                // Update order status to paid
                $stmt = $db->prepare("UPDATE orders SET status = 'paid', payment_status = 'paid', mollie_payment_id = ?, updated_at = NOW() WHERE lexware_invoice_id = ?");
                $stmt->execute([$mollieId, $lexwareInvoiceId]);
                error_log("Order {$order['order_id']} marked as paid via Lexware invoice payment");

                // Get customer email (from customer_info or user)
                $customerEmail = $order['customer_email'] ?? null;
                if (!$customerEmail && $order['user_id']) {
                    $stmt = $db->prepare("SELECT email FROM users WHERE id = ?");
                    $stmt->execute([$order['user_id']]);
                    $userRow = $stmt->fetch(PDO::FETCH_ASSOC);
                    $customerEmail = $userRow['email'] ?? null;
                }

                // Send payment confirmation email to customer
                if ($customerEmail) {
                    try {
                        require_once __DIR__ . '/../../includes/EmailService.php';
                        $emailService = new EmailService($db);

                        $userName = trim(($order['first_name'] ?? '') . ' ' . ($order['last_name'] ?? ''));
                        $orderDetails = [
                            'order_id' => $order['order_id'],
                            'service_name' => $order['project_title'] ?? 'Projekt',
                            'amount' => $paymentAmount,
                            'status' => 'paid'
                        ];

                        $emailService->sendPaymentConfirmationEmail($order['user_id'], $customerEmail, $userName, $orderDetails);
                        error_log("Payment confirmation email sent for order: " . $order['order_id']);
                    } catch (Exception $e) {
                        error_log("Failed to send payment confirmation email: " . $e->getMessage());
                    }
                }
            }

            // Mark Lexware invoice as paid
            if (defined('LEXWARE_API_KEY') && !empty(LEXWARE_API_KEY)) {
                try {
                    require_once __DIR__ . '/../../includes/LexwareService.php';
                    $lexwareService = new LexwareService();

                    $description = 'Mollie Zahlung ' . $mollieId;
                    $paymentResult = $lexwareService->markInvoicePaidWithDetails(
                        $lexwareInvoiceId,
                        $paymentAmount,
                        $mollieId,
                        $description
                    );

                    if ($paymentResult['success']) {
                        error_log("Lexware invoice marked as paid: " . $lexwareInvoiceId . " (Mollie: " . $mollieId . ")");
                    } else {
                        error_log("Lexware payment recording failed: " . ($paymentResult['error'] ?? 'Unknown error'));
                    }
                } catch (Exception $e) {
                    error_log("Lexware payment recording error: " . $e->getMessage());
                }
            }

            // Get customer name from database for notifications
            $customerName = 'Unbekannt';
            if ($userId) {
                $stmt = $db->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
                $stmt->execute([$userId]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($user) {
                    $customerName = trim($user['first_name'] . ' ' . $user['last_name']);
                }
            } elseif ($order) {
                $customerName = trim(($order['first_name'] ?? '') . ' ' . ($order['last_name'] ?? ''));
            }

            // Send admin notifications (Email + Discord)
            $paymentDetails = [
                'invoice_number' => $invoiceNumber,
                'amount' => $paymentAmount,
                'mollie_payment_id' => $mollieId,
                'lexware_invoice_id' => $lexwareInvoiceId,
                'customer_name' => $customerName,
                'order_id' => $order['order_id'] ?? null
            ];

            // Send email notification
            try {
                require_once __DIR__ . '/../../includes/EmailService.php';
                $emailService = new EmailService($db);
                $emailService->sendAdminPaymentReceivedNotification($paymentDetails);
                error_log("Admin email notification sent for payment: " . $mollieId);
            } catch (Exception $e) {
                error_log("Failed to send admin email notification: " . $e->getMessage());
            }

            // Send Discord notification
            try {
                require_once __DIR__ . '/../../includes/DiscordService.php';
                $discordService = new DiscordService();
                if ($discordService->isConfigured()) {
                    $discordService->sendPaymentNotification($paymentDetails);
                    error_log("Discord notification sent for payment: " . $mollieId);
                }
            } catch (Exception $e) {
                error_log("Failed to send Discord notification: " . $e->getMessage());
            }

            error_log("Payment received for Lexware invoice: " . $lexwareInvoiceId . " (Mollie: " . $mollieId . ", Amount: " . $paymentAmount . " EUR)");
        }
        http_response_code(200);
        echo "OK";
        exit;
    }

    // Standard order payment flow
    if (!$orderId) {
        http_response_code(400);
        exit("Keine Bestellungs-ID in Metadaten");
    }

    // Get order from database (join customer_info for name/email)
    $stmt = $db->prepare("
        SELECT o.*, c.first_name, c.last_name, c.email as customer_email
        FROM orders o
        LEFT JOIN customer_info c ON o.id = c.order_id
        WHERE o.order_id = ?
    ");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        http_response_code(404);
        exit("Bestellung nicht gefunden");
    }

    // Get customer email (from customer_info or fallback)
    $customerEmail = $order['customer_email'] ?? $order['email'] ?? null;
    if (!$customerEmail && $order['user_id']) {
        $stmt = $db->prepare("SELECT email FROM users WHERE id = ?");
        $stmt->execute([$order['user_id']]);
        $userRow = $stmt->fetch(PDO::FETCH_ASSOC);
        $customerEmail = $userRow['email'] ?? null;
    }

    // Include email service
    require_once __DIR__ . '/../../includes/EmailService.php';
    $emailService = new EmailService($db);

    $userName = trim(($order['first_name'] ?? '') . ' ' . ($order['last_name'] ?? ''));
    $orderDetails = [
        'order_id' => $orderId,
        'service_name' => $order['project_title'] ?? 'Custom Development Service',
        'amount' => $order['total_amount'] ?? $order['quoted_amount'] ?? 0,
        'status' => $status
    ];

    $userId = $order['user_id'] ?? $orderId;
    $oldStatus = $order['status'];
    
    // Process status
    if ($status === 'paid' || $status === 'completed') {
        // Zahlung erfolgreich
        if ($order['status'] !== 'paid') {
            // Update order status
            $stmt = $db->prepare("UPDATE orders SET status = 'paid', payment_status = 'paid', mollie_payment_id = ?, updated_at = NOW() WHERE order_id = ?");
            $stmt->execute([$mollieId, $orderId]);

            // Send payment confirmation email
            if ($customerEmail) {
                $emailService->sendPaymentConfirmationEmail($userId, $customerEmail, $userName, $orderDetails);

                // Send status update email if status changed
                if ($oldStatus !== 'paid') {
                    $emailService->sendOrderStatusUpdateEmail($userId, $customerEmail, $userName, $orderDetails, 'paid');
                }
            }

            // ── Auto-create license if the service has one linked ─────────────
            try {
                require_once __DIR__ . '/../../includes/LicenseService.php';
                $lsvc = new LicenseService($db);

                if (!empty($order['service_id'])) {
                    $lProduct = $lsvc->getProductByServiceId((int)$order['service_id']);
                    if ($lProduct) {
                        // Determine type from metadata or default to lifetime
                        $lType = $mollieData['metadata']['license_type'] ?? 'lifetime';

                        $lResult = $lsvc->createLicense([
                            'product_id'   => $lProduct['id'],
                            'user_id'      => $order['user_id'] ?? null,
                            'order_id'     => $order['id'],
                            'type'         => $lType,
                            'notes'        => 'Auto-created via Mollie webhook (order ' . $orderId . ')',
                        ]);

                        if ($lResult['success']) {
                            error_log("License created automatically: " . $lResult['license_key'] . " for order " . $orderId);

                            // Send license email to customer
                            if ($customerEmail) {
                                require_once __DIR__ . '/../../includes/EmailService.php';
                                $lLicense = $lsvc->getLicenseById($lResult['license_id']);
                                (new EmailService($db))->sendLicenseCreatedEmail(
                                    $customerEmail,
                                    $userName ?: 'Kunde',
                                    $lLicense,
                                    $lProduct
                                );
                            }

                            // Discord notification
                            require_once __DIR__ . '/../../includes/DiscordService.php';
                            $ds = new DiscordService();
                            if ($ds->isConfigured()) {
                                $lLicense = $lLicense ?? $lsvc->getLicenseById($lResult['license_id']);
                                $lUser = $userName ? ['name' => $userName, 'email' => $customerEmail] : null;
                                $ds->sendLicenseCreatedNotification($lLicense, $lProduct, $lUser);
                            }
                        }
                    }
                }
            } catch (Exception $le) {
                error_log("Auto-license creation failed for order {$orderId}: " . $le->getMessage());
            }

            // Mark Lexware invoice as paid (all invoices are in Lexware now)
            $lexwareInvoiceId = $order['lexware_invoice_id'] ?? null;

            if ($lexwareInvoiceId && defined('LEXWARE_API_KEY') && !empty(LEXWARE_API_KEY)) {
                try {
                    require_once __DIR__ . '/../../includes/LexwareService.php';
                    $lexwareService = new LexwareService();

                    $paymentAmount = floatval($order['total_amount'] ?? $order['quoted_amount'] ?? 0);
                    $description = 'Zahlung für Bestellung ' . $orderId . ' - ' . ($order['project_title'] ?? 'Projekt');

                    $paymentResult = $lexwareService->markInvoicePaidWithDetails(
                        $lexwareInvoiceId,
                        $paymentAmount,
                        $mollieId,
                        $description
                    );

                    if ($paymentResult['success']) {
                        error_log("Lexware invoice marked as paid: " . $lexwareInvoiceId . " (Mollie: " . $mollieId . ")");
                    } else {
                        error_log("Lexware payment recording failed: " . ($paymentResult['error'] ?? 'Unknown error'));
                    }
                } catch (Exception $e) {
                    error_log("Lexware payment recording error: " . $e->getMessage());
                }
            } else {
                error_log("No Lexware invoice ID found for order: " . $orderId);
            }
        }
    } elseif (in_array($status, ['expired', 'failed', 'canceled', 'cancelled'])) {
        // Payment failed/cancelled
        if ($order['status'] !== 'cancelled') {
            $stmt = $db->prepare("UPDATE orders SET status = 'cancelled', payment_status = ?, mollie_payment_id = ?, updated_at = NOW() WHERE order_id = ?");
            $stmt->execute([$status, $mollieId, $orderId]);

            // Send status update email for cancellation
            if ($customerEmail) {
                $emailService->sendOrderStatusUpdateEmail($userId, $customerEmail, $userName, $orderDetails, 'cancelled');
            }
        }
    } else {
        // Other status (pending, open, etc.)
        $stmt = $db->prepare("UPDATE orders SET payment_status = ?, mollie_payment_id = ?, updated_at = NOW() WHERE order_id = ?");
        $stmt->execute([$status, $mollieId, $orderId]);

        // Send status update email if status is significantly different
        if ($customerEmail && $oldStatus !== $status && in_array($status, ['pending', 'in_progress', 'processing'])) {
            $emailService->sendOrderStatusUpdateEmail($userId, $customerEmail, $userName, $orderDetails, $status);
        }
    }

    http_response_code(200);
    echo "OK";

} catch (Exception $e) {
    http_response_code(500);
    exit("Webhook-Fehler: " . $e->getMessage());
}

/**
 * Send domain confirmation email
 */
function sendDomainConfirmationEmail($db, $order, $domain, $expiresAt)
{
    try {
        $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$order['user_id']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            error_log("Domain confirmation email: User not found for order " . $order['id']);
            return;
        }

        $to = $user['email'];
        $subject = "Domain registriert: {$domain}";

        $isTransfer = $order['order_type'] === 'transfer';
        $actionText = $isTransfer ? 'transferiert' : 'registriert';

        $siteUrl = defined('SITE_URL') ? SITE_URL : 'https://dohmeyer-systems.de';

        $message = "Hallo " . ($user['first_name'] ?? 'Kunde') . ",\n\n";
        $message .= "Ihre Domain wurde erfolgreich {$actionText}!\n\n";
        $message .= "Domain: {$domain}\n";
        $message .= "Typ: " . ($isTransfer ? 'Transfer' : 'Registrierung') . "\n";
        $message .= "Gültig bis: " . date('d.m.Y', strtotime($expiresAt)) . "\n";
        $message .= "Betrag: " . number_format($order['total_amount'], 2, ',', '.') . " €\n\n";
        $message .= "Sie können Ihre Domain jetzt in Ihrem Dashboard verwalten:\n";
        $message .= $siteUrl . "/dashboard/domains\n\n";
        $message .= "Bei Fragen stehen wir Ihnen gerne zur Verfügung.\n\n";
        $message .= "Mit freundlichen Grüßen,\n";
        $message .= "Ihr Dohmeyer Systems Team";

        $headers = "From: noreply@dohmeyer-systems.de\r\n";
        $headers .= "Reply-To: support@dohmeyer-systems.de\r\n";
        $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

        if (mail($to, $subject, $message, $headers)) {
            error_log("Domain confirmation email sent to: {$to} for domain: {$domain}");
        } else {
            error_log("Failed to send domain confirmation email to: {$to}");
        }

    } catch (Exception $e) {
        error_log("Domain confirmation email error: " . $e->getMessage());
    }
}
?>
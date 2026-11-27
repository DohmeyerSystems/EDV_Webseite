<?php
// Authentication functions
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function requireAuth() {
    if (!isLoggedIn()) {
        header('Location: /login');
        exit;
    }
}

function isAdmin() {
    return isLoggedIn() && isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
}

function requireRole($role) {
    if (!isLoggedIn()) {
        error_log("requireRole: User not logged in");
        http_response_code(403);
        die('Zugriff verweigert - Nicht eingeloggt');
    }

    $userRole = $_SESSION['user_role'] ?? 'none';
    error_log("requireRole: Required=" . (is_array($role) ? json_encode($role) : $role) . ", User has=" . $userRole);

    // Support both single role (string) and multiple roles (array)
    if (is_array($role)) {
        if (!in_array($userRole, $role)) {
            error_log("requireRole: Access DENIED - user role '$userRole' not in allowed roles: " . json_encode($role));
            http_response_code(403);
            die('Zugriff verweigert - Rolle nicht berechtigt');
        }
    } else {
        if ($userRole !== $role) {
            error_log("requireRole: Access DENIED - user role '$userRole' does not match required role '$role'");
            http_response_code(403);
            die('Zugriff verweigert - Rolle nicht berechtigt');
        }
    }

    error_log("requireRole: Access GRANTED for role '$userRole'");
}

function getCurrentUser() {
    if (!isLoggedIn()) {
        return null;
    }
    
    $db = getDB();
    return $db->fetch(
        "SELECT * FROM users WHERE id = ?",
        [$_SESSION['user_id']]
    );
}

function login($email, $password, $twoFactorCode = null) {
    $db = getDB();
    
    // User mit Passwort direkt aus users-Tabelle holen
    $user = $db->fetch("SELECT * FROM users WHERE email = ?", [$email]);
    
    if ($user && password_verify($password, $user['hashed_password'])) {
        // Log successful login
        require_once 'includes/SecurityLogger.php';
        $logger = new SecurityLogger($db->getPDO());
        $logger->logLogin($user['id'], true);
        // Check if email is verified
        if (!$user['email_verified']) {
            return 'email_not_verified';
        }
        
        // Check if 2FA is enabled for this user
        $twoFactor = $db->fetch("SELECT * FROM two_factor_auth WHERE user_id = ? AND is_enabled = 1", [$user['id']]);
        
        if ($twoFactor) {
            // 2FA is enabled, require verification
            if ($twoFactorCode === null) {
                // First step passed, store temporary login data
                $_SESSION['temp_user_id'] = $user['id'];
                $_SESSION['temp_user_email'] = $user['email'];
                $_SESSION['temp_user_role'] = $user['role'] ?? 'user';
                $_SESSION['temp_user_name'] = trim($user['first_name'] . ' ' . $user['last_name']);
                return 'require_2fa';
            } else {
                // Verify 2FA code
                require_once 'TwoFactorAuth.php';
                $twoFactorAuth = new TwoFactorAuth($db->getConnection());
                
                if ($twoFactorAuth->verifyCode($twoFactor['secret'], $twoFactorCode) || 
                    $twoFactorAuth->verifyBackupCode($user['id'], $twoFactorCode)) {
                    // 2FA verified, complete login
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_role'] = $user['role'] ?? 'user';
                    $_SESSION['user_name'] = trim($user['first_name'] . ' ' . $user['last_name']);
                    
                    // Clear temporary session data
                    unset($_SESSION['temp_user_id'], $_SESSION['temp_user_email'], $_SESSION['temp_user_role'], $_SESSION['temp_user_name']);
                    return true;
                } else {
                    return 'invalid_2fa';
                }
            }
        } else {
            // No 2FA, complete login normally
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_role'] = $user['role'] ?? 'user';
            $_SESSION['user_name'] = trim($user['first_name'] . ' ' . $user['last_name']);
            return true;
        }
    }
    
    return false;
}

function register($firstName, $lastName, $email, $password, $addressData = []) {
    $db = getDB();

    $db->beginTransaction();
    try {
        // Check if user exists in users table (case-insensitive)
        $existing = $db->fetch("SELECT id FROM users WHERE LOWER(email) = LOWER(?)", [$email]);
        if ($existing) {
            $db->rollback();
            return false; // User already exists
        }

        // Create user with password hash directly in users table
        $userId = uniqid('USER_');
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $mollieCustomerId = null;

        // Create Mollie customer if API key is configured
        if (!empty(MOLLIE_API_KEY)) {
            try {
                require_once 'includes/mollie.php';
                $mollieService = new MollieService();
                $customerName = trim($firstName . ' ' . $lastName);
                $mollieCustomer = $mollieService->createCustomer($email, $customerName);

                if ($mollieCustomer && isset($mollieCustomer['id'])) {
                    $mollieCustomerId = $mollieCustomer['id'];
                }
            } catch (Exception $e) {
                // Log Mollie error but don't fail registration
                error_log("Mollie customer creation failed for " . $email . ": " . $e->getMessage());
            }
        }

        // Create Lexware Office contact if API key is configured
        $lexwareContactId = null;
        if (defined('LEXWARE_API_KEY') && !empty(LEXWARE_API_KEY)) {
            try {
                require_once 'includes/LexwareService.php';
                $lexwareService = new LexwareService();

                $contactData = [
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'email' => $email,
                    'street' => $addressData['street'] ?? '',
                    'zip' => $addressData['zip'] ?? '',
                    'city' => $addressData['city'] ?? '',
                    'country' => $addressData['country'] ?? 'DE'
                ];

                $lexwareResult = $lexwareService->createContact($contactData);

                if ($lexwareResult['success'] && isset($lexwareResult['contact_id'])) {
                    $lexwareContactId = $lexwareResult['contact_id'];
                    error_log("Lexware contact created for " . $email . ": " . $lexwareContactId);
                } else {
                    error_log("Lexware contact creation failed for " . $email . ": " . ($lexwareResult['error'] ?? 'Unknown error'));
                }
            } catch (Exception $e) {
                // Log Lexware error but don't fail registration
                error_log("Lexware contact creation failed for " . $email . ": " . $e->getMessage());
            }
        }

        $db->execute(
            "INSERT INTO users (id, email, hashed_password, first_name, last_name, mollie_customer_id, lexware_contact_id, email_verified, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, FALSE, NOW(), NOW())",
            [$userId, $email, $passwordHash, $firstName, $lastName, $mollieCustomerId, $lexwareContactId]
        );

        // Save billing address if provided
        if (!empty($addressData)) {
            $db->execute(
                "INSERT INTO user_billing_addresses (user_id, street, zip, city, country, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, NOW(), NOW())",
                [$userId, $addressData['street'] ?? '', $addressData['zip'] ?? '', $addressData['city'] ?? '', $addressData['country'] ?? 'DE']
            );
        }
        
        // Generate verification token
        $verificationToken = generateToken(32);
        $expiresAt = date('Y-m-d H:i:s', strtotime('+24 hours'));

        $db->execute(
            "INSERT INTO email_verification (user_id, token, expires_at) VALUES (?, ?, ?)",
            [$userId, $verificationToken, $expiresAt]
        );

        // Send verification email
        try {
            require_once 'includes/EmailService.php';
            $emailService = new EmailService($db->getPDO());
            $userName = trim($firstName . ' ' . $lastName);
            $emailService->sendVerificationEmail($userId, $email, $userName, $verificationToken);
        } catch (Exception $e) {
            error_log("Verification email failed for " . $email . ": " . $e->getMessage());
        }

        $db->commit();
        return $userId;
    } catch (Exception $e) {
        // Log error for debugging
        $db->rollback();
        error_log("Registration error for " . $email . ": " . $e->getMessage());
        return false;
    }
}

function createMollieCustomerForUser($userId) {
    if (empty(MOLLIE_API_KEY)) {
        return false;
    }

    $db = getDB();
    $user = $db->fetch("SELECT * FROM users WHERE id = ?", [$userId]);

    if (!$user || !empty($user['mollie_customer_id'])) {
        return false; // User not found or already has Mollie customer
    }

    try {
        require_once 'includes/mollie.php';
        $mollieService = new MollieService();
        $customerName = trim($user['first_name'] . ' ' . $user['last_name']);
        $mollieCustomer = $mollieService->createCustomer($user['email'], $customerName);

        if ($mollieCustomer && isset($mollieCustomer['id'])) {
            $db->execute(
                "UPDATE users SET mollie_customer_id = ? WHERE id = ?",
                [$mollieCustomer['id'], $userId]
            );
            return $mollieCustomer['id'];
        }
    } catch (Exception $e) {
        error_log("Mollie customer creation failed for user " . $userId . ": " . $e->getMessage());
    }
    
    return false;
}

function getMollieCustomerId($userId) {
    $db = getDB();
    $user = $db->fetch("SELECT mollie_customer_id FROM users WHERE id = ?", [$userId]);

    if ($user && !empty($user['mollie_customer_id'])) {
        return $user['mollie_customer_id'];
    }

    // Try to create Mollie customer if not exists
    return createMollieCustomerForUser($userId);
}

function createOrderWithMollie($serviceId, $projectTitle, $amount, $customerInfo, $userId = null) {
    $db = getDB();
    
    try {
        $db->beginTransaction();
        
        // Create local order
        $orderId = uniqid('ORDER_');
        
        $db->execute(
            "INSERT INTO orders (id, user_id, service_id, project_title, amount, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 'pending', NOW(), NOW())",
            [$orderId, $userId, $serviceId, $projectTitle, $amount]
        );
        
        // Store customer info
        $db->execute(
            "INSERT INTO customer_info (order_id, first_name, last_name, email, street, city, zip, country, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [
                $orderId,
                $customerInfo['firstName'],
                $customerInfo['lastName'], 
                $customerInfo['email'],
                $customerInfo['street'],
                $customerInfo['city'],
                $customerInfo['zip'],
                $customerInfo['country']
            ]
        );
        
        // Get service name for Mollie order
        $service = $db->fetch("SELECT name FROM services WHERE id = ?", [$serviceId]);
        $serviceName = $service ? $service['name'] : 'Dohmeyer Systems Service';
        
        // Create Mollie order if API key is configured
        $mollieOrderId = null;
        if (!empty(MOLLIE_API_KEY)) {
            try {
                require_once 'includes/mollie.php';
                $mollieService = new MollieService();
                
                $mollieCustomerId = null;
                if ($userId) {
                    $mollieCustomerId = getMollieCustomerId($userId);
                }
                
                $orderData = [
                    'order_id' => $orderId,
                    'amount' => $amount,
                    'service_name' => $serviceName,
                    'first_name' => $customerInfo['firstName'],
                    'last_name' => $customerInfo['lastName'],
                    'email' => $customerInfo['email'],
                    'street' => $customerInfo['street'],
                    'city' => $customerInfo['city'],
                    'zip' => $customerInfo['zip'],
                    'country' => $customerInfo['country']
                ];
                
                $mollieOrder = $mollieService->createOrder($orderData, $mollieCustomerId);
                
                if ($mollieOrder && isset($mollieOrder['id'])) {
                    $mollieOrderId = $mollieOrder['id'];
                    
                    // Update local order with Mollie order ID
                    $db->execute(
                        "UPDATE orders SET mollie_order_id = ? WHERE id = ?",
                        [$mollieOrderId, $orderId]
                    );
                }
            } catch (Exception $e) {
                error_log("Mollie order creation failed for order " . $orderId . ": " . $e->getMessage());
            }
        }
        
        // Send order confirmation email
        try {
            require_once 'includes/EmailService.php';
            $emailService = new EmailService($db->getPDO());
            $userName = trim($customerInfo['firstName'] . ' ' . $customerInfo['lastName']);
            
            $orderDetails = [
                'order_id' => $orderId,
                'service_name' => $serviceName,
                'amount' => $amount,
                'status' => 'Pending'
            ];
            
            $emailService->sendOrderConfirmationEmail($userId ?: $orderId, $customerInfo['email'], $userName, $orderDetails);
        } catch (Exception $e) {
            error_log("Order confirmation email failed for order " . $orderId . ": " . $e->getMessage());
        }
        
        $db->commit();

        return ['orderId' => $orderId, 'mollieOrderId' => $mollieOrderId];

    } catch (Exception $e) {
        $db->rollback();
        throw $e;
    }
}

function getUserInvoices($userId) {
    $db = getDB();
    return $db->query(
        "SELECT i.*, o.project_title, s.name as service_name, c.first_name, c.last_name
         FROM invoices i
         JOIN orders o ON i.order_id = o.id
         LEFT JOIN services s ON o.service_id = s.id
         LEFT JOIN customer_info c ON o.id = c.order_id
         WHERE o.user_id = ?
         ORDER BY i.created_at DESC",
        [$userId]
    )->fetchAll(PDO::FETCH_ASSOC);
}

function getUserOrders($userId) {
    $db = getDB();
    return $db->query(
        "SELECT o.*, s.name as service_name, c.first_name, c.last_name, c.email
         FROM orders o
         LEFT JOIN services s ON o.service_id = s.id
         LEFT JOIN customer_info c ON o.id = c.order_id
         WHERE o.user_id = ?
         ORDER BY o.created_at DESC",
        [$userId]
    )->fetchAll(PDO::FETCH_ASSOC);
}

function updateUserProfile($userId, $data) {
    $db = getDB();

    $fields = [];
    $values = [];

    if (isset($data['firstName'])) {
        $fields[] = "first_name = ?";
        $values[] = $data['firstName'];
    }

    if (isset($data['lastName'])) {
        $fields[] = "last_name = ?";
        $values[] = $data['lastName'];
    }

    if (isset($data['email'])) {
        $fields[] = "email = ?";
        $values[] = $data['email'];
    }

    if (!empty($fields)) {
        $fields[] = "updated_at = NOW()";
        $values[] = $userId;

        $sql = "UPDATE users SET " . implode(', ', $fields) . " WHERE id = ?";
        $db->execute($sql, $values);
    }

    // Update billing address
    if (isset($data['street']) || isset($data['city']) || isset($data['zip']) || isset($data['country'])) {
        $db->execute(
            "INSERT INTO user_billing_addresses (user_id, street, city, zip, country, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE
             street = VALUES(street),
             city = VALUES(city),
             zip = VALUES(zip),
             country = VALUES(country),
             updated_at = NOW()",
            [
                $userId,
                $data['street'] ?? '',
                $data['city'] ?? '',
                $data['zip'] ?? '',
                $data['country'] ?? ''
            ]
        );
    }

    // Sync to Lexware Office if configured
    if (defined('LEXWARE_API_KEY') && !empty(LEXWARE_API_KEY)) {
        try {
            syncUserToLexware($userId);
        } catch (Exception $e) {
            error_log("Lexware sync failed for user " . $userId . ": " . $e->getMessage());
        }
    }

    return true;
}

function syncUserToLexware($userId) {
    if (!defined('LEXWARE_API_KEY') || empty(LEXWARE_API_KEY)) {
        return false;
    }

    $db = getDB();

    // Get user data
    $user = $db->fetch("SELECT * FROM users WHERE id = ?", [$userId]);
    if (!$user) {
        return false;
    }

    // Get billing address
    $address = $db->fetch("SELECT * FROM user_billing_addresses WHERE user_id = ?", [$userId]);

    require_once 'includes/LexwareService.php';
    $lexwareService = new LexwareService();

    $contactData = [
        'first_name' => $user['first_name'],
        'last_name' => $user['last_name'],
        'email' => $user['email'],
        'street' => $address['street'] ?? '',
        'zip' => $address['zip'] ?? '',
        'city' => $address['city'] ?? '',
        'country' => $address['country'] ?? 'DE'
    ];

    // If user already has Lexware contact ID, update it
    if (!empty($user['lexware_contact_id'])) {
        // Get current contact to get version number
        $existing = $lexwareService->getContact($user['lexware_contact_id']);
        if ($existing['success']) {
            $version = $existing['data']['version'] ?? 0;
            $result = $lexwareService->updateContact($user['lexware_contact_id'], $contactData, $version);
            return $result['success'];
        }
    }

    // Create new contact
    $result = $lexwareService->createContact($contactData);

    if ($result['success'] && isset($result['contact_id'])) {
        // Save the Lexware contact ID
        $db->execute(
            "UPDATE users SET lexware_contact_id = ? WHERE id = ?",
            [$result['contact_id'], $userId]
        );
        return true;
    }

    return false;
}

/**
 * Verify a Cloudflare Turnstile token server-side.
 *
 * Returns true when:
 *   - Turnstile is not configured (TURNSTILE_SECRET_KEY empty) – graceful dev mode.
 *   - Cloudflare confirms the token is valid.
 *
 * Returns false when the token is missing or Cloudflare rejects it.
 */
function verifyTurnstile(string $token, string $remoteIp = ''): bool {
    $secret = defined('TURNSTILE_SECRET_KEY') ? TURNSTILE_SECRET_KEY : '';

    // Not configured → skip check (development / staging without keys)
    if (empty($secret)) {
        return true;
    }

    if (empty($token)) {
        error_log('[Turnstile] Empty token submitted.');
        return false;
    }

    $payload = ['secret' => $secret, 'response' => $token];
    if (!empty($remoteIp)) {
        $payload['remoteip'] = $remoteIp;
    }

    $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($payload),
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);

    $response  = curl_exec($ch);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($curlError) {
        // Network error – fail open to avoid locking out real users on Cloudflare outage
        error_log('[Turnstile] cURL error during verification: ' . $curlError);
        return true;
    }

    $result = json_decode($response, true);

    if (!is_array($result)) {
        error_log('[Turnstile] Invalid JSON response from Cloudflare.');
        return false;
    }

    if (!$result['success']) {
        error_log('[Turnstile] Verification failed: ' . implode(', ', $result['error-codes'] ?? ['unknown']));
        return false;
    }

    return true;
}

function changeUserPassword($userId, $currentPassword, $newPassword) {
    $db = getDB();
    
    $user = $db->fetch("SELECT hashed_password FROM users WHERE id = ?", [$userId]);
    
    if (!$user || !password_verify($currentPassword, $user['hashed_password'])) {
        return false;
    }
    
    $newHashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
    $db->execute("UPDATE users SET hashed_password = ?, updated_at = NOW() WHERE id = ?", [$newHashedPassword, $userId]);
    
    return true;
}

function logout() {
    session_destroy();
    session_start();
}

// Utility functions
function formatPrice($amount) {
    return number_format($amount, 2, ',', '.') . ' €';
}

function formatDate($date) {
    return date('d.m.Y', strtotime($date));
}

function formatDateTime($datetime) {
    return date('d.m.Y H:i', strtotime($datetime));
}

function sanitizeInput($input) {
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

function generateToken($length = 32) {
    return bin2hex(random_bytes($length));
}

function sendJsonResponse($data, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function sendErrorResponse($message, $status = 400) {
    sendJsonResponse(['error' => $message], $status);
}

function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

function validateRequired($fields, $data) {
    $errors = [];
    foreach ($fields as $field) {
        if (!isset($data[$field]) || empty(trim($data[$field]))) {
            $errors[] = "Feld '{$field}' ist erforderlich";
        }
    }
    return $errors;
}

// Template functions
function includeTemplate($template, $variables = []) {
    extract($variables);
    include "templates/{$template}.php";
}

function getPageTitle($page = '') {
    $title = SITE_NAME;
    if ($page) {
        $title = $page . ' - ' . $title;
    }
    return $title;
}

// Service functions
function getServices() {
    $db = getDB();
    return $db->fetchAll("SELECT * FROM services ORDER BY name");
}

function getService($id) {
    $db = getDB();
    return $db->fetch("SELECT * FROM services WHERE id = ?", [$id]);
}

// Order functions
function getOrder($orderId) {
    $db = getDB();
    return $db->fetch(
        "SELECT o.*, s.name as service_name, s.category as service_category,
                ci.first_name, ci.last_name, ci.email, ci.company, ci.street, ci.city, ci.zip, ci.country, ci.phone
         FROM orders o 
         LEFT JOIN services s ON o.service_id = s.id
         LEFT JOIN customer_info ci ON o.id = ci.order_id
         WHERE o.order_id = ?",
        [$orderId]
    );
}

function createOrder($serviceId, $projectTitle, $amount, $customerInfo) {
    $db = getDB();

    $db->beginTransaction();
    try {
        // Create order with order_id field
        $orderId = uniqid('ORDER_');
        $db->execute(
            "INSERT INTO orders (order_id, user_id, service_id, project_title, total_amount, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 'pending', NOW(), NOW())",
            [$orderId, $_SESSION['user_id'] ?? null, $serviceId, $projectTitle, $amount]
        );

        $orderDbId = $db->lastInsertId();

        // Create customer info
        $db->execute(
            "INSERT INTO customer_info (order_id, first_name, last_name, email, company, street, city, zip, country, phone, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
            [
                $orderDbId,
                $customerInfo['firstName'],
                $customerInfo['lastName'],
                $customerInfo['email'],
                $customerInfo['company'] ?? null,
                $customerInfo['street'],
                $customerInfo['city'],
                $customerInfo['zip'],
                $customerInfo['country'],
                $customerInfo['phone'] ?? null
            ]
        );

        $db->commit();
        return $orderId;
    } catch (Exception $e) {
        $db->rollback();
        throw $e;
    }
}

function createQuoteRequest($serviceId, $projectTitle, $projectDescription, $estimatedAmount, $customerInfo) {
    $db = getDB();

    $db->beginTransaction();
    try {
        // Create quote request with status 'quote_requested'
        $orderId = uniqid('QUOTE_');
        $db->execute(
            "INSERT INTO orders (order_id, user_id, service_id, project_title, project_description, total_amount, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 'quote_requested', NOW(), NOW())",
            [$orderId, $_SESSION['user_id'] ?? null, $serviceId, $projectTitle, $projectDescription, $estimatedAmount]
        );

        $orderDbId = $db->lastInsertId();

        // Create customer info
        $db->execute(
            "INSERT INTO customer_info (order_id, first_name, last_name, email, company, street, city, zip, country, phone, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
            [
                $orderDbId,
                $customerInfo['firstName'],
                $customerInfo['lastName'],
                $customerInfo['email'],
                $customerInfo['company'] ?? null,
                $customerInfo['street'],
                $customerInfo['city'],
                $customerInfo['zip'],
                $customerInfo['country'],
                $customerInfo['phone'] ?? null
            ]
        );

        $db->commit();

        return $orderId;
    } catch (Exception $e) {
        $db->rollback();
        throw $e;
    }
}

function getOrders($userId = null) {
    $db = getDB();
    
    $sql = "SELECT o.*, s.name as service_name, s.category as service_category 
            FROM orders o 
            LEFT JOIN services s ON o.service_id = s.id";
    $params = [];
    
    if ($userId) {
        $sql .= " WHERE o.user_id = ?";
        $params[] = $userId;
    }
    
    $sql .= " ORDER BY o.created_at DESC";
    
    return $db->fetchAll($sql, $params);
}



// Cart functions (session-based)
function addToCart($serviceId, $projectTitle, $amount) {
    if (!isset($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }
    
    $cartItem = [
        'id' => uniqid(),
        'serviceId' => $serviceId,
        'projectTitle' => $projectTitle,
        'amount' => $amount,
        'added_at' => time()
    ];
    
    $_SESSION['cart'][] = $cartItem;
}

function getCart() {
    return $_SESSION['cart'] ?? [];
}

function removeFromCart($itemId) {
    if (isset($_SESSION['cart'])) {
        $_SESSION['cart'] = array_filter($_SESSION['cart'], function($item) use ($itemId) {
            return $item['id'] !== $itemId;
        });
        $_SESSION['cart'] = array_values($_SESSION['cart']); // Reindex
    }
}

function clearCart() {
    unset($_SESSION['cart']);
}

function acceptQuoteAndCreateInvoice($orderId) {
    $db = getDB();

    $db->beginTransaction();
    try {
        // Get order details including user's lexware_contact_id and lexware_quotation_id
        $order = $db->fetch(
            "SELECT o.*, s.name as service_name, s.description as service_description,
                    ci.first_name, ci.last_name, ci.email, ci.company, ci.street, ci.city, ci.zip, ci.country, ci.phone,
                    u.lexware_contact_id
             FROM orders o
             LEFT JOIN services s ON o.service_id = s.id
             LEFT JOIN customer_info ci ON o.id = ci.order_id
             LEFT JOIN users u ON o.user_id = u.id
             WHERE o.id = ?",
            [$orderId]
        );

        if (!$order) {
            throw new Exception('Order not found');
        }

        if ($order['status'] !== 'quote_sent') {
            throw new Exception('Order is not in quote_sent status');
        }

        if (empty($order['quoted_amount'])) {
            throw new Exception('No quoted amount set');
        }

        // Update order status to quote_accepted
        $db->execute(
            "UPDATE orders SET status = 'quote_accepted', quote_accepted_at = NOW(), updated_at = NOW() WHERE id = ?",
            [$orderId]
        );

        // Create invoice in Lexware Office (no local invoice - all invoices come from Lexware)
        $lexwareInvoiceId = null;
        $lexwareVoucherNumber = null;

        if (!defined('LEXWARE_API_KEY') || empty(LEXWARE_API_KEY)) {
            throw new Exception('Lexware ist nicht konfiguriert. Rechnung kann nicht erstellt werden.');
        }

        require_once __DIR__ . '/LexwareService.php';
        $lexwareService = new LexwareService();

        // Check if we have a Lexware quotation to reference
        $lexwareQuotationId = $order['lexware_quotation_id'] ?? null;

        if ($lexwareQuotationId) {
            // Accept the quotation in Lexware first
            $acceptResult = $lexwareService->acceptQuotation($lexwareQuotationId);
            if ($acceptResult['success']) {
                error_log("Lexware quotation accepted: " . $lexwareQuotationId);
            } else {
                error_log("Lexware quotation accept failed (continuing): " . ($acceptResult['error'] ?? 'Unknown'));
            }

            // Create invoice from quotation (with reference)
            $lexwareResult = $lexwareService->createInvoiceFromQuotation($lexwareQuotationId, [
                'title' => mb_substr($order['project_title'] ?? 'Rechnung', 0, 25)
            ]);
        } else {
            // No quotation reference, create invoice from order data
            $customerInfo = [
                'first_name' => $order['first_name'],
                'last_name' => $order['last_name'],
                'company' => $order['company'] ?? '',
                'street' => $order['street'] ?? '',
                'zip' => $order['zip'] ?? '',
                'city' => $order['city'] ?? '',
                'country' => $order['country'] ?? 'DE',
                'email' => $order['email'],
                'lexware_contact_id' => $order['lexware_contact_id'] ?? ''
            ];

            $lexwareResult = $lexwareService->createInvoiceFromOrder($order, $customerInfo);
        }

        if (!$lexwareResult['success'] || !isset($lexwareResult['invoice_id'])) {
            throw new Exception('Lexware Rechnung konnte nicht erstellt werden: ' . ($lexwareResult['error'] ?? 'Unbekannter Fehler'));
        }

        $lexwareInvoiceId = $lexwareResult['invoice_id'];
        $lexwareVoucherNumber = $lexwareResult['voucher_number'] ?? 'Rechnung';
        error_log("Lexware invoice created: " . $lexwareInvoiceId . " (Number: " . $lexwareVoucherNumber . ")");

        if (!empty($lexwareResult['quotation_reference'])) {
            error_log("Lexware invoice references quotation: " . $lexwareResult['quotation_reference']);
        }

        // Fetch the document link (Beleg-Link) from Lexware
        // Use local API endpoint as fallback if Lexware doesn't return a document link
        $receiptLink = '/api/lexware-invoice-pdf.php?id=' . urlencode($lexwareInvoiceId);
        try {
            $docLinkResult = $lexwareService->getInvoiceDocumentLink($lexwareInvoiceId);
            if ($docLinkResult['success'] && !empty($docLinkResult['documentLink'])) {
                $receiptLink = $docLinkResult['documentLink'];
                error_log("Lexware receipt link retrieved: " . $receiptLink);
            } else {
                error_log("Lexware receipt link not available yet, using local API endpoint");
            }
        } catch (Exception $e) {
            error_log("Failed to get Lexware receipt link: " . $e->getMessage() . ", using local API endpoint");
        }

        // Update order with Lexware invoice reference, receipt link, set total_amount from quoted_amount, and set status to payment_pending
        $db->execute(
            "UPDATE orders SET status = 'payment_pending', total_amount = quoted_amount, lexware_invoice_id = ?, receipt_link = ?, updated_at = NOW() WHERE id = ?",
            [$lexwareInvoiceId, $receiptLink, $orderId]
        );

        $db->commit();

        // Build reminder message for admin to accept quotation in Lexware
        $lexwareReminder = null;
        if (!empty($lexwareQuotationId)) {
            $lexwareReminder = 'Bitte markieren Sie das Angebot in Lexware Office als "Akzeptiert" (Angebots-ID: ' . $lexwareQuotationId . ')';

            // Send email notification to admin
            try {
                require_once __DIR__ . '/EmailService.php';
                $emailService = new EmailService($db->getPDO());
                $emailService->sendAdminQuoteAcceptedNotification($order, $lexwareQuotationId);
                error_log("Admin email sent for quote acceptance: Order $orderId, Quotation $lexwareQuotationId");
            } catch (Exception $emailEx) {
                error_log("Failed to send admin email: " . $emailEx->getMessage());
            }

            // Send Discord notification
            try {
                require_once __DIR__ . '/DiscordService.php';
                $discordService = new DiscordService();
                if ($discordService->isConfigured()) {
                    $discordService->sendQuoteAcceptedNotification($order, $lexwareQuotationId);
                    error_log("Discord notification sent for quote acceptance: Order $orderId");
                }
            } catch (Exception $discordEx) {
                error_log("Failed to send Discord notification: " . $discordEx->getMessage());
            }
        }

        return [
            'success' => true,
            'invoice_number' => $lexwareVoucherNumber,
            'lexware_invoice_id' => $lexwareInvoiceId,
            'lexware_quotation_id' => $lexwareQuotationId,
            'receipt_link' => $receiptLink,
            'amount' => $order['quoted_amount'],
            'lexware_reminder' => $lexwareReminder
        ];
    } catch (Exception $e) {
        $db->rollback();
        error_log('Quote acceptance error: ' . $e->getMessage());
        throw $e;
    }
}

/**
 * Update the receipt link for an order that already has a Lexware invoice
 * This can be used to fetch the receipt link for orders where it wasn't available during invoice creation
 */
function updateOrderReceiptLink($orderId) {
    $db = getDB();

    $order = $db->fetch("SELECT lexware_invoice_id, receipt_link FROM orders WHERE id = ?", [$orderId]);

    if (!$order || empty($order['lexware_invoice_id'])) {
        return ['success' => false, 'error' => 'No Lexware invoice ID found for this order'];
    }

    // If receipt link already exists, return it
    if (!empty($order['receipt_link'])) {
        return ['success' => true, 'receipt_link' => $order['receipt_link'], 'cached' => true];
    }

    // Fetch from Lexware, use local API endpoint as fallback
    require_once __DIR__ . '/LexwareService.php';
    $lexwareService = new LexwareService();

    // Default to local API endpoint
    $receiptLink = '/api/lexware-invoice-pdf.php?id=' . urlencode($order['lexware_invoice_id']);

    try {
        $docLinkResult = $lexwareService->getInvoiceDocumentLink($order['lexware_invoice_id']);

        if ($docLinkResult['success'] && !empty($docLinkResult['documentLink'])) {
            $receiptLink = $docLinkResult['documentLink'];
            error_log("Lexware receipt link retrieved for order $orderId: " . $receiptLink);
        } else {
            error_log("Lexware receipt link not available, using local API endpoint for order $orderId");
        }
    } catch (Exception $e) {
        error_log("Failed to get Lexware receipt link for order $orderId: " . $e->getMessage() . ", using local API endpoint");
    }

    // Save to database
    $db->execute(
        "UPDATE orders SET receipt_link = ?, updated_at = NOW() WHERE id = ?",
        [$receiptLink, $orderId]
    );

    return ['success' => true, 'receipt_link' => $receiptLink, 'cached' => false];
}

function getCartTotal() {
    $total = 0;
    foreach (getCart() as $item) {
        $total += $item['amount'];
    }
    return $total;
}

// Extended filter functions for dashboard
function getUserInvoicesWithFilters($userId, $status = '', $sortBy = 'created_at', $sortOrder = 'DESC', $search = '') {
    $db = getDB();
    
    $sql = "SELECT i.*, o.project_title, s.name as service_name, c.first_name, c.last_name
            FROM invoices i
            JOIN orders o ON i.order_id = o.id
            LEFT JOIN services s ON o.service_id = s.id
            LEFT JOIN customer_info c ON o.id = c.order_id
            WHERE o.user_id = ?";
    
    $params = [$userId];
    
    if (!empty($status)) {
        $sql .= " AND i.status = ?";
        $params[] = $status;
    }
    
    if (!empty($search)) {
        $sql .= " AND (i.invoice_number LIKE ? OR o.project_title LIKE ? OR s.name LIKE ?)";
        $searchTerm = '%' . $search . '%';
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }
    
    // Validate sort parameters
    $validSortColumns = ['created_at', 'invoice_number', 'amount', 'status'];
    $validSortOrders = ['ASC', 'DESC'];
    
    if (!in_array($sortBy, $validSortColumns)) {
        $sortBy = 'created_at';
    }
    if (!in_array($sortOrder, $validSortOrders)) {
        $sortOrder = 'DESC';
    }
    
    $sql .= " ORDER BY i.$sortBy $sortOrder";
    
    return $db->query($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
}

function getUserOrdersWithFilters($userId, $status = '', $sortBy = 'created_at', $sortOrder = 'DESC', $search = '') {
    $db = getDB();
    
    $sql = "SELECT o.*, s.name as service_name, s.category as service_category,
                   c.first_name, c.last_name, c.email
            FROM orders o 
            LEFT JOIN services s ON o.service_id = s.id
            LEFT JOIN customer_info c ON o.id = c.order_id
            WHERE o.user_id = ?";
    
    $params = [$userId];
    
    if (!empty($status)) {
        $sql .= " AND o.status = ?";
        $params[] = $status;
    }
    
    if (!empty($search)) {
        $sql .= " AND (o.order_id LIKE ? OR o.project_title LIKE ? OR s.name LIKE ?)";
        $searchTerm = '%' . $search . '%';
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }
    
    // Validate sort parameters
    $validSortColumns = ['created_at', 'order_id', 'project_title', 'total_amount', 'status'];
    $validSortOrders = ['ASC', 'DESC'];
    
    if (!in_array($sortBy, $validSortColumns)) {
        $sortBy = 'created_at';
    }
    if (!in_array($sortOrder, $validSortOrders)) {
        $sortOrder = 'DESC';
    }
    
    $sql .= " ORDER BY o.$sortBy $sortOrder";
    
    return $db->query($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
}

// Additional helper functions for dashboard

// Mollie service functions
function getMollie() {
    require_once 'includes/mollie.php';
    return new MollieService();
}

// ── BannerService ─────────────────────────────────────────────────────────────
if (!class_exists('BannerService')) {
class BannerService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->ensureTable();
    }

    private function ensureTable(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS `site_banners` (
            `id`          INT AUTO_INCREMENT PRIMARY KEY,
            `type`        ENUM('info','warning','alert','success') NOT NULL DEFAULT 'info',
            `message`     TEXT NOT NULL,
            `is_active`   TINYINT(1) NOT NULL DEFAULT 1,
            `show_on`     ENUM('all','public','dashboard','admin') NOT NULL DEFAULT 'all',
            `dismissible` TINYINT(1) NOT NULL DEFAULT 1,
            `expires_at`  TIMESTAMP NULL,
            `created_by`  VARCHAR(255) NULL,
            `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_is_active` (`is_active`),
            INDEX `idx_show_on`   (`show_on`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function getActive(string $context): array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, type, message, dismissible
            FROM site_banners
            WHERE is_active = 1
              AND (show_on = 'all' OR show_on = ?)
              AND (expires_at IS NULL OR expires_at > NOW())
            ORDER BY created_at DESC
        ");
        $stmt->execute([$context]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getAll(): array
    {
        return $this->pdo->query("
            SELECT * FROM site_banners ORDER BY created_at DESC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create(array $data, string $createdBy): array
    {
        if (empty($data['message'])) {
            return ['success' => false, 'error' => 'Nachricht darf nicht leer sein'];
        }
        $type        = in_array($data['type'] ?? '', ['info','warning','alert','success']) ? $data['type'] : 'info';
        $showOn      = in_array($data['show_on'] ?? '', ['all','public','dashboard','admin']) ? $data['show_on'] : 'all';
        $dismissible = isset($data['dismissible']) ? (int)(bool)$data['dismissible'] : 1;
        $isActive    = isset($data['is_active'])   ? (int)(bool)$data['is_active']   : 1;
        $expiresAt   = !empty($data['expires_at'])  ? $data['expires_at'] : null;
        $stmt = $this->pdo->prepare("
            INSERT INTO site_banners (type, message, is_active, show_on, dismissible, expires_at, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$type, trim($data['message']), $isActive, $showOn, $dismissible, $expiresAt, $createdBy]);
        return ['success' => true, 'id' => (int)$this->pdo->lastInsertId()];
    }

    public function update(int $id, array $data): array
    {
        $allowed = ['type','message','is_active','show_on','dismissible','expires_at'];
        $sets = []; $params = [];
        foreach ($allowed as $field) {
            if (!array_key_exists($field, $data)) continue;
            if ($field === 'type'    && !in_array($data[$field], ['info','warning','alert','success'])) continue;
            if ($field === 'show_on' && !in_array($data[$field], ['all','public','dashboard','admin'])) continue;
            $sets[]   = "`$field` = ?";
            $params[] = in_array($field, ['is_active','dismissible']) ? (int)(bool)$data[$field] : ($data[$field] ?: null);
        }
        if (empty($sets)) return ['success' => false, 'error' => 'Keine Felder zum Aktualisieren'];
        $params[] = $id;
        $this->pdo->prepare("UPDATE site_banners SET " . implode(', ', $sets) . " WHERE id = ?")->execute($params);
        return ['success' => true];
    }

    public function toggle(int $id): array
    {
        $this->pdo->prepare("UPDATE site_banners SET is_active = NOT is_active WHERE id = ?")->execute([$id]);
        return ['success' => true];
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare("DELETE FROM site_banners WHERE id = ?")->execute([$id]);
    }

    public function getById(int $id): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM site_banners WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
}
?>
<?php
require_once __DIR__ . '/haben.php';
require_once __DIR__ . '/customer-type.php';
require_once __DIR__ . '/csrf.php';

// Authentication functions
function isLoggedIn() {
    if (empty($_SESSION['user_id'])) return false;
    return authSessionValid();
}

/** Kennung des Passwort-Hashes in der Sitzung: ändert sich das Passwort, passt sie nicht mehr */
function authFingerprint(string $hashedPassword): string
{
    return substr(hash('sha256', 'session|' . $hashedPassword), 0, 32);
}

/**
 * Prüft einmal pro Anfrage, ob die Sitzung noch gilt: Konto vorhanden und Passwort seit der Anmeldung nicht geändert
 * (sonst abmelden). Die Rolle kommt bei jeder Anfrage frisch aus der Datenbank, eine Herabstufung wirkt sofort.
 * Sitzungen von vor dieser Prüfung (ohne auth_fp) übernehmen die Kennung einmal, statt alle abzumelden.
 * $refresh: erneut prüfen statt des Ergebnisses dieser Anfrage (Tests).
 */
function authSessionValid(bool $refresh = false): bool
{
    static $checked = [];
    $uid = (string) $_SESSION['user_id'];
    if (!$refresh && isset($checked[$uid])) return $checked[$uid];
    try {
        $row = getDB()->fetch("SELECT hashed_password, role FROM users WHERE id = ?", [$uid]);
    } catch (\Throwable $e) {
        error_log('Sitzungsprüfung: ' . $e->getMessage());
        return $checked[$uid] = true; // Datenbank weg: nicht alle abmelden, die Seite scheitert ohnehin
    }
    $fp = $row ? authFingerprint((string) $row['hashed_password']) : '';
    if (!$row || (isset($_SESSION['auth_fp']) && !hash_equals((string) $_SESSION['auth_fp'], $fp))) {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
        return $checked[$uid] = false;
    }
    $_SESSION['auth_fp'] = $fp;
    $_SESSION['user_role'] = $row['role'] ?? 'user';
    return $checked[$uid] = true;
}

/** Angemeldete Sitzung für ein Konto einrichten (nach Passwort bzw. 2FA) */
function authSessionStart(array $user): void
{
    if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
    unset($_SESSION['csrf_token']); // neues CSRF-Token für die angemeldete Sitzung
    $_SESSION['user_id']    = $user['id'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_role']  = $user['role'] ?? 'user';
    $_SESSION['user_name']  = trim($user['first_name'] . ' ' . $user['last_name']);
    $_SESSION['auth_fp']    = authFingerprint((string) $user['hashed_password']);
    claimGuestOrders($user['id'], $user['email']);
    securityLog('logLogin', $user['id'], true);
}

/**
 * Nach einem Passwortwechsel im Profil: diese Sitzung bleibt angemeldet, alle anderen gelten beim nächsten
 * Aufruf nicht mehr (auth_fp passt nicht).
 */
function authSessionAfterPasswordChange(string $userId, string $newHash): void
{
    if ((string) ($_SESSION['user_id'] ?? '') === $userId) {
        $_SESSION['auth_fp'] = authFingerprint($newHash);
        if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
    }
    securityLog('log', $userId, 'sessions_revoked', []);
}

/**
 * Wert als JS-Literal in einem HTML-Attribut, z. B. onclick='f(<?= jsAttr($row) ?>)' oder onclick="f(<?= jsAttr($x) ?>)".
 * Die JSON_HEX-Flags kodieren ' " < > &, danach bleibt für htmlspecialchars nichts zu tun: kein Wert kann Attribut oder
 * String verlassen. Nutzerdaten (Ticket-Betreff, Botname, Namen) nie mit bloßem json_encode in ein Attribut setzen.
 */
function jsAttr($value): string
{
    $json = json_encode($value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    return htmlspecialchars($json === false ? 'null' : $json, ENT_QUOTES, 'UTF-8');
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

/**
 * Erster Anmeldeschritt: E-Mail und Passwort. Mit aktiver 2FA folgt completeTwoFactorLogin.
 * Fehlversuche zählen je Adresse und je IP in der Datenbank (includes/auth-throttle.php).
 *
 * @return true|false|'require_2fa'|'email_not_verified'|'too_many_attempts'
 */
function login($email, $password) {
    require_once __DIR__ . '/auth-throttle.php';
    $db = getDB();
    $email = trim((string) $email);
    $ip = authThrottleIp();

    if (authThrottleExceeded('login_email', $email) || authThrottleExceeded('login_ip', $ip)) {
        return 'too_many_attempts';
    }

    $user = $db->fetch("SELECT * FROM users WHERE email = ?", [$email]);
    // Unbekannte Adresse: trotzdem einmal password_verify, damit die Antwortzeit kein Konto verrät
    $ok = password_verify((string) $password, $user['hashed_password'] ?? '$2y$10$LHW4/T60fhp.H3r0G4vFy.NPiGRF0MWAkxwK9lR1UlE4QXqftaJD2');
    if (!$user || !$ok) {
        authThrottleHit('login_email', $email);
        authThrottleHit('login_ip', $ip);
        if ($user) {
            securityLog('logLogin', $user['id'], false);
        }
        return false;
    }
    authThrottleClear('login_email', $email);

    if (!$user['email_verified']) {
        return 'email_not_verified';
    }

    $twoFactor = $db->fetch("SELECT * FROM two_factor_auth WHERE user_id = ? AND is_enabled = 1", [$user['id']]);
    if ($twoFactor) {
        // Zweiter Schritt über completeTwoFactorLogin; das Passwort wird nicht zwischengespeichert
        $_SESSION['temp_user_id'] = $user['id'];
        $_SESSION['temp_user_email'] = $user['email'];
        $_SESSION['temp_user_role'] = $user['role'] ?? 'user';
        $_SESSION['temp_user_name'] = trim($user['first_name'] . ' ' . $user['last_name']);
        $_SESSION['temp_2fa_started'] = time();
        $_SESSION['temp_2fa_attempts'] = 0;
        return 'require_2fa';
    }

    authSessionStart($user);
    return true;
}

/**
 * Eintrag ins Sicherheitsprotokoll (Methode von SecurityLogger, z. B. 'logLogin').
 * Ein Fehler beim Schreiben darf die eigentliche Aktion nie verhindern.
 */
function securityLog(string $method, ...$args): void {
    try {
        require_once __DIR__ . '/SecurityLogger.php';
        (new SecurityLogger(getDB()->getPDO()))->$method(...$args);
    } catch (\Throwable $e) {
        error_log('Sicherheitsprotokoll: ' . $e->getMessage());
    }
}

/**
 * Zweiter Login-Schritt (2FA). Das Passwort wurde im ersten Schritt geprüft;
 * hier wird nur noch die in der Session gemerkte Benutzer-ID verwendet –
 * das Passwort wird weder im HTML noch in der Session zwischengespeichert.
 *
 * @return true|'invalid_2fa'|'expired'|'too_many_attempts'
 */
function completeTwoFactorLogin($twoFactorCode) {
    $userId  = $_SESSION['temp_user_id'] ?? null;
    $started = (int) ($_SESSION['temp_2fa_started'] ?? 0);

    $clear = function () {
        unset($_SESSION['temp_user_id'], $_SESSION['temp_user_email'], $_SESSION['temp_user_role'],
              $_SESSION['temp_user_name'], $_SESSION['temp_2fa_started'], $_SESSION['temp_2fa_attempts']);
    };

    // Ohne gültigen ersten Schritt oder nach 10 Minuten: neu anmelden
    if (!$userId || $started < time() - 600) {
        $clear();
        return 'expired';
    }

    // Brute-Force-Schutz: höchstens 5 Versuche pro Anmeldung und 10 je Konto in 15 Minuten über alle Sitzungen
    // (sonst setzte ein neuer erster Schritt den Zähler zurück)
    require_once __DIR__ . '/auth-throttle.php';
    $_SESSION['temp_2fa_attempts'] = (int) ($_SESSION['temp_2fa_attempts'] ?? 0) + 1;
    if ($_SESSION['temp_2fa_attempts'] > 5 || authThrottleExceeded('2fa_user', (string) $userId)) {
        $clear();
        return 'too_many_attempts';
    }

    $db = getDB();
    $user = $db->fetch("SELECT * FROM users WHERE id = ?", [$userId]);
    $twoFactor = $user ? $db->fetch("SELECT * FROM two_factor_auth WHERE user_id = ? AND is_enabled = 1", [$userId]) : null;
    if (!$user || !$twoFactor) {
        $clear();
        return 'expired';
    }

    require_once __DIR__ . '/TwoFactorAuth.php';
    $twoFactorAuth = new TwoFactorAuth($db->getConnection());
    $code = trim((string) $twoFactorCode);

    if ($twoFactorAuth->verifyCode(secretOpen($twoFactor['secret'] ?? ''), $code) ||
        $twoFactorAuth->verifyBackupCode($user['id'], $code)) {
        $clear();
        authThrottleClear('2fa_user', (string) $userId);
        authSessionStart($user);
        return true;
    }

    authThrottleHit('2fa_user', (string) $userId);
    securityLog('logLogin', $user['id'], false);
    return 'invalid_2fa';
}

/** Mindestlänge für Passwörter: Registrierung, Profil und „Passwort vergessen“ */
const PASSWORD_MIN_LENGTH = 10;

/**
 * Firma zur Rechnungsanschrift (user_billing_addresses.company). Die Spalte legt sich beim ersten Mal selbst an,
 * wie orders.quote_items (quoteEnsureItemsColumn). Vor einer Transaktion aufrufen: ALTER TABLE beendet sie.
 */
function billingEnsureCompanyColumn(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $db = getDB();
        $has = $db->fetch("SELECT 1 AS x FROM INFORMATION_SCHEMA.COLUMNS
                           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_billing_addresses' AND COLUMN_NAME = 'company'");
        if (!$has) {
            $db->execute("ALTER TABLE user_billing_addresses ADD COLUMN company VARCHAR(255) NULL AFTER user_id");
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('user_billing_addresses.company fehlt und ließ sich nicht anlegen: ' . $e->getMessage());
        return $ok = false;
    }
}

function register($firstName, $lastName, $email, $password, $addressData = [], ?string $redirect = null) {
    $db = getDB();
    // Kundenart, Firma und USt-IdNr. (customerTypeInput); die Spalten vor der Transaktion anlegen
    $type = $addressData['customer_type'] ?? null;
    $withType = isset(CUSTOMER_TYPES[(string) $type]) && customerTypeEnsureColumns();
    if (($type ?? '') === 'private') {
        $addressData['company'] = '';
        $addressData['vat_id'] = '';
    }
    $withCompany = billingEnsureCompanyColumn() && !empty($addressData['company']);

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
        // Den Stripe-Kunden legt erst die erste Zahlung an (stripeCustomerForUser)

        $db->execute(
            "INSERT INTO users (id, email, hashed_password, first_name, last_name, email_verified, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, FALSE, NOW(), NOW())",
            [$userId, $email, $passwordHash, $firstName, $lastName]
        );
        if ($withType) {
            $db->execute("UPDATE users SET customer_type = ? WHERE id = ?", [$type, $userId]);
        }

        // Save billing address if provided
        if (!empty($addressData)) {
            $withVat = $withType && !empty($addressData['vat_id']);
            $db->execute(
                "INSERT INTO user_billing_addresses (user_id, " . ($withCompany ? 'company, ' : '') . ($withVat ? 'vat_id, ' : '') . "street, zip, city, country, created_at, updated_at)
                 VALUES (?, " . ($withCompany ? '?, ' : '') . ($withVat ? '?, ' : '') . "?, ?, ?, ?, NOW(), NOW())",
                array_merge([$userId], $withCompany ? [$addressData['company']] : [], $withVat ? [$addressData['vat_id']] : [],
                            [$addressData['street'] ?? '', $addressData['zip'] ?? '', $addressData['city'] ?? '', $addressData['country'] ?? 'DE'])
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
            $emailService->sendVerificationEmail($userId, $email, $userName, $verificationToken, loginRedirectPath($redirect));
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

    // Kontakt in der Buchhaltung (Haben) aktualisieren, falls es ihn schon gibt
    try {
        syncUserToHaben($userId);
    } catch (Throwable $e) {
        error_log("Haben sync failed for user " . $userId . ": " . $e->getMessage());
    }

    return true;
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

    // Nicht eingerichtet → Prüfung überspringen (Entwicklung). Im Log sichtbar, damit es live nicht unbemerkt fehlt.
    if (empty($secret)) {
        error_log('[Turnstile] TURNSTILE_SECRET_KEY fehlt in der .env – CAPTCHA-Prüfung übersprungen.');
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
    return formatPageTitle($page);
}

/**
 * Seitentitel nach einem Muster: „Seite – Bereich – Dohmeyer Systems“.
 * Seiten geben ihren Titel mit Bindestrich oder Halbgeviertstrich, mit oder ohne
 * Firmennamen an; hier wird das vereinheitlicht und für <title> maskiert.
 */
function formatPageTitle(?string $title): string
{
    $title = trim((string) $title);
    if (str_starts_with($title, SITE_NAME)) {
        $full = $title;
    } else {
        $title = preg_replace('/\s*[-–|]\s*' . preg_quote(SITE_NAME, '/') . '\s*$/u', '', $title);
        $title = preg_replace('/\s+[-|]\s+/u', ' – ', $title);
        $full = $title === '' ? SITE_NAME : $title . ' – ' . SITE_NAME;
    }
    return htmlspecialchars($full, ENT_QUOTES, 'UTF-8', false);
}

// Service functions
/**
 * Services für Katalog und Bestellung: nur aktive, in der Reihenfolge des Katalogs (includes/service-catalog.php).
 * Ohne die Spalten aus scripts/run-services-migration.php alle wie bisher nach Name.
 */
function getServices(bool $includeInactive = false) {
    require_once __DIR__ . '/service-catalog.php';
    $db = getDB();
    try {
        return $db->fetchAll("SELECT * FROM services" . ($includeInactive ? '' : ' WHERE is_active = 1') . " ORDER BY sort_order, name");
    } catch (Exception $e) {
        return $db->fetchAll("SELECT * FROM services ORDER BY name");
    }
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

/**
 * Budgetrahmen einer Projektanfrage: gespeichert wird die Obergrenze in orders.total_amount (0 = noch offen), angezeigt
 * die Spanne. Der Preis selbst steht erst im Angebot.
 */
/**
 * Hinweis zur Umsatzsteuer, passend zu HABEN_TAX_RATE und HABEN_PRICE_MODE (eine Quelle für alle Preise der Website).
 * Kleinunternehmer (§ 19 UStG) dürfen keine Umsatzsteuer ausweisen; „zzgl. MwSt.“ wäre dann falsch.
 * $short: für Preiszeilen („ohne USt. (§ 19 UStG)“), sonst ein ganzer Satz.
 */
/**
 * Zusage zu einer offenen Projektanfrage, bezogen auf ihren Eingang: erst die Antwort (24 Stunden),
 * danach das schriftliche Angebot (3 Werktage). Keine Zusage, die schon verstrichen ist.
 */
function quoteRequestPromise(string $createdAt, ?int $now = null): string
{
    $now     = $now ?? time();
    $created = strtotime($createdAt) ?: $now;
    $answer  = $created + 24 * 3600;
    if ($now < $answer) {
        $day = date('Y-m-d', $answer) === date('Y-m-d', $now) ? 'heute' : (date('Y-m-d', $answer) === date('Y-m-d', $now + 86400) ? 'morgen' : 'am ' . date('d.m.', $answer));
        return "Ich antworte bis $day, " . date('H:i', $answer) . ' Uhr. Das Angebot folgt innerhalb von 3 Werktagen.';
    }
    $offer = $created;
    for ($days = 0; $days < 3;) { $offer += 86400; if ((int) date('N', $offer) < 6) $days++; }
    return $now < $offer
        ? 'Ihre Anfrage liegt mir vor. Das Angebot bekommen Sie bis ' . date('d.m.Y', $offer) . '.'
        : 'Ihre Anfrage liegt mir vor, das Angebot ist noch in Arbeit. Ich melde mich in Kürze bei Ihnen.';
}

function priceTaxNote(bool $short = true): string
{
    $rate = defined('HABEN_TAX_RATE') ? (int) HABEN_TAX_RATE : 0;
    $de   = !function_exists('getCurrentLanguage') || getCurrentLanguage() === 'de';
    if ($rate <= 0) {
        if ($short) return $de ? 'ohne USt. (§ 19 UStG)' : 'no VAT (§ 19 UStG)';
        return $de ? 'Alle Preise ohne USt. (§ 19 UStG).' : 'All prices without VAT (§ 19 UStG).';
    }
    $percent = rtrim(rtrim(number_format($rate / 100, 2, ',', '.'), '0'), ',');
    $gross   = defined('HABEN_PRICE_MODE') && HABEN_PRICE_MODE === 'brutto';
    return $de ? ($gross ? 'inkl.' : 'zzgl.') . " $percent % USt." : ($gross ? 'incl.' : 'plus') . " $percent % VAT";
}

const ORDER_BUDGETS = [500 => 'bis 500 €', 1500 => '500 – 1.500 €', 5000 => '1.500 – 5.000 €', 10000 => 'über 5.000 €'];

function orderBudgetLabel($amount): string
{
    $amount = (float) $amount;
    if ($amount <= 0) {
        return getCurrentLanguage() === 'de' ? 'noch offen' : 'not set';
    }
    return ORDER_BUDGETS[(int) $amount] ?? formatPrice($amount);
}

function createQuoteRequest($serviceId, $projectTitle, $projectDescription, $estimatedAmount, $customerInfo) {
    $db = getDB();
    if ($serviceId === null) {
        ordersServiceIdNullable();
    }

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

/**
 * Rechnungsanschrift für ein angenommenes Angebot: aus der Anfrage, sonst aus dem Profil. Die Anfrage verlangt sie nicht
 * (unverbindlich); Haben braucht sie aber für jede Rechnung. null, wenn keine vollständige vorliegt.
 */
function quoteBillingAddress(array $order): ?array
{
    $complete = fn($a) => $a && trim((string) $a['street']) !== '' && trim((string) $a['zip']) !== '' && trim((string) $a['city']) !== '';
    $fromOrder = ['street' => $order['street'] ?? '', 'zip' => $order['zip'] ?? '', 'city' => $order['city'] ?? '', 'country' => $order['country'] ?: 'DE'];
    if ($complete($fromOrder)) {
        return $fromOrder;
    }
    if (!empty($order['user_id'])) {
        $profile = getDB()->fetch("SELECT street, zip, city, country FROM user_billing_addresses WHERE user_id = ?", [$order['user_id']]);
        if ($complete($profile)) {
            return ['street' => $profile['street'], 'zip' => $profile['zip'], 'city' => $profile['city'], 'country' => $profile['country'] ?: 'DE'];
        }
    }
    return null;
}

/**
 * Rücksprung nach dem Profil (?return=): nur zu den Stellen, die eine Anschrift verlangen, damit der Parameter
 * nicht auf fremde Seiten umleiten kann. null, wenn das Ziel nicht passt.
 */
function profileReturnPath($path): ?string
{
    $path = (string) $path;
    return preg_match('~^/(dashboard/orders(\?angebot=\d+)?|service-abo\?service=\d+|dashboard/(webspaces|discord-bots)/order)$~', $path) ? $path : null;
}

/**
 * Ziel nach dem Login aus ?redirect=…: nur ein Pfad auf dieser Website, sonst null (kein offener Redirect).
 */
function loginRedirectPath($path): ?string
{
    $path = (string) $path;
    if (!preg_match('#^/(?!/)[A-Za-z0-9._/?=&%-]*$#', $path)) return null;   // kein //host, kein Backslash
    return preg_match('~^/(login|logout|register)\b~', $path) ? null : $path;
}

/**
 * Wozu die Anmeldung gerade nötig ist, als Nebensatz („um … zu buchen“), oder null ohne bekanntes Ziel.
 * Beim Monatspaket mit Name und Preis, damit niemand sich merken muss, was er buchen wollte.
 */
function loginPurpose(?string $path): ?string
{
    if ($path === null) return null;
    if (preg_match('~^/service-abo\?service=(\d+)~', $path, $m)) {
        require_once __DIR__ . '/service-catalog.php';
        $service = getService((int) $m[1]);
        if ($service && serviceIsMonthly($service)) {
            $p = servicePriceParts($service);
            return sprintf('um „%s“ für %s %s zu buchen', $service['name'], $p['amount'], $p['suffix']);
        }
        return 'um das Monatspaket zu buchen';
    }
    if (preg_match('~^/([a-z-]+)(\?|$)~', $path, $m)) {
        require_once __DIR__ . '/license-subscriptions.php';
        $slug = array_search($m[1], LICENSE_PRODUCT_PATHS, true);
        $product = $slug !== false ? licenseProductBySlug($slug) : null;
        if (licenseProductOrderable($product)) {
            return sprintf('um die Lizenz „%s“ für %s € im Monat zu bestellen', $product['name'], number_format((float) $product['price_monthly'], 2, ',', '.'));
        }
    }
    $map = [
        '~^/(accept-quote|dashboard/orders)~'              => 'um Ihr Angebot anzusehen und anzunehmen',
        '~^/(checkout|payment/invoice|dashboard/invoices)~' => 'um Ihre Rechnung zu bezahlen',
        '~^/dashboard/(webspaces|discord-bots)/order~'     => 'um die Bestellung fortzusetzen',
        '~^/kuendigen~'                                    => 'um Ihren Vertrag direkt aus der Liste zu wählen',
    ];
    foreach ($map as $re => $purpose) {
        if (preg_match($re, $path)) return $purpose;
    }
    return null;
}

/**
 * Ein Satz über dem Login- oder Registrierungsformular, warum es gerade nötig ist und wohin es danach geht.
 */
function loginContextText(?string $path, string $mode = 'login'): ?string
{
    if ($path === null) return null;
    $purpose = loginPurpose($path);
    if ($mode === 'register') {
        return ($purpose ? 'Legen Sie ein Kundenkonto an, ' . $purpose . '. ' : '')
            . 'Nach der Bestätigung Ihrer E-Mail-Adresse geht es ' . ($purpose ? 'direkt dort' : 'dort') . ' weiter'
            . ($purpose ? '.' : ', wo Sie waren.');
    }
    return $purpose ? 'Melden Sie sich an, ' . $purpose . '.' : 'Nach der Anmeldung geht es dort weiter, wo Sie waren.';
}

/**
 * Anfragen, die jemand ohne Anmeldung mit dieser E-Mail-Adresse gestellt hat, dem Konto zuordnen. Läuft nach dem
 * Login; Konten melden sich erst nach bestätigter E-Mail-Adresse an, der Besitz der Adresse ist also geprüft.
 * Gibt die Zahl der zugeordneten Anfragen zurück.
 */
function claimGuestOrders($userId, string $email): int
{
    $email = trim($email);
    if (!$userId || $email === '') return 0;
    try {
        return (int) getDB()->execute(
            "UPDATE orders o JOIN customer_info ci ON ci.order_id = o.id
             SET o.user_id = ?, o.updated_at = NOW()
             WHERE o.user_id IS NULL AND LOWER(ci.email) = LOWER(?)",
            [$userId, $email]
        );
    } catch (Throwable $e) {
        error_log('Gast-Anfragen nicht zugeordnet: ' . $e->getMessage());
        return 0;
    }
}

function acceptQuoteAndCreateInvoice($orderId) {
    $db = getDB();

    $db->beginTransaction();
    try {
        $order = $db->fetch(
            "SELECT o.*, s.name as service_name, s.description as service_description,
                    ci.first_name, ci.last_name, ci.email, ci.company, ci.street, ci.city, ci.zip, ci.country, ci.phone
             FROM orders o
             LEFT JOIN services s ON o.service_id = s.id
             LEFT JOIN customer_info ci ON o.id = ci.order_id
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

        if (!habenConfigured()) {
            throw new Exception('Die Buchhaltung (Haben) ist nicht konfiguriert. Rechnung kann nicht erstellt werden.');
        }

        $address = quoteBillingAddress($order);
        if (!$address) {
            throw new Exception(t('orders.error_address_missing'));
        }

        // Bedingt: Zwei gleichzeitige Annahmen (Doppelklick, zwei Tabs) warten auf die Zeilensperre; nur eine gewinnt
        $claimed = $db->execute(
            "UPDATE orders SET status = 'quote_accepted', quote_accepted_at = NOW(), updated_at = NOW() WHERE id = ? AND status = 'quote_sent'",
            [$orderId]
        );
        if ($claimed !== 1) {
            throw new Exception('Das Angebot wurde bereits angenommen.');
        }

        $habenQuoteId = $order['haben_quote_id'] ?? null;

        // Anschrift in Anfrage und Haben-Kontakt nachtragen: Die Anfrage kam womöglich ohne, die Rechnung braucht sie
        if (trim((string) ($order['street'] ?? '')) === '') {
            $db->execute("UPDATE customer_info SET street = ?, zip = ?, city = ?, country = ? WHERE order_id = ?",
                [$address['street'], $address['zip'], $address['city'], $address['country'], $order['id']]);
            $order = array_merge($order, $address);
        }
        $contactId = $db->fetch("SELECT haben_contact_id FROM users WHERE id = ?", [$order['user_id']])['haben_contact_id'] ?? null;
        if ($contactId) {
            $updated = haben()->updateContact($contactId, [
                'first_name' => $order['first_name'] ?? '', 'last_name' => $order['last_name'] ?? '', 'company' => $order['company'] ?? '',
                'email' => $order['email'] ?? '', 'street' => $address['street'], 'zip' => $address['zip'], 'city' => $address['city'],
                'country' => $address['country'],
            ]);
            if (!$updated['success']) {
                error_log("Haben contact update before invoice failed for order $orderId: " . ($updated['error'] ?? ''));
            }
        }

        if ($habenQuoteId) {
            // Rechnung aus dem Angebot: Haben übernimmt Kunde und Positionen und markiert das Angebot als angenommen
            $result = haben()->createInvoiceFromQuote($habenQuoteId);
        } else {
            // Angebot ohne Beleg in Haben (z. B. aus der Zeit vor der Umstellung): Rechnung aus den Bestelldaten
            $contactId = habenEnsureUserContact($order['user_id'], [
                'first_name' => $order['first_name'] ?? '',
                'last_name'  => $order['last_name'] ?? '',
                'company'    => $order['company'] ?? '',
                'email'      => $order['email'] ?? '',
                'street'     => $order['street'] ?? '',
                'zip'        => $order['zip'] ?? '',
                'city'       => $order['city'] ?? '',
                'country'    => $order['country'] ?? 'DE',
            ]);
            $result = haben()->createInvoice([
                'contact_id'        => $contactId,
                'external_id'       => 'order-' . $orderId,
                'order_reference'   => 'Auftrag ' . $orderId,
                'service_name'      => $order['project_title'] ?? $order['service_name'] ?? 'Dienstleistung',
                'description'       => $order['project_description'] ?? '',
                'amount'            => (float) $order['quoted_amount'],
                'payment_term_days' => 14,
            ]);
        }

        if (!habenHandleInvoiceResult($result, 'Auftrag ' . $orderId) || empty($result['invoice_id'])) {
            throw new Exception('Rechnung konnte nicht erstellt werden: ' . ($result['error'] ?? 'Unbekannter Fehler'));
        }

        $invoiceId     = $result['invoice_id'];
        $invoiceNumber = $result['invoice_number'] ?? null;
        // Ein Entwurf (Kleinunternehmer-Rückfrage) hat noch kein PDF; der Link folgt mit dem Festschreiben
        $receiptLink   = !empty($result['finalized']) ? habenPdfLink('invoice', $invoiceId) : null;

        $db->execute(
            "UPDATE orders SET status = 'payment_pending', total_amount = quoted_amount, haben_invoice_id = ?, haben_invoice_number = ?,
                    receipt_link = ?, updated_at = NOW() WHERE id = ?",
            [$invoiceId, $invoiceNumber, $receiptLink, $orderId]
        );

        $db->commit();

        // Rechnung an den Kunden: über Haben mit Zahlungslink, sonst als Mail der Website. Ein Entwurf (Rückfrage
        // in Haben) geht erst nach dem Festschreiben raus, siehe updateOrderReceiptLink.
        $invoiceMail = ['sent' => false, 'via' => null, 'error' => 'Rechnung ist noch Entwurf'];
        if (!empty($result['finalized'])) {
            try {
                require_once __DIR__ . '/quote-mail.php';
                $invoiceMail = quoteInvoiceSendToCustomer($order, $invoiceId, $invoiceNumber, (float) $order['quoted_amount']);
            } catch (Throwable $mailEx) {
                // Nach dem Commit: ein Fehler beim Versand macht die Annahme nicht rückgängig
                error_log('Invoice mail failed: ' . $mailEx->getMessage());
            }
        }

        // Admin informieren
        try {
            require_once __DIR__ . '/EmailService.php';
            $emailService = new EmailService($db->getPDO());
            $emailService->sendAdminQuoteAcceptedNotification($order, $invoiceNumber ?? $invoiceId);
        } catch (Exception $emailEx) {
            error_log("Failed to send admin email: " . $emailEx->getMessage());
        }
        try {
            require_once __DIR__ . '/DiscordService.php';
            $discordService = new DiscordService();
            if ($discordService->isConfigured()) {
                $discordService->sendQuoteAcceptedNotification($order, $invoiceNumber ?? $invoiceId);
            }
        } catch (Exception $discordEx) {
            error_log("Failed to send Discord notification: " . $discordEx->getMessage());
        }

        return [
            'success'          => true,
            'invoice_number'   => $invoiceNumber ?? 'Rechnung',
            'haben_invoice_id' => $invoiceId,
            'haben_quote_id'   => $habenQuoteId,
            'receipt_link'     => $receiptLink,
            'amount'           => $order['quoted_amount'],
            'needs_review'     => !empty($result['needs_review']),
            'invoice_mailed'   => $invoiceMail['sent'],
            'invoice_mail_via' => $invoiceMail['via'],
        ];
    } catch (Exception $e) {
        $db->rollback();
        error_log('Quote acceptance error: ' . $e->getMessage());
        throw $e;
    }
}

/**
 * Beleg-Link einer Bestellung mit Rechnung in Haben nachtragen, etwa wenn sie beim Anlegen noch Entwurf war
 * (Kleinunternehmer-Rückfrage) und inzwischen in Haben festgeschrieben ist.
 */
function updateOrderReceiptLink($orderId) {
    $db = getDB();

    $order = $db->fetch("SELECT haben_invoice_id, receipt_link FROM orders WHERE id = ?", [$orderId]);

    if (!$order || empty($order['haben_invoice_id'])) {
        return ['success' => false, 'error' => 'Keine Rechnung in Haben zu diesem Auftrag'];
    }

    if (usableReceiptLink($order['receipt_link'] ?? null)) {
        return ['success' => true, 'receipt_link' => $order['receipt_link'], 'cached' => true];
    }

    $invoice = haben()->getInvoice($order['haben_invoice_id']);
    if (!$invoice['success'] || ($invoice['invoice']['status'] ?? '') !== 'final') {
        return ['success' => false, 'error' => 'Die Rechnung ist in Haben noch nicht festgeschrieben'];
    }

    $receiptLink = habenPdfLink('invoice', $order['haben_invoice_id']);
    // Bedingt: Nur der Aufruf, der den Link als erster setzt, verschickt die Rechnung
    $first = $db->execute(
        "UPDATE orders SET receipt_link = ?, haben_invoice_number = ?, updated_at = NOW()
         WHERE id = ? AND (receipt_link IS NULL OR receipt_link = '' OR receipt_link LIKE '/api/lexware-%')",
        [$receiptLink, $invoice['invoice']['number'], $orderId]
    );

    $mail = null;
    if ($first === 1) {
        // Die Rechnung war bei der Annahme des Angebots noch Entwurf und ging deshalb noch nicht an den Kunden
        $full = $db->fetch(
            "SELECT o.*, ci.first_name, ci.last_name, ci.email FROM orders o LEFT JOIN customer_info ci ON o.id = ci.order_id WHERE o.id = ?",
            [$orderId]
        );
        if ($full && !empty($full['email']) && $full['status'] === 'payment_pending') {
            require_once __DIR__ . '/quote-mail.php';
            $mail = quoteInvoiceSendToCustomer($full, $order['haben_invoice_id'], $invoice['invoice']['number'],
                (float) ($full['quoted_amount'] ?: $full['total_amount']));
        }
    }

    return ['success' => true, 'receipt_link' => $receiptLink, 'cached' => false, 'invoice_mail' => $mail];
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
/**
 * Projekt abschließen: Status completed setzen und Abschluss-E-Mail senden (vorher MollieOrderManager, der zusätzlich
 * den Mollie-Auftrag als versendet markierte).
 */
function completeOrderAndNotify(PDO $pdo, $orderId): bool
{
    try {
        $stmt = $pdo->prepare("
            SELECT o.*, u.email, u.first_name, u.last_name, s.name AS service_name
            FROM orders o
            LEFT JOIN users u ON o.user_id = u.id
            LEFT JOIN services s ON o.service_id = s.id
            WHERE o.id = ?");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            throw new Exception('Order not found');
        }
        $pdo->prepare("UPDATE orders SET status = 'completed', completed_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$orderId]);
        require_once __DIR__ . '/EmailService.php';
        $userName = $order['first_name'] ? $order['first_name'] . ' ' . $order['last_name'] : $order['email'];
        (new EmailService($pdo))->sendProjectCompletionEmail($order['user_id'], $order['email'], $userName,
            ['order_id' => $order['id'], 'service_name' => $order['service_name']]);
        return true;
    } catch (Exception $e) {
        error_log('Error completing order: ' . $e->getMessage());
        return false;
    }
}

// Design-Bausteine (Redesign Navy & Gold)
require_once __DIR__ . '/ds-components.php';

/**
 * Anfragen mit „Etwas anderes“ haben keine Leistung: orders.service_id muss NULL erlauben.
 * Ältere Installationen legten die Spalte als NOT NULL an; die Spalte wird dann einmal umgestellt.
 */
function ordersServiceIdNullable(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db = getDB();
        $col = $db->fetch(
            "SELECT COLUMN_TYPE, IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'service_id'"
        );
        if ($col && $col['IS_NULLABLE'] === 'NO' && preg_match('/^[a-z]+(\(\d+\))?( unsigned)?$/i', $col['COLUMN_TYPE'])) {
            $db->execute("ALTER TABLE orders MODIFY service_id {$col['COLUMN_TYPE']} NULL");
        }
    } catch (Exception $e) {
        error_log('orders.service_id NULL: ' . $e->getMessage());
    }
}

/**
 * Welche Produktarten ein Kunde nutzt oder genutzt hat (Anzahl Einträge je Art, alle Status).
 * Der Kundenbereich zeigt in Navigation und Übersicht nur diese Arten.
 */
function customerProductUsage(string $userId): array {
    static $cache = [];
    if (isset($cache[$userId])) return $cache[$userId];
    $db = getDB();
    $usage = [];
    foreach ([
        'webspaces'    => "SELECT COUNT(*) AS c FROM webspace_subscriptions WHERE user_id = ?",
        'discord-bots' => "SELECT COUNT(*) AS c FROM discord_bot_servers WHERE user_id = ?",
        'licenses'     => "SELECT COUNT(*) AS c FROM licenses WHERE user_id = ?",
        'abos'         => "SELECT COUNT(*) AS c FROM service_subscriptions WHERE user_id = ?",
        'domains'      => "SELECT COUNT(*) AS c FROM domain_subscriptions WHERE user_id = ? AND status <> 'withdrawn'",
    ] as $key => $sql) {
        // Eine fehlende Tabelle zählt als „nicht genutzt“, nicht als Fehler
        try { $usage[$key] = (int) ($db->fetch($sql, [$userId])['c'] ?? 0); } catch (Throwable $e) { $usage[$key] = 0; }
    }
    return $cache[$userId] = $usage;
}

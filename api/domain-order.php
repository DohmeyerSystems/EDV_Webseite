<?php
/**
 * Domain Order API Endpoint
 *
 * Creates a domain order and redirects to checkout
 *
 * POST /api/domain-order.php
 * Body: {
 *   domain_name: string,
 *   tld: string,
 *   years: number (default 1),
 *   order_type: 'register' | 'transfer',
 *   auth_code: string (optional, for transfers)
 * }
 */

// Set error handler to always return JSON
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    error_log("Domain Order API Error: $errstr in $errfile:$errline");
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Interner Server-Fehler: ' . $errstr]);
    exit;
});

set_exception_handler(function($e) {
    error_log("Domain Order API Exception: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Fehler: ' . $e->getMessage()]);
    exit;
});

// Include config and start session for authentication
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/SkrimeService.php';
session_start();
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token

header('Content-Type: application/json');

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

// Must be logged in
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Bitte melden Sie sich an']);
    exit;
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Ungültige Anfrage']);
    exit;
}

// Validate required fields
$domainName = trim($input['domain_name'] ?? '');
$tld = trim($input['tld'] ?? '');
$years = intval($input['years'] ?? 1);
$orderType = $input['order_type'] ?? 'register';
$authCode = trim($input['auth_code'] ?? '');

if (empty($domainName)) {
    echo json_encode(['success' => false, 'error' => 'Domain-Name erforderlich']);
    exit;
}

if (empty($tld)) {
    echo json_encode(['success' => false, 'error' => 'TLD erforderlich']);
    exit;
}

// Sanitize inputs
$domainName = strtolower(preg_replace('/[^a-z0-9-]/', '', $domainName));
$tld = strtolower($tld);
if (!str_starts_with($tld, '.')) {
    $tld = '.' . $tld;
}

$fullDomain = $domainName . $tld;
$years = max(1, min(10, $years)); // 1-10 years
$orderType = in_array($orderType, ['register', 'transfer']) ? $orderType : 'register';

// For transfers, auth code is required (but can be added later)
if ($orderType === 'transfer' && empty($authCode)) {
    // Allow empty auth code for now, can be added during checkout
}

$db = getDB();

// Get TLD price from Skrime API only
$price = 0;
$tldInfo = null;

$skrime = new SkrimeService();
if (!$skrime->isConfigured()) {
    echo json_encode(['success' => false, 'error' => 'Domain-Service nicht verfügbar']);
    exit;
}

$priceResult = $skrime->getDomainPrices();
if (!$priceResult['success']) {
    echo json_encode(['success' => false, 'error' => 'Domain-Preise konnten nicht abgerufen werden']);
    exit;
}

// Find the TLD price - check with and without leading dot
$searchTld = ltrim($tld, '.');
foreach ($priceResult['prices'] as $p) {
    $apiTld = $p['tld'] ?? '';
    if ($apiTld === $searchTld || $apiTld === $tld || '.' . $apiTld === $tld) {
        $price = $orderType === 'transfer'
            ? floatval($p['price_transfer'] ?? $p['price_register'])
            : floatval($p['price_register']);
        $tldInfo = [
            'tld' => $tld,
            'price_yearly' => $p['price_register'],
            'price_transfer' => $p['price_transfer'] ?? $p['price_register'],
            'price_renewal' => $p['price_renewal'] ?? $p['price_register']
        ];
        break;
    }
}

if (!$tldInfo || $price <= 0) {
    echo json_encode(['success' => false, 'error' => 'TLD nicht verfügbar oder Preis nicht gefunden']);
    exit;
}

// Calculate total amount (price * years)
$totalAmount = $price * $years;

// Check domain availability one more time for register orders
if ($orderType === 'register') {
    $skrime = new SkrimeService();
    if ($skrime->isConfigured()) {
        $checkResult = $skrime->checkDomainAvailability($fullDomain);
        if ($checkResult['success'] && !$checkResult['available']) {
            echo json_encode([
                'success' => false,
                'error' => 'Die Domain ' . $fullDomain . ' ist nicht mehr verfügbar'
            ]);
            exit;
        }
    }
}

// Create domain order in database - store TLD directly
try {
    // Try with tld column first (new schema)
    try {
        $db->execute("
            INSERT INTO domain_orders (user_id, domain_name, tld, years, total_amount, status, order_type, auth_code, created_at)
            VALUES (?, ?, ?, ?, ?, 'pending', ?, ?, NOW())
        ", [
            $_SESSION['user_id'],
            $domainName,
            $tld,
            $years,
            $totalAmount,
            $orderType,
            $authCode ?: null
        ]);
    } catch (Exception $dbEx) {
        // Fallback: try with tld_id column (old schema)
        // First check if domain_tlds table has this TLD
        $tldRecord = $db->fetch("SELECT id FROM domain_tlds WHERE tld = ?", [$tld]);
        $tldId = $tldRecord ? $tldRecord['id'] : null;

        if (!$tldId) {
            // Create the TLD record
            $db->execute("
                INSERT INTO domain_tlds (tld, name, price_yearly, price_transfer, active, created_at)
                VALUES (?, ?, ?, ?, 1, NOW())
            ", [$tld, ucfirst(ltrim($tld, '.')), $price, $price]);
            $tldId = $db->lastInsertId();
        }

        $db->execute("
            INSERT INTO domain_orders (user_id, domain_name, tld_id, years, total_amount, status, order_type, auth_code, created_at)
            VALUES (?, ?, ?, ?, ?, 'pending', ?, ?, NOW())
        ", [
            $_SESSION['user_id'],
            $domainName,
            $tldId,
            $years,
            $totalAmount,
            $orderType,
            $authCode ?: null
        ]);
    }

    $orderId = $db->lastInsertId();

    // Return success with redirect to checkout
    echo json_encode([
        'success' => true,
        'order_id' => $orderId,
        'domain' => $fullDomain,
        'total_amount' => $totalAmount,
        'redirect' => '/domain-checkout?order=' . $orderId
    ]);

} catch (Exception $e) {
    error_log("Domain order creation error: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Fehler beim Erstellen der Bestellung: ' . $e->getMessage()]);
}
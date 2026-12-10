<?php
/**
 * Admin API: Manually register a domain at Skrime
 *
 * POST /api/admin/domain-register
 * {
 *   "order_id": 123
 * }
 */

// Ensure clean output
ob_start();

// Set JSON header early
header('Content-Type: application/json');

// Set error handler to always return JSON
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    ob_clean();
    error_log("Admin Domain Register API Error: $errstr in $errfile:$errline");
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Interner Server-Fehler: ' . $errstr]);
    exit;
});

set_exception_handler(function($e) {
    ob_clean();
    error_log("Admin Domain Register API Exception: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Fehler: ' . $e->getMessage()]);
    exit;
});

// Shutdown handler for fatal errors
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        ob_clean();
        error_log("Admin Domain Register API Fatal: " . $error['message'] . " in " . $error['file'] . ":" . $error['line']);
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Fataler Server-Fehler: ' . $error['message']]);
    }
});

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/SkrimeService.php';
session_start();
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token

// Clean any output from includes
ob_clean();

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

// Check admin authentication
if (!isLoggedIn() || !isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Keine Berechtigung']);
    exit;
}

// Get request data
$input = json_decode(file_get_contents('php://input'), true);
$orderId = intval($input['order_id'] ?? $_POST['order_id'] ?? 0);

if (!$orderId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Keine Bestellungs-ID angegeben']);
    exit;
}

$db = getDB();

// Get domain order
$domainOrder = $db->fetch("
    SELECT do.*, COALESCE(do.tld, dt.tld) as tld
    FROM domain_orders do
    LEFT JOIN domain_tlds dt ON do.tld_id = dt.id
    WHERE do.id = ?
", [$orderId]);

if (!$domainOrder) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Bestellung nicht gefunden']);
    exit;
}

// Check if already registered
if ($domainOrder['status'] === 'active' && !empty($domainOrder['skrime_order_id'])) {
    echo json_encode([
        'success' => false,
        'error' => 'Domain ist bereits bei Skrime registriert',
        'skrime_order_id' => $domainOrder['skrime_order_id']
    ]);
    exit;
}

$fullDomain = $domainOrder['domain_name'] . $domainOrder['tld'];

// Get contact data
$contactData = json_decode($domainOrder['contact_data'] ?? '{}', true);

if (empty($contactData)) {
    echo json_encode(['success' => false, 'error' => 'Keine Kontaktdaten vorhanden']);
    exit;
}

// Initialize Skrime service
$skrime = new SkrimeService();

if (!$skrime->isConfigured()) {
    echo json_encode(['success' => false, 'error' => 'Skrime API ist nicht konfiguriert']);
    exit;
}

// Update status to processing
$db->execute("UPDATE domain_orders SET status = 'processing', updated_at = NOW() WHERE id = ?", [$orderId]);

// Register domain at Skrime
$authCode = $domainOrder['auth_code'] ?? null;
$result = $skrime->orderDomain($fullDomain, $contactData, $authCode);

error_log("Skrime orderDomain result for {$fullDomain}: " . json_encode($result));

if ($result['success']) {
    // Calculate expiry date
    $expiresAt = $result['expires_at'] ?? date('Y-m-d H:i:s', strtotime('+' . $domainOrder['years'] . ' years'));

    // Update order with Skrime data
    $db->execute("
        UPDATE domain_orders
        SET status = 'active',
            skrime_order_id = ?,
            expires_at = ?,
            error_message = NULL,
            updated_at = NOW()
        WHERE id = ?
    ", [
        $result['order_id'] ?? null,
        $expiresAt,
        $orderId
    ]);

    echo json_encode([
        'success' => true,
        'message' => 'Domain erfolgreich bei Skrime registriert',
        'domain' => $fullDomain,
        'skrime_order_id' => $result['order_id'] ?? null,
        'expires_at' => $expiresAt
    ]);

} else {
    // Update order with error
    $db->execute("
        UPDATE domain_orders
        SET status = 'error',
            error_message = ?,
            updated_at = NOW()
        WHERE id = ?
    ", [$result['error'] ?? 'Domain registration failed', $orderId]);

    echo json_encode([
        'success' => false,
        'error' => $result['error'] ?? 'Domain-Registrierung fehlgeschlagen'
    ]);
}
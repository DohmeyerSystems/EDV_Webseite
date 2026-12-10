<?php
/**
 * Domain Management API
 *
 * Handles DNS records, nameservers, DNSSEC, and auth code operations
 */

ob_start();
header('Content-Type: application/json');

set_error_handler(function($errno, $errstr, $errfile, $errline) {
    ob_clean();
    error_log("Domain Manage API Error: $errstr in $errfile:$errline");
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Das hat nicht geklappt. Bitte versuchen Sie es noch einmal.']);
    exit;
});

set_exception_handler(function($e) {
    ob_clean();
    error_log("Domain Manage API Exception: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Das hat nicht geklappt. Bitte versuchen Sie es noch einmal.']);
    exit;
});

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/SkrimeService.php';
session_start();
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token
ob_clean();

// Check authentication
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Nicht angemeldet']);
    exit;
}

$db = getDB();
$skrime = new SkrimeService();

if (!$skrime->isConfigured()) {
    error_log('Domain Manage API: Skrime ist nicht konfiguriert');
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'Die Domainverwaltung ist gerade nicht erreichbar. Bitte versuchen Sie es später noch einmal.']);
    exit;
}

// Get request data
$input = json_decode(file_get_contents('php://input'), true) ?? [];
// Nur aus dem POST-Body: per GET (Link von einer fremden Seite) prüft csrf_protect() kein Token
$action = $input['action'] ?? $_POST['action'] ?? '';
$orderId = intval($input['order_id'] ?? $_POST['order_id'] ?? 0);

// Verify the user owns this domain order
if ($orderId) {
    $domainOrder = $db->fetch("
        SELECT do.*, COALESCE(do.tld, dt.tld) as tld
        FROM domain_orders do
        LEFT JOIN domain_tlds dt ON do.tld_id = dt.id
        WHERE do.id = ? AND (do.user_id = ? OR ? = 1)
    ", [$orderId, $_SESSION['user_id'], isAdmin() ? 1 : 0]);

    if (!$domainOrder) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Domain nicht gefunden']);
        exit;
    }

    if ($domainOrder['status'] !== 'active') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Domain ist nicht aktiv']);
        exit;
    }

    $fullDomain = $domainOrder['domain_name'] . $domainOrder['tld'];
}

switch ($action) {
    // =========================================================================
    // DNS Records
    // =========================================================================
    case 'get_dns':
        $result = $skrime->getDnsRecords($fullDomain);
        echo json_encode($result);
        break;

    case 'create_dns':
        $type = strtoupper($input['type'] ?? '');
        $name = $input['name'] ?? '';
        $content = $input['content'] ?? '';
        $ttl = intval($input['ttl'] ?? 3600);
        $priority = isset($input['priority']) ? intval($input['priority']) : null;

        if (!$type || $content === '') {
            echo json_encode(['success' => false, 'error' => 'Bitte geben Sie Typ und Inhalt an.']);
            exit;
        }

        $validTypes = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'NS', 'SRV', 'CAA'];
        if (!in_array($type, $validTypes)) {
            echo json_encode(['success' => false, 'error' => 'Diesen Eintragstyp kann ich hier nicht anlegen.']);
            exit;
        }

        $result = $skrime->createDnsRecord($fullDomain, $type, $name, $content, $ttl, $priority);
        echo json_encode($result);
        break;

    case 'update_dns':
        $recordId = $input['record_id'] ?? '';
        $type = strtoupper($input['type'] ?? '');
        $name = $input['name'] ?? '';
        $content = $input['content'] ?? '';
        $ttl = intval($input['ttl'] ?? 3600);
        $priority = isset($input['priority']) ? intval($input['priority']) : null;

        if (!$recordId || !$type || $content === '') {
            echo json_encode(['success' => false, 'error' => 'Record-ID, Typ und Inhalt sind erforderlich']);
            exit;
        }

        $result = $skrime->updateDnsRecord($fullDomain, $recordId, $type, $name, $content, $ttl, $priority);
        echo json_encode($result);
        break;

    case 'delete_dns':
        $recordId = $input['record_id'] ?? '';

        if (!$recordId) {
            echo json_encode(['success' => false, 'error' => 'Record-ID erforderlich']);
            exit;
        }

        $result = $skrime->deleteDnsRecord($fullDomain, $recordId);
        echo json_encode($result);
        break;

    // =========================================================================
    // Nameservers
    // =========================================================================
    case 'get_nameservers':
        $result = $skrime->getNameservers($fullDomain);
        echo json_encode($result);
        break;

    case 'update_nameservers':
        $nameservers = $input['nameservers'] ?? [];

        if (empty($nameservers) || !is_array($nameservers)) {
            echo json_encode(['success' => false, 'error' => 'Mindestens ein Nameserver erforderlich']);
            exit;
        }

        // Validate nameservers
        $validNameservers = [];
        foreach ($nameservers as $ns) {
            $ns = trim($ns);
            if (!empty($ns)) {
                $validNameservers[] = $ns;
            }
        }

        if (count($validNameservers) < 2) {
            echo json_encode(['success' => false, 'error' => 'Bitte geben Sie mindestens zwei Nameserver an.']);
            exit;
        }

        $result = $skrime->updateNameservers($fullDomain, $validNameservers);
        echo json_encode($result);
        break;

    // =========================================================================
    // DNSSEC
    // =========================================================================
    case 'get_dnssec':
        $result = $skrime->getDnssec($fullDomain);
        echo json_encode($result);
        break;

    case 'enable_dnssec':
        $result = $skrime->enableDnssec($fullDomain);
        echo json_encode($result);
        break;

    case 'disable_dnssec':
        $result = $skrime->disableDnssec($fullDomain);
        echo json_encode($result);
        break;

    // =========================================================================
    // Auth Code
    // =========================================================================
    case 'get_authcode':
        $result = $skrime->getAuthCode($fullDomain);
        echo json_encode($result);
        break;

    // =========================================================================
    // Domain Info
    // =========================================================================
    case 'get_info':
        $result = $skrime->getDomainInfo($fullDomain);
        echo json_encode($result);
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Unbekannte Aktion']);
        break;
}
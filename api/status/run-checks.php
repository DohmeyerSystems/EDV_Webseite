<?php
/**
 * API Endpoint to manually trigger health checks
 * Can be called from admin dashboard or via cron job
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/StatusService.php';

header('Content-Type: application/json');

// Check if this is an admin request or a cron request
$isAdmin = false;
$isCron = false;

// Check for cron secret token
$cronToken = $_SERVER['HTTP_X_CRON_TOKEN'] ?? $_GET['cron_token'] ?? '';
$expectedToken = getenv('STATUS_CRON_TOKEN') ?: ')@ZC{_Fj{dX96}BGU#}.RMA=Dhtn}(6~';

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
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

try {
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

    echo json_encode([
        'success' => true,
        'timestamp' => date('c'),
        'summary' => $summary,
        'results' => $results
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
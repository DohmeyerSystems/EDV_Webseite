<?php
/**
 * Status Health Checks - Runs every 5 minutes
 * Performs health checks on all configured services and updates status
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/StatusService.php';

// Allow CLI or authenticated HTTP requests
$isCliRequest = php_sapi_name() === 'cli';
$cronSecret = getenv('CRON_SECRET') ?: ($_ENV['CRON_SECRET'] ?? (defined('CRON_SECRET') ? CRON_SECRET : ''));
$providedSecret = $_GET['secret'] ?? $_SERVER['HTTP_X_CRON_SECRET'] ?? '';

if (!$isCliRequest) {
    // Verify secret token for HTTP requests
    if (empty($cronSecret) || empty($providedSecret) || !hash_equals($cronSecret, $providedSecret)) {
        http_response_code(403);
        die('Unauthorized');
    }
    // Set content type for HTTP response
    header('Content-Type: text/plain; charset=utf-8');
}

echo "[" . date('Y-m-d H:i:s') . "] Status Health Checks started\n";

try {
    $statusService = new StatusService();

    // Run all health checks
    $results = $statusService->runAllHealthChecks();

    $summary = [
        'total' => count($results),
        'operational' => 0,
        'degraded' => 0,
        'partial_outage' => 0,
        'major_outage' => 0
    ];

    echo "\nHealth Check Results:\n";
    echo str_repeat("-", 60) . "\n";

    foreach ($results as $result) {
        if ($result && isset($result['status'])) {
            $summary[$result['status']] = ($summary[$result['status']] ?? 0) + 1;

            $statusIcon = match($result['status']) {
                'operational' => '[OK]',
                'degraded' => '[WARN]',
                'partial_outage' => '[PARTIAL]',
                'major_outage' => '[DOWN]',
                default => '[?]'
            };

            $serviceName = $result['name'] ?? 'Unknown Service';
            $responseTime = isset($result['response_time']) ? round($result['response_time'], 2) . 'ms' : 'N/A';

            echo sprintf("  %-10s %-30s %s\n", $statusIcon, $serviceName, $responseTime);
        }
    }

    echo str_repeat("-", 60) . "\n";
    echo "\nSummary:\n";
    echo "  Total Services: {$summary['total']}\n";
    echo "  Operational:    {$summary['operational']}\n";
    echo "  Degraded:       {$summary['degraded']}\n";
    echo "  Partial Outage: {$summary['partial_outage']}\n";
    echo "  Major Outage:   {$summary['major_outage']}\n";

    // Log any issues
    $issueCount = $summary['degraded'] + $summary['partial_outage'] + $summary['major_outage'];
    if ($issueCount > 0) {
        echo "\nWARNING: {$issueCount} service(s) have issues!\n";
        error_log("Status health check: {$issueCount} services with issues - Degraded: {$summary['degraded']}, Partial: {$summary['partial_outage']}, Major: {$summary['major_outage']}");
    }

    echo "\n[" . date('Y-m-d H:i:s') . "] Status Health Checks completed\n";

} catch (Exception $e) {
    echo "FATAL ERROR: " . $e->getMessage() . "\n";
    error_log("Status health checks cron error: " . $e->getMessage());
    exit(1);
}
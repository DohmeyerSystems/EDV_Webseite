<?php
/**
 * API Endpoint for Domain Price List
 * Uses Skrime API: GET /domain/pricelist
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/SkrimeService.php';

header('Content-Type: application/json');

// Only allow GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

// Optional: Filter by specific TLDs
$tldFilter = $_GET['tlds'] ?? '';
$tldsArray = $tldFilter ? array_map('trim', explode(',', $tldFilter)) : [];

$skrime = new SkrimeService();

if (!$skrime->isConfigured()) {
    // Fallback: Return default prices if API is not configured
    error_log("Skrime API not configured, returning fallback prices");

    $fallbackPrices = [
        ['tld' => '.de', 'name' => 'Deutschland', 'price_register' => 9.99, 'price_transfer' => 9.99, 'price_renewal' => 9.99],
        ['tld' => '.com', 'name' => 'Commercial', 'price_register' => 12.99, 'price_transfer' => 12.99, 'price_renewal' => 14.99],
        ['tld' => '.net', 'name' => 'Network', 'price_register' => 14.99, 'price_transfer' => 14.99, 'price_renewal' => 14.99],
        ['tld' => '.eu', 'name' => 'Europa', 'price_register' => 7.99, 'price_transfer' => 7.99, 'price_renewal' => 7.99],
    ];

    if (!empty($tldsArray)) {
        // Normalize filter TLDs
        $normalizedFilter = array_map(function($t) {
            return str_starts_with($t, '.') ? $t : '.' . $t;
        }, $tldsArray);

        $fallbackPrices = array_filter($fallbackPrices, function($p) use ($normalizedFilter) {
            return in_array($p['tld'], $normalizedFilter);
        });
    }

    echo json_encode([
        'success' => true,
        'prices' => array_values($fallbackPrices),
        'fallback' => true
    ]);
    exit;
}

if (!empty($tldsArray)) {
    $result = $skrime->getPricesForTlds($tldsArray);
} else {
    $result = $skrime->getDomainPrices();
}

echo json_encode($result);
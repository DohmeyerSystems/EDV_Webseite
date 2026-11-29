<?php
/**
 * API Endpoint for Domain Availability Check
 * Uses Skrime API: POST /domain/check
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/SkrimeService.php';

header('Content-Type: application/json');

// Allow both GET and POST for flexibility
$domain = $_GET['domain'] ?? $_POST['domain'] ?? '';

if (empty($domain)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Domain parameter required']);
    exit;
}

// Sanitize domain
$domain = strtolower(trim($domain));

// Basic validation - must have at least one dot
if (!str_contains($domain, '.')) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid domain format - must include TLD']);
    exit;
}

$skrime = new SkrimeService();

if (!$skrime->isConfigured()) {
    // Fallback: Return mock data if API is not configured
    error_log("Skrime API not configured, returning mock availability for: " . $domain);

    // For testing: common domains are "taken", others are "available"
    $commonDomains = ['google', 'facebook', 'amazon', 'microsoft', 'apple'];
    $domainParts = explode('.', $domain);
    $name = $domainParts[0] ?? '';
    $available = !in_array($name, $commonDomains);

    echo json_encode([
        'success' => true,
        'domain' => $domain,
        'available' => $available,
        'premium' => false,
        'mock' => true
    ]);
    exit;
}

$result = $skrime->checkDomainAvailability($domain);

echo json_encode($result);
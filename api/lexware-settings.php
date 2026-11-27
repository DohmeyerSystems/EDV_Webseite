<?php
/**
 * API endpoint to check Lexware Office organization settings
 * Access: Only for admin users
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/LexwareService.php';

header('Content-Type: application/json');

$lexwareService = new LexwareService();

if (!$lexwareService->isConfigured()) {
    echo json_encode(['error' => 'LEXWARE_API_KEY ist nicht konfiguriert.']);
    exit;
}

// Get profile/organization settings
$profile = $lexwareService->getProfile();

if ($profile['success']) {
    $response = [
        'success' => true,
        'message' => 'Lexware Office Organisations-Einstellungen',
        'profile' => $profile['data'],
        'tax_analysis' => []
    ];

    // Analyze tax settings
    if (isset($profile['data']['smallBusiness']) && $profile['data']['smallBusiness'] === true) {
        $response['tax_analysis']['kleinunternehmer'] = true;
        $response['tax_analysis']['empfohlener_taxType'] = 'vatfree';
        $response['tax_analysis']['hinweis'] = 'Kleinunternehmer nach §19 UStG - Verwenden Sie taxType "vatfree"';
    } else {
        $response['tax_analysis']['kleinunternehmer'] = false;
        $response['tax_analysis']['hinweis'] = 'Kein Kleinunternehmer - "net" oder "gross" sollten erlaubt sein';
    }

    if (isset($profile['data']['taxType'])) {
        $response['tax_analysis']['organisations_taxType'] = $profile['data']['taxType'];
    }

    echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} else {
    echo json_encode([
        'success' => false,
        'error' => $profile['error'] ?? 'Unbekannter Fehler',
        'details' => $profile['data'] ?? null
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}
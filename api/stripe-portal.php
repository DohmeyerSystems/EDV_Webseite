<?php
/**
 * Stripe-Kundenportal: Zahlungsmethode ändern, Abos und Zahlungsbelege von Stripe einsehen.
 * Die Rechnungen nach UStG bleiben im Kundenportal der Website (aus Haben).
 *
 * Voraussetzung: im Stripe-Dashboard unter Einstellungen → Billing → Kundenportal aktiviert.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token
require_once __DIR__ . '/../includes/payments.php';

if (!isLoggedIn()) {
    header('Location: /login?redirect=' . urlencode('/api/stripe-portal.php'));
    exit;
}

// Rücksprung nur auf bekannte Seiten des Kundenbereichs
$returnPath = ['abos' => '/dashboard/abos', 'bots' => '/dashboard/discord-bots'][$_GET['return'] ?? ''] ?? '/dashboard/invoices';

$customerId = stripeCustomerForUser($_SESSION['user_id']);
$portal = $customerId ? stripe()->createBillingPortalSession([
    'customer'   => $customerId,
    'return_url' => SITE_URL . $returnPath,
    'locale'     => 'de',
]) : ['success' => false, 'error' => 'Kein Stripe-Kunde'];

if (!$portal['success'] || empty($portal['data']['url'])) {
    error_log('[Stripe-Portal] ' . ($portal['error'] ?? 'unbekannt'));
    header('Location: ' . $returnPath . '?portal=error');
    exit;
}
header('Location: ' . $portal['data']['url']);
exit;

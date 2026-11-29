<?php
/**
 * Alte Rücksprung-Adresse aus der Mollie-Zeit; leitet auf die Bestätigungsseite der Bestellung weiter.
 * Stripe springt direkt auf /payment/success?order=…&session_id=… zurück.
 */
$orderId = $_GET['order'] ?? null;
header('Location: ' . ($orderId ? '/payment/success?order=' . urlencode($orderId) : '/'));
exit;

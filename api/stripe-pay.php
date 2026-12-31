<?php
/**
 * Zahlungslink aus einer E-Mail (HostDesk-Freigabe, Umstellung eines Altabos auf Stripe).
 *
 *   /api/stripe-pay.php?t=<Typ>&id=<lokale Abo-ID>&s=<Signatur>
 *
 * Erzeugt beim Klick eine frische Checkout-Sitzung für das Abo und leitet zu Stripe weiter. Die Signatur
 * (stripePaymentLink) verhindert, dass jemand Typ oder ID austauscht; ohne Anmeldung, weil HostDesk-Kunden
 * kein Konto haben müssen.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/subscriptions.php';

$type = (string) ($_GET['t'] ?? '');
$id   = (string) ($_GET['id'] ?? '');
$sig  = (string) ($_GET['s'] ?? '');

function stripePayError(int $status, string $message): void
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><title>Zahlung</title></head>'
        . '<body style="font-family:Arial,sans-serif;max-width:560px;margin:60px auto;padding:0 16px;color:#374151;">'
        . '<h1 style="font-size:20px;">Zahlung nicht möglich</h1><p>' . htmlspecialchars($message) . '</p>'
        . '<p>Bei Fragen: <a href="mailto:' . htmlspecialchars(SITE_EMAIL) . '">' . htmlspecialchars(SITE_EMAIL) . '</a></p></body></html>';
    exit;
}

if (!in_array($type, SUBSCRIPTION_TYPES, true) || !ctype_digit($id) || !stripeVerifyPaymentLink($type, $id, $sig)) {
    stripePayError(400, 'Der Zahlungslink ist ungültig.');
}
if (!stripeConfigured()) {
    stripePayError(503, 'Das Zahlungssystem ist derzeit nicht verfügbar. Bitte versuche es später erneut.');
}

[$table] = subscriptionTables($type);
$row = getDB()->fetch("SELECT status FROM $table WHERE id = ?", [(int) $id]);
if (!$row) {
    stripePayError(404, 'Das Abo wurde nicht gefunden.');
}
if ($row['status'] === 'cancelled') {
    stripePayError(410, 'Dieses Abo ist gekündigt. Bitte bestelle neu oder melde dich bei uns.');
}
// Domains erst nach der Freigabe im Admin bezahlen (includes/domains.php)
if ($type === 'domain' && $row['status'] !== 'approved') {
    stripePayError(409, 'Diese Domain-Bestellung ist nicht zur Zahlung freigegeben.');
}

$checkout = subscriptionStartCheckout($type, (int) $id);
if (!$checkout['success']) {
    stripePayError(409, $checkout['error'] ?? 'Die Zahlung konnte nicht gestartet werden.');
}
header('Location: ' . $checkout['url']);
exit;

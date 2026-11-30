<?php
/**
 * Stripe-Webhook (ersetzt alle Mollie-Webhooks).
 *
 * Im Stripe-Dashboard unter Entwickler → Webhooks als Endpunkt eintragen: https://<Website>/api/webhook/stripe.php
 * mit diesen Ereignissen:
 *   checkout.session.completed, checkout.session.async_payment_succeeded, checkout.session.async_payment_failed,
 *   checkout.session.expired, invoice.paid, invoice.payment_failed,
 *   customer.subscription.updated, customer.subscription.deleted
 * Das Signatur-Geheimnis (whsec_…) gehört nach STRIPE_WEBHOOK_SECRET.
 *
 * Jedes Ereignis wird höchstens einmal verarbeitet (Tabelle stripe_events). Scheitert die Verarbeitung, antwortet der
 * Endpunkt mit 500, und Stripe stellt es bis zu drei Tage lang erneut zu.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/payments.php';
require_once __DIR__ . '/../../includes/payment-handlers.php';
require_once __DIR__ . '/../../includes/subscriptions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

$payload = file_get_contents('php://input');
$event   = StripeService::verifyWebhook($payload, $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '',
    defined('STRIPE_WEBHOOK_SECRET') ? STRIPE_WEBHOOK_SECRET : '');
if (!$event) {
    error_log('[Stripe Webhook] Ungültige oder fehlende Signatur');
    http_response_code(400);
    exit('Invalid signature');
}

$db = getDB();

/** Ereignis beanspruchen; false, wenn es schon verarbeitet ist oder gerade verarbeitet wird */
function stripeClaimEvent($db, array $event): bool
{
    try {
        $db->execute("INSERT INTO stripe_events (id, type, livemode, status, received_at) VALUES (?, ?, ?, 'processing', NOW())",
            [$event['id'], $event['type'], !empty($event['livemode']) ? 1 : 0]);
        return true;
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? 0) !== 1062) {
            throw $e;
        }
    }
    $existing = $db->fetch("SELECT status, received_at FROM stripe_events WHERE id = ?", [$event['id']]);
    // Ein fehlgeschlagenes oder hängengebliebenes Ereignis (> 10 Minuten) darf Stripe erneut zustellen
    $stale = $existing && $existing['status'] === 'processing' && strtotime($existing['received_at']) < time() - 600;
    if ($existing && ($existing['status'] === 'failed' || $stale)) {
        $db->execute("UPDATE stripe_events SET status = 'processing', attempts = attempts + 1, received_at = NOW() WHERE id = ?", [$event['id']]);
        return true;
    }
    return false;
}

if (!stripeClaimEvent($db, $event)) {
    http_response_code(200);
    exit('Already processed');
}

$object = $event['data']['object'] ?? [];
try {
    $result = match ($event['type']) {
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
        'checkout.session.async_payment_failed' => ($object['mode'] ?? '') === 'subscription'
            ? subscriptionCheckoutCompleted($object)
            : paymentHandleCheckoutSession($object, $event['type']),
        'checkout.session.expired' => ($object['mode'] ?? '') === 'subscription'
            ? subscriptionCheckoutExpired($object)
            : paymentHandleCheckoutSession($object, $event['type']),
        'invoice.paid'           => subscriptionPeriodPaid($object),
        'invoice.payment_failed' => subscriptionPaymentFailed($object),
        'customer.subscription.updated',
        'customer.subscription.deleted' => subscriptionChanged($object, $event['type']),
        default => 'ignoriert: Ereignis nicht abonniert',
    };
    $status = str_starts_with($result, 'ignoriert') ? 'ignored' : 'processed';
    $db->execute("UPDATE stripe_events SET status = ?, result = ?, processed_at = NOW(), error = NULL WHERE id = ?",
        [$status, mb_substr($result, 0, 1000), $event['id']]);
    error_log("[Stripe Webhook] {$event['type']} {$event['id']}: $result");
    http_response_code(200);
    echo 'OK';
} catch (Throwable $e) {
    error_log("[Stripe Webhook] {$event['type']} {$event['id']} fehlgeschlagen: " . $e->getMessage());
    $db->execute("UPDATE stripe_events SET status = 'failed', error = ? WHERE id = ?", [mb_substr($e->getMessage(), 0, 1000), $event['id']]);
    http_response_code(500);
    echo 'Error';
}

<?php
/**
 * Zahlungen über Stripe (ersetzt Mollie): Kunden, Checkout für Einmalzahlungen und Abos (Stripe Billing),
 * signierte Zahlungslinks für E-Mails.
 *
 * Einmalzahlung (Bestellung, Rechnung): Checkout im Modus payment. Bestätigt wird über den Webhook
 * (api/webhook/stripe.php, checkout.session.completed bzw. …async_payment_succeeded bei SEPA).
 *
 * Abo (Discord-Bot, Webspace, HostDesk): Checkout im Modus subscription. Stripe bucht danach monatlich selbst ab;
 * jede bezahlte Periode kommt als invoice.paid. Die Rechnung im Sinne des UStG schreibt Haben, nicht Stripe.
 *
 * Zahlungsarten steuert das Stripe-Dashboard (Einstellungen → Zahlungsmethoden); der Code legt keine fest.
 */
require_once __DIR__ . '/StripeService.php';

/** Der Stripe-Client der Website; $replace setzt einen anderen (Tests mit aufzeichnender Verbindung oder stripe-mock) */
function stripe(?StripeService $replace = null): StripeService
{
    static $service = null;
    if ($replace !== null) {
        $service = $replace;
    }
    if ($service === null) {
        $service = new StripeService();
    }
    return $service;
}

function stripeConfigured(): bool
{
    return stripe()->isConfigured();
}

function stripeCents($euro): int
{
    return (int) round(((float) $euro) * 100);
}

// ── Kunden ────────────────────────────────────────────────────────────────────

/**
 * Stripe-Kunde eines Nutzers: gespeicherte ID prüfen, sonst anlegen und in users.stripe_customer_id merken.
 * Liefert die Kunden-ID oder null.
 */
function stripeCustomerForUser($userId): ?string
{
    if (!stripeConfigured() || !$userId) {
        return null;
    }
    $db   = getDB();
    $user = $db->fetch("SELECT id, email, first_name, last_name, stripe_customer_id FROM users WHERE id = ?", [$userId]);
    if (!$user) {
        return null;
    }
    if (!empty($user['stripe_customer_id'])) {
        $existing = stripe()->retrieveCustomer($user['stripe_customer_id']);
        // Gelöschte Kunden liefert Stripe mit deleted = true; ein Schlüssel aus dem anderen Modus mit resource_missing
        if ($existing['success'] && empty($existing['data']['deleted'])) {
            return $user['stripe_customer_id'];
        }
    }
    $customerId = stripeCreateCustomer($user['email'], trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')),
        ['user_id' => (string) $userId]);
    if ($customerId) {
        $db->execute("UPDATE users SET stripe_customer_id = ? WHERE id = ?", [$customerId, $userId]);
    }
    return $customerId;
}

function stripeCreateCustomer(string $email, string $name, array $metadata = []): ?string
{
    $result = stripe()->createCustomer(array_filter([
        'email'              => $email,
        'name'               => $name !== '' ? $name : null,
        'preferred_locales'  => ['de'],
        'metadata'           => $metadata ?: null,
    ], fn($v) => $v !== null));
    return $result['success'] ? ($result['data']['id'] ?? null) : null;
}

// ── Checkout ──────────────────────────────────────────────────────────────────

/**
 * Checkout für eine Einmalzahlung.
 *
 * $opts: amount (Euro), name (Positionstext), description (optional), metadata (type + Bezug, landet auch an der
 * Zahlung), success_url, cancel_url, customer (Stripe-Kunde) oder customer_email, reference (client_reference_id),
 * idempotency (Schlüssel gegen Doppelklick), statement (Verwendungszweck auf dem Kontoauszug, optional)
 *
 * Antwort: success, url, id, error
 */
function stripeCheckoutPayment(array $opts): array
{
    $metadata = array_map('strval', $opts['metadata'] ?? []);
    $params = [
        'mode'                => 'payment',
        'locale'              => 'de',
        'success_url'         => $opts['success_url'],
        'cancel_url'          => $opts['cancel_url'],
        'client_reference_id' => $opts['reference'] ?? null,
        'metadata'            => $metadata,
        'line_items'          => [[
            'quantity'   => 1,
            'price_data' => [
                'currency'     => 'eur',
                'unit_amount'  => stripeCents($opts['amount']),
                'product_data' => array_filter([
                    'name'        => mb_substr((string) $opts['name'], 0, 250),
                    'description' => !empty($opts['description']) ? mb_substr((string) $opts['description'], 0, 500) : null,
                ]),
            ],
        ]],
        // Beschreibung und Metadaten auch an der Zahlung: Haben liest sie beim Abruf der Stripe-Umsätze
        'payment_intent_data' => [
            'description' => mb_substr((string) ($opts['payment_description'] ?? $opts['name']), 0, 1000),
            'metadata'    => $metadata,
        ],
    ];
    if (!empty($opts['customer'])) {
        $params['customer'] = $opts['customer'];
    } elseif (!empty($opts['customer_email'])) {
        $params['customer_email']    = $opts['customer_email'];
        $params['customer_creation'] = 'always';
    }
    return stripeCheckoutResult(stripe()->createCheckoutSession($params, $opts['idempotency'] ?? null));
}

/**
 * Checkout für ein Abo (Stripe Billing), monatlich oder mit interval 'year' jährlich.
 *
 * $opts: customer (Pflicht), amount (Euro je Periode), interval (month|year, Vorgabe month), name, description, metadata (type + local_id; landet am Abo und
 * damit an jeder Stripe-Rechnung), success_url, cancel_url, trial_end (Unix-Zeit: erste Abbuchung erst dann, etwa
 * für ein Altabo bis zum Ende der schon bezahlten Periode), idempotency
 */
function stripeCheckoutSubscription(array $opts): array
{
    $metadata = array_map('strval', $opts['metadata'] ?? []);
    $subscriptionData = ['metadata' => $metadata, 'description' => mb_substr((string) $opts['name'], 0, 500)];
    // Stripe verlangt für trial_end im Checkout mindestens 48 Stunden Vorlauf
    if (!empty($opts['trial_end']) && $opts['trial_end'] > time() + 2 * 86400) {
        $subscriptionData['trial_end'] = (int) $opts['trial_end'];
    }
    $params = [
        'mode'                => 'subscription',
        'locale'              => 'de',
        'customer'            => $opts['customer'],
        'success_url'         => $opts['success_url'],
        'cancel_url'          => $opts['cancel_url'],
        'client_reference_id' => $opts['reference'] ?? null,
        'metadata'            => $metadata,
        'subscription_data'   => $subscriptionData,
        'line_items'          => [[
            'quantity'   => 1,
            'price_data' => [
                'currency'     => 'eur',
                'unit_amount'  => stripeCents($opts['amount']),
                'recurring'    => ['interval' => ($opts['interval'] ?? 'month') === 'year' ? 'year' : 'month'],
                'product_data' => array_filter([
                    'name'        => mb_substr((string) $opts['name'], 0, 250),
                    'description' => !empty($opts['description']) ? mb_substr((string) $opts['description'], 0, 500) : null,
                ]),
            ],
        ]],
    ];
    return stripeCheckoutResult(stripe()->createCheckoutSession($params, $opts['idempotency'] ?? null));
}

function stripeCheckoutResult(array $result): array
{
    if ($result['success'] && !empty($result['data']['url'])) {
        return ['success' => true, 'url' => $result['data']['url'], 'id' => $result['data']['id'], 'error' => null];
    }
    return ['success' => false, 'url' => null, 'id' => null, 'error' => $result['error'] ?? 'Keine Checkout-URL erhalten'];
}

/** Rücksprung-URL mit Platzhalter, den Stripe durch die ID der Checkout-Sitzung ersetzt */
function stripeReturnUrl(string $path, array $query = []): string
{
    $query = http_build_query($query);
    return SITE_URL . $path . ($query !== '' ? '?' . $query . '&' : '?') . 'session_id={CHECKOUT_SESSION_ID}';
}

// ── Signierte Zahlungslinks (E-Mail) ──────────────────────────────────────────

/*
 * Eine Checkout-Sitzung verfällt nach 24 Stunden. Links in E-Mails zeigen deshalb auf /api/stripe-pay.php, das beim
 * Klick eine frische Sitzung erzeugt. Die Signatur (HMAC) verhindert, dass jemand Typ oder ID austauscht.
 */
function stripeLinkSecret(): string
{
    $secret = defined('PAYMENT_LINK_SECRET') && PAYMENT_LINK_SECRET !== '' ? PAYMENT_LINK_SECRET
        : (defined('STRIPE_SECRET_KEY') ? STRIPE_SECRET_KEY : '');
    return hash('sha256', 'zahlungslink|' . $secret);
}

function stripePaymentLink(string $type, $localId): string
{
    $payload = $type . ':' . $localId;
    $sig     = substr(hash_hmac('sha256', $payload, stripeLinkSecret()), 0, 32);
    return SITE_URL . '/api/stripe-pay.php?' . http_build_query(['t' => $type, 'id' => (string) $localId, 's' => $sig]);
}

function stripeVerifyPaymentLink(string $type, string $localId, string $signature): bool
{
    $expected = substr(hash_hmac('sha256', $type . ':' . $localId, stripeLinkSecret()), 0, 32);
    return $signature !== '' && hash_equals($expected, $signature);
}

// ── Abos im Stripe-Objekt lesen (API-Versionen vor und nach 2025-03 „basil“) ──

/** ID des Abos einer Stripe-Rechnung */
function stripeInvoiceSubscriptionId(array $invoice): ?string
{
    $sub = $invoice['parent']['subscription_details']['subscription'] ?? $invoice['subscription'] ?? null;
    return is_array($sub) ? ($sub['id'] ?? null) : $sub;
}

/** Metadaten des Abos einer Stripe-Rechnung; fehlen sie im Ereignis, holt sie ein Aufruf */
function stripeInvoiceSubscriptionMetadata(array $invoice): array
{
    $metadata = $invoice['parent']['subscription_details']['metadata'] ?? $invoice['subscription_details']['metadata'] ?? null;
    if (is_array($metadata) && !empty($metadata['type'])) {
        return $metadata;
    }
    $subscriptionId = stripeInvoiceSubscriptionId($invoice);
    if (!$subscriptionId) {
        return [];
    }
    $sub = stripe()->retrieveSubscription($subscriptionId);
    return $sub['success'] ? ($sub['data']['metadata'] ?? []) : [];
}

/** Leistungszeitraum einer Stripe-Rechnung (erste Position mit Zeitraum), als JJJJ-MM-TT */
function stripeInvoicePeriod(array $invoice): array
{
    foreach ($invoice['lines']['data'] ?? [] as $line) {
        if (!empty($line['period']['start']) && !empty($line['period']['end'])) {
            return stripePeriodDates((int) $line['period']['start'], (int) $line['period']['end']);
        }
    }
    $start = (int) ($invoice['period_start'] ?? time());
    $end   = (int) ($invoice['period_end'] ?? strtotime('+1 month', $start));
    return stripePeriodDates($start, $end);
}

/**
 * Stripe nennt das Ende einer Periode exklusiv als Zeitpunkt (29.11. 10:00 bis 29.12. 10:00). Leistungszeitraum ist
 * dann 29.11. bis 28.12.; die nächste Periode beginnt am 29.12.
 */
function stripePeriodDates(int $start, int $end): array
{
    $next = date('Y-m-d', $end);
    return ['from' => date('Y-m-d', $start), 'to' => date('Y-m-d', strtotime($next . ' -1 day')), 'next' => $next];
}

/** Periodenende eines Abos (vor 2025-03 am Abo, danach an der Position) */
function stripeSubscriptionPeriodEnd(array $subscription): ?int
{
    $end = $subscription['current_period_end'] ?? $subscription['items']['data'][0]['current_period_end'] ?? null;
    return $end ? (int) $end : null;
}

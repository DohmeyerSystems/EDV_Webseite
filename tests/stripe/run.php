<?php
/**
 * Tests der Stripe-Anbindung.
 *
 *   php tests/stripe/run.php
 *       Ohne Netz: Formular-Kodierung, Webhook-Signatur, Zahlungslinks, Lesen der Stripe-Objekte (alte und neue API-Form).
 *
 *   STRIPE_OPENAPI_SPEC=…/spec3.json STRIPE_MOCK_URL=http://localhost:12111 php tests/stripe/run.php
 *       STRIPE_OPENAPI_SPEC: die Anfragen der Website gegen die OpenAPI-Beschreibung von Stripe (github.com/stripe/openapi,
 *       auch in stripe-mock unter embedded/openapi/spec3.json): jeder Parametername muss dort vorkommen.
 *       STRIPE_MOCK_URL: dieselben Abläufe gegen stripe-mock (github.com/stripe/stripe-mock), der Typen und erlaubte Werte
 *       prüft. Nie gegen das echte Stripe-Konto.
 */
define('SITE_URL', 'https://example.test');
define('PAYMENT_LINK_SECRET', 'test-geheimnis');
require_once __DIR__ . '/../../includes/StripeService.php';
require_once __DIR__ . '/../../includes/payments.php';

$failures = 0;
$passed   = 0;
function check(string $name, bool $condition, string $detail = ''): void
{
    global $failures, $passed;
    if ($condition) { $passed++; echo "  ✓ $name\n"; }
    else { $failures++; echo "  ✗ $name" . ($detail !== '' ? " – $detail" : '') . "\n"; }
}

echo "Formular-Kodierung\n";
$encoded = StripeService::encode([
    'mode' => 'payment', 'skip' => null, 'flag' => true, 'off' => false,
    'line_items' => [['quantity' => 1, 'price_data' => ['unit_amount' => 499, 'product_data' => ['name' => 'Webspace & mehr']]]],
    'metadata' => ['type' => 'order'],
]);
parse_str($encoded, $decoded);
check('verschachtelt in Klammer-Notation, null weggelassen, Wahrheitswerte als Text',
    $decoded === ['mode' => 'payment', 'flag' => 'true', 'off' => 'false',
                  'line_items' => [['quantity' => '1', 'price_data' => ['unit_amount' => '499', 'product_data' => ['name' => 'Webspace & mehr']]]],
                  'metadata' => ['type' => 'order']], $encoded);
check('Sonderzeichen kodiert', str_contains($encoded, 'Webspace%20%26%20mehr'));
check('Euro in Cent', stripeCents(19.99) === 1999 && stripeCents('4.5') === 450);

echo "Webhook-Signatur\n";
$payload = json_encode(['id' => 'evt_1', 'type' => 'invoice.paid', 'data' => ['object' => []]]);
$header  = StripeService::signPayload($payload, 'whsec_test', 1_800_000_000);
check('gültige Signatur ergibt das Ereignis', (StripeService::verifyWebhook($payload, $header, 'whsec_test', 300, 1_800_000_100)['id'] ?? null) === 'evt_1');
check('falsches Geheimnis abgelehnt', StripeService::verifyWebhook($payload, $header, 'whsec_anders', 300, 1_800_000_100) === null);
check('veränderter Inhalt abgelehnt', StripeService::verifyWebhook(str_replace('evt_1', 'evt_2', $payload), $header, 'whsec_test', 300, 1_800_000_100) === null);
check('zu alt (Wiedereinspielen) abgelehnt', StripeService::verifyWebhook($payload, $header, 'whsec_test', 300, 1_800_001_000) === null);
check('mehrere v1-Signaturen (Geheimnis-Wechsel): eine passende genügt',
    StripeService::verifyWebhook($payload, 't=1800000000,v1=' . str_repeat('0', 64) . ',' . substr($header, strpos($header, 'v1=')), 'whsec_test', 300, 1_800_000_000) !== null);
check('ohne Geheimnis nichts angenommen', StripeService::verifyWebhook($payload, $header, '', 300, 1_800_000_100) === null);

echo "Zahlungslinks\n";
$link = stripePaymentLink('hostdesk', 42);
parse_str(parse_url($link, PHP_URL_QUERY), $q);
check('Link zeigt auf /api/stripe-pay.php', str_starts_with($link, 'https://example.test/api/stripe-pay.php?'));
check('Signatur passt', stripeVerifyPaymentLink('hostdesk', '42', $q['s']));
check('andere ID mit derselben Signatur abgelehnt', !stripeVerifyPaymentLink('hostdesk', '43', $q['s']));
check('anderer Typ abgelehnt', !stripeVerifyPaymentLink('webspace', '42', $q['s']));
check('leere Signatur abgelehnt', !stripeVerifyPaymentLink('hostdesk', '42', ''));
check('Rücksprung-URL mit Platzhalter für die Sitzung',
    stripeReturnUrl('/payment/success', ['order' => 'ORD 1']) === 'https://example.test/payment/success?order=ORD+1&session_id={CHECKOUT_SESSION_ID}');

echo "Stripe-Objekte lesen (vor und nach API-Version 2025-03 „basil“)\n";
$old = ['id' => 'in_1', 'subscription' => 'sub_1', 'subscription_details' => ['metadata' => ['type' => 'webspace', 'local_id' => '7']],
        'lines' => ['data' => [['period' => ['start' => strtotime('2026-11-01 00:00:00'), 'end' => strtotime('2026-12-01 00:00:00')]]]]];
$new = ['id' => 'in_2', 'parent' => ['subscription_details' => ['subscription' => 'sub_2', 'metadata' => ['type' => 'hostdesk', 'local_id' => '9']]],
        'lines' => ['data' => [['period' => ['start' => strtotime('2026-11-15 10:00:00'), 'end' => strtotime('2026-12-15 10:00:00')]]]]];
check('Abo-ID alt und neu', stripeInvoiceSubscriptionId($old) === 'sub_1' && stripeInvoiceSubscriptionId($new) === 'sub_2');
check('Abo-Metadaten alt und neu', stripeInvoiceSubscriptionMetadata($old)['local_id'] === '7' && stripeInvoiceSubscriptionMetadata($new)['type'] === 'hostdesk');
$period = stripeInvoicePeriod($old);
check('Leistungszeitraum: Ende exklusiv, nächste Fälligkeit = Periodenende',
    $period === ['from' => '2026-11-01', 'to' => '2026-11-30', 'next' => '2026-12-01'], json_encode($period));
check('Periode mit Uhrzeit (29.11. 10:00 bis 29.12. 10:00): Leistung bis 28.12.',
    stripePeriodDates(strtotime('2026-11-29 10:00:00'), strtotime('2026-12-29 10:00:00')) === ['from' => '2026-11-29', 'to' => '2026-12-28', 'next' => '2026-12-29']);
check('Periodenende am Abo (alt) und an der Position (neu)',
    stripeSubscriptionPeriodEnd(['current_period_end' => 100]) === 100 && stripeSubscriptionPeriodEnd(['items' => ['data' => [['current_period_end' => 200]]]]) === 200);

// ── Echte Anfragen der Website gegen die OpenAPI-Beschreibung von Stripe ─────
/*
 * Die Hilfsfunktionen der Website (stripeCheckoutPayment, stripeCheckoutSubscription, subscriptionChangePrice …) laufen
 * mit einer aufzeichnenden Verbindung; jeder Parameterpfad jeder Anfrage muss in der Beschreibung des Endpunkts
 * vorkommen. Das fängt Tippfehler und falsch verschachtelte Felder, die stripe-mock durchlässt.
 */
require_once __DIR__ . '/../../includes/subscriptions.php';

/** Alle Anfragen, die die Website für typische Abläufe an Stripe schickt */
function websiteStripeRequests(StripeService $service): array
{
    stripe($service);
    $results = [];
    $results['Kunde anlegen'] = stripeCreateCustomer('kunde@example.com', 'Erika Beispiel', ['user_id' => 'USER_1']) !== null;
    $results['Einmalzahlung mit Kunde'] = stripeCheckoutPayment([
        'amount' => 1500, 'name' => 'Shop', 'description' => 'Webentwicklung', 'payment_description' => 'Bestellung ORD-1',
        'metadata' => ['type' => 'order', 'order_id' => 'ORD-1'], 'customer' => 'cus_123',
        'success_url' => stripeReturnUrl('/payment/success', ['order' => 'ORD-1']), 'cancel_url' => SITE_URL . '/checkout',
        'reference' => 'bestellung-ORD-1', 'idempotency' => 'test-' . bin2hex(random_bytes(4)),
    ])['success'];
    $results['Einmalzahlung ohne Konto (nur E-Mail)'] = stripeCheckoutPayment([
        'amount' => 9.99, 'name' => 'Domain beispiel.de', 'metadata' => ['type' => 'domain_order', 'domain_order_id' => 5],
        'customer_email' => 'gast@example.com', 'success_url' => SITE_URL . '/ok', 'cancel_url' => SITE_URL . '/abbruch',
    ])['success'];
    $results['Abo mit Probezeit bis zur Fälligkeit'] = stripeCheckoutSubscription([
        'customer' => 'cus_123', 'amount' => 30, 'name' => 'HostDesk Lizenz', 'description' => 'Panel-Lizenz',
        'metadata' => ['type' => 'hostdesk', 'local_id' => 9], 'success_url' => SITE_URL . '/ok', 'cancel_url' => SITE_URL . '/abbruch',
        'reference' => 'hostdesk-9', 'trial_end' => time() + 5 * 86400,
    ])['success'];
    $results['Planwechsel mit anteiliger Abbuchung'] = subscriptionChangePrice('sub_123', 14.99, 'always_invoice')['success'];
    $results['Planwechsel ab nächster Periode'] = subscriptionChangePrice('sub_123', 4.99, 'none')['success'];
    $results['Kündigung zum Periodenende'] = stripe()->updateSubscription('sub_123', ['cancel_at_period_end' => true])['success'];
    $results['Kündigung zurücknehmen'] = stripe()->updateSubscription('sub_123', ['cancel_at_period_end' => false])['success'];
    $results['Kündigung sofort'] = stripe()->cancelSubscription('sub_123')['success'];
    $results['Kundenportal'] = stripe()->createBillingPortalSession(['customer' => 'cus_123', 'return_url' => SITE_URL . '/dashboard/invoices', 'locale' => 'de'])['success'];
    $results['Sitzung lesen'] = stripe()->retrieveCheckoutSession('cs_test_123')['success'];
    return $results;
}

$specFile = getenv('STRIPE_OPENAPI_SPEC') ?: '';
if ($specFile !== '' && is_file($specFile)) {
    echo "Anfragen der Website gegen die OpenAPI-Beschreibung (" . basename($specFile) . ")\n";
    $spec = json_decode(file_get_contents($specFile), true);
    $recorded = [];
    $recorder = function (string $method, string $url, array $headers, ?string $body) use (&$recorded) {
        $path = parse_url($url, PHP_URL_PATH);
        $recorded[] = [$method, $path, $body];
        // Antwort, mit der die Funktionen weiterarbeiten (subscriptionChangePrice liest erst das Abo)
        $data = ['id' => 'obj_1', 'url' => 'https://checkout.stripe.com/c/test',
                 'items' => ['data' => [['id' => 'si_123', 'price' => ['product' => 'prod_123']]]]];
        return ['status' => 200, 'body' => json_encode($data)];
    };
    websiteStripeRequests(new StripeService('sk_test_123', $recorder));

    $resolve = function (array $schema) use ($spec) {
        while (isset($schema['$ref'])) {
            $schema = $spec['components']['schemas'][substr($schema['$ref'], strlen('#/components/schemas/'))];
        }
        return $schema;
    };
    /** Unbekannte Parameterpfade eines Wertes gegenüber seinem Schema */
    $unknown = function ($value, array $schema, string $path) use (&$unknown, $resolve): array {
        $schema = $resolve($schema);
        foreach (['anyOf', 'oneOf'] as $alt) {
            if (isset($schema[$alt])) {
                $best = null;
                foreach ($schema[$alt] as $option) {
                    $problems = $unknown($value, $option, $path);
                    if ($best === null || count($problems) < count($best)) $best = $problems;
                    if (!$problems) return [];
                }
                return $best ?? [];
            }
        }
        if (!is_array($value)) {
            return [];
        }
        if (($schema['type'] ?? '') === 'array' || array_is_list($value) && isset($schema['items'])) {
            $problems = [];
            foreach ($value as $i => $item) $problems = array_merge($problems, $unknown($item, $schema['items'] ?? [], "{$path}[$i]"));
            return $problems;
        }
        $problems = [];
        foreach ($value as $key => $child) {
            $childPath = $path === '' ? (string) $key : "{$path}[$key]";
            if (isset($schema['properties'][$key])) {
                $problems = array_merge($problems, $unknown($child, $schema['properties'][$key], $childPath));
            } elseif (empty($schema['additionalProperties'])) {
                $problems[] = $childPath;
            }
        }
        return $problems;
    };

    // Gegenprobe des Prüfers selbst: falsche Namen oben und tief verschachtelt werden gefunden
    $checkoutSchema = $spec['paths']['/v1/checkout/sessions']['post']['requestBody']['content']['application/x-www-form-urlencoded']['schema'];
    check('Gegenprobe: falscher Name oben wird gefunden', $unknown(['line_itemz' => [['quantity' => '1']]], $checkoutSchema, '') === ['line_itemz']);
    check('Gegenprobe: falscher Name tief verschachtelt wird gefunden',
        $unknown(['line_items' => [['price_data' => ['unit_amont' => '1', 'currency' => 'eur']]]], $checkoutSchema, '') === ['line_items[0][price_data][unit_amont]']);
    check('Gegenprobe: freie Schlüssel in metadata sind erlaubt', $unknown(['metadata' => ['beliebig' => 'x']], $checkoutSchema, '') === []);

    $seen = [];
    foreach ($recorded as [$method, $path, $body]) {
        $template = preg_replace(['#/v1/(customers|subscriptions|checkout/sessions)/[^/]+$#'], ['/v1/$1/{id}'], $path);
        $template = str_replace(['/customers/{id}', '/subscriptions/{id}', '/checkout/sessions/{id}'],
                                ['/customers/{customer}', '/subscriptions/{subscription_exposed_id}', '/checkout/sessions/{session}'], $template);
        $operation = $spec['paths'][$template][strtolower($method)] ?? null;
        $label = "$method $template";
        if (!$operation) {
            check("$label: Endpunkt in der Beschreibung", false, 'unbekannter Endpunkt');
            continue;
        }
        if ($body === null || $body === '') {
            $seen[$label] = true;
            continue;
        }
        parse_str($body, $params);
        $schema = $operation['requestBody']['content']['application/x-www-form-urlencoded']['schema'] ?? [];
        $problems = $unknown($params, $schema, '');
        $missing = array_diff($resolve($schema)['required'] ?? [], array_keys($params));
        check("$label: alle Parameter bekannt" . ($missing ? '' : ', Pflichtfelder da'), !$problems && !$missing,
            implode(', ', array_merge($problems, array_map(fn($m) => "fehlt: $m", $missing))));
    }
}

// ── stripe-mock ───────────────────────────────────────────────────────────────
$mock = getenv('STRIPE_MOCK_URL') ?: '';
if ($mock !== '') {
    echo "Dieselben Abläufe gegen stripe-mock ($mock)\n";
    foreach (websiteStripeRequests(new StripeService('sk_test_123', null, $mock)) as $label => $ok) {
        check($label, $ok);
    }
    // stripe-mock prüft Typen und erlaubte Werte, aber keine unbekannten Namen; die prüft der Abschnitt davor
    $bad = (new StripeService('sk_test_123', null, $mock))->createCheckoutSession(['mode' => 'zahlung', 'success_url' => SITE_URL]);
    check('Gegenprobe: ein ungültiger Wert wird abgelehnt', !$bad['success'] && $bad['status'] === 400);
}

echo "\n$passed bestanden, $failures fehlgeschlagen\n";
exit($failures === 0 ? 0 : 1);

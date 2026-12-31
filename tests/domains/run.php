<?php
/**
 * Tests der Domain-Anbindung (Skrime im Jahresabo).
 *
 *   php tests/domains/run.php
 *       Ohne Datenbank und ohne Netz: SkrimeService gegen eine Attrappe (Anfragen, Antworten, Fehler), Domainnamen,
 *       Straße/Hausnummer, Telefonnummer, DNS-Prüfung, jährlicher Stripe-Checkout.
 *
 *   DOMAINS_TEST_DB=1 MYSQL_HOST=127.0.0.1 MYSQL_PORT=3399 MYSQL_DATABASE=edv_domains_test MYSQL_USER=… MYSQL_PASSWORD=… php tests/domains/run.php
 *       Zusätzlich gegen eine leere Testdatenbank (Name muss auf _test enden; Tabellen werden angelegt und geleert):
 *       Preise, Bestellung, Freigabe, Ablehnung, Zahlung mit Rechnung in Haben und Registrierung, Fehlschlag und
 *       Wiederholung, Kündigung, Ende des Abos. Skrime, Stripe und Haben sind Attrappen, Mails landen in einer Liste.
 *       Nie gegen eine Datenbank mit echten Daten.
 */

foreach (['MYSQL_HOST', 'MYSQL_PORT', 'MYSQL_DATABASE', 'MYSQL_USER', 'MYSQL_PASSWORD'] as $k) {
    if (getenv($k) !== false) $_ENV[$k] = getenv($k);
}
$withDb = getenv('DOMAINS_TEST_DB') === '1';
if ($withDb && !preg_match('/_test$/', $_ENV['MYSQL_DATABASE'] ?? '')) {
    fwrite(STDERR, "MYSQL_DATABASE muss auf _test enden.\n");
    exit(2);
}
// Keine echten Dienste: leere Schlüssel, Testschlüssel für die Verschlüsselung des Auth-Codes
$_ENV['SKRIME_API_KEY'] = '';
$_ENV['HABEN_API_URL'] = '';
$_ENV['STRIPE_SECRET_KEY'] = '';
$_ENV['DATA_ENCRYPTION_KEY'] = str_repeat('ab', 32);

session_save_path(sys_get_temp_dir());
ini_set('session.use_cookies', '0');
ob_start();
session_start();
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
$_SERVER['HTTP_HOST'] = 'dohmeyer-systems.de';
chdir(__DIR__ . '/../..');
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/subscriptions.php';

$failures = 0;
$passed   = 0;
function check(string $name, bool $condition, string $detail = ''): void
{
    global $failures, $passed;
    if ($condition) { $passed++; echo "  ✓ $name\n"; }
    else { $failures++; echo "  ✗ $name" . ($detail !== '' ? " – $detail" : '') . "\n"; }
}

/** Skrime-Attrappe: Antworten je "METHODE /pfad", Anfragen landen in $GLOBALS['skrimeCalls'] */
function skrimeFake(array $answers): SkrimeService
{
    $GLOBALS['skrimeCalls'] = [];
    return new SkrimeService('sk-test', 'https://skrime.test/api', function ($method, $url, $headers, $body) use (&$answers) {
        $key = $method . ' ' . parse_url($url, PHP_URL_PATH);
        $GLOBALS['skrimeCalls'][] = ['key' => $key, 'headers' => $headers, 'body' => $body === null ? null : json_decode($body, true)];
        $answer = $answers[$key] ?? ['status' => 404, 'body' => '{"state":"error","response":"unbekannt"}'];
        return is_callable($answer) ? $answer(json_decode((string) $body, true)) : $answer;
    });
}
function ok(array $data, string $text = 'ok'): array
{
    return ['status' => 200, 'body' => json_encode(['response' => $text, 'state' => 'success', 'data' => $data])];
}

echo "Domainnamen\n";
check('klein, ohne Leerzeichen', SkrimeService::normalizeDomain(' Beispiel.DE ') === 'beispiel.de');
check('ohne Schema, www und Pfad', SkrimeService::normalizeDomain('https://www.beispiel.de/kontakt') === 'beispiel.de');
check('Unterstrich, Bindestrich am Rand, ohne Endung ungültig',
    SkrimeService::normalizeDomain('mein_shop.de') === '' && SkrimeService::normalizeDomain('-shop.de') === '' && SkrimeService::normalizeDomain('shop') === '');
if (function_exists('idn_to_ascii')) {
    check('Umlaute als Punycode', SkrimeService::normalizeDomain('münchen.de') === 'xn--mnchen-3ya.de');
}
check('längste bekannte Endung', SkrimeService::tldOf('shop.co.uk', ['uk', 'co.uk']) === 'co.uk' && SkrimeService::tldOf('shop.de') === 'de');

echo "SkrimeService gegen die Attrappe\n";
$s = skrimeFake([
    'POST /api/domain/check' => fn($b) => ok(['domain' => $b['domain'], 'available' => $b['domain'] === 'frei.de', 'premium' => false]),
    'GET /api/domain/pricelist' => ok([['tld' => 'de', 'create' => '3.99', 'renew' => '2.99', 'transfer' => '2.99', 'restore' => '30.99', 'offer' => false, 'offerTypes' => []],
                                       ['tld' => 'info', 'create' => '4.99', 'renew' => '30.99', 'transfer' => '30.99', 'restore' => '0', 'offer' => true]]),
    'POST /api/domain/order' => ok(['id' => 'a1b2c3d4-0000-4000-8000-000000004711', 'type' => 'domain', 'state' => 'active', 'price' => '3.99', 'duration' => '12',
                                    'expireAt' => '2027-12-31 10:00:00', 'autoRenew' => false]),
    'GET /api/domain/dns' => ok(['records' => [['name' => '', 'type' => 'a', 'data' => '203.0.113.10']]]),
    'GET /api/domain/authcode' => ok(['authcode' => 'Abc-123']),
]);
$check = $s->check('Frei.de');
check('Verfügbarkeit gelesen', $check['success'] && $check['available'] === true && $check['domain'] === 'frei.de');
check('mit Schlüssel als Bearer', in_array('Authorization: Bearer sk-test', $GLOBALS['skrimeCalls'][0]['headers'], true));
check('ungültiger Name ohne Anfrage', $s->check('a_b.de')['code'] === 'invalid' && count($GLOBALS['skrimeCalls']) === 1);
$prices = $s->pricelist();
check('Preisliste: Euro als Zahl, Angebot erkannt', $prices['prices']['de']['renew'] === 2.99 && $prices['prices']['info']['offer'] === true);
$order = $s->order('neu.de', ['company' => '', 'firstname' => 'Eva', 'lastname' => 'Muster', 'street' => 'Hauptstr.', 'number' => '1',
    'postcode' => '33602', 'city' => 'Bielefeld', 'state' => 'NRW', 'country' => 'DE', 'email' => 'eva@example.test', 'phone' => '+49.5211234']);
$body = end($GLOBALS['skrimeCalls'])['body'];
check('Bestellung: Produkt-ID, Ablauf, Auto-Renew wie in der Doku-Antwort', $order['success'] && $order['order_id'] === 'a1b2c3d4-0000-4000-8000-000000004711'
    && $order['expires_at'] === '2027-12-31 10:00:00' && $order['auto_renew'] === false);
check('Bestellung: Kontakt ohne leere Firma, Standard-Nameserver, AGB bestätigt, kein Auth-Code',
    !isset($body['contact']['company']) && $body['contact']['phone'] === '+49.5211234' && $body['nameserver'] === SkrimeService::DEFAULT_NAMESERVERS
    && $body['tos'] === true && $body['cancellation'] === true && !isset($body['authCode']), json_encode($body));
$s->order('alt.de', ['company' => 'Muster GmbH', 'firstname' => 'Eva'], 'CODE-1');
$body = end($GLOBALS['skrimeCalls'])['body'];
check('Umzug: Firma und Auth-Code', $body['contact']['company'] === 'Muster GmbH' && $body['authCode'] === 'CODE-1');
check('DNS-Einträge gelesen, Typ groß', $s->dnsRecords('neu.de')['records'] === [['name' => '', 'type' => 'A', 'data' => '203.0.113.10']]);
check('GET mit JSON-Körper', end($GLOBALS['skrimeCalls'])['body'] === ['domain' => 'neu.de']);
check('Auth-Code gelesen', $s->authCode('neu.de')['auth_code'] === 'Abc-123');
$n = count($GLOBALS['skrimeCalls']);
check('ein Nameserver abgelehnt, ohne Anfrage', $s->setNameservers('neu.de', ['ns1.example.com'])['code'] === 'invalid' && count($GLOBALS['skrimeCalls']) === $n);

$bad = skrimeFake(['POST /api/domain/order' => ['status' => 401, 'body' => '{"state":"error","response":"Invalid API key"}']]);
$r = $bad->order('neu.de', []);
check('401: Code unauthorized, Text von Skrime', !$r['success'] && $r['code'] === 'unauthorized' && $r['error'] === 'Invalid API key');
$down = new SkrimeService('', 'https://skrime.test/api', fn() => ['error' => 'Connection refused']);
$r = $down->check('frei.de');
check('Netzfehler: eigener Text, kein Fehler von curl', $r['code'] === 'network' && !str_contains($r['error'], 'refused'));
$noKey = new SkrimeService('', 'https://skrime.test/api', function ($m, $u, $headers) { $GLOBALS['h'] = $headers; return ok([]); });
$noKey->check('frei.de');
check('ohne Schlüssel kein Authorization-Kopf', !preg_grep('/^Authorization/', $GLOBALS['h']) && !$noKey->isConfigured());

echo "Inhaberdaten\n";
check('Straße und Nummer', domainSplitStreet('Hauptstr. 12a') === ['Hauptstr.', '12a']);
check('Nummernbereich', domainSplitStreet('Am Markt 3 - 5') === ['Am Markt', '3-5']);
check('Zahl im Straßennamen', domainSplitStreet('Straße des 17. Juni 135') === ['Straße des 17. Juni', '135']);
check('ohne Nummer', domainSplitStreet('Musterweg') === ['Musterweg', '']);
check('Telefon national', domainNormalizePhone('05074 123456', 'DE') === '+49.5074123456');
check('Telefon mit 0049 und (0)', domainNormalizePhone('0049 (0) 5074-123456', 'DE') === '+49.5074123456');
check('Telefon aus Österreich', domainNormalizePhone('+43 1 2345678', 'DE') === '+43.12345678');
check('Telefon ungültig', domainNormalizePhone('abc', 'DE') === '' && domainNormalizePhone('123', 'DE') === '');

echo "DNS-Prüfung\n";
$v = domainValidateDnsRecords([
    ['name' => '@', 'type' => 'A', 'data' => '203.0.113.10'],
    ['name' => 'www', 'type' => 'CNAME', 'data' => 'beispiel.de.'],
    ['name' => '', 'type' => 'MX', 'data' => '10 mail.beispiel.de'],
    ['name' => '', 'type' => 'TXT', 'data' => 'v=spf1 include:_spf.example.com ~all'],
    ['name' => '', 'type' => 'A', 'data' => ''],
]);
check('gültige Einträge, leere Zeile übersprungen, Domain selbst als @ wie in der Skrime-Doku', !$v['errors'] && count($v['records']) === 4
    && $v['records'][0]['name'] === '@' && $v['records'][2]['name'] === '@');
$v = domainValidateDnsRecords([['name' => '@', 'type' => 'ALIAS', 'data' => 'ziel.example.com'], ['name' => '', 'type' => 'NS', 'data' => 'ns1.example.com']]);
check('ALIAS auf @ erlaubt, NS nicht (kennt Skrime nicht)', count($v['records']) === 1 && array_keys($v['errors']) === [2]);
$v = domainValidateDnsRecords([
    ['name' => '', 'type' => 'A', 'data' => '999.1.1.1'],
    ['name' => '', 'type' => 'CNAME', 'data' => 'ziel.example.com'],
    ['name' => '', 'type' => 'MX', 'data' => 'mail.beispiel.de'],
    ['name' => 'a b', 'type' => 'A', 'data' => '203.0.113.1'],
    ['name' => 'x', 'type' => 'PTR', 'data' => 'y'],
    ['name' => 'x', 'type' => 'TXT', 'data' => "zwei\nZeilen"],
]);
check('Fehler je Zeile: IPv4, CNAME auf @, MX ohne Priorität, Name, Typ, Zeilenumbruch', array_keys($v['errors']) === [1, 2, 3, 4, 5, 6] && !$v['records'], json_encode($v['errors']));

echo "Stripe: jährliches Abo\n";
$stripeCalls = [];
stripe(new StripeService('sk_test_123', function ($method, $url, $headers, $body) use (&$stripeCalls) {
    parse_str((string) $body, $params);
    $stripeCalls[] = [$method, parse_url($url, PHP_URL_PATH), $params];
    return ['status' => 200, 'body' => json_encode(['id' => 'obj_1', 'url' => 'https://checkout.stripe.com/c/test'])];
}));
stripeCheckoutSubscription(['customer' => 'cus_1', 'amount' => 9.9, 'interval' => 'year', 'name' => 'Domain x.de', 'metadata' => ['type' => 'domain'],
                            'success_url' => SITE_URL, 'cancel_url' => SITE_URL]);
$item = $stripeCalls[0][2]['line_items'][0]['price_data'] ?? [];
check('interval year, Betrag in Cent', ($item['recurring']['interval'] ?? '') === 'year' && ($item['unit_amount'] ?? '') === '990');
stripeCheckoutSubscription(['customer' => 'cus_1', 'amount' => 5, 'name' => 'x', 'success_url' => SITE_URL, 'cancel_url' => SITE_URL]);
check('ohne interval weiter monatlich', ($stripeCalls[1][2]['line_items'][0]['price_data']['recurring']['interval'] ?? '') === 'month');
check('Abo-Typ domain mit eigenen Tabellen', subscriptionTables('domain') === ['domain_subscriptions', 'domain_subscription_payments']);

if ($withDb) {
    require __DIR__ . '/db.php';
}

echo "\n" . ($failures === 0 ? "Alle $passed Prüfungen bestanden." : "$failures von " . ($passed + $failures) . " Prüfungen fehlgeschlagen.") . "\n";
exit($failures === 0 ? 0 : 1);

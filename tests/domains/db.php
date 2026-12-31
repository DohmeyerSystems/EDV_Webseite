<?php
/**
 * Datenbankteil von tests/domains/run.php (DOMAINS_TEST_DB=1). Nur gegen eine leere Testdatenbank.
 */
$db = getDB();
foreach (['domain_subscription_payments', 'domain_subscriptions', 'domain_tlds', 'users', 'user_billing_addresses', 'security_logs'] as $t) {
    $db->execute("DROP TABLE IF EXISTS `$t`");
}
$db->execute("CREATE TABLE users (id VARCHAR(64) PRIMARY KEY, email VARCHAR(255), hashed_password VARCHAR(255), first_name VARCHAR(100), last_name VARCHAR(100),
              role VARCHAR(32) DEFAULT 'user', customer_type VARCHAR(20) NULL, haben_contact_id VARCHAR(64) NULL, stripe_customer_id VARCHAR(64) NULL,
              created_at DATETIME, updated_at DATETIME)");
$db->execute("CREATE TABLE user_billing_addresses (user_id VARCHAR(64) PRIMARY KEY, company VARCHAR(255) NULL, vat_id VARCHAR(32) NULL, street VARCHAR(255),
              zip VARCHAR(20), city VARCHAR(100), country VARCHAR(2), created_at DATETIME, updated_at DATETIME)");
$db->execute("CREATE TABLE security_logs (id INT AUTO_INCREMENT PRIMARY KEY, user_id VARCHAR(64), action VARCHAR(64), ip_address VARCHAR(64), user_agent TEXT, details TEXT, created_at DATETIME)");
$db->execute("INSERT INTO users (id, email, first_name, last_name, customer_type) VALUES
              ('USER_firma', 'eva@firma.test', 'Eva', 'Muster', 'business'), ('USER_ohne', 'otto@example.test', 'Otto', 'Ohne', 'private'),
              ('USER_privat', 'paul@example.test', 'Paul', 'Privat', 'private'), ('USER_ch', 'heidi@example.test', 'Heidi', 'Berg', 'private')");
$db->execute("INSERT INTO user_billing_addresses (user_id, company, vat_id, street, zip, city, country) VALUES
              ('USER_firma', 'Muster GmbH', 'DE123456789', 'Hauptstr. 12a', '33602', 'Bielefeld', 'DE'),
              ('USER_privat', 'Alte Firma', NULL, 'Am Weg 3', '1010', 'Wien', 'AT'), ('USER_ch', NULL, NULL, 'Bahnhofstr. 1', '8001', 'Zürich', 'CH')");

$mails = [];
domainOutbox(function ($to, $subject, $body) use (&$mails) { $mails[] = ['to' => $to, 'subject' => $subject, 'body' => $body]; });
$lastMail = function () use (&$mails) { return end($mails) ?: ['to' => '', 'subject' => '', 'body' => '']; };

// Skrime: frei ist, was mit "frei" beginnt; Bestellungen gelingen, außer für kaputt.de beim ersten Versuch
$orderCalls = [];
$failOnce = ['kaputt.de' => true];
domainSkrime(skrimeFake([
    'POST /api/domain/check' => fn($b) => ok(['domain' => $b['domain'], 'available' => str_starts_with($b['domain'], 'frei') || str_starts_with($b['domain'], 'kaputt'), 'premium' => false]),
    'POST /api/domain/order' => function ($b) use (&$orderCalls, &$failOnce) {
        $orderCalls[] = $b;
        if (!empty($failOnce[$b['domain']])) {
            $failOnce[$b['domain']] = false;
            return ['status' => 422, 'body' => json_encode(['state' => 'error', 'response' => 'Contact phone invalid'])];
        }
        return ok(['id' => 'prod-' . (1000 + count($orderCalls)), 'state' => 'active', 'expireAt' => '2027-12-31 10:00:00', 'autoRenew' => false]);
    },
]));

// Stripe: Kunde, Checkout, Abo ändern
$stripeCalls = [];
stripe(new StripeService('sk_test_123', function ($method, $url, $headers, $body) use (&$stripeCalls) {
    parse_str((string) $body, $params);
    $stripeCalls[] = [$method, parse_url($url, PHP_URL_PATH), $params];
    return ['status' => 200, 'body' => json_encode(['id' => str_contains($url, 'customers') ? 'cus_1' : 'cs_1', 'url' => 'https://checkout.stripe.com/c/test'])];
}));

// Haben: Kontakt anlegen, Rechnung anlegen und festschreiben
$habenCalls = [];
haben(new HabenService('http://haben.test/api/v1', 'hb_test', function ($method, $url, $headers, $body) use (&$habenCalls) {
    $path = parse_url($url, PHP_URL_PATH);
    $habenCalls[] = [$method, $path, json_decode((string) $body, true)];
    $data = match (true) {
        $method === 'POST' && str_ends_with($path, '/kontakte')       => ['id' => 'k-1'],
        $method === 'POST' && str_ends_with($path, '/rechnungen')     => ['id' => 'r-1', 'status' => 'draft'],
        str_contains($path, '/festschreiben')                         => ['id' => 'r-1', 'status' => 'final', 'nummer' => 'RE-2027-0001', 'number' => 'RE-2027-0001'],
        default                                                       => ['id' => 'r-1', 'status' => 'final', 'nummer' => 'RE-2027-0001', 'number' => 'RE-2027-0001'],
    };
    return ['status' => 200, 'body' => json_encode($data), 'headers' => []];
}));

echo "Endungen und Preise (Datenbank)\n";
check('ungültige Endung', !domainTldSave(['tld' => 'de!', 'price_yearly' => '9'])['success']);
check('Preis 0 abgelehnt', !domainTldSave(['tld' => 'de', 'price_yearly' => '0'])['success']);
check('.it abgelehnt (Skrime verlangt regCode)', str_contains((string) domainTldSave(['tld' => 'it', 'price_yearly' => '9'])['error'], 'regCode'));
domainTldSave(['tld' => '.DE', 'price_yearly' => '9,90', 'popular' => 1, 'active' => 1, 'description' => 'Deutschland']);
domainTldSave(['tld' => 'com', 'price_yearly' => '15.90', 'active' => 0]);
domainTldSave(['tld' => 'at', 'price_yearly' => '19.90', 'active' => 1]);
domainTldSave(['tld' => 'eu', 'price_yearly' => '7.90', 'active' => 1]);
check('aktiv nur mit Preis, Komma als Dezimalzeichen', array_keys(domainActiveTlds()) === ['de', 'at', 'eu'] && domainYearlyPrice('de') === 9.9 && domainYearlyPrice('com') === null);

echo "Suche (Datenbank)\n";
$_SESSION['domain_checks'] = [];
$res = domainSearch('freiname');
check('ohne Endung: aktive Standard-Endungen', array_column($res['results'], 'domain') === ['freiname.de', 'freiname.eu', 'freiname.at'] && $res['results'][0]['price'] === 9.9);
$res = domainSearch('vergeben.com');
check('nicht angebotene Endung: nicht bestellbar', $res['results'][0]['orderable'] === false && $res['results'][0]['available'] === false);
$_SESSION['domain_checks'] = array_fill(0, DOMAIN_SEARCH_LIMIT, time());
check('Begrenzung je Sitzung', domainSearch('frei')['success'] === false);
$_SESSION['domain_checks'] = [];

echo "Bestellung (Datenbank)\n";
$accept = ['accept_terms' => 1, 'accept_start' => 1];
$r = domainCreateOrder('USER_ohne', ['domain' => 'frei-otto.de', 'phone' => '05211234567'] + $accept);
check('ohne Anschrift: Hinweis aufs Profil', !$r['success'] && str_contains($r['errors']['owner'] ?? '', 'Straße'));
$r = domainCreateOrder('USER_firma', ['domain' => 'frei-muster.de', 'phone' => '']);
check('ohne Telefon und Zustimmung: Feldfehler', isset($r['errors']['phone'], $r['errors']['accept_terms'], $r['errors']['accept_start']));
$r = domainCreateOrder('USER_firma', ['domain' => 'frei-muster.com', 'phone' => '0521 1234567'] + $accept);
check('nicht angebotene Endung', isset($r['errors']['domain']) && str_contains($r['errors']['domain'], '.com'));
$r = domainCreateOrder('USER_firma', ['domain' => 'vergeben.de', 'phone' => '0521 1234567'] + $accept);
check('vergebene Domain: Hinweis auf Umzug', str_contains($r['errors']['domain'] ?? '', 'Umziehen'));
$mails = [];
$r = domainCreateOrder('USER_firma', ['domain' => 'Frei-Muster.de', 'phone' => '0521 1234567', 'state' => 'NRW'] + $accept);
$firstId = $r['id'];
$row = $db->fetch("SELECT * FROM domain_subscriptions WHERE id = ?", [$firstId]);
$owner = json_decode($row['owner_json'], true);
check('angelegt: wartet auf Freigabe, Preis festgehalten', $r['success'] && $row['status'] === 'pending_approval' && (float) $row['yearly_price'] === 9.9 && $row['accepted_at'] !== null);
check('Inhaber aus dem Konto: Firma, Straße getrennt, Telefon im Skrime-Format', $owner['company'] === 'Muster GmbH' && $owner['street'] === 'Hauptstr.'
    && $owner['number'] === '12a' && $owner['phone'] === '+49.5211234567' && $owner['state'] === 'NRW', $row['owner_json']);
check('Meldung an den Admin', $lastMail()['to'] === 'admin' && str_contains($lastMail()['body'], 'frei-muster.de'));
check('zweite Bestellung derselben Domain abgelehnt', isset(domainCreateOrder('USER_privat', ['domain' => 'frei-muster.de', 'phone' => '+43 1 2345678'] + $accept)['errors']['domain']));
$r = domainCreateOrder('USER_privat', ['domain' => 'frei-wien.at', 'phone' => '01 2345678'] + $accept);
$owner = json_decode($db->fetch("SELECT owner_json FROM domain_subscriptions WHERE id = ?", [$r['id']])['owner_json'], true);
check('Privatperson: keine Firma, Vorwahl des Landes, Ort als Bundesland', $owner['company'] === '' && $owner['phone'] === '+43.12345678' && $owner['state'] === 'Wien');
$withdrawId = $r['id'];
$r = domainCreateOrder('USER_ch', ['domain' => 'frei-berg.eu', 'phone' => '044 1234567'] + $accept);
check('.eu mit Inhaber in der Schweiz abgelehnt', str_contains($r['errors']['domain'] ?? '', 'EU oder im EWR'));
check('.de mit Inhaber in der Schweiz möglich, Vorwahl 41', domainCreateOrder('USER_ch', ['domain' => 'frei-berg.de', 'phone' => '044 1234567'] + $accept)['success']);
$r = domainCreateOrder('USER_firma', ['domain' => 'frei-umzug.de', 'action' => 'transfer', 'auth_code' => 'X'] + ['phone' => '0521 1234567'] + $accept);
check('Umzug einer freien Domain abgelehnt', str_contains($r['errors']['domain'] ?? '', 'noch frei'));
$r = domainCreateOrder('USER_firma', ['domain' => 'meine-alte.de', 'action' => 'transfer', 'phone' => '0521 1234567'] + $accept);
check('Umzug ohne Auth-Code abgelehnt', isset($r['errors']['auth_code']));
$r = domainCreateOrder('USER_firma', ['domain' => 'meine-alte.de', 'action' => 'transfer', 'auth_code' => 'Geheim-42', 'phone' => '0521 1234567'] + $accept);
$transferId = $r['id'];
$stored = $db->fetch("SELECT auth_code FROM domain_subscriptions WHERE id = ?", [$transferId])['auth_code'];
check('Auth-Code verschlüsselt gespeichert', str_starts_with($stored, 'enc:v1:') && secretOpen($stored) === 'Geheim-42');

echo "Freigabe und Ablehnung (Datenbank)\n";
check('vor der Freigabe keine Zahlung', !domainStartPayment('USER_firma', $firstId)['success'] && !$stripeCalls);
$mails = [];
$r = domainApprove($firstId, 'USER_admin');
check('freigegeben, Mail an den Kunden mit Preis', $r['success'] && $db->fetch("SELECT status FROM domain_subscriptions WHERE id = ?", [$firstId])['status'] === 'approved'
    && $lastMail()['to'] === 'eva@firma.test' && str_contains($lastMail()['body'], '9,90'));
check('zweite Freigabe abgelehnt', !domainApprove($firstId, 'USER_admin')['success']);
check('fremder Kunde kann nicht bezahlen', !domainStartPayment('USER_privat', $firstId)['success']);
$r = domainReject($transferId, 'USER_admin', 'Inhaberwechsel nötig');
$row = $db->fetch("SELECT * FROM domain_subscriptions WHERE id = ?", [$transferId]);
check('abgelehnt: Grund, Auth-Code gelöscht, Mail', $r['success'] && $row['status'] === 'rejected' && $row['auth_code'] === null && str_contains($lastMail()['body'], 'Inhaberwechsel'));
check('Zurückziehen durch fremden Kunden geht nicht', !domainWithdraw('USER_firma', $withdrawId));
check('Zurückziehen durch den Kunden', domainWithdraw('USER_privat', $withdrawId));

echo "Zahlung und Registrierung (Datenbank)\n";
$checkout = domainStartPayment('USER_firma', $firstId);
$session = end($stripeCalls)[2];
check('Checkout: jährlich, 9,90 €, Typ domain', $checkout['success'] && $session['mode'] === 'subscription'
    && $session['line_items'][0]['price_data']['recurring']['interval'] === 'year' && $session['line_items'][0]['price_data']['unit_amount'] === '990'
    && $session['subscription_data']['metadata']['type'] === 'domain' && $session['subscription_data']['metadata']['local_id'] === (string) $firstId);
$invoice = fn(string $id, int $localId, string $reason) => [
    'id' => $id, 'amount_paid' => 990, 'billing_reason' => $reason, 'status_transitions' => ['paid_at' => time()],
    'parent' => ['subscription_details' => ['subscription' => 'sub_' . $localId, 'metadata' => ['type' => 'domain', 'local_id' => (string) $localId]]],
    'lines' => ['data' => [['period' => ['start' => strtotime('2027-01-05 10:00'), 'end' => strtotime('2028-01-05 10:00')]]]],
];
$mails = [];
$msg = subscriptionPeriodPaid($invoice('in_1', $firstId, 'subscription_create'));
$row = $db->fetch("SELECT * FROM domain_subscriptions WHERE id = ?", [$firstId]);
check('registriert bei Skrime mit den Inhaberdaten', $row['status'] === 'active' && $row['skrime_order_id'] !== null && $row['expires_at'] === '2027-12-31'
    && end($orderCalls)['contact']['company'] === 'Muster GmbH' && !isset(end($orderCalls)['authCode']), $msg);
check('Auto-Renew bei Skrime aus: vermerkt, Admin erinnert', (int) $row['skrime_auto_renew'] === 0
    && (bool) array_filter($mails, fn($m) => $m['to'] === 'admin' && str_contains($m['subject'], 'Auto-Renew') && str_contains($m['body'], '31.12.2027')));
check('Periode ein Jahr', $row['current_period_start'] === '2027-01-05' && $row['next_billing_date'] === '2028-01-05');
$pay = $db->fetch("SELECT * FROM domain_subscription_payments WHERE subscription_id = ?", [$firstId]);
$invoiceBody = null;
foreach ($habenCalls as [$m, $p, $b]) if ($m === 'POST' && str_ends_with($p, '/rechnungen')) $invoiceBody = $b;
check('Zahlung vermerkt, Rechnung in Haben', $pay && (float) $pay['amount'] === 9.9 && $pay['haben_invoice_id'] === 'r-1');
check('Rechnungsposition: Domain, Pauschale, Leistungszeitraum ein Jahr', $invoiceBody && str_contains(json_encode($invoiceBody['lines'] ?? [], JSON_UNESCAPED_UNICODE), 'frei-muster.de')
    && ($invoiceBody['lines'][0]['unit'] ?? '') === 'Psch.' && str_contains(json_encode($invoiceBody), '2028-01-04'), json_encode($invoiceBody));
check('Mail an den Kunden: registriert', $lastMail()['to'] === 'eva@firma.test' && str_contains($lastMail()['subject'], 'registriert'));
$before = count($orderCalls);
check('dieselbe Stripe-Rechnung nur einmal', str_contains(subscriptionPeriodPaid($invoice('in_1', $firstId, 'subscription_create')), 'schon verarbeitet') && count($orderCalls) === $before);
subscriptionPeriodPaid($invoice('in_2', $firstId, 'subscription_cycle'));
check('Verlängerung: keine zweite Registrierung', count($orderCalls) === $before
    && (int) $db->fetch("SELECT COUNT(*) AS n FROM domain_subscription_payments WHERE subscription_id = ?", [$firstId])['n'] === 2);

echo "Fehlschlag und Wiederholung (Datenbank)\n";
$r = domainCreateOrder('USER_firma', ['domain' => 'kaputt.de', 'phone' => '0521 1234567'] + $accept);
$failId = $r['id'];
domainApprove($failId, 'USER_admin');
$mails = [];
subscriptionPeriodPaid($invoice('in_3', $failId, 'subscription_create'));
$row = $db->fetch("SELECT * FROM domain_subscriptions WHERE id = ?", [$failId]);
check('fehlgeschlagen: Status, Fehler von Skrime, Meldung an den Admin', $row['status'] === 'failed' && $row['last_error'] === 'Contact phone invalid'
    && in_array('admin', array_column($mails, 'to'), true));
check('Rechnung trotzdem erstellt (bezahlt ist bezahlt)', (bool) $db->fetch("SELECT haben_invoice_id FROM domain_subscription_payments WHERE subscription_id = ?", [$failId])['haben_invoice_id']);
domainRegister($failId);
check('Wiederholung gelingt', $db->fetch("SELECT status FROM domain_subscriptions WHERE id = ?", [$failId])['status'] === 'active');
check('aktive Domain nicht doppelt registrierbar', str_contains(domainRegister($failId), 'nicht zur Registrierung bereit'));

echo "Verträge, Kündigung und Ende (Datenbank)\n";
require_once 'includes/contracts.php';
$contracts = array_values(array_filter(contractsForUser('USER_firma', 'eva@firma.test'), fn($c) => $c['kind'] === 'domain'));
check('Domains als Verträge, jährlich', count($contracts) === 2 && $contracts[0]['period'] === 'year' && $contracts[0]['price'] === 9.9 && $contracts[0]['cancellable']);
$c = array_values(array_filter($contracts, fn($c) => (int) $c['id'] === $firstId))[0];
$stripeCalls = [];
$mails = [];
$res = contractCancel($c);
$row = $db->fetch("SELECT * FROM domain_subscriptions WHERE id = ?", [$firstId]);
check('Kündigung: Stripe zum Periodenende, vermerkt, Admin erinnert an Skrime', $res['success'] && $stripeCalls[0][2]['cancel_at_period_end'] === 'true'
    && (int) $row['cancel_at_period_end'] === 1 && str_contains($lastMail()['body'], 'Verlängerung'));
subscriptionChanged(['metadata' => ['type' => 'domain', 'local_id' => (string) $firstId], 'status' => 'canceled'], 'customer.subscription.deleted');
check('Abo beendet: Status, Meldung zum Auslaufen bei Skrime', $db->fetch("SELECT status FROM domain_subscriptions WHERE id = ?", [$firstId])['status'] === 'cancelled'
    && str_contains($lastMail()['body'], 'auslaufen'));
check('beendete Domain im Kundenbereich nicht mehr verwaltbar', domainForUser('USER_firma', $firstId)['status'] === 'cancelled');

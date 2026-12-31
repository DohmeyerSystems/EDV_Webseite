<?php
/**
 * Prüft die Skrime-Anbindung gegen die Sandbox von Skrime (https://skrime.eu/sandbox), nie gegen das Live-System.
 *
 *   php scripts/skrime-sandbox-check.php                     Preisliste und Verfügbarkeit (nur lesen)
 *   php scripts/skrime-sandbox-check.php --order test-123.de Zusätzlich: Testbestellung, DNS setzen und zurücklesen,
 *                                                            Nameserver lesen
 *
 * Nimmt SKRIME_API_KEY aus der .env. Gibt keinen Schlüssel und keinen Auth-Code aus. Die Testbestellung nutzt die
 * Musterdaten aus der Skrime-Doku. Wichtig ist vor allem, wie ein MX-Eintrag nach dem Speichern zurückkommt.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
chdir(__DIR__ . '/..');
require_once 'config/config.php';
require_once 'includes/SkrimeService.php';

const SANDBOX = 'https://skrime.eu/sandbox';
$s = new SkrimeService(SKRIME_API_KEY, SANDBOX);
if (!$s->isConfigured()) {
    fwrite(STDERR, "SKRIME_API_KEY fehlt in der .env.\n");
    exit(2);
}
$orderIndex = array_search('--order', $argv, true);
$domain = $orderIndex !== false ? SkrimeService::normalizeDomain((string) ($argv[$orderIndex + 1] ?? '')) : '';
if ($orderIndex !== false && $domain === '') {
    fwrite(STDERR, "Bitte nach --order eine Domain angeben, z. B. --order test-" . time() . ".de\n");
    exit(2);
}
$show = function (string $step, array $res, $detail = null) {
    echo ($res['success'] ? '✓' : '✗') . " $step" . ($res['success'] ? '' : ' – ' . ($res['error'] ?? '?') . ' (' . ($res['code'] ?? '') . ')') . "\n";
    if ($detail !== null) echo '    ' . (is_string($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "\n";
};

echo "Skrime-Sandbox: " . SANDBOX . "\n";
$prices = $s->pricelist();
$show('Preisliste', $prices, $prices['success'] ? count($prices['prices']) . ' Endungen, .de: ' . json_encode($prices['prices']['de'] ?? null) : null);
$probe = $domain ?: 'skrime-sandbox-test-' . time() . '.de';
$check = $s->check($probe);
$show("Verfügbarkeit $probe", $check, $check['success'] ? ['available' => $check['available'], 'premium' => $check['premium']] : null);

if ($domain === '') {
    echo "Ohne --order fertig.\n";
    exit($prices['success'] && $check['success'] ? 0 : 1);
}

$order = $s->order($domain, ['company' => 'Musterfirma GmbH', 'firstname' => 'Max', 'lastname' => 'Mustermann', 'street' => 'Musterstraße',
    'number' => '1a', 'postcode' => '12345', 'city' => 'Musterort', 'state' => 'Musterstaat', 'country' => 'DE',
    'email' => 'max@example.com', 'phone' => '+49.123456789']);
$show("Bestellung $domain", $order, $order['success'] ? ['id' => $order['order_id'], 'state' => $order['state'], 'expireAt' => $order['expires_at'], 'autoRenew' => $order['auto_renew']] : null);
if (!$order['success']) exit(1);

$records = [['name' => '@', 'type' => 'A', 'data' => '203.0.113.10'], ['name' => 'www', 'type' => 'CNAME', 'data' => $domain . '.'],
            ['name' => '@', 'type' => 'MX', 'data' => '10 mail.' . $domain], ['name' => '@', 'type' => 'TXT', 'data' => 'v=spf1 -all']];
$set = $s->setDnsRecords($domain, $records);
$show('DNS setzen (A, CNAME, MX „10 mail…“, TXT)', $set);
$dns = $s->dnsRecords($domain);
$show('DNS zurücklesen', $dns, $dns['success'] ? $dns['records'] : null);
$ns = $s->nameservers($domain);
$show('Nameserver lesen', $ns, $ns['success'] ? $ns['nameservers'] : null);
$code = $s->authCode($domain);
$show('Auth-Code abrufen (Wert wird nicht angezeigt)', $code);
exit($set['success'] && $dns['success'] && $ns['success'] ? 0 : 1);

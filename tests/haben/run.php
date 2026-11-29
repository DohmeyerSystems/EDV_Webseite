<?php
/**
 * Tests der Haben-Anbindung (ersetzt Lexware Office).
 *
 *   php tests/haben/run.php
 *       Nur die Teile ohne Netz: Umrechnungen, Statuslogik, Mollie-Umsätze nach dem Importvertrag.
 *
 *   HABEN_E2E_URL=http://localhost:3000/api/v1 HABEN_E2E_TOKEN=hb_… php tests/haben/run.php
 *       Zusätzlich gegen eine laufende Test-Instanz von Haben (nie gegen die echte Buchhaltung: der Test schreibt
 *       Rechnungen fest, und festgeschriebene Rechnungen lassen sich nur noch stornieren). Das Token braucht
 *       kontakte:schreiben, rechnungen:festschreiben, angebote:festschreiben und bank:importieren; für den Bankimport
 *       zusätzlich eine in Haben freigegebene Quelle HABEN_E2E_MOLLIE_ACCOUNT (Anbieter mollie).
 */

require_once __DIR__ . '/../../includes/HabenService.php';
require_once __DIR__ . '/../../includes/haben-mollie.php';

$failures = 0;
$passed   = 0;

function check(string $name, bool $condition, string $detail = ''): void
{
    global $failures, $passed;
    if ($condition) {
        $passed++;
        echo "  ✓ $name\n";
    } else {
        $failures++;
        echo "  ✗ $name" . ($detail !== '' ? " – $detail" : '') . "\n";
    }
}

// ── Ohne Netz ─────────────────────────────────────────────────────────────────

echo "Umrechnung\n";
check('Euro in Cent rundet kaufmännisch', HabenService::toCents(19.99) === 1999 && HabenService::toCents('0.105') === 11);
check('Cent in Euro', HabenService::toEuro(5712) === 57.12);
check('Einheiten aus der Lexware-Schreibweise', HabenService::unit('Stück') === 'Stk.' && HabenService::unit('Monat') === 'Monat'
    && HabenService::unit('Stunden') === 'Std.' && HabenService::unit(null) === 'Stk.');

$lines = HabenService::lines(['items' => [['name' => "Webspace\nPaket M", 'description' => 'Detail', 'quantity' => 1.5, 'unit' => 'Monat', 'price' => 4.99]]]);
check('Position: Menge in Tausendsteln, Preis in Cent, Bezeichnung einzeilig, Text in detail',
    $lines[0] === ['description' => 'Webspace Paket M', 'quantity' => 1500, 'unit' => 'Monat', 'unitPrice' => 499, 'taxRate' => 0, 'detail' => 'Detail'],
    json_encode($lines[0], JSON_UNESCAPED_UNICODE));
$single = HabenService::lines(['service_name' => 'Projekt', 'amount' => 1500]);
check('Einzelposition aus service_name und amount', $single[0]['unitPrice'] === 150000 && $single[0]['quantity'] === 1000);

$contact = HabenService::contactPayload(['first_name' => 'Max', 'last_name' => 'Muster', 'company' => 'Muster GmbH', 'country' => 'de', 'email' => 'a@b.de']);
check('Kontakt: Firma als Name, Ländercode groß', $contact['name'] === 'Muster GmbH' && $contact['land'] === 'DE');
check('Kontakt: ungültiger Ländercode wird DE', HabenService::contactPayload(['country' => 'Deutschland'])['land'] === 'DE');

echo "Status für die Website\n";
$base = ['status' => 'final', 'list_status' => 'offen', 'payment_method' => 'ueberweisung'];
check('offen', HabenService::displayStatus($base) === 'open');
check('überfällig', HabenService::displayStatus(['list_status' => 'ueberfaellig'] + $base) === 'overdue');
check('bezahlt laut Bankabgleich', HabenService::displayStatus(['list_status' => 'bezahlt'] + $base) === 'paid');
check('Vermerk „bereits bezahlt“ zählt als bezahlt', HabenService::displayStatus(['payment_method' => 'bereits_bezahlt'] + $base) === 'paid');
check('in der Liste ohne Zahlungsart: Referenz mollie-… heißt bezahlt',
    HabenService::displayStatus(['payment_method' => null, 'external_id' => 'mollie-tr_1'] + $base) === 'paid'
    && HabenService::displayStatus(['payment_method' => null, 'external_id' => 'order-1'] + $base) === 'open');
check('storniert', HabenService::displayStatus(['list_status' => 'storniert'] + $base) === 'cancelled');
check('Entwurf', HabenService::displayStatus(['status' => 'draft'] + $base) === 'draft');

echo "Fehler der API\n";
$transport = fn() => ['status' => 409, 'body' => json_encode(['error' => ['code' => 'conflict', 'message' => 'schon da', 'existingId' => 'abc']]), 'headers' => []];
$failing = (new HabenService('http://haben.test/api/v1', 'hb_x', $transport))->request('POST', '/angebote/x/rechnung');
check('Fehlercode, Meldung und existingId kommen an', !$failing['success'] && $failing['code'] === 'conflict'
    && $failing['error'] === 'schon da' && $failing['errorDetails']['existingId'] === 'abc');
check('Ohne Konfiguration kein Aufruf', (new HabenService('', ''))->request('GET', '/kontakte')['code'] === 'not_configured');

echo "Mollie-Umsätze nach dem Importvertrag\n";
$txs = [
    ['id' => 'baltr_1', 'type' => 'payment', 'createdAt' => '2026-11-20T23:30:00+00:00',
     'initialAmount' => ['currency' => 'EUR', 'value' => '119.00'], 'resultAmount' => ['currency' => 'EUR', 'value' => '117.21'],
     'deductions' => ['currency' => 'EUR', 'value' => '-1.79'], 'context' => ['paymentId' => 'tr_abc']],
    ['id' => 'baltr_2', 'type' => 'refund', 'createdAt' => '2026-11-21T10:00:00+00:00',
     'initialAmount' => ['currency' => 'EUR', 'value' => '-19.00'], 'resultAmount' => ['currency' => 'EUR', 'value' => '-19.25'],
     'deductions' => ['currency' => 'EUR', 'value' => '-0.25'], 'context' => ['refund' => ['paymentId' => 'tr_abc', 'refundId' => 're_1']]],
    ['id' => 'baltr_3', 'type' => 'outgoing-transfer', 'createdAt' => '2026-11-22T06:00:00+00:00',
     'initialAmount' => ['currency' => 'EUR', 'value' => '-97.96'], 'resultAmount' => ['currency' => 'EUR', 'value' => '-97.96'],
     'context' => ['transferId' => 'stl_1']],
    ['id' => 'baltr_4', 'type' => 'unbekannt-neu', 'createdAt' => '2026-11-22T07:00:00+00:00',
     'resultAmount' => ['currency' => 'EUR', 'value' => '1.00']],
];
$lookup = fn(string $id) => $id === 'tr_abc' ? ['description' => 'Rechnung 2026-001 - Webspace', 'details' => ['consumerName' => 'Erika Beispiel']] : null;
$converted = habenMollieMovements($txs, $lookup);
$m = $converted['movements'];
check('Zahlung: Hauptbetrag brutto, Gebühr getrennt, ergeben zusammen den Saldo',
    count($m) === 5 && $m[0]['component'] === 'main' && $m[0]['amount'] === 11900 && $m[1]['component'] === 'fee' && $m[1]['amount'] === -179
    && $m[0]['amount'] + $m[1]['amount'] === 11721, json_encode(array_map(fn($x) => [$x['component'], $x['kind'], $x['amount']], $m)));
check('Buchungstag in deutscher Zeit (23:30 UTC = nächster Tag)', $m[0]['bookingDate'] === '2026-11-21');
check('Verwendungszweck mit Rechnungsnummer, Gegenpartei aus der Zahlung',
    str_contains($m[0]['purpose'], 'Rechnung 2026-001') && ($m[0]['counterpartyName'] ?? '') === 'Erika Beispiel');
check('Erstattung negativ mit Bezug auf die Zahlung', $m[2]['kind'] === 'refund' && $m[2]['amount'] === -1900
    && $m[2]['references']['relatedEventId'] === 'tr_abc');
check('Auszahlung als payout ohne Gebühr', $m[4]['kind'] === 'payout' && $m[4]['amount'] === -9796 && $m[4]['references']['payoutId'] === 'stl_1');
check('Unbekannter Typ landet sichtbar unter unsupported, hält den Zeitraum aber nicht offen',
    count($converted['unsupported']) === 1 && $converted['unsupported'][0]['final'] === true);

$many = array_fill(0, 2500, $m[4]);
$batches = habenMollieBatches($many, $converted['unsupported'], 'mollie', 'org_x', '2026-11-19', '2026-11-22', '2026-11-23T06:00:00+01:00', 'f1');
check('Höchstens 1.000 Bewegungen je Teil, letzter Teil markiert, unsupported nur dort',
    count($batches) === 3 && count($batches[0]['movements']) === 1000 && $batches[2]['part']['last'] && !$batches[0]['part']['last']
    && $batches[0]['unsupported'] === [] && count($batches[2]['unsupported']) === 1 && $batches[1]['idempotencyKey'] === 'f1-teil-1');

// ── Gegen eine Test-Instanz ───────────────────────────────────────────────────

$url   = getenv('HABEN_E2E_URL') ?: '';
$token = getenv('HABEN_E2E_TOKEN') ?: '';
if ($url !== '' && $token !== '') {
    $haben = new HabenService($url, $token);
    $run   = bin2hex(random_bytes(4));
    $email = "e2e-$run@example.com";

    echo "Kontakte ($url)\n";
    $created = $haben->findOrCreateContact(['first_name' => 'Erika', 'last_name' => 'Beispiel', 'email' => $email,
        'street' => 'Lindenweg 3', 'zip' => '10115', 'city' => 'Berlin', 'phone' => 'keine Nummer']);
    check('anlegen (ungültige Telefonnummer verhindert den Kontakt nicht)', $created['success'] && $created['created'], $created['error'] ?? '');
    $contactId = $created['contact_id'] ?? '';
    $again = $haben->findOrCreateContact(['email' => strtoupper($email)]);
    check('per E-Mail wiederfinden statt doppelt anlegen', $again['success'] && !$again['created'] && $again['contact_id'] === $contactId);
    $updated = $haben->updateContact($contactId, ['first_name' => 'Erika', 'last_name' => 'Beispiel', 'company' => 'Beispiel GmbH', 'email' => $email]);
    check('ändern; ohne Adressfelder bleibt die Anschrift erhalten', $updated['success'] && $updated['data']['name'] === 'Beispiel GmbH'
        && $updated['data']['strasse'] === 'Lindenweg 3' && $updated['data']['ort'] === 'Berlin', json_encode($updated['data'] ?? $updated));
    check('ensureContact mit unbekannter ID fällt auf die E-Mail zurück',
        $haben->ensureContact(['email' => $email], '00000000-0000-4000-8000-000000000000') === $contactId);

    echo "Rechnung nach Mollie-Zahlung\n";
    $invoiceData = [
        'contact_id'   => $contactId,
        'external_id'  => "mollie-tr_$run",
        'paid_via'     => 'Mollie',
        'paid_on'      => date('Y-m-d'),
        'items'        => [['name' => 'Webspace Paket M – beispiel.de', 'quantity' => 1, 'unit' => 'Monat', 'price' => 4.99]],
        'service_from' => date('Y-m-d'),
        'service_to'   => date('Y-m-d', strtotime('+1 month -1 day')),
    ];
    $invoice = $haben->createInvoice($invoiceData);
    check('angelegt und festgeschrieben, mit Nummer', $invoice['success'] && $invoice['finalized'] && !empty($invoice['invoice_number']),
        $invoice['error'] ?? json_encode($invoice));
    $repeat = $haben->createInvoice($invoiceData);
    check('derselbe Webhook noch einmal: dieselbe Rechnung, keine zweite', $repeat['success'] && $repeat['invoice_id'] === $invoice['invoice_id']
        && $repeat['invoice_number'] === $invoice['invoice_number']);
    $loaded = $haben->getInvoice($invoice['invoice_id']);
    check('lesen: 4,99 € brutto (Kleinunternehmer), bezahlt-Vermerk',
        $loaded['success'] && $loaded['invoice']['gross'] === 4.99 && HabenService::displayStatus($loaded['invoice']) === 'paid',
        json_encode($loaded['invoice'] ?? $loaded));
    check('über die externe Referenz finden', ($haben->findInvoiceByExternalId("mollie-tr_$run")['id'] ?? null) === $invoice['invoice_id']);
    $pdf = $haben->getInvoicePdf($invoice['invoice_id']);
    check('PDF abrufen', $pdf['success'] && str_starts_with($pdf['pdf'], '%PDF-') && str_contains($pdf['filename'], (string) $invoice['invoice_number']),
        $pdf['error'] ?? '');
    $list = $haben->getContactInvoices($contactId);
    $listed = array_values(array_filter($list['invoices'] ?? [], fn($i) => $i['id'] === $invoice['invoice_id']));
    check('Rechnungen des Kontakts; in der Liste als bezahlt (kein Bezahlen-Button)', $list['success'] && count($listed) === 1
        && HabenService::displayStatus($listed[0]) === 'paid', json_encode($listed));

    echo "Kunde ohne Anschrift\n";
    $bare = $haben->findOrCreateContact(['first_name' => 'Ohne', 'last_name' => 'Adresse', 'email' => "ohne-$run@example.com"]);
    $draft = $haben->createInvoice(['contact_id' => $bare['contact_id'], 'service_name' => 'Hosting', 'amount' => 5, 'external_id' => "bare-$run"]);
    check('Rechnung bleibt Entwurf zur Prüfung, ID bleibt erhalten', $draft['success'] && !$draft['finalized'] && $draft['needs_review']
        && $draft['code'] === 'unprocessable' && !empty($draft['invoice_id']) && str_contains((string) $draft['error'], 'Anschrift'),
        json_encode($draft, JSON_UNESCAPED_UNICODE));
    $haben->updateContact($bare['contact_id'], ['first_name' => 'Ohne', 'last_name' => 'Adresse', 'street' => 'Weg 1', 'zip' => '33602', 'city' => 'Bielefeld']);
    $retry = $haben->createInvoice(['contact_id' => $bare['contact_id'], 'service_name' => 'Hosting', 'amount' => 5, 'external_id' => "bare-$run"]);
    check('nach Ergänzen der Anschrift: derselbe Aufruf schreibt den Entwurf fest', $retry['success'] && $retry['finalized']
        && $retry['invoice_id'] === $draft['invoice_id'], json_encode($retry, JSON_UNESCAPED_UNICODE));

    echo "Offene Rechnung (Zahlung später)\n";
    $open = $haben->createInvoice(['contact_id' => $contactId, 'service_name' => 'Projekt Shop', 'amount' => 1500, 'payment_term_days' => 30,
        'external_id' => "order-$run"]);
    $openLoaded = $haben->getInvoice($open['invoice_id'] ?? '');
    $termDays = (strtotime($openLoaded['invoice']['due_date'] ?? 'now') - strtotime($openLoaded['invoice']['issue_date'] ?? 'now')) / 86400;
    check('offen, voller Betrag offen, Zahlungsziel 30 Tage übernommen', $open['success'] && HabenService::displayStatus($openLoaded['invoice']) === 'open'
        && $openLoaded['invoice']['open'] === 1500.0 && $termDays >= 30 && $termDays <= 31,
        json_encode($openLoaded['invoice'] ?? $open));

    echo "Angebot → Rechnung\n";
    $quote = $haben->createQuote(['contact_id' => $contactId, 'service_name' => 'Webentwicklung', 'description' => 'Shop mit Zahlungsanbindung',
        'amount' => 2400, 'expiration_date' => date('Y-m-d', strtotime('+30 days')), 'order_reference' => "Auftrag $run"]);
    check('Angebot angelegt und festgeschrieben', $quote['success'] && $quote['finalized'] && !empty($quote['quote_number']), $quote['error'] ?? '');
    $quotePdf = $haben->getQuotePdf($quote['quote_id']);
    check('Angebots-PDF', $quotePdf['success'] && str_starts_with($quotePdf['pdf'], '%PDF-'), $quotePdf['error'] ?? '');
    $fromQuote = $haben->createInvoiceFromQuote($quote['quote_id']);
    check('Rechnung aus dem Angebot, festgeschrieben', $fromQuote['success'] && $fromQuote['finalized'] && $fromQuote['data']['gross'] === 2400.0,
        $fromQuote['error'] ?? json_encode($fromQuote));
    $fromQuoteAgain = $haben->createInvoiceFromQuote($quote['quote_id']);
    check('zweiter Aufruf (Abbruch, Doppelklick): dieselbe Rechnung', $fromQuoteAgain['success'] && $fromQuoteAgain['invoice_id'] === $fromQuote['invoice_id']);
    $quoteLoaded = $haben->getQuote($quote['quote_id']);
    check('Angebot steht auf abgerechnet', ($quoteLoaded['data']['listStatus'] ?? '') === 'abgerechnet');

    $rejected = $haben->createQuote(['contact_id' => $contactId, 'service_name' => 'Wartung', 'amount' => 99]);
    $decision = $haben->setQuoteDecision($rejected['quote_id'], 'abgelehnt');
    check('Absage des Kunden am Angebot vermerken', $decision['success'] && $decision['data']['listStatus'] === 'abgelehnt', $decision['error'] ?? '');

    $mollieAccount = getenv('HABEN_E2E_MOLLIE_ACCOUNT') ?: '';
    if ($mollieAccount !== '') {
        echo "Mollie-Bankimport\n";
        $sources = $haben->listBankSources();
        $source  = null;
        foreach ($sources['data']['data'] ?? [] as $s) {
            if ($s['provider'] === 'mollie' && $s['externalAccountId'] === $mollieAccount) $source = $s;
        }
        check('Quelle freigegeben', $source !== null, json_encode($sources));
        // Ab dem Stichtag: Ein überlappendes Fenster ist erlaubt, schon gelieferte Bewegungen überspringt Haben
        $from = $source['cutoverDate'];
        $to   = date('Y-m-d', strtotime('yesterday'));
        $day  = $from;
        $sample = [
            ['id' => "baltr_p$run", 'type' => 'payment', 'createdAt' => $day . 'T10:00:00+00:00',
             'initialAmount' => ['currency' => 'EUR', 'value' => '4.99'], 'resultAmount' => ['currency' => 'EUR', 'value' => '4.65'],
             'deductions' => ['currency' => 'EUR', 'value' => '-0.34'], 'context' => ['paymentId' => "tr_$run"]],
            ['id' => "baltr_o$run", 'type' => 'outgoing-transfer', 'createdAt' => $to . 'T10:00:00+00:00',
             'initialAmount' => ['currency' => 'EUR', 'value' => '-4.65'], 'resultAmount' => ['currency' => 'EUR', 'value' => '-4.65'],
             'context' => ['transferId' => "stl_$run"]],
        ];
        $conv = habenMollieMovements($sample, fn($id) => ['description' => 'Rechnung ' . ($invoice['invoice_number'] ?? '')]);
        $batches = habenMollieBatches($conv['movements'], $conv['unsupported'], 'mollie', $mollieAccount, $from, $to, date(DATE_ATOM), "e2e-$run");
        $imported = $haben->importBankBatch($batches[0]);
        check('Lieferung angenommen: Zahlung, Gebühr, Auszahlung; vollständig bis gestern',
            $imported['success'] && $imported['data']['added'] === 3 && $imported['data']['complete'] === true && $imported['data']['checkpoint'] === $to,
            json_encode($imported['data'] ?? $imported, JSON_UNESCAPED_UNICODE));
        $replay = $haben->importBankBatch($batches[0]);
        check('dieselbe Lieferung noch einmal: nichts doppelt', $replay['success'] && $replay['data']['replay'] === true,
            json_encode($replay['data'] ?? $replay, JSON_UNESCAPED_UNICODE));
    }
}

echo "\n$passed bestanden, $failures fehlgeschlagen\n";
exit($failures === 0 ? 0 : 1);

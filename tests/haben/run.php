<?php
/**
 * Tests der Haben-Anbindung (ersetzt Lexware Office).
 *
 *   php tests/haben/run.php
 *       Nur die Teile ohne Netz: Umrechnungen, Statuslogik, Fehlerbehandlung.
 *
 *   HABEN_E2E_URL=http://localhost:3000/api/v1 HABEN_E2E_TOKEN=hb_… php tests/haben/run.php
 *       Zusätzlich gegen eine laufende Test-Instanz von Haben (nie gegen die echte Buchhaltung: der Test schreibt
 *       Rechnungen fest, und festgeschriebene Rechnungen lassen sich nur noch stornieren). Das Token braucht
 *       kontakte:schreiben, rechnungen:festschreiben, angebote:festschreiben, angebote:versenden und rechnungen:versenden.
 */

require_once __DIR__ . '/../../includes/HabenService.php';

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
check('Kontakt: USt-IdNr. als ustId, ohne Leerzeichen und Punkte', HabenService::contactPayload(['company' => 'A GmbH', 'vat_id' => 'de 123.456.789'])['ustId'] === 'DE123456789');
check('Kontakt: ohne USt-IdNr. kein Feld ustId', !array_key_exists('ustId', HabenService::contactPayload(['first_name' => 'A', 'last_name' => 'B'])));

echo "Kontakt anlegen und ändern (Attrappe)\n";
$sent = [];
$validation = function ($method, $url, $headers, $body) use (&$sent) {
    $sent[] = json_decode((string) $body, true);
    // Haben lehnt eine USt-IdNr. ab, die nicht seiner Form entspricht
    if (isset($sent[count($sent) - 1]['ustId']) && strlen($sent[count($sent) - 1]['ustId']) > 14) {
        return ['status' => 422, 'body' => json_encode(['error' => ['code' => 'validation_failed', 'message' => 'USt-IdNr.']]), 'headers' => []];
    }
    return ['status' => $method === 'POST' ? 201 : 200, 'body' => json_encode(['id' => 'k1'] + ($sent[count($sent) - 1] ?? [])), 'headers' => []];
};
$fake = new HabenService('http://haben.test/api/v1', 'hb_x', $validation);
$made = $fake->createContact(['company' => 'Alt GmbH', 'vat_id' => 'DE1234567890123', 'email' => 'alt@example.com']);
check('ältere, zu lange USt-IdNr.: Kontakt entsteht ohne sie', $made['success'] && count($sent) === 2 && isset($sent[0]['ustId']) && !isset($sent[1]['ustId']), json_encode($sent));
$sent = [];
$fake->updateContact('k1', ['first_name' => 'Eva', 'last_name' => 'Privat', 'company' => '', 'vat_id' => '', 'street' => '']);
check('Wechsel zu Privatperson: Name aus der Person, ustId leer, leere Anschrift bleibt weg',
    $sent[0]['name'] === 'Eva Privat' && $sent[0]['ustId'] === '' && !isset($sent[0]['strasse']), json_encode($sent));
$sent = [];
$fake->updateContact('k1', ['first_name' => 'Eva', 'last_name' => 'Privat']);
check('ohne vat_id in den Daten bleibt die USt-IdNr. in Haben unberührt', !array_key_exists('ustId', $sent[0]), json_encode($sent));

echo "Status für die Website\n";
$base = ['status' => 'final', 'list_status' => 'offen', 'payment_method' => 'ueberweisung'];
check('offen', HabenService::displayStatus($base) === 'open');
check('überfällig', HabenService::displayStatus(['list_status' => 'ueberfaellig'] + $base) === 'overdue');
check('bezahlt laut Bankabgleich', HabenService::displayStatus(['list_status' => 'bezahlt'] + $base) === 'paid');
check('Vermerk „bereits bezahlt“ zählt als bezahlt', HabenService::displayStatus(['payment_method' => 'bereits_bezahlt'] + $base) === 'paid');
check('in der Liste ohne Zahlungsart: Referenz stripe-… heißt bezahlt',
    HabenService::displayStatus(['payment_method' => null, 'external_id' => 'stripe-in_1'] + $base) === 'paid'
    && HabenService::displayStatus(['payment_method' => null, 'external_id' => 'order-1'] + $base) === 'open');
check('storniert', HabenService::displayStatus(['list_status' => 'storniert'] + $base) === 'cancelled');
check('Entwurf', HabenService::displayStatus(['status' => 'draft'] + $base) === 'draft');

echo "Fehler der API\n";
$transport = fn() => ['status' => 409, 'body' => json_encode(['error' => ['code' => 'conflict', 'message' => 'schon da', 'existingId' => 'abc']]), 'headers' => []];
$failing = (new HabenService('http://haben.test/api/v1', 'hb_x', $transport))->request('POST', '/angebote/x/rechnung');
check('Fehlercode, Meldung und existingId kommen an', !$failing['success'] && $failing['code'] === 'conflict'
    && $failing['error'] === 'schon da' && $failing['errorDetails']['existingId'] === 'abc');
check('Ohne Konfiguration kein Aufruf', (new HabenService('', ''))->request('GET', '/kontakte')['code'] === 'not_configured');

echo "Versand über Haben\n";
$calls = [];
$recorder = function ($method, $url, $headers, $body) use (&$calls) {
    $calls[] = compact('method', 'url', 'headers', 'body');
    return ['status' => 200, 'body' => json_encode(['to' => 'a@b.de', 'subject' => 'Angebot', 'attachments' => ['Angebot-1.pdf']]), 'headers' => []];
};
$svc = new HabenService('http://haben.test/api/v1', 'hb_x', $recorder);
$svc->sendQuoteMail('q1');
check('ohne Hinweis kein Body (ein leeres PHP-Array würde zur JSON-Liste)', $calls[0]['body'] === null && $calls[0]['url'] === 'http://haben.test/api/v1/angebote/q1/versenden');
$svc->sendInvoiceMail('i1', "  Bezahlen: https://example.com/checkout?invoice=i1  ", 'kunde@example.com');
check('Rechnung: Hinweis getrimmt und Empfänger als JSON-Objekt', $calls[1]['url'] === 'http://haben.test/api/v1/rechnungen/i1/versenden'
    && json_decode($calls[1]['body'], true) === ['hinweis' => 'Bezahlen: https://example.com/checkout?invoice=i1', 'to' => 'kunde@example.com'], (string) $calls[1]['body']);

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

    echo "Rechnung nach Stripe-Zahlung\n";
    $invoiceData = [
        'contact_id'   => $contactId,
        'external_id'  => "stripe-in_$run",
        'paid_via'     => 'Stripe',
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
    check('über die externe Referenz finden', ($haben->findInvoiceByExternalId("stripe-in_$run")['id'] ?? null) === $invoice['invoice_id']);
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

    echo "Versand über Haben (Recht angebote:versenden/rechnungen:versenden, Mail-Zugang in Haben)\n";
    $sent = $haben->sendQuoteMail($quote['quote_id'], 'Annehmen: https://example.com/dashboard/orders', $email);
    if (($sent['code'] ?? '') === 'unprocessable' && str_contains((string) $sent['error'], 'E-Mail-Zugang')) {
        echo "  – übersprungen: in der Test-Instanz ist kein E-Mail-Zugang eingerichtet\n";
    } else {
        check('Angebot per Mail aus Haben', $sent['success'] && $sent['data']['to'] === $email && str_starts_with($sent['data']['attachments'][0] ?? '', 'Angebot-'),
            $sent['error'] ?? json_encode($sent));
        $sentInvoice = $haben->sendInvoiceMail($fromQuote['invoice_id'], 'Bezahlen: https://example.com/checkout');
        check('Rechnung per Mail aus Haben an die Adresse des Kunden', $sentInvoice['success'] && $sentInvoice['data']['to'] === $email, $sentInvoice['error'] ?? '');
    }
    $unfinal   = $haben->createInvoice(['contact_id' => $contactId, 'service_name' => 'Entwurf', 'amount' => 10, 'external_id' => "entwurf-$run"], false);
    $draftMail = $haben->sendInvoiceMail($unfinal['invoice_id'] ?? '00000000-0000-4000-8000-000000000000');
    check('Entwurf lässt sich nicht versenden (422)', !$draftMail['success'] && $draftMail['status'] === 422, json_encode($draftMail));

}

echo "\n$passed bestanden, $failures fehlgeschlagen\n";
exit($failures === 0 ? 0 : 1);

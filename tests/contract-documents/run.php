<?php
/**
 * Wartungsverträge über DocuSeal (includes/contract-documents.php, includes/DocusealService.php): Prüfen der Angaben,
 * Felder des Leistungsscheins, Standardpaket, Buchung als Unternehmen, eigene Adressen beim Herunterladen.
 * Ohne Datenbank und ohne DocuSeal; den Ablauf mit DocuSeal deckt der Durchlauf gegen eine lokale Instanz ab
 * (tools/docuseal/README.md).
 *
 *   php tests/contract-documents/run.php
 */
define('DOCUSEAL_URL', 'https://sign.example.test');
define('DOCUSEAL_API_TOKEN', 'test');
define('DOCUSEAL_TEMPLATE_ID', 1);
define('DOCUSEAL_PROVIDER_PHONE', '05032 123456');
define('QUOTE_HOURLY_RATE', 71.4);
define('HABEN_PRICE_MODE', 'brutto');
define('HABEN_TAX_RATE', 1900);
require_once __DIR__ . '/../../includes/contract-documents.php';

$failures = 0;
$passed   = 0;
function check(string $name, bool $condition, string $detail = ''): void
{
    global $failures, $passed;
    if ($condition) { $passed++; echo "  ✓ $name\n"; }
    else { $failures++; echo "  ✗ $name" . ($detail !== '' ? " – $detail" : '') . "\n"; }
}

echo "Preise\n";
check('brutto 79 € mit 19 % ergibt 66,39 € netto', contractDocNet(79.0) === 66.39);
check('Stundensatz netto aus QUOTE_HOURLY_RATE', contractDocDefaultRate() === '60,00', contractDocDefaultRate());

echo "Angaben prüfen\n";
$ok = ['package' => 'Plus', 'start' => '2027-01-01', 'systems' => [['name' => 'Website', 'address' => 'beispiel.de']],
       'monthly' => '79', 'hours' => '1', 'rate' => '60,00', 'payment' => 'Stripe'];
[$errors, $in] = contractDocValidateInput($ok);
check('gültige Angaben ohne Fehler', $errors === [], json_encode($errors));
check('Beträge mit Komma und zwei Stellen', $in['monthly'] === '79,00' && $in['rate'] === '60,00');
check('Tausenderpunkt wird verstanden', contractDocValidateInput(['monthly' => '1.250,50'] + $ok)[1]['monthly'] === '1.250,50');
[$errors] = contractDocValidateInput(['package' => 'Gold', 'start' => '31.12.2026', 'monthly' => 'abc', 'payment' => 'Bar', 'systems' => []]);
check('falsches Paket, Datum, Betrag, Zahlungsweise und kein System', isset($errors['package'], $errors['start'], $errors['monthly'], $errors['payment'], $errors['systems']), json_encode(array_keys($errors)));
check('31. Februar ist kein Datum', isset(contractDocValidateInput(['start' => '2027-02-31'] + $ok)[0]['start']));

echo "Standardpaket\n";
check('Plus ohne Abweichung ist Standard', contractDocIsStandard($in));
check('mit Softwarepflege nicht', !contractDocIsStandard(['pflege' => true] + $in));
check('mit Abweichung bei der Datensicherung nicht', !contractDocIsStandard(['dev_backup' => 'täglich'] + $in));
check('nur Softwarepflege nicht', !contractDocIsStandard(['package' => '', 'pflege' => true] + $in));

echo "Felder des Leistungsscheins\n";
$v = contractDocProviderValues($in);
check('Paket, Beginn, Pauschale, Zahlungsweise, Telefon', ($v['Website-Wartung'] ?? '') === 'Plus' && $v['Vertragsbeginn'] === '2027-01-01'
    && $v['Monatspauschale netto in Euro'] === '79,00' && $v['Zahlungsweise'] === 'Stripe' && $v['Anbieter Telefon'] === '05032 123456');
check('System 1 gesetzt, leere Systeme weggelassen', $v['System 1 Adresse'] === 'beispiel.de' && !isset($v['System 2 Name']));
check('Kästchen als true/false', $v['Softwarepflege'] === false && $v['Weitere Wartung'] === false);
check('ohne Paket kein Wert für „Website-Wartung“', !isset(contractDocProviderValues(['package' => ''] + $in)['Website-Wartung']));
$names = array_column(json_decode(file_get_contents(__DIR__ . '/../../tools/docuseal/felder.json'), true)['felder'] ?? [], 'name');
$unknown = array_diff(array_keys(contractDocProviderValues(['pflege' => true, 'weitere' => 'x', 'dev_service' => 'x', 'dev_reaction' => 'x', 'dev_backup' => 'x', 'dev_updates' => 'x', 'other' => 'x',
    'systems' => array_fill(0, 3, ['name' => 'a', 'address' => 'b', 'software' => 'c', 'hoster' => 'd'])] + $in)), $names);
check('alle Feldnamen stehen in tools/docuseal/felder.json', $names !== [] && $unknown === [], implode(', ', $unknown));
check('Ort/Datum und Unterschrift des Anbieters gibt es dort', in_array('Ort und Datum Anbieter', $names, true) && in_array('Unterschrift Anbieter', $names, true));

echo "Buchung als Unternehmen\n";
check('ohne Abfrage nichts', serviceAboBusinessInput(false, [])['type'] === null);
check('ohne Auswahl Fehler', isset(serviceAboBusinessInput(true, [])['errors']['customer_type']));
check('Privatperson ohne weitere Angaben', serviceAboBusinessInput(true, ['customer_type' => 'private'])['errors'] === []);
$b = serviceAboBusinessInput(true, ['customer_type' => 'business', 'company' => ' Muster  GmbH ', 'website_url' => 'muster.de', 'vat_id' => 'de 123.456.789']);
check('Firma bereinigt, https ergänzt, USt-IdNr. ohne Leerzeichen', $b['errors'] === [] && $b['company'] === 'Muster GmbH' && $b['website'] === 'https://muster.de' && $b['vat_id'] === 'DE123456789', json_encode($b));
$b = serviceAboBusinessInput(true, ['customer_type' => 'business', 'website_url' => 'kein url', 'vat_id' => '123']);
check('fehlende Firma, ungültige Adresse und USt-IdNr.', isset($b['errors']['company'], $b['errors']['website_url'], $b['errors']['vat_id']));
check('USt-IdNr. darf fehlen', !isset(serviceAboBusinessInput(true, ['customer_type' => 'business', 'company' => 'A', 'website_url' => 'a.de'])['errors']['vat_id']));

echo "Herunterladen nur von DocuSeal\n";
$calls = [];
$api = new DocusealService(null, null, function ($m, $url) use (&$calls) { $calls[] = $url; return ['status' => 200, 'body' => '%PDF-1.4']; });
check('eigene Adresse', $api->download('https://sign.example.test/file/abc.pdf')['success']);
check('fremder Host abgelehnt, ohne Abruf', !$api->download('https://evil.example/file.pdf')['success'] && count($calls) === 1);
check('anderer Port abgelehnt', !$api->download('https://sign.example.test:8443/x.pdf')['success']);
check('http statt https abgelehnt', !$api->download('http://sign.example.test/x.pdf')['success']);
check('Host als Teil eines anderen abgelehnt', !$api->download('https://sign.example.test.evil.example/x.pdf')['success']);

echo "\n$passed bestanden, $failures fehlgeschlagen\n";
exit($failures > 0 ? 1 : 0);

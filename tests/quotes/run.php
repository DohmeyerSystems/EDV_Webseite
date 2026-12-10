<?php
/**
 * Positionen eines Angebots (includes/quote-items.php): Eingabe aus dem Admin-Formular prüfen und rechnen wie Haben.
 *
 *   php tests/quotes/run.php
 */

define('HABEN_TAX_RATE', 1900);
define('HABEN_PRICE_MODE', 'netto');
define('QUOTE_HOURLY_RATE', 85.0);
require_once __DIR__ . '/../../includes/quote-items.php';

$failures = 0;
$passed   = 0;
function check(string $name, bool $condition, string $detail = ''): void
{
    global $failures, $passed;
    if ($condition) { $passed++; echo "  ✓ $name\n"; }
    else { $failures++; echo "  ✗ $name" . ($detail !== '' ? " – $detail" : '') . "\n"; }
}

echo "Zahlen aus dem Formular\n";
check('Komma, Tausenderpunkt, Euro-Zeichen', quoteParseNumber('1.234,50 €') === 1234.5 && quoteParseNumber('1,5') === 1.5);
check('Punkt als Dezimaltrenner, ganze Zahl', quoteParseNumber('1234.5') === 1234.5 && quoteParseNumber('12') === 12.0);
check('leer oder Text ist keine Zahl', quoteParseNumber('') === null && quoteParseNumber('zwölf') === null);

echo "Positionen\n";
$parsed = quoteItemsFromInput([
    ['name' => "Webentwicklung\nShop", 'quantity' => '12,5', 'unit' => 'Std.', 'price' => '85'],
    ['name' => '', 'quantity' => '', 'unit' => 'Std.', 'price' => ''],          // leere Zeile
    ['name' => 'Einrichtung', 'quantity' => '1', 'unit' => 'Psch.', 'price' => '199,00'],
]);
check('gültige Zeilen, leere fällt weg, Bezeichnung einzeilig', $parsed['errors'] === [] && count($parsed['items']) === 2
    && $parsed['items'][0] === ['name' => 'Webentwicklung Shop', 'quantity' => 12.5, 'unit' => 'Std.', 'price' => 85.0],
    json_encode($parsed, JSON_UNESCAPED_UNICODE));
check('Summe: 12,5 × 85 + 199 = 1.261,50 €', quoteItemsTotal($parsed['items']) === 1261.5);
check('brutto bei 19 % netto: 1.501,19 €', quoteItemsGross($parsed['items']) === 1501.19, (string) quoteItemsGross($parsed['items']));
check('Rundung je Zeile wie Haben: 0,333 Std. × 85 € = 28,31 €', quoteLineCents(['quantity' => 0.333, 'price' => 85]) === 2831);

$bad = quoteItemsFromInput([['name' => '', 'quantity' => '0', 'unit' => 'Std.', 'price' => '-5'], ['name' => 'X', 'quantity' => '1,2345', 'unit' => 'Liter', 'price' => '1']]);
check('nennt jeden Fehler mit Positionsnummer', count($bad['errors']) === 5
    && in_array('Position 1: Bezeichnung fehlt.', $bad['errors'], true)
    && in_array('Position 2: unbekannte Einheit.', $bad['errors'], true)
    && in_array('Position 2: Menge höchstens mit drei Nachkommastellen.', $bad['errors'], true), json_encode($bad['errors'], JSON_UNESCAPED_UNICODE));
check('ohne Positionen eine Meldung', quoteItemsFromInput([])['errors'] === ['Bitte mindestens eine Position angeben.']
    && quoteItemsFromInput(null)['errors'] === ['Bitte mindestens eine Position angeben.']);
check('höchstens 50 Positionen', in_array('Höchstens 50 Positionen.', quoteItemsFromInput(array_fill(0, 51, ['name' => 'A', 'quantity' => '1', 'unit' => 'Std.', 'price' => '1']))['errors'], true));

echo "Für Haben\n";
$forHaben = quoteItemsForHaben($parsed['items'], 'Shop mit Zahlungsanbindung');
check('Projektbeschreibung nur unter der ersten Position', ($forHaben[0]['description'] ?? '') === 'Shop mit Zahlungsanbindung' && !isset($forHaben[1]['description']));
require_once __DIR__ . '/../../includes/HabenService.php';
$lines = HabenService::lines(['items' => $forHaben]);
check('Haben bekommt Stunden in Tausendsteln, Preis in Cent, Einheit Std.', $lines[0]['quantity'] === 12500 && $lines[0]['unitPrice'] === 8500
    && $lines[0]['unit'] === 'Std.' && $lines[1]['unit'] === 'Psch.' && $lines[0]['detail'] === 'Shop mit Zahlungsanbindung', json_encode($lines));

check('Kunde liest „Pauschal“ statt „Psch.“, Stunden mit Komma', quoteQuantityLabel(['quantity' => 1, 'unit' => 'Psch.']) === 'Pauschal'
    && quoteQuantityLabel(['quantity' => 2, 'unit' => 'Psch.']) === '2 × pauschal' && quoteQuantityLabel(['quantity' => 12.5, 'unit' => 'Std.']) === '12,5 Std.');

echo "\n$passed bestanden, $failures fehlgeschlagen\n";
exit($failures ? 1 : 0);

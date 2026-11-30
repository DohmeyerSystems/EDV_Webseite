<?php
/**
 * Positionen eines Angebots aus dem Admin-Formular (/admin/quotes): Bezeichnung, Menge, Einheit, Preis je Einheit,
 * z. B. „Webentwicklung, 12 Std. × 85,00 €“. Haben bekommt jede Zeile als eigene Position.
 *
 * Gerechnet wird wie in Haben: Menge in Tausendsteln, Preis in Cent, je Zeile auf den Cent gerundet. Verbindlich ist
 * die Summe, die Haben beim Festschreiben ausweist; die hier dient für Vorschau und Fallback.
 */

/** Einheiten im Formular, wie Haben sie schreibt */
const QUOTE_UNITS = ['Std.' => 'Std.', 'Psch.' => 'Pauschal', 'Stk.' => 'Stück', 'Tag' => 'Tage', 'Monat' => 'Monat'];
const QUOTE_MAX_ITEMS = 50;

/** Standard-Stundensatz in Euro aus QUOTE_HOURLY_RATE, im Formular vorbelegt */
function quoteHourlyRate(): float
{
    return defined('QUOTE_HOURLY_RATE') ? max(0.0, (float) QUOTE_HOURLY_RATE) : 0.0;
}

/** „1.234,50“, „1234.5“ oder „12“ als Zahl; null, wenn es keine ist */
function quoteParseNumber($value): ?float
{
    $s = str_replace([' ', "\u{00A0}", '€'], '', trim((string) $value));
    if ($s === '') return null;
    if (strpos($s, ',') !== false) {
        $s = str_replace('.', '', $s);   // Tausenderpunkte
        $s = str_replace(',', '.', $s);
    }
    return is_numeric($s) ? (float) $s : null;
}

/**
 * Zeilen aus dem Formular (items[i][name|quantity|unit|price]) prüfen. Leere Zeilen fallen weg.
 * Antwort: ['items' => [['name','quantity','unit','price']], 'errors' => [Meldung, …]]
 */
function quoteItemsFromInput($rows): array
{
    $items = [];
    $errors = [];
    if (!is_array($rows)) {
        return ['items' => [], 'errors' => ['Bitte mindestens eine Position angeben.']];
    }
    foreach (array_values($rows) as $i => $row) {
        if (!is_array($row)) continue;
        $name     = trim(preg_replace('/\s+/', ' ', (string) ($row['name'] ?? '')));
        $quantity = quoteParseNumber($row['quantity'] ?? '');
        $price    = quoteParseNumber($row['price'] ?? '');
        if ($name === '' && $quantity === null && $price === null) continue;   // leere Zeile

        $nr = $i + 1;
        if ($name === '')                                         $errors[] = "Position $nr: Bezeichnung fehlt.";
        if ($quantity === null || $quantity <= 0)                 $errors[] = "Position $nr: Menge muss größer als 0 sein.";
        elseif (round($quantity * 1000) != $quantity * 1000)      $errors[] = "Position $nr: Menge höchstens mit drei Nachkommastellen.";
        if ($price === null || $price < 0)                        $errors[] = "Position $nr: Preis fehlt oder ist negativ.";
        $unit = (string) ($row['unit'] ?? 'Std.');
        if (!isset(QUOTE_UNITS[$unit]))                           $errors[] = "Position $nr: unbekannte Einheit.";

        $items[] = ['name' => mb_substr($name, 0, 200), 'quantity' => (float) $quantity, 'unit' => $unit, 'price' => round((float) $price, 2)];
    }
    if (!$items && !$errors) $errors[] = 'Bitte mindestens eine Position angeben.';
    if (count($items) > QUOTE_MAX_ITEMS) $errors[] = 'Höchstens ' . QUOTE_MAX_ITEMS . ' Positionen.';
    return ['items' => $items, 'errors' => $errors];
}

/** Betrag einer Zeile in Cent, wie Haben ihn rechnet */
function quoteLineCents(array $item): int
{
    $q = (int) round($item['quantity'] * 1000);
    $p = (int) round($item['price'] * 100);
    return (int) round($q * $p / 1000);
}

/** Summe der Positionen in Euro (Preise wie eingegeben, also netto oder brutto nach HABEN_PRICE_MODE) */
function quoteItemsTotal(array $items): float
{
    return array_sum(array_map('quoteLineCents', $items)) / 100;
}

/** Bruttobetrag für den Kunden: bei Nettopreisen zzgl. HABEN_TAX_RATE (Basispunkte) */
function quoteItemsGross(array $items): float
{
    $cents = array_sum(array_map('quoteLineCents', $items));
    $rate  = defined('HABEN_TAX_RATE') ? (int) HABEN_TAX_RATE : 0;
    $netto = !defined('HABEN_PRICE_MODE') || HABEN_PRICE_MODE !== 'brutto';
    return ($netto ? $cents + (int) round($cents * $rate / 10000) : $cents) / 100;
}

/** Für HabenService::lines: die Projektbeschreibung als Text unter der ersten Position */
function quoteItemsForHaben(array $items, string $description = ''): array
{
    $out = [];
    foreach ($items as $i => $item) {
        $out[] = ['name' => $item['name'], 'quantity' => $item['quantity'], 'unit' => $item['unit'], 'price' => $item['price']]
               + ($i === 0 && trim($description) !== '' ? ['description' => $description] : []);
    }
    return $out;
}

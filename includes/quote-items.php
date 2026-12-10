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

/**
 * Positionen am Auftrag speichern (orders.quote_items, JSON), damit der Kunde sie vor der Annahme im Kundenbereich
 * sieht, auch ohne Haben. Die Spalte legt sich beim ersten Mal selbst an (wie scripts/run-haben-migration.php).
 */
function quoteEnsureItemsColumn(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $db = getDB();
        $has = $db->fetch("SELECT 1 AS x FROM INFORMATION_SCHEMA.COLUMNS
                           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'quote_items'");
        if (!$has) {
            $db->execute("ALTER TABLE orders ADD COLUMN quote_items TEXT NULL");
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('quote_items-Spalte fehlt und ließ sich nicht anlegen: ' . $e->getMessage());
        return $ok = false;
    }
}

/** Positionen zum Auftrag ablegen; ein Fehler hier hält das Angebot nicht auf */
function quoteItemsStore(int $orderId, array $items): void
{
    if (!$items || !quoteEnsureItemsColumn()) return;
    try {
        getDB()->execute("UPDATE orders SET quote_items = ? WHERE id = ?", [json_encode(array_values($items), JSON_UNESCAPED_UNICODE), $orderId]);
    } catch (Throwable $e) {
        error_log("quote_items für Auftrag $orderId nicht gespeichert: " . $e->getMessage());
    }
}

/**
 * Weicht ein Stundensatz im Angebot vom Listenpreis (QUOTE_HOURLY_RATE, wie auf /services) ab? Dann braucht das
 * Angebot einen Hinweis für den Kunden, warum.
 */
function quoteRateDeviates(array $items): bool
{
    $rate = quoteHourlyRate();
    if ($rate <= 0) return false;
    foreach ($items as $item) {
        if (($item['unit'] ?? '') === 'Std.' && abs((float) $item['price'] - $rate) >= 0.005) return true;
    }
    return false;
}

/** Hinweis für den Kunden am Auftrag ablegen (Spalte quote_note legt sich beim ersten Mal selbst an) */
function quoteNoteStore(int $orderId, string $note): void
{
    try {
        $db = getDB();
        if (!$db->fetch("SELECT 1 AS x FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'quote_note'")) {
            $db->execute("ALTER TABLE orders ADD COLUMN quote_note TEXT NULL");
        }
        $db->execute("UPDATE orders SET quote_note = ? WHERE id = ?", [$note !== '' ? $note : null, $orderId]);
    } catch (Throwable $e) {
        error_log("quote_note für Auftrag $orderId nicht gespeichert: " . $e->getMessage());
    }
}

/** Gespeicherte Positionen eines Auftrags (leer bei älteren Angeboten oder kaputtem JSON) */
function quoteItemsOf(array $order): array
{
    $items = json_decode((string) ($order['quote_items'] ?? ''), true);
    if (!is_array($items)) return [];
    return array_values(array_filter($items, fn($i) => is_array($i) && isset($i['name'], $i['quantity'], $i['unit'], $i['price'])));
}

/** „12,5 Std.“ – Menge ohne überflüssige Nullen, mit Einheit */
function quoteQuantityLabel(array $item): string
{
    $q = rtrim(rtrim(number_format((float) $item['quantity'], 3, ',', '.'), '0'), ',');
    if ($item['unit'] === 'Psch.') {
        return $q === '1' ? 'Pauschal' : $q . ' × pauschal';   // „Psch.“ ist Buchhaltungskürzel, Kunden lesen das Wort
    }
    return $q . ' ' . $item['unit'];
}

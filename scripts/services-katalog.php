<?php
/**
 * Service-Katalog einspielen (includes/service-catalog.php)
 *
 * Legt jeden Eintrag an oder aktualisiert ihn (Schlüssel: slug) und blendet alle anderen Services aus (is_active = 0).
 * Ausgeblendete Services bleiben in der Datenbank: alte Bestellungen zeigen weiter ihren Namen, im Admin lassen sie
 * sich wieder einschalten. Voraussetzung: php scripts/run-services-migration.php
 *
 * Usage: php scripts/services-katalog.php [--dry-run] [--keep-others]
 *   --dry-run      nur anzeigen, was sich ändern würde
 *   --keep-others  andere Services nicht ausblenden
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Nur über die Kommandozeile.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/service-catalog.php';

$dryRun     = in_array('--dry-run', $argv, true);
$keepOthers = in_array('--keep-others', $argv, true);
$pdo        = Database::getInstance()->getConnection();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

try {
    $pdo->query('SELECT is_active, price_model, sort_order, slug FROM services LIMIT 0');
} catch (PDOException $e) {
    echo "Spalten fehlen – zuerst: php scripts/run-services-migration.php\n";
    exit(1);
}

$euro = fn($v) => number_format((float) $v, 2, ',', '.') . ' €';
echo 'Service-Katalog' . ($dryRun ? ' – Probelauf' : '') . "\n\n";

$catalog = serviceCatalog();
$slugs   = [];
$errors  = [];
foreach ($catalog as $i => $entry) {
    foreach (['slug', 'category', 'price_model', 'base_price', 'name', 'description', 'features'] as $field) {
        if (!isset($entry[$field]) || $entry[$field] === '') $errors[] = "Eintrag $i: $field fehlt";
    }
    if (!in_array($entry['price_model'] ?? '', SERVICE_PRICE_MODELS, true)) $errors[] = "Eintrag $i: unbekanntes price_model";
    if (!isset(SERVICE_CATEGORIES[$entry['category'] ?? ''])) $errors[] = "Eintrag $i: unbekannte Kategorie";
    if (isset($slugs[$entry['slug'] ?? ''])) $errors[] = "Eintrag $i: slug {$entry['slug']} doppelt";
    $slugs[$entry['slug'] ?? ''] = true;
}
if ($errors) {
    echo implode("\n", $errors) . "\n";
    exit(1);
}

$existing = [];
foreach ($pdo->query('SELECT * FROM services')->fetchAll(PDO::FETCH_ASSOC) as $row) {
    if ($row['slug'] !== null && $row['slug'] !== '') $existing[$row['slug']] = $row;
}

$pdo->beginTransaction();
try {
    $currentCategory = null;
    foreach ($catalog as $i => $entry) {
        if ($entry['category'] !== $currentCategory) {
            $currentCategory = $entry['category'];
            echo SERVICE_CATEGORIES[$currentCategory] . "\n";
        }
        $parts  = servicePriceParts($entry);
        $values = [$entry['name'], $entry['category'], $entry['description'], $entry['base_price'],
                   json_encode(array_values($entry['features']), JSON_UNESCAPED_UNICODE), $entry['price_model'], ($i + 1) * 10];
        $row    = $existing[$entry['slug']] ?? null;
        if ($row) {
            $pdo->prepare('UPDATE services SET name = ?, category = ?, description = ?, base_price = ?, features = ?, price_model = ?,
                           sort_order = ?, is_active = 1, updated_at = NOW() WHERE id = ?')->execute([...$values, $row['id']]);
            $action = 'aktualisiert';
        } else {
            $pdo->prepare('INSERT INTO services (name, category, description, base_price, features, price_model, sort_order, slug, is_active,
                           created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), NOW())')->execute([...$values, $entry['slug']]);
            $action = 'neu';
        }
        printf("  %-38s %-12s %s %s%s\n", $entry['name'], $parts['prefix'], $parts['amount'], $parts['suffix'] ? $parts['suffix'] . ' ' : '', "($action)");
    }

    if (!$keepOthers) {
        $placeholders = implode(',', array_fill(0, count($slugs), '?'));
        $stmt = $pdo->prepare("SELECT id, name, category, base_price FROM services WHERE is_active = 1 AND (slug IS NULL OR slug NOT IN ($placeholders))");
        $stmt->execute(array_keys($slugs));
        $others = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo "\nAusgeblendet (bleiben für alte Bestellungen erhalten):\n" . ($others ? '' : "  keine\n");
        foreach ($others as $o) {
            printf("  #%-4d %-38s %-22s %s\n", $o['id'], $o['name'], $o['category'], $euro($o['base_price']));
        }
        if ($others) {
            $pdo->prepare('UPDATE services SET is_active = 0, updated_at = NOW() WHERE id IN (' . implode(',', array_fill(0, count($others), '?')) . ')')
                ->execute(array_column($others, 'id'));
        }
    }

    $dryRun ? $pdo->rollBack() : $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    echo 'Fehler: ' . $e->getMessage() . "\n";
    exit(1);
}

echo "\n" . ($dryRun ? 'Probelauf: nichts geändert.' : 'Fertig.') . "\n";

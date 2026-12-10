<?php
/**
 * Migration: Buchhaltung „Haben“ statt Lexware Office
 *
 * Legt die Spalten haben_* an (Kontakt, Rechnung, Angebot). Die lexware_*-Spalten bleiben unverändert für den
 * Altbestand. Idempotent: Vorhandene Spalten und Indizes werden übersprungen; fehlende Tabellen auch (sie legt die
 * Website beim ersten Aufruf des jeweiligen Bereichs selbst an, mit den neuen Spalten).
 *
 * Läuft auf MySQL und MariaDB (prüft information_schema statt ADD COLUMN IF NOT EXISTS).
 *
 * Usage: php scripts/run-haben-migration.php [--dry-run]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Nur über die Kommandozeile.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

$dryRun = in_array('--dry-run', $argv, true);

/** Tabelle → [Spalte => Definition]; Indizes je Tabelle für die Spalten, nach denen gesucht wird */
$columns = [
    'users' => [
        'haben_contact_id' => 'VARCHAR(64) NULL',
    ],
    'orders' => [
        'haben_quote_id'       => 'VARCHAR(64) NULL',
        'haben_quote_number'   => 'VARCHAR(64) NULL',
        'haben_invoice_id'     => 'VARCHAR(64) NULL',
        'haben_invoice_number' => 'VARCHAR(64) NULL',
        'quote_items'          => 'TEXT NULL',   // Positionen des Angebots (JSON) für den Kundenbereich
        'quote_note'           => 'TEXT NULL',   // Hinweis zum Angebot für den Kunden (Pflicht bei abweichendem Stundensatz)
    ],
    'invoices' => [
        'haben_invoice_id' => 'VARCHAR(64) NULL',
    ],
    'manual_invoices' => [
        'haben_invoice_id'     => 'VARCHAR(64) NULL',
        'haben_invoice_number' => 'VARCHAR(64) NULL',
    ],
    'discord_bot_payments' => [
        'haben_invoice_id'     => 'VARCHAR(64) NULL',
        'haben_invoice_number' => 'VARCHAR(64) NULL',
    ],
    'webspace_payments' => [
        'haben_invoice_id'     => 'VARCHAR(64) NULL',
        'haben_invoice_number' => 'VARCHAR(64) NULL',
    ],
    'hostdesk_payments' => [
        'haben_invoice_id'     => 'VARCHAR(64) NULL',
        'haben_invoice_number' => 'VARCHAR(64) NULL',
    ],
];
$indexes = [
    'users'    => ['idx_users_haben_contact' => 'haben_contact_id'],
    'orders'   => ['idx_orders_haben_invoice' => 'haben_invoice_id', 'idx_orders_haben_quote' => 'haben_quote_id'],
    'invoices' => ['idx_invoices_haben_invoice' => 'haben_invoice_id'],
];

$pdo    = Database::getInstance()->getConnection();
$schema = $pdo->query('SELECT DATABASE()')->fetchColumn();

$tableExists = function (string $table) use ($pdo, $schema): bool {
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?');
    $stmt->execute([$schema, $table]);
    return (bool) $stmt->fetchColumn();
};
$columnExists = function (string $table, string $column) use ($pdo, $schema): bool {
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute([$schema, $table, $column]);
    return (bool) $stmt->fetchColumn();
};
$indexExists = function (string $table, string $index) use ($pdo, $schema): bool {
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ?');
    $stmt->execute([$schema, $table, $index]);
    return (bool) $stmt->fetchColumn();
};

$run = function (string $sql) use ($pdo, $dryRun): void {
    echo ($dryRun ? '  [dry-run] ' : '  ') . $sql . "\n";
    if (!$dryRun) {
        $pdo->exec($sql);
    }
};

echo "Migration Haben (Datenbank $schema)" . ($dryRun ? ' – Probelauf' : '') . "\n\n";

foreach ($columns as $table => $defs) {
    if (!$tableExists($table)) {
        echo "- $table: Tabelle fehlt, übersprungen\n";
        continue;
    }
    echo "- $table\n";
    foreach ($defs as $column => $definition) {
        if ($columnExists($table, $column)) {
            echo "  $column vorhanden\n";
            continue;
        }
        $run("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
    foreach ($indexes[$table] ?? [] as $index => $column) {
        if ($indexExists($table, $index) || (!$dryRun && !$columnExists($table, $column))) {
            continue;
        }
        $run("CREATE INDEX `$index` ON `$table` (`$column`)");
    }
}

echo "\nFertig.\n";
echo "Hinweis: Bestehende Rechnungen bleiben als Altbestand (lexware_*); neue Belege entstehen ab jetzt in Haben.\n";

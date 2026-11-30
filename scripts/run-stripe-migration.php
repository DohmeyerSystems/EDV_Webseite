<?php
/**
 * Migration: Stripe statt Mollie
 *
 * Legt die Tabelle stripe_events (Webhook-Protokoll, Schutz gegen doppelte Verarbeitung) und die Spalten stripe_* an.
 * Die mollie_*-Spalten bleiben für den Altbestand; Pflichtfelder für Mollie-IDs werden optional, weil neue Zahlungen
 * keine haben. Idempotent, läuft auf MySQL und MariaDB.
 *
 * Usage: php scripts/run-stripe-migration.php [--dry-run]
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Nur über die Kommandozeile.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

$dryRun = in_array('--dry-run', $argv, true);
$pdo    = Database::getInstance()->getConnection();
$schema = $pdo->query('SELECT DATABASE()')->fetchColumn();

$columns = [
    'users'                     => ['stripe_customer_id' => 'VARCHAR(64) NULL'],
    'orders'                    => ['stripe_session_id' => 'VARCHAR(255) NULL', 'stripe_payment_intent_id' => 'VARCHAR(64) NULL'],
    'invoices'                  => ['stripe_payment_intent_id' => 'VARCHAR(64) NULL'],
    'domain_orders'             => ['stripe_session_id' => 'VARCHAR(255) NULL', 'stripe_payment_intent_id' => 'VARCHAR(64) NULL',
                                    'haben_invoice_id' => 'VARCHAR(64) NULL', 'haben_invoice_number' => 'VARCHAR(64) NULL'],
    'discord_bot_subscriptions' => ['stripe_customer_id' => 'VARCHAR(64) NULL', 'stripe_subscription_id' => 'VARCHAR(64) NULL',
                                    'legacy_link_sent_at' => 'DATETIME NULL'],
    'discord_bot_payments'      => ['stripe_invoice_id' => 'VARCHAR(64) NULL'],
    'webspace_subscriptions'    => ['stripe_customer_id' => 'VARCHAR(64) NULL', 'stripe_subscription_id' => 'VARCHAR(64) NULL',
                                    'current_period_start' => 'DATE NULL', 'current_period_end' => 'DATE NULL',
                                    'legacy_link_sent_at' => 'DATETIME NULL'],
    'webspace_payments'         => ['stripe_invoice_id' => 'VARCHAR(64) NULL'],
    'hostdesk_subscriptions'    => ['stripe_customer_id' => 'VARCHAR(64) NULL', 'stripe_subscription_id' => 'VARCHAR(64) NULL',
                                    'legacy_link_sent_at' => 'DATETIME NULL'],
    'hostdesk_payments'         => ['stripe_invoice_id' => 'VARCHAR(64) NULL'],
];
$indexes = [
    'users'                     => ['idx_users_stripe_customer' => 'stripe_customer_id'],
    'orders'                    => ['idx_orders_stripe_session' => 'stripe_session_id'],
    'discord_bot_subscriptions' => ['idx_dbsub_stripe' => 'stripe_subscription_id'],
    'discord_bot_payments'      => ['idx_dbpay_stripe_invoice' => 'stripe_invoice_id'],
    'webspace_subscriptions'    => ['idx_wssub_stripe' => 'stripe_subscription_id'],
    'webspace_payments'         => ['idx_wspay_stripe_invoice' => 'stripe_invoice_id'],
    'hostdesk_subscriptions'    => ['idx_hdsub_stripe' => 'stripe_subscription_id'],
    'hostdesk_payments'         => ['idx_hdpay_stripe_invoice' => 'stripe_invoice_id'],
];
/** Mollie-ID-Spalten, die NOT NULL sind, werden optional (neue Zahlungen haben keine) */
$optional = ['discord_bot_payments' => 'mollie_payment_id', 'webspace_payments' => 'mollie_payment_id', 'hostdesk_payments' => 'mollie_payment_id'];

$exists = function (string $sql, array $params) use ($pdo): bool {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (bool) $stmt->fetchColumn();
};
$run = function (string $sql) use ($pdo, $dryRun): void {
    echo ($dryRun ? '  [dry-run] ' : '  ') . preg_replace('/\s+/', ' ', $sql) . "\n";
    if (!$dryRun) {
        $pdo->exec($sql);
    }
};

echo "Migration Stripe (Datenbank $schema)" . ($dryRun ? ' – Probelauf' : '') . "\n\n";

if (!$exists('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$schema, 'stripe_events'])) {
    $run("CREATE TABLE stripe_events (
        id           VARCHAR(255) PRIMARY KEY,
        type         VARCHAR(100) NOT NULL,
        livemode     TINYINT(1)   NOT NULL DEFAULT 0,
        status       VARCHAR(20)  NOT NULL,
        result       TEXT         NULL,
        error        TEXT         NULL,
        attempts     INT          NOT NULL DEFAULT 0,
        received_at  DATETIME     NOT NULL,
        processed_at DATETIME     NULL,
        INDEX idx_stripe_events_received (received_at),
        INDEX idx_stripe_events_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} else {
    echo "- stripe_events vorhanden\n";
}

foreach ($columns as $table => $defs) {
    if (!$exists('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$schema, $table])) {
        echo "- $table: Tabelle fehlt, übersprungen\n";
        continue;
    }
    echo "- $table\n";
    foreach ($defs as $column => $definition) {
        if ($exists('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$schema, $table, $column])) {
            echo "  $column vorhanden\n";
            continue;
        }
        $run("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
    foreach ($indexes[$table] ?? [] as $index => $column) {
        $hasIndex  = $exists('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ?', [$schema, $table, $index]);
        $hasColumn = $exists('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$schema, $table, $column]);
        if (!$hasIndex && ($hasColumn || $dryRun)) {
            $run("CREATE INDEX `$index` ON `$table` (`$column`)");
        }
    }
    if (isset($optional[$table])) {
        $stmt = $pdo->prepare('SELECT IS_NULLABLE, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $stmt->execute([$schema, $table, $optional[$table]]);
        $col = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($col && $col['IS_NULLABLE'] === 'NO') {
            $run("ALTER TABLE `$table` MODIFY `{$optional[$table]}` {$col['COLUMN_TYPE']} NULL");
        }
    }
}

echo "\nFertig.\n";

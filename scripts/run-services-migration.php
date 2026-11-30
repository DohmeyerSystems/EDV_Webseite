<?php
/**
 * Migration: Service-Katalog und Service-Abos
 *
 * services bekommt is_active (ausgeblendete Services bleiben für alte Bestellungen erhalten), price_model
 * (project = ab-Preis mit Anfrage, fixed = Festpreis-Paket, hourly = je Stunde, monthly = Abo über Stripe Billing),
 * sort_order und slug (Schlüssel für scripts/services-katalog.php). Dazu die Tabellen service_subscriptions und
 * service_subscription_payments für die Monats-Pakete. Idempotent, läuft auf MySQL und MariaDB.
 *
 * Usage: php scripts/run-services-migration.php [--dry-run]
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

$exists = function (string $sql, array $params) use ($pdo): bool {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (bool) $stmt->fetchColumn();
};
$tableExists  = fn(string $t) => $exists('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$schema, $t]);
$columnExists = fn(string $t, string $c) => $exists('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$schema, $t, $c]);
$indexExists  = fn(string $t, string $i) => $exists('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ?', [$schema, $t, $i]);
$run = function (string $sql) use ($pdo, $dryRun): void {
    echo ($dryRun ? '  [dry-run] ' : '  ') . preg_replace('/\s+/', ' ', $sql) . "\n";
    if (!$dryRun) {
        $pdo->exec($sql);
    }
};

echo "Migration Services (Datenbank $schema)" . ($dryRun ? ' – Probelauf' : '') . "\n\n";

if (!$tableExists('services')) {
    echo "Tabelle services fehlt – abgebrochen.\n";
    exit(1);
}
echo "- services\n";
foreach ([
    'is_active'   => 'TINYINT(1) NOT NULL DEFAULT 1',
    'price_model' => "VARCHAR(20) NOT NULL DEFAULT 'project'",
    'sort_order'  => 'INT NOT NULL DEFAULT 100',
    'slug'        => 'VARCHAR(64) NULL',
] as $column => $definition) {
    if ($columnExists('services', $column)) {
        echo "  $column vorhanden\n";
        continue;
    }
    $run("ALTER TABLE services ADD COLUMN `$column` $definition");
}
if (!$indexExists('services', 'uniq_services_slug')) {
    $run('CREATE UNIQUE INDEX uniq_services_slug ON services (slug)');
}

if (!$tableExists('service_subscriptions')) {
    $run("CREATE TABLE service_subscriptions (
        id                     INT AUTO_INCREMENT PRIMARY KEY,
        user_id                VARCHAR(50)   NOT NULL,
        service_id             INT           NOT NULL,
        service_name           VARCHAR(255)  NOT NULL,
        monthly_price          DECIMAL(10,2) NOT NULL,
        customer_note          TEXT          NULL,
        status                 VARCHAR(20)   NOT NULL DEFAULT 'pending',
        stripe_customer_id     VARCHAR(64)   NULL,
        stripe_subscription_id VARCHAR(64)   NULL,
        current_period_start   DATE          NULL,
        current_period_end     DATE          NULL,
        next_billing_date      DATE          NULL,
        cancel_at_period_end   TINYINT(1)    NOT NULL DEFAULT 0,
        cancelled_at           DATETIME      NULL,
        consent_at             DATETIME      NULL,
        created_at             DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at             DATETIME      NULL ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_svcsub_user (user_id),
        INDEX idx_svcsub_stripe (stripe_subscription_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} else {
    echo "- service_subscriptions vorhanden\n";
}

if (!$tableExists('service_subscription_payments')) {
    $run("CREATE TABLE service_subscription_payments (
        id                   INT AUTO_INCREMENT PRIMARY KEY,
        subscription_id      INT           NOT NULL,
        user_id              VARCHAR(50)   NULL,
        stripe_invoice_id    VARCHAR(64)   NOT NULL,
        amount               DECIMAL(10,2) NOT NULL,
        status               VARCHAR(20)   NOT NULL,
        paid_at              DATETIME      NULL,
        haben_invoice_id     VARCHAR(64)   NULL,
        haben_invoice_number VARCHAR(64)   NULL,
        receipt_link         TEXT          NULL,
        created_at           DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE INDEX uniq_svcpay_stripe_invoice (stripe_invoice_id),
        INDEX idx_svcpay_subscription (subscription_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} else {
    echo "- service_subscription_payments vorhanden\n";
}

echo "\nFertig. Danach den Katalog einspielen: php scripts/services-katalog.php --dry-run\n";

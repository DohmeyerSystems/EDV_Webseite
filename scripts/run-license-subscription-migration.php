<?php
/**
 * Migration: Software-Lizenzen im Monatsabo (Statusseite und spätere Produkte)
 *
 * Legt an:
 *  - license_subscriptions / license_subscription_payments: das Stripe-Abo hinter einer Lizenz (Typ license in
 *    includes/subscriptions.php)
 *  - license_releases: Versionen eines Produkts zum Herunterladen, Dateien unter uploads/releases/
 *  - license_binding_changes: Wechsel von Domain/IP durch den Kunden (Grenze je 30 Tage)
 *  - das Lizenzprodukt statuspage für 19,00 € im Monat (ändern unter /admin/licenses/products; ohne Preis ist es
 *    nicht bestellbar)
 * Dazu bekommen licenses die Spalte subscription_id. Idempotent, läuft auf MySQL und MariaDB.
 *
 * Usage: php scripts/run-license-subscription-migration.php [--dry-run]
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Nur über die Kommandozeile.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/LicenseService.php';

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
$run = function (string $sql, array $params = []) use ($pdo, $dryRun): void {
    echo ($dryRun ? '  [dry-run] ' : '  ') . preg_replace('/\s+/', ' ', $sql) . "\n";
    if (!$dryRun) {
        $pdo->prepare($sql)->execute($params);
    }
};

echo "Migration Lizenz-Abos (Datenbank $schema)" . ($dryRun ? ' – Probelauf' : '') . "\n\n";

// license_products, licenses, license_activations legt LicenseService selbst an
if (!$dryRun) {
    new LicenseService($pdo);
}

$tables = [
    'license_subscriptions' => "CREATE TABLE license_subscriptions (
        id                     INT AUTO_INCREMENT PRIMARY KEY,
        user_id                VARCHAR(255)  NOT NULL,
        product_id             INT           NOT NULL,
        license_id             INT           NULL,
        monthly_price          DECIMAL(10,2) NOT NULL,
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
        INDEX idx_licsub_user (user_id),
        INDEX idx_licsub_license (license_id),
        INDEX idx_licsub_stripe (stripe_subscription_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    'license_subscription_payments' => "CREATE TABLE license_subscription_payments (
        id                   INT AUTO_INCREMENT PRIMARY KEY,
        subscription_id      INT           NOT NULL,
        user_id              VARCHAR(255)  NULL,
        stripe_invoice_id    VARCHAR(64)   NOT NULL,
        amount               DECIMAL(10,2) NOT NULL,
        status               VARCHAR(20)   NOT NULL,
        paid_at              DATETIME      NULL,
        haben_invoice_id     VARCHAR(64)   NULL,
        haben_invoice_number VARCHAR(64)   NULL,
        receipt_link         TEXT          NULL,
        created_at           DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE INDEX uniq_licpay_stripe_invoice (stripe_invoice_id),
        INDEX idx_licpay_subscription (subscription_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    'license_releases' => "CREATE TABLE license_releases (
        id           INT AUTO_INCREMENT PRIMARY KEY,
        product_id   INT           NOT NULL,
        version      VARCHAR(32)   NOT NULL,
        file_path    VARCHAR(255)  NOT NULL,
        file_name    VARCHAR(255)  NOT NULL,
        file_size    BIGINT        NOT NULL,
        sha256       CHAR(64)      NOT NULL,
        changelog    TEXT          NULL,
        published    TINYINT(1)    NOT NULL DEFAULT 1,
        created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE INDEX uniq_release_version (product_id, version),
        INDEX idx_release_product (product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    'license_binding_changes' => "CREATE TABLE license_binding_changes (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        license_id  INT           NOT NULL,
        user_id     VARCHAR(255)  NULL,
        old_domain  VARCHAR(255)  NULL,
        new_domain  VARCHAR(255)  NULL,
        old_ips     TEXT          NULL,
        new_ips     TEXT          NULL,
        created_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_bindchg_license (license_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];
foreach ($tables as $table => $ddl) {
    if ($tableExists($table)) {
        echo "- $table vorhanden\n";
        continue;
    }
    $run($ddl);
}

if ($tableExists('licenses') && !$columnExists('licenses', 'subscription_id')) {
    $run('ALTER TABLE licenses ADD COLUMN subscription_id INT NULL, ADD INDEX idx_licenses_subscription (subscription_id)');
} else {
    echo "- licenses.subscription_id vorhanden\n";
}

if (!$exists('SELECT 1 FROM license_products WHERE slug = ?', ['statuspage'])) {
    $run("INSERT INTO license_products (name, slug, description, type, price_monthly, active) VALUES (?, ?, ?, 'software', 19.00, 1)",
        ['Statusseite', 'statuspage', 'Statusseiten-Software zum Selbsthosten, Lizenz im Monatsabo']);
} elseif ($exists('SELECT 1 FROM license_products WHERE slug = ? AND price_monthly IS NULL', ['statuspage'])) {
    // Nur ein fehlender Preis wird gesetzt; einen im Admin geänderten Preis lässt die Migration stehen
    $run("UPDATE license_products SET price_monthly = 19.00 WHERE slug = 'statuspage' AND price_monthly IS NULL");
} else {
    echo "- Produkt statuspage vorhanden\n";
}

echo "\nFertig. Preis ändern unter /admin/licenses/products, Versionen hochladen unter /admin/licenses/releases.\n";

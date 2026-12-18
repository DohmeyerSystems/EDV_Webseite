<?php
/**
 * Tabelle für HostDesk-Lizenzanfragen anlegen bzw. nachziehen.
 * Wird vom öffentlichen Formular (pages/hostdesk.php) genutzt, damit die
 * Anfrage auch auf einem frischen Server funktioniert – vorher fehlten dort
 * die Spalten street/zip/city/country, die das INSERT benötigt.
 * Spalten entsprechen pages/admin/licenses.php.
 */
function ensureHostdeskLicenseRequestsTable(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS `hostdesk_license_requests` (
        `id`              INT AUTO_INCREMENT PRIMARY KEY,
        `name`            VARCHAR(255) NOT NULL,
        `email`           VARCHAR(255) NOT NULL,
        `company`         VARCHAR(255) NULL,
        `domain`          VARCHAR(255) NOT NULL,
        `package`         VARCHAR(20)  NOT NULL DEFAULT 'hostdesk',
        `street`          VARCHAR(255) NULL,
        `zip`             VARCHAR(20)  NULL,
        `city`            VARCHAR(100) NULL,
        `country`         VARCHAR(5)   NULL DEFAULT 'DE',
        `message`         TEXT NULL,
        `status`          ENUM('new','contacted','approved','rejected') NOT NULL DEFAULT 'new',
        `subscription_id` INT NULL,
        `approved_at`     TIMESTAMP NULL,
        `created_at`      TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Ältere Tabellen ergänzen (Adressspalten, Paket)
    $wanted = [
        'street'          => "ADD COLUMN `street` VARCHAR(255) NULL AFTER `company`",
        'zip'             => "ADD COLUMN `zip` VARCHAR(20) NULL AFTER `street`",
        'city'            => "ADD COLUMN `city` VARCHAR(100) NULL AFTER `zip`",
        'country'         => "ADD COLUMN `country` VARCHAR(5) NULL DEFAULT 'DE' AFTER `city`",
        'subscription_id' => "ADD COLUMN `subscription_id` INT NULL",
        'approved_at'     => "ADD COLUMN `approved_at` TIMESTAMP NULL",
        // Paket aus hostdeskPackages(): hostdesk oder bundle (mit Statusseite)
        'package'         => "ADD COLUMN `package` VARCHAR(20) NOT NULL DEFAULT 'hostdesk' AFTER `domain`",
    ];
    hostdeskAddMissingColumns($pdo, 'hostdesk_license_requests', $wanted);
}

/**
 * Spalten an hostdesk_subscriptions (Tabelle legt pages/admin/licenses.php an):
 * Paket und Lizenz der Statusseite; Bereitstellung der Instanz (includes/hostdesk-provisioning.php, automatisch:
 * includes/hostdesk-instance.php);
 * Kündigung zum Periodenende, damit die Meldung an mich nur einmal kommt.
 */
function ensureHostdeskSubscriptionColumns(PDO $pdo): void
{
    hostdeskAddMissingColumns($pdo, 'hostdesk_subscriptions', [
        'package'              => "ADD COLUMN `package` VARCHAR(20) NOT NULL DEFAULT 'hostdesk' AFTER `domain`",
        'status_license_key'   => "ADD COLUMN `status_license_key` VARCHAR(64) NULL",
        'instance_url'         => "ADD COLUMN `instance_url` VARCHAR(255) NULL",
        'install_code'         => "ADD COLUMN `install_code` VARCHAR(255) NULL",
        'provision_note'       => "ADD COLUMN `provision_note` TEXT NULL",
        'provisioned_at'       => "ADD COLUMN `provisioned_at` DATETIME NULL",
        'access_sent_at'       => "ADD COLUMN `access_sent_at` DATETIME NULL",
        'cancel_at_period_end' => "ADD COLUMN `cancel_at_period_end` TINYINT(1) NOT NULL DEFAULT 0",
        // Automatische Bereitstellung auf Plesk (includes/hostdesk-instance.php)
        'provision_status'     => "ADD COLUMN `provision_status` VARCHAR(20) NULL",
        'provision_step'       => "ADD COLUMN `provision_step` VARCHAR(20) NULL",
        'provision_error'      => "ADD COLUMN `provision_error` TEXT NULL",
        'provision_attempts'   => "ADD COLUMN `provision_attempts` INT NOT NULL DEFAULT 0",
        'provision_next_at'    => "ADD COLUMN `provision_next_at` DATETIME NULL",
        'provision_secrets'    => "ADD COLUMN `provision_secrets` TEXT NULL",
        'plesk_domain_id'      => "ADD COLUMN `plesk_domain_id` INT NULL",
        'db_host'              => "ADD COLUMN `db_host` VARCHAR(255) NULL",
        'db_name'              => "ADD COLUMN `db_name` VARCHAR(64) NULL",
        'db_user'              => "ADD COLUMN `db_user` VARCHAR(64) NULL",
        'dns_mail_sent_at'     => "ADD COLUMN `dns_mail_sent_at` DATETIME NULL",
        'cron_done_at'         => "ADD COLUMN `cron_done_at` DATETIME NULL",
    ]);
}

/** Fehlende Spalten anhängen; $wanted: Spaltenname => ALTER-Teil */
function hostdeskAddMissingColumns(PDO $pdo, string $table, array $wanted): void
{
    $stmt = $pdo->prepare("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
    $stmt->execute([$table]);
    $existing = $stmt->fetchAll(PDO::FETCH_COLUMN);
    foreach ($wanted as $col => $ddl) {
        if (!in_array($col, $existing, true)) {
            $pdo->exec("ALTER TABLE `$table` $ddl");
        }
    }
}

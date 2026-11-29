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

    // Ältere Tabellen (ohne Adressspalten) ergänzen
    $existing = $pdo->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hostdesk_license_requests'")
                    ->fetchAll(PDO::FETCH_COLUMN);
    $wanted = [
        'street'          => "ADD COLUMN `street` VARCHAR(255) NULL AFTER `company`",
        'zip'             => "ADD COLUMN `zip` VARCHAR(20) NULL AFTER `street`",
        'city'            => "ADD COLUMN `city` VARCHAR(100) NULL AFTER `zip`",
        'country'         => "ADD COLUMN `country` VARCHAR(5) NULL DEFAULT 'DE' AFTER `city`",
        'subscription_id' => "ADD COLUMN `subscription_id` INT NULL",
        'approved_at'     => "ADD COLUMN `approved_at` TIMESTAMP NULL",
    ];
    foreach ($wanted as $col => $ddl) {
        if (!in_array($col, $existing, true)) {
            $pdo->exec("ALTER TABLE `hostdesk_license_requests` $ddl");
        }
    }
}

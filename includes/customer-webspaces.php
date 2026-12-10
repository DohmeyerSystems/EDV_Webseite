<?php
/**
 * Webspaces im Kundenbereich: Status und Kurzzeile, gemeinsam für Liste und Verwaltung
 */
require_once __DIR__ . '/products.php';
require_once __DIR__ . '/subscriptions.php';   // webspacePaidUntil(), webspaceEnd()

/** Zugangsdaten liegen vor, sobald Plesk den Webspace angelegt hat; vorher richte ich ihn von Hand ein */
function webspaceIsReady(array $sub): bool
{
    return ($sub['status'] ?? '') === 'active' && !empty($sub['plesk_username']);
}

/** @return array{0: string, 1: string} Text und ds-status-Modifier */
function webspaceStatus(array $sub): array
{
    $status = $sub['status'] ?? '';
    if (in_array($status, ['active', 'suspended'], true) && !empty($sub['cancelled_at'])) {
        $until = webspacePaidUntil($sub);
        return [$until ? 'Gekündigt zum ' . formatDate($until) : 'Gekündigt', 'ds-status--muted'];
    }
    if ($status === 'active') {
        return webspaceIsReady($sub) ? ['Aktiv', 'ds-status--ok'] : ['Wird eingerichtet', 'ds-status--open'];
    }
    return [
        'pending_payment' => ['Zahlung offen', 'ds-status--open'],
        'suspended'       => ['Gesperrt', 'ds-status--danger'],
        'cancelled'       => ['Gekündigt', 'ds-status--muted'],
    ][$status] ?? [ucfirst($status), 'ds-status--muted'];
}

/** Kurzzeile: Paket, Preis und das nächste Datum, das für den Kunden zählt */
function webspaceMeta(array $sub): string
{
    $parts = [($sub['package_name'] ?: ucfirst((string) $sub['package'])) . ' · ' . formatPrice((float) $sub['monthly_price']) . ' im Monat'];
    $status = $sub['status'] ?? '';
    if ($status === 'cancelled' && !empty($sub['cancelled_at'])) {
        $parts[] = 'gekündigt am ' . formatDate($sub['cancelled_at']);
    } elseif ($status === 'active' && !empty($sub['cancelled_at']) && webspacePaidUntil($sub)) {
        $parts[] = 'läuft bis ' . formatDate(webspacePaidUntil($sub));
    } elseif ($status === 'active' && !empty($sub['next_billing_date'])) {
        $parts[] = 'nächste Abbuchung am ' . formatDate($sub['next_billing_date']);
    } elseif (!empty($sub['created_at'])) {
        $parts[] = 'bestellt am ' . formatDate($sub['created_at']);
    }
    return implode(' · ', $parts);
}

/** Leistungsmerkmale eines Pakets als Liste [Bezeichnung => Wert] */
function webspaceFeatures(string $slug): array
{
    $p = WEBSPACE_PACKAGES[$slug] ?? null;
    if (!$p) {
        return [];
    }
    return [
        'Speicher'      => $p['storage_gb'] . ' GB',
        'Domains'       => (string) $p['domains'],
        'Subdomains'    => $p['subdomains'] < 0 ? 'unbegrenzt' : (string) $p['subdomains'],
        'Datenbanken'   => (string) $p['databases'],
        'E-Mail-Konten' => (string) $p['email_accounts'],
        'FTP-Zugänge'   => (string) $p['ftp_users'],
    ];
}

/** Tabellen anlegen, falls noch nie ein Webspace bestellt wurde (idempotent, wie in pages/admin/webspace.php) */
function webspaceEnsureTables(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS webspace_subscriptions (
        id                  INT AUTO_INCREMENT PRIMARY KEY,
        user_id             VARCHAR(50) NOT NULL,
        package             VARCHAR(20)  NOT NULL,
        package_name        VARCHAR(100) NOT NULL,
        domain              VARCHAR(255) NOT NULL,
        monthly_price       DECIMAL(10,2) NOT NULL,
        status              ENUM('pending_payment','active','suspended','cancelled') DEFAULT 'pending_payment',
        plesk_client_id     VARCHAR(100) NULL,
        plesk_sub_id        VARCHAR(100) NULL,
        plesk_username      VARCHAR(100) NULL,
        plesk_password      VARCHAR(255) NULL,
        plesk_ftp_login     VARCHAR(100) NULL,
        plesk_ftp_password  VARCHAR(255) NULL,
        stripe_customer_id  VARCHAR(64) NULL,
        stripe_subscription_id VARCHAR(64) NULL,
        current_period_start DATE NULL,
        current_period_end  DATE NULL,
        legacy_link_sent_at DATETIME NULL,
        next_billing_date   DATE NULL,
        cancelled_at        DATETIME NULL,
        created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS webspace_payments (
        id                  INT AUTO_INCREMENT PRIMARY KEY,
        subscription_id     INT NOT NULL,
        user_id             VARCHAR(50) NOT NULL,
        stripe_invoice_id   VARCHAR(64) NULL,
        amount              DECIMAL(10,2) NOT NULL,
        status              VARCHAR(50) NOT NULL DEFAULT 'pending',
        lexware_invoice_id  VARCHAR(255) NULL,
        haben_invoice_id    VARCHAR(64) NULL,
        haben_invoice_number VARCHAR(64) NULL,
        paid_at             DATETIME NULL,
        created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

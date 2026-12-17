<?php
/**
 * Preise und Umfang der Hosting-Produkte an einer Stelle: Produktseiten, Bestellung und Startseite lesen von hier.
 * Vorher standen die Webspace-Pakete doppelt (Produktseite und Bestellung) und die Startseite hatte eigene Zahlen.
 */

/** Webspace-Reselling läuft auf einer eigenen Seite; alle Links (Menü, Footer, Startseite) zeigen dorthin */
const RESELLER_SITE_URL = 'https://dohmeyer-reseller.de';

/** Eigene Statusseite (läuft mit der Statusseiten-Software); /status und /admin/status leiten dorthin */
const STATUS_PAGE_URL = 'https://status.dohmeyer-systems.de';

/** Webspace-Pakete, Schlüssel = slug; plesk_plan ist der Serviceplan in Plesk */
const WEBSPACE_PACKAGES = [
    'starter' => [
        'slug'           => 'starter',
        'name'           => 'Starter',
        'price'          => 2.49,
        'storage_gb'     => 10,
        'domains'        => 2,
        'subdomains'     => 25,
        'databases'      => 1,
        'email_accounts' => 1,
        'ftp_users'      => 5,
        'plesk_plan'     => 'Starter',
        'color'          => 'blue',
        'popular'        => false,
    ],
    'medium' => [
        'slug'           => 'medium',
        'name'           => 'Medium',
        'price'          => 4.49,
        'storage_gb'     => 20,
        'domains'        => 4,
        'subdomains'     => 50,
        'databases'      => 5,
        'email_accounts' => 3,
        'ftp_users'      => 10,
        'plesk_plan'     => 'Medium',
        'color'          => 'purple',
        'popular'        => true,
    ],
    'business' => [
        'slug'           => 'business',
        'name'           => 'Business',
        'price'          => 8.49,
        'storage_gb'     => 30,
        'domains'        => 10,
        'subdomains'     => -1,
        'databases'      => 10,
        'email_accounts' => 10,
        'ftp_users'      => 25,
        'plesk_plan'     => 'Business',
        'color'          => 'orange',
        'popular'        => false,
    ],
];

/** Reseller-Pakete (Plesk-Reseller); Preise wie auf dohmeyer-reseller.de, die Startseite zeigt den günstigsten */
const RESELLING_PLANS = [
    [
        'name'      => 'Starter Reseller',
        'price'     => 14.99,
        'storage'   => 50,
        'slots'     => 10,
        'domains'   => 25,
        'color'     => 'blue',
        'popular'   => false,
        'features'  => [
            '50 GB SSD Speicher gesamt',
            'Bis zu 10 Hosting-Accounts',
            '25 Domains verwaltbar',
            'Plesk Reseller-Zugang',
            'Weiterverkauf mit eigenem Branding',
            'Technischer Support inklusive',
        ],
    ],
    [
        'name'      => 'Business Reseller',
        'price'     => 24.99,
        'storage'   => 150,
        'slots'     => 30,
        'domains'   => 100,
        'color'     => 'purple',
        'popular'   => true,
        'features'  => [
            '150 GB SSD Speicher gesamt',
            'Bis zu 30 Hosting-Accounts',
            '100 Domains verwaltbar',
            'Plesk Reseller-Zugang',
            'White-Label Branding',
            'Prioritäts-Support',
            'Eigene Nameserver möglich',
        ],
    ],
    [
        'name'      => 'Pro Reseller',
        'price'     => 39.99,
        'storage'   => 400,
        'slots'     => -1,
        'domains'   => -1,
        'color'     => 'orange',
        'popular'   => false,
        'features'  => [
            '400 GB SSD Speicher gesamt',
            'Unbegrenzte Hosting-Accounts',
            'Unbegrenzte Domains',
            'Plesk Reseller-Zugang (voll)',
            'Vollständiges White-Label',
            'Dedizierter Ansprechpartner',
            'Eigene Nameserver inklusive',
            'WHMCS-Integration möglich',
        ],
    ],
];

/** HostDesk-Lizenz je Monat */
const HOSTDESK_MONTHLY_PRICE = 30.00;
/** HostDesk mit Lizenz der Statusseite (Slug statuspage) je Monat */
const HOSTDESK_BUNDLE_PRICE = 45.00;

/** Pakete im Anfrageformular auf /hostdesk; der Schlüssel steht in hostdesk_license_requests.package */
function hostdeskPackages(): array
{
    return [
        'hostdesk' => ['label' => 'HostDesk', 'price' => HOSTDESK_MONTHLY_PRICE],
        'bundle'   => ['label' => 'HostDesk + Statusseite', 'price' => HOSTDESK_BUNDLE_PRICE],
    ];
}

/** Paket zu einem gespeicherten Schlüssel; Unbekanntes und alte Anfragen ohne Paket gelten als HostDesk allein */
function hostdeskPackage(?string $key): array
{
    $packages = hostdeskPackages();
    $key = isset($packages[$key ?? '']) ? $key : 'hostdesk';
    return ['key' => $key] + $packages[$key];
}

/** Günstigster Monatspreis einer Liste von Paketen */
function productCheapest(array $packages): float
{
    return (float) min(array_column($packages, 'price'));
}

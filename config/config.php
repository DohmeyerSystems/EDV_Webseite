<?php
// Umgebungsvariablen aus der .env im Hauptverzeichnis. Fester Pfad, nicht relativ: Direkt aufgerufene Skripte
// (api/*.php, api/webhook/stripe.php, Cronjobs) laufen in ihrem eigenen Verzeichnis und fanden die .env sonst nicht.
$envFile = dirname(__DIR__) . '/.env';
if (is_readable($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
        list($name, $value) = explode('=', $line, 2);
        $name = trim(preg_replace('/^export\s+/', '', trim($name)));
        $value = trim($value);
        // Wert in Anführungszeichen: "…" oder '…'
        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && substr($value, -1) === $value[0]) {
            $value = substr($value, 1, -1);
        }
        if (!array_key_exists($name, $_SERVER) && !array_key_exists($name, $_ENV)) {
            putenv(sprintf('%s=%s', $name, $value));
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}

// Plesk Obsidian configuration (Webspace Hosting)
//define('PLESK_HOST',     $_ENV['PLESK_HOST']     ?? 'https://vweb01.hostdesk.eu:8443');  // e.g. https://plesk.example.com:8443
//define('PLESK_USERNAME', $_ENV['PLESK_USERNAME'] ?? 'admin');
//define('PLESK_API_KEY',  $_ENV['PLESK_API_KEY']  ?? '');  // Admin password or secret key
//define('WEBSPACE_SUBDOMAIN_BASE', $_ENV['WEBSPACE_SUBDOMAIN_BASE'] ?? 'dohmeyer-systems.de');

// Load from JSON file if exists (Admin Panel settings), otherwise use .env
$pleskConfigFile = __DIR__ . '/plesk-config.json';
if (file_exists($pleskConfigFile)) {
    $pleskConfig = json_decode(file_get_contents($pleskConfigFile), true);
    define('PLESK_HOST',              $pleskConfig['host']             ?? '');
    define('PLESK_API_KEY',           $pleskConfig['api_key']          ?? '');
    define('WEBSPACE_SUBDOMAIN_BASE', $pleskConfig['subdomain_base']   ?? 'dohmeyer-systems.de');
} else {
    $pleskConfig = [];
    define('PLESK_HOST',              $_ENV['PLESK_HOST']              ?? '');
    define('PLESK_API_KEY',           $_ENV['PLESK_API_KEY']           ?? '');
    define('WEBSPACE_SUBDOMAIN_BASE', $_ENV['WEBSPACE_SUBDOMAIN_BASE'] ?? 'dohmeyer-systems.de');
}
// HostDesk-Instanzen auf demselben Plesk (includes/hostdesk-instance.php); einstellbar unter Admin → Lizenzen → HostDesk
define('PLESK_SERVER_IP',          (string) ($pleskConfig['server_ip'] ?? $_ENV['PLESK_SERVER_IP'] ?? ''));
define('HOSTDESK_PLESK_PLAN',      (string) ($pleskConfig['hostdesk_plan'] ?? $_ENV['HOSTDESK_PLESK_PLAN'] ?? 'HostDesk'));
define('HOSTDESK_AUTO_PROVISION',  (bool) ($pleskConfig['hostdesk_auto'] ?? filter_var($_ENV['HOSTDESK_AUTO_PROVISION'] ?? true, FILTER_VALIDATE_BOOLEAN)));
// TLS-Zertifikat von Plesk prüfen (Standard). Nur abschalten, wenn Plesk ein selbst signiertes Zertifikat hat:
// Ohne Prüfung kann sich jemand im Netz dazwischen setzen und den API-Schlüssel (Admin-Rechte auf Plesk) mitlesen.
define('PLESK_VERIFY_TLS',         filter_var($pleskConfig['verify_tls'] ?? $_ENV['PLESK_VERIFY_TLS'] ?? true, FILTER_VALIDATE_BOOLEAN));

// Site configuration
define('SITE_NAME', 'Dohmeyer Systems');
define('SITE_URL', $_ENV['SITE_URL'] ?? 'https://dohmeyer-systems.de');
define('SITE_EMAIL', 'vertrieb@dohmeyer-systems.de');
// Telefon: Anzeige nach DIN 5008, für tel:-Links ohne Leerzeichen
define('SITE_PHONE', '+49 5074 3010773');
define('SITE_PHONE_TEL', '+4950743010773');

// Database configuration
define('DB_HOST', $_ENV['MYSQL_HOST'] ?? 'localhost');
define('DB_NAME', $_ENV['MYSQL_DATABASE'] ?? 'dohmeyer_systems');
define('DB_USER', $_ENV['MYSQL_USER'] ?? 'root');
define('DB_PASS', $_ENV['MYSQL_PASSWORD'] ?? '');
define('DB_PORT', $_ENV['MYSQL_PORT'] ?? '3306');

// Session configuration
define('SESSION_SECRET', $_ENV['SESSION_SECRET'] ?? '');

// Stripe (ersetzt Mollie) – siehe includes/StripeService.php und includes/payments.php
// STRIPE_SECRET_KEY: geheimer oder eingeschränkter Schlüssel (sk_live_… / rk_live_…; zum Testen sk_test_…)
// STRIPE_WEBHOOK_SECRET: Signatur-Geheimnis des Webhook-Endpunkts /api/webhook/stripe.php (whsec_…)
define('STRIPE_SECRET_KEY', $_ENV['STRIPE_SECRET_KEY'] ?? '');
define('STRIPE_WEBHOOK_SECRET', $_ENV['STRIPE_WEBHOOK_SECRET'] ?? '');
// Nur für lokale Tests mit stripe-mock (z. B. http://localhost:12111); leer = https://api.stripe.com
define('STRIPE_API_BASE', $_ENV['STRIPE_API_BASE'] ?? '');
// Geheimnis für die Zahlungslinks in E-Mails (/api/stripe-pay.php); leer = vom Stripe-Schlüssel abgeleitet
define('PAYMENT_LINK_SECRET', $_ENV['PAYMENT_LINK_SECRET'] ?? '');

// Cron job secret for external HTTP calls
define('CRON_SECRET', $_ENV['CRON_SECRET'] ?? '');

// GitHub API (for private repo access, e.g. HostDesk changelog)
define('GITHUB_API_TOKEN', $_ENV['GITHUB_API_TOKEN'] ?? '');

// Buchhaltung „Haben“ (ersetzt Lexware Office) – siehe includes/HabenService.php
// HABEN_API_URL: z. B. https://haben.dohmeyer-systems.de/api/v1
// HABEN_API_TOKEN: API-Token aus Haben (Rechte: kontakte:schreiben, rechnungen:festschreiben, angebote:festschreiben,
//                  angebote:versenden, rechnungen:versenden)
define('HABEN_API_URL', rtrim($_ENV['HABEN_API_URL'] ?? '', '/'));
define('HABEN_API_TOKEN', $_ENV['HABEN_API_TOKEN'] ?? '');
// Steuersatz der Positionen in Basispunkten: 0 als Kleinunternehmer (§ 19 UStG), 1900 bei 19 % USt
define('HABEN_TAX_RATE', (int) ($_ENV['HABEN_TAX_RATE'] ?? 0));
// Preise der Website netto oder brutto (nur relevant bei Steuersatz > 0)
define('HABEN_PRICE_MODE', ($_ENV['HABEN_PRICE_MODE'] ?? 'netto') === 'brutto' ? 'brutto' : 'netto');
// Standard-Stundensatz in Euro für Angebote (im Formular vorbelegt, je Angebot änderbar); netto oder brutto wie HABEN_PRICE_MODE
define('QUOTE_HOURLY_RATE', (float) str_replace(',', '.', $_ENV['QUOTE_HOURLY_RATE'] ?? '0'));

// Domains über Skrime (includes/SkrimeService.php, includes/domains.php): API-Schlüssel aus dem Skrime-Konto.
// Ohne Schlüssel funktionieren nur Suche und Preise; bestellt wird erst nach der Freigabe im Admin.
define('SKRIME_API_KEY', $_ENV['SKRIME_API_KEY'] ?? '');
define('SKRIME_API_URL', rtrim($_ENV['SKRIME_API_URL'] ?? 'https://skrime.eu/api', '/'));

// Verträge zum Unterschreiben über DocuSeal (selbst betrieben) – siehe includes/contract-documents.php und tools/docuseal/README.md
// DOCUSEAL_URL: z. B. https://sign.dohmeyer-systems.de · DOCUSEAL_API_TOKEN: unter /settings/api in DocuSeal
// DOCUSEAL_TEMPLATE_ID: ID der Vorlage „Wartungsvertrag“ (Zahl in der Adresse der Vorlage)
// DOCUSEAL_WEBHOOK_SECRET: Wert des Headers X-Docuseal-Secret, den DocuSeal unter /settings/webhooks mitschickt (leer = keine Prüfung;
//                          die Website holt den Stand ohnehin selbst über die API, der Inhalt der Meldung zählt nicht)
// DOCUSEAL_PROVIDER_EMAIL: Adresse der Rolle „Dohmeyer Systems“ (leer = ADMIN_EMAIL)
// DOCUSEAL_PROVIDER_SIGNATURE: Pfad zu einem PNG Ihrer Unterschrift. Gesetzt: Standardpakete unterschreibt die Website für Sie.
//                              Leer: Sie bekommen jeden Vertrag von DocuSeal per Mail und unterschreiben zuerst.
// DOCUSEAL_PROVIDER_PLACE / DOCUSEAL_PROVIDER_PHONE: Ort neben Ihrer Unterschrift, Telefon im Leistungsschein (leer = SITE_PHONE)
define('DOCUSEAL_URL', rtrim($_ENV['DOCUSEAL_URL'] ?? '', '/'));
define('DOCUSEAL_API_TOKEN', $_ENV['DOCUSEAL_API_TOKEN'] ?? '');
define('DOCUSEAL_TEMPLATE_ID', (int) ($_ENV['DOCUSEAL_TEMPLATE_ID'] ?? 0));
define('DOCUSEAL_WEBHOOK_SECRET', $_ENV['DOCUSEAL_WEBHOOK_SECRET'] ?? '');
define('DOCUSEAL_PROVIDER_EMAIL', $_ENV['DOCUSEAL_PROVIDER_EMAIL'] ?? '');
define('DOCUSEAL_PROVIDER_SIGNATURE', $_ENV['DOCUSEAL_PROVIDER_SIGNATURE'] ?? '');
define('DOCUSEAL_PROVIDER_PLACE', $_ENV['DOCUSEAL_PROVIDER_PLACE'] ?? 'Neustadt am Rübenberge');
define('DOCUSEAL_PROVIDER_PHONE', ($_ENV['DOCUSEAL_PROVIDER_PHONE'] ?? '') !== '' ? $_ENV['DOCUSEAL_PROVIDER_PHONE'] : SITE_PHONE);

// Discord Webhook configuration
define('ADMIN_EMAIL', $_ENV['ADMIN_EMAIL'] ?? 'vertrieb@dohmeyer-systems.de');
define('DISCORD_WEBHOOK_URL', $_ENV['DISCORD_WEBHOOK_URL'] ?? '');

// Pterodactyl Panel configuration (Discord Bot Hosting)
define('PTERODACTYL_PANEL_URL', $_ENV['PTERODACTYL_PANEL_URL'] ?? 'https://game01.dohmeyer-systems.de');
define('PTERODACTYL_API_KEY', $_ENV['PTERODACTYL_API_KEY'] ?? ''); // Application API key
define('PTERODACTYL_CLIENT_API_KEY', $_ENV['PTERODACTYL_CLIENT_API_KEY'] ?? ''); // Client API key (optional)
define('PTERODACTYL_DEFAULT_LOCATION_ID', $_ENV['PTERODACTYL_DEFAULT_LOCATION_ID'] ?? 1);
define('PTERODACTYL_DEFAULT_NEST_ID', $_ENV['PTERODACTYL_DEFAULT_NEST_ID'] ?? 5); // Nest ID for bot eggs
// TLS-Zertifikat der Wings-Knoten beim Datei-Upload prüfen; nur bei selbst signiertem Zertifikat abschalten
define('PTERODACTYL_WINGS_VERIFY_TLS', filter_var($_ENV['PTERODACTYL_WINGS_VERIFY_TLS'] ?? true, FILTER_VALIDATE_BOOLEAN));

// SMTP Email configuration
// Load from JSON file if exists (Admin Panel settings), otherwise use .env
$smtpConfigFile = __DIR__ . '/smtp-config.json';
if (file_exists($smtpConfigFile)) {
    $smtpConfig = json_decode(file_get_contents($smtpConfigFile), true);
    define('SMTP_HOST', $smtpConfig['host'] ?? 'smtp.office365.com');
    define('SMTP_PORT', $smtpConfig['port'] ?? 587);
    define('SMTP_USERNAME', $smtpConfig['username'] ?? '');
    define('SMTP_PASSWORD', $smtpConfig['password'] ?? '');
    define('SMTP_FROM_EMAIL', $smtpConfig['from_email'] ?? 'no-reply@dohmeyer-systems.de');
    define('SMTP_FROM_NAME', $smtpConfig['from_name'] ?? 'Dohmeyer-Systems');
    define('SMTP_ENCRYPTION', $smtpConfig['encryption'] ?? 'tls');
} else {
    define('SMTP_HOST', $_ENV['SMTP_HOST'] ?? 'smtp.office365.com');
    define('SMTP_PORT', $_ENV['SMTP_PORT'] ?? 587);
    define('SMTP_USERNAME', $_ENV['SMTP_USERNAME'] ?? '');
    define('SMTP_PASSWORD', $_ENV['SMTP_PASSWORD'] ?? '');
    define('SMTP_FROM_EMAIL', $_ENV['SMTP_FROM_EMAIL'] ?? 'no-reply@dohmeyer-systems.de');
    define('SMTP_FROM_NAME', $_ENV['SMTP_FROM_NAME'] ?? 'Dohmeyer-Systems');
    define('SMTP_ENCRYPTION', $_ENV['SMTP_ENCRYPTION'] ?? 'tls'); // 'tls' or 'ssl'
}

// Application settings
define('ENVIRONMENT', $_ENV['ENVIRONMENT'] ?? 'development');
define('DEBUG', ENVIRONMENT === 'development');

// Cloudflare Turnstile (bot protection for login/register)
// Site Key is public (used in HTML), Secret Key is private (server-side verify).
// Leave empty to disable Turnstile (e.g. local development).
define('TURNSTILE_SITE_KEY',   $_ENV['TURNSTILE_SITE_KEY']   ?? '0x4AAAAAADJBWhE0knA5TVS3');
define('TURNSTILE_SECRET_KEY', $_ENV['TURNSTILE_SECRET_KEY'] ?? '');

// Error reporting
if (DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// Timezone
date_default_timezone_set('Europe/Berlin');

// Sitzungscookie (nur wenn noch keine Sitzung läuft, index.php startet sie deshalb erst nach dieser Datei).
// Lebensdauer 0: Cookie endet mit dem Browser, wie bisher. Die früher hier gesetzten 7 Tage griffen nie, weil
//   index.php die Sitzung vor dieser Datei startete; länger angemeldet zu bleiben wäre eine neue Entscheidung.
// SameSite=Lax: Der Browser schickt das Cookie bei POST von fremden Seiten nicht mit (zusätzlich zum CSRF-Token).
// Secure nur bei HTTPS, damit eine Anmeldung über http (Entwicklung) nicht stumm scheitert.
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    ini_set('session.cookie_lifetime', 0);
    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_secure', $isHttps ? 1 : 0);
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.use_strict_mode', 1);
    ini_set('session.use_only_cookies', 1);
    unset($isHttps);
}

// Sicherheits-Header für jede PHP-Antwort (statische Dateien: .htaccess, ohne HSTS).
// Kein script-src in der CSP: viele Seiten haben Inline-Skripte und onclick-Handler. frame-ancestors/X-Frame-Options
// verhindern das Einbetten in fremde Seiten (Clickjacking); HSTS nur über HTTPS, ohne Subdomains.
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
        header('Strict-Transport-Security: max-age=31536000');
    }
}
?>
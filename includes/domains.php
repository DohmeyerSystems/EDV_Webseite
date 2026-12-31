<?php
/**
 * Domains über Skrime im Jahresabo.
 *
 * Ablauf:
 *  1. Der Kunde sucht unter /domains und bestellt im Kundenbereich (Registrierung oder Umzug mit Auth-Code).
 *     Inhaber ist der Kunde mit den Daten seines Kontos (Kundenart, Firma, Anschrift); die Daten werden mit der
 *     Bestellung festgehalten. Status pending_approval, Meldung an den Admin.
 *  2. Der Admin gibt frei (approved) oder lehnt ab (rejected) unter /admin/domains. Noch ist nichts bezahlt.
 *  3. Nach der Freigabe bezahlt der Kunde im Kundenbereich: Stripe-Abo mit jährlicher Abbuchung (Typ domain in
 *     includes/subscriptions.php). Jede bezahlte Periode gibt eine Rechnung in Haben.
 *  4. Erste Zahlung: Registrierung bei Skrime (domainRegister). Schlägt sie fehl, steht das Abo auf failed und der
 *     Admin bekommt eine Meldung; unter /admin/domains lässt sie sich wiederholen.
 *  5. Kündigung zum Ende des bezahlten Jahres (Kundenbereich oder /kuendigen). Endet das Stripe-Abo, meldet die
 *     Website dem Admin, die Domain bei Skrime auslaufen zu lassen. Wie Skrime Verlängerung und Löschung per API
 *     regelt, ist hier nicht belegt; deshalb bleibt dieser Schritt bewusst Handarbeit.
 *
 * Preise: Verkaufspreis je Endung im Admin (domain_tlds.price_yearly, netto oder brutto wie HABEN_PRICE_MODE).
 * Verkauft wird nur, was dort aktiv ist. Skrime nennt Einkaufspreise; manche Endungen sind nur im ersten Jahr
 * günstig (offer), maßgeblich für das Abo ist der Verlängerungspreis (renew).
 */
require_once __DIR__ . '/SkrimeService.php';
require_once __DIR__ . '/secret-box.php';
require_once __DIR__ . '/customer-type.php';

const DOMAIN_STATUSES = [
    'pending_approval' => 'Wartet auf Freigabe',
    'approved'         => 'Freigegeben, Zahlung offen',
    'rejected'         => 'Abgelehnt',
    'registering'      => 'Wird registriert',
    'failed'           => 'Registrierung fehlgeschlagen',
    'active'           => 'Aktiv',
    'past_due'         => 'Zahlung offen',
    'cancelled'        => 'Beendet',
    'withdrawn'        => 'Zurückgezogen',
];
/** Länder, für die die Website Inhaberdaten annimmt, mit Ländervorwahl für die Telefonnummer im Format von Skrime */
const DOMAIN_OWNER_COUNTRIES = ['DE' => '49', 'AT' => '43', 'CH' => '41', 'LU' => '352', 'NL' => '31', 'BE' => '32'];
/** Endungen, die die Suche ohne eigene Endung prüft (sofern im Admin aktiv) */
/** EU und EWR: nur deren Einwohner und Firmen dürfen .eu halten (Skrime lehnt sonst mit 400 ab) */
const DOMAIN_EU_EEA = ['AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT',
                       'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'IS', 'LI', 'NO'];
const DOMAIN_SEARCH_DEFAULT_TLDS = ['de', 'com', 'eu', 'net', 'org', 'at', 'ch', 'info'];
/** Verfügbarkeitsprüfungen je Sitzung in 10 Minuten */
const DOMAIN_SEARCH_LIMIT = 40;

function domainSkrime(?SkrimeService $use = null): SkrimeService
{
    static $svc = null;
    if ($use) {
        $svc = $use;
    }
    return $svc ??= new SkrimeService();
}

/** Tabellen anlegen (idempotent). domain_tlds gab es schon in der früheren Anbindung, mit denselben Spalten. */
function domainsEnsureTables(): void
{
    static $done = false;
    if ($done) return;
    $pdo = getDB()->getConnection();
    $pdo->exec("CREATE TABLE IF NOT EXISTS domain_tlds (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tld VARCHAR(63) NOT NULL UNIQUE,
        name VARCHAR(100) NULL,
        description VARCHAR(255) NULL,
        price_yearly DECIMAL(10,2) NOT NULL DEFAULT 0,
        price_transfer DECIMAL(10,2) NULL,
        price_renewal DECIMAL(10,2) NULL,
        category VARCHAR(50) NULL,
        popular TINYINT(1) NOT NULL DEFAULT 0,
        active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Die Tabelle aus der früheren Anbindung kann Spalten nicht haben, die die Website jetzt schreibt
    $have = array_column(getDB()->fetchAll("SELECT COLUMN_NAME FROM information_schema.COLUMNS
                                            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'domain_tlds'"), 'COLUMN_NAME');
    foreach (['description' => 'VARCHAR(255) NULL', 'popular' => 'TINYINT(1) NOT NULL DEFAULT 0', 'active' => 'TINYINT(1) NOT NULL DEFAULT 1',
              'created_at' => 'DATETIME NULL', 'updated_at' => 'DATETIME NULL'] as $column => $definition) {
        if ($have && !in_array($column, $have, true)) {
            $pdo->exec("ALTER TABLE domain_tlds ADD COLUMN `$column` $definition");
        }
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS domain_subscriptions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id VARCHAR(50) NOT NULL,
        domain VARCHAR(253) NOT NULL,
        tld VARCHAR(63) NOT NULL,
        action ENUM('register','transfer') NOT NULL DEFAULT 'register',
        auth_code TEXT NULL,
        owner_json TEXT NOT NULL,
        yearly_price DECIMAL(10,2) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pending_approval',
        accepted_at DATETIME NULL,
        approved_at DATETIME NULL,
        decided_by VARCHAR(50) NULL,
        reject_reason VARCHAR(500) NULL,
        skrime_order_id VARCHAR(64) NULL,
        registered_at DATETIME NULL,
        expires_at DATE NULL,
        last_error VARCHAR(500) NULL,
        skrime_auto_renew TINYINT(1) NOT NULL DEFAULT 0,
        stripe_subscription_id VARCHAR(64) NULL,
        stripe_customer_id VARCHAR(64) NULL,
        current_period_start DATE NULL,
        current_period_end DATE NULL,
        next_billing_date DATE NULL,
        cancel_at_period_end TINYINT(1) NOT NULL DEFAULT 0,
        cancelled_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_user (user_id),
        INDEX idx_domain (domain),
        INDEX idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Spalten, die nach dem ersten Hochladen dazugekommen sind
    $have = array_column(getDB()->fetchAll("SELECT COLUMN_NAME FROM information_schema.COLUMNS
                                            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'domain_subscriptions'"), 'COLUMN_NAME');
    if ($have && !in_array('skrime_auto_renew', $have, true)) {
        $pdo->exec("ALTER TABLE domain_subscriptions ADD COLUMN skrime_auto_renew TINYINT(1) NOT NULL DEFAULT 0 AFTER last_error");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS domain_subscription_payments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        subscription_id INT NOT NULL,
        user_id VARCHAR(50) NOT NULL,
        stripe_invoice_id VARCHAR(64) NOT NULL UNIQUE,
        amount DECIMAL(10,2) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'paid',
        paid_at DATETIME NULL,
        haben_invoice_id VARCHAR(64) NULL,
        haben_invoice_number VARCHAR(64) NULL,
        receipt_link VARCHAR(500) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_sub (subscription_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}

function domainStatusLabel(string $status): string
{
    return DOMAIN_STATUSES[$status] ?? $status;
}

// ── Preise ────────────────────────────────────────────────────────────────────

/** Aktive Endungen mit Verkaufspreis: [tld => Zeile], beliebte zuerst */
function domainActiveTlds(): array
{
    domainsEnsureTables();
    $out = [];
    foreach (getDB()->fetchAll("SELECT * FROM domain_tlds WHERE active = 1 AND price_yearly > 0 ORDER BY popular DESC, tld") as $row) {
        $out[$row['tld']] = $row;
    }
    return $out;
}

/** Jahrespreis einer Endung, null wenn sie nicht verkauft wird */
function domainYearlyPrice(string $tld): ?float
{
    $row = domainActiveTlds()[$tld] ?? null;
    return $row ? (float) $row['price_yearly'] : null;
}

// ── Suche ─────────────────────────────────────────────────────────────────────

/**
 * Domains zu einer Eingabe prüfen: mit Endung genau diese, ohne Endung der Name mit den Standard-Endungen.
 * Antwort: success, error, results: [{domain, tld, available, premium, price, orderable}]
 */
function domainSearch(string $query): array
{
    $query = strtolower(trim($query));
    $tlds  = domainActiveTlds();
    if ($query === '') {
        return ['success' => false, 'error' => 'Bitte einen Domainnamen eingeben.', 'results' => []];
    }
    $candidates = [];
    if (str_contains($query, '.')) {
        $domain = SkrimeService::normalizeDomain($query);
        if ($domain === '') {
            return ['success' => false, 'error' => 'Das ist kein gültiger Domainname. Erlaubt sind Buchstaben, Ziffern und Bindestriche.', 'results' => []];
        }
        $candidates[] = $domain;
    } else {
        $name = SkrimeService::normalizeDomain($query . '.de');
        if ($name === '') {
            return ['success' => false, 'error' => 'Das ist kein gültiger Domainname. Erlaubt sind Buchstaben, Ziffern und Bindestriche.', 'results' => []];
        }
        $label = substr($name, 0, -3);
        $wanted = array_values(array_intersect(DOMAIN_SEARCH_DEFAULT_TLDS, array_keys($tlds))) ?: array_slice(array_keys($tlds), 0, 6);
        foreach ($wanted as $tld) {
            $candidates[] = $label . '.' . $tld;
        }
    }
    if (!domainSearchAllowed(count($candidates))) {
        return ['success' => false, 'error' => 'Zu viele Abfragen in kurzer Zeit. Bitte versuchen Sie es in ein paar Minuten noch einmal.', 'results' => []];
    }
    $results = [];
    foreach ($candidates as $domain) {
        $tld   = SkrimeService::tldOf($domain, array_keys($tlds));
        $price = isset($tlds[$tld]) ? (float) $tlds[$tld]['price_yearly'] : null;
        $check = domainSkrime()->check($domain);
        if (!$check['success']) {
            $results[] = ['domain' => $domain, 'tld' => $tld, 'available' => null, 'premium' => false, 'price' => $price, 'orderable' => false];
            continue;
        }
        $results[] = [
            'domain'    => $domain,
            'tld'       => $tld,
            'available' => $check['available'],
            'premium'   => $check['premium'],
            'price'     => $price,
            // Premium-Domains haben einen eigenen Preis, den die Website nicht kennt: nur auf Anfrage
            'orderable' => $price !== null && !$check['premium'],
        ];
    }
    return ['success' => true, 'error' => null, 'results' => $results];
}

/** Einfache Begrenzung je Sitzung (die Prüfung bei Skrime ist kostenlos, soll aber nicht als offener Proxy dienen) */
function domainSearchAllowed(int $count): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return true;
    }
    $now = time();
    $log = array_filter($_SESSION['domain_checks'] ?? [], fn($t) => $t > $now - 600);
    if (count($log) + $count > DOMAIN_SEARCH_LIMIT) {
        $_SESSION['domain_checks'] = $log;
        return false;
    }
    $_SESSION['domain_checks'] = array_merge($log, array_fill(0, $count, $now));
    return true;
}

// ── Inhaber ───────────────────────────────────────────────────────────────────

/** Straße und Hausnummer trennen („Hauptstr. 12a“ → [Hauptstr., 12a]); ohne erkennbare Nummer [Straße, ''] */
function domainSplitStreet(string $street): array
{
    $street = trim(preg_replace('/\s+/u', ' ', $street));
    if (preg_match('/^(.*?\S)\s+(\d+\s?[a-zA-Z]?(?:\s?[-\/]\s?\d+\s?[a-zA-Z]?)?)$/u', $street, $m)) {
        return [$m[1], str_replace(' ', '', $m[2])];
    }
    return [$street, ''];
}

/** Telefonnummer im Format von Skrime (+49.5074123456); '' wenn sie nicht passt */
function domainNormalizePhone(string $phone, string $country): string
{
    $digits = preg_replace('/[^\d+]/', '', $phone);
    $prefix = DOMAIN_OWNER_COUNTRIES[$country] ?? '49';
    if (str_starts_with($digits, '00')) {
        $digits = '+' . substr($digits, 2);
    }
    if (str_starts_with($digits, '+')) {
        $rest = substr($digits, 1);
        foreach (array_unique(array_merge([$prefix], array_values(DOMAIN_OWNER_COUNTRIES))) as $cc) {
            if (str_starts_with($rest, $cc)) {
                $number = ltrim(substr($rest, strlen($cc)), '0');
                return strlen($number) >= 5 && strlen($number) <= 13 ? "+$cc.$number" : '';
            }
        }
        return '';
    }
    $number = ltrim($digits, '0');
    return ctype_digit($number) && strlen($number) >= 5 && strlen($number) <= 13 ? "+$prefix.$number" : '';
}

/**
 * Inhaberdaten aus dem Konto. Antwort: contact (Felder für Skrime), missing (fehlende Angaben, lesbar).
 * Telefon und Bundesland kennt das Konto nicht; sie kommen aus dem Bestellformular.
 */
function domainOwnerFromAccount(string $userId, string $phone = '', string $state = ''): array
{
    customerTypeEnsureColumns();
    $db   = getDB();
    $user = $db->fetch("SELECT * FROM users WHERE id = ?", [$userId]) ?: [];
    $addr = $db->fetch("SELECT * FROM user_billing_addresses WHERE user_id = ?", [$userId]) ?: [];
    [$street, $number] = domainSplitStreet((string) ($addr['street'] ?? ''));
    $country = strtoupper((string) ($addr['country'] ?? 'DE')) ?: 'DE';
    $business = ($user['customer_type'] ?? '') === 'business';
    $contact = [
        'company'   => $business ? trim((string) ($addr['company'] ?? '')) : '',
        'firstname' => trim((string) ($user['first_name'] ?? '')),
        'lastname'  => trim((string) ($user['last_name'] ?? '')),
        'street'    => $street,
        'number'    => $number,
        'postcode'  => trim((string) ($addr['zip'] ?? '')),
        'city'      => trim((string) ($addr['city'] ?? '')),
        // Skrime verlangt ein Bundesland; ohne Angabe der Ort (DENIC kennt kein Bundesland)
        'state'     => trim($state) !== '' ? mb_substr(trim($state), 0, 64) : trim((string) ($addr['city'] ?? '')),
        'country'   => $country,
        'email'     => trim((string) ($user['email'] ?? '')),
        'phone'     => domainNormalizePhone($phone, $country),
    ];
    $missing = [];
    foreach (['firstname' => 'Vorname', 'lastname' => 'Nachname', 'street' => 'Straße', 'number' => 'Hausnummer',
              'postcode' => 'PLZ', 'city' => 'Ort', 'email' => 'E-Mail'] as $field => $label) {
        if ($contact[$field] === '') $missing[] = $label;
    }
    if ($business && $contact['company'] === '') $missing[] = 'Firma';
    if (!isset(DOMAIN_OWNER_COUNTRIES[$country])) $missing[] = 'Land (nur DE, AT, CH, LU, NL, BE)';
    return ['contact' => $contact, 'missing' => $missing, 'business' => $business];
}

// ── Bestellen ─────────────────────────────────────────────────────────────────

/**
 * Bestellung anlegen (wartet auf Freigabe). $in: domain, action (register|transfer), auth_code, phone, state,
 * accept_terms und accept_start (AGB und Beginn vor Ende der Widerrufsfrist, wie bei den übrigen Abos).
 * Antwort: success, id, errors (Feld => Text)
 */
function domainCreateOrder(string $userId, array $in): array
{
    domainsEnsureTables();
    $errors = [];
    $domain = SkrimeService::normalizeDomain((string) ($in['domain'] ?? ''));
    $action = ($in['action'] ?? 'register') === 'transfer' ? 'transfer' : 'register';
    $tlds   = domainActiveTlds();
    $tld    = $domain !== '' ? SkrimeService::tldOf($domain, array_keys($tlds)) : '';
    $price  = $tlds[$tld]['price_yearly'] ?? null;
    if ($domain === '') {
        $errors['domain'] = 'Bitte einen gültigen Domainnamen angeben, z. B. beispiel.de.';
    } elseif ($price === null) {
        $errors['domain'] = 'Die Endung .' . $tld . ' biete ich nicht an. Schreiben Sie mir gern, wenn Sie sie brauchen.';
    }
    $authCode = trim((string) ($in['auth_code'] ?? ''));
    if ($action === 'transfer' && ($authCode === '' || mb_strlen($authCode) > 64)) {
        $errors['auth_code'] = 'Für den Umzug brauche ich den Auth-Code von Ihrem bisherigen Anbieter.';
    }
    $owner = domainOwnerFromAccount($userId, (string) ($in['phone'] ?? ''), (string) ($in['state'] ?? ''));
    if ($owner['contact']['phone'] === '') {
        $errors['phone'] = 'Bitte eine Telefonnummer angeben, z. B. +49 5074 123456. Die Vergabestelle verlangt sie.';
    }
    if (empty($in['accept_terms'])) {
        $errors['accept_terms'] = 'Bitte stimmen Sie den AGB zu.';
    }
    if (empty($in['accept_start'])) {
        $errors['accept_start'] = 'Ohne diese Bestätigung kann ich die Domain erst nach 14 Tagen registrieren. Bitte bestätigen Sie den früheren Beginn.';
    }
    if ($tld === 'eu' && !in_array($owner['contact']['country'], DOMAIN_EU_EEA, true)) {
        $errors['domain'] = 'Eine .eu-Domain dürfen nur Inhaber mit Sitz in der EU oder im EWR halten; Ihr Konto hat ein anderes Land.';
    }
    if ($owner['missing']) {
        $errors['owner'] = 'Im Konto fehlt: ' . implode(', ', $owner['missing']) . '. Bitte im Profil ergänzen.';
    }
    if (!$errors) {
        $open = getDB()->fetch("SELECT id FROM domain_subscriptions WHERE domain = ? AND status IN
            ('pending_approval','approved','registering','failed','active','past_due')", [$domain]);
        if ($open) {
            $errors['domain'] = 'Für diese Domain gibt es schon eine Bestellung.';
        }
    }
    if (!$errors) {
        $check = domainSkrime()->check($domain);
        if (!$check['success']) {
            $errors['domain'] = 'Die Verfügbarkeit ließ sich gerade nicht prüfen. Bitte versuchen Sie es gleich noch einmal.';
        } elseif ($check['premium']) {
            $errors['domain'] = 'Das ist eine Premium-Domain mit eigenem Preis. Schreiben Sie mir bitte, dann frage ich ihn an.';
        } elseif ($action === 'register' && !$check['available']) {
            $errors['domain'] = 'Die Domain ist schon vergeben. Gehört sie Ihnen, wählen Sie „Umziehen“.';
        } elseif ($action === 'transfer' && $check['available']) {
            $errors['domain'] = 'Die Domain ist noch frei; ein Umzug geht nur für registrierte Domains. Wählen Sie „Registrieren“.';
        }
    }
    if ($errors) {
        return ['success' => false, 'id' => null, 'errors' => $errors];
    }
    $db = getDB();
    $db->execute("INSERT INTO domain_subscriptions (user_id, domain, tld, action, auth_code, owner_json, yearly_price, status, accepted_at, created_at)
                  VALUES (?, ?, ?, ?, ?, ?, ?, 'pending_approval', NOW(), NOW())",
        [$userId, $domain, $tld, $action, $action === 'transfer' ? secretSeal($authCode) : null,
         json_encode($owner['contact'], JSON_UNESCAPED_UNICODE), $price]);
    $id = (int) $db->lastInsertId();
    securityLog('log', $userId, 'domain_ordered', json_encode(['id' => $id, 'domain' => $domain, 'action' => $action]));
    domainNotifyAdmin('Neue Domain-Bestellung', ($action === 'transfer' ? 'Umzug' : 'Registrierung') . " von $domain für "
        . formatPrice((float) $price) . " im Jahr (Bestellung $id). Bitte freigeben oder ablehnen.", SITE_URL . '/admin/domains');
    return ['success' => true, 'id' => $id, 'errors' => []];
}

/** Bestellung des Kunden zurückziehen, solange nichts bezahlt ist */
function domainWithdraw(string $userId, int $id): bool
{
    domainsEnsureTables();
    return getDB()->execute("UPDATE domain_subscriptions SET status = 'withdrawn', auth_code = NULL
                             WHERE id = ? AND user_id = ? AND status IN ('pending_approval','approved') AND stripe_subscription_id IS NULL",
        [$id, $userId]) > 0;
}

/** Bestellung des Kunden; null, wenn sie nicht ihm gehört */
function domainForUser(string $userId, int $id): ?array
{
    domainsEnsureTables();
    return getDB()->fetch("SELECT * FROM domain_subscriptions WHERE id = ? AND user_id = ?", [$id, $userId]) ?: null;
}

function domainsForUser(string $userId): array
{
    domainsEnsureTables();
    return getDB()->fetchAll("SELECT * FROM domain_subscriptions WHERE user_id = ? AND status NOT IN ('withdrawn')
                              ORDER BY FIELD(status, 'failed','approved','pending_approval','registering','past_due','active','rejected','cancelled'), created_at DESC", [$userId]);
}

/** Zahlung starten (nur freigegebene Bestellungen des Kunden). Antwort wie subscriptionStartCheckout. */
function domainStartPayment(string $userId, int $id): array
{
    $row = domainForUser($userId, $id);
    if (!$row || $row['status'] !== 'approved') {
        return ['success' => false, 'url' => null, 'id' => null, 'error' => 'Diese Bestellung ist nicht zur Zahlung freigegeben.'];
    }
    require_once __DIR__ . '/subscriptions.php';
    return subscriptionStartCheckout('domain', $id);
}

require_once __DIR__ . '/domain-lifecycle.php';

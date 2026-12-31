<?php
/**
 * Wartungsverträge zum Unterschreiben über DocuSeal (tools/docuseal/): anlegen, Stand halten, unterschriebene
 * PDFs mit Prüfprotokoll ablegen.
 *
 * Ablauf: Die Seite „Dohmeyer Systems“ ist immer zuerst fertig, sonst sähe der Kunde einen leeren Leistungsschein
 * (in DocuSeal sieht jede Rolle nur ihre eigenen Felder). Bei Standardpaketen (Basis/Plus ohne Abweichungen)
 * unterschreibt die Website mit DOCUSEAL_PROVIDER_SIGNATURE; sonst schickt DocuSeal den Vertrag zuerst an
 * DOCUSEAL_PROVIDER_EMAIL. Danach geht die Einladung an den Kunden.
 *
 * Stand (status): provider (wartet auf Ihre Unterschrift), sent (beim Kunden), opened (vom Kunden geöffnet),
 * signed (beide fertig, PDFs abgelegt), declined (abgelehnt), failed (Anlegen gescheitert, error sagt warum).
 * Die Website verlässt sich nicht auf den Inhalt der Webhooks, sondern fragt DocuSeal selbst (contractDocSync).
 */
require_once __DIR__ . '/DocusealService.php';
require_once __DIR__ . '/maintenance-terms.php';

const CONTRACT_DOC_ROLE_PROVIDER = 'Dohmeyer Systems';
const CONTRACT_DOC_ROLE_CUSTOMER = 'Kunde';
const CONTRACT_DOC_PAYMENTS      = ['Rechnung', 'SEPA-Lastschrift', 'Stripe'];
const CONTRACT_DOC_OPEN_STATES   = ['provider', 'sent', 'opened'];
/** Erinnerungen an den Kunden nach so vielen Tagen; danach Hinweis an den Admin */
const CONTRACT_DOC_REMIND_DAYS   = [3, 7];
const CONTRACT_DOC_ADMIN_DAYS    = 14;
/** Nicht unterschriebene Einladungen löschen (Datenschutzerklärung: 6 Monate) */
const CONTRACT_DOC_KEEP_UNSIGNED_MONTHS = 6;
/** Wartungspakete: Feld „Website-Wartung“ und Stundenkontingent laut Teil B 1 der Wartungsbedingungen */
const CONTRACT_DOC_PACKAGES = [
    'wartung-basis' => ['package' => 'Basis', 'hours' => '0'],
    'wartung-plus'  => ['package' => 'Plus', 'hours' => '1'],
];

function contractDocsConfigured(): bool
{
    return (new DocusealService())->isConfigured() && defined('DOCUSEAL_TEMPLATE_ID') && DOCUSEAL_TEMPLATE_ID > 0;
}

function contractDocsEnsureTable(): void
{
    static $done = false;
    if ($done) return;
    getDB()->getConnection()->exec("CREATE TABLE IF NOT EXISTS contract_documents (
        id                     INT AUTO_INCREMENT PRIMARY KEY,
        user_id                VARCHAR(50)  NOT NULL,
        subscription_id        INT          NULL,
        title                  VARCHAR(255) NOT NULL,
        status                 ENUM('provider','sent','opened','signed','declined','failed') NOT NULL,
        auto_signed            TINYINT(1)   NOT NULL DEFAULT 0,
        provider_values        JSON         NULL,
        customer_email         VARCHAR(255) NOT NULL,
        docuseal_submission_id INT          NULL,
        customer_submitter_id  INT          NULL,
        signing_url            VARCHAR(500) NULL,
        error                  VARCHAR(500) NULL,
        created_by             VARCHAR(50)  NOT NULL,
        created_at             DATETIME     NOT NULL,
        sent_at                DATETIME     NULL,
        opened_at              DATETIME     NULL,
        completed_at           DATETIME     NULL,
        reminders_sent         TINYINT      NOT NULL DEFAULT 0,
        admin_notified_at      DATETIME     NULL,
        document_path          VARCHAR(255) NULL,
        audit_path             VARCHAR(255) NULL,
        document_sha256        CHAR(64)     NULL,
        UNIQUE KEY uq_cd_submission (docuseal_submission_id),
        INDEX idx_cd_user (user_id),
        INDEX idx_cd_sub (subscription_id),
        INDEX idx_cd_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}

/**
 * Spalten für die Buchung als Unternehmen: service_subscriptions.customer_type und website_url,
 * user_billing_addresses.vat_id. Legen sich beim ersten Mal selbst an (wie billingEnsureCompanyColumn).
 */
function contractDocsEnsureBookingColumns(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $pdo = getDB()->getConnection();
        $add = [
            ['service_subscriptions', 'customer_type', "ENUM('private','business') NULL AFTER customer_note"],
            ['service_subscriptions', 'website_url', 'VARCHAR(255) NULL AFTER customer_type'],
            ['user_billing_addresses', 'vat_id', 'VARCHAR(32) NULL'],
        ];
        foreach ($add as [$table, $column, $definition]) {
            if (!$pdo->query("SHOW COLUMNS FROM $table LIKE '$column'")->fetch()) {
                $pdo->exec("ALTER TABLE $table ADD COLUMN $column $definition");
            }
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('[Verträge] Spalten für die Buchung als Unternehmen fehlen: ' . $e->getMessage());
        return $ok = false;
    }
}

/**
 * Angaben der Buchung eines Wartungspakets: Privatperson oder Unternehmen, bei Unternehmen Firma, Adresse der
 * Website und USt-IdNr. Antwort: type (private|business|null), company, website, vat_id, errors (Feld => Text).
 */
function serviceAboBusinessInput(bool $ask, array $post): array
{
    $out = ['type' => null, 'company' => '', 'website' => '', 'vat_id' => '', 'errors' => []];
    if (!$ask) return $out;
    $type = $post['customer_type'] ?? '';
    if (!in_array($type, ['private', 'business'], true)) {
        $out['errors']['customer_type'] = 'Bitte wählen Sie, ob Sie als Privatperson oder als Unternehmen buchen.';
        return $out;
    }
    $out['type'] = $type;
    if ($type === 'private') return $out;

    $out['company'] = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($post['company'] ?? ''))), 0, 255);
    if ($out['company'] === '') {
        $out['errors']['company'] = 'Bitte geben Sie die Firma mit Rechtsform an, z. B. Muster GmbH.';
    }
    $site = trim((string) ($post['website_url'] ?? ''));
    $url = $site !== '' && !preg_match('#^https?://#i', $site) ? 'https://' . $site : $site;
    $host = (string) parse_url($url, PHP_URL_HOST);
    if ($site === '' || mb_strlen($url) > 255 || !filter_var($url, FILTER_VALIDATE_URL) || !str_contains($host, '.')) {
        $out['errors']['website_url'] = 'Bitte geben Sie die Adresse der Website an, z. B. beispiel.de.';
    } else {
        $out['website'] = $url;
    }
    require_once __DIR__ . '/customer-type.php';
    $vat = customerNormalizeVatId((string) ($post['vat_id'] ?? ''));
    if ($vat !== '' && !preg_match(CUSTOMER_VAT_ID_PATTERN, $vat)) {
        $out['errors']['vat_id'] = 'Die USt-IdNr. beginnt mit dem Länderkürzel, z. B. DE123456789.';
    } else {
        $out['vat_id'] = $vat;
    }
    return $out;
}

// ── Inhalt des Vertrags ─────────────────────────────────────────────────────

/** Preis der Website als Nettobetrag (der Vertrag nennt netto); brutto nur, wenn HABEN_PRICE_MODE es sagt */
function contractDocNet(float $price): float
{
    $rate = defined('HABEN_TAX_RATE') ? (int) HABEN_TAX_RATE : 0;
    $mode = defined('HABEN_PRICE_MODE') ? HABEN_PRICE_MODE : 'netto';
    return $mode === 'brutto' && $rate > 0 ? round($price * 10000 / (10000 + $rate), 2) : round($price, 2);
}

function contractDocMoney(float $value): string
{
    return number_format($value, 2, ',', '.');
}

/** Leere Angaben für das Formular im Admin */
function contractDocBlankInput(): array
{
    return [
        'package' => '', 'pflege' => false, 'weitere' => '', 'start' => date('Y-m-d'),
        'systems' => array_fill(0, 3, ['name' => '', 'address' => '', 'software' => '', 'hoster' => '']),
        'monthly' => '', 'hours' => '', 'rate' => contractDocDefaultRate(), 'payment' => 'Stripe',
        'dev_service' => '', 'dev_reaction' => '', 'dev_backup' => '', 'dev_updates' => '', 'other' => '',
    ];
}

/** Stundensatz für Zusatzaufwand: der Listenpreis aus QUOTE_HOURLY_RATE, netto; leer, wenn er fehlt */
function contractDocDefaultRate(): string
{
    $rate = defined('QUOTE_HOURLY_RATE') ? (float) QUOTE_HOURLY_RATE : 0.0;
    return $rate > 0 ? contractDocMoney(contractDocNet($rate)) : '';
}

/** Angaben für den Vertrag zu einem gebuchten Wartungspaket */
function contractDocInputForSubscription(array $sub, string $slug): array
{
    $pkg = CONTRACT_DOC_PACKAGES[$slug] ?? null;
    $in = contractDocBlankInput();
    if (!$pkg) return $in;
    $in['package'] = $pkg['package'];
    $in['hours']   = $pkg['hours'];
    $in['monthly'] = contractDocMoney(contractDocNet((float) $sub['monthly_price']));
    $in['start']   = substr((string) ($sub['current_period_start'] ?: date('Y-m-d')), 0, 10);
    $url = trim((string) ($sub['website_url'] ?? ''));
    if ($url !== '') {
        $in['systems'][0] = ['name' => 'Website', 'address' => $url, 'software' => '', 'hoster' => ''];
    }
    return $in;
}

/**
 * Angaben aus dem Formular prüfen. Antwort: [Fehler (Feld => Text), saubere Angaben].
 * Mindestens eine Leistung, Beginn, Monatspauschale, Stundensatz und Zahlungsweise.
 */
function contractDocValidateInput(array $raw): array
{
    $t = fn($k, $max = 255) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($raw[$k] ?? ''))), 0, $max);
    $in = contractDocBlankInput();
    $errors = [];

    $in['package'] = in_array($raw['package'] ?? '', ['Basis', 'Plus'], true) ? $raw['package'] : '';
    $in['pflege']  = !empty($raw['pflege']);
    $in['weitere'] = $t('weitere', 300);
    if ($in['package'] === '' && !$in['pflege'] && $in['weitere'] === '') {
        $errors['package'] = 'Bitte mindestens eine Leistung wählen.';
    }
    $start = (string) ($raw['start'] ?? '');
    $d = DateTime::createFromFormat('!Y-m-d', $start);
    if (!$d || $d->format('Y-m-d') !== $start) {
        $errors['start'] = 'Bitte ein gültiges Datum für den Vertragsbeginn angeben.';
    } else {
        $in['start'] = $start;
    }
    foreach (array_slice(array_values((array) ($raw['systems'] ?? [])), 0, 3) as $i => $s) {
        foreach (['name', 'address', 'software', 'hoster'] as $k) {
            $in['systems'][$i][$k] = mb_substr(trim((string) ($s[$k] ?? '')), 0, 120);
        }
    }
    if (!array_filter(array_merge(...array_map('array_values', $in['systems'])))) {
        $errors['systems'] = 'Bitte mindestens ein betreutes System eintragen.';
    }
    foreach (['monthly' => 'die Monatspauschale', 'rate' => 'den Stundensatz'] as $k => $label) {
        $v = str_replace(['€', ' '], '', $t($k, 20));
        $num = str_replace(',', '.', str_replace('.', '', $v));
        if ($v === '' || !is_numeric($num) || (float) $num < 0) {
            $errors[$k] = 'Bitte ' . $label . ' als Betrag angeben, z. B. 59,00.';
        } else {
            $in[$k] = contractDocMoney((float) $num);
        }
    }
    $hours = str_replace(',', '.', $t('hours', 10));
    if ($hours !== '' && (!is_numeric($hours) || (float) $hours < 0)) {
        $errors['hours'] = 'Bitte das Stundenkontingent als Zahl angeben.';
    } else {
        $in['hours'] = $hours === '' ? '0' : str_replace('.', ',', (string) (float) $hours);
    }
    $in['payment'] = in_array($raw['payment'] ?? '', CONTRACT_DOC_PAYMENTS, true) ? $raw['payment'] : '';
    if ($in['payment'] === '') {
        $errors['payment'] = 'Bitte die Zahlungsweise wählen.';
    }
    foreach (['dev_service', 'dev_reaction', 'dev_backup', 'dev_updates', 'other'] as $k) {
        $in[$k] = $t($k, 300);
    }
    return [$errors, $in];
}

/** Standardpaket: Basis oder Plus, sonst nichts und keine Abweichungen. Nur das darf die Website selbst unterschreiben. */
function contractDocIsStandard(array $in): bool
{
    return $in['package'] !== '' && !$in['pflege'] && $in['weitere'] === ''
        && $in['dev_service'] . $in['dev_reaction'] . $in['dev_backup'] . $in['dev_updates'] . $in['other'] === '';
}

/** Felder der Rolle „Dohmeyer Systems“ (Namen wie in tools/docuseal/felder.json) */
function contractDocProviderValues(array $in): array
{
    $v = [
        'Softwarepflege'               => $in['pflege'],
        'Weitere Wartung'              => $in['weitere'] !== '',
        'Weitere Wartung Beschreibung' => $in['weitere'],
        'Vertragsbeginn'               => $in['start'],
        'Monatspauschale netto in Euro' => $in['monthly'],
        'Stundenkontingent je Monat'   => $in['hours'],
        'Stundensatz netto in Euro'    => $in['rate'],
        'Zahlungsweise'                => $in['payment'],
        'Abweichung Servicezeiten'     => $in['dev_service'],
        'Abweichung Reaktionszeiten'   => $in['dev_reaction'],
        'Abweichung Datensicherung'    => $in['dev_backup'],
        'Abweichung Update-Rhythmus'   => $in['dev_updates'],
        'Weitere Vereinbarungen'       => $in['other'],
        'Anbieter Telefon'             => defined('DOCUSEAL_PROVIDER_PHONE') ? DOCUSEAL_PROVIDER_PHONE : '',
    ];
    if ($in['package'] !== '') {
        $v['Website-Wartung'] = $in['package'];
    }
    foreach ($in['systems'] as $i => $s) {
        $n = $i + 1;
        $v["System $n Name"]     = $s['name'];
        $v["System $n Adresse"]  = $s['address'];
        $v["System $n Software"] = $s['software'];
        $v["System $n Hoster"]   = $s['hoster'];
    }
    // Leere Textfelder weglassen: DocuSeal würde sie als leeren Wert festschreiben, und Sie könnten sie nicht mehr füllen
    return array_filter($v, fn($x) => $x !== '' && $x !== null);
}

/** Vorbelegung der Rolle „Kunde“ aus Konto und Rechnungsanschrift; der Kunde kann alles ändern */
function contractDocCustomerValues(string $userId): array
{
    $db = getDB();
    $user = $db->fetch("SELECT email, first_name, last_name FROM users WHERE id = ?", [$userId]) ?: [];
    $b = $db->fetch("SELECT * FROM user_billing_addresses WHERE user_id = ?", [$userId]) ?: [];
    $name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
    $address = trim(implode(', ', array_filter([trim((string) ($b['street'] ?? '')),
        trim(($b['zip'] ?? '') . ' ' . ($b['city'] ?? '')),
        !empty($b['country']) && !in_array(strtoupper((string) $b['country']), ['DE', 'DEUTSCHLAND', 'GERMANY'], true) ? $b['country'] : ''])));
    return array_filter([
        'Firma'                => trim((string) ($b['company'] ?? '')),
        'Anschrift'            => $address,
        'USt-IdNr.'            => trim((string) ($b['vat_id'] ?? '')),
        'Ansprechpartner Name' => $name,
        'Ansprechpartner E-Mail' => (string) ($user['email'] ?? ''),
    ], fn($x) => $x !== '');
}

/** Unterschrift als data-URL; null, wenn keine Datei hinterlegt ist */
function contractDocProviderSignature(): ?string
{
    $path = defined('DOCUSEAL_PROVIDER_SIGNATURE') ? (string) DOCUSEAL_PROVIDER_SIGNATURE : '';
    if ($path === '' || !is_file($path) || !is_readable($path)) return null;
    $png = file_get_contents($path);
    return $png !== false && str_starts_with($png, "\x89PNG") ? 'data:image/png;base64,' . base64_encode($png) : null;
}

// ── Anlegen und Stand ───────────────────────────────────────────────────────

/**
 * Vertrag in DocuSeal anlegen und speichern. $forceManual: auch ein Standardpaket selbst unterschreiben.
 * Scheitert das Anlegen bei einem Abo, bleibt ein Eintrag mit status failed, damit er im Admin auffällt.
 * Antwort: success, id, error, auto (bool).
 */
function contractDocCreate(string $userId, array $in, ?int $subscriptionId, string $createdBy, bool $forceManual = false): array
{
    contractDocsEnsureTable();
    $db = getDB();
    $user = $db->fetch("SELECT email, first_name, last_name FROM users WHERE id = ?", [$userId]);
    if (!$user) {
        return ['success' => false, 'id' => null, 'error' => 'Kunde nicht gefunden.', 'auto' => false];
    }
    $title = 'Wartungsvertrag' . ($in['package'] !== '' ? ' ' . $in['package'] : '') . ($in['pflege'] ? ($in['package'] !== '' ? ' und Softwarepflege' : ' Softwarepflege') : '');
    $signature = contractDocProviderSignature();
    $auto = !$forceManual && $signature !== null && contractDocIsStandard($in);

    $save = function (string $status, array $extra = []) use ($db, $userId, $subscriptionId, $title, $auto, $in, $user, $createdBy) {
        $cols = ['user_id' => $userId, 'subscription_id' => $subscriptionId, 'title' => $title, 'status' => $status,
                 'auto_signed' => $auto ? 1 : 0, 'provider_values' => json_encode($in, JSON_UNESCAPED_UNICODE),
                 'customer_email' => $user['email'], 'created_by' => $createdBy, 'created_at' => date('Y-m-d H:i:s')];
        $cols = array_merge($cols, $extra);
        $db->execute('INSERT INTO contract_documents (' . implode(', ', array_keys($cols)) . ') VALUES ('
            . implode(', ', array_fill(0, count($cols), '?')) . ')', array_values($cols));
        return (int) $db->lastInsertId();
    };
    $fail = function (string $error) use ($save, $subscriptionId) {
        error_log('[Verträge] Anlegen fehlgeschlagen: ' . $error);
        $id = $subscriptionId ? $save('failed', ['error' => mb_substr($error, 0, 500), 'auto_signed' => 0]) : null;
        return ['success' => false, 'id' => $id, 'error' => $error, 'auto' => false];
    };

    if (!contractDocsConfigured()) {
        return $fail('DocuSeal ist nicht konfiguriert (DOCUSEAL_URL, DOCUSEAL_API_TOKEN, DOCUSEAL_TEMPLATE_ID).');
    }
    if ($in['rate'] === '') {
        return $fail('Kein Stundensatz: QUOTE_HOURLY_RATE in der Konfiguration setzen oder im Formular eintragen.');
    }

    $providerValues = contractDocProviderValues($in);
    $provider = ['role' => CONTRACT_DOC_ROLE_PROVIDER,
                 'email' => (defined('DOCUSEAL_PROVIDER_EMAIL') && DOCUSEAL_PROVIDER_EMAIL !== '') ? DOCUSEAL_PROVIDER_EMAIL : ADMIN_EMAIL,
                 'name' => 'Dohmeyer Systems, Phil Dohmeyer', 'values' => $providerValues];
    if ($auto) {
        $provider['values']['Ort und Datum Anbieter'] = DOCUSEAL_PROVIDER_PLACE . ', ' . date('d.m.Y');
        $provider['values']['Unterschrift Anbieter']  = $signature;
        $provider += ['completed' => true, 'send_email' => false];
    } else {
        $provider['send_email'] = true;
    }
    $customer = ['role' => CONTRACT_DOC_ROLE_CUSTOMER, 'email' => $user['email'],
                 'name' => trim($user['first_name'] . ' ' . $user['last_name']), 'values' => contractDocCustomerValues($userId),
                 'send_email' => true, 'external_id' => 'user:' . $userId];

    $r = (new DocusealService())->createSubmission(DOCUSEAL_TEMPLATE_ID, [$provider, $customer]);
    if (!$r['success'] || !is_array($r['data'])) {
        $error = (string) ($r['error'] ?? 'keine Antwort');
        return $fail(str_starts_with($error, 'DocuSeal') ? $error : 'DocuSeal: ' . $error);
    }
    $byRole = [];
    foreach ($r['data'] as $s) {
        $byRole[$s['role'] ?? ''] = $s;
    }
    $c = $byRole[CONTRACT_DOC_ROLE_CUSTOMER] ?? null;
    if (!$c || empty($c['submission_id'])) {
        return $fail('DocuSeal: Antwort ohne Unterzeichner „Kunde“.');
    }
    $id = $save($auto ? 'sent' : 'provider', [
        'docuseal_submission_id' => (int) $c['submission_id'],
        'customer_submitter_id'  => (int) $c['id'],
        'signing_url'            => (string) ($c['embed_src'] ?? ''),
        'sent_at'                => $auto ? date('Y-m-d H:i:s') : null,
    ]);
    return ['success' => true, 'id' => $id, 'error' => null, 'auto' => $auto];
}

/** Bei der ersten Zahlung eines Wartungspakets als Unternehmen: Vertrag anlegen (höchstens einmal je Abo) */
function contractDocForNewSubscription(array $sub): void
{
    try {
        if (($sub['customer_type'] ?? '') !== 'business') return;
        require_once __DIR__ . '/contracts.php';
        $slug = contractServiceSlug((int) $sub['service_id']);
        if (!$slug || !isset(CONTRACT_DOC_PACKAGES[$slug])) return;
        contractDocsEnsureTable();
        if (getDB()->fetch("SELECT id FROM contract_documents WHERE subscription_id = ? AND status <> 'failed'", [$sub['id']])) return;
        $r = contractDocCreate((string) $sub['user_id'], contractDocInputForSubscription($sub, $slug), (int) $sub['id'], 'system');
        if (!$r['success']) {
            contractDocNotifyAdmin('Wartungsvertrag nicht angelegt', 'Abo ' . (int) $sub['id'] . ': ' . $r['error']
                . ' Unter /admin/vertraege erneut senden.', SITE_URL . '/admin/vertraege');
        } elseif (!$r['auto']) {
            contractDocNotifyAdmin('Wartungsvertrag wartet auf Ihre Unterschrift',
                'Abo ' . (int) $sub['id'] . ': DocuSeal hat Ihnen den Vertrag geschickt. Erst nach Ihrer Unterschrift geht er an den Kunden.',
                SITE_URL . '/admin/vertraege');
        }
    } catch (Throwable $e) {
        error_log('[Verträge] Vertrag zum Abo ' . ($sub['id'] ?? '?') . ': ' . $e->getMessage());
    }
}

/**
 * Stand bei DocuSeal abfragen und übernehmen; bei „beide fertig“ PDF und Prüfprotokoll ablegen.
 * Antwort: der aktualisierte Eintrag oder null.
 */
function contractDocSync(int $id): ?array
{
    contractDocsEnsureTable();
    $db = getDB();
    $doc = $db->fetch("SELECT * FROM contract_documents WHERE id = ?", [$id]);
    if (!$doc || !$doc['docuseal_submission_id'] || $doc['status'] === 'signed') return $doc ?: null;

    $api = new DocusealService();
    $r = $api->getSubmission((int) $doc['docuseal_submission_id']);
    if (!$r['success'] || !is_array($r['data'])) {
        error_log('[Verträge] Stand von Vertrag ' . $id . ' nicht abrufbar: ' . ($r['error'] ?? ''));
        return $doc;
    }
    $sub = $r['data'];
    $roles = [];
    foreach ((array) ($sub['submitters'] ?? []) as $s) {
        $roles[$s['role'] ?? ''] = $s;
    }
    $p = $roles[CONTRACT_DOC_ROLE_PROVIDER] ?? [];
    $c = $roles[CONTRACT_DOC_ROLE_CUSTOMER] ?? [];
    $when = fn($iso) => $iso ? date('Y-m-d H:i:s', strtotime((string) $iso)) : null;

    if (($sub['status'] ?? '') === 'completed') {
        return contractDocStoreSigned($doc, $sub, $api) ?? $doc;
    }
    $update = [];
    if (!empty($c['declined_at'])) {
        $update['status'] = 'declined';
    } elseif (empty($p['completed_at'])) {
        $update['status'] = 'provider';
    } elseif (!empty($c['opened_at'])) {
        $update['status'] = 'opened';
        $update['opened_at'] = $doc['opened_at'] ?: $when($c['opened_at']);
    } else {
        $update['status'] = 'sent';
    }
    if (!empty($p['completed_at']) && !$doc['sent_at']) {
        $update['sent_at'] = $when($p['completed_at']);
    }
    if (!empty($c['embed_src'])) {
        $update['signing_url'] = (string) $c['embed_src'];
    }
    $db->execute('UPDATE contract_documents SET ' . implode(', ', array_map(fn($k) => "$k = ?", array_keys($update)))
        . ' WHERE id = ?', [...array_values($update), $id]);
    if (($update['status'] ?? '') === 'declined' && $doc['status'] !== 'declined') {
        contractDocNotifyAdmin('Wartungsvertrag abgelehnt', 'Vertrag ' . $id . ' wurde in DocuSeal abgelehnt.', SITE_URL . '/admin/vertraege');
    }
    return $db->fetch("SELECT * FROM contract_documents WHERE id = ?", [$id]);
}

/** Beide haben unterschrieben: versiegeltes PDF und Prüfprotokoll laden, ablegen, Admin benachrichtigen */
function contractDocStoreSigned(array $doc, array $sub, DocusealService $api): ?array
{
    $pdfUrl = (string) ($sub['documents'][0]['url'] ?? '');
    $auditUrl = (string) ($sub['audit_log_url'] ?? '');
    if ($pdfUrl === '') {
        error_log('[Verträge] Vertrag ' . $doc['id'] . ': DocuSeal liefert kein Dokument.');
        return null;
    }
    $pdf = $api->download($pdfUrl);
    $audit = $auditUrl !== '' ? $api->download($auditUrl) : ['success' => false];
    if (!$pdf['success'] || !str_starts_with($pdf['raw'], '%PDF')) {
        error_log('[Verträge] Vertrag ' . $doc['id'] . ': PDF nicht geladen: ' . ($pdf['error'] ?? 'kein PDF'));
        return null;
    }
    $dir = contractDocStorageDir((string) $doc['user_id']);
    $base = (int) $doc['id'] . '-' . bin2hex(random_bytes(6));
    $docPath = $dir['relative'] . '/' . $base . '-vertrag.pdf';
    if (file_put_contents(contractDocAbsolute($docPath), $pdf['raw']) === false) {
        error_log('[Verträge] Vertrag ' . $doc['id'] . ': PDF ließ sich nicht speichern.');
        return null;
    }
    $auditPath = null;
    if ($audit['success'] && str_starts_with($audit['raw'], '%PDF')) {
        $auditPath = $dir['relative'] . '/' . $base . '-pruefprotokoll.pdf';
        file_put_contents(contractDocAbsolute($auditPath), $audit['raw']);
    }
    $completed = !empty($sub['completed_at']) ? date('Y-m-d H:i:s', strtotime((string) $sub['completed_at'])) : date('Y-m-d H:i:s');
    $db = getDB();
    $db->execute("UPDATE contract_documents SET status = 'signed', completed_at = ?, document_path = ?, audit_path = ?, document_sha256 = ?, error = NULL
                  WHERE id = ? AND status <> 'signed'", [$completed, $docPath, $auditPath, hash('sha256', $pdf['raw']), $doc['id']]);
    contractDocNotifyAdmin('Wartungsvertrag unterschrieben', 'Vertrag ' . (int) $doc['id'] . ' ist von beiden Seiten unterschrieben und abgelegt.'
        . ($doc['subscription_id'] ? ' Abo ' . (int) $doc['subscription_id'] . ': Sie können mit der Arbeit beginnen.' : ''), SITE_URL . '/admin/vertraege');
    return $db->fetch("SELECT * FROM contract_documents WHERE id = ?", [$doc['id']]);
}

// ── Ablage ──────────────────────────────────────────────────────────────────

/** Ordner unter uploads/contracts (für Besucher gesperrt: .htaccess im Hauptverzeichnis und hier) */
function contractDocStorageDir(string $userId): array
{
    $root = __DIR__ . '/../uploads/contracts';
    if (!is_dir($root)) {
        mkdir($root, 0750, true);
    }
    if (!is_file($root . '/.htaccess')) {
        file_put_contents($root . '/.htaccess', "Require all denied\n");
    }
    $sub = preg_replace('/[^A-Za-z0-9_-]/', '_', $userId);
    if (!is_dir($root . '/' . $sub)) {
        mkdir($root . '/' . $sub, 0750, true);
    }
    return ['relative' => 'uploads/contracts/' . $sub];
}

function contractDocAbsolute(string $relative): string
{
    return __DIR__ . '/../' . ltrim($relative, '/');
}

/** Pfad zur Datei (vertrag|protokoll), wenn sie da ist */
function contractDocFile(array $doc, string $which): ?string
{
    $rel = $which === 'protokoll' ? $doc['audit_path'] : $doc['document_path'];
    if (!$rel || !str_starts_with($rel, 'uploads/contracts/') || str_contains($rel, '..')) return null;
    $abs = contractDocAbsolute($rel);
    return is_file($abs) ? $abs : null;
}

// ── Listen ──────────────────────────────────────────────────────────────────

function contractDocsForUser(string $userId): array
{
    try {
        contractDocsEnsureTable();
        return getDB()->fetchAll("SELECT * FROM contract_documents WHERE user_id = ? AND status <> 'failed' ORDER BY created_at DESC", [$userId]);
    } catch (Throwable $e) {
        error_log('[Verträge] Unterlagen: ' . $e->getMessage());
        return [];
    }
}

/** Bezeichnung und CSS-Klasse für den Stand, aus Sicht des Kunden ($admin = false) oder des Admins */
function contractDocStateLabel(string $status, bool $admin = false): array
{
    return match ($status) {
        'provider' => [$admin ? 'Wartet auf Ihre Unterschrift' : 'In Vorbereitung', 'ds-status--open'],
        'sent'     => [$admin ? 'Beim Kunden' : 'Bitte unterschreiben', 'ds-status--warn'],
        'opened'   => [$admin ? 'Vom Kunden geöffnet' : 'Bitte unterschreiben', 'ds-status--warn'],
        'signed'   => ['Unterschrieben', 'ds-status--ok'],
        'declined' => ['Abgelehnt', 'ds-status--danger'],
        default    => ['Nicht gesendet', 'ds-status--danger'],
    };
}

// ── Benachrichtigung ────────────────────────────────────────────────────────

/** Volltext per Mail an ADMIN_EMAIL; Discord bekommt nur den Titel (keine personenbezogenen Daten) */
function contractDocNotifyAdmin(string $title, string $message, ?string $url = null): void
{
    error_log('[Verträge] ' . $title . ': ' . $message);
    try {
        require_once __DIR__ . '/EmailService.php';
        $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        (new EmailService(getDB()->getPDO()))->sendCustomerEmail(null, defined('ADMIN_EMAIL') ? ADMIN_EMAIL : SITE_EMAIL, 'Verträge: ' . $title,
            '<p>' . nl2br($h($message)) . '</p>' . ($url ? '<p><a href="' . $h($url) . '">' . $h($url) . '</a></p>' : ''), 'admin_contract_notice');
    } catch (Throwable $e) {
        error_log('[Verträge] Hinweis-Mail fehlgeschlagen: ' . $e->getMessage());
    }
    try {
        require_once __DIR__ . '/DiscordService.php';
        $discord = new DiscordService();
        if ($discord->isConfigured()) {
            $discord->sendMessage('', [['title' => $title, 'url' => $url ?? (SITE_URL . '/admin/vertraege'), 'color' => 0xD6B370,
                'timestamp' => date('c')]]);
        }
    } catch (Throwable $e) {
        error_log('[Verträge] Discord-Hinweis fehlgeschlagen: ' . $e->getMessage());
    }
}

<?php
/**
 * Hilfsfunktionen rund um die Buchhaltung „Haben“ (ersetzt Lexware Office).
 * Der eigentliche API-Client ist HabenService; hier liegt, was die Website drumherum braucht:
 * Kontakt eines Nutzers, PDF-Links und Hinweise an den Admin.
 */
require_once __DIR__ . '/HabenService.php';

/** Der API-Client; $use ersetzt ihn (Tests mit einer Attrappe statt einer echten Haben-Instanz) */
function haben(?HabenService $use = null): HabenService
{
    static $service = null;
    if ($use !== null) {
        $service = $use;
    }
    if ($service === null) {
        $service = new HabenService();
    }
    return $service;
}

function habenConfigured(): bool
{
    return haben()->isConfigured();
}

/**
 * Kontaktdaten eines Nutzers für Haben aus users und user_billing_addresses. Bei Privatpersonen (customer_type
 * private) gehen keine Firma und keine USt-IdNr. mit, auch wenn noch alte Werte gespeichert sind. vat_id steht
 * immer im Ergebnis, damit updateContact eine entfernte USt-IdNr. auch in Haben leert.
 */
function habenUserContactData(array $user): array
{
    $address = getDB()->fetch("SELECT * FROM user_billing_addresses WHERE user_id = ?", [$user['id']]) ?: [];
    $private = ($user['customer_type'] ?? null) === 'private';
    return [
        'first_name' => $user['first_name'] ?? '',
        'last_name'  => $user['last_name'] ?? '',
        'company'    => $private ? '' : ($address['company'] ?? ''),
        'vat_id'     => $private ? '' : ($address['vat_id'] ?? ''),
        'email'      => $user['email'] ?? '',
        'street'     => $address['street'] ?? '',
        'zip'        => $address['zip'] ?? '',
        'city'       => $address['city'] ?? '',
        'country'    => $address['country'] ?? 'DE',
    ];
}

/**
 * Haben-Kontakt eines Nutzers: vorhandene haben_contact_id prüfen, sonst per E-Mail finden oder anlegen und speichern.
 * $override ergänzt oder ersetzt Kontaktdaten (z. B. die Rechnungsadresse einer Bestellung).
 * Liefert die Kontakt-ID oder null (Haben nicht konfiguriert, nicht erreichbar oder Nutzer unbekannt).
 */
function habenEnsureUserContact($userId, array $override = []): ?string
{
    if (!habenConfigured() || !$userId) {
        return null;
    }
    $db   = getDB();
    $user = $db->fetch("SELECT * FROM users WHERE id = ?", [$userId]);
    if (!$user) {
        return null;
    }
    $data = array_merge(habenUserContactData($user), array_filter($override, fn($v) => $v !== null && $v !== ''));

    $contactId = haben()->ensureContact($data, $user['haben_contact_id'] ?? null);
    if ($contactId && $contactId !== ($user['haben_contact_id'] ?? null)) {
        $db->execute("UPDATE users SET haben_contact_id = ? WHERE id = ?", [$contactId, $userId]);
    }
    return $contactId;
}

/**
 * Kontaktdaten eines Nutzers nach Haben übertragen (nach Profiländerung). Nur wenn es schon einen Kontakt gibt:
 * Angelegt wird er erst mit dem ersten Beleg, weil Kontakte in Haben versioniert sind und sich nicht löschen lassen,
 * oder auf Wunsch gleich beim Anlegen des Kontos im Admin (adminCreateUser).
 */
function syncUserToHaben($userId): bool
{
    if (!habenConfigured()) {
        return false;
    }
    $db   = getDB();
    $user = $db->fetch("SELECT * FROM users WHERE id = ?", [$userId]);
    if (!$user || empty($user['haben_contact_id'])) {
        return false;
    }
    $result = haben()->updateContact($user['haben_contact_id'], habenUserContactData($user));
    if ($result['success']) {
        return true;
    }
    if (($result['status'] ?? 0) !== 404) {
        return false;
    }
    return habenEnsureUserContact($userId) !== null;
}

/** Link auf das PDF einer Rechnung oder eines Angebots aus Haben (über die Website, mit Prüfung des Nutzers) */
function habenPdfLink(string $type, ?string $id): ?string
{
    if (!$id) {
        return null;
    }
    return '/api/haben-pdf.php?type=' . rawurlencode($type) . '&id=' . rawurlencode($id);
}

/**
 * Gespeicherter Beleg-Link, sofern er noch funktioniert. Links auf die entfernten Lexware-Endpunkte
 * (/api/lexware-…) liefern nichts mehr und werden ausgeblendet.
 */
function usableReceiptLink(?string $link): ?string
{
    if (!$link || strpos($link, '/api/lexware-') === 0) {
        return null;
    }
    return $link;
}

/**
 * Hinweis an den Admin, wenn ein Beleg in Haben Handarbeit braucht (z. B. Kleinunternehmergrenze bestätigen,
 * Haben nicht erreichbar). Schreibt ins Log, mailt an ADMIN_EMAIL und meldet, falls eingerichtet, den Titel nach Discord.
 */
function habenNotifyAdmin(string $title, string $message, ?string $url = null): void
{
    error_log('[Haben] ' . $title . ': ' . $message . ($url ? ' (' . $url . ')' : ''));
    // Volltext per Mail (eigener Mailserver); Discord bekommt nur den Titel, siehe DiscordService
    try {
        require_once __DIR__ . '/EmailService.php';
        $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        (new EmailService(getDB()->getPDO()))->sendCustomerEmail(null, defined('ADMIN_EMAIL') ? ADMIN_EMAIL : SITE_EMAIL, 'Buchhaltung: ' . $title,
            '<p>' . nl2br($h($message)) . '</p>' . ($url ? '<p><a href="' . $h($url) . '">' . $h($url) . '</a></p>' : ''), 'admin_haben_notice');
    } catch (Throwable $e) {
        error_log('[Haben] Hinweis-Mail fehlgeschlagen: ' . $e->getMessage());
    }
    try {
        require_once __DIR__ . '/DiscordService.php';
        $discord = new DiscordService();
        if ($discord->isConfigured()) {
            $embed = [
                'title'       => '📒 Buchhaltung: ' . $title,
                'description' => mb_substr($message, 0, 3500),
                'color'       => 0xF59E0B,
                'timestamp'   => date('c'),
            ];
            if ($url) {
                $embed['url'] = $url;
            }
            $discord->sendMessage('', [$embed]);
        }
    } catch (Throwable $e) {
        error_log('[Haben] Discord-Hinweis fehlgeschlagen: ' . $e->getMessage());
    }
}

/**
 * Ergebnis von createInvoice auswerten: Kleinunternehmer-Rückfrage oder Fehler an den Admin melden.
 * Liefert true, wenn eine Rechnung in Haben existiert (festgeschrieben oder als Entwurf zur Prüfung).
 */
function habenHandleInvoiceResult(array $result, string $context): bool
{
    if (!empty($result['needs_review'])) {
        $reason = ($result['code'] ?? '') === 'umsatzgrenze'
            ? 'Haben fragt die Kleinunternehmergrenze ab (' . ($result['error'] ?? '') . ')'
            : 'Haben kann noch nicht festschreiben: ' . ($result['error'] ?? '');
        habenNotifyAdmin(
            'Rechnung wartet auf Prüfung',
            $context . ': ' . $reason . '. Die Rechnung liegt als Entwurf vor; bitte in Haben ergänzen und festschreiben.',
            $result['data']['url'] ?? null
        );
        return true;
    }
    if (empty($result['success'])) {
        habenNotifyAdmin('Rechnung fehlgeschlagen', $context . ': ' . ($result['error'] ?? 'Unbekannter Fehler'));
        return false;
    }
    return true;
}

/**
 * Rechnung für eine schon über Stripe bezahlte Leistung (Abo-Periode, Bestellung, Domain):
 * Kontakt sicherstellen, Rechnung mit „bereits bezahlt“ (paidVia Stripe) anlegen und festschreiben.
 * Die Kennung bei Stripe ist die externe Referenz stripe-<ID> (Stripe-Rechnung in_… bei Abos, Zahlung pi_… sonst):
 * Ein erneut zugestellter Webhook liefert dieselbe Rechnung statt einer zweiten.
 *
 * $invoice: items[] oder service_name/description/amount, dazu optional service_from/service_to, order_reference
 * $contact: Kontaktdaten (first_name, last_name, company, email, street, zip, city, country); mit $userId ergänzt
 *           habenEnsureUserContact sie aus dem Nutzerkonto, ohne $userId wird per E-Mail gesucht oder angelegt.
 *
 * Antwort wie HabenService::createInvoice, zusätzlich receipt_link (null, solange die Rechnung Entwurf ist).
 */
function habenCreatePaidInvoice($userId, array $invoice, string $paymentRef, string $context, array $contact = [], ?string $paidOn = null): array
{
    if (!habenConfigured()) {
        return ['success' => false, 'error' => 'Haben ist nicht konfiguriert', 'receipt_link' => null];
    }
    $contactId = $userId ? habenEnsureUserContact($userId, $contact) : haben()->ensureContact($contact);
    if (!$contactId) {
        habenNotifyAdmin('Rechnung fehlgeschlagen', $context . ': Kontakt in Haben konnte nicht angelegt werden (Stripe ' . $paymentRef . ').');
        return ['success' => false, 'error' => 'Kein Kontakt in Haben', 'receipt_link' => null];
    }
    $result = haben()->createInvoice(array_merge([
        'contact_id'  => $contactId,
        'external_id' => HabenService::PAID_PREFIX . $paymentRef,
        'paid_via'    => 'Stripe',
        'paid_on'     => $paidOn ?: date('Y-m-d'),
    ], $invoice));
    habenHandleInvoiceResult($result, $context . ' (Stripe ' . $paymentRef . ')');
    $result['receipt_link'] = !empty($result['finalized']) ? habenPdfLink('invoice', $result['invoice_id']) : null;
    return $result;
}

/**
 * Darf der Nutzer diese Rechnung jetzt online bezahlen, und welcher Betrag ist offen?
 * Haben sieht eine Zahlung erst nach dem Bankabgleich; deshalb zählt auch der lokale Stand (Bestellung bezahlt)
 * und der Vermerk „bereits bezahlt“, damit niemand doppelt zahlt.
 *
 * Antwort: ok (bool), invoice (normalisiert), amount (Euro), error ([Titel, Text]) bei ok = false
 */
function habenPayableInvoice(string $invoiceId, $userId): array
{
    $deny = fn(string $title, string $text) => ['ok' => false, 'error' => [$title, $text], 'invoice' => null, 'amount' => 0];

    if (!habenConfigured()) {
        return $deny('Konfigurationsfehler', 'Die Buchhaltung ist nicht konfiguriert. Bitte kontaktieren Sie den Support.');
    }
    $db   = getDB();
    $user = $db->fetch("SELECT id, haben_contact_id FROM users WHERE id = ?", [$userId]);
    if (!$user || empty($user['haben_contact_id'])) {
        return $deny('Keine Rechnungen', 'Zu Ihrem Konto gibt es keine Rechnungen in meiner Buchhaltung.');
    }

    $result = haben()->getInvoice($invoiceId);
    if (!$result['success']) {
        return $deny('Rechnung nicht gefunden', 'Die angeforderte Rechnung konnte nicht gefunden werden.');
    }
    $invoice = $result['invoice'];
    if (($invoice['contact_id'] ?? null) !== $user['haben_contact_id']) {
        error_log("Invoice access denied: invoice contact {$invoice['contact_id']} != user contact {$user['haben_contact_id']}");
        return $deny('Zugriff verweigert', 'Sie haben keinen Zugriff auf diese Rechnung.');
    }
    if (($invoice['status'] ?? '') !== 'final') {
        return $deny('Noch nicht bereit', 'Diese Rechnung wird noch geprüft und kann noch nicht bezahlt werden.');
    }

    $localPaid = $db->fetch(
        "SELECT id FROM orders WHERE haben_invoice_id = ? AND (status = 'paid' OR payment_status = 'paid')",
        [$invoiceId]
    );
    $display = HabenService::displayStatus($invoice);
    if ($localPaid || $display === 'paid') {
        return $deny('Bereits bezahlt', 'Diese Rechnung wurde bereits bezahlt.');
    }
    if (!in_array($display, ['open', 'overdue'], true)) {
        return $deny('Ungültiger Status', 'Diese Rechnung kann nicht bezahlt werden.');
    }

    $amount = $invoice['open'] > 0 ? $invoice['open'] : $invoice['gross'];
    if ($amount <= 0) {
        return $deny('Ungültiger Betrag', 'Der Rechnungsbetrag ist ungültig.');
    }
    return ['ok' => true, 'invoice' => $invoice, 'amount' => $amount, 'error' => null];
}

/** Ist ein Fehlschlag von Haben vorübergehend (Netz, Server), sodass sich ein späterer Versuch lohnt? */
function habenTransientFailure(array $result): bool
{
    $status = (int) ($result['status'] ?? 0);
    return ($result['code'] ?? '') === 'network' || $status >= 500 || $status === 429;
}

<?php
/**
 * Domains: Freigabe, Registrierung nach Zahlung, Kündigung und Ende, Mails, DNS-Prüfung.
 * Wird von includes/domains.php geladen; Ablauf dort.
 */

/**
 * Statt zu mailen an einen Empfänger übergeben (Tests): fn(string $to, string $subject, string $body). Ohne Aufruf
 * gehen Mails an Kunden über EmailService und Meldungen an den Admin über habenNotifyAdmin (Mail und Discord).
 */
function domainOutbox(?callable $use = null): ?callable
{
    static $outbox = null;
    if ($use) {
        $outbox = $use;
    }
    return $outbox;
}

function domainNotifyAdmin(string $title, string $message, ?string $url = null): void
{
    if ($outbox = domainOutbox()) {
        $outbox('admin', $title, $message);
        return;
    }
    require_once __DIR__ . '/haben.php';
    habenNotifyAdmin('Domains: ' . $title, $message, $url);
}

/** Mail an den Kunden; Inhalt als HTML-Absätze */
function domainMailCustomer(array $row, string $subject, string $bodyHtml, string $buttonText, string $buttonUrl, string $type): void
{
    $user = getDB()->fetch("SELECT email, first_name, last_name FROM users WHERE id = ?", [$row['user_id']]);
    if (empty($user['email'])) {
        return;
    }
    $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
    $html = '<div style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">'
        . '<p>Hallo ' . $h($name ?: 'Kunde') . ',</p>' . $bodyHtml
        . '<p style="text-align:center;margin:28px 0;"><a href="' . $h($buttonUrl) . '" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;padding:12px 28px;border-radius:8px;font-weight:700;">' . $h($buttonText) . '</a></p>'
        . '<p style="color: #666; font-size: 14px; margin-top: 32px;">Mit freundlichen Grüßen<br>Phil Dohmeyer · Dohmeyer Systems</p></div>';
    if ($outbox = domainOutbox()) {
        $outbox($user['email'], $subject, $html);
        return;
    }
    try {
        require_once __DIR__ . '/EmailService.php';
        (new EmailService(getDB()->getPDO()))->sendCustomerEmail($row['user_id'], $user['email'], $subject, $html, $type);
    } catch (Throwable $e) {
        error_log('[Domains] Mail fehlgeschlagen: ' . $e->getMessage());
    }
}

// ── Freigabe (Admin) ──────────────────────────────────────────────────────────

/** Bestellung freigeben; der Kunde bekommt eine Mail mit dem Weg zur Zahlung. Antwort: success, error, warning */
function domainApprove(int $id, string $adminId): array
{
    domainsEnsureTables();
    $db  = getDB();
    $row = $db->fetch("SELECT * FROM domain_subscriptions WHERE id = ?", [$id]);
    if (!$row || $row['status'] !== 'pending_approval') {
        return ['success' => false, 'error' => 'Die Bestellung wartet nicht auf Freigabe.', 'warning' => null];
    }
    // Erneut prüfen: zwischen Bestellung und Freigabe kann die Domain vergeben worden sein
    $warning = null;
    $check = domainSkrime()->check($row['domain']);
    if (!$check['success']) {
        $warning = 'Verfügbarkeit ließ sich nicht prüfen (' . $check['error'] . ').';
    } elseif ($row['action'] === 'register' && !$check['available']) {
        return ['success' => false, 'error' => 'Die Domain ist inzwischen vergeben. Bitte ablehnen.', 'warning' => null];
    }
    $db->execute("UPDATE domain_subscriptions SET status = 'approved', approved_at = NOW(), decided_by = ? WHERE id = ? AND status = 'pending_approval'",
        [$adminId, $id]);
    securityLog('log', $adminId, 'domain_approved', json_encode(['id' => $id, 'domain' => $row['domain']]));
    $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    domainMailCustomer($row, 'Ihre Domain ' . $row['domain'] . ' ist freigegeben',
        '<p>ich habe Ihre Bestellung von <strong>' . $h($row['domain']) . '</strong> geprüft und freigegeben. Sobald Sie bezahlt haben, '
        . ($row['action'] === 'transfer' ? 'starte ich den Umzug.' : 'wird die Domain auf Sie registriert.') . '</p>'
        . '<p>Preis: ' . $h(formatPrice((float) $row['yearly_price'])) . ' im Jahr, jährlich im Voraus per Abo. Kündigen können Sie jederzeit zum Ende des bezahlten Jahres.</p>',
        'Jetzt bezahlen', SITE_URL . '/dashboard/domains', 'domain_approved');
    return ['success' => true, 'error' => null, 'warning' => $warning];
}

function domainReject(int $id, string $adminId, string $reason): array
{
    domainsEnsureTables();
    $db  = getDB();
    $row = $db->fetch("SELECT * FROM domain_subscriptions WHERE id = ?", [$id]);
    if (!$row || !in_array($row['status'], ['pending_approval', 'approved'], true) || !empty($row['stripe_subscription_id'])) {
        return ['success' => false, 'error' => 'Diese Bestellung lässt sich nicht mehr ablehnen.'];
    }
    $reason = mb_substr(trim($reason), 0, 500);
    $db->execute("UPDATE domain_subscriptions SET status = 'rejected', reject_reason = ?, decided_by = ?, auth_code = NULL WHERE id = ?",
        [$reason !== '' ? $reason : null, $adminId, $id]);
    securityLog('log', $adminId, 'domain_rejected', json_encode(['id' => $id, 'domain' => $row['domain']]));
    $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    domainMailCustomer($row, 'Ihre Bestellung von ' . $row['domain'],
        '<p>Ihre Bestellung von <strong>' . $h($row['domain']) . '</strong> kann ich leider nicht ausführen.'
        . ($reason !== '' ? ' Grund: ' . $h($reason) : '') . '</p><p>Es wurde nichts berechnet. Bei Fragen antworten Sie einfach auf diese Mail.</p>',
        'Zu meinen Domains', SITE_URL . '/dashboard/domains', 'domain_rejected');
    return ['success' => true, 'error' => null];
}

// ── Zahlung und Registrierung ─────────────────────────────────────────────────

/** Abo-Typ domain: bezahlte Periode (aus subscriptionPeriodPaid) */
function domainPeriodPaid(array $row, bool $isFirst, array $period): string
{
    if (empty($row['skrime_order_id'])) {
        return domainRegister((int) $row['id']);
    }
    return 'Domain ' . $row['domain'] . ' verlängert bis ' . $period['to'];
}

/**
 * Domain bei Skrime registrieren oder umziehen. Nur einmal gleichzeitig: der Statuswechsel auf registering sperrt.
 * Erlaubt für bezahlte Bestellungen ohne Skrime-Auftrag (active nach der Zahlung, failed nach einem Fehlschlag).
 */
function domainRegister(int $id): string
{
    domainsEnsureTables();
    $db = getDB();
    $locked = $db->execute("UPDATE domain_subscriptions SET status = 'registering', last_error = NULL
                            WHERE id = ? AND skrime_order_id IS NULL AND status IN ('active','failed','approved')
                              AND current_period_start IS NOT NULL", [$id]);
    if (!$locked) {
        return "Domain $id: nicht zur Registrierung bereit";
    }
    $row = $db->fetch("SELECT * FROM domain_subscriptions WHERE id = ?", [$id]);
    $contact = json_decode((string) $row['owner_json'], true) ?: [];
    $authCode = $row['action'] === 'transfer' ? secretOpen($row['auth_code']) : null;
    $result = domainSkrime()->order($row['domain'], $contact, $authCode);
    if (!$result['success']) {
        $error = mb_substr((string) ($result['error'] ?? 'unbekannter Fehler'), 0, 480);
        $db->execute("UPDATE domain_subscriptions SET status = 'failed', last_error = ? WHERE id = ?", [$error, $id]);
        domainNotifyAdmin('Registrierung fehlgeschlagen', "{$row['domain']} (Bestellung $id) ist bezahlt, Skrime lehnte ab: $error. "
            . 'Unter Admin → Domains erneut versuchen oder mit dem Kunden klären (ggf. erstatten und Abo kündigen).', SITE_URL . '/admin/domains');
        return "Domain {$row['domain']}: Registrierung fehlgeschlagen ($error)";
    }
    $expires = !empty($result['expires_at']) && strtotime((string) $result['expires_at']) ? date('Y-m-d', strtotime((string) $result['expires_at'])) : null;
    $autoRenew = !empty($result['auto_renew']);
    $db->execute("UPDATE domain_subscriptions SET status = 'active', skrime_order_id = ?, registered_at = NOW(), expires_at = ?, auth_code = NULL,
                         skrime_auto_renew = ? WHERE id = ?", [$result['order_id'] ?? 'ohne-id', $expires, $autoRenew ? 1 : 0, $id]);
    if (!$autoRenew) {
        // Skrime legt Domains laut Doku mit autoRenew = false an; ein Endpunkt zum Einschalten ist nicht dokumentiert
        domainNotifyAdmin('Auto-Renew bei Skrime einschalten', "{$row['domain']} (Bestellung $id) ist bei Skrime ohne automatische Verlängerung angelegt. "
            . 'Bitte im Skrime-Kundenbereich einschalten, sonst läuft die Domain' . ($expires ? ' am ' . date('d.m.Y', strtotime($expires)) : '')
            . ' aus, obwohl Stripe weiter abbucht. Danach unter Admin → Domains abhaken.', SITE_URL . '/admin/domains');
    }
    $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $transfer = $row['action'] === 'transfer';
    domainMailCustomer($row, $transfer ? 'Der Umzug von ' . $row['domain'] . ' läuft' : 'Ihre Domain ' . $row['domain'] . ' ist registriert',
        ($transfer
            ? '<p>Die Zahlung ist eingegangen und der Umzug von <strong>' . $h($row['domain']) . '</strong> ist beauftragt. Je nach Endung dauert er einige Tage; bei manchen muss der bisherige Anbieter noch zustimmen.</p>'
            : '<p>Die Zahlung ist eingegangen und <strong>' . $h($row['domain']) . '</strong> ist auf Sie registriert.</p>')
            . '<p>DNS-Einträge und Nameserver stellen Sie im Kundenbereich ein. Die Rechnung finden Sie dort unter „Rechnungen“.</p>',
        'Domain verwalten', SITE_URL . '/dashboard/domains', 'domain_registered');
    return "Domain {$row['domain']}: " . ($transfer ? 'Umzug beauftragt' : 'registriert') . ' (Skrime ' . ($result['order_id'] ?? '?') . ')';
}

// ── Kündigung und Ende ────────────────────────────────────────────────────────

/** Kündigung zum Ende des bezahlten Jahres. Antwort: success, error, end */
function domainCancel(array $row): array
{
    $stripeId = $row['stripe_subscription_id'] ?? null;
    if ($stripeId) {
        $res = stripe()->updateSubscription($stripeId, ['cancel_at_period_end' => true]);
        if (!$res['success'] && ($res['code'] ?? '') !== 'resource_missing') {
            error_log('[Domains] Kündigung bei Stripe: ' . ($res['error'] ?? 'unbekannt'));
            return ['success' => false, 'error' => 'Stripe nicht erreichbar', 'end' => null];
        }
    }
    getDB()->execute("UPDATE domain_subscriptions SET cancel_at_period_end = 1, cancelled_at = COALESCE(cancelled_at, NOW()) WHERE id = ?", [$row['id']]);
    $end = $row['current_period_end'] ?: $row['next_billing_date'];
    domainNotifyAdmin('Domain gekündigt', "{$row['domain']} (Abo {$row['id']}) ist zum " . ($end ? date('d.m.Y', strtotime($end)) : 'Periodenende')
        . ' gekündigt. Bitte bei Skrime die automatische Verlängerung ausschalten, damit die Domain nicht weiterläuft.');
    return ['success' => true, 'error' => null, 'end' => $end];
}

/** customer.subscription.updated: Kündigung zum Periodenende spiegeln, Zahlungsrückstand vermerken */
function domainSubscriptionChanged(array $row, array $subscription): void
{
    $cancel = !empty($subscription['cancel_at_period_end']) ? 1 : 0;
    getDB()->execute("UPDATE domain_subscriptions SET cancel_at_period_end = ?,
                             cancelled_at = CASE WHEN ? = 1 THEN COALESCE(cancelled_at, NOW()) ELSE NULL END,
                             status = CASE WHEN status IN ('active','past_due') THEN ? ELSE status END
                      WHERE id = ?", [$cancel, $cancel, ($subscription['status'] ?? '') === 'past_due' ? 'past_due' : 'active', $row['id']]);
}

/** customer.subscription.deleted: Abo zu Ende, die Domain bei Skrime auslaufen lassen (Handarbeit, siehe domains.php) */
function domainSubscriptionEnd(array $row): string
{
    if (($row['status'] ?? '') === 'cancelled') {
        return "domain {$row['id']}: schon beendet";
    }
    getDB()->execute("UPDATE domain_subscriptions SET status = 'cancelled', cancelled_at = COALESCE(cancelled_at, NOW()) WHERE id = ?", [$row['id']]);
    domainNotifyAdmin('Domain-Abo beendet', "{$row['domain']} (Abo {$row['id']}, Kunde {$row['user_id']}): Das Abo ist beendet"
        . (!empty($row['skrime_order_id']) ? '. Bitte die Domain bei Skrime auslaufen lassen oder löschen, sofern sie nicht umgezogen ist.' : ', registriert war sie nicht.'));
    return "domain {$row['id']}: Abo beendet";
}

// ── DNS ───────────────────────────────────────────────────────────────────────

/**
 * DNS-Einträge aus dem Formular prüfen. Antwort: records (bereinigt), errors (Zeilennummer ab 1 => Text).
 * Name relativ zur Domain (@ oder leer = die Domain selbst; an Skrime geht @ wie in deren Doku), Daten je Typ.
 * Die MX-Priorität steht im Wert („10 mail.example.de“); ein eigenes Feld dafür kennt die Skrime-Schnittstelle nicht.
 */
function domainValidateDnsRecords(array $rows): array
{
    $records = [];
    $errors = [];
    $host = '/^(?=.{1,253}\.?$)([a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9])?\.)*[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9])?\.?$/i';
    foreach (array_values($rows) as $i => $r) {
        $name = strtolower(trim((string) ($r['name'] ?? '')));
        $type = strtoupper(trim((string) ($r['type'] ?? '')));
        $data = trim((string) ($r['data'] ?? ''));
        if ($name === '' && $data === '') {
            continue;   // leere Zeile im Formular
        }
        $line = $i + 1;
        if ($name === '') $name = '@';
        if (!in_array($type, SkrimeService::DNS_TYPES, true)) {
            $errors[$line] = 'Unbekannter Typ.';
        } elseif ($name !== '@' && !preg_match('/^(\*\.)?([a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9])?)(\.[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9])?)*$|^\*$/', $name)) {
            $errors[$line] = 'Der Name darf nur Buchstaben, Ziffern, Bindestriche, Unterstriche und Punkte enthalten.';
        } elseif ($data === '' || mb_strlen($data) > 1024 || preg_match('/[\r\n]/', $data)) {
            $errors[$line] = 'Bitte einen Wert angeben (eine Zeile, höchstens 1024 Zeichen).';
        } elseif ($type === 'A' && !filter_var($data, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $errors[$line] = 'Ein A-Eintrag braucht eine IPv4-Adresse, z. B. 203.0.113.10.';
        } elseif ($type === 'AAAA' && !filter_var($data, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $errors[$line] = 'Ein AAAA-Eintrag braucht eine IPv6-Adresse.';
        } elseif (in_array($type, ['CNAME', 'ALIAS'], true) && !preg_match($host, $data)) {
            $errors[$line] = 'Bitte einen Hostnamen angeben, z. B. ziel.example.com.';
        } elseif ($type === 'CNAME' && $name === '@') {
            $errors[$line] = 'Ein CNAME geht nicht auf der Domain selbst (@). Nehmen Sie dafür ALIAS.';
        } elseif ($type === 'MX' && !preg_match('/^\d{1,5}\s+\S+$/', $data)) {
            $errors[$line] = 'Ein MX-Eintrag braucht Priorität und Mailserver, z. B. „10 mail.example.de“.';
        }
        if (!isset($errors[$line])) {
            $records[] = ['name' => $name, 'type' => $type, 'data' => $data];
        }
    }
    if (count($records) > 100) {
        $errors[0] = 'Höchstens 100 Einträge.';
    }
    return ['records' => $records, 'errors' => $errors];
}

// ── Endungen und Preise (Admin) ───────────────────────────────────────────────

/**
 * Endung anlegen oder ändern. $in: tld, price_yearly (Komma oder Punkt), description, popular, active.
 * Antwort: success, error
 */
function domainTldSave(array $in): array
{
    domainsEnsureTables();
    $tld = ltrim(strtolower(trim((string) ($in['tld'] ?? ''))), '.');
    if (!preg_match('/^[a-z0-9-]{2,63}(\.[a-z0-9-]{2,63})?$/', $tld)) {
        return ['success' => false, 'error' => 'Ungültige Endung, z. B. de oder co.uk.'];
    }
    if ($tld === 'it') {
        return ['success' => false, 'error' => 'Für .it verlangt Skrime eine Steuer- oder Ausweisnummer des Inhabers (regCode); das fragt die Bestellung nicht ab.'];
    }
    $price = str_replace(',', '.', trim((string) ($in['price_yearly'] ?? '')));
    if (!is_numeric($price) || (float) $price <= 0 || (float) $price > 10000) {
        return ['success' => false, 'error' => 'Bitte einen Jahrespreis über 0 angeben.'];
    }
    getDB()->execute("INSERT INTO domain_tlds (tld, price_yearly, description, popular, active, created_at, updated_at)
                      VALUES (?, ?, ?, ?, ?, NOW(), NOW())
                      ON DUPLICATE KEY UPDATE price_yearly = VALUES(price_yearly), description = VALUES(description),
                                              popular = VALUES(popular), active = VALUES(active), updated_at = NOW()",
        [$tld, round((float) $price, 2), mb_substr(trim((string) ($in['description'] ?? '')), 0, 255) ?: null,
         !empty($in['popular']) ? 1 : 0, !empty($in['active']) ? 1 : 0]);
    return ['success' => true, 'error' => null];
}

/** Alle Endungen (auch inaktive) für den Admin */
function domainAllTlds(): array
{
    domainsEnsureTables();
    return getDB()->fetchAll("SELECT * FROM domain_tlds ORDER BY active DESC, popular DESC, tld");
}

/** Einkaufspreise bei Skrime als Richtwert im Admin; ob Skrime sie netto oder brutto meint, ist hier nicht belegt */
function domainSkrimePrices(): array
{
    $res = domainSkrime()->pricelist();
    return $res['success'] ? $res['prices'] : [];
}

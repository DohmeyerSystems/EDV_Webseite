<?php
require_once __DIR__ . '/secret-box.php'; // Plesk-Passwörter verschlüsselt speichern
/**
 * Abos über Stripe Billing: Discord-Bot-Hosting, Webspace, HostDesk, Monats-Pakete aus dem Service-Katalog
 * (Wartung, Managed Minecraft, Plugin-Flat, Technik-Sparring; includes/service-catalog.php) und Software-Lizenzen im
 * Monatsabo (Statusseite; includes/license-subscriptions.php) sowie Domains im Jahresabo (includes/domains.php).
 *
 * Ablauf:
 *  1. Die Website legt das Abo lokal an (Status pending) und startet subscriptionStartCheckout().
 *  2. Stripe Checkout legt das Stripe-Abo an; metadata.type und metadata.local_id verweisen auf die lokale Zeile.
 *  3. Jede bezahlte Periode kommt als invoice.paid → subscriptionPeriodPaid(): Zahlung vermerken, Rechnung in Haben
 *     (bereits bezahlt über Stripe, Referenz stripe-<Stripe-Rechnung>), dann bereitstellen (erste Zahlung) bzw.
 *     verlängern. Die Stripe-Rechnung ist nur der Zahlungsbeleg von Stripe; die Rechnung nach UStG kommt aus Haben.
 *  4. invoice.payment_failed vermerkt den Fehlschlag; Stripe versucht es nach den Einstellungen im Dashboard erneut.
 *  5. customer.subscription.deleted beendet die Leistung.
 *
 * Altabos aus der Mollie-Zeit (ohne stripe_subscription_id) bekommen über cron/stripe-legacy-renewals.php einen
 * Zahlungslink; die erste Abbuchung bei Stripe liegt dann am Ende der schon bezahlten Periode (trial_end).
 */
require_once __DIR__ . '/payments.php';
require_once __DIR__ . '/haben.php';
require_once __DIR__ . '/products.php';
require_once __DIR__ . '/license-subscriptions.php';
require_once __DIR__ . '/domains.php';

const SUBSCRIPTION_TYPES = ['discord_bot', 'webspace', 'hostdesk', 'service', 'license', 'domain'];

/** Tabelle des lokalen Abos und seiner Zahlungen je Typ */
function subscriptionTables(string $type): array
{
    return [
        'discord_bot' => ['discord_bot_subscriptions', 'discord_bot_payments'],
        'webspace'    => ['webspace_subscriptions', 'webspace_payments'],
        'hostdesk'    => ['hostdesk_subscriptions', 'hostdesk_payments'],
        'service'     => ['service_subscriptions', 'service_subscription_payments'],
        'license'     => ['license_subscriptions', 'license_subscription_payments'],
        'domain'      => ['domain_subscriptions', 'domain_subscription_payments'],
    ][$type] ?? throw new InvalidArgumentException("Unbekannter Abo-Typ $type");
}

/**
 * Was Stripe zu einem lokalen Abo wissen muss: Kunde, Betrag je Periode, Bezeichnung, Rücksprung; interval (month,
 * Vorgabe) und unit (Einheit der Rechnungsposition in Haben, Vorgabe Monat) nur, wo sie abweichen.
 * Liefert null, wenn das Abo fehlt.
 */
function subscriptionDescriptor(string $type, int $localId): ?array
{
    $db = getDB();
    if ($type === 'discord_bot') {
        $row = $db->fetch("
            SELECT s.*, srv.name AS server_name, p.name AS plan_name, p.monthly_price, p.ram_mb, p.cpu_percent
            FROM discord_bot_subscriptions s
            JOIN discord_bot_servers srv ON srv.id = s.server_id
            JOIN discord_bot_plans p ON p.id = srv.plan_id
            WHERE s.id = ?", [$localId]);
        if (!$row) return null;
        return [
            'row'         => $row,
            'user_id'     => $row['user_id'],
            'amount'      => (float) $row['monthly_price'],
            'name'        => 'Discord Bot Hosting – ' . $row['plan_name'] . ' – ' . $row['server_name'],
            'description' => $row['ram_mb'] . ' MB RAM, ' . $row['cpu_percent'] . ' % CPU',
            'success_url' => stripeReturnUrl('/dashboard/discord-bots', ['payment' => 'success', 'subscription' => $localId]),
            'cancel_url'  => SITE_URL . '/dashboard/discord-bots?payment=cancelled',
        ];
    }
    if ($type === 'webspace') {
        $row = $db->fetch("SELECT * FROM webspace_subscriptions WHERE id = ?", [$localId]);
        if (!$row) return null;
        return [
            'row'         => $row,
            'user_id'     => $row['user_id'],
            'amount'      => (float) $row['monthly_price'],
            'name'        => 'Webspace ' . ($row['package_name'] ?? $row['package']) . ' – ' . $row['domain'],
            'description' => null,
            'success_url' => stripeReturnUrl('/dashboard/webspaces', ['payment' => 'success', 'sub' => $localId]),
            'cancel_url'  => SITE_URL . '/dashboard/webspaces?payment=cancelled',
        ];
    }
    if ($type === 'service') {
        $row = $db->fetch("SELECT * FROM service_subscriptions WHERE id = ?", [$localId]);
        if (!$row) return null;
        return [
            'row'         => $row,
            'user_id'     => $row['user_id'],
            'amount'      => (float) $row['monthly_price'],
            'name'        => $row['service_name'] . ' (monatlich)',
            'description' => 'Dohmeyer Systems – monatlich kündbar',
            'success_url' => stripeReturnUrl('/dashboard/abos', ['payment' => 'success', 'abo' => $localId]),
            'cancel_url'  => SITE_URL . '/dashboard/abos?payment=cancelled',
        ];
    }
    if ($type === 'license') {
        $row = $db->fetch("SELECT s.*, p.name AS product_name, p.slug AS product_slug FROM license_subscriptions s
                           JOIN license_products p ON p.id = s.product_id WHERE s.id = ?", [$localId]);
        if (!$row) return null;
        return [
            'row'         => $row,
            'user_id'     => $row['user_id'],
            'amount'      => (float) $row['monthly_price'],
            'name'        => $row['product_name'] . ' – Lizenz (monatlich)',
            'description' => 'Softwarelizenz mit Updates, monatlich kündbar',
            'success_url' => stripeReturnUrl('/dashboard/licenses', ['payment' => 'success', 'sub' => $localId]),
            'cancel_url'  => SITE_URL . '/' . licenseProductPath($row['product_slug']) . '?payment=cancelled',
        ];
    }
    if ($type === 'domain') {
        domainsEnsureTables();
        $row = $db->fetch("SELECT * FROM domain_subscriptions WHERE id = ?", [$localId]);
        if (!$row) return null;
        return [
            'row'         => $row,
            'user_id'     => $row['user_id'],
            'amount'      => (float) $row['yearly_price'],
            'interval'    => 'year',
            'unit'        => 'Psch.',
            'name'        => 'Domain ' . $row['domain'] . ' (jährlich)',
            'description' => ($row['action'] === 'transfer' ? 'Umzug und Registrierung' : 'Registrierung') . ' für ein Jahr, jährlich kündbar zum Ende des Jahres',
            'success_url' => stripeReturnUrl('/dashboard/domains', ['payment' => 'success', 'domain' => $localId]),
            'cancel_url'  => SITE_URL . '/dashboard/domains?payment=cancelled',
        ];
    }
    $row = $db->fetch("SELECT * FROM hostdesk_subscriptions WHERE id = ?", [$localId]);
    if (!$row) return null;
    return [
        'row'         => $row,
        'user_id'     => $row['user_id'] ?: null,
        'amount'      => (float) ($row['amount'] ?: HOSTDESK_MONTHLY_PRICE),
        'name'        => hostdeskPackage($row['package'] ?? null)['label'] . ' (monatlich) – ' . $row['domain'],
        'description' => 'HostDesk Hosting-Panel Lizenz – Dohmeyer Systems',
        'success_url' => stripeReturnUrl('/hostdesk', ['payment' => 'success', 'sub' => $localId]),
        'cancel_url'  => SITE_URL . '/hostdesk?payment=cancelled',
    ];
}

/** Stripe-Kunde für ein Abo: über das Nutzerkonto, bei HostDesk ohne Konto über die E-Mail der Anfrage */
function subscriptionCustomer(string $type, array $descriptor): ?string
{
    if (!empty($descriptor['user_id'])) {
        return stripeCustomerForUser($descriptor['user_id']);
    }
    $row = $descriptor['row'];
    if (!empty($row['stripe_customer_id'])) {
        return $row['stripe_customer_id'];
    }
    $customerId = stripeCreateCustomer((string) $row['email'], (string) ($row['name'] ?? ''), [$type . '_subscription' => (string) $row['id']]);
    if ($customerId) {
        getDB()->execute("UPDATE " . subscriptionTables($type)[0] . " SET stripe_customer_id = ? WHERE id = ?", [$customerId, $row['id']]);
    }
    return $customerId;
}

/**
 * Checkout für ein lokales Abo starten. Bei einem Altabo mit noch laufender, schon bezahlter Periode beginnt die
 * Abbuchung bei Stripe erst an deren Ende (trial_end).
 * Antwort wie stripeCheckoutSubscription: success, url, id, error
 */
function subscriptionStartCheckout(string $type, int $localId): array
{
    $descriptor = subscriptionDescriptor($type, $localId);
    if (!$descriptor) {
        return ['success' => false, 'url' => null, 'id' => null, 'error' => 'Abo nicht gefunden'];
    }
    $row = $descriptor['row'];
    if (!empty($row['stripe_subscription_id']) && in_array($row['status'], ['active', 'pending_payment', 'pending'], true)) {
        $existing = stripe()->retrieveSubscription($row['stripe_subscription_id']);
        if ($existing['success'] && in_array($existing['data']['status'] ?? '', ['active', 'trialing', 'past_due'], true)) {
            return ['success' => false, 'url' => null, 'id' => null, 'error' => 'Das Abo läuft bereits über Stripe.'];
        }
    }
    $customer = subscriptionCustomer($type, $descriptor);
    if (!$customer) {
        return ['success' => false, 'url' => null, 'id' => null, 'error' => 'Stripe-Kunde konnte nicht angelegt werden'];
    }
    $trialEnd = null;
    if (!empty($row['next_billing_date']) && ($row['status'] ?? '') === 'active') {
        $trialEnd = strtotime($row['next_billing_date'] . ' 00:00:00');
    }
    return stripeCheckoutSubscription([
        'customer'    => $customer,
        'amount'      => $descriptor['amount'],
        'interval'    => $descriptor['interval'] ?? 'month',
        'name'        => $descriptor['name'],
        'description' => $descriptor['description'],
        'metadata'    => ['type' => $type, 'local_id' => $localId, 'user_id' => $descriptor['user_id'] ?? ''],
        'success_url' => $descriptor['success_url'],
        'cancel_url'  => $descriptor['cancel_url'],
        'reference'   => $type . '-' . $localId,
        'trial_end'   => $trialEnd,
    ]);
}

// ── Webhook-Handler ───────────────────────────────────────────────────────────

/** checkout.session.completed im Modus subscription: Stripe-Abo mit dem lokalen Abo verbinden */
function subscriptionCheckoutCompleted(array $session): string
{
    $type    = $session['metadata']['type'] ?? '';
    $localId = (int) ($session['metadata']['local_id'] ?? 0);
    if (!in_array($type, SUBSCRIPTION_TYPES, true) || !$localId) {
        return 'ignoriert: kein Abo der Website';
    }
    $subscriptionId = is_array($session['subscription'] ?? null) ? $session['subscription']['id'] : ($session['subscription'] ?? null);
    $customerId     = is_array($session['customer'] ?? null) ? $session['customer']['id'] : ($session['customer'] ?? null);
    getDB()->execute("UPDATE " . subscriptionTables($type)[0] . " SET stripe_subscription_id = ?, stripe_customer_id = ? WHERE id = ?",
        [$subscriptionId, $customerId, $localId]);
    return "$type $localId mit Stripe-Abo $subscriptionId verbunden";
}

/** checkout.session.expired im Modus subscription: nie bezahlte Neubestellung verwerfen */
function subscriptionCheckoutExpired(array $session): string
{
    $type    = $session['metadata']['type'] ?? '';
    $localId = (int) ($session['metadata']['local_id'] ?? 0);
    if (!in_array($type, SUBSCRIPTION_TYPES, true) || !$localId) {
        return 'ignoriert: kein Abo der Website';
    }
    $db = getDB();
    [$table] = subscriptionTables($type);
    $changed = $db->execute("UPDATE $table SET status = 'cancelled' WHERE id = ? AND status IN ('pending', 'pending_payment')
                             AND stripe_subscription_id IS NULL", [$localId]);
    if ($changed && $type === 'discord_bot') {
        $db->execute("UPDATE discord_bot_servers SET status = 'cancelled' WHERE subscription_id = ? AND status = 'pending'", [$localId]);
    }
    return $changed ? "$type $localId: Checkout abgelaufen, verworfen" : "$type $localId: Checkout abgelaufen, Abo bleibt";
}

/** invoice.paid: bezahlte Periode eines Abos */
function subscriptionPeriodPaid(array $invoice): string
{
    $metadata = stripeInvoiceSubscriptionMetadata($invoice);
    $type     = $metadata['type'] ?? '';
    $localId  = (int) ($metadata['local_id'] ?? 0);
    if (!in_array($type, SUBSCRIPTION_TYPES, true) || !$localId) {
        return 'ignoriert: Rechnung gehört zu keinem Abo der Website';
    }
    $descriptor = subscriptionDescriptor($type, $localId);
    if (!$descriptor) {
        return "$type $localId nicht gefunden";
    }
    $db = getDB();
    [$subTable, $payTable] = subscriptionTables($type);
    $stripeInvoiceId = (string) $invoice['id'];
    $amountCents     = (int) ($invoice['amount_paid'] ?? 0);
    $period          = stripeInvoicePeriod($invoice);
    $isFirst         = in_array($descriptor['row']['status'], ['pending', 'pending_payment'], true)
                       || ($invoice['billing_reason'] ?? '') === 'subscription_create';

    $db->execute("UPDATE $subTable SET stripe_subscription_id = COALESCE(stripe_subscription_id, ?) WHERE id = ?",
        [stripeInvoiceSubscriptionId($invoice), $localId]);

    // 0 € (Probezeit bis zum Ende einer schon bezahlten Altabo-Periode): nur verbinden, keine Rechnung
    if ($amountCents === 0) {
        return "$type $localId: Stripe-Abo ohne Betrag gestartet (erste Abbuchung am " . $period['next'] . ')';
    }

    $amount   = round($amountCents / 100, 2);
    $existing = $db->fetch("SELECT id, haben_invoice_id FROM $payTable WHERE stripe_invoice_id = ?", [$stripeInvoiceId]);
    if ($existing && $existing['haben_invoice_id']) {
        return "$type $localId: Stripe-Rechnung $stripeInvoiceId schon verarbeitet";
    }
    $isNewPayment = !$existing;
    if ($isNewPayment) {
        $paymentId = subscriptionRecordPayment($type, $descriptor['row'], $stripeInvoiceId, $amount);
        $db->execute("UPDATE $subTable SET status = 'active', current_period_start = ?, current_period_end = ?, next_billing_date = ?
                      WHERE id = ?", [$period['from'], $period['next'], $period['next'], $localId]);
    } else {
        // Zahlung schon vermerkt, aber noch ohne Rechnung (Haben war beim ersten Versuch nicht erreichbar): nachholen
        $paymentId = (int) $existing['id'];
    }

    // Rechnung in Haben; Upgrade-Anteile tragen den Zeitraum der Stripe-Rechnung. Die Referenz stripe-<Rechnung>
    // verhindert eine zweite Rechnung, auch wenn dieser Schritt wiederholt wird.
    $isProration = ($invoice['billing_reason'] ?? '') === 'subscription_update';
    $paidAt      = min((int) ($invoice['status_transitions']['paid_at'] ?? time()), time());
    $habenResult = habenCreatePaidInvoice($descriptor['user_id'], [
        'items'        => [[
            'name'        => $isProration ? $descriptor['name'] . ' (Planwechsel, anteilig)' : $descriptor['name'],
            'description' => $descriptor['description'] ?? '',
            'quantity'    => 1,
            'unit'        => $isProration ? 'Psch.' : ($descriptor['unit'] ?? 'Monat'),
            'price'       => $amount,
        ]],
        'service_from' => $period['from'],
        'service_to'   => $period['to'],
    ], $stripeInvoiceId, $descriptor['name'], subscriptionContactOverride($type, $descriptor['row']), date('Y-m-d', $paidAt));
    if (!empty($habenResult['invoice_id'])) {
        $db->execute("UPDATE $payTable SET haben_invoice_id = ?, haben_invoice_number = ? WHERE id = ?",
            [$habenResult['invoice_id'], $habenResult['invoice_number'], $paymentId]);
        // Beleg-Link: Discord-Bot-Zahlungen führen ihn in receipt_link, HostDesk in pdf_url; Webspace zeigt die Rechnung über Haben
        $linkColumn = ['discord_bot' => 'receipt_link', 'hostdesk' => 'pdf_url', 'service' => 'receipt_link', 'license' => 'receipt_link', 'domain' => 'receipt_link'][$type] ?? null;
        if ($linkColumn && !empty($habenResult['receipt_link'])) {
            $db->execute("UPDATE $payTable SET $linkColumn = ? WHERE id = ?", [$habenResult['receipt_link'], $paymentId]);
        }
    }

    $activation = 'Leistung schon bereitgestellt';
    if ($isNewPayment) {
        $activation = match ($type) {
            'discord_bot' => discordBotPeriodPaid($descriptor['row'], $isFirst),
            'webspace'    => webspacePeriodPaid($descriptor['row'], $isFirst),
            'hostdesk'    => hostdeskPeriodPaid($descriptor['row'], $isFirst, $amount, $period, $habenResult['invoice_number'] ?? null),
            'service'     => servicePeriodPaid($descriptor['row'], $isFirst),
            'license'     => licenseSubscriptionPeriodPaid($descriptor['row'], $isFirst, $period),
            'domain'      => domainPeriodPaid($descriptor['row'], $isFirst, $period),
        };
    }

    // Haben vorübergehend nicht erreichbar: Fehler melden, damit Stripe das Ereignis erneut zustellt
    if (empty($habenResult['invoice_id']) && habenTransientFailure($habenResult)) {
        throw new RuntimeException("$type $localId: Zahlung vermerkt, Rechnung in Haben folgt bei erneuter Zustellung (" . ($habenResult['error'] ?? '') . ')');
    }
    return "$type $localId: " . number_format($amount, 2, ',', '.') . " € bezahlt ($stripeInvoiceId), $activation";
}

function subscriptionRecordPayment(string $type, array $row, string $stripeInvoiceId, float $amount): int
{
    $db = getDB();
    [, $payTable] = subscriptionTables($type);
    if ($type === 'hostdesk') {
        $db->execute("INSERT INTO hostdesk_payments (subscription_id, stripe_invoice_id, amount, status, paid_at) VALUES (?, ?, ?, 'paid', NOW())",
            [$row['id'], $stripeInvoiceId, $amount]);
    } else {
        $db->execute("INSERT INTO $payTable (subscription_id, user_id, stripe_invoice_id, amount, status, paid_at, created_at)
                      VALUES (?, ?, ?, ?, 'paid', NOW(), NOW())", [$row['id'], $row['user_id'], $stripeInvoiceId, $amount]);
    }
    return (int) $db->lastInsertId();
}

/** Kontaktdaten für Haben, wenn das Abo eigene hat (HostDesk-Anfrage ohne Konto) */
function subscriptionContactOverride(string $type, array $row): array
{
    if ($type !== 'hostdesk') {
        return [];
    }
    $nameParts = explode(' ', (string) $row['name'], 2);
    return [
        'first_name' => $nameParts[0],
        'last_name'  => $nameParts[1] ?? '',
        'company'    => $row['company'] ?? '',
        'email'      => $row['email'],
        'street'     => $row['street'] ?? '',
        'zip'        => $row['zip'] ?? '',
        'city'       => $row['city'] ?? '',
        'country'    => $row['country'] ?: 'DE',
    ];
}

/** invoice.payment_failed */
function subscriptionPaymentFailed(array $invoice): string
{
    $metadata = stripeInvoiceSubscriptionMetadata($invoice);
    $type     = $metadata['type'] ?? '';
    $localId  = (int) ($metadata['local_id'] ?? 0);
    if (!in_array($type, SUBSCRIPTION_TYPES, true) || !$localId) {
        return 'ignoriert: Rechnung gehört zu keinem Abo der Website';
    }
    $amount = round(((int) ($invoice['amount_due'] ?? 0)) / 100, 2);
    habenNotifyAdmin('Abbuchung fehlgeschlagen',
        "$type $localId: " . number_format($amount, 2, ',', '.') . " € (Stripe-Rechnung {$invoice['id']}). Stripe versucht es erneut; " .
        'danach greift die Sperre der Website nach Fälligkeit.');
    return "$type $localId: Abbuchung fehlgeschlagen";
}

/** customer.subscription.updated / deleted */
function subscriptionChanged(array $subscription, string $eventType): string
{
    $type    = $subscription['metadata']['type'] ?? '';
    $localId = (int) ($subscription['metadata']['local_id'] ?? 0);
    if (!in_array($type, SUBSCRIPTION_TYPES, true) || !$localId) {
        return 'ignoriert: kein Abo der Website';
    }
    $db = getDB();
    [$table] = subscriptionTables($type);
    $row = $db->fetch("SELECT * FROM $table WHERE id = ?", [$localId]);
    if (!$row) {
        return "$type $localId nicht gefunden";
    }
    if ($eventType === 'customer.subscription.deleted') {
        return subscriptionEnded($type, $row);
    }
    // Nur den Stand der Kündigung zum Periodenende spiegeln; Zahlungen kommen über invoice.paid
    if ($type === 'service') {
        $db->execute("UPDATE service_subscriptions SET cancel_at_period_end = ?,
                             cancelled_at = CASE WHEN ? = 1 THEN COALESCE(cancelled_at, NOW()) ELSE NULL END,
                             status = CASE WHEN status IN ('active', 'past_due') THEN ? ELSE status END
                      WHERE id = ?", [!empty($subscription['cancel_at_period_end']) ? 1 : 0, !empty($subscription['cancel_at_period_end']) ? 1 : 0,
                                      ($subscription['status'] ?? '') === 'past_due' ? 'past_due' : 'active', $localId]);
    }
    if ($type === 'license') {
        licenseSubscriptionChanged($row, $subscription);
    }
    if ($type === 'domain') {
        domainSubscriptionChanged($row, $subscription);
    }
    if ($type === 'discord_bot') {
        if (!empty($subscription['cancel_at_period_end']) && empty($row['cancelled_at'])) {
            $db->execute("UPDATE discord_bot_subscriptions SET cancelled_at = NOW(), cancel_reason = 'Über Stripe gekündigt' WHERE id = ?", [$localId]);
        } elseif (empty($subscription['cancel_at_period_end']) && !empty($row['cancelled_at']) && $row['status'] === 'active') {
            $db->execute("UPDATE discord_bot_subscriptions SET cancelled_at = NULL, cancel_reason = NULL WHERE id = ?", [$localId]);
        }
    }
    if ($type === 'hostdesk') {
        hostdeskSubscriptionChanged($row, $subscription);
    }
    if ($type === 'webspace') {
        // Kündigung über das Stripe-Portal oder den Kundenbereich: cancelled_at markiert „gekündigt zum Periodenende“
        if (!empty($subscription['cancel_at_period_end']) && empty($row['cancelled_at'])) {
            $db->execute("UPDATE webspace_subscriptions SET cancelled_at = NOW() WHERE id = ?", [$localId]);
        } elseif (empty($subscription['cancel_at_period_end']) && !empty($row['cancelled_at']) && $row['status'] !== 'cancelled') {
            $db->execute("UPDATE webspace_subscriptions SET cancelled_at = NULL WHERE id = ?", [$localId]);
        }
    }
    return "$type $localId: Stripe-Status " . ($subscription['status'] ?? '?') . (!empty($subscription['cancel_at_period_end']) ? ', kündigt zum Periodenende' : '');
}

/** Das Stripe-Abo ist beendet (gekündigt oder nach erfolglosen Abbuchungen): Leistung beenden */
function subscriptionEnded(string $type, array $row): string
{
    $db = getDB();
    if ($type === 'discord_bot') {
        $db->execute("UPDATE discord_bot_subscriptions SET status = 'cancelled', cancelled_at = COALESCE(cancelled_at, NOW()) WHERE id = ?", [$row['id']]);
        $server = $db->fetch("SELECT * FROM discord_bot_servers WHERE subscription_id = ?", [$row['id']]);
        if ($server && $server['status'] === 'active') {
            try {
                require_once __DIR__ . '/PterodactylService.php';
                $pterodactyl = new PterodactylService($db->getConnection());
                if ($pterodactyl->isConfigured() && $server['pterodactyl_server_id']) {
                    $pterodactyl->suspendServer($server['pterodactyl_server_id']);
                }
            } catch (Exception $e) {
                error_log('[Abo] Sperren fehlgeschlagen: ' . $e->getMessage());
            }
            $db->execute("UPDATE discord_bot_servers SET status = 'suspended', updated_at = NOW() WHERE id = ?", [$server['id']]);
        }
        return "discord_bot {$row['id']}: Abo beendet, Server gesperrt";
    }
    if ($type === 'webspace') {
        if (($row['status'] ?? '') !== 'cancelled') {
            webspaceEnd($row);
        }
        return "webspace {$row['id']}: Abo beendet";
    }
    if ($type === 'service') {
        if (($row['status'] ?? '') !== 'cancelled') {
            $db->execute("UPDATE service_subscriptions SET status = 'cancelled', cancelled_at = COALESCE(cancelled_at, NOW()) WHERE id = ?", [$row['id']]);
            habenNotifyAdmin('Service-Abo beendet', "{$row['service_name']} (Abo {$row['id']}, Kunde {$row['user_id']}): Das Stripe-Abo ist beendet. "
                . 'Bitte Zugänge und laufende Betreuung beenden.');
        }
        return "service {$row['id']}: Abo beendet";
    }
    if ($type === 'license') {
        return ($row['status'] ?? '') === 'cancelled' ? "license {$row['id']}: schon beendet" : licenseSubscriptionEnd($row);
    }
    if ($type === 'domain') {
        return domainSubscriptionEnd($row);
    }
    if (($row['status'] ?? '') === 'cancelled') {
        return "hostdesk {$row['id']}: schon beendet";
    }
    $db->execute("UPDATE hostdesk_subscriptions SET status = 'cancelled' WHERE id = ?", [$row['id']]);
    // Die Lizenz läuft mit ihrem expires_at (Ende der bezahlten Periode) von selbst aus, die Instanz schalte ich ab
    require_once __DIR__ . '/hostdesk-provisioning.php';
    hostdeskNotifyEnded($row);
    return "hostdesk {$row['id']}: Abo beendet, Lizenz läuft zum Periodenende aus, Meldung zum Abschalten verschickt";
}

/** HostDesk: Kündigung zum Periodenende vorgemerkt oder zurückgenommen; die Meldung an mich kommt je Wechsel einmal */
function hostdeskSubscriptionChanged(array $row, array $subscription): void
{
    require_once __DIR__ . '/hostdesk-schema.php';
    require_once __DIR__ . '/hostdesk-provisioning.php';
    ensureHostdeskSubscriptionColumns(getDB()->getConnection());
    $cancel = !empty($subscription['cancel_at_period_end']);
    if ($cancel === !empty($row['cancel_at_period_end']) || ($row['status'] ?? '') === 'cancelled') {
        return;
    }
    getDB()->execute("UPDATE hostdesk_subscriptions SET cancel_at_period_end = ? WHERE id = ?", [$cancel ? 1 : 0, $row['id']]);
    hostdeskNotifyCancellation($row, $cancel, stripeSubscriptionPeriodEnd($subscription));
}

/**
 * Webspace kündigen (Kundenbereich, Kündigungsbutton). Mit bezahlter Zeit zum Periodenende (Stripe beendet das Abo dann,
 * der Webhook löscht den Webspace), gesperrt sofort, weil die bezahlte Zeit schon vorbei ist.
 * Liefert ['success' => bool, 'immediate' => bool, 'end' => ?Datum].
 */
function webspaceCancel(array $sub): array
{
    $paidUntil = webspacePaidUntil($sub);
    $now = $sub['status'] === 'suspended' || !$paidUntil || $paidUntil < date('Y-m-d');
    if (!empty($sub['stripe_subscription_id'])) {
        $res = $now
            ? stripe()->cancelSubscription($sub['stripe_subscription_id'])
            : stripe()->updateSubscription($sub['stripe_subscription_id'], ['cancel_at_period_end' => true]);
        if (!$res['success'] && ($res['code'] ?? '') !== 'resource_missing') {
            error_log('[Webspace] Stripe-Kündigung fehlgeschlagen: ' . $res['error']);
            return ['success' => false, 'immediate' => $now, 'end' => null];
        }
    }
    getDB()->execute("UPDATE webspace_subscriptions SET cancelled_at = NOW() WHERE id = ?", [$sub['id']]);
    if ($now) {
        webspaceEnd(getDB()->fetch("SELECT * FROM webspace_subscriptions WHERE id = ?", [$sub['id']]));
    }
    return ['success' => true, 'immediate' => $now, 'end' => $now ? date('Y-m-d') : $paidUntil];
}

/**
 * Discord-Bot-Abo kündigen: Stripe-Abo zum Periodenende, der Bot läuft bis zur nächsten Abbuchung weiter
 * (cron/suspend-overdue-servers.php sperrt ihn danach). Liefert ['success' => bool].
 */
function discordBotSubscriptionCancel(array $sub, string $reason): array
{
    if (!empty($sub['stripe_subscription_id'])) {
        $res = stripe()->updateSubscription($sub['stripe_subscription_id'], ['cancel_at_period_end' => true]);
        if (!$res['success'] && ($res['code'] ?? '') !== 'resource_missing') {
            error_log('Discord-Bot kündigen: ' . $res['error']);
            return ['success' => false];
        }
    }
    getDB()->execute("UPDATE discord_bot_subscriptions SET status = 'cancelled', cancelled_at = NOW(), cancel_reason = ? WHERE id = ?",
        [mb_substr($reason, 0, 500), $sub['id']]);
    return ['success' => true];
}

/**
 * Webspace beenden. Hat der Kunde gekündigt (cancelled_at gesetzt), lösche ich ihn in Plesk, wie in der Kündigung
 * angekündigt. Endet das Abo ohne Kündigung (Abbuchungen gescheitert), bleibt er für eine Prüfung von Hand stehen.
 */
function webspaceEnd(array $row): void
{
    $db = getDB();
    $byCustomer = !empty($row['cancelled_at']);
    $note = 'Bitte den Webspace in Plesk prüfen und ggf. sperren oder löschen.';
    if ($byCustomer && !empty($row['plesk_sub_id'])) {
        require_once __DIR__ . '/PleskService.php';
        $plesk = new PleskService();
        $deleted = $plesk->isConfigured() ? $plesk->deleteDomain($row['plesk_sub_id']) : ['success' => false, 'error' => 'Plesk nicht eingerichtet'];
        $note = !empty($deleted['success']) ? 'Gekündigt vom Kunden, in Plesk gelöscht.'
            : 'Gekündigt vom Kunden; Löschen in Plesk fehlgeschlagen (' . ($deleted['error'] ?? 'unbekannt') . '), bitte von Hand löschen.';
    }
    $db->execute("UPDATE webspace_subscriptions SET status = 'cancelled', cancelled_at = COALESCE(cancelled_at, NOW()) WHERE id = ?", [$row['id']]);
    habenNotifyAdmin('Webspace-Abo beendet', "Webspace {$row['domain']} (Abo {$row['id']}): Das Abo ist beendet. $note");
}

/** Letzter bezahlter Tag eines Webspaces (Y-m-d) oder null, wenn keiner bekannt ist */
function webspacePaidUntil(array $row): ?string
{
    $end = $row['current_period_end'] ?: $row['next_billing_date'];
    return $end ?: null;
}

// ── Leistung je Typ (vorher in den Mollie-Webhooks) ───────────────────────────

/**
 * Service-Abo: Die Leistung erbringst du selbst. Bei der ersten Zahlung bekommen Admin und Kunde Bescheid,
 * danach läuft es ohne Zutun weiter.
 */
function servicePeriodPaid(array $sub, bool $isFirst): string
{
    if (!$isFirst) {
        return 'verlängert';
    }
    $db   = getDB();
    $user = $db->fetch("SELECT email, first_name, last_name FROM users WHERE id = ?", [$sub['user_id']]);
    $name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
    habenNotifyAdmin('Neues Service-Abo', "{$sub['service_name']} für $name (" . ($user['email'] ?? '?') . "), "
        . number_format((float) $sub['monthly_price'], 2, ',', '.') . " €/Monat. Hinweis des Kunden: "
        . (trim((string) $sub['customer_note']) !== '' ? $sub['customer_note'] : '–') . '. Bitte innerhalb von 24 h melden.');
    if (!empty($user['email'])) {
        try {
            require_once __DIR__ . '/EmailService.php';
            (new EmailService($db->getPDO()))->sendServiceSubscriptionStartedEmail($sub['user_id'], $user['email'], $name, $sub);
        } catch (Throwable $e) {
            error_log('[Service-Abo] Bestätigung fehlgeschlagen: ' . $e->getMessage());
        }
    }
    // Wartung für Unternehmen: Wartungsvertrag mit AVV zum Unterschreiben (DocuSeal)
    require_once __DIR__ . '/contract-documents.php';
    contractDocForNewSubscription($sub);
    return 'gestartet, Admin und Kunde benachrichtigt';
}

/** Discord-Bot: bei der ersten Zahlung Server anlegen, später entsperren und aktiv halten */
function discordBotPeriodPaid(array $subscription, bool $isFirst): string
{
    $db     = getDB();
    $server = $db->fetch("SELECT * FROM discord_bot_servers WHERE id = ?", [$subscription['server_id']]);
    $plan   = $server ? $db->fetch("SELECT * FROM discord_bot_plans WHERE id = ?", [$server['plan_id']]) : null;
    $user   = $db->fetch("SELECT * FROM users WHERE id = ?", [$subscription['user_id']]);
    if (!$server || !$plan || !$user) {
        return 'Server, Plan oder Nutzer fehlt – bitte prüfen';
    }

    require_once __DIR__ . '/PterodactylService.php';
    $pterodactyl = new PterodactylService($db->getConnection());

    if ($server['status'] === 'pending' && empty($server['pterodactyl_server_id'])) {
        if (!$pterodactyl->isConfigured()) {
            $db->execute("UPDATE discord_bot_servers SET status = 'installing' WHERE id = ?", [$server['id']]);
            return 'Pterodactyl nicht konfiguriert, Server zur manuellen Einrichtung';
        }
        try {
            $pterodactylUser = $pterodactyl->getOrCreateUser($user['id'], $user['email'], $user['first_name'] ?? 'User', $user['last_name'] ?? '');
            $eggConfig       = $pterodactyl->getEggForLanguage($server['language']);
            $allocationId = $nodeId = null;
            foreach ($pterodactyl->getNodes() as $node) {
                $nodeId       = $node['attributes']['id'];
                $allocationId = $pterodactyl->getAvailableAllocation($nodeId);
                if ($allocationId) break;
            }
            if (!$allocationId) {
                $db->execute("UPDATE discord_bot_servers SET status = 'installing' WHERE id = ?", [$server['id']]);
                return 'keine freie Allocation, Server zur manuellen Einrichtung';
            }
            $created = $pterodactyl->createServer([
                'name'                => $server['name'],
                'pterodactyl_user_id' => $pterodactylUser['id'],
                'egg_id'              => $eggConfig['egg_id'],
                'docker_image'        => $eggConfig['docker_image'],
                'startup'             => $eggConfig['startup'],
                'memory'              => $plan['ram_mb'],
                'cpu'                 => $plan['cpu_percent'],
                'disk'                => $plan['disk_mb'],
                'databases'           => $plan['database_limit'],
                'backups'             => $plan['backup_limit'],
                'allocation_id'       => $allocationId,
                'node_id'             => $nodeId,
                'location_id'         => PTERODACTYL_DEFAULT_LOCATION_ID,
                'environment'         => ['STARTUP_CMD' => $eggConfig['startup']],
            ]);
            if ($created) {
                $db->execute("
                    UPDATE discord_bot_servers
                    SET status = 'active', pterodactyl_server_id = ?, pterodactyl_server_uuid = ?, pterodactyl_server_identifier = ?,
                        pterodactyl_user_id = ?, node_id = ?, ip_address = ?, port = ?
                    WHERE id = ?", [
                    $created['id'], $created['uuid'], $created['identifier'], $pterodactylUser['id'], $nodeId,
                    $created['allocation']['ip'] ?? null, $created['allocation']['port'] ?? null, $server['id'],
                ]);
                return 'Server ' . $created['identifier'] . ' angelegt';
            }
            $db->execute("UPDATE discord_bot_servers SET status = 'installing' WHERE id = ?", [$server['id']]);
            return 'Server konnte nicht angelegt werden, zur manuellen Einrichtung';
        } catch (Exception $e) {
            error_log('[Discord-Bot] Pterodactyl: ' . $e->getMessage());
            $db->execute("UPDATE discord_bot_servers SET status = 'installing' WHERE id = ?", [$server['id']]);
            return 'Pterodactyl-Fehler, Server zur manuellen Einrichtung';
        }
    }

    // Verlängerung: ggf. entsperren
    if ($server['status'] === 'suspended' && $server['pterodactyl_server_id'] && $pterodactyl->isConfigured()) {
        try {
            $pterodactyl->unsuspendServer($server['pterodactyl_server_id']);
        } catch (Exception $e) {
            error_log('[Discord-Bot] Entsperren fehlgeschlagen: ' . $e->getMessage());
        }
    }
    if (in_array($server['status'], ['suspended', 'active', 'installing'], true)) {
        $db->execute("UPDATE discord_bot_servers SET status = IF(status = 'installing', 'installing', 'active'), updated_at = NOW() WHERE id = ?",
            [$server['id']]);
    }
    return $server['status'] === 'suspended' ? 'Server entsperrt' : 'verlängert';
}

/** Webspace: bei der ersten Zahlung in Plesk anlegen, danach nur verlängern */
function webspacePeriodPaid(array $sub, bool $isFirst): string
{
    // Nur bei der ersten Zahlung anlegen: ein später von Hand eingerichteter Webspace ohne plesk_sub_id bekäme sonst
    // bei jeder Verlängerung eine zweite Plesk-Subscription
    if (!$isFirst || !empty($sub['plesk_sub_id'])) {
        return 'verlängert';
    }
    $db   = getDB();
    $user = $db->fetch("SELECT * FROM users WHERE id = ?", [$sub['user_id']]);
    require_once __DIR__ . '/PleskService.php';
    $plesk = new PleskService();
    if (!$plesk->isConfigured() || !$user) {
        $db->execute("UPDATE webspace_subscriptions SET status = 'active', updated_at = NOW() WHERE id = ?", [$sub['id']]);
        return 'Plesk nicht konfiguriert, Webspace zur manuellen Einrichtung';
    }
    $planName = ['starter' => 'Starter', 'medium' => 'Medium', 'business' => 'Business'][$sub['package']] ?? $sub['package'];
    try {
        $customerName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
        $client = $plesk->getOrCreateClient(['name' => $customerName ?: $user['email'], 'email' => $user['email'], 'user_id' => $user['id']]);
        if (empty($client['success'])) {
            throw new RuntimeException('Plesk client error: ' . ($client['error'] ?? 'unknown'));
        }
        $password = $client['password'];
        if (!empty($client['existing']) && !$password) {
            $reset    = $plesk->resetPassword($client['client_id']);
            $password = !empty($reset['success']) ? $reset['password'] : null;
        }
        $ftpLogin    = substr('ws_' . preg_replace('/[^a-z0-9]/', '', strtolower(explode('.', $sub['domain'])[0])), 0, 20);
        $ftpPassword = $plesk->generatePassword();
        $created     = $plesk->createSubscription([
            'client_id' => $client['client_id'], 'domain' => $sub['domain'], 'plan_name' => $planName,
            'ftp_login' => $ftpLogin, 'ftp_password' => $ftpPassword,
        ]);
        if (empty($created['success'])) {
            throw new RuntimeException('Plesk subscription error: ' . ($created['error'] ?? 'unknown'));
        }
        $db->execute("
            UPDATE webspace_subscriptions
            SET status = 'active', plesk_client_id = ?, plesk_sub_id = ?, plesk_username = ?, plesk_password = ?,
                plesk_ftp_login = ?, plesk_ftp_password = ?, updated_at = NOW()
            WHERE id = ?", [$client['client_id'], $created['subscription_id'], $client['username'], secretSeal($password), $ftpLogin, secretSeal($ftpPassword), $sub['id']]);
        return 'Webspace in Plesk angelegt';
    } catch (Exception $e) {
        error_log('[Webspace] Plesk: ' . $e->getMessage());
        $db->execute("UPDATE webspace_subscriptions SET status = 'active', updated_at = NOW() WHERE id = ?", [$sub['id']]);
        return 'Plesk-Fehler, Webspace zur manuellen Einrichtung';
    }
}

/** HostDesk: Lizenz anlegen bzw. verlängern und Bestätigung mit Lizenzschlüssel senden */
function hostdeskPeriodPaid(array $sub, bool $isFirst, float $amount, array $period, ?string $invoiceNumber): string
{
    $db  = getDB();
    $pdo = $db->getConnection();
    $matchedUserId = $sub['user_id'] ?: ($db->fetch("SELECT id FROM users WHERE email = ? LIMIT 1", [$sub['email']])['id'] ?? null);
    if ($matchedUserId && empty($sub['user_id'])) {
        $db->execute("UPDATE hostdesk_subscriptions SET user_id = ? WHERE id = ?", [$matchedUserId, $sub['id']]);
    }

    require_once __DIR__ . '/LicenseService.php';
    $svc       = new LicenseService($pdo);
    $productId = $db->fetch("SELECT id FROM license_products WHERE slug = 'hostdesk' LIMIT 1")['id'] ?? null;
    if (!$productId) {
        $db->execute("INSERT INTO license_products (name, slug, description, type, price_monthly, active)
                      VALUES ('HostDesk Lizenz', 'hostdesk', 'HostDesk Hosting-Panel Lizenz – Dohmeyer Systems', 'software', 30.00, 1)");
        $productId = (int) $db->lastInsertId();
    }

    $licenseKey = $sub['license_key'] ?? null;
    if ($isFirst || !$licenseKey) {
        $result = $svc->createLicense([
            'product_id' => $productId, 'type' => 'subscription', 'subscription_months' => 1,
            'domain' => $sub['domain'], 'user_id' => $matchedUserId, 'notes' => 'HostDesk Abo – ' . $sub['email'],
        ]);
        if (!empty($result['success'])) {
            $licenseKey = $result['license_key'];
            $db->execute("UPDATE hostdesk_subscriptions SET license_key = ? WHERE id = ?", [$licenseKey, $sub['id']]);
        }
        $outcome = $licenseKey ? "Lizenz $licenseKey angelegt" : 'Lizenz konnte nicht angelegt werden';
    } else {
        // Bis zum Ende der bezahlten Stripe-Periode, plus ein Tag Puls für die Abbuchung
        $db->execute("UPDATE licenses SET expires_at = GREATEST(COALESCE(expires_at, NOW()), ?), status = 'active' WHERE license_key = ?",
            [$period['next'] . ' 23:59:59', $licenseKey]);
        $outcome = "Lizenz $licenseKey verlängert bis {$period['next']}";
    }

    $statusKey = null;
    if (hostdeskPackage($sub['package'] ?? null)['key'] === 'bundle') {
        [$statusKey, $statusOutcome] = hostdeskBundleStatusLicense($sub, $matchedUserId, $period);
        $outcome .= '; ' . $statusOutcome;
    }

    require_once __DIR__ . '/hostdesk-provisioning.php';
    $sent = hostdeskSendCustomerMail(['user_id' => $matchedUserId] + $sub,
        hostdeskPaidMail($sub, $isFirst, $licenseKey, $statusKey, $amount, $period['next'], $invoiceNumber, $matchedUserId),
        $isFirst ? 'hostdesk_paid_first' : 'hostdesk_paid');
    if ($isFirst) {
        // Instanz auf Plesk vormerken (cron/hostdesk-provision.php legt sie an); geht das nicht, stelle ich sie von Hand bereit
        try {
            require_once __DIR__ . '/hostdesk-instance.php';
            $manualReason = hostdeskQueueInstance($sub);
        } catch (Throwable $e) {
            error_log('[HostDesk] Bereitstellung nicht vorgemerkt: ' . $e->getMessage());
            $manualReason = 'Vormerken fehlgeschlagen: ' . $e->getMessage();
        }
        hostdeskNotifyPaid($sub, $licenseKey, $statusKey, $matchedUserId, $manualReason);
        $outcome .= $manualReason === null ? ', Instanz zur Bereitstellung vorgemerkt' : ', Instanz von Hand bereitstellen';
    }
    return $outcome . ($sent ? '' : '; Bestätigung an den Kunden nicht versendet');
}

/**
 * Paket HostDesk + Statusseite: Lizenz der Statusseite (Slug statuspage) anlegen oder bis zur nächsten Abbuchung verlängern.
 * Die Domain bindet der Kunde selbst im Kundenbereich, wie bei einer einzeln gebuchten Statusseite.
 * @return array{0: ?string, 1: string} Lizenzschlüssel und Text fürs Protokoll
 */
function hostdeskBundleStatusLicense(array $sub, $userId, array $period): array
{
    $db = getDB();
    $expires = licenseExpiryFor($period['next']);
    $key = $sub['status_license_key'] ?? null;
    if ($key && $db->fetch("SELECT id FROM licenses WHERE license_key = ?", [$key])) {
        $db->execute("UPDATE licenses SET expires_at = GREATEST(COALESCE(expires_at, NOW()), ?),
                             status = CASE WHEN status = 'suspended' THEN status ELSE 'active' END WHERE license_key = ?", [$expires, $key]);
        return [$key, "Statusseite $key verlängert bis $expires"];
    }
    $product = licenseProductBySlug('statuspage');
    $result = $product ? licenseService()->createLicense([
        'product_id' => $product['id'], 'type' => 'subscription', 'subscription_months' => 1,
        'user_id' => $userId, 'notes' => 'HostDesk-Paket mit Statusseite – ' . $sub['email'],
    ]) : ['success' => false, 'error' => 'Lizenzprodukt statuspage fehlt'];
    if (empty($result['success'])) {
        habenNotifyAdmin('Statusseite nicht angelegt', "HostDesk-Abo {$sub['id']} (Paket mit Statusseite) ist bezahlt, die Lizenz der Statusseite fehlt: " . ($result['error'] ?? '?'));
        return [null, 'Statusseite konnte nicht angelegt werden'];
    }
    $db->execute("UPDATE licenses SET expires_at = ? WHERE id = ?", [$expires, $result['license_id']]);
    $db->execute("UPDATE hostdesk_subscriptions SET status_license_key = ? WHERE id = ?", [$result['license_key'], $sub['id']]);
    return [$result['license_key'], "Statusseite {$result['license_key']} angelegt, gültig bis $expires"];
}

// ── Änderungen am Abo (Discord-Bot) ───────────────────────────────────────────

/** Neuer Monatspreis für das Stripe-Abo; proration: always_invoice (sofort anteilig abbuchen) oder none (ab nächster Periode) */
function subscriptionChangePrice(string $stripeSubscriptionId, float $monthlyPrice, string $proration, ?string $idempotencyKey = null): array
{
    $sub = stripe()->retrieveSubscription($stripeSubscriptionId);
    if (!$sub['success']) {
        return $sub;
    }
    $item = $sub['data']['items']['data'][0] ?? null;
    if (!$item) {
        return ['success' => false, 'error' => 'Stripe-Abo ohne Position'];
    }
    $product = $item['price']['product'] ?? null;
    $product = is_array($product) ? $product['id'] : $product;
    return stripe()->updateSubscription($stripeSubscriptionId, [
        'items' => [[
            'id'         => $item['id'],
            'price_data' => [
                'currency'    => 'eur',
                'product'     => $product,
                'unit_amount' => stripeCents($monthlyPrice),
                'recurring'   => ['interval' => 'month'],
            ],
        ]],
        'proration_behavior' => $proration,
    ], $idempotencyKey);
}

<?php
/**
 * Was nach einer Einmalzahlung passiert (Bestellung, Rechnung aus Haben, Domain), unabhängig vom Zahlungsanbieter.
 * Aufgerufen vom Stripe-Webhook und von den Rücksprungseiten; jeder Handler ist wiederholbar (idempotent), weil Stripe
 * einen Webhook mehrfach zustellen kann und die Rücksprungseite denselben Stand ebenfalls prüft.
 *
 * $ref ist die Kennung der Zahlung beim Anbieter (Stripe PaymentIntent pi_… bzw. Checkout-Sitzung cs_…).
 */
require_once __DIR__ . '/haben.php';

/** Status einer Checkout-Sitzung für die Einmalzahlung: paid | processing | failed */
function paymentSessionState(array $session, string $eventType): string
{
    if ($eventType === 'checkout.session.async_payment_failed' || $eventType === 'checkout.session.expired') {
        return 'failed';
    }
    $status = $session['payment_status'] ?? '';
    if ($status === 'paid' || $status === 'no_payment_required') {
        return 'paid';
    }
    return 'processing';
}

/** Kennung der Zahlung aus einer Checkout-Sitzung */
function paymentSessionRef(array $session): string
{
    $pi = $session['payment_intent'] ?? null;
    return (string) (is_array($pi) ? ($pi['id'] ?? $session['id']) : ($pi ?: $session['id']));
}

/**
 * Einmalzahlung aus einer Checkout-Sitzung verarbeiten; metadata.type wählt den Handler.
 * Antwort: kurze Beschreibung für das Ereignisprotokoll.
 */
function paymentHandleCheckoutSession(array $session, string $eventType): string
{
    $metadata = $session['metadata'] ?? [];
    $state    = paymentSessionState($session, $eventType);
    $ref      = paymentSessionRef($session);
    $amount   = round(((int) ($session['amount_total'] ?? 0)) / 100, 2);

    switch ($metadata['type'] ?? '') {
        case 'order':
            return paymentOrderUpdate((string) $metadata['order_id'], $state, $ref, $amount, $session);
        case 'haben_invoice':
            return paymentHabenInvoiceUpdate((string) $metadata['haben_invoice_id'], $state, $ref, $amount, $metadata);
        case 'domain_order':
            return paymentDomainOrderUpdate((int) $metadata['domain_order_id'], $state, $ref);
        default:
            return 'ignoriert: unbekannter Typ ' . ($metadata['type'] ?? '–');
    }
}

// ── Bestellung ────────────────────────────────────────────────────────────────

function paymentOrderUpdate(string $orderId, string $state, string $ref, float $amount, array $session = []): string
{
    $db    = getDB();
    $order = $db->fetch("
        SELECT o.*, s.name AS service_name, c.first_name, c.last_name, c.email AS customer_email, c.company,
               c.street, c.zip, c.city, c.country
        FROM orders o
        LEFT JOIN services s ON o.service_id = s.id
        LEFT JOIN customer_info c ON o.id = c.order_id
        WHERE o.order_id = ?", [$orderId]);
    if (!$order) {
        return "Bestellung $orderId nicht gefunden";
    }

    $customerEmail = $order['customer_email'] ?: ($order['user_id']
        ? ($db->fetch("SELECT email FROM users WHERE id = ?", [$order['user_id']])['email'] ?? null) : null);
    $userName      = trim(($order['first_name'] ?? '') . ' ' . ($order['last_name'] ?? ''));
    $orderDetails  = [
        'order_id'     => $orderId,
        'service_name' => $order['project_title'] ?? 'Custom Development Service',
        'amount'       => $order['total_amount'] ?? $order['quoted_amount'] ?? 0,
        'status'       => $state,
    ];
    $emailUserId = $order['user_id'] ?? $orderId;
    require_once __DIR__ . '/EmailService.php';
    $email = new EmailService($db->getPDO());

    if ($state === 'processing') {
        $db->execute("UPDATE orders SET payment_status = 'processing', stripe_payment_intent_id = ?, updated_at = NOW() WHERE order_id = ?",
            [$ref, $orderId]);
        return "Bestellung $orderId: Zahlung in Bearbeitung";
    }

    if ($state === 'failed') {
        if ($order['status'] !== 'paid' && $order['status'] !== 'cancelled') {
            $db->execute("UPDATE orders SET status = 'cancelled', payment_status = 'failed', updated_at = NOW() WHERE order_id = ?", [$orderId]);
            if ($customerEmail) {
                $email->sendOrderStatusUpdateEmail($emailUserId, $customerEmail, $userName, $orderDetails, 'cancelled');
            }
        }
        return "Bestellung $orderId: Zahlung fehlgeschlagen";
    }

    if ($order['status'] === 'paid' || $order['payment_status'] === 'paid') {
        return "Bestellung $orderId: schon bezahlt";
    }
    // Nur eine Ausführung, auch wenn Webhook und Rücksprungseite gleichzeitig kommen
    $claimed = $db->execute("UPDATE orders SET status = 'paid', payment_status = 'paid', stripe_payment_intent_id = ?, updated_at = NOW()
                             WHERE order_id = ? AND (payment_status IS NULL OR payment_status <> 'paid')", [$ref, $orderId]);
    if ($claimed === 0) {
        return "Bestellung $orderId: schon bezahlt";
    }

    if ($customerEmail) {
        $email->sendPaymentConfirmationEmail($emailUserId, $customerEmail, $userName, $orderDetails);
        $email->sendOrderStatusUpdateEmail($emailUserId, $customerEmail, $userName, $orderDetails, 'paid');
    }

    // Rechnung in Haben (bereits bezahlt über Stripe) und lokaler Eintrag in invoices
    try {
        require_once __DIR__ . '/invoice_service.php';
        (new InvoiceService())->createInvoiceForOrder($orderId, $ref, 'stripe');
    } catch (Exception $e) {
        error_log("[Zahlung] Rechnung für Bestellung $orderId fehlgeschlagen: " . $e->getMessage());
    }

    paymentOrderAutoLicense($order, $customerEmail, $userName);
    return "Bestellung $orderId bezahlt ($ref)";
}

/** Lizenz automatisch anlegen, wenn der Service ein Lizenzprodukt hat (vorher im Mollie-Webhook) */
function paymentOrderAutoLicense(array $order, ?string $customerEmail, string $userName): void
{
    if (empty($order['service_id'])) {
        return;
    }
    try {
        $db = getDB();
        require_once __DIR__ . '/LicenseService.php';
        $lsvc     = new LicenseService($db->getPDO());
        $lProduct = $lsvc->getProductByServiceId((int) $order['service_id']);
        if (!$lProduct) {
            return;
        }
        $lResult = $lsvc->createLicense([
            'product_id' => $lProduct['id'],
            'user_id'    => $order['user_id'] ?? null,
            'order_id'   => $order['id'],
            'type'       => 'lifetime',
            'notes'      => 'Automatisch nach Zahlung angelegt (Bestellung ' . $order['order_id'] . ')',
        ]);
        if (empty($lResult['success'])) {
            return;
        }
        $license = $lsvc->getLicenseById($lResult['license_id']);
        if ($customerEmail) {
            require_once __DIR__ . '/EmailService.php';
            (new EmailService($db->getPDO()))->sendLicenseCreatedEmail($customerEmail, $userName ?: 'Kunde', $license, $lProduct);
        }
        require_once __DIR__ . '/DiscordService.php';
        $discord = new DiscordService();
        if ($discord->isConfigured()) {
            $discord->sendLicenseCreatedNotification($license, $lProduct, $userName ? ['name' => $userName, 'email' => $customerEmail] : null);
        }
    } catch (Exception $e) {
        error_log("[Zahlung] Automatische Lizenz für Bestellung {$order['order_id']} fehlgeschlagen: " . $e->getMessage());
    }
}

// ── Rechnung aus Haben ────────────────────────────────────────────────────────

function paymentHabenInvoiceUpdate(string $habenInvoiceId, string $state, string $ref, float $amount, array $metadata): string
{
    if ($state !== 'paid') {
        return "Rechnung $habenInvoiceId: Zahlung " . ($state === 'failed' ? 'fehlgeschlagen' : 'in Bearbeitung');
    }
    $db    = getDB();
    $order = $db->fetch("
        SELECT o.*, c.first_name, c.last_name, c.email AS customer_email
        FROM orders o LEFT JOIN customer_info c ON o.id = c.order_id
        WHERE o.haben_invoice_id = ?", [$habenInvoiceId]);

    // Rechnungen ohne Auftrag (Lizenz-Abo, manuelle Rechnung) tragen ihren Stand in der eigenen Tabelle
    foreach (["UPDATE invoices SET status = 'paid', updated_at = NOW() WHERE haben_invoice_id = ?",
              "UPDATE manual_invoices SET status = 'paid' WHERE haben_invoice_id = ?"] as $sql) {
        try {
            $db->execute($sql, [$habenInvoiceId]);
        } catch (Exception $e) {
            // Tabelle fehlt auf dieser Installation (legt die Admin-Seite erst beim ersten Aufruf an)
        }
    }

    if ($order) {
        $claimed = $db->execute("UPDATE orders SET status = 'paid', payment_status = 'paid', stripe_payment_intent_id = ?, updated_at = NOW()
                                 WHERE haben_invoice_id = ? AND (payment_status IS NULL OR payment_status <> 'paid')", [$ref, $habenInvoiceId]);
        if ($claimed === 0) {
            return "Rechnung $habenInvoiceId: schon bezahlt";
        }
        $customerEmail = $order['customer_email'] ?: ($db->fetch("SELECT email FROM users WHERE id = ?", [$order['user_id']])['email'] ?? null);
        if ($customerEmail) {
            try {
                require_once __DIR__ . '/EmailService.php';
                (new EmailService($db->getPDO()))->sendPaymentConfirmationEmail($order['user_id'], $customerEmail,
                    trim(($order['first_name'] ?? '') . ' ' . ($order['last_name'] ?? '')),
                    ['order_id' => $order['order_id'], 'service_name' => $order['project_title'] ?? 'Projekt', 'amount' => $amount, 'status' => 'paid']);
            } catch (Exception $e) {
                error_log('[Zahlung] Bestätigung fehlgeschlagen: ' . $e->getMessage());
            }
        }
    }

    $customerName = 'Unbekannt';
    if (!empty($metadata['user_id'])) {
        $user = $db->fetch("SELECT first_name, last_name FROM users WHERE id = ?", [$metadata['user_id']]);
        if ($user) {
            $customerName = trim($user['first_name'] . ' ' . $user['last_name']);
        }
    }
    paymentNotifyAdmin([
        'invoice_number'    => $metadata['invoice_number'] ?? $habenInvoiceId,
        'amount'            => $amount,
        'payment_reference' => $ref,
        'invoice_id'        => $habenInvoiceId,
        'customer_name'     => $customerName,
        'order_id'          => $order['order_id'] ?? null,
    ]);
    return "Rechnung $habenInvoiceId bezahlt ($ref)";
}

function paymentNotifyAdmin(array $paymentDetails): void
{
    try {
        require_once __DIR__ . '/EmailService.php';
        (new EmailService(getDB()->getPDO()))->sendAdminPaymentReceivedNotification($paymentDetails);
    } catch (Exception $e) {
        error_log('[Zahlung] Admin-E-Mail fehlgeschlagen: ' . $e->getMessage());
    }
    try {
        require_once __DIR__ . '/DiscordService.php';
        $discord = new DiscordService();
        if ($discord->isConfigured()) {
            $discord->sendPaymentNotification($paymentDetails);
        }
    } catch (Exception $e) {
        error_log('[Zahlung] Discord-Hinweis fehlgeschlagen: ' . $e->getMessage());
    }
}

// ── Domain ────────────────────────────────────────────────────────────────────

function paymentDomainOrderUpdate(int $domainOrderId, string $state, string $ref): string
{
    $db = getDB();
    $domainOrder = $db->fetch("
        SELECT do.*, COALESCE(do.tld, dt.tld) AS tld
        FROM domain_orders do
        LEFT JOIN domain_tlds dt ON do.tld_id = dt.id
        WHERE do.id = ?", [$domainOrderId]);
    if (!$domainOrder) {
        return "Domainbestellung $domainOrderId nicht gefunden";
    }
    if (in_array($domainOrder['status'], ['active', 'completed', 'processing'], true)) {
        return "Domainbestellung $domainOrderId: schon verarbeitet";
    }
    if ($state === 'failed') {
        $db->execute("UPDATE domain_orders SET status = 'payment_failed', updated_at = NOW() WHERE id = ?", [$domainOrderId]);
        return "Domainbestellung $domainOrderId: Zahlung fehlgeschlagen";
    }
    if ($state === 'processing') {
        $db->execute("UPDATE domain_orders SET stripe_payment_intent_id = ?, updated_at = NOW() WHERE id = ?", [$ref, $domainOrderId]);
        return "Domainbestellung $domainOrderId: Zahlung in Bearbeitung";
    }

    // Nur eine Registrierung, auch bei doppelter Zustellung
    $claimed = $db->execute("UPDATE domain_orders SET status = 'processing', stripe_payment_intent_id = ?, updated_at = NOW()
                             WHERE id = ? AND status NOT IN ('active', 'completed', 'processing')", [$ref, $domainOrderId]);
    if ($claimed === 0) {
        return "Domainbestellung $domainOrderId: schon verarbeitet";
    }

    $fullDomain  = $domainOrder['domain_name'] . $domainOrder['tld'];
    $contactData = json_decode($domainOrder['contact_data'] ?? '{}', true);
    paymentDomainInvoice($domainOrder, $fullDomain, $contactData ?: [], $ref);

    if (empty($contactData)) {
        $db->execute("UPDATE domain_orders SET status = 'error', error_message = 'No contact data', updated_at = NOW() WHERE id = ?", [$domainOrderId]);
        return "Domainbestellung $domainOrderId: keine Kontaktdaten";
    }

    require_once __DIR__ . '/SkrimeService.php';
    $skrime = new SkrimeService();
    if (!$skrime->isConfigured()) {
        $db->execute("UPDATE domain_orders SET status = 'pending_manual', error_message = 'Skrime API not configured', updated_at = NOW() WHERE id = ?",
            [$domainOrderId]);
        return "Domainbestellung $domainOrderId: Skrime nicht konfiguriert, manuell registrieren";
    }

    $result = $skrime->orderDomain($fullDomain, $contactData, $domainOrder['auth_code'] ?? null);
    if (!empty($result['success'])) {
        $expiresAt = $result['expires_at'] ?? date('Y-m-d H:i:s', strtotime('+' . $domainOrder['years'] . ' years'));
        $db->execute("UPDATE domain_orders SET status = 'active', skrime_order_id = ?, expires_at = ?, error_message = NULL, updated_at = NOW()
                      WHERE id = ?", [$result['order_id'] ?? null, $expiresAt, $domainOrderId]);
        paymentDomainConfirmationEmail($domainOrder, $fullDomain, $expiresAt);
        return "Domain $fullDomain registriert";
    }
    $db->execute("UPDATE domain_orders SET status = 'error', error_message = ?, updated_at = NOW() WHERE id = ?",
        [$result['error'] ?? 'Domain registration failed', $domainOrderId]);
    return "Domain $fullDomain: Registrierung fehlgeschlagen – " . ($result['error'] ?? '?');
}

/** Rechnung in Haben für eine bezahlte Domainbestellung */
function paymentDomainInvoice(array $domainOrder, string $fullDomain, array $contact, string $ref): void
{
    $isTransfer = ($domainOrder['order_type'] ?? '') === 'transfer';
    $years      = max(1, (int) ($domainOrder['years'] ?? 1));
    $result = habenCreatePaidInvoice($domainOrder['user_id'] ?? null, [
        'items' => [[
            'name'     => 'Domain ' . $fullDomain . ' – ' . ($isTransfer ? 'Transfer' : 'Registrierung'),
            'quantity' => $years,
            'unit'     => 'Stk.',
            'price'    => round(((float) $domainOrder['total_amount']) / $years, 2),
            'description' => $years . ' Jahr' . ($years > 1 ? 'e' : '') . ' Laufzeit',
        ]],
    ], $ref, 'Domain ' . $fullDomain, array_filter([
        'first_name' => $contact['firstname'] ?? '',
        'last_name'  => $contact['lastname'] ?? '',
        'company'    => $contact['company'] ?? '',
        'email'      => $contact['email'] ?? '',
        'street'     => trim(($contact['street'] ?? '') . ' ' . ($contact['number'] ?? '')),
        'zip'        => $contact['postcode'] ?? '',
        'city'       => $contact['city'] ?? '',
        'country'    => $contact['country'] ?? '',
    ]));
    if (!empty($result['invoice_id'])) {
        try {
            getDB()->execute("UPDATE domain_orders SET haben_invoice_id = ?, haben_invoice_number = ? WHERE id = ?",
                [$result['invoice_id'], $result['invoice_number'], $domainOrder['id']]);
        } catch (Exception $e) {
            error_log('[Zahlung] Domainrechnung nicht verknüpft: ' . $e->getMessage());
        }
    }
}

function paymentDomainConfirmationEmail(array $order, string $domain, string $expiresAt): void
{
    try {
        $user = getDB()->fetch("SELECT * FROM users WHERE id = ?", [$order['user_id']]);
        if (!$user) {
            return;
        }
        $isTransfer = ($order['order_type'] ?? '') === 'transfer';
        $siteUrl    = defined('SITE_URL') ? SITE_URL : 'https://dohmeyer-systems.de';
        $message  = "Hallo " . ($user['first_name'] ?? 'Kunde') . ",\n\n";
        $message .= "Ihre Domain wurde erfolgreich " . ($isTransfer ? 'transferiert' : 'registriert') . "!\n\n";
        $message .= "Domain: {$domain}\nTyp: " . ($isTransfer ? 'Transfer' : 'Registrierung') . "\n";
        $message .= "Gültig bis: " . date('d.m.Y', strtotime($expiresAt)) . "\n";
        $message .= "Betrag: " . number_format((float) $order['total_amount'], 2, ',', '.') . " €\n\n";
        $message .= "Sie können Ihre Domain jetzt in Ihrem Dashboard verwalten:\n{$siteUrl}/dashboard/domains\n\n";
        $message .= "Bei Fragen antworten Sie einfach auf diese E-Mail.\n\nMit freundlichen Grüßen\nPhil Dohmeyer · Dohmeyer Systems";
        $headers  = "From: noreply@dohmeyer-systems.de\r\nReply-To: support@dohmeyer-systems.de\r\nContent-Type: text/plain; charset=UTF-8\r\n";
        mail($user['email'], "Domain registriert: {$domain}", $message, $headers);
    } catch (Exception $e) {
        error_log('[Zahlung] Domain-E-Mail fehlgeschlagen: ' . $e->getMessage());
    }
}

// ── Checkout starten ──────────────────────────────────────────────────────────

require_once __DIR__ . '/payments.php';

/**
 * Checkout für eine offene Rechnung aus Haben ($payable aus habenPayableInvoice).
 * Antwort wie stripeCheckoutPayment: success, url, id, error
 */
function paymentCheckoutForHabenInvoice(array $payable, $userId, string $successPath = '/payment/invoice-success'): array
{
    $invoice = $payable['invoice'];
    $number  = (string) ($invoice['number'] ?? $invoice['id']);
    $result  = stripeCheckoutPayment([
        'amount'              => $payable['amount'],
        'name'                => 'Rechnung ' . $number,
        'description'         => $invoice['title'] ?? null,
        'payment_description' => 'Rechnung ' . $number,
        'metadata'            => ['type' => 'haben_invoice', 'haben_invoice_id' => $invoice['id'], 'invoice_number' => $number, 'user_id' => $userId],
        'customer'            => stripeCustomerForUser($userId),
        'success_url'         => stripeReturnUrl($successPath, ['invoice' => $invoice['id'], 'invoice_number' => $number]),
        'cancel_url'          => SITE_URL . '/dashboard/invoices?payment=cancelled',
        'reference'           => 'rechnung-' . $number,
    ]);
    if ($result['success']) {
        getDB()->execute("UPDATE orders SET stripe_session_id = ?, updated_at = NOW() WHERE haben_invoice_id = ?", [$result['id'], $invoice['id']]);
    }
    return $result;
}

/**
 * Checkout für eine Bestellung ($order aus getOrder). Eine noch offene Sitzung derselben Bestellung wird
 * weiterverwendet, statt eine zweite anzulegen.
 */
function paymentCheckoutForOrder(array $order): array
{
    $db = getDB();
    $orderId = (string) $order['order_id'];
    $existing = $db->fetch("SELECT stripe_session_id FROM orders WHERE order_id = ?", [$orderId]);
    if (!empty($existing['stripe_session_id'])) {
        $session = stripe()->retrieveCheckoutSession($existing['stripe_session_id']);
        if ($session['success'] && ($session['data']['status'] ?? '') === 'open' && !empty($session['data']['url'])) {
            return ['success' => true, 'url' => $session['data']['url'], 'id' => $session['data']['id'], 'error' => null];
        }
    }
    $userId = !empty($order['user_id']) ? $order['user_id'] : null;
    $result = stripeCheckoutPayment([
        'amount'              => (float) $order['total_amount'],
        'name'                => $order['project_title'] ?? 'Custom Development Service',
        'payment_description' => 'Bestellung ' . $orderId,
        'metadata'            => ['type' => 'order', 'order_id' => $orderId, 'user_id' => $userId ?? ''],
        'customer'            => $userId ? stripeCustomerForUser($userId) : null,
        'customer_email'      => $order['email'] ?? null,
        'success_url'         => stripeReturnUrl('/payment/success', ['order' => $orderId]),
        'cancel_url'          => SITE_URL . '/checkout?order=' . urlencode($orderId) . '&payment=cancelled',
        'reference'           => 'bestellung-' . $orderId,
    ]);
    if ($result['success']) {
        $db->execute("UPDATE orders SET stripe_session_id = ?, status = 'pending_payment', updated_at = NOW() WHERE order_id = ?",
            [$result['id'], $orderId]);
    }
    return $result;
}

/**
 * Stand einer Checkout-Sitzung beim Rücksprung prüfen und, falls bezahlt, sofort verarbeiten (derselbe Handler wie der
 * Webhook; doppelt schadet nicht). Antwort: paid | processing | failed | open | unknown
 */
function paymentCheckReturn(?string $sessionId, string $expectedType, string $expectedKey, string $expectedValue): string
{
    if (!$sessionId || !preg_match('/^cs_[A-Za-z0-9_]+$/', $sessionId) || !stripeConfigured()) {
        return 'unknown';
    }
    $result = stripe()->retrieveCheckoutSession($sessionId);
    if (!$result['success']) {
        return 'unknown';
    }
    $session = $result['data'];
    // Nur die eigene Sitzung: Typ und Bezug müssen zur aufgerufenen Seite passen
    if (($session['metadata']['type'] ?? '') !== $expectedType || (string) ($session['metadata'][$expectedKey] ?? '') !== $expectedValue) {
        return 'unknown';
    }
    if (($session['status'] ?? '') === 'open') {
        return 'open';
    }
    if (($session['status'] ?? '') === 'expired') {
        return 'failed';
    }
    $state = paymentSessionState($session, 'checkout.session.completed');
    if ($state === 'paid') {
        paymentHandleCheckoutSession($session, 'checkout.session.completed');
    }
    return $state;
}

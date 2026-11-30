<?php
/**
 * Angebot und Rechnung zum Angebot an den Kunden senden.
 *
 * Bevorzugt sendet Haben die Mail: Vorlage, Signatur und PDF kommen aus der Buchhaltung, und der Versand steht dort im
 * Mail-Protokoll am Beleg. Dazu bekommt die Mail einen Absatz mit dem Link in den Kundenbereich (Angebot annehmen)
 * bzw. zur Zahlung. Kann Haben nicht senden (nicht konfiguriert, kein Mail-Zugang dort, Fehler), geht die bisherige
 * Mail der Website mit dem PDF aus Haben, sofern vorhanden.
 *
 * Ergebnis jeweils: ['sent' => bool, 'via' => 'haben'|'website'|null, 'error' => ?string]
 */

require_once __DIR__ . '/haben.php';

function quoteAcceptUrl(): string
{
    return SITE_URL . '/dashboard/orders';
}

/**
 * Zahlung der Rechnung zum Angebot. Mit Rechnung in Haben über /checkout?invoice=…: Das bezahlt genau diese Rechnung
 * (Anmeldung und Eigentum prüft habenPayableInvoice); /checkout?order=… legte in Haben eine zweite an.
 */
function orderPayUrl(array $order): string
{
    if (!empty($order['haben_invoice_id'])) {
        return SITE_URL . '/checkout?invoice=' . rawurlencode((string) $order['haben_invoice_id']);
    }
    return SITE_URL . '/checkout?order=' . rawurlencode((string) $order['order_id']);
}

function quoteMailHint(): string
{
    return 'Sie können das Angebot in Ihrem Kundenbereich annehmen oder ablehnen: ' . quoteAcceptUrl()
         . "\nMit der Annahme erhalten Sie die Rechnung per E-Mail.";
}

function invoiceMailHint(array $order): string
{
    return 'Bequem online bezahlen (Karte, SEPA und weitere): ' . orderPayUrl($order);
}

/**
 * $order: Zeile aus orders mit user_id, order_id, email, first_name, last_name, project_title, project_description
 * $habenQuoteId: festgeschriebenes Angebot in Haben oder null
 */
function quoteSendToCustomer(array $order, ?string $habenQuoteId, float $amount, array $items = []): array
{
    $habenError = null;
    if ($habenQuoteId && habenConfigured()) {
        $sent = haben()->sendQuoteMail($habenQuoteId, quoteMailHint(), $order['email'] ?? null);
        if ($sent['success']) {
            return ['sent' => true, 'via' => 'haben', 'error' => null];
        }
        $habenError = $sent['error'] ?? 'Unbekannter Fehler';
        error_log('[Angebot] Versand über Haben fehlgeschlagen (Auftrag ' . ($order['id'] ?? '?') . '): ' . $habenError);
    }

    $attachment = null;
    if ($habenQuoteId && habenConfigured()) {
        $pdf = haben()->getQuotePdf($habenQuoteId);
        if ($pdf['success']) {
            $attachment = ['content' => $pdf['pdf'], 'filename' => $pdf['filename'] ?? 'Angebot.pdf', 'type' => 'application/pdf'];
        }
    }
    try {
        require_once __DIR__ . '/EmailService.php';
        $emailService = new EmailService(getDB()->getPDO());
        $ok = $emailService->sendQuoteEmail($order['user_id'], $order['email'], quoteCustomerName($order), [
            'project_title' => $order['project_title'] ?? '',
            'description'   => $order['project_description'] ?? '',
            'amount'        => $amount,
            'items'         => $items,
        ], $attachment);
    } catch (Throwable $e) {
        error_log('[Angebot] Website-Mail fehlgeschlagen: ' . $e->getMessage());
        $ok = false;
    }
    return ['sent' => (bool) $ok, 'via' => $ok ? 'website' : null, 'error' => $ok ? null : ($habenError ?? 'E-Mail-Versand fehlgeschlagen')];
}

/** Festgeschriebene Rechnung zum angenommenen Angebot an den Kunden, mit Zahlungslink */
function quoteInvoiceSendToCustomer(array $order, string $habenInvoiceId, ?string $invoiceNumber, float $amount): array
{
    $order['haben_invoice_id'] = $habenInvoiceId;
    $habenError = null;
    if (habenConfigured()) {
        $sent = haben()->sendInvoiceMail($habenInvoiceId, invoiceMailHint($order), $order['email'] ?? null);
        if ($sent['success']) {
            return ['sent' => true, 'via' => 'haben', 'error' => null];
        }
        $habenError = $sent['error'] ?? 'Unbekannter Fehler';
        error_log('[Rechnung] Versand über Haben fehlgeschlagen (Auftrag ' . ($order['id'] ?? '?') . '): ' . $habenError);
    }

    $attachment = null;
    if (habenConfigured()) {
        $pdf = haben()->getInvoicePdf($habenInvoiceId);
        if ($pdf['success']) {
            $attachment = ['content' => $pdf['pdf'], 'filename' => $pdf['filename'] ?? 'Rechnung.pdf', 'type' => 'application/pdf'];
        }
    }
    try {
        require_once __DIR__ . '/EmailService.php';
        $emailService = new EmailService(getDB()->getPDO());
        $ok = $emailService->sendQuoteInvoiceEmail($order['user_id'], $order['email'], quoteCustomerName($order), [
            'project_title'  => $order['project_title'] ?? '',
            'invoice_number' => $invoiceNumber,
            'amount'         => $amount,
            'pay_link'       => orderPayUrl($order),
        ], $attachment);
    } catch (Throwable $e) {
        error_log('[Rechnung] Website-Mail fehlgeschlagen: ' . $e->getMessage());
        $ok = false;
    }
    return ['sent' => (bool) $ok, 'via' => $ok ? 'website' : null, 'error' => $ok ? null : ($habenError ?? 'E-Mail-Versand fehlgeschlagen')];
}

function quoteCustomerName(array $order): string
{
    return trim(($order['first_name'] ?? '') . ' ' . ($order['last_name'] ?? ''));
}

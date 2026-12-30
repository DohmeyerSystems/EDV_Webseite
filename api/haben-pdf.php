<?php
/**
 * PDF einer Rechnung oder eines Angebots aus der Buchhaltung (Haben), ersetzt
 * lexware-invoice-pdf.php und lexware-quotation-pdf.php.
 *
 *   /api/haben-pdf.php?type=invoice&id=<Haben-Rechnungs-ID>
 *   /api/haben-pdf.php?type=quote&id=<Haben-Angebots-ID>
 *
 * Zugriff: Admins immer; Kunden nur auf eigene Belege. Das PDF kommt unverändert so, wie Haben es beim
 * Festschreiben gespeichert hat.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token

if (!isLoggedIn()) {
    http_response_code(401);
    exit('Nicht autorisiert');
}

$type = $_GET['type'] ?? 'invoice';
$id   = $_GET['id'] ?? '';

if (!in_array($type, ['invoice', 'quote'], true) || !preg_match('/^[0-9a-fA-F-]{36}$/', $id)) {
    http_response_code(400);
    exit('Ungültige Anfrage');
}

if (!habenConfigured()) {
    http_response_code(500);
    exit('Buchhaltung nicht konfiguriert');
}

$db  = getDB();
$uid = $_SESSION['user_id'];

/** Gehört der Beleg dem angemeldeten Nutzer? Lokale Zuordnungen zuerst, dann der Kontakt in Haben. */
function habenPdfAllowed($db, string $type, string $id, $uid): bool
{
    if (isAdmin()) {
        return true;
    }
    $user = $db->fetch("SELECT email, haben_contact_id FROM users WHERE id = ?", [$uid]);
    if (!$user) {
        return false;
    }

    if ($type === 'quote') {
        if ($db->fetch("SELECT id FROM orders WHERE haben_quote_id = ? AND user_id = ?", [$id, $uid])) {
            return true;
        }
        $quote = haben()->getQuote($id);
        return $quote['success'] && !empty($user['haben_contact_id'])
            && ($quote['data']['contactId'] ?? null) === $user['haben_contact_id'];
    }

    $local = [
        ["SELECT id FROM orders WHERE haben_invoice_id = ? AND user_id = ?", [$id, $uid]],
        ["SELECT id FROM manual_invoices WHERE haben_invoice_id = ? AND (user_id = ? OR (user_id IS NULL AND customer_email = ?))", [$id, $uid, $user['email']]],
        ["SELECT i.id FROM invoices i JOIN licenses l ON l.id = i.license_id WHERE i.haben_invoice_id = ? AND l.user_id = ?", [$id, $uid]],
        ["SELECT p.id FROM discord_bot_payments p JOIN discord_bot_subscriptions s ON s.id = p.subscription_id
          WHERE p.haben_invoice_id = ? AND s.user_id = ?", [$id, $uid]],
        ["SELECT p.id FROM webspace_payments p JOIN webspace_subscriptions s ON s.id = p.subscription_id
          WHERE p.haben_invoice_id = ? AND s.user_id = ?", [$id, $uid]],
        ["SELECT p.id FROM hostdesk_payments p JOIN hostdesk_subscriptions s ON s.id = p.subscription_id
          WHERE p.haben_invoice_id = ? AND (s.user_id = ? OR (s.user_id IS NULL AND s.email = ?))", [$id, $uid, $user['email']]],
        ["SELECT p.id FROM service_subscription_payments p JOIN service_subscriptions s ON s.id = p.subscription_id
          WHERE p.haben_invoice_id = ? AND s.user_id = ?", [$id, $uid]],
    ];
    foreach ($local as [$sql, $params]) {
        try {
            if ($db->fetch($sql, $params)) {
                return true;
            }
        } catch (Exception $e) {
            // Tabelle oder Spalte fehlt auf dieser Installation: nächsten Weg prüfen
            error_log('[Haben PDF] Prüfung übersprungen: ' . $e->getMessage());
        }
    }

    if (empty($user['haben_contact_id'])) {
        return false;
    }
    $invoice = haben()->getInvoice($id);
    return $invoice['success'] && ($invoice['invoice']['contact_id'] ?? null) === $user['haben_contact_id'];
}

if (!habenPdfAllowed($db, $type, $id, $uid)) {
    error_log("[Haben PDF] Zugriff verweigert: $type $id für Nutzer $uid");
    http_response_code(403);
    exit('Kein Zugriff auf diesen Beleg');
}

$pdf = $type === 'quote' ? haben()->getQuotePdf($id) : haben()->getInvoicePdf($id);

if (!$pdf['success'] || empty($pdf['pdf'])) {
    $status = ($pdf['status'] ?? 0) === 404 ? 404 : 502;
    http_response_code($status);
    exit($status === 404
        ? 'Das PDF gibt es erst, wenn der Beleg in der Buchhaltung festgeschrieben ist.'
        : 'PDF konnte nicht geladen werden. Bitte versuche es später erneut.');
}

$filename = preg_replace('/[^A-Za-z0-9._-]/', '_', $pdf['filename'] ?? ($type === 'quote' ? 'Angebot.pdf' : 'Rechnung.pdf'));
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdf['pdf']));
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: private');
echo $pdf['pdf'];
exit;

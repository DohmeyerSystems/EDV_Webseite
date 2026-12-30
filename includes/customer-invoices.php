<?php
require_once __DIR__ . '/haben.php';

/**
 * Alle Rechnungen eines Kunden für den Kundenbereich, neueste zuerst.
 *
 * Quellen: Rechnungen aus Haben (mit lokalem Titel und Zahlungsstand), HostDesk- und Lizenz-Abos,
 * der Lexware-Altbestand und bezahlte Posten, zu denen Haben (noch) keine Rechnung hat.
 * Die Übersicht und /dashboard/invoices nutzen beide diese Funktion, damit offene Rechnungen und
 * „Bezahlt insgesamt“ überall gleich sind.
 *
 * @return array{invoices: list<array>, error: ?string}
 */
function customerInvoices(string $uid): array
{
    $db = getDB();
    $invoices = [];
    $accountingError = null;

    // haben_contact_id fehlt, solange scripts/run-haben-migration.php nicht gelaufen ist –
    // dann ohne Buchhaltungs-Kontakt weitermachen statt mit Fehler 500 abzubrechen.
    try {
        $user = $db->fetch("SELECT haben_contact_id, email FROM users WHERE id = ?", [$uid]);
    } catch (\Throwable $e) {
        error_log('Dashboard invoices: users.haben_contact_id fehlt – Migration ausführen (php scripts/run-haben-migration.php). ' . $e->getMessage());
        $user = $db->fetch("SELECT email FROM users WHERE id = ?", [$uid]);
    }
    $habenContactId   = $user['haben_contact_id'] ?? null;
    $currentUserEmail = $user['email'] ?? null;

    /** Eine Abfrage, die auf einer älteren Installation an einer fehlenden Spalte scheitern darf */
    $safeFetchAll = function (string $sql, array $params) use ($db): array {
        try {
            return $db->fetchAll($sql, $params) ?: [];
        } catch (\Exception $e) {
            error_log('Dashboard invoices: ' . $e->getMessage());
            return [];
        }
    };

    // ── Lokaler Stand je Haben-Rechnung ──────────────────────────────────────────
    // Haben sieht eine Stripe-Zahlung erst nach dem Bankabgleich; der lokale Stand zeigt sie sofort als bezahlt.
    // Die Liste von Haben enthält keine Positionen, deshalb kommt der Titel (und das Zahlungsdatum) von hier.
    $localInfo = [];
    $paidRows = array_merge(
        $safeFetchAll("SELECT haben_invoice_id AS id, status, payment_status, project_title AS title, NULL AS paid_at FROM orders
                       WHERE user_id = ? AND haben_invoice_id IS NOT NULL", [$uid]),
        $safeFetchAll("SELECT p.haben_invoice_id AS id, p.status, p.status AS payment_status, p.description AS title, p.paid_at
                       FROM discord_bot_payments p
                       JOIN discord_bot_subscriptions s ON p.subscription_id = s.id
                       WHERE s.user_id = ? AND p.haben_invoice_id IS NOT NULL", [$uid]),
        $safeFetchAll("SELECT haben_invoice_id AS id, status, status AS payment_status, 'Webspace' AS title, paid_at FROM webspace_payments
                       WHERE user_id = ? AND haben_invoice_id IS NOT NULL", [$uid]),
        $safeFetchAll("SELECT p.haben_invoice_id AS id, p.status, p.status AS payment_status, s.service_name AS title, p.paid_at
                       FROM service_subscription_payments p
                       JOIN service_subscriptions s ON s.id = p.subscription_id
                       WHERE s.user_id = ? AND p.haben_invoice_id IS NOT NULL", [$uid]),
        $safeFetchAll("SELECT haben_invoice_id AS id, status, status AS payment_status, title, NULL AS paid_at FROM manual_invoices
                       WHERE (user_id = ? OR (user_id IS NULL AND customer_email = ?)) AND haben_invoice_id IS NOT NULL", [$uid, $currentUserEmail])
    );
    foreach ($paidRows as $row) {
        $localInfo[$row['id']] = [
            'paid'    => $row['status'] === 'paid' || $row['payment_status'] === 'paid',
            'title'   => trim((string) ($row['title'] ?? '')),
            'paid_at' => $row['paid_at'] ?? null,
        ];
    }

    // HostDesk- und Lizenz-Rechnungen haben eigene Blöcke (mit Lizenzschlüssel); dort nicht doppelt zeigen
    $hdPayments = $currentUserEmail ? $safeFetchAll("
        SELECT hp.id, hp.amount, hp.status,
               hp.haben_invoice_id, hp.haben_invoice_number, hp.lexware_voucher_number, hp.pdf_url, hp.paid_at, hp.created_at,
               hs.domain, hs.license_key
        FROM hostdesk_payments hp
        JOIN hostdesk_subscriptions hs ON hs.id = hp.subscription_id
        WHERE hs.user_id = ? OR (hs.user_id IS NULL AND hs.email = ?)
        ORDER BY hp.created_at DESC
    ", [$uid, $currentUserEmail]) : [];
    $subInvoices = $safeFetchAll("
        SELECT i.id AS local_id, i.invoice_number, i.amount, i.status, i.billing_period, i.due_date, i.created_at,
               i.haben_invoice_id, lp.name AS product_name, l.license_key
        FROM   invoices i
        JOIN   licenses l   ON l.id  = i.license_id
        JOIN   license_products lp ON lp.id = l.product_id
        WHERE  l.user_id = ? AND i.license_id IS NOT NULL
        ORDER  BY i.created_at DESC
    ", [$uid]);
    $ownBlockIds = array_filter(array_merge(array_column($hdPayments, 'haben_invoice_id'), array_column($subInvoices, 'haben_invoice_id')));

    // ── Rechnungen aus der Buchhaltung (Haben) ───────────────────────────────────
    if (!habenConfigured()) {
        $accountingError = t('invoices.error_api_not_configured');
    } elseif ($habenContactId) try {
        $result = haben()->getContactInvoices($habenContactId);
        if (!$result['success']) {
            $accountingError = t('invoices.error_loading') . ' ' . ($result['error'] ?? t('invoices.error_unknown'));
        }
        foreach ($result['invoices'] ?? [] as $habenInvoice) {
            if (in_array($habenInvoice['id'], $ownBlockIds, true) || $habenInvoice['kind'] !== 'rechnung') {
                continue;
            }
            $display = HabenService::displayStatus($habenInvoice);
            $local   = $localInfo[$habenInvoice['id']] ?? [];
            // Entwurf: noch nicht gestellt. Nur zeigen, wenn hier schon bezahlt (dann ohne PDF, bis Haben festschreibt)
            $isDraft = $display === 'draft';
            if ($isDraft && empty($local['paid'])) {
                continue;
            }
            if (!empty($local['paid'])) {
                $display = 'paid';
            }
            // Ohne Positionen fällt Haben auf den Kundennamen zurück; der eigene Name ist kein Titel
            $habenTitle = ($habenInvoice['title'] ?? '') !== ($habenInvoice['customer'] ?? '') ? $habenInvoice['title'] : '';
            $row = [
                'id'             => $habenInvoice['id'],
                'invoice_number' => $habenInvoice['number'] ?? '',
                'amount'         => $habenInvoice['gross'],
                'status'         => match ($display) { 'paid' => 'paid', 'cancelled' => 'cancelled', default => 'pending' },
                'display_status' => $display,
                'created_at'     => $habenInvoice['issue_date'] ?? '',
                'due_date'       => $habenInvoice['due_date'] ?? '',
                'project_title'  => ($local['title'] ?? '') ?: ($habenTitle ?: 'Rechnung'),
                'paid_at'        => $local['paid_at'] ?? null,
                'is_haben'       => true,
                'receipt_link'   => $isDraft ? null : habenPdfLink('invoice', $habenInvoice['id']),
            ];
            $invoices[] = $row;
        }
    } catch (\Throwable $e) {
        // Unerwartete Antwort der Buchhaltung: Seite trotzdem anzeigen, Ursache ins Fehlerprotokoll
        error_log('Dashboard invoices (Haben): ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        $accountingError = t('invoices.error_loading') . ' ' . t('invoices.error_unknown');
    }

    // ── HostDesk-Abo ─────────────────────────────────────────────────────────────
    foreach ($hdPayments as $hdp) {
        $localStatus = match ($hdp['status']) {
            'paid'      => 'paid',
            'failed',
            'cancelled' => 'cancelled',
            default     => 'pending',
        };
        $row = [
            'id'             => 'hd-' . $hdp['id'],
            'invoice_number' => $hdp['haben_invoice_number'] ?: ($hdp['lexware_voucher_number'] ?: ('HD-' . str_pad($hdp['id'], 5, '0', STR_PAD_LEFT))),
            'amount'         => (float) $hdp['amount'],
            'status'         => $localStatus,
            'display_status' => $localStatus === 'paid' ? 'paid' : 'open',
            'created_at'     => $hdp['paid_at'] ?: $hdp['created_at'],
            'due_date'       => '',
            'project_title'  => 'HostDesk Lizenz – ' . $hdp['domain'],
            'paid_at'        => $hdp['paid_at'] ?: null,
            'is_hostdesk'    => true,
            'license_key'    => $hdp['license_key'],
            'receipt_link'   => !empty($hdp['haben_invoice_id']) ? habenPdfLink('invoice', $hdp['haben_invoice_id'])
                                                                 : usableReceiptLink($hdp['pdf_url'] ?? null),
        ];
        $invoices[] = $row;
    }

    // ── Lizenz-Abos (lokale Tabelle invoices, auch wenn Haben beim Abrechnen nicht erreichbar war) ──
    $months = ['01'=>'Jan','02'=>'Feb','03'=>'Mär','04'=>'Apr','05'=>'Mai','06'=>'Jun',
               '07'=>'Jul','08'=>'Aug','09'=>'Sep','10'=>'Okt','11'=>'Nov','12'=>'Dez'];
    foreach ($subInvoices as $si) {
        $localStatus = match ($si['status']) {
            'paid'      => 'paid',
            'cancelled' => 'cancelled',
            default     => 'pending',
        };
        $title = $si['product_name'];
        if (!empty($si['billing_period'])) {
            [$yr, $mo] = explode('-', $si['billing_period'] . '-00');
            $title .= ' – ' . ($months[$mo] ?? $mo) . ' ' . $yr;
        }
        $row = [
            'id'             => 'sub-' . $si['local_id'],
            'invoice_number' => $si['invoice_number'],
            'amount'         => (float) $si['amount'],
            'status'         => $localStatus,
            'display_status' => $localStatus === 'paid' ? 'paid' : 'open',
            'created_at'     => $si['created_at'],
            'due_date'       => $si['due_date'] ?? '',
            'project_title'  => $title,
            'is_subscription'=> true,
            'license_key'    => $si['license_key'],
            'receipt_link'   => habenPdfLink('invoice', $si['haben_invoice_id'] ?? null),
        ];
        $invoices[] = $row;
    }

    // ── Altbestand aus Lexware Office: nur noch die lokalen Daten, ohne PDF ──────
    $legacyOrders = $safeFetchAll("SELECT id, project_title AS title, total_amount AS amount, status, payment_status, updated_at AS created_at
                                   FROM orders WHERE user_id = ? AND lexware_invoice_id IS NOT NULL AND haben_invoice_id IS NULL", [$uid]);
    $legacyRows = array_merge(
        $legacyOrders,
        $safeFetchAll("SELECT id, COALESCE(title, 'Rechnung') AS title, total_amount AS amount, status, status AS payment_status, created_at,
                              lexware_voucher_number AS number
                       FROM manual_invoices WHERE (user_id = ? OR (user_id IS NULL AND customer_email = ?)) AND lexware_invoice_id IS NOT NULL AND haben_invoice_id IS NULL",
                      [$uid, $currentUserEmail])
    );
    foreach ($legacyRows as $legacy) {
        $paid = $legacy['status'] === 'paid' || $legacy['payment_status'] === 'paid';
        $row = [
            'id'             => 'legacy-' . $legacy['id'],
            'invoice_number' => $legacy['number'] ?? ('#' . $legacy['id']),
            'amount'         => (float) $legacy['amount'],
            'status'         => $paid ? 'paid' : ($legacy['status'] === 'cancelled' ? 'cancelled' : 'pending'),
            'display_status' => $paid ? 'paid' : 'open',
            'created_at'     => $legacy['created_at'],
            'due_date'       => '',
            'project_title'  => $legacy['title'] ?: 'Rechnung',
            'is_legacy'      => true,
            'receipt_link'   => null,
        ];
        $invoices[] = $row;
    }

    // ── Bezahlt, aber (noch) ohne Rechnung aus Haben ─────────────────────────────
    // War Haben beim Bezahlen nicht erreichbar, fehlt die Rechnung. Die Zahlung gehört trotzdem in die Liste,
    // sonst passt „Bezahlt insgesamt“ nicht zu dem, was der Kunde überwiesen hat.
    $legacyOrderIds = array_column($legacyOrders, 'id');
    $unbilled = [];
    foreach ($safeFetchAll("SELECT * FROM orders WHERE user_id = ? AND haben_invoice_id IS NULL AND (status = 'paid' OR payment_status = 'paid')", [$uid]) as $o) {
        if (!empty($o['lexware_invoice_id']) || in_array($o['id'], $legacyOrderIds)) continue;
        $unbilled[] = ['order-' . $o['id'], $o['project_title'] ?: 'Auftrag', !empty($o['quoted_amount']) ? $o['quoted_amount'] : $o['total_amount'],
                       $o['updated_at'] ?? $o['created_at'], null, null];
    }
    foreach ($safeFetchAll("SELECT p.id, p.amount, p.paid_at, p.created_at, p.receipt_link, s.service_name FROM service_subscription_payments p
                            JOIN service_subscriptions s ON s.id = p.subscription_id
                            WHERE s.user_id = ? AND p.status = 'paid' AND p.haben_invoice_id IS NULL", [$uid]) as $p) {
        $unbilled[] = ['svc-' . $p['id'], $p['service_name'], $p['amount'], $p['paid_at'] ?: $p['created_at'], $p['paid_at'], usableReceiptLink($p['receipt_link'])];
    }
    foreach ($safeFetchAll("SELECT id, amount, paid_at, created_at FROM webspace_payments
                            WHERE user_id = ? AND status = 'paid' AND haben_invoice_id IS NULL AND lexware_invoice_id IS NULL", [$uid]) as $p) {
        $unbilled[] = ['ws-' . $p['id'], 'Webspace', $p['amount'], $p['paid_at'] ?: $p['created_at'], $p['paid_at'], null];
    }
    foreach ($safeFetchAll("SELECT p.id, p.amount, p.paid_at, p.created_at, p.description FROM discord_bot_payments p
                            JOIN discord_bot_subscriptions s ON p.subscription_id = s.id
                            WHERE s.user_id = ? AND p.status = 'paid' AND p.haben_invoice_id IS NULL", [$uid]) as $p) {
        $unbilled[] = ['bot-' . $p['id'], $p['description'] ?: 'Discord-Bot', $p['amount'], $p['paid_at'] ?: $p['created_at'], $p['paid_at'], null];
    }
    foreach ($unbilled as [$id, $title, $amount, $date, $paidAt, $receipt]) {
        $invoices[] = [
            'id'             => $id,
            'invoice_number' => '',
            'amount'         => (float) $amount,
            'status'         => 'paid',
            'display_status' => 'paid',
            'created_at'     => $date,
            'due_date'       => '',
            'paid_at'        => $paidAt,
            'project_title'  => $title,
            'is_unbilled'    => true,
            'receipt_link'   => $receipt,
        ];
    }

    usort($invoices, fn($a, $b) => strtotime((string) $b['created_at']) - strtotime((string) $a['created_at']));

    return ['invoices' => $invoices, 'error' => $accountingError];
}

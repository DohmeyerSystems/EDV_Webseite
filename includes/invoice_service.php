<?php
require_once 'functions.php';

class InvoiceService {
    private $db;
    
    public function __construct() {
        $this->db = getDB();
    }
    
    /**
     * Create invoice for a paid order
     */
    /**
     * Rechnung zu einer bezahlten Bestellung: in Haben mit „bereits bezahlt“ (Zahlungsanbieter Stripe) anlegen und
     * festschreiben, dazu ein lokaler Eintrag in invoices mit der Nummer aus Haben. Ist Haben nicht erreichbar, bleibt
     * eine lokale Nummer, und der Admin bekommt einen Hinweis. Wiederholbar: Es gibt höchstens eine Rechnung je Bestellung.
     *
     * $paymentId: Kennung der Zahlung beim Anbieter (Stripe pi_…); sie ist die externe Referenz in Haben.
     */
    public function createInvoiceForOrder($orderId, $paymentId = null, $paymentMethod = null) {
        $order = $this->db->fetch("
            SELECT o.*, s.name as service_name, s.category as service_category,
                   ci.first_name, ci.last_name, ci.email, ci.company,
                   ci.street, ci.city, ci.zip, ci.country
            FROM orders o
            LEFT JOIN services s ON o.service_id = s.id
            LEFT JOIN customer_info ci ON o.id = ci.order_id
            WHERE o.order_id = ?
        ", [$orderId]);

        if (!$order) {
            throw new Exception("Order not found: $orderId");
        }

        $existingInvoice = $this->db->fetch("SELECT * FROM invoices WHERE order_id = ?", [$order['id']]);
        if ($existingInvoice) {
            return $existingInvoice['invoice_number'];
        }

        // Auftrag aus einem angenommenen Angebot: Die Rechnung gibt es in Haben schon; keine zweite anlegen.
        // Den Zahlungseingang ordnet der Bankimport in Haben der vorhandenen Rechnung zu.
        if (!empty($order['haben_invoice_id'])) {
            $invoiceNumber = $order['haben_invoice_number'] ?: $this->generateInvoiceNumber();
            $this->db->execute("
                INSERT INTO invoices (invoice_number, order_id, amount, status, stripe_payment_intent_id, payment_method,
                                      haben_invoice_id, created_at, updated_at)
                VALUES (?, ?, ?, 'paid', ?, ?, ?, NOW(), NOW())
            ", [$invoiceNumber, $order['id'], floatval($order['total_amount']), $paymentId, $paymentMethod, $order['haben_invoice_id']]);
            return $invoiceNumber;
        }

        $totalAmount    = floatval($order['total_amount']);
        $invoiceNumber  = null;
        $habenInvoiceId = null;

        require_once __DIR__ . '/haben.php';
        if (habenConfigured()) {
            $result = habenCreatePaidInvoice($order['user_id'] ?? null, [
                'items' => [[
                    'name'        => $order['project_title'] ?: ($order['service_name'] ?? 'Dienstleistung'),
                    'description' => $order['service_name'] ?? '',
                    'quantity'    => 1,
                    'unit'        => 'Stk.',
                    'price'       => $totalAmount,
                ]],
                'order_reference' => 'Bestellung ' . $orderId,
            ], (string) ($paymentId ?: 'order-' . $orderId), 'Bestellung ' . $orderId, [
                'first_name' => $order['first_name'] ?? '',
                'last_name'  => $order['last_name'] ?? '',
                'company'    => $order['company'] ?? '',
                'email'      => $order['email'] ?? '',
                'street'     => $order['street'] ?? '',
                'zip'        => $order['zip'] ?? '',
                'city'       => $order['city'] ?? '',
                'country'    => $order['country'] ?? '',
            ]);
            if (!empty($result['invoice_id'])) {
                $habenInvoiceId = $result['invoice_id'];
                $invoiceNumber  = $result['invoice_number'] ?? null;
            }
        }
        $invoiceNumber = $invoiceNumber ?: $this->generateInvoiceNumber();

        $this->db->execute("
            INSERT INTO invoices (invoice_number, order_id, amount, status, stripe_payment_intent_id, payment_method,
                                  haben_invoice_id, created_at, updated_at)
            VALUES (?, ?, ?, 'paid', ?, ?, ?, NOW(), NOW())
        ", [$invoiceNumber, $order['id'], $totalAmount, $paymentId, $paymentMethod, $habenInvoiceId]);

        if ($habenInvoiceId) {
            $this->db->execute("UPDATE orders SET haben_invoice_id = ?, haben_invoice_number = ?,
                                       receipt_link = COALESCE(receipt_link, ?) WHERE id = ?",
                [$habenInvoiceId, $invoiceNumber, habenPdfLink('invoice', $habenInvoiceId), $order['id']]);
        }
        return $invoiceNumber;
    }

    /**
     * Create a subscription invoice for one billing period of a license.
     *
     * Flow:
     *   1. Validate the license (active, subscription type, not expired, user exists).
     *   2. Guard against duplicate billing (app-level check + DB UNIQUE constraint).
     *   3. Create and finalize the invoice in Haben if the API is configured.
     *   4. Persist a local invoice record that mirrors the Haben invoice.
     *
     * If Haben is unavailable or returns an error the method falls back to a
     * locally-generated invoice number so billing is never silently dropped.
     *
     * @param  int    $licenseId     Primary key from licenses.id
     * @param  string $billingPeriod 'YYYY-MM' – defaults to current month
     * @return string Invoice number that was created, or '' if already existed
     * @throws Exception on validation failure or unrecoverable database error
     */
    public function createSubscriptionInvoice(int $licenseId, string $billingPeriod = ''): string
    {
        if ($billingPeriod === '') {
            $billingPeriod = date('Y-m');
        }

        $this->db->beginTransaction();
        try {
            // Load license + product + user + billing address in one query;
            // lock the license row so parallel cron runs cannot double-bill.
            $stmt = $this->db->prepare("
                SELECT l.id, l.license_key, l.type, l.status, l.expires_at, l.user_id,
                       lp.name            AS product_name,
                       lp.price_monthly,
                       u.email            AS user_email,
                       u.first_name,
                       u.last_name,
                       uba.street,
                       uba.zip,
                       uba.city,
                       uba.country
                FROM   licenses l
                JOIN   license_products lp  ON lp.id  = l.product_id
                LEFT   JOIN users u         ON u.id   = l.user_id
                LEFT   JOIN user_billing_addresses uba ON uba.user_id = u.id
                WHERE  l.id = ?
                FOR UPDATE
            ");
            $stmt->execute([$licenseId]);
            $license = $stmt->fetch(PDO::FETCH_ASSOC);

            // ── Validation ───────────────────────────────────────────────────
            if (!$license) {
                throw new Exception("License $licenseId not found.");
            }
            if ($license['type'] !== 'subscription') {
                throw new Exception("License $licenseId is not a subscription (type={$license['type']}).");
            }
            if ($license['status'] !== 'active') {
                throw new Exception("License $licenseId is not active (status={$license['status']}).");
            }
            if (empty($license['user_id'])) {
                throw new Exception("License $licenseId has no assigned user.");
            }
            if (empty($license['user_email'])) {
                throw new Exception("User {$license['user_id']} for license $licenseId not found in users table.");
            }
            if ($license['expires_at'] !== null && strtotime($license['expires_at']) < time()) {
                throw new Exception("License $licenseId expired at {$license['expires_at']}.");
            }

            $amount = (float)$license['price_monthly'];
            if ($amount <= 0.0) {
                throw new Exception("License $licenseId: product '{$license['product_name']}' has no valid monthly price.");
            }

            // ── Duplicate guard ───────────────────────────────────────────────
            $stmt = $this->db->prepare("
                SELECT id FROM invoices
                WHERE license_id = ? AND billing_period = ?
            ");
            $stmt->execute([$licenseId, $billingPeriod]);
            if ($stmt->fetch()) {
                $this->db->rollback();
                error_log("[SubscriptionBilling] Invoice already exists for license $licenseId period $billingPeriod – skipping.");
                return '';
            }

            // ── Rechnung in der Buchhaltung (Haben) ──────────────────────────
            $habenInvoiceId = null;
            $invoiceNumber  = null;

            require_once __DIR__ . '/haben.php';

            if (habenConfigured()) {
                $periodLabel = $this->formatBillingPeriodLabel($billingPeriod);
                $periodStart = $billingPeriod . '-01';

                $contactId = habenEnsureUserContact($license['user_id']);
                // Die externe Referenz macht den Aufruf wiederholbar: Lizenz und Monat ergeben genau eine Rechnung
                $habenResult = haben()->createInvoice([
                    'contact_id'        => $contactId,
                    'external_id'       => 'license-' . $licenseId . '-' . $billingPeriod,
                    'items'             => [[
                        'name'        => $license['product_name'],
                        'description' => 'Monatliches Lizenz-Abonnement – ' . $periodLabel . ' (' . $license['license_key'] . ')',
                        'quantity'    => 1,
                        'unit'        => 'Monat',
                        'price'       => $amount,
                    ]],
                    'service_from'      => $periodStart,
                    'service_to'        => date('Y-m-t', strtotime($periodStart)),
                    'payment_term_days' => 14,
                ]);

                if (habenHandleInvoiceResult($habenResult, 'Lizenz ' . $license['license_key'] . ' ' . $periodLabel)
                    && !empty($habenResult['invoice_id'])) {
                    $habenInvoiceId = $habenResult['invoice_id'];
                    // Die Nummer aus Haben ist die Rechnungsnummer; ein Entwurf (Rückfrage) hat noch keine
                    $invoiceNumber = $habenResult['invoice_number'] ?? null;
                    error_log("[SubscriptionBilling] Haben invoice $habenInvoiceId number=" . ($invoiceNumber ?? 'Entwurf')
                        . " license={$license['license_key']}");
                } else {
                    error_log("[SubscriptionBilling] Haben invoice FAILED for license $licenseId"
                        . " ({$license['license_key']}): " . ($habenResult['error'] ?? 'unknown error')
                        . ' – falling back to local invoice number.');
                }
            } else {
                error_log("[SubscriptionBilling] Haben not configured – creating local-only invoice for license $licenseId.");
            }

            // Lokale Nummer, wenn Haben nicht erreichbar ist oder die Rechnung noch Entwurf ist
            if ($invoiceNumber === null) {
                $invoiceNumber = $this->generateInvoiceNumber();
            }

            // ── Persist local invoice record ──────────────────────────────────
            $dueDate = date('Y-m-d', strtotime('+14 days'));

            $stmt = $this->db->prepare("
                INSERT INTO invoices
                    (invoice_number, order_id, license_id, billing_period,
                     amount, status, due_date, haben_invoice_id, created_at, updated_at)
                VALUES
                    (?, NULL, ?, ?, ?, 'open', ?, ?, NOW(), NOW())
            ");
            $stmt->execute([
                $invoiceNumber,
                $licenseId,
                $billingPeriod,
                $amount,
                $dueDate,
                $habenInvoiceId,
            ]);

            $this->db->commit();

            error_log("[SubscriptionBilling] Invoice $invoiceNumber persisted"
                . " license={$license['license_key']} (id=$licenseId)"
                . " period=$billingPeriod amount={$amount} EUR"
                . " haben=" . ($habenInvoiceId ?? 'none')
                . " customer={$license['user_email']}");

            return $invoiceNumber;

        } catch (Exception $e) {
            $this->db->rollback();
            error_log("[SubscriptionBilling] Failed for license $licenseId: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Convert a YYYY-MM billing period string to a German month label.
     * e.g. '2026-05' → 'Mai 2026'
     */
    private function formatBillingPeriodLabel(string $billingPeriod): string
    {
        static $months = [
            '01' => 'Januar',   '02' => 'Februar', '03' => 'März',
            '04' => 'April',    '05' => 'Mai',      '06' => 'Juni',
            '07' => 'Juli',     '08' => 'August',   '09' => 'September',
            '10' => 'Oktober',  '11' => 'November', '12' => 'Dezember',
        ];

        [$year, $month] = explode('-', $billingPeriod . '-00');
        return ($months[$month] ?? $month) . ' ' . $year;
    }

    /**
     * Generate unique invoice number
     */
    private function generateInvoiceNumber() {
        $year = date('Y');
        
        // Get next invoice number for this year
        $stmt = $this->db->prepare("
            SELECT COUNT(*) as count 
            FROM invoices 
            WHERE invoice_number LIKE ? 
            AND YEAR(created_at) = ?
        ");
        $stmt->execute(["INV-$year-%", $year]);
        $count = $stmt->fetch(PDO::FETCH_ASSOC)['count'] + 1;
        
        return "INV-$year-" . str_pad($count, 4, '0', STR_PAD_LEFT);
    }
    
    /**
     * Get invoice by order ID
     */
    public function getInvoiceByOrderId($orderId) {
        $stmt = $this->db->prepare("
            SELECT i.*, o.order_id, o.project_title
            FROM invoices i
            JOIN orders o ON i.order_id = o.id
            WHERE o.order_id = ?
        ");
        $stmt->execute([$orderId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    /**
     * Update invoice status
     */
    public function updateInvoiceStatus($invoiceNumber, $status) {
        $stmt = $this->db->prepare("
            UPDATE invoices 
            SET status = ?, updated_at = NOW() 
            WHERE invoice_number = ?
        ");
        return $stmt->execute([$status, $invoiceNumber]);
    }
}
?>
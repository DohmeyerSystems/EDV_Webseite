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
    public function createInvoiceForOrder($orderId, $paymentId = null, $paymentMethod = null) {
        try {
            // Get order with all details
            $stmt = $this->db->prepare("
                SELECT o.*, s.name as service_name, s.category as service_category,
                       ci.first_name, ci.last_name, ci.email, ci.company, 
                       ci.street, ci.city, ci.zip, ci.country
                FROM orders o 
                LEFT JOIN services s ON o.service_id = s.id
                LEFT JOIN customer_info ci ON o.id = ci.order_id
                WHERE o.order_id = ?
            ");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$order) {
                throw new Exception("Order not found: $orderId");
            }
            
            // Check if invoice already exists
            $stmt = $this->db->prepare("SELECT * FROM invoices WHERE order_id = ?");
            $stmt->execute([$order['id']]);
            $existingInvoice = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($existingInvoice) {
                error_log("Invoice already exists for order $orderId: {$existingInvoice['invoice_number']}");
                return $existingInvoice['invoice_number'];
            }
            
            // Generate unique invoice number
            $invoiceNumber = $this->generateInvoiceNumber();
            
            // Calculate amounts - Kleinunternehmer-Regelung (0% VAT)
            $totalAmount = floatval($order['total_amount']);
            $vatRate = 0.0; // 0% VAT (Kleinunternehmer-Regelung)
            $netAmount = $totalAmount; // Net amount equals total for small business
            $vatAmount = 0.0;
            
            // Insert invoice
            $stmt = $this->db->prepare("
                INSERT INTO invoices (
                    invoice_number, 
                    order_id, 
                    amount, 
                    status, 
                    mollie_payment_id, 
                    payment_method, 
                    created_at, 
                    updated_at
                ) VALUES (?, ?, ?, 'paid', ?, ?, NOW(), NOW())
            ");
            
            $stmt->execute([
                $invoiceNumber,
                $order['id'],
                $totalAmount,
                $paymentId,
                $paymentMethod
            ]);
            
            error_log("Successfully created invoice $invoiceNumber for order $orderId (Amount: {$totalAmount} EUR)");
            
            return $invoiceNumber;
            
        } catch (Exception $e) {
            error_log("Failed to create invoice for order $orderId: " . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Create a subscription invoice for one billing period of a license.
     *
     * Flow:
     *   1. Validate the license (active, subscription type, not expired, user exists).
     *   2. Guard against duplicate billing (app-level check + DB UNIQUE constraint).
     *   3. Create the invoice in Lexware Office if the API is configured.
     *   4. Persist a local invoice record that mirrors the Lexware entry.
     *
     * If Lexware is unavailable or returns an error the method falls back to a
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
                       u.lexware_contact_id,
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

            // ── Lexware Office invoice ────────────────────────────────────────
            $lexwareInvoiceId = null;
            $invoiceNumber    = null;

            require_once __DIR__ . '/LexwareService.php';
            $lexwareService = new LexwareService();

            if ($lexwareService->isConfigured()) {
                $periodLabel = $this->formatBillingPeriodLabel($billingPeriod);

                $lexwareData = [
                    'first_name'        => $license['first_name'],
                    'last_name'         => $license['last_name'],
                    'email'             => $license['user_email'],
                    'contact_id'        => $license['lexware_contact_id'] ?? '',
                    'street'            => $license['street']  ?? '',
                    'zip'               => $license['zip']     ?? '',
                    'city'              => $license['city']    ?? '',
                    'country'           => $license['country'] ?? 'DE',
                    // title is limited to 25 chars by the Lexware API
                    'title'             => mb_substr('Lizenz ' . $periodLabel, 0, 25),
                    'service_name'      => $license['product_name'],
                    'description'       => 'Monatliches Lizenz-Abonnement – ' . $periodLabel,
                    'amount'            => $amount,
                    'payment_term_days' => 14,
                    'introduction'      => 'Vielen Dank für Ihr Vertrauen. Wir stellen Ihnen folgende Leistungen in Rechnung:',
                    'remark'            => 'Gemäß §19 UStG wird keine Umsatzsteuer berechnet.',
                ];

                $lexwareResult = $lexwareService->createInvoice($lexwareData, true);

                if ($lexwareResult['success']) {
                    $lexwareInvoiceId = $lexwareResult['invoice_id'];
                    // Use the official Lexware voucher number as the local invoice number
                    $invoiceNumber = $lexwareResult['voucher_number'] ?? null;
                    error_log("[SubscriptionBilling] Lexware invoice created: $lexwareInvoiceId"
                        . " voucher=$invoiceNumber license={$license['license_key']}");
                } else {
                    // Log and fall through to local number generation – billing must not be silently lost
                    error_log("[SubscriptionBilling] Lexware invoice FAILED for license $licenseId"
                        . " ({$license['license_key']}): " . ($lexwareResult['error'] ?? 'unknown error')
                        . ' – falling back to local invoice number.');
                }
            } else {
                error_log("[SubscriptionBilling] Lexware not configured – creating local-only invoice for license $licenseId.");
            }

            // Fall back to a locally generated number when Lexware is unavailable
            if ($invoiceNumber === null) {
                $invoiceNumber = $this->generateInvoiceNumber();
            }

            // ── Persist local invoice record ──────────────────────────────────
            $dueDate = date('Y-m-d', strtotime('+14 days'));

            $stmt = $this->db->prepare("
                INSERT INTO invoices
                    (invoice_number, order_id, license_id, billing_period,
                     amount, status, due_date, lexware_invoice_id, created_at, updated_at)
                VALUES
                    (?, NULL, ?, ?, ?, 'open', ?, ?, NOW(), NOW())
            ");
            $stmt->execute([
                $invoiceNumber,
                $licenseId,
                $billingPeriod,
                $amount,
                $dueDate,
                $lexwareInvoiceId,
            ]);

            $this->db->commit();

            error_log("[SubscriptionBilling] Invoice $invoiceNumber persisted"
                . " license={$license['license_key']} (id=$licenseId)"
                . " period=$billingPeriod amount={$amount} EUR"
                . " lexware=" . ($lexwareInvoiceId ?? 'none')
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
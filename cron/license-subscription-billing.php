<?php
/**
 * Cron Job – License Subscription Monthly Billing
 *
 * For every active subscription license that has a user and a monthly price,
 * this job creates exactly one invoice per billing period (YYYY-MM).
 * Duplicate-billing is prevented at application level (pre-insert check) and
 * enforced at database level via UNIQUE (license_id, billing_period).
 *
 * Recommended schedule – run once per day so any licenses activated mid-month
 * are picked up without delay:
 *
 *   0 8 * * *  /usr/bin/php /var/www/html/cron/license-subscription-billing.php
 *
 * The job is idempotent: running it multiple times for the same month is safe.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Nur über die Kommandozeile.');
}

define('APP_ROOT', dirname(__DIR__));

require_once APP_ROOT . '/config/config.php';
require_once APP_ROOT . '/config/database.php';
require_once APP_ROOT . '/includes/functions.php';    // defines getDB() helpers
require_once APP_ROOT . '/includes/invoice_service.php';

$db             = getDB();
$pdo            = $db->getConnection();
$invoiceService = new InvoiceService();
$billingPeriod  = date('Y-m');

error_log('[LicenseBilling] Starting cron run at ' . date('Y-m-d H:i:s')
    . ' for period ' . $billingPeriod);

// ── Fetch all billable licenses ───────────────────────────────────────────────
// Conditions checked in SQL to avoid unnecessary PHP processing:
//   • type = 'subscription'
//   • status = 'active'
//   • assigned to an existing user
//   • product has a positive monthly price
//   • license is not yet expired (or has no expiry)
// Lizenzen, deren Monat Stripe abbucht (HostDesk, Lizenz-Abos wie die Statusseite), rechnet der Webhook ab;
// hier noch eine Rechnung wäre doppelt
$hasColumn = fn(string $table, string $column) => (bool) $pdo->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = " . $pdo->quote($table) . " AND COLUMN_NAME = " . $pdo->quote($column))->fetchColumn();
$notViaStripe = ($hasColumn('licenses', 'subscription_id') ? ' AND l.subscription_id IS NULL' : '')
    . ($hasColumn('hostdesk_subscriptions', 'license_key')
        ? ' AND NOT EXISTS (SELECT 1 FROM hostdesk_subscriptions h WHERE h.license_key = l.license_key)' : '');

$stmt = $pdo->prepare("
    SELECT l.id,
           l.license_key,
           l.user_id,
           l.expires_at,
           lp.name          AS product_name,
           lp.price_monthly,
           u.email          AS user_email
    FROM   licenses l
    JOIN   license_products lp ON lp.id = l.product_id
    JOIN   users u             ON u.id  = l.user_id
    WHERE  l.type          = 'subscription'
      AND  l.status        = 'active'
      AND  lp.price_monthly > 0
      AND  (l.expires_at IS NULL OR l.expires_at > NOW())
      $notViaStripe
");
$stmt->execute();
$licenses = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($licenses)) {
    error_log('[LicenseBilling] No active subscription licenses to process. Exiting.');
    exit(0);
}

error_log('[LicenseBilling] Found ' . count($licenses) . ' license(s) to process.');

$created = 0;
$skipped = 0;
$errors  = 0;

foreach ($licenses as $license) {
    $licenseId  = (int)$license['id'];
    $licenseKey = $license['license_key'];

    try {
        $invoiceNumber = $invoiceService->createSubscriptionInvoice($licenseId, $billingPeriod);

        if ($invoiceNumber !== '') {
            $created++;
        } else {
            // Already invoiced for this period – normal case on re-runs
            $skipped++;
        }
    } catch (Exception $e) {
        // Log and continue so one broken license does not block the rest
        $errors++;
        error_log("[LicenseBilling] ERROR license $licenseKey (id=$licenseId): " . $e->getMessage());
    }
}

error_log("[LicenseBilling] Finished. Created: $created | Skipped (already billed): $skipped | Errors: $errors");
exit($errors > 0 ? 1 : 0);
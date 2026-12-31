<?php
/**
 * Cron Job – Altabos aus der Mollie-Zeit auf Stripe umstellen
 *
 * Mollie-Mandate lassen sich nicht zu Stripe übertragen. Jedes aktive Abo ohne Stripe-Abo (Discord-Bot, Webspace,
 * HostDesk), dessen bezahlte Periode in den nächsten LEAD_DAYS Tagen endet, bekommt einmal eine E-Mail mit einem
 * Zahlungslink. Über den Link hinterlegt der Kunde seine Zahlungsmethode; Stripe bucht erst am Ende der schon bezahlten
 * Periode ab (trial_end). Ab dann läuft das Abo über Stripe Billing.
 *
 * Wer nicht reagiert, wird nach Fälligkeit wie bisher gesperrt (cron/suspend-overdue-servers.php); der Link bleibt gültig.
 *
 * Schedule: täglich, z. B. 09:20
 *   20 9 * * * php /path/to/project/cron/stripe-legacy-renewals.php
 * Optionen: --dry-run (nur anzeigen), --resend (auch an Abos, die schon einen Link bekommen haben)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/subscriptions.php';
require_once __DIR__ . '/../includes/EmailService.php';

const LEAD_DAYS = 10;

if (php_sapi_name() !== 'cli') {
    $secret = defined('CRON_SECRET') ? CRON_SECRET : '';
    $given  = $_GET['secret'] ?? $_SERVER['HTTP_X_CRON_SECRET'] ?? '';
    if ($secret === '' || $given === '' || !hash_equals($secret, $given)) {
        http_response_code(403);
        exit('Unauthorized');
    }
    header('Content-Type: text/plain; charset=utf-8');
}
$args   = php_sapi_name() === 'cli' ? array_slice($argv, 1) : [];
$dryRun = in_array('--dry-run', $args, true);
$resend = in_array('--resend', $args, true);

echo '[' . date('Y-m-d H:i:s') . '] Stripe-Umstellung der Altabos' . ($dryRun ? ' (Probelauf)' : '') . "\n";
if (!stripeConfigured()) {
    echo "Stripe ist nicht konfiguriert – übersprungen.\n";
    exit(0);
}

$db    = getDB();
$email = new EmailService($db->getPDO());
$until = date('Y-m-d', strtotime('+' . LEAD_DAYS . ' days'));
$sent  = 0;
$failed = 0;

// Service- und Lizenz-Abos gibt es erst seit Stripe; nur die Abo-Arten aus der Mollie-Zeit
foreach (array_diff(SUBSCRIPTION_TYPES, ['service', 'license', 'domain']) as $type) {
    [$table] = subscriptionTables($type);
    $recipient = $type === 'hostdesk'
        ? "s.email AS recipient_email, s.name AS recipient_name, s.user_id"
        : "u.email AS recipient_email, TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) AS recipient_name, s.user_id";
    $join = $type === 'hostdesk' ? '' : 'JOIN users u ON u.id = s.user_id';
    try {
        $rows = $db->fetchAll("
            SELECT s.id, s.next_billing_date, $recipient
            FROM $table s $join
            WHERE s.status = 'active'
              AND s.stripe_subscription_id IS NULL
              " . ($type === 'webspace' ? 'AND s.cancelled_at IS NULL' : '') . "   -- gekündigt zum Periodenende: kein Zahlungslink
              AND s.next_billing_date IS NOT NULL
              AND s.next_billing_date <= ?
              " . ($resend ? '' : 'AND s.legacy_link_sent_at IS NULL'), [$until]);
    } catch (Exception $e) {
        echo "- $type: übersprungen (" . $e->getMessage() . ")\n";
        continue;
    }

    foreach ($rows as $row) {
        $descriptor = subscriptionDescriptor($type, (int) $row['id']);
        if (!$descriptor || empty($row['recipient_email'])) {
            continue;
        }
        $link = stripePaymentLink($type, $row['id']);
        echo "- $type {$row['id']}: {$row['recipient_email']}, fällig {$row['next_billing_date']}\n";
        if ($dryRun) {
            continue;
        }
        // Ein Fehler bei einem Abo darf die übrigen nicht aufhalten; ohne Versand bleibt legacy_link_sent_at leer,
        // der nächste Lauf versucht es also erneut
        try {
            $ok = $email->sendPaymentMethodSwitchEmail($row['user_id'] ?: null, $row['recipient_email'], $row['recipient_name'], [
                'service'      => $descriptor['name'],
                'amount'       => $descriptor['amount'],
                'link'         => $link,
                'first_charge' => $row['next_billing_date'] > date('Y-m-d', strtotime('+2 days')) ? $row['next_billing_date'] : null,
            ]);
        } catch (Throwable $e) {
            $ok = false;
            echo "  Fehler: " . $e->getMessage() . "\n";
        }
        if ($ok !== false) {
            $db->execute("UPDATE $table SET legacy_link_sent_at = NOW() WHERE id = ?", [$row['id']]);
            $sent++;
        } else {
            echo "  nicht verschickt (wird beim nächsten Lauf erneut versucht)\n";
            $failed++;
        }
    }
}

echo "Fertig: $sent E-Mail(s) verschickt" . ($failed ? ", $failed fehlgeschlagen" : '') . ".\n";
// Exit-Code ungleich 0, damit Plesk die Aufgabe als fehlerhaft meldet
exit($failed ? 1 : 0);

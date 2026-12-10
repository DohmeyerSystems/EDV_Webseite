<?php
/**
 * Cron Job – gekündigte Webspaces ohne Stripe-Abo zum Periodenende beenden
 *
 * Mit Stripe-Abo beendet Stripe das Abo zum Periodenende (customer.subscription.deleted, includes/subscriptions.php).
 * Altabos aus der Mollie-Zeit haben kein Stripe-Abo; für sie übernimmt das dieser Job: Ist der letzte bezahlte Tag
 * vorbei, wird der Webspace in Plesk gelöscht und das Abo beendet.
 *
 * Schedule: täglich, z. B. 03:10
 *   10 3 * * * php /path/to/project/cron/webspace-cancellations.php
 * Option: --dry-run (nur anzeigen)
 */
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Nur auf der Kommandozeile');
}
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/subscriptions.php';

$dryRun = in_array('--dry-run', $argv, true);
$db = getDB();
$rows = $db->fetchAll("
    SELECT * FROM webspace_subscriptions
    WHERE status IN ('active', 'suspended') AND cancelled_at IS NOT NULL AND stripe_subscription_id IS NULL
      AND COALESCE(current_period_end, next_billing_date, DATE(cancelled_at)) < CURDATE()");

foreach ($rows as $row) {
    echo "- Webspace {$row['id']} {$row['domain']}: bezahlt bis " . (webspacePaidUntil($row) ?? 'unbekannt') . ($dryRun ? " (Probelauf)\n" : "\n");
    if (!$dryRun) {
        webspaceEnd($row);
    }
}
echo count($rows) . " Webspace(s) beendet\n";

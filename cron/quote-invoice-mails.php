<?php
/**
 * Cron Job – Rechnungen zu angenommenen Angeboten nachsenden
 *
 * Bei der Annahme eines Angebots wird die Rechnung in Haben festgeschrieben und gleich an den Kunden gesendet. Fragt
 * Haben vorher nach (Kleinunternehmergrenze, unvollständige Daten), bleibt sie Entwurf, bis sie in Haben
 * festgeschrieben ist. Dieser Job sieht nach solchen Aufträgen und sendet die Rechnung, sobald sie festgeschrieben ist
 * (updateOrderReceiptLink, genau einmal je Auftrag).
 *
 * Schedule: stündlich, z. B.
 *   17 * * * * php /path/to/project/cron/quote-invoice-mails.php
 * Optionen: --dry-run (nur anzeigen)
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (php_sapi_name() !== 'cli') {
    $secret = defined('CRON_SECRET') ? CRON_SECRET : '';
    $given  = $_GET['secret'] ?? $_SERVER['HTTP_X_CRON_SECRET'] ?? '';
    if ($secret === '' || $given === '' || !hash_equals($secret, $given)) {
        http_response_code(403);
        exit('Unauthorized');
    }
    header('Content-Type: text/plain; charset=utf-8');
}
$dryRun = php_sapi_name() === 'cli' && in_array('--dry-run', array_slice($argv, 1), true);

echo '[' . date('Y-m-d H:i:s') . '] Rechnungen zu angenommenen Angeboten' . ($dryRun ? ' (Probelauf)' : '') . "\n";
if (!habenConfigured()) {
    echo "Haben ist nicht konfiguriert – übersprungen.\n";
    exit(0);
}

$orders = getDB()->fetchAll(
    "SELECT id, order_id, haben_invoice_id FROM orders
     WHERE status = 'payment_pending' AND haben_invoice_id IS NOT NULL AND haben_quote_id IS NOT NULL
       AND (receipt_link IS NULL OR receipt_link = '' OR receipt_link LIKE '/api/lexware-%')
       AND quote_accepted_at > NOW() - INTERVAL 60 DAY"
);
echo count($orders) . " Auftrag/Aufträge mit Rechnungsentwurf\n";

foreach ($orders as $order) {
    if ($dryRun) {
        echo "  - Auftrag {$order['order_id']}: Rechnung {$order['haben_invoice_id']}\n";
        continue;
    }
    $result = updateOrderReceiptLink($order['id']);
    if (!$result['success']) {
        echo "  - Auftrag {$order['order_id']}: {$result['error']}\n";
        continue;
    }
    $mail = $result['invoice_mail'] ?? null;
    echo "  - Auftrag {$order['order_id']}: festgeschrieben, "
       . ($mail === null ? 'keine Mail' : ($mail['sent'] ? 'Rechnung gesendet über ' . $mail['via'] : 'Versand fehlgeschlagen: ' . $mail['error'])) . "\n";
}
echo "Fertig.\n";

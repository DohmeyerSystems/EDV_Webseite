<?php
/**
 * Cron Job – Mollie-Umsätze an die Buchhaltung (Haben) liefern
 *
 * Holt die Saldo-Bewegungen von Mollie (Zahlungen, Gebühren, Erstattungen, Auszahlungen) für die abgeschlossenen Tage
 * seit dem letzten Stand in Haben und liefert sie über POST /api/v1/bankimporte. Im Bankabgleich von Haben werden sie
 * dann den Rechnungen zugeordnet; Auszahlungen schlägt Haben als Geldtransit zum Eingang auf dem Bankkonto vor.
 *
 * Voraussetzungen:
 *   - In Haben unter Bank ein Konto für Mollie (Zahlungsdienstleister) und dort „Externe Quelle hinzufügen“ mit
 *     Anbieter = HABEN_MOLLIE_PROVIDER (Vorgabe mollie) und Kennung = HABEN_MOLLIE_ACCOUNT_ID
 *   - HABEN_API_TOKEN mit dem Recht bank:importieren
 *   - MOLLIE_BALANCE_TOKEN: Organisations-Token von Mollie mit balances.read (die Balances API nimmt keinen API-Key);
 *     MOLLIE_API_KEY liest die Beschreibung der Zahlungen für den Verwendungszweck
 *
 * Schedule: täglich, z. B. 06:15 (liefert bis einschließlich gestern)
 *   15 6 * * * php /path/to/project/cron/haben-mollie-sync.php
 *
 * Optionen: --dry-run (nur anzeigen), --from=JJJJ-MM-TT (Beginn erzwingen, etwa für den ersten Lauf)
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/HabenService.php';
require_once __DIR__ . '/../includes/haben-mollie.php';

$isCli = php_sapi_name() === 'cli';
if (!$isCli) {
    $cronSecret     = defined('CRON_SECRET') ? CRON_SECRET : '';
    $providedSecret = $_GET['secret'] ?? $_SERVER['HTTP_X_CRON_SECRET'] ?? '';
    if ($cronSecret === '' || $providedSecret === '' || !hash_equals($cronSecret, $providedSecret)) {
        http_response_code(403);
        exit('Unauthorized');
    }
    header('Content-Type: text/plain; charset=utf-8');
}

$args   = $isCli ? array_slice($argv, 1) : [];
$dryRun = in_array('--dry-run', $args, true);
$forcedFrom = null;
foreach ($args as $arg) {
    if (preg_match('/^--from=(\d{4}-\d{2}-\d{2})$/', $arg, $m)) {
        $forcedFrom = $m[1];
    }
}

$log = function (string $message): void {
    echo '[' . date('Y-m-d H:i:s') . '] ' . $message . "\n";
};

$provider  = defined('HABEN_MOLLIE_PROVIDER') ? HABEN_MOLLIE_PROVIDER : 'mollie';
$accountId = defined('HABEN_MOLLIE_ACCOUNT_ID') ? HABEN_MOLLIE_ACCOUNT_ID : '';
$token     = defined('MOLLIE_BALANCE_TOKEN') ? MOLLIE_BALANCE_TOKEN : '';
$haben     = new HabenService();

if (!$haben->isConfigured() || $accountId === '' || $token === '') {
    $log('Nicht konfiguriert (HABEN_API_URL/HABEN_API_TOKEN, HABEN_MOLLIE_ACCOUNT_ID, MOLLIE_BALANCE_TOKEN) – übersprungen.');
    exit(0);
}

/** GET gegen die Mollie-API; null bei Fehler */
function mollieGet(string $url, string $bearer): ?array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $bearer, 'Accept: application/json'],
        CURLOPT_TIMEOUT        => 30,
    ]);
    $body   = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $status !== 200) {
        error_log("[Haben Mollie Sync] GET $url → HTTP $status " . substr((string) $body, 0, 300));
        return null;
    }
    return json_decode($body, true);
}

// ── Stand der Quelle in Haben ─────────────────────────────────────────────────
$sources = $haben->listBankSources();
if (!$sources['success']) {
    $log('Haben: Quellen nicht lesbar – ' . $sources['error']);
    exit(1);
}
$source = null;
foreach ($sources['data']['data'] ?? [] as $candidate) {
    if ($candidate['provider'] === $provider && $candidate['externalAccountId'] === $accountId) {
        $source = $candidate;
    }
}
if (!$source) {
    $log("Haben: Quelle $provider/$accountId ist nicht freigegeben (Bank → Externe Quelle hinzufügen).");
    exit(1);
}
if (($source['openConflicts'] ?? 0) > 0) {
    $log('Haben: Die Quelle hat offene Konflikte; bitte in Haben unter Bank „Konflikt klären“. Nichts geliefert.');
    exit(1);
}

$timezone  = new DateTimeZone('Europe/Berlin');
$yesterday = (new DateTimeImmutable('yesterday', $timezone))->format('Y-m-d');
$from = $forcedFrom
    ?? (!empty($source['checkpoint']) ? (new DateTimeImmutable($source['checkpoint']))->modify('+1 day')->format('Y-m-d') : null)
    ?? ($source['cutoverDate'] ?? null)
    ?? $yesterday;
$to = $yesterday;

if ($from > $to) {
    $log("Nichts zu tun: geliefert bis {$source['checkpoint']}.");
    exit(0);
}
$log("Liefere Mollie-Umsätze $from bis $to an Haben ($provider/$accountId)" . ($dryRun ? ' – Probelauf' : ''));

// ── Saldo-Bewegungen von Mollie im Fenster (neueste zuerst, seitenweise) ──────
$windowStart = new DateTimeImmutable($from . ' 00:00:00', $timezone);
$windowEnd   = new DateTimeImmutable($to . ' 23:59:59', $timezone);
$transactions = [];
$url = 'https://api.mollie.com/v2/balances/primary/transactions?limit=250';
while ($url) {
    $page = mollieGet($url, $token);
    if ($page === null) {
        $log('Mollie: Saldo-Bewegungen nicht abrufbar; nichts geliefert.');
        exit(1);
    }
    $reachedStart = false;
    foreach ($page['_embedded']['balance_transactions'] ?? [] as $tx) {
        $created = new DateTimeImmutable($tx['createdAt']);
        if ($created > $windowEnd) {
            continue;
        }
        if ($created < $windowStart) {
            $reachedStart = true;
            break;
        }
        $transactions[] = $tx;
    }
    $url = $reachedStart ? null : ($page['_links']['next']['href'] ?? null);
}
$log(count($transactions) . ' Mollie-Bewegungen im Fenster.');

// Beschreibung der Zahlung (enthält die Rechnungsnummer) für den Verwendungszweck
$paymentCache = [];
$paymentLookup = function (string $paymentId) use (&$paymentCache): ?array {
    if (!array_key_exists($paymentId, $paymentCache)) {
        $apiKey = defined('MOLLIE_API_KEY') ? MOLLIE_API_KEY : '';
        $paymentCache[$paymentId] = $apiKey ? mollieGet('https://api.mollie.com/v2/payments/' . rawurlencode($paymentId), $apiKey) : null;
    }
    return $paymentCache[$paymentId];
};

$converted = habenMollieMovements($transactions, $paymentLookup);
$fetchedAt = (new DateTimeImmutable('now', $timezone))->format(DATE_ATOM);
$fetchId   = 'mollie-' . $from . '-' . $to . '-' . date('YmdHis');
$batches   = habenMollieBatches($converted['movements'], $converted['unsupported'], $provider, $accountId, $from, $to, $fetchedAt, $fetchId);

foreach ($batches as $batch) {
    $label = 'Teil ' . ($batch['part']['index'] + 1) . '/' . count($batches) . ' (' . count($batch['movements']) . ' Bewegungen)';
    if ($dryRun) {
        $log("[dry-run] $label");
        echo json_encode($batch, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
        continue;
    }
    $result = $haben->importBankBatch($batch);
    if (!$result['success']) {
        $log("Haben hat $label abgelehnt: " . $result['error']);
        exit(1);
    }
    $data = $result['data'];
    $log("$label: neu {$data['added']}, übersprungen {$data['skipped']}, Stand {$data['checkpoint']}"
        . ($data['complete'] ? '' : ' (offen: ' . $data['reason'] . ')'));
    foreach ($data['warnings'] ?? [] as $warning) {
        $log('  Hinweis: ' . $warning);
    }
}

$log('Fertig.');

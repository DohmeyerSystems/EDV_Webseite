<?php
/**
 * Mollie-Umsätze für den Bankabgleich in Haben (Importvertrag, POST /api/v1/bankimporte).
 *
 * Quelle sind die Saldo-Bewegungen von Mollie (Balances API, „balance transactions“): Nur sie kennen Gebühren und
 * Auszahlungen. Jede Bewegung wird nach dem Importvertrag von Haben zerlegt:
 *   - Hauptbetrag (component main) und einbehaltene Gebühr (component fee) getrennt, nie ein Netto
 *   - Auszahlung auf das Bankkonto als kind payout (Haben schlägt sie als Geldtransit vor)
 * Zugeordnet und gebucht wird nichts; das geschieht im Bankabgleich von Haben.
 *
 * Die Funktionen hier sind rein (kein HTTP), damit sie sich ohne Mollie und Haben prüfen lassen;
 * cron/haben-mollie-sync.php holt die Daten und liefert sie.
 */

const HABEN_MOLLIE_MAX_MOVEMENTS = 1000;

/** Betrag {currency, value: "12.34"} in Cent */
function habenMollieCents(?array $amount): int
{
    return (int) round(((float) ($amount['value'] ?? 0)) * 100);
}

/** Buchungstag einer Mollie-Bewegung in deutscher Zeit (Mollie liefert UTC) */
function habenMollieBookingDate(string $createdAt, string $timezone = 'Europe/Berlin'): string
{
    $date = new DateTimeImmutable($createdAt);
    return $date->setTimezone(new DateTimeZone($timezone))->format('Y-m-d');
}

/** Zahlungs-ID aus dem Kontext; Mollie liefert ihn je nach Version flach oder verschachtelt */
function habenMolliePaymentId(array $context): ?string
{
    return $context['paymentId'] ?? $context['payment']['paymentId'] ?? $context['refund']['paymentId']
        ?? $context['chargeback']['paymentId'] ?? $context['capture']['paymentId'] ?? null;
}

/**
 * Saldo-Bewegungen von Mollie → Bewegungen und nicht unterstützte Ereignisse nach dem Importvertrag.
 *
 * $paymentLookup: fn(string $paymentId): ?array – liefert die Zahlung (description, details.consumerName) für einen
 * lesbaren Verwendungszweck mit Rechnungsnummer; darf null liefern.
 *
 * Antwort: ['movements' => [...], 'unsupported' => [...]]
 */
function habenMollieMovements(array $transactions, ?callable $paymentLookup = null, string $timezone = 'Europe/Berlin'): array
{
    $movements   = [];
    $unsupported = [];

    foreach ($transactions as $tx) {
        $id       = (string) ($tx['id'] ?? '');
        $type     = (string) ($tx['type'] ?? '');
        $currency = $tx['resultAmount']['currency'] ?? $tx['initialAmount']['currency'] ?? 'EUR';
        if ($id === '' || empty($tx['createdAt'])) {
            $unsupported[] = ['reason' => 'Mollie-Bewegung ohne ID oder Zeitpunkt', 'final' => true];
            continue;
        }
        $bookingDate = habenMollieBookingDate($tx['createdAt'], $timezone);
        $context     = is_array($tx['context'] ?? null) ? $tx['context'] : [];
        $paymentId   = habenMolliePaymentId($context);
        $payment     = ($paymentId && $paymentLookup) ? $paymentLookup($paymentId) : null;

        $initial    = habenMollieCents($tx['initialAmount'] ?? $tx['resultAmount'] ?? null);
        $result     = habenMollieCents($tx['resultAmount'] ?? null);
        $deductions = isset($tx['deductions']) ? habenMollieCents($tx['deductions']) : ($result - $initial);

        $base = [
            'sourceEventId'   => $id,
            'bookingDate'     => $bookingDate,
            'sourceTimestamp' => $tx['createdAt'],
            'currency'        => $currency,
            'references'      => array_filter([
                'providerReference' => $paymentId,
                'eventCode'         => $type,
                'payoutId'          => $context['transferId'] ?? $context['outgoingTransfer']['transferId'] ?? null,
                'relatedEventId'    => in_array($type, ['refund', 'chargeback', 'chargeback-reversal'], true) ? $paymentId : null,
            ]),
        ];
        $description = trim((string) ($payment['description'] ?? ''));
        $consumer    = trim((string) ($payment['details']['consumerName'] ?? ''));

        $kind = match ($type) {
            'payment', 'capture', 'split-payment'                 => 'payment',
            'refund', 'platform-payment-refund'                   => 'refund',
            'chargeback', 'platform-payment-chargeback'           => 'chargeback',
            'outgoing-transfer'                                   => 'payout',
            'invoice-compensation', 'application-fee'             => 'fee',
            'chargeback-reversal', 'canceled-outgoing-transfer',
            'returned-transfer', 'balance-correction', 'balance-reserve',
            'balance-reserve-return'                              => 'adjustment',
            default                                               => null,
        };
        if ($kind === null) {
            // final: Dieser Connector macht daraus nie eine Bewegung; sichtbar in Haben, hält den Zeitraum aber nicht offen
            $unsupported[] = ['sourceEventId' => $id, 'bookingDate' => $bookingDate, 'final' => true,
                              'reason' => 'Mollie-Bewegung vom Typ „' . $type . '“ wird nicht übernommen; bitte in Haben von Hand erfassen'];
            continue;
        }

        $purposeParts = array_filter([
            match ($kind) {
                'payment'    => 'Mollie Zahlung',
                'refund'     => 'Mollie Erstattung',
                'chargeback' => 'Mollie Rückbelastung',
                'payout'     => 'Mollie Auszahlung',
                'fee'        => 'Mollie Gebühr',
                default      => 'Mollie Korrektur (' . $type . ')',
            },
            $paymentId,
            $description,
        ]);

        if ($kind === 'payout' || $kind === 'fee' || $kind === 'adjustment') {
            // Ein Betrag, ohne Gebührenanteil: Auszahlung, Mollie-Rechnung oder Korrektur wie im Saldo
            $movements[] = $base + [
                'component' => 'main',
                'kind'      => $kind,
                'amount'    => $result,
                'purpose'   => implode(' – ', $purposeParts),
            ];
            continue;
        }

        $main = $base + [
            'component' => 'main',
            'kind'      => $kind,
            'amount'    => $initial,
            'purpose'   => implode(' – ', $purposeParts),
        ];
        if ($consumer !== '') {
            $main['counterpartyName'] = $consumer;
        }
        $movements[] = $main;

        if ($deductions !== 0) {
            $movements[] = $base + [
                'component' => 'fee',
                'kind'      => $kind,
                // Gebühren mindern den Saldo; Mollie liefert sie negativ, zur Sicherheit erzwungen
                'amount'    => -abs($deductions),
                'purpose'   => 'Gebühr zu ' . implode(' – ', $purposeParts),
            ];
        }
    }

    return ['movements' => $movements, 'unsupported' => $unsupported];
}

/**
 * Lieferungen (Teile eines Abrufs) für POST /bankimporte; höchstens 1.000 Bewegungen je Teil.
 * Jeder Abruf bekommt eine eigene fetchId; derselbe Teil hat denselben idempotencyKey, so kann ein abgebrochener Lauf
 * gefahrlos wiederholt werden.
 */
function habenMollieBatches(array $movements, array $unsupported, string $provider, string $accountId,
                            string $from, string $to, string $fetchedAt, string $fetchId): array
{
    $chunks = $movements ? array_chunk($movements, HABEN_MOLLIE_MAX_MOVEMENTS) : [[]];
    $batches = [];
    foreach ($chunks as $index => $chunk) {
        $last = $index === count($chunks) - 1;
        $batches[] = [
            'contractVersion'   => 1,
            'provider'          => $provider,
            'externalAccountId' => $accountId,
            'idempotencyKey'    => $fetchId . '-teil-' . $index,
            'fetchedAt'         => $fetchedAt,
            'coverage'          => ['from' => $from, 'to' => $to],
            'part'              => ['fetchId' => $fetchId, 'index' => $index, 'last' => $last],
            'movements'         => array_values($chunk),
            // Nicht unterstützte Ereignisse einmal, im letzten Teil
            'unsupported'       => $last ? array_values($unsupported) : [],
        ];
    }
    return $batches;
}

<?php
/**
 * Service-Abos des Kunden (Monats-Pakete aus dem Katalog): Stand, nächste Abbuchung, Rechnungen.
 * Zahlungsmethode ändern und kündigen geht über das Stripe-Kundenportal (/api/stripe-portal.php?return=abos);
 * gekündigt wird zum Ende der bezahlten Periode, der Webhook spiegelt den Stand hierher.
 */
requireAuth();
require_once __DIR__ . '/../../includes/service-catalog.php';

$db     = getDB();
$userId = $_SESSION['user_id'];

try {
    $abos = $db->fetchAll("SELECT * FROM service_subscriptions WHERE user_id = ? AND status <> 'pending' ORDER BY status = 'cancelled', created_at DESC", [$userId]);
    $payments = [];
    foreach ($db->fetchAll("SELECT p.* FROM service_subscription_payments p JOIN service_subscriptions s ON s.id = p.subscription_id
                            WHERE s.user_id = ? ORDER BY p.paid_at DESC", [$userId]) as $p) {
        $payments[$p['subscription_id']][] = $p;
    }
} catch (Exception $e) {
    // Migration noch nicht gelaufen
    $abos = [];
    $payments = [];
}

$statusMeta = [
    'active'    => ['Aktiv', 'background:var(--ds-success-bg);color:var(--ds-success)', 'fa-circle-check'],
    'past_due'  => ['Zahlung offen', 'background:var(--ds-warn-bg);color:var(--ds-warn)', 'fa-triangle-exclamation'],
    'cancelled' => ['Beendet', 'background:var(--ds-surface-muted);color:var(--ds-muted)', 'fa-circle-xmark'],
];
$date = fn($d) => $d ? date('d.m.Y', strtotime($d)) : '–';
$euro = fn($v) => number_format((float) $v, 2, ',', '.') . ' €';

$pageTitle = 'Service-Abos';
ob_start();
?>

<div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 mb-6">
    <div>
        <h1 class="font-display font-extrabold text-3xl">Service-Abos</h1>
        <p class="text-[15px] mt-1" style="color:var(--ds-muted)">Wartung, Betreuung und Entwicklung im Monatspaket. Monatlich kündbar.</p>
    </div>
    <?php $running = array_filter($abos, fn($a) => $a['status'] !== 'cancelled'); ?>
    <?php if ($running): ?>
        <a href="/api/stripe-portal.php?return=abos" class="ds-btn ds-btn--navy ds-btn--sm self-start sm:self-auto"><i class="fas fa-credit-card text-xs" aria-hidden="true"></i> Zahlungsmethode &amp; Kündigung</a>
    <?php endif; ?>
</div>

<?php if (($_GET['payment'] ?? '') === 'success'): ?>
    <div class="ds-alert ds-alert--success mb-4" role="status"><i class="fas fa-circle-check mt-0.5" aria-hidden="true"></i>
        <span>Danke für Ihre Buchung. Sobald die Zahlung bestätigt ist, erscheint das Abo hier. Ich melde mich innerhalb von 24 Stunden.</span></div>
<?php elseif (($_GET['portal'] ?? '') === 'error'): ?>
    <div class="ds-alert ds-alert--error mb-4" role="alert"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i>
        <span>Das Kundenportal konnte nicht geöffnet werden. Bitte versuchen Sie es später erneut oder schreiben Sie mir.</span></div>
<?php endif; ?>

<?php if (!$abos): ?>
    <div class="ds-card p-10 md:p-14 text-center">
        <span class="w-14 h-14 rounded-xl grid place-items-center mx-auto mb-4" style="background:var(--ds-gold-tint);color:var(--ds-gold-dark)"><i class="fas fa-rotate text-xl" aria-hidden="true"></i></span>
        <h2 class="font-display text-xl font-bold mb-2">Noch keine Service-Abos</h2>
        <p class="text-[15px] mb-6" style="color:var(--ds-muted)">Website-Wartung, Managed Minecraft, Plugin-Flat oder Technik-Sparring: monatlich buchbar und kündbar.</p>
        <a href="/services#monatspakete" class="ds-btn ds-btn--navy">Monatspakete ansehen</a>
    </div>
<?php else: ?>
<?php if (!$running): ?>
    <div class="ds-card p-5 mb-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <p class="text-[15px]" style="color:var(--ds-line-navy)">Sie haben derzeit kein laufendes Abo. Ein neues Monatspaket buchen Sie in wenigen Minuten.</p>
        <a href="/services#monatspakete" class="ds-btn ds-btn--navy ds-btn--sm self-start sm:self-auto">Monatspakete ansehen</a>
    </div>
<?php endif; ?>
<div class="flex flex-col gap-5">
    <?php foreach ($abos as $abo):
        [$stLabel, $stStyle, $stIcon] = $statusMeta[$abo['status']] ?? [ucfirst($abo['status']), 'background:var(--ds-surface-muted);color:var(--ds-muted)', 'fa-circle'];
        $ended  = $abo['status'] === 'cancelled';
        $ending = !$ended && !empty($abo['cancel_at_period_end']);
        // Beendet, ohne dass je eine Zahlung einging: die Buchung wurde nicht abgeschlossen
        $neverPaid = $ended && empty($payments[$abo['id']]);
        // Ältere abgebrochene Buchungen sind erledigt und würden die Liste nur verlängern
        if ($neverPaid && strtotime((string) $abo['created_at']) < strtotime('-30 days')) continue;
        if ($neverPaid): ?>
    <!-- Abgebrochene Buchung: kein Abo, nur ein Hinweis mit dem Weg zurück -->
    <div class="ds-card px-5 md:px-6 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <p class="text-sm" style="color:var(--ds-muted)"><strong style="color:var(--ds-ink)">Buchung abgebrochen:</strong>
            <?= htmlspecialchars($abo['service_name']) ?> am <?= $date($abo['created_at']) ?>. Es wurde nichts berechnet.</p>
        <?php if (!empty($abo['service_id'])): ?>
            <a href="/service-abo?service=<?= (int) $abo['service_id'] ?>" class="ds-btn ds-btn--light ds-btn--sm self-start sm:self-auto">Erneut buchen</a>
        <?php endif; ?>
    </div>
    <?php continue; endif;
        // Laufend: aktuelle Periode (letzter Tag inklusive). Beendet: Laufzeit vom Start bis zum Ende,
        // denn Stripe kann nach der Kündigung schon die nächste Periode eingetragen haben
        $periodText = $ended
            ? $date($abo['created_at']) . ' – ' . $date($abo['cancelled_at'] ?? null)
            : ($abo['current_period_start'] ? $date($abo['current_period_start']) . ' – ' . $date($abo['current_period_end'] ? date('Y-m-d', strtotime($abo['current_period_end'] . ' -1 day')) : null) : '–');
    ?>
    <article class="ds-card overflow-hidden" aria-labelledby="abo-<?= (int) $abo['id'] ?>">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 md:px-6 py-4" style="<?= $ended ? 'background:var(--ds-info-bg);border-bottom:1px solid var(--ds-border)' : 'background:var(--ds-navy-800)' ?>">
            <div class="min-w-0">
                <h2 id="abo-<?= (int) $abo['id'] ?>" class="font-display font-bold text-lg truncate" style="color:<?= $ended ? 'var(--ds-line-navy)' : '#fff' ?>"><?= htmlspecialchars($abo['service_name']) ?></h2>
                <p class="text-xs" style="color:<?= $ended ? 'var(--ds-muted)' : 'var(--ds-muted-dark)' ?>"><?= $euro($abo['monthly_price']) ?> / Monat<?= $ended ? '' : ' · seit ' . $date($abo['created_at']) ?></p><?php /* beendet: Laufzeit und Ende stehen darunter */ ?>
            </div>
            <span class="text-xs font-semibold px-2.5 py-1 rounded-full inline-flex items-center gap-1.5" style="<?= $stStyle ?>"><i class="fas <?= $stIcon ?>" aria-hidden="true"></i><?= $ending ? 'Gekündigt' : $stLabel ?></span>
        </div>
        <div class="px-5 md:px-6 py-5 grid gap-4 sm:grid-cols-3 text-sm">
            <div><span class="block text-xs" style="color:var(--ds-muted)"><?= $ended ? 'Laufzeit' : 'Laufende Periode' ?></span><?= $periodText ?></div>
            <div><span class="block text-xs" style="color:var(--ds-muted)"><?= $ending ? 'Endet am' : ($abo['status'] === 'cancelled' ? 'Beendet am' : 'Nächste Abbuchung') ?></span>
                <?= $abo['status'] === 'cancelled' ? $date($abo['cancelled_at']) : $date($abo['next_billing_date']) ?></div>
            <div><span class="block text-xs" style="color:var(--ds-muted)">Ihr Hinweis</span><?= trim((string) $abo['customer_note']) !== '' ? nl2br(htmlspecialchars($abo['customer_note'])) : '–' ?></div>
        </div>
        <?php if (!empty($payments[$abo['id']])): ?>
            <div class="px-5 md:px-6 pb-5">
                <h3 class="text-sm font-semibold mb-1">Rechnungen</h3>
                <ul class="divide-y text-sm" style="border-color:var(--ds-border)">
                    <?php foreach ($payments[$abo['id']] as $p): ?>
                        <li class="flex flex-wrap items-center justify-between gap-x-4 py-1">
                            <span id="pay-<?= (int) $p['id'] ?>"><?= $date($p['paid_at']) ?> · <?= $euro($p['amount']) ?><?= $p['haben_invoice_number'] ? ' · Rechnung ' . htmlspecialchars($p['haben_invoice_number']) : '' ?></span>
                            <?php if ($link = usableReceiptLink($p['receipt_link'] ?? null)): ?>
                                <a href="<?= htmlspecialchars($link) ?>" class="font-semibold inline-flex items-center min-h-[44px]" style="color:var(--ds-navy-600)"
                                   aria-describedby="pay-<?= (int) $p['id'] ?>"><i class="fas fa-file-pdf mr-1" aria-hidden="true"></i>PDF</a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </article>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

<?php
/**
 * Domains im Kundenbereich: Bestellungen und Domains mit Status, Zahlung nach der Freigabe, Zurückziehen.
 * Verwaltung je Domain unter /dashboard/domains/manage; Ablauf in includes/domains.php.
 */
require_once __DIR__ . '/../../includes/domains.php';

$userId = (string) $_SESSION['user_id'];
$notice = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_protect();
    $id = (int) ($_POST['id'] ?? 0);
    if (($_POST['action'] ?? '') === 'pay') {
        $checkout = domainStartPayment($userId, $id);
        if ($checkout['success']) {
            header('Location: ' . $checkout['url']);
            exit;
        }
        $notice = ['error', $checkout['error'] === 'Diese Bestellung ist nicht zur Zahlung freigegeben.'
            ? $checkout['error'] : 'Die Zahlung ließ sich gerade nicht starten. Bitte versuchen Sie es in ein paar Minuten noch einmal.'];
        error_log('[Domains] Checkout ' . $id . ': ' . ($checkout['error'] ?? '?'));
    } elseif (($_POST['action'] ?? '') === 'withdraw') {
        $notice = domainWithdraw($userId, $id)
            ? ['success', 'Die Bestellung ist zurückgezogen. Es wurde nichts berechnet.']
            : ['error', 'Diese Bestellung lässt sich nicht mehr zurückziehen.'];
    }
}

$domains = domainsForUser($userId);
$payment = $_GET['payment'] ?? '';
if (!$notice && $payment === 'success') {
    $notice = ['success', 'Danke, die Zahlung ist angekommen. Die Registrierung startet gleich; den Stand sehen Sie hier.'];
} elseif (!$notice && $payment === 'cancelled') {
    $notice = ['info', 'Die Zahlung wurde abgebrochen, es wurde nichts abgebucht. Sie können sie unten jederzeit abschließen.'];
} elseif (!$notice && isset($_GET['ordered'])) {
    $notice = ['success', 'Danke für Ihre Bestellung. Ich prüfe sie und melde mich per Mail; danach können Sie hier bezahlen.'];
}
$tone = [
    'pending_approval' => 'ds-status--open', 'approved' => 'ds-status--warn', 'rejected' => 'ds-status--muted',
    'registering' => 'ds-status--open', 'failed' => 'ds-status--danger', 'active' => 'ds-status--ok',
    'past_due' => 'ds-status--warn', 'cancelled' => 'ds-status--muted',
];
$date = fn($d) => $d ? date('d.m.Y', strtotime((string) $d)) : null;

$pageTitle = 'Domains - Dohmeyer Systems';
ob_start();
?>

<header class="mb-6 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
    <div>
        <h1 class="font-display font-extrabold text-3xl">Domains</h1>
        <p class="text-[15px] mt-1" style="color:var(--ds-muted)">Bestellungen, Ihre Domains und deren Einstellungen.</p>
    </div>
    <a href="/domains#suche" class="ds-btn ds-btn--light ds-btn--sm self-start sm:self-auto">Domain suchen</a>
</header>

<?php if ($notice): [$kind, $text] = $notice; ?>
<div class="ds-alert ds-alert--<?= $kind ?> mb-5" role="<?= $kind === 'error' ? 'alert' : 'status' ?>"><i class="fas <?= $kind === 'error' ? 'fa-circle-exclamation' : ($kind === 'success' ? 'fa-circle-check' : 'fa-circle-info') ?> mt-0.5" aria-hidden="true"></i><span><?= htmlspecialchars($text) ?></span></div>
<?php endif; ?>

<?php if (!$domains): ?>
<div class="ds-card p-10 md:p-14 text-center">
    <span class="w-14 h-14 rounded-xl grid place-items-center mx-auto mb-4" style="background:var(--ds-navy-tint);color:var(--ds-navy-800)"><i class="fas fa-globe text-xl" aria-hidden="true"></i></span>
    <h2 class="font-display font-bold text-[21px]">Noch keine Domain</h2>
    <p class="text-[15px] mt-2 max-w-md mx-auto" style="color:var(--ds-muted)">Suchen Sie Ihre Wunschdomain oder ziehen Sie eine bestehende mit dem Auth-Code zu mir um.</p>
    <a href="/domains#suche" class="ds-btn ds-btn--navy mt-6">Domain suchen</a>
</div>
<?php else: ?>
<ul class="ds-card divide-y overflow-hidden" style="border-color:var(--ds-border)" aria-label="Domains">
    <?php foreach ($domains as $d):
        $status = $d['status'];
        $meta = [($d['action'] === 'transfer' ? 'Umzug' : 'Registrierung'), formatPrice((float) $d['yearly_price']) . ' / Jahr'];
        if ($status === 'active' && !empty($d['cancel_at_period_end'])) {
            $meta[] = 'gekündigt zum ' . ($date($d['current_period_end']) ?? 'Ende des Jahres');
        } elseif (in_array($status, ['active', 'past_due'], true) && $d['next_billing_date']) {
            $meta[] = 'nächste Abbuchung ' . $date($d['next_billing_date']);
        }
        $statusText = $status === 'active' && !empty($d['cancel_at_period_end']) ? 'Gekündigt' : domainStatusLabel($status);
    ?>
    <li class="px-5 sm:px-6 py-4 flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-6" style="border-color:var(--ds-border)">
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                <p class="font-semibold text-[15px] break-all"><?= htmlspecialchars($d['domain']) ?></p>
                <span class="ds-status <?= $tone[$status] ?? 'ds-status--muted' ?>"><?= htmlspecialchars($statusText) ?></span>
            </div>
            <p class="text-sm mt-1" style="color:var(--ds-muted)"><?= htmlspecialchars(implode(' · ', $meta)) ?></p>
            <?php if ($status === 'pending_approval'): ?>
            <p class="text-sm mt-1" style="color:var(--ds-muted)">Ich prüfe die Bestellung und melde mich per Mail. Bis dahin ist nichts bezahlt.</p>
            <?php elseif ($status === 'rejected' && $d['reject_reason']): ?>
            <p class="text-sm mt-1" style="color:var(--ds-muted)">Grund: <?= htmlspecialchars($d['reject_reason']) ?></p>
            <?php elseif (in_array($status, ['failed', 'registering'], true)): ?>
            <p class="text-sm mt-1" style="color:var(--ds-muted)">Bezahlt. Die Registrierung hakt gerade; ich kümmere mich darum und melde mich.</p>
            <?php endif; ?>
        </div>
        <div class="flex flex-wrap gap-2 self-start sm:self-auto shrink-0">
            <?php if ($status === 'approved'): ?>
            <form method="POST"><input type="hidden" name="action" value="pay"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                <button type="submit" class="ds-btn ds-btn--gold ds-btn--sm" aria-label="<?= htmlspecialchars($d['domain']) ?> bezahlen">Jetzt bezahlen</button></form>
            <?php endif; ?>
            <?php if (in_array($status, ['pending_approval', 'approved'], true)): ?>
            <form method="POST" onsubmit="return confirm('Bestellung von <?= htmlspecialchars($d['domain'], ENT_QUOTES) ?> zurückziehen?')"><input type="hidden" name="action" value="withdraw"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                <button type="submit" class="ds-btn ds-btn--light ds-btn--sm" aria-label="Bestellung von <?= htmlspecialchars($d['domain']) ?> zurückziehen">Zurückziehen</button></form>
            <?php endif; ?>
            <?php if (in_array($status, ['active', 'past_due'], true) && !empty($d['skrime_order_id'])): ?>
            <a href="/dashboard/domains/manage?id=<?= (int) $d['id'] ?>" class="ds-btn ds-btn--light ds-btn--sm" aria-label="<?= htmlspecialchars($d['domain']) ?> verwalten">Verwalten</a>
            <?php endif; ?>
        </div>
    </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

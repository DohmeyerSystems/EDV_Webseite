<?php
/**
 * Webspaces im Kundenbereich: Liste mit Status, Verwaltung je Webspace unter /dashboard/webspaces/manage
 */
if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

require_once __DIR__ . '/../../includes/customer-webspaces.php';

$db     = getDB();
$userId = $_SESSION['user_id'];

$subscriptions = [];
try {
    $subscriptions = $db->fetchAll("
        SELECT * FROM webspace_subscriptions WHERE user_id = ?
        ORDER BY FIELD(status, 'active', 'pending_payment', 'suspended', 'cancelled'), created_at DESC
    ", [$userId]);
} catch (\Exception $e) {
    // Tabelle fehlt, solange noch nie ein Webspace bestellt wurde (webspace-order.php legt sie an)
    error_log('Webspaces laden: ' . $e->getMessage());
}

$payment = $_GET['payment'] ?? '';
$active    = array_filter($subscriptions, fn($s) => $s['status'] === 'active');
$settingUp = array_filter($active, fn($s) => !webspaceIsReady($s));
$unpaid    = array_filter($subscriptions, fn($s) => $s['status'] === 'pending_payment');
$num = fn(int $n, string $one, string $many) => $n === 1 ? $one : $n . ' ' . $many;

$pageTitle = 'Webspaces - Dohmeyer Systems';
$pageDescription = 'Ihre Webspaces und Zugangsdaten';
ob_start();
?>

<header class="mb-6 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
    <div>
        <h1 class="font-display font-extrabold text-3xl">Webspaces</h1>
        <?php if ($subscriptions): ?>
        <p class="text-[15px] mt-1" style="color:var(--ds-muted)">
            <?= $active ? $num(count($active), 'Ein Webspace läuft', 'Webspaces laufen') : 'Noch kein Webspace läuft' ?><?php
            if ($settingUp): ?>, <?= $num(count($settingUp), 'einen richte', 'richte') ?> ich gerade ein<?php endif;
            if ($unpaid): ?>, <?= count($unpaid) === 1 ? 'bei einer Bestellung' : 'bei ' . count($unpaid) . ' Bestellungen' ?> fehlt noch die Zahlung<?php endif; ?>.
        </p>
        <?php endif; ?>
    </div>
    <?php if ($subscriptions): ?>
    <a href="/dashboard/webspaces/order" class="ds-btn ds-btn--light ds-btn--sm self-start sm:self-auto">Weiteren Webspace bestellen</a>
    <?php endif; ?>
</header>

<?php if ($payment === 'success'): ?>
<div class="ds-alert ds-alert--success mb-5" role="status"><i class="fas fa-circle-check mt-0.5" aria-hidden="true"></i><span>Danke, die Zahlung ist angekommen. Ich richte Ihren Webspace jetzt ein; die Zugangsdaten finden Sie danach hier.</span></div>
<?php elseif ($payment === 'cancelled'): ?>
<div class="ds-alert ds-alert--info mb-5" role="status"><i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i><span>Die Zahlung wurde abgebrochen, es wurde nichts abgebucht. Sie können sie unten jederzeit abschließen.</span></div>
<?php elseif (isset($_GET['cancelled'])): ?>
<div class="ds-alert ds-alert--success mb-5" role="status"><i class="fas fa-circle-check mt-0.5" aria-hidden="true"></i><span>Der Webspace ist gekündigt. Es wird nichts mehr abgebucht.</span></div>
<?php elseif (($_GET['error'] ?? '') === 'checkout'): ?>
<div class="ds-alert ds-alert--error mb-5" role="alert"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span>Die Zahlung ließ sich gerade nicht starten. Bitte versuchen Sie es in ein paar Minuten noch einmal.</span></div>
<?php endif; ?>

<?php if (!$subscriptions): ?>
<div class="ds-card p-10 md:p-14 text-center">
    <span class="w-14 h-14 rounded-xl grid place-items-center mx-auto mb-4" style="background:var(--ds-navy-tint);color:var(--ds-navy-800)"><i class="fas fa-server text-xl" aria-hidden="true"></i></span>
    <h2 class="font-display font-bold text-[21px]">Noch kein Webspace</h2>
    <p class="text-[15px] mt-2 max-w-md mx-auto" style="color:var(--ds-muted)">Ab <?= formatPrice(min(array_column(WEBSPACE_PACKAGES, 'price'))) ?> im Monat, mit Plesk, E-Mail und Datenbanken. Zugangsdaten und FTP finden Sie dann hier.</p>
    <a href="/dashboard/webspaces/order" class="ds-btn ds-btn--navy mt-6">Pakete ansehen</a>
</div>
<?php else: ?>
<ul class="ds-card divide-y overflow-hidden" style="border-color:var(--ds-border)" aria-label="Webspaces">
    <?php foreach ($subscriptions as $sub):
        [$statusText, $statusTone] = webspaceStatus($sub);
    ?>
    <li class="px-5 sm:px-6 py-4 flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-6" style="border-color:var(--ds-border)">
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                <p class="font-semibold text-[15px] break-all"><?= htmlspecialchars($sub['domain']) ?></p>
                <span class="ds-status <?= $statusTone ?>"><?= htmlspecialchars($statusText) ?></span>
            </div>
            <p class="text-sm mt-1" style="color:var(--ds-muted)"><?= htmlspecialchars(webspaceMeta($sub)) ?></p>
        </div>
        <?php if (in_array($sub['status'], ['active', 'suspended'], true)): ?>
        <a href="/dashboard/webspaces/manage?id=<?= (int) $sub['id'] ?>" class="ds-btn ds-btn--light ds-btn--sm self-start sm:self-auto shrink-0" aria-label="<?= htmlspecialchars($sub['domain']) ?> verwalten">Verwalten</a>
        <?php elseif ($sub['status'] === 'pending_payment'): ?>
        <form method="POST" action="/dashboard/webspaces/order" class="self-start sm:self-auto shrink-0">
            <input type="hidden" name="resume" value="<?= (int) $sub['id'] ?>">
            <button type="submit" class="ds-btn ds-btn--navy ds-btn--sm" aria-label="Zahlung für <?= htmlspecialchars($sub['domain']) ?> abschließen">Zahlung abschließen</button>
        </form>
        <?php endif; ?>
    </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

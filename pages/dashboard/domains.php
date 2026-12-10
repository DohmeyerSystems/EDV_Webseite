<?php
/**
 * Domains im Kundenbereich: Liste mit Status, Verwaltung je Domain unter /dashboard/domains/manage
 */
if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

require_once __DIR__ . '/../../includes/customer-domains.php';

$pageTitle = 'Domains - Dohmeyer Systems';
$pageDescription = 'Ihre Domains, DNS und Nameserver';

$db = getDB();
$domains = [];
$loadError = false;
try {
    $domains = $db->fetchAll("
        SELECT do.id, do.domain_name, COALESCE(do.tld, dt.tld) AS tld, do.status, do.order_type,
               do.expires_at, do.created_at
        FROM domain_orders do
        LEFT JOIN domain_tlds dt ON do.tld_id = dt.id
        WHERE do.user_id = ?
        ORDER BY FIELD(do.status, 'active', 'pending', 'processing', 'transfer_pending', 'expired', 'cancelled'), do.created_at DESC
    ", [$_SESSION['user_id']]);
} catch (Exception $e) {
    error_log('Domains laden: ' . $e->getMessage());
    $loadError = true;
}

$active = array_filter($domains, fn($d) => $d['status'] === 'active');
$expiring = array_filter($active, fn($d) => domainStatus($d)[1] === 'ds-status--warn');
$pending = array_filter($domains, fn($d) => in_array($d['status'], ['pending', 'processing', 'transfer_pending'], true));
$num = fn(int $n, string $one, string $many) => $n === 1 ? $one : $n . ' ' . $many;

ob_start();
?>

<header class="mb-6 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
    <div>
        <h1 class="font-display font-extrabold text-3xl">Domains</h1>
        <?php if ($domains): ?>
        <p class="text-[15px] mt-1" style="color:var(--ds-muted)">
            <?= $active ? $num(count($active), 'Eine Domain ist aktiv', 'Domains sind aktiv') : 'Noch keine Domain ist aktiv' ?><?php
            if ($expiring): ?>, <?= $num(count($expiring), 'eine läuft', 'laufen') ?> in den nächsten <?= DOMAIN_EXPIRY_WARN_DAYS ?> Tagen ab<?php endif;
            if ($pending): ?>, <?= $num(count($pending), 'eine wird', 'werden') ?> gerade eingerichtet<?php endif; ?>.
        </p>
        <?php endif; ?>
    </div>
    <?php if ($domains): ?>
    <a href="/domains" class="ds-btn ds-btn--light ds-btn--sm self-start sm:self-auto">Weitere Domain registrieren</a>
    <?php endif; ?>
</header>

<?php if ($loadError): ?>
<div class="ds-alert ds-alert--error mb-5" role="alert"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span>Ihre Domains lassen sich gerade nicht laden. Bitte versuchen Sie es in ein paar Minuten noch einmal.</span></div>
<?php elseif (!$domains): ?>
<div class="ds-card p-10 md:p-14 text-center">
    <span class="w-14 h-14 rounded-xl grid place-items-center mx-auto mb-4" style="background:var(--ds-navy-tint);color:var(--ds-navy-800)"><i class="fas fa-globe text-xl" aria-hidden="true"></i></span>
    <h2 class="font-display font-bold text-[21px]">Noch keine Domains</h2>
    <p class="text-[15px] mt-2 max-w-md mx-auto" style="color:var(--ds-muted)">Registrieren Sie eine Domain oder ziehen Sie eine bestehende zu mir um. DNS, Nameserver und Auth-Code verwalten Sie dann hier.</p>
    <a href="/domains" class="ds-btn ds-btn--navy mt-6">Domain suchen</a>
</div>
<?php else: ?>
<ul class="ds-card divide-y overflow-hidden" style="border-color:var(--ds-border)" aria-label="Domains">
    <?php foreach ($domains as $d):
        $full = $d['domain_name'] . $d['tld'];
        [$statusText, $statusTone] = domainStatus($d);
    ?>
    <li class="px-5 sm:px-6 py-4 flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-6" style="border-color:var(--ds-border)">
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                <p class="font-semibold text-[15px] break-all"><?= htmlspecialchars($full) ?></p>
                <span class="ds-status <?= $statusTone ?>"><?= htmlspecialchars($statusText) ?></span>
            </div>
            <p class="text-sm mt-1" style="color:var(--ds-muted)"><?= htmlspecialchars(domainMeta($d)) ?></p>
        </div>
        <?php if ($d['status'] === 'active'): ?>
        <a href="/dashboard/domain-manage?id=<?= (int) $d['id'] ?>" class="ds-btn ds-btn--light ds-btn--sm self-start sm:self-auto shrink-0" aria-label="<?= htmlspecialchars($full) ?> verwalten">Verwalten</a>
        <?php elseif ($statusTone === 'ds-status--danger'): ?>
        <a href="/ticket" class="text-sm font-semibold underline underline-offset-2 shrink-0" style="color:var(--ds-navy-600)">Verlängerung anfragen</a>
        <?php endif; ?>
    </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

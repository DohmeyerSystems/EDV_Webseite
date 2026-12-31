<?php
/**
 * Domain bestellen (Registrierung oder Umzug). Inhaberdaten kommen aus dem Konto, Telefon und Bundesland aus dem
 * Formular. Die Bestellung wartet auf meine Freigabe; bezahlt wird danach unter /dashboard/domains.
 */
require_once __DIR__ . '/../../includes/domains.php';

$userId = (string) $_SESSION['user_id'];
$in = [
    'domain'    => (string) ($_POST['domain'] ?? $_GET['domain'] ?? ''),
    'action'    => (($_POST['action'] ?? $_GET['action'] ?? 'register') === 'transfer') ? 'transfer' : 'register',
    'auth_code' => (string) ($_POST['auth_code'] ?? ''),
    'phone'     => (string) ($_POST['phone'] ?? ''),
    'state'     => (string) ($_POST['state'] ?? ''),
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_protect();
    $result = domainCreateOrder($userId, $in + ['accept_terms' => !empty($_POST['accept_terms']), 'accept_start' => !empty($_POST['accept_start'])]);
    if ($result['success']) {
        header('Location: /dashboard/domains?ordered=' . $result['id']);
        exit;
    }
    $errors = $result['errors'];
}

$owner = domainOwnerFromAccount($userId, $in['phone'], $in['state']);
$c = $owner['contact'];
$domain = SkrimeService::normalizeDomain($in['domain']);
$tlds = domainActiveTlds();
$price = $domain !== '' ? ($tlds[SkrimeService::tldOf($domain, array_keys($tlds))]['price_yearly'] ?? null) : null;
$fieldError = function (string $name) use ($errors) {
    if (empty($errors[$name])) return '';
    return '<p id="' . $name . '-error" class="ds-field-error"><i class="fas fa-circle-exclamation text-xs" aria-hidden="true"></i><span>' . htmlspecialchars($errors[$name]) . '</span></p>';
};
$invalid = fn(string $name) => !empty($errors[$name]) ? ' aria-invalid="true" aria-describedby="' . $name . '-error"' : '';

$pageTitle = 'Domain bestellen - Dohmeyer Systems';
ob_start();
?>

<header class="mb-6">
    <a href="/dashboard/domains" class="text-sm" style="color:var(--ds-muted)"><i class="fas fa-arrow-left text-xs" aria-hidden="true"></i> Domains</a>
    <h1 class="font-display font-extrabold text-3xl mt-2">Domain bestellen</h1>
    <p class="text-[15px] mt-1" style="color:var(--ds-muted)">Ich prüfe jede Bestellung. Bezahlt wird erst nach meiner Freigabe.</p>
</header>

<?php if ($errors): ?>
<div class="ds-alert ds-alert--error mb-5" role="alert"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span>Bitte prüfen Sie die markierten Angaben.</span></div>
<?php endif; ?>

<form method="POST" class="flex flex-col gap-5 max-w-3xl" novalidate>
    <section class="ds-card p-6 sm:p-7" aria-labelledby="domain-title">
        <fieldset>
            <legend id="domain-title" class="font-display font-bold text-[21px] mb-4">Domain</legend>
            <div class="grid gap-3 sm:grid-cols-2 mb-5">
                <label class="ds-choice" for="act-register">
                    <input type="radio" id="act-register" name="action" value="register" <?= $in['action'] === 'register' ? 'checked' : '' ?>>
                    <span><span class="block font-semibold text-[15px]">Neu registrieren</span><span class="block text-[13px]" style="color:var(--ds-muted)">Die Domain ist noch frei</span></span>
                </label>
                <label class="ds-choice" for="act-transfer">
                    <input type="radio" id="act-transfer" name="action" value="transfer" <?= $in['action'] === 'transfer' ? 'checked' : '' ?>>
                    <span><span class="block font-semibold text-[15px]">Zu mir umziehen</span><span class="block text-[13px]" style="color:var(--ds-muted)">Sie gehört Ihnen schon</span></span>
                </label>
            </div>
            <label for="domain" class="ds-label">Domain</label>
            <input type="text" id="domain" name="domain" value="<?= htmlspecialchars($domain ?: $in['domain']) ?>" placeholder="meinefirma.de" required
                   autocomplete="off" autocapitalize="none" spellcheck="false" inputmode="url" maxlength="253"<?= $invalid('domain') ?>>
            <?= $fieldError('domain') ?>
            <?php if ($price !== null): ?><p class="ds-hint mt-2"><?= formatPrice((float) $price) ?> im Jahr. <?= htmlspecialchars(priceTaxNote(false)) ?></p><?php endif; ?>
            <div id="field-auth" class="mt-4"<?= $in['action'] === 'transfer' ? '' : ' hidden' ?>>
                <label for="auth_code" class="ds-label">Auth-Code</label>
                <p id="auth_code-hint" class="ds-hint">Bekommen Sie bei Ihrem bisherigen Anbieter. Ich speichere ihn verschlüsselt und lösche ihn nach dem Umzug.</p>
                <input type="text" id="auth_code" name="auth_code" value="<?= htmlspecialchars($in['auth_code']) ?>" autocomplete="off" spellcheck="false" maxlength="64"<?= $invalid('auth_code') ?>>
                <?= $fieldError('auth_code') ?>
            </div>
        </fieldset>
    </section>

    <section class="ds-card p-6 sm:p-7" aria-labelledby="owner-title">
        <h2 id="owner-title" class="font-display font-bold text-[21px] mb-1">Inhaber</h2>
        <p class="text-sm mb-4" style="color:var(--ds-muted)">Die Domain wird auf diese Daten aus Ihrem Konto registriert. Ändern können Sie sie im <a href="/dashboard/profile" class="underline">Profil</a>.</p>
        <?php if ($owner['missing']): ?>
        <div class="ds-alert ds-alert--error mb-4" role="alert" id="owner-error"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i>
            <span>Im Konto fehlt: <?= htmlspecialchars(implode(', ', $owner['missing'])) ?>. <a href="/dashboard/profile" class="underline">Im Profil ergänzen</a></span></div>
        <?php endif; ?>
        <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-6 gap-y-1.5 text-[15px] mb-5">
            <?php if ($c['company'] !== ''): ?><dt style="color:var(--ds-muted)">Firma</dt><dd class="font-semibold"><?= htmlspecialchars($c['company']) ?></dd><?php endif; ?>
            <dt style="color:var(--ds-muted)">Name</dt><dd class="font-semibold"><?= htmlspecialchars(trim($c['firstname'] . ' ' . $c['lastname'])) ?: '–' ?></dd>
            <dt style="color:var(--ds-muted)">Anschrift</dt><dd class="font-semibold"><?= htmlspecialchars(trim($c['street'] . ' ' . $c['number'])) ?: '–' ?>, <?= htmlspecialchars(trim($c['postcode'] . ' ' . $c['city'])) ?: '–' ?>, <?= htmlspecialchars($c['country']) ?></dd>
            <dt style="color:var(--ds-muted)">E-Mail</dt><dd class="font-semibold break-all"><?= htmlspecialchars($c['email']) ?></dd>
        </dl>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="phone" class="ds-label">Telefon</label>
                <input type="tel" id="phone" name="phone" value="<?= htmlspecialchars($in['phone']) ?>" placeholder="+49 5074 123456" autocomplete="tel" required<?= $invalid('phone') ?>>
                <?= $fieldError('phone') ?>
            </div>
            <div>
                <label for="state" class="ds-label">Bundesland <span class="font-normal" style="color:var(--ds-muted)">(optional)</span></label>
                <input type="text" id="state" name="state" value="<?= htmlspecialchars($in['state']) ?>" placeholder="Niedersachsen" autocomplete="address-level1" maxlength="64">
            </div>
        </div>
        <p class="ds-hint mt-3">Name, Anschrift, E-Mail und Telefon gehen an meinen Partner Skrime und die Vergabestelle der Endung (bei .de die DENIC). Mehr in der <a href="/datenschutz" class="underline" target="_blank">Datenschutzerklärung</a>.</p>
    </section>

    <section class="ds-card p-6 sm:p-7 flex flex-col gap-4" aria-labelledby="sum-title">
        <h2 id="sum-title" class="font-display font-bold text-[21px]">Bestellen</h2>
        <?php foreach ([
            'accept_terms' => 'Ich akzeptiere die <a href="/agb" target="_blank" class="underline">AGB</a> und habe die <a href="/datenschutz" target="_blank" class="underline">Datenschutzerklärung</a> gelesen.',
            'accept_start' => 'Ich verlange ausdrücklich, dass Dohmeyer Systems vor Ende der <a href="/widerruf" target="_blank" class="underline">Widerrufsfrist</a> mit der Registrierung beginnt.
                Mir ist bekannt, dass eine registrierte Domain nicht zurückgegeben werden kann und ich bei einem Widerruf Wertersatz leiste.',
        ] as $name => $text): ?>
        <div>
            <label class="flex gap-2.5 items-start text-sm">
                <input type="checkbox" name="<?= $name ?>" value="1" required class="mt-1"<?= $invalid($name) ?> <?= !empty($_POST[$name]) ? 'checked' : '' ?>>
                <span><?= $text ?></span>
            </label>
            <div class="ml-[30px]"><?= $fieldError($name) ?></div>
        </div>
        <?php endforeach; ?>
        <button type="submit" class="ds-btn ds-btn--gold justify-center sm:self-start" <?= $owner['missing'] ? 'disabled' : '' ?>>
            Zahlungspflichtig bestellen <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
        </button>
        <p class="text-sm" style="color:var(--ds-muted)">Nach meiner Freigabe bekommen Sie eine Mail und bezahlen das erste Jahr hier im Kundenbereich über Stripe. Danach wird jährlich im Voraus abgebucht; kündigen können Sie jederzeit zum Ende des bezahlten Jahres.</p>
    </section>
</form>

<script>
(function () {
    var auth = document.getElementById('field-auth');
    document.querySelectorAll('input[name="action"]').forEach(function (r) {
        r.addEventListener('change', function () { auth.hidden = document.getElementById('act-transfer').checked === false; });
    });
})();
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

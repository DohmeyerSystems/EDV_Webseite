<?php
/**
 * Webspace bestellen: Paket und Adresse wählen, lokales Abo anlegen, dann Stripe Checkout (Modus subscription).
 * Angelegt und verlängert wird über den Webhook (includes/subscriptions.php, Typ webspace).
 * Mit resume=<id> wird die Zahlung einer abgebrochenen Bestellung neu gestartet.
 */
if (!isLoggedIn()) {
    header('Location: /login?redirect=/dashboard/webspaces/order');
    exit;
}

require_once __DIR__ . '/../../includes/products.php';
require_once __DIR__ . '/../../includes/subscriptions.php';
require_once __DIR__ . '/../../includes/customer-webspaces.php';

$db       = getDB();
$userId   = $_SESSION['user_id'];
$packages = WEBSPACE_PACKAGES;
$base     = WEBSPACE_SUBDOMAIN_BASE;

$billing = $db->fetch("SELECT * FROM user_billing_addresses WHERE user_id = ?", [$userId]);
// Ohne Anschrift kann Haben die Rechnung nicht festschreiben
$hasAddress = $billing && trim((string) $billing['street']) !== '' && trim((string) $billing['zip']) !== '' && trim((string) $billing['city']) !== '';

$error       = '';
$fieldErrors = [];
$selected    = $_POST['package'] ?? 'medium';
$domainType  = ($_POST['domain_type'] ?? 'subdomain') === 'own' ? 'own' : 'subdomain';
$prefix      = strtolower(trim((string) ($_POST['domain_prefix'] ?? '')));
$ownDomain   = strtolower(trim((string) ($_POST['domain_own'] ?? '')));

/** Stripe Checkout für ein lokales Abo starten; bei Erfolg weiter zu Stripe */
$startCheckout = function (int $subscriptionId): bool {
    $checkout = subscriptionStartCheckout('webspace', $subscriptionId);
    if ($checkout['success']) {
        header('Location: ' . $checkout['url']);
        exit;
    }
    error_log('[Webspace Order] Stripe Checkout fehlgeschlagen: ' . ($checkout['error'] ?? ''));
    return false;
};

// Abgebrochene Bestellung bezahlen (Knopf „Zahlung abschließen“ in der Liste)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resume'])) {
    $open = $db->fetch("SELECT id FROM webspace_subscriptions WHERE id = ? AND user_id = ? AND status = 'pending_payment'
                        AND stripe_subscription_id IS NULL", [(int) $_POST['resume'], $userId]);
    if ($open) {
        $startCheckout((int) $open['id']);
    }
    header('Location: /dashboard/webspaces' . ($open ? '?error=checkout' : ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $domain = $domainType === 'subdomain' ? $prefix . '.' . $base : $ownDomain;

    if (!isset($packages[$selected])) {
        $fieldErrors['package'] = 'Bitte wählen Sie ein Paket.';
    }
    if ($domainType === 'subdomain' && !preg_match('/^[a-z0-9][a-z0-9-]{1,30}$/', $prefix)) {
        $fieldErrors['domain_prefix'] = 'Bitte 2 bis 31 Zeichen: Buchstaben a–z, Ziffern und Bindestriche, nicht mit einem Bindestrich am Anfang.';
    }
    if ($domainType === 'own' && !preg_match('/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]\.[a-z]{2,}$/', $ownDomain)) {
        $fieldErrors['domain_own'] = 'Bitte geben Sie eine Domain wie meinedomain.de an, ohne https:// und ohne www.';
    }
    if (empty($_POST['accept_terms'])) {
        $fieldErrors['accept_terms'] = 'Bitte stimmen Sie den AGB zu.';
    }
    if (empty($_POST['accept_start'])) {
        $fieldErrors['accept_start'] = 'Ohne diese Bestätigung kann ich erst nach 14 Tagen anfangen. Bitte bestätigen Sie den früheren Beginn.';
    }

    if (!$fieldErrors) {
        // Eine Adresse gehört genau einem Webspace; unter der gemeinsamen Subdomain wäre sie sonst doppelt vergeben
        $taken = $db->fetch("
            SELECT id FROM webspace_subscriptions
            WHERE domain = ? AND (status IN ('active', 'suspended')
                OR (status = 'pending_payment' AND user_id <> ? AND created_at > NOW() - INTERVAL 1 DAY))
            LIMIT 1", [$domain, $userId]);
        if ($taken) {
            $fieldErrors[$domainType === 'subdomain' ? 'domain_prefix' : 'domain_own'] = 'Diese Adresse hat schon einen Webspace. Bitte wählen Sie eine andere.';
        }
    }

    if ($fieldErrors) {
        // Feldfehler stehen am Feld
    } elseif (!$hasAddress) {
        $error = 'Bitte hinterlegen Sie zuerst Ihre Rechnungsanschrift im Profil.';
    } elseif (!stripeConfigured()) {
        $error = 'Die Zahlung ist gerade nicht verfügbar. Bitte versuchen Sie es später noch einmal.';
    } else {
        $pkg = $packages[$selected];
        try {
            webspaceEnsureTables($db->getConnection());
            // Eine offene, nie bezahlte Bestellung derselben Adresse wiederverwenden statt eine zweite anzulegen
            $pending = $db->fetch("SELECT id FROM webspace_subscriptions WHERE user_id = ? AND domain = ? AND status = 'pending_payment'
                                   AND stripe_subscription_id IS NULL ORDER BY id DESC LIMIT 1", [$userId, $domain]);
            if ($pending) {
                $subscriptionId = (int) $pending['id'];
                $db->execute("UPDATE webspace_subscriptions SET package = ?, package_name = ?, monthly_price = ? WHERE id = ?",
                    [$selected, $pkg['name'], $pkg['price'], $subscriptionId]);
            } else {
                $db->execute("INSERT INTO webspace_subscriptions (user_id, package, package_name, domain, monthly_price) VALUES (?, ?, ?, ?, ?)",
                    [$userId, $selected, $pkg['name'], $domain, $pkg['price']]);
                $subscriptionId = (int) $db->lastInsertId();
            }
            $startCheckout($subscriptionId);
        } catch (\Exception $e) {
            error_log('[Webspace Order] ' . $e->getMessage());
        }
        $error = 'Die Zahlung ließ sich gerade nicht starten. Bitte versuchen Sie es in ein paar Minuten noch einmal.';
    }
}

$fieldError = function (string $name) use ($fieldErrors): string {
    return isset($fieldErrors[$name])
        ? '<p id="' . $name . '-error" class="ds-field-error"><i class="fas fa-circle-exclamation text-xs" aria-hidden="true"></i><span>' . htmlspecialchars($fieldErrors[$name]) . '</span></p>'
        : '';
};
$singular = ['Domains' => 'Domain', 'Subdomains' => 'Subdomain', 'Datenbanken' => 'Datenbank', 'E-Mail-Konten' => 'E-Mail-Konto', 'FTP-Zugänge' => 'FTP-Zugang'];

$pageTitle = 'Webspace bestellen - Dohmeyer Systems';
$pageDescription = 'Webspace mit Plesk bestellen';
ob_start();
?>

<header class="mb-6">
    <h1 class="font-display font-extrabold text-3xl">Webspace bestellen</h1>
    <p class="text-[15px] mt-1" style="color:var(--ds-muted)">
        <a href="/dashboard/webspaces" class="underline" style="color:var(--ds-ink)">Webspaces</a> · Monatlich im Voraus, jederzeit kündbar.
    </p>
</header>

<?php if ($error): ?>
<div class="ds-alert ds-alert--error mb-5 max-w-3xl" role="alert"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span><?= htmlspecialchars($error) ?></span></div>
<?php endif; ?>
<?php if (!$hasAddress): ?>
<div class="ds-alert ds-alert--info mb-5 max-w-3xl"><i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i>
    <span>Für die Rechnung brauche ich Ihre Anschrift. <a href="/dashboard/profile?return=%2Fdashboard%2Fwebspaces%2Forder#rechnungsanschrift" class="font-semibold underline">Anschrift ergänzen</a>, danach kommen Sie hierher zurück.</span>
</div>
<?php endif; ?>

<form method="POST" id="orderForm" class="flex flex-col gap-6 max-w-3xl" novalidate>
    <section class="ds-card p-6 sm:p-7" aria-labelledby="pkg-title">
        <fieldset>
            <legend id="pkg-title" class="font-display font-bold text-[21px] mb-4">Paket</legend>
            <div class="grid gap-3 sm:grid-cols-3">
                <?php foreach ($packages as $pkg): $id = 'pkg-' . $pkg['slug']; ?>
                <label class="ds-choice flex-col !gap-3" for="<?= $id ?>">
                    <span class="flex items-center justify-between gap-2 w-full">
                        <span class="flex items-center gap-2.5">
                            <input type="radio" id="<?= $id ?>" name="package" value="<?= $pkg['slug'] ?>" data-name="<?= htmlspecialchars($pkg['name']) ?>" data-price="<?= htmlspecialchars(formatPrice($pkg['price'])) ?>"
                                   <?= $selected === $pkg['slug'] ? 'checked' : '' ?>>
                            <span class="font-semibold text-[15px]"><?= htmlspecialchars($pkg['name']) ?></span>
                        </span>
                        <?php if ($pkg['popular']): ?><span class="ds-status">Meist gewählt</span><?php endif; ?>
                    </span>
                    <span><strong class="font-display text-2xl tabular-nums"><?= formatPrice($pkg['price']) ?></strong> <span class="text-[13px]" style="color:var(--ds-muted)">im Monat</span></span>
                    <span class="grid gap-1 text-[13px]" style="color:var(--ds-muted)">
                        <?php foreach (webspaceFeatures($pkg['slug']) as $label => $value):
                            $label = $value === '1' ? ($singular[$label] ?? $label) : $label;
                            $value = $value === 'unbegrenzt' ? 'unbegrenzt viele' : $value; ?>
                        <span><span class="tabular-nums font-semibold" style="color:var(--ds-ink)"><?= htmlspecialchars($value) ?></span> <?= $label ?></span>
                        <?php endforeach; ?>
                    </span>
                </label>
                <?php endforeach; ?>
            </div>
            <?= $fieldError('package') ?>
            <p class="ds-hint mt-3"><?= htmlspecialchars(priceTaxNote(false)) ?></p>
        </fieldset>
    </section>

    <section class="ds-card p-6 sm:p-7" aria-labelledby="addr-title">
        <fieldset>
            <legend id="addr-title" class="font-display font-bold text-[21px] mb-4">Adresse</legend>
            <div class="grid gap-3 sm:grid-cols-2 mb-5">
                <label class="ds-choice" for="type-subdomain">
                    <input type="radio" id="type-subdomain" name="domain_type" value="subdomain" <?= $domainType === 'subdomain' ? 'checked' : '' ?>>
                    <span class="min-w-0"><span class="block font-semibold text-[15px]">Subdomain von mir</span><span class="block text-[13px] break-words" style="color:var(--ds-muted)">name.<?= htmlspecialchars($base) ?>, sofort nutzbar</span></span>
                </label>
                <label class="ds-choice" for="type-own">
                    <input type="radio" id="type-own" name="domain_type" value="own" <?= $domainType === 'own' ? 'checked' : '' ?>>
                    <span class="min-w-0"><span class="block font-semibold text-[15px]">Eigene Domain</span><span class="block text-[13px]" style="color:var(--ds-muted)">z. B. meinedomain.de</span></span>
                </label>
            </div>

            <div id="field-subdomain"<?= $domainType === 'subdomain' ? '' : ' hidden' ?>>
                <label for="domain_prefix" class="ds-label">Name der Subdomain</label>
                <p id="domain_prefix-hint" class="ds-hint">Buchstaben a–z, Ziffern und Bindestriche.<span class="sm:hidden"> Die Adresse endet auf .<?= htmlspecialchars($base) ?>.</span></p>
                <!-- Anhang nur ab 640px neben dem Feld; schmal stünde er abgeschnitten daneben -->
                <div class="sm:flex sm:gap-2">
                    <input type="text" id="domain_prefix" name="domain_prefix" value="<?= htmlspecialchars($prefix) ?>" placeholder="meinshop" class="min-w-0"
                           autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="31" aria-describedby="domain_prefix-hint<?= isset($fieldErrors['domain_prefix']) ? ' domain_prefix-error' : '' ?>"<?= isset($fieldErrors['domain_prefix']) ? ' aria-invalid="true"' : '' ?>>
                    <span class="hidden sm:flex shrink-0 items-center px-3 text-[15px] rounded-lg border" style="color:var(--ds-muted);background:var(--ds-surface-alt);border-color:var(--ds-border-strong)" aria-hidden="true">.<?= htmlspecialchars($base) ?></span>
                </div>
                <?= $fieldError('domain_prefix') ?>
            </div>
            <div id="field-own"<?= $domainType === 'own' ? '' : ' hidden' ?>>
                <label for="domain_own" class="ds-label">Ihre Domain</label>
                <p id="domain_own-hint" class="ds-hint">Die Domain muss auf meine Nameserver zeigen. Verwalten können Sie sie danach in Plesk.</p>
                <input type="text" id="domain_own" name="domain_own" value="<?= htmlspecialchars($ownDomain) ?>" placeholder="meinedomain.de"
                       autocomplete="off" autocapitalize="none" spellcheck="false" inputmode="url" aria-describedby="domain_own-hint<?= isset($fieldErrors['domain_own']) ? ' domain_own-error' : '' ?>"<?= isset($fieldErrors['domain_own']) ? ' aria-invalid="true"' : '' ?>>
                <?= $fieldError('domain_own') ?>
            </div>
        </fieldset>
    </section>

    <section class="ds-card p-6 sm:p-7 flex flex-col gap-4" aria-labelledby="sum-title">
        <h2 id="sum-title" class="font-display font-bold text-[21px]">Zusammenfassung</h2>
        <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-6 gap-y-2 text-[15px]">
            <dt style="color:var(--ds-muted)">Paket</dt><dd class="font-semibold" id="sum-package">–</dd>
            <dt style="color:var(--ds-muted)">Adresse</dt><dd class="font-semibold break-all" id="sum-domain">–</dd>
            <dt style="color:var(--ds-muted)">Monatlich</dt><dd class="font-semibold tabular-nums" id="sum-price">–</dd>
        </dl>
        <?php foreach ([
            'accept_terms' => 'Ich akzeptiere die <a href="/agb" target="_blank" class="underline">AGB</a> und habe die <a href="/datenschutz" target="_blank" class="underline">Datenschutzerklärung</a> gelesen.',
            'accept_start' => 'Ich verlange ausdrücklich, dass Dohmeyer Systems vor Ende der <a href="/widerruf" target="_blank" class="underline">Widerrufsfrist</a> mit der Leistung beginnt.
                Mir ist bekannt, dass ich bei einem Widerruf für die bis dahin erbrachten Leistungen anteilig Wertersatz leiste.',
        ] as $name => $text): $err = $fieldErrors[$name] ?? ''; ?>
        <div>
            <label class="flex gap-2.5 items-start text-sm">
                <input type="checkbox" name="<?= $name ?>" value="1" required class="mt-1" aria-describedby="<?= $name ?>-error"
                       <?= $err ? 'aria-invalid="true"' : '' ?> <?= !empty($_POST[$name]) ? 'checked' : '' ?>>
                <span><?= $text ?></span>
            </label>
            <p id="<?= $name ?>-error" class="ds-field-error ml-[30px]" <?= $err ? '' : 'hidden' ?>><i class="fas fa-circle-exclamation text-xs" aria-hidden="true"></i><span><?= htmlspecialchars($err ?: ($name === 'accept_terms' ? 'Bitte stimmen Sie den AGB zu.' : 'Ohne diese Bestätigung kann ich erst nach 14 Tagen anfangen. Bitte bestätigen Sie den früheren Beginn.')) ?></span></p>
        </div>
        <?php endforeach; ?>
        <button type="submit" class="ds-btn ds-btn--gold justify-center sm:self-start" <?= $hasAddress ? '' : 'disabled' ?>>
            Zahlungspflichtig bestellen – weiter zu Stripe <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
        </button>
        <p class="text-sm" style="color:var(--ds-muted)">Die erste Abbuchung erfolgt heute, danach jeden Monat im Voraus. Nach der Zahlung richte ich den Webspace ein; die Zugangsdaten finden Sie dann unter Webspaces. Kündigen können Sie dort jederzeit.</p>
    </section>
</form>

<script>
(function () {
    var form = document.getElementById('orderForm');
    var base = <?= json_encode($base) ?>;
    var $ = function (id) { return document.getElementById(id); };
    var type = function () { return form.querySelector('input[name="domain_type"]:checked').value; };

    function update() {
        var own = type() === 'own';
        $('field-subdomain').hidden = own;
        $('field-own').hidden = !own;
        var pkg = form.querySelector('input[name="package"]:checked');
        var prefix = $('domain_prefix').value.trim().toLowerCase();
        $('sum-package').textContent = pkg ? pkg.dataset.name : '–';
        $('sum-price').textContent = pkg ? pkg.dataset.price : '–';
        $('sum-domain').textContent = (own ? $('domain_own').value.trim().toLowerCase() : (prefix ? prefix + '.' + base : '')) || '–';
    }
    form.addEventListener('change', update);
    form.addEventListener('input', update);
    update();

    // Fehlende Häkchen: Fehler unter dem Häkchen zeigen und dorthin springen, statt der Browser-Blase
    form.addEventListener('submit', function (e) {
        var first = null;
        form.querySelectorAll('input[type="checkbox"][required]').forEach(function (box) {
            var missing = !box.checked;
            $(box.getAttribute('aria-describedby')).hidden = !missing;
            if (missing) { box.setAttribute('aria-invalid', 'true'); first = first || box; } else { box.removeAttribute('aria-invalid'); }
        });
        if (first) { e.preventDefault(); first.focus(); }
    });
})();
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

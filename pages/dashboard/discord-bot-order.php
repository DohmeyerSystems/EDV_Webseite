<?php
/**
 * Discord-Bot bestellen: Plan, Name und Sprache, danach Stripe Checkout fürs Monatsabo
 */
require_once __DIR__ . '/../../includes/customer-bots.php';

if (!isLoggedIn()) {
    header('Location: /login?redirect=/dashboard/discord-bots/order');
    exit;
}

$db = getDB();
$userId = $_SESSION['user_id'];
$languages = ['nodejs' => ['Node.js', 'discord.js', 'fab fa-node-js'], 'python' => ['Python', 'discord.py', 'fab fa-python'], 'java' => ['Java', 'JDA', 'fab fa-java']];

$plans = $db->query("SELECT * FROM discord_bot_plans WHERE is_active = 1 ORDER BY sort_order ASC, monthly_price ASC")->fetchAll(PDO::FETCH_ASSOC);
foreach ($plans as &$plan) {
    $plan['langs'] = array_values(array_intersect(json_decode($plan['supported_languages'] ?? '[]', true) ?: [], array_keys($languages)));
}
unset($plan);

$error = '';
$errorField = '';
$selectedId = (int) ($_POST['plan_id'] ?? 0);
if (!$selectedId && !empty($_GET['plan'])) {
    foreach ($plans as $plan) {
        if (($plan['slug'] ?? '') === $_GET['plan']) {
            $selectedId = (int) $plan['id'];
        }
    }
}
if (!$selectedId && $plans) {
    $selectedId = (int) $plans[min(1, count($plans) - 1)]['id'];   // mittlerer Plan vorgewählt, passt für die meisten Bots
}
$botName = trim($_POST['bot_name'] ?? '');
$billing = $db->fetch("SELECT street, zip, city FROM user_billing_addresses WHERE user_id = ?", [$userId]);
$hasAddress = $billing && trim((string) $billing['street']) !== '' && trim((string) $billing['zip']) !== '' && trim((string) $billing['city']) !== '';
$language = $_POST['language'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $plan = null;
    foreach ($plans as $p) {
        if ((int) $p['id'] === $selectedId) {
            $plan = $p;
        }
    }
    if (!$plan) {
        [$error, $errorField] = ['Bitte wählen Sie einen Plan.', 'plan'];
    } elseif (mb_strlen($botName) < 3 || mb_strlen($botName) > 50) {
        [$error, $errorField] = ['Der Name braucht 3 bis 50 Zeichen.', 'bot_name'];
    } elseif (!in_array($language, $plan['langs'], true)) {
        [$error, $errorField] = ['Diese Sprache gibt es im Plan ' . $plan['name'] . ' nicht. Bitte wählen Sie eine andere.', 'language'];
    } elseif (empty($_POST['accept_terms'])) {
        [$error, $errorField] = ['Bitte stimmen Sie den AGB zu.', 'accept_terms'];
    } elseif (empty($_POST['accept_start'])) {
        [$error, $errorField] = ['Ohne diese Bestätigung kann ich erst nach 14 Tagen anfangen. Bitte bestätigen Sie den früheren Beginn.', 'accept_start'];
    } elseif (!$hasAddress) {
        $error = 'Bitte hinterlegen Sie zuerst Ihre Rechnungsanschrift im Profil.';
    } else {
        try {
            $db->query("INSERT INTO discord_bot_servers (user_id, plan_id, name, language, status, created_at) VALUES (?, ?, ?, ?, 'pending', NOW())",
                [$userId, $plan['id'], $botName, $language]);
            $serverId = $db->lastInsertId();
            $db->query("INSERT INTO discord_bot_subscriptions (user_id, server_id, plan_id, status, amount, billing_cycle, created_at) VALUES (?, ?, ?, 'pending', ?, 'monthly', NOW())",
                [$userId, $serverId, $plan['id'], $plan['monthly_price']]);
            $subscriptionId = $db->lastInsertId();
            $db->query("UPDATE discord_bot_servers SET subscription_id = ? WHERE id = ?", [$subscriptionId, $serverId]);

            // Abo über Stripe Billing: Checkout, danach bucht Stripe monatlich ab
            require_once __DIR__ . '/../../includes/subscriptions.php';
            $checkout = subscriptionStartCheckout('discord_bot', (int) $subscriptionId);
            if ($checkout['success']) {
                header('Location: ' . $checkout['url']);
                exit;
            }
            error_log('Discord-Bot bestellen: Stripe Checkout fehlgeschlagen: ' . $checkout['error']);
            // Ohne Zahlung bleibt nichts liegen: angelegte Zeilen wieder entfernen
            $db->query("DELETE FROM discord_bot_subscriptions WHERE id = ? AND status = 'pending'", [$subscriptionId]);
            $db->query("DELETE FROM discord_bot_servers WHERE id = ? AND status = 'pending'", [$serverId]);
            $error = 'Die Zahlung lässt sich gerade nicht starten. Bitte versuchen Sie es in ein paar Minuten noch einmal.';
        } catch (Exception $e) {
            error_log('Discord-Bot bestellen: ' . $e->getMessage());
            $error = 'Das hat nicht geklappt. Bitte versuchen Sie es noch einmal.';
        }
    }
}

$pageTitle = 'Discord-Bot bestellen - Dohmeyer Systems';
$pageDescription = 'Discord-Bot-Hosting bestellen';
$invalid = fn(string $field) => $errorField === $field ? ' aria-invalid="true" aria-describedby="order-error"' : '';

ob_start();
?>

<header class="mb-6">
    <h1 class="font-display font-extrabold text-3xl">Discord-Bot bestellen</h1>
    <p class="text-[15px] mt-1 max-w-2xl" style="color:var(--ds-muted)">Ihr Bot läuft rund um die Uhr auf meinem Server. Sie bezahlen monatlich und können zum Ende jedes Monats kündigen.</p>
</header>

<?php if (!$plans): ?>
<div class="ds-alert ds-alert--info max-w-3xl"><i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i><span>Gerade kann ich keine neuen Bots anbieten. Schreiben Sie mir ein <a href="/ticket" class="underline">Ticket</a>, dann melde ich mich, sobald wieder Platz ist.</span></div>
<?php else: ?>

<?php if (!$hasAddress): ?>
<div class="ds-alert ds-alert--info mb-5 max-w-4xl"><i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i><span>Für die Rechnung brauche ich Ihre Anschrift. <a href="/dashboard/profile?return=%2Fdashboard%2Fdiscord-bots%2Forder#rechnungsanschrift" class="font-semibold underline">Anschrift ergänzen</a>, danach kommen Sie hierher zurück.</span></div>
<?php endif; ?>
<?php if ($error): ?>
<div id="order-error" class="ds-alert ds-alert--error mb-5 max-w-4xl" role="alert" tabindex="-1"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span><?= htmlspecialchars($error) ?></span></div>
<?php endif; ?>

<form method="POST" class="ds-card p-6 sm:p-7 max-w-4xl flex flex-col gap-8" novalidate>
    <fieldset>
        <legend class="font-display font-bold text-[21px] mb-4">Plan</legend>
        <div class="grid gap-3 md:grid-cols-3">
            <?php foreach ($plans as $plan): $features = json_decode($plan['features'] ?? '[]', true) ?: []; ?>
            <label class="ds-choice" for="plan-<?= (int) $plan['id'] ?>">
                <input type="radio" id="plan-<?= (int) $plan['id'] ?>" name="plan_id" value="<?= (int) $plan['id'] ?>" required
                       data-name="<?= htmlspecialchars($plan['name']) ?>" data-price="<?= htmlspecialchars(formatPrice($plan['monthly_price'])) ?>"
                       data-langs="<?= htmlspecialchars(implode(' ', $plan['langs'])) ?>"<?= (int) $plan['id'] === $selectedId ? ' checked' : '' ?><?= $invalid('plan') ?>>
                <span class="min-w-0">
                    <span class="block font-semibold text-[15px]"><?= htmlspecialchars($plan['name']) ?></span>
                    <span class="block mt-1"><span class="font-display font-extrabold text-2xl tabular-nums"><?= formatPrice($plan['monthly_price']) ?></span> <span class="text-[13px]" style="color:var(--ds-muted)">im Monat</span></span>
                    <span class="block text-[13px] mt-2" style="color:var(--ds-muted)"><?= botSize((int) $plan['ram_mb']) ?> RAM · <?= (int) $plan['cpu_percent'] ?> % CPU · <?= botSize((int) $plan['disk_mb']) ?> Speicher</span>
                    <?php if ($features): ?>
                    <span class="flex flex-col gap-1 mt-2 text-[13px]">
                        <?php foreach (array_slice($features, 0, 3) as $f): ?>
                        <span class="flex gap-2"><i class="fas fa-check ds-check mt-0.5" aria-hidden="true"></i><?= htmlspecialchars($f) ?></span>
                        <?php endforeach; ?>
                    </span>
                    <?php endif; ?>
                </span>
            </label>
            <?php endforeach; ?>
        </div>
    </fieldset>

    <div class="max-w-md">
        <label for="bot_name" class="block font-display font-bold text-[21px] mb-1">Name</label>
        <p id="bot-name-hint" class="ds-hint">So heißt der Bot hier und im Panel, nicht in Discord. 3 bis 50 Zeichen.</p>
        <input type="text" id="bot_name" name="bot_name" value="<?= htmlspecialchars($botName) ?>" required minlength="3" maxlength="50"
               placeholder="z. B. Musikbot" autocomplete="off" aria-describedby="bot-name-hint"<?= $errorField === 'bot_name' ? ' aria-invalid="true"' : '' ?>>
    </div>

    <fieldset>
        <legend class="font-display font-bold text-[21px] mb-1">Sprache</legend>
        <p class="ds-hint">In dieser Sprache ist Ihr Bot geschrieben. Wechseln geht später nur mit einem neuen Bot.</p>
        <div class="grid gap-3 sm:grid-cols-3">
            <?php foreach ($languages as $key => [$label, $lib, $icon]): ?>
            <label class="ds-choice" for="lang-<?= $key ?>" data-lang="<?= $key ?>">
                <input type="radio" id="lang-<?= $key ?>" name="language" value="<?= $key ?>" required<?= $language === $key ? ' checked' : '' ?><?= $invalid('language') ?>>
                <span class="min-w-0">
                    <span class="block font-semibold text-[15px]"><i class="<?= $icon ?> mr-1.5" aria-hidden="true"></i><?= $label ?></span>
                    <span class="block text-[13px] mt-0.5" style="color:var(--ds-muted)" data-lang-note><?= $lib ?></span>
                </span>
            </label>
            <?php endforeach; ?>
        </div>
    </fieldset>

    <div class="pt-6 flex flex-col gap-4" style="border-top:1px solid var(--ds-border)">
        <p class="text-[15px]" id="order-summary" aria-live="polite"></p>
        <?php foreach ([
            'accept_terms' => 'Ich akzeptiere die <a href="/agb" target="_blank" class="underline">AGB</a> und habe die <a href="/datenschutz" target="_blank" class="underline">Datenschutzerklärung</a> gelesen.',
            'accept_start' => 'Ich verlange ausdrücklich, dass Dohmeyer Systems vor Ende der <a href="/widerruf" target="_blank" class="underline">Widerrufsfrist</a> mit der Leistung beginnt. Mir ist bekannt, dass ich bei einem Widerruf für die bis dahin erbrachten Leistungen anteilig Wertersatz leiste.',
        ] as $name => $text): ?>
        <label class="flex gap-2.5 items-start text-sm">
            <input type="checkbox" name="<?= $name ?>" value="1" required class="mt-1"<?= !empty($_POST[$name]) ? ' checked' : '' ?><?= $invalid($name) ?>>
            <span><?= $text ?></span>
        </label>
        <?php endforeach; ?>
        <button type="submit" class="ds-btn ds-btn--gold justify-center sm:self-start"<?= $hasAddress ? '' : ' disabled' ?>>Zahlungspflichtig bestellen – weiter zu Stripe <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i></button>
        <p class="text-sm" style="color:var(--ds-muted)">Die erste Abbuchung erfolgt heute, danach jeden Monat im Voraus. Nach der Zahlung richte ich den Bot ein; die Zugangsdaten finden Sie dann unter Discord-Bots. <?= htmlspecialchars(priceTaxNote(false)) ?></p>
    </div>
</form>

<script>
(function () {
    var form = document.querySelector('form.ds-card');
    var notes = {};
    form.querySelectorAll('[data-lang]').forEach(function (l) { notes[l.dataset.lang] = l.querySelector('[data-lang-note]').textContent; });
    function update() {
        var plan = form.querySelector('[name="plan_id"]:checked');
        if (!plan) return;
        var langs = plan.dataset.langs.split(' ');
        form.querySelectorAll('[data-lang]').forEach(function (label) {
            var input = label.querySelector('input'), ok = langs.indexOf(label.dataset.lang) !== -1;
            input.disabled = !ok;
            if (!ok) input.checked = false;
            label.style.opacity = ok ? '' : '.55';
            label.querySelector('[data-lang-note]').textContent = ok ? notes[label.dataset.lang] : 'Nicht im Plan ' + plan.dataset.name;
        });
        if (!form.querySelector('[name="language"]:checked')) {
            var first = form.querySelector('[name="language"]:not(:disabled)');
            if (first) first.checked = true;
        }
        document.getElementById('order-summary').innerHTML = '';
        var strong = document.createElement('strong');
        strong.textContent = plan.dataset.name + ', ' + plan.dataset.price + ' im Monat';
        document.getElementById('order-summary').append(strong, ', monatlich kündbar.');
    }
    form.addEventListener('change', function (e) { if (e.target.name === 'plan_id') update(); });
    update();
    var err = document.getElementById('order-error');
    if (err) err.focus();
})();
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

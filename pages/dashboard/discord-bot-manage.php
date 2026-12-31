<?php
/**
 * Discord-Bot verwalten: Abo, Panel-Zugang, Planwechsel und Zahlungen; Aktionen über api/discord-bot-subscription.php
 */
require_once __DIR__ . '/../../includes/customer-bots.php';

if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$db = getDB();
$userId = $_SESSION['user_id'];
$serverId = (int) ($_GET['id'] ?? 0);

$server = $serverId ? $db->query("
    SELECT dbs.*, dbp.name AS plan_name, dbp.ram_mb, dbp.cpu_percent, dbp.disk_mb, dbp.monthly_price,
           dbsub.status AS subscription_status, dbsub.current_period_start AS start_date,
           dbsub.next_billing_date, dbsub.cancelled_at, dbsub.stripe_subscription_id,
           pp.name AS pending_plan_name, pp.monthly_price AS pending_plan_price
    FROM discord_bot_servers dbs
    JOIN discord_bot_plans dbp ON dbs.plan_id = dbp.id
    LEFT JOIN discord_bot_subscriptions dbsub ON dbs.subscription_id = dbsub.id
    LEFT JOIN discord_bot_plans pp ON dbs.pending_plan_id = pp.id
    WHERE dbs.id = ? AND dbs.user_id = ?
", [$serverId, $userId])->fetch(PDO::FETCH_ASSOC) : null;

if (!$server) {
    header('Location: /dashboard/discord-bots');
    exit;
}

$payments = $server['subscription_id'] ? $db->query("
    SELECT amount, status, receipt_link, haben_invoice_number, COALESCE(paid_at, created_at) AS date
    FROM discord_bot_payments WHERE subscription_id = ? ORDER BY created_at DESC LIMIT 12
", [$server['subscription_id']])->fetchAll(PDO::FETCH_ASSOC) : [];

$plans = $db->query("SELECT * FROM discord_bot_plans WHERE is_active = 1 ORDER BY monthly_price ASC")->fetchAll(PDO::FETCH_ASSOC);

$credentials = $server['pterodactyl_user_id']
    ? $db->query("SELECT pterodactyl_username, pterodactyl_password, password_visible FROM pterodactyl_users WHERE pterodactyl_user_id = ?", [$server['pterodactyl_user_id']])->fetch(PDO::FETCH_ASSOC)
    : null;
if ($credentials) {
    require_once __DIR__ . '/../../includes/secret-box.php';
    $credentials['pterodactyl_password'] = secretOpen($credentials['pterodactyl_password']);
}

$overdue = botDaysOverdue($server['next_billing_date']);
$status = $server['subscription_status'] ?? 'pending';
$isActive = $status === 'active' && !$server['cancelled_at'];
$isCancelled = (bool) $server['cancelled_at'];
$identifier = $server['pterodactyl_server_identifier'];
$nextDate = $server['next_billing_date'] ? formatDate($server['next_billing_date']) : null;
$daysToBilling = $server['next_billing_date'] ? (int) floor((strtotime($server['next_billing_date']) - strtotime('today')) / 86400) : null;

if ($overdue > 0) {
    [$chipText, $chipTone] = ['Zahlung offen', 'ds-status--danger'];
} elseif ($isCancelled) {
    [$chipText, $chipTone] = [$nextDate ? 'Gekündigt zum ' . $nextDate : 'Gekündigt', 'ds-status--muted'];
} else {
    [$chipText, $chipTone] = ['active' => ['Aktiv', 'ds-status--ok'], 'pending' => ['Wird eingerichtet', 'ds-status--open'], 'expired' => ['Abgelaufen', 'ds-status--danger']][$status] ?? [ucfirst($status), 'ds-status--muted'];
}

/** Anteiliger Betrag beim Upgrade, nur als Schätzung: Stripe rechnet sekundengenau */
$prorate = function (array $plan) use ($server): float {
    if (!$server['next_billing_date'] || !$server['start_date']) {
        return 0;
    }
    $total = max(1, (strtotime($server['next_billing_date']) - strtotime($server['start_date'])) / 86400);
    $left = max(0, (strtotime($server['next_billing_date']) - time()) / 86400);
    return round(max(0, ($plan['monthly_price'] - $server['monthly_price']) * min(1, $left / $total)), 2);
};

$pageTitle = $server['name'] . ' - Discord-Bots';
$pageDescription = 'Abo, Panel-Zugang und Zahlungen Ihres Discord-Bots';

ob_start();
?>

<header class="mb-6 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
    <div class="min-w-0">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
            <h1 class="font-display font-extrabold text-3xl break-words"><?= htmlspecialchars($server['name']) ?></h1>
            <span class="ds-status <?= $chipTone ?>"><?= htmlspecialchars($chipText) ?></span>
        </div>
        <p class="text-[15px] mt-1" style="color:var(--ds-muted)">
            <a href="/dashboard/discord-bots" class="underline" style="color:var(--ds-ink)">Discord-Bots</a> · <?= htmlspecialchars($server['plan_name'] . ' · ' . botLanguage($server['language'])) ?>
        </p>
    </div>
    <?php if ($identifier && !$overdue && botPanelUrl()): ?>
    <a href="<?= htmlspecialchars(botPanelUrl($identifier)) ?>" target="_blank" rel="noopener" class="ds-btn ds-btn--light ds-btn--sm self-start sm:self-auto">Im Panel öffnen <i class="fas fa-arrow-up-right-from-square text-xs" aria-hidden="true"></i></a>
    <?php endif; ?>
</header>

<div id="bot-status" class="ds-alert mb-5" role="status" hidden><i class="fas mt-0.5" aria-hidden="true"></i><span></span></div>

<?php if ($overdue > 0): ?>
<div id="zahlung" class="ds-alert ds-alert--error mb-5 flex-col sm:flex-row sm:items-center" tabindex="-1">
    <span class="flex gap-3 flex-1"><i class="fas fa-lock mt-1" aria-hidden="true"></i><span>Die Zahlung vom <?= $nextDate ?> ist offen. Bis sie da ist, sind Start, Stopp und Panel gesperrt; Ihre Dateien bleiben erhalten.</span></span>
    <?php if ($server['stripe_subscription_id']): // Stripe versucht offene Rechnungen erneut; im Portal bezahlt der Kunde sie oder tauscht die Karte ?>
    <a href="/api/stripe-portal.php?return=bots" class="ds-btn ds-btn--gold ds-btn--sm shrink-0">Jetzt bezahlen (<?= formatPrice($server['monthly_price']) ?>)</a>
    <?php else: ?>
    <button type="button" class="ds-btn ds-btn--gold ds-btn--sm shrink-0" data-action="renew">Jetzt bezahlen (<?= formatPrice($server['monthly_price']) ?>)</button>
    <?php endif; ?>
</div>
<?php elseif ($isCancelled): ?>
<div class="ds-alert ds-alert--info mb-5 flex-col sm:flex-row sm:items-center">
    <span class="flex gap-3 flex-1"><i class="fas fa-circle-info mt-1" aria-hidden="true"></i><span>Sie haben gekündigt. Der Bot läuft <?= $nextDate ? 'bis zum ' . $nextDate : 'bis zum Ende des bezahlten Monats' ?>, danach schalte ich ihn ab.</span></span>
    <button type="button" class="ds-btn ds-btn--light ds-btn--sm shrink-0" data-action="renew">Kündigung zurücknehmen</button>
</div>
<?php endif; ?>
<?php if ($server['pending_plan_name'] && !$isCancelled): ?>
<div class="ds-alert ds-alert--info mb-5"><i class="fas fa-calendar mt-0.5" aria-hidden="true"></i><span>Ab dem <?= $server['plan_change_at'] ? formatDate($server['plan_change_at']) : $nextDate ?> läuft der Bot im Plan <?= htmlspecialchars($server['pending_plan_name']) ?> für <?= formatPrice($server['pending_plan_price']) ?> im Monat.</span></div>
<?php endif; ?>

<div class="grid gap-6 lg:grid-cols-2 items-start">
    <section class="ds-card p-6 sm:p-7" aria-labelledby="abo-title">
        <h2 id="abo-title" class="font-display font-bold text-[21px]">Abo</h2>
        <dl class="mt-4 grid sm:grid-cols-[auto_minmax(0,1fr)] gap-x-6 sm:gap-y-3 text-[15px] [&>dt]:text-[13px] sm:[&>dt]:text-[15px] [&>dd]:mb-3 sm:[&>dd]:mb-0">
            <dt style="color:var(--ds-muted)">Preis</dt>
            <dd class="tabular-nums"><?= formatPrice($server['monthly_price']) ?> im Monat</dd>
            <?php if ($nextDate): ?>
            <dt style="color:var(--ds-muted)"><?= $overdue ? 'Offen seit' : ($isCancelled ? 'Läuft bis' : 'Nächste Abbuchung') ?></dt>
            <dd class="tabular-nums"><?= $nextDate ?><?php if (!$overdue && $daysToBilling !== null && $daysToBilling >= 0): ?> <span style="color:var(--ds-muted)">(<?= $daysToBilling === 0 ? 'heute' : ($daysToBilling === 1 ? 'morgen' : 'in ' . $daysToBilling . ' Tagen') ?>)</span><?php endif; ?></dd>
            <?php endif; ?>
            <dt style="color:var(--ds-muted)">Leistung</dt>
            <dd><?= botSize((int) $server['ram_mb']) ?> RAM · <?= (int) $server['cpu_percent'] ?> % CPU · <?= botSize((int) $server['disk_mb']) ?> Speicher</dd>
            <?php if ($server['ip_address'] && $server['port']): ?>
            <dt style="color:var(--ds-muted)">Adresse</dt>
            <dd class="font-mono break-all"><?= htmlspecialchars($server['ip_address'] . ':' . $server['port']) ?></dd>
            <?php endif; ?>
            <?php if ($identifier): ?>
            <dt style="color:var(--ds-muted)">Server-ID</dt>
            <dd class="font-mono break-all"><?= htmlspecialchars($identifier) ?></dd>
            <?php endif; ?>
        </dl>
        <?php if ($isActive && !$overdue): ?>
        <div class="mt-6 pt-5" style="border-top:1px solid var(--ds-border)">
            <button type="button" class="ds-btn ds-btn--danger ds-btn--sm" data-action="cancel">Abo kündigen</button>
            <p class="text-[13px] mt-2" style="color:var(--ds-muted)">Der Bot läuft bis zum Ende des bezahlten Monats weiter.</p>
        </div>
        <?php endif; ?>
    </section>

    <?php if ($credentials && $identifier && botPanelUrl() && !$overdue): // gesperrt: Pterodactyl sperrt den Server, Zugangsdaten helfen dann nicht ?>
    <section class="ds-card p-6 sm:p-7" aria-labelledby="panel-title">
        <h2 id="panel-title" class="font-display font-bold text-[21px]">Zugang zum Panel</h2>
        <p class="text-[15px] mt-1" style="color:var(--ds-muted)">Im Panel starten und stoppen Sie den Bot, laden Dateien hoch und sehen die Konsole.</p>
        <div class="mt-5 flex flex-col gap-4">
            <div>
                <label for="panel-url" class="ds-label">Adresse</label>
                <div class="flex gap-2">
                    <input type="text" id="panel-url" value="<?= htmlspecialchars(botPanelUrl()) ?>" readonly class="font-mono">
                    <button type="button" class="ds-icon-btn shrink-0" data-copy="panel-url" aria-label="Adresse kopieren"><i class="fas fa-copy" aria-hidden="true"></i></button>
                </div>
            </div>
            <div>
                <label for="panel-user" class="ds-label">Benutzername</label>
                <div class="flex gap-2">
                    <input type="text" id="panel-user" value="<?= htmlspecialchars($credentials['pterodactyl_username']) ?>" readonly class="font-mono">
                    <button type="button" class="ds-icon-btn shrink-0" data-copy="panel-user" aria-label="Benutzername kopieren"><i class="fas fa-copy" aria-hidden="true"></i></button>
                </div>
            </div>
            <?php if (!empty($credentials['pterodactyl_password']) && ($credentials['password_visible'] ?? 1)): ?>
            <div>
                <label for="panel-pass" class="ds-label">Passwort</label>
                <div class="flex gap-2">
                    <input type="password" id="panel-pass" value="<?= htmlspecialchars($credentials['pterodactyl_password']) ?>" readonly class="font-mono">
                    <button type="button" class="ds-icon-btn shrink-0" data-reveal="panel-pass" aria-label="Passwort zeigen" aria-pressed="false"><i class="fas fa-eye" aria-hidden="true"></i></button>
                    <button type="button" class="ds-icon-btn shrink-0" data-copy="panel-pass" aria-label="Passwort kopieren"><i class="fas fa-copy" aria-hidden="true"></i></button>
                </div>
                <p class="ds-hint mt-2">Ändern Sie das Passwort nach dem ersten Anmelden im Panel unter „Account“.</p>
            </div>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>
</div>

<?php // gleicher Preis wäre weder Upgrade noch Downgrade, die API lehnt beides ab
$others = array_filter($plans, fn($p) => (float) $p['monthly_price'] !== (float) $server['monthly_price']); ?>
<?php if ($isActive && !$overdue && $others): ?>
<section class="ds-card mt-6" aria-labelledby="plan-title">
    <div class="px-6 sm:px-7 pt-6">
        <h2 id="plan-title" class="font-display font-bold text-[21px]">Plan wechseln</h2>
        <p class="text-[15px] mt-1 max-w-2xl" style="color:var(--ds-muted)">Ein größerer Plan gilt sofort, den Unterschied für den Rest des Monats buche ich anteilig ab. Ein kleinerer gilt ab der nächsten Abbuchung.</p>
    </div>
    <ul class="divide-y mt-4" style="border-color:var(--ds-border)">
        <?php foreach ($others as $plan): $up = $plan['monthly_price'] > $server['monthly_price']; ?>
        <li class="px-6 sm:px-7 py-4 flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-6" style="border-color:var(--ds-border)">
            <div class="min-w-0 flex-1">
                <p class="font-semibold text-[15px]"><?= htmlspecialchars($plan['name']) ?> <span class="font-normal tabular-nums" style="color:var(--ds-muted)">· <?= formatPrice($plan['monthly_price']) ?> im Monat</span></p>
                <p class="text-sm mt-1" style="color:var(--ds-muted)"><?= botSize((int) $plan['ram_mb']) ?> RAM · <?= (int) $plan['cpu_percent'] ?> % CPU · <?= botSize((int) $plan['disk_mb']) ?> Speicher</p>
            </div>
            <button type="button" class="ds-btn ds-btn--light ds-btn--sm self-start sm:self-auto shrink-0" data-action="<?= $up ? 'upgrade' : 'downgrade' ?>"
                    data-plan="<?= (int) $plan['id'] ?>" data-plan-name="<?= htmlspecialchars($plan['name']) ?>"
                    data-plan-price="<?= htmlspecialchars(formatPrice($plan['monthly_price'])) ?>" data-prorate="<?= htmlspecialchars(formatPrice($prorate($plan))) ?>"><?= $up ? 'Auf ' : 'Zu ' ?><?= htmlspecialchars($plan['name']) ?> wechseln</button>
        </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<section class="ds-card mt-6" aria-labelledby="pay-title">
    <h2 id="pay-title" class="font-display font-bold text-[21px] px-6 sm:px-7 pt-6">Zahlungen</h2>
    <?php if (!$payments): ?>
    <p class="px-6 sm:px-7 pt-2 pb-6 text-[15px]" style="color:var(--ds-muted)">Noch keine Zahlungen. Ihre Rechnungen finden Sie auch unter <a href="/dashboard/invoices" class="underline" style="color:var(--ds-ink)">Rechnungen</a>.</p>
    <?php else: ?>
    <ul class="divide-y mt-4" style="border-color:var(--ds-border)">
        <?php foreach ($payments as $p):
            [$pText, $pTone] = ['paid' => ['Bezahlt', 'ds-status--ok'], 'pending' => ['Offen', 'ds-status--open'], 'failed' => ['Fehlgeschlagen', 'ds-status--danger'], 'refunded' => ['Erstattet', 'ds-status--muted']][$p['status']] ?? [ucfirst((string) $p['status']), 'ds-status--muted'];
        ?>
        <li class="px-6 sm:px-7 py-3.5 flex flex-wrap items-center gap-x-4 gap-y-2" style="border-color:var(--ds-border)">
            <span class="tabular-nums text-[15px] w-24"><?= formatDate($p['date']) ?></span>
            <span class="tabular-nums text-[15px] font-semibold w-24"><?= formatPrice($p['amount']) ?></span>
            <span class="ds-status <?= $pTone ?>"><?= $pText ?></span>
            <span class="ml-auto">
                <?php if (!empty($p['receipt_link'])): ?>
                <a href="<?= htmlspecialchars($p['receipt_link']) ?>" target="_blank" rel="noopener" class="ds-btn ds-btn--light ds-btn--sm"><i class="fas fa-file-pdf text-xs" aria-hidden="true"></i> Rechnung<?= $p['haben_invoice_number'] ? ' ' . htmlspecialchars($p['haben_invoice_number']) : '' ?></a>
                <?php else: ?>
                <span class="text-sm" style="color:var(--ds-muted)">Rechnung folgt</span>
                <?php endif; ?>
            </span>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</section>

<dialog id="confirmDialog" class="ds-dialog" aria-labelledby="confirmTitle">
    <div class="ds-dialog__head">
        <h2 id="confirmTitle" class="font-display font-bold text-xl"></h2>
        <form method="dialog"><button class="ds-dialog__close" aria-label="Schließen"><i class="fas fa-xmark" aria-hidden="true"></i></button></form>
    </div>
    <p id="confirmText" class="text-[15px]" style="color:var(--ds-muted)"></p>
    <form method="dialog" class="flex flex-wrap gap-3 mt-6">
        <button value="ok" id="confirmOk" class="ds-btn"></button>
        <button value="cancel" class="ds-btn ds-btn--light">Abbrechen</button>
    </form>
</dialog>

<script>
(function () {
    var serverId = <?= (int) $serverId ?>, nextDate = <?= json_encode($nextDate) ?>, price = <?= json_encode(formatPrice($server['monthly_price'])) ?>;
    var box = document.getElementById('bot-status'), dialog = document.getElementById('confirmDialog'), pending = null;
    var failed = 'Das hat nicht geklappt. Bitte versuchen Sie es noch einmal.';

    function notify(text, ok) {
        box.className = 'ds-alert mb-5 ' + (ok ? 'ds-alert--success' : 'ds-alert--error');
        box.querySelector('i').className = 'fas mt-0.5 ' + (ok ? 'fa-circle-check' : 'fa-circle-exclamation');
        box.querySelector('span').textContent = text;
        box.hidden = false;
        box.scrollIntoView({ block: 'nearest' });
    }
    // Was jede Aktion fragt und meldet; Text der API nur bei Fehlern
    var actions = {
        cancel: function () { return { title: 'Abo kündigen?', text: 'Der Bot läuft ' + (nextDate ? 'bis zum ' + nextDate : 'bis zum Ende des bezahlten Monats') + ', danach schalte ich ihn ab. Bis dahin können Sie die Kündigung zurücknehmen.', ok: 'Kündigen', tone: 'ds-btn--danger', done: 'Gekündigt. Der Bot läuft bis zum Ende des bezahlten Monats.' }; },
        renew: function () { return null; },
        upgrade: function (b) { return { title: 'Auf ' + b.dataset.planName + ' wechseln?', text: 'Der Plan gilt sofort. Heute buche ich etwa ' + b.dataset.prorate + ' anteilig ab, danach ' + b.dataset.planPrice + ' im Monat.', ok: 'Wechseln', tone: 'ds-btn--navy', done: 'Gewechselt. Ihr Bot hat jetzt die Leistung von ' + b.dataset.planName + '.' }; },
        downgrade: function (b) { return { title: 'Zu ' + b.dataset.planName + ' wechseln?', text: 'Der Plan gilt ab ' + (nextDate ? 'dem ' + nextDate : 'der nächsten Abbuchung') + ' und kostet dann ' + b.dataset.planPrice + ' im Monat. Für den laufenden Monat gibt es keine Erstattung.', ok: 'Wechsel planen', tone: 'ds-btn--navy', done: 'Geplant. Ab ' + (nextDate ? 'dem ' + nextDate : 'der nächsten Abbuchung') + ' gilt ' + b.dataset.planName + '.' }; }
    };
    function run(button) {
        var action = button.dataset.action;
        var body = { action: action, server_id: serverId };
        if (button.dataset.plan) body.plan_id = parseInt(button.dataset.plan, 10);
        button.disabled = true;
        fetch('/api/discord-bot-subscription.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.success) throw data;
                if (data.checkout_url) { location.href = data.checkout_url; return; }   // Stripe Checkout fürs Bezahlen
                var a = actions[action](button);
                notify(a ? a.done : 'Ihr Abo läuft weiter.', true);
                setTimeout(function () { location.reload(); }, 1500);
            })
            .catch(function (data) { button.disabled = false; notify((data && data.error) || failed, false); });
    }
    document.querySelectorAll('[data-action]').forEach(function (b) {
        b.addEventListener('click', function () {
            var a = actions[b.dataset.action](b);
            if (!a) return run(b);
            pending = b;
            document.getElementById('confirmTitle').textContent = a.title;
            document.getElementById('confirmText').textContent = a.text;
            var ok = document.getElementById('confirmOk');
            ok.className = 'ds-btn ' + a.tone;
            ok.textContent = a.ok;
            dialog.showModal();
        });
    });
    dialog.addEventListener('close', function () {
        if (dialog.returnValue === 'ok' && pending) run(pending);
        pending = null;
    });

    document.querySelectorAll('[data-copy]').forEach(function (b) {
        b.addEventListener('click', function () {
            navigator.clipboard.writeText(document.getElementById(b.dataset.copy).value).then(function () {
                var icon = b.querySelector('i');
                icon.className = 'fas fa-check';
                setTimeout(function () { icon.className = 'fas fa-copy'; }, 1500);
            });
        });
    });
    document.querySelectorAll('[data-reveal]').forEach(function (b) {
        b.addEventListener('click', function () {
            var input = document.getElementById(b.dataset.reveal), show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            b.setAttribute('aria-pressed', show ? 'true' : 'false');
            b.setAttribute('aria-label', show ? 'Passwort verbergen' : 'Passwort zeigen');
            b.querySelector('i').className = 'fas ' + (show ? 'fa-eye-slash' : 'fa-eye');
        });
    });
    if (location.hash === '#zahlung' && document.getElementById('zahlung')) document.getElementById('zahlung').focus();
})();
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

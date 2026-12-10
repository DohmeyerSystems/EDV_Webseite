<?php
/**
 * Discord-Bots im Kundenbereich: Liste mit Live-Status, Start/Stopp und Weg zur Verwaltung
 */
require_once __DIR__ . '/../../includes/PterodactylService.php';
require_once __DIR__ . '/../../includes/customer-bots.php';

if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$db = getDB();
$pterodactyl = new PterodactylService($db->getConnection());
$statusMap = botStatusMap();

$servers = $db->query("
    SELECT dbs.id, dbs.name, dbs.language, dbs.status, dbs.pterodactyl_server_identifier AS identifier,
           dbp.name AS plan_name, dbp.ram_mb, dbp.cpu_percent, dbp.disk_mb, dbp.monthly_price,
           dbsub.next_billing_date, dbsub.cancelled_at
    FROM discord_bot_servers dbs
    JOIN discord_bot_plans dbp ON dbs.plan_id = dbp.id
    LEFT JOIN discord_bot_subscriptions dbsub ON dbs.subscription_id = dbsub.id
    WHERE dbs.user_id = ? AND dbs.status IN ('active', 'suspended')
    ORDER BY dbs.created_at DESC
", [$_SESSION['user_id']])->fetchAll(PDO::FETCH_ASSOC);

foreach ($servers as &$s) {
    $s['overdue'] = botDaysOverdue($s['next_billing_date']);
    $s['live'] = $s['status'] === 'suspended' ? 'suspended' : 'unknown';
    $s['resources'] = null;
    if ($s['live'] === 'unknown' && $s['identifier'] && $pterodactyl->isConfigured()) {
        try {
            $r = $pterodactyl->getServerResources($s['identifier']);
            $s['live'] = $r['current_state'] ?? 'unknown';
            $s['resources'] = $r['resources'] ?? null;
        } catch (ServerSuspendedException $e) {
            $s['live'] = 'suspended';
        } catch (Exception $e) {
            $s['live'] = 'error';
            error_log('Discord-Bot Status: ' . $e->getMessage());
        }
    }
}
unset($s);

$locked = array_filter($servers, fn($s) => $s['overdue'] > 0);
$monthly = array_sum(array_map(fn($s) => $s['cancelled_at'] ? 0 : (float) $s['monthly_price'], $servers));
$cheapest = $servers ? null : $db->query("SELECT MIN(monthly_price) FROM discord_bot_plans WHERE is_active = 1")->fetchColumn();

$pageTitle = 'Discord-Bots - Dohmeyer Systems';
$pageDescription = 'Ihre Discord-Bots: Status, Start und Stopp';

/** Ressourcen-Zeile: live, wenn Pterodactyl antwortet, sonst die Werte des Plans */
$usage = function (array $s): string {
    if (!$s['resources']) {
        return botSize((int) $s['ram_mb']) . ' RAM · ' . (int) $s['cpu_percent'] . ' % CPU · ' . botSize((int) $s['disk_mb']) . ' Speicher';
    }
    $ram = (int) round(($s['resources']['memory_bytes'] ?? 0) / 1048576);
    $disk = (int) round(($s['resources']['disk_bytes'] ?? 0) / 1048576);
    return 'CPU ' . (int) round($s['resources']['cpu_absolute'] ?? 0) . ' % · RAM ' . $ram . ' von ' . (int) $s['ram_mb'] . ' MB · Speicher ' . $disk . ' von ' . (int) $s['disk_mb'] . ' MB';
};

ob_start();
?>

<header class="mb-6 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
    <div>
        <h1 class="font-display font-extrabold text-3xl">Discord-Bots</h1>
        <?php if ($servers): ?>
        <p class="text-[15px] mt-1" style="color:var(--ds-muted)">
            <?= count($servers) === 1 ? 'Ein Bot' : count($servers) . ' Bots' ?><?php if ($monthly > 0): ?> für zusammen <span class="whitespace-nowrap tabular-nums"><?= formatPrice($monthly) ?></span> im Monat<?php endif; ?>.
            <?php if ($locked): ?>Für <?= htmlspecialchars(implode(' und ', array_column($locked, 'name'))) ?> ist eine Zahlung offen.<?php endif; ?>
        </p>
        <?php endif; ?>
    </div>
    <?php if ($servers): ?>
    <a href="/dashboard/discord-bots/order" class="ds-btn ds-btn--light ds-btn--sm self-start sm:self-auto">Weiteren Bot bestellen</a>
    <?php endif; ?>
</header>

<div id="bot-status" class="ds-alert mb-5" role="status" hidden><i class="fas mt-0.5" aria-hidden="true"></i><span></span></div>

<?php if (!$servers): ?>
<div class="ds-card p-10 md:p-14 text-center">
    <span class="w-14 h-14 rounded-xl grid place-items-center mx-auto mb-4" style="background:var(--ds-navy-tint);color:var(--ds-navy-800)"><i class="fab fa-discord text-xl" aria-hidden="true"></i></span>
    <h2 class="font-display font-bold text-[21px]">Noch keine Discord-Bots</h2>
    <p class="text-[15px] mt-2 max-w-md mx-auto" style="color:var(--ds-muted)">Ihr Bot läuft rund um die Uhr auf meinem Server, in Node.js, Python oder Java.<?php if ($cheapest): ?> Ab <span class="whitespace-nowrap"><?= formatPrice($cheapest) ?></span> im Monat, monatlich kündbar.<?php endif; ?></p>
    <a href="/dashboard/discord-bots/order" class="ds-btn ds-btn--navy mt-6">Bot bestellen</a>
</div>
<?php else: ?>
<ul class="ds-card divide-y overflow-hidden" style="border-color:var(--ds-border)" aria-label="Discord-Bots">
    <?php foreach ($servers as $s):
        $live = $s['overdue'] > 0 ? 'locked' : $s['live'];
        [$chipText, $chipTone] = $live === 'locked' ? ['Zahlung offen', 'ds-status--danger'] : ($statusMap[$live] ?? $statusMap['unknown']);
        $canPower = $live !== 'locked' && $s['status'] === 'active' && $s['identifier'];
        $billing = $s['cancelled_at']
            ? ($s['next_billing_date'] ? 'gekündigt, läuft bis ' . formatDate($s['next_billing_date']) : 'gekündigt')
            : ($s['overdue'] > 0 ? 'seit ' . ($s['overdue'] === 1 ? 'einem Tag' : $s['overdue'] . ' Tagen') . ' gesperrt'
            : ($s['next_billing_date'] ? formatPrice($s['monthly_price']) . ' am ' . formatDate($s['next_billing_date']) : formatPrice($s['monthly_price']) . ' im Monat'));
    ?>
    <li class="px-5 sm:px-6 py-4 flex flex-col md:flex-row md:items-center gap-3 md:gap-6" style="border-color:var(--ds-border)"
        data-bot="<?= htmlspecialchars((string) $s['identifier']) ?>" data-name="<?= htmlspecialchars($s['name']) ?>"
        data-ram="<?= (int) $s['ram_mb'] ?>" data-disk="<?= (int) $s['disk_mb'] ?>" data-live="<?= htmlspecialchars($live) ?>">
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                <p class="font-semibold text-[15px] break-words"><?= htmlspecialchars($s['name']) ?></p>
                <span class="ds-status <?= $chipTone ?>" data-chip><?= htmlspecialchars($chipText) ?></span>
            </div>
            <p class="text-sm mt-1" style="color:var(--ds-muted)"><?= htmlspecialchars($s['plan_name'] . ' · ' . botLanguage($s['language']) . ' · ' . $billing) ?></p>
            <p class="text-[13px] mt-1 tabular-nums" style="color:var(--ds-muted)" data-usage><?= htmlspecialchars($usage($s)) ?></p>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <?php if ($canPower): ?>
            <?php // Knöpfe erst, wenn der Status bekannt ist: „Starten“ bei unbekanntem Status wäre geraten ?>
            <button type="button" class="ds-btn ds-btn--light ds-btn--sm" data-power="start"<?= $live !== 'offline' ? ' hidden' : '' ?>>Starten</button>
            <button type="button" class="ds-btn ds-btn--light ds-btn--sm" data-power="restart"<?= $live !== 'running' ? ' hidden' : '' ?>>Neu starten</button>
            <button type="button" class="ds-btn ds-btn--light ds-btn--sm" data-power="stop"<?= $live !== 'running' ? ' hidden' : '' ?>>Stoppen</button>
            <?php endif; ?>
            <?php if ($live === 'locked'): ?>
            <a href="/dashboard/discord-bots/manage?id=<?= (int) $s['id'] ?>#zahlung" class="ds-btn ds-btn--navy ds-btn--sm">Zahlung begleichen</a>
            <?php else: ?>
            <a href="/dashboard/discord-bots/manage?id=<?= (int) $s['id'] ?>" class="ds-btn ds-btn--light ds-btn--sm" aria-label="<?= htmlspecialchars($s['name']) ?> verwalten">Verwalten</a>
            <?php endif; ?>
        </div>
    </li>
    <?php endforeach; ?>
</ul>

<dialog id="powerDialog" class="ds-dialog" aria-labelledby="powerTitle">
    <div class="ds-dialog__head">
        <h2 id="powerTitle" class="font-display font-bold text-xl"></h2>
        <form method="dialog"><button class="ds-dialog__close" aria-label="Schließen"><i class="fas fa-xmark" aria-hidden="true"></i></button></form>
    </div>
    <p id="powerText" class="text-[15px]" style="color:var(--ds-muted)"></p>
    <form method="dialog" class="flex flex-wrap gap-3 mt-6">
        <button value="ok" class="ds-btn ds-btn--navy" id="powerConfirm"></button>
        <button value="cancel" class="ds-btn ds-btn--light">Abbrechen</button>
    </form>
</dialog>

<script>
(function () {
    var statusMap = <?= json_encode(botStatusMap(), JSON_UNESCAPED_UNICODE) ?>;
    var box = document.getElementById('bot-status'), dialog = document.getElementById('powerDialog'), pending = null;
    var labels = {
        start: ['Starten', 'Der Bot startet. Das dauert meist ein paar Sekunden.'],
        restart: ['Neu starten', 'Der Bot startet neu.', 'neu starten?', 'Er ist dabei für einige Sekunden offline.'],
        stop: ['Stoppen', 'Der Bot wird gestoppt.', 'stoppen?', 'Er bleibt offline, bis Sie ihn wieder starten.']
    };
    function notify(text, ok) {
        box.className = 'ds-alert mb-5 ' + (ok ? 'ds-alert--success' : 'ds-alert--error');
        box.querySelector('i').className = 'fas mt-0.5 ' + (ok ? 'fa-circle-check' : 'fa-circle-exclamation');
        box.querySelector('span').textContent = text;
        box.hidden = false;
    }
    function setLive(row, live) {
        var s = statusMap[live] || statusMap.unknown, chip = row.querySelector('[data-chip]');
        row.dataset.live = live;
        chip.className = 'ds-status ' + s[1];
        chip.textContent = s[0];
        row.querySelectorAll('[data-power]').forEach(function (b) {
            b.hidden = b.dataset.power === 'start' ? live !== 'offline' : live !== 'running';
        });
    }
    function power(row, action) {
        row.querySelectorAll('[data-power]').forEach(function (b) { b.disabled = true; });
        fetch('/api/discord-bot-action.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ identifier: row.dataset.bot, action: action })
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (!data.success) throw data;
            notify(row.dataset.name + ': ' + labels[action][1], true);
            setLive(row, action === 'stop' ? 'stopping' : 'starting');
            setTimeout(function () { refresh(row); }, 4000);
        }).catch(function (data) {
            notify((data && data.error) || 'Das hat nicht geklappt. Bitte versuchen Sie es noch einmal.', false);
        }).finally(function () {
            row.querySelectorAll('[data-power]').forEach(function (b) { b.disabled = false; });
        });
    }
    document.querySelectorAll('[data-power]').forEach(function (b) {
        b.addEventListener('click', function () {
            var row = b.closest('[data-bot]'), action = b.dataset.power;
            if (action === 'start') return power(row, action);
            pending = { row: row, action: action };
            document.getElementById('powerTitle').textContent = row.dataset.name + ' ' + labels[action][2];
            document.getElementById('powerText').textContent = labels[action][3];
            document.getElementById('powerConfirm').textContent = labels[action][0];
            dialog.showModal();
        });
    });
    dialog.addEventListener('close', function () {
        if (dialog.returnValue === 'ok' && pending) power(pending.row, pending.action);
        pending = null;
    });

    // Live-Werte alle 10 Sekunden, nur solange die Seite sichtbar ist
    function mb(bytes) { return Math.round((bytes || 0) / 1048576); }
    function refresh(row) {
        if (!row.dataset.bot || row.dataset.live === 'locked' || row.dataset.live === 'suspended') return;
        fetch('/api/discord-bot-resources.php?identifier=' + encodeURIComponent(row.dataset.bot), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.success || !data.resources) return;
                var res = data.resources;
                row.querySelector('[data-usage]').textContent = 'CPU ' + Math.round(res.cpu_absolute || 0) + ' % · RAM ' + mb(res.memory_bytes) + ' von ' + row.dataset.ram
                    + ' MB · Speicher ' + mb(res.disk_bytes) + ' von ' + row.dataset.disk + ' MB';
                if (data.status) setLive(row, data.status);
            }).catch(function () {});
    }
    function refreshAll() { if (!document.hidden) document.querySelectorAll('[data-bot]').forEach(refresh); }
    setTimeout(refreshAll, 1000);
    setInterval(refreshAll, 10000);
})();
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

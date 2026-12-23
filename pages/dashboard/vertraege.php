<?php
/**
 * Alle Verträge des Kunden auf einen Blick: was läuft, was es kostet, wann es endet, welche Bedingungen gelten.
 * Gekündigt wird über den Kündigungsbutton (/kuendigen, § 312k BGB); die Detailseiten bleiben für die Verwaltung.
 */
requireAuth();
require_once __DIR__ . '/../../includes/contracts.php';

$user          = getCurrentUser();
$contracts     = contractsForUser((string) $user['id'], (string) $user['email']);
$cancellations = contractCancellationsForUser((string) $user['id'], (string) $user['email']);
$running       = array_values(array_filter($contracts, fn($c) => $c['state'] !== 'ended'));
$ended         = array_values(array_filter($contracts, fn($c) => $c['state'] === 'ended'));
$monthly       = array_sum(array_map(fn($c) => $c['state'] === 'ending' || $c['price'] === null ? 0 : $c['price'], $running));
$date          = fn($d) => $d ? date('d.m.Y', strtotime((string) $d)) : '–';
$euro          = fn($v) => number_format((float) $v, 2, ',', '.') . ' €';

$pageTitle = 'Verträge';
ob_start();

/** Eine Vertragskarte; $muted für beendete Verträge */
$card = function (array $c, bool $muted = false) use ($date, $euro) {
    [$stLabel, $stClass] = contractStateLabel($c);
    $hid = 'contract-' . str_replace(':', '-', $c['key']);
    $endLabel = match ($c['state']) {
        'ending' => 'Endet am',
        'ended'  => $c['kind'] === 'domain' ? 'Abgelaufen am' : 'Beendet',
        default  => $c['kind'] === 'domain' ? 'Läuft bis' : 'Bezahlt bis',
    };
    ?>
    <article class="ds-card p-5 md:p-6" aria-labelledby="<?= $hid ?>">
        <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
            <div class="min-w-0">
                <p class="text-xs font-semibold uppercase tracking-wide mb-0.5" style="color:var(--ds-muted)"><?= htmlspecialchars(contractKindLabel($c['kind'])) ?></p>
                <h2 id="<?= $hid ?>" class="font-display font-bold text-lg break-words" style="<?= $muted ? 'color:var(--ds-muted)' : '' ?>"><?= htmlspecialchars($c['title']) ?></h2>
                <?php if ($c['detail']): ?><p class="text-sm break-all" style="color:var(--ds-muted)"><?= htmlspecialchars($c['detail']) ?></p><?php endif; ?>
            </div>
            <span class="ds-status <?= $stClass ?>"><?= htmlspecialchars($stLabel) ?></span>
        </div>
        <dl class="grid gap-x-6 gap-y-3 grid-cols-2 md:grid-cols-4 text-sm">
            <div><dt class="text-xs" style="color:var(--ds-muted)">Preis</dt><dd class="font-semibold tabular-nums"><?= $c['price'] !== null ? $euro($c['price']) . ' / Monat' : '–' ?></dd></div>
            <div><dt class="text-xs" style="color:var(--ds-muted)">Seit</dt><dd class="tabular-nums"><?= $date($c['since']) ?></dd></div>
            <div><dt class="text-xs" style="color:var(--ds-muted)"><?= $endLabel ?></dt><dd class="tabular-nums"><?= $date($c['state'] === 'ending' || $c['state'] === 'ended' ? $c['end_date'] : $c['paid_until']) ?></dd></div>
            <div class="col-span-2 md:col-span-1"><dt class="text-xs" style="color:var(--ds-muted)">Laufzeit</dt><dd><?= htmlspecialchars(ucfirst($c['billing'])) ?></dd></div>
        </dl>
        <div class="mt-4 pt-3 flex flex-wrap items-center justify-between gap-x-5 gap-y-2 text-sm border-t" style="border-color:var(--ds-border)">
            <p class="flex flex-wrap items-center gap-x-4">
                <span style="color:var(--ds-muted)">Es gelten:</span>
                <?php foreach ($c['terms'] as [$tLabel, $tUrl]): ?>
                    <a href="<?= htmlspecialchars($tUrl) ?>" class="inline-flex items-center min-h-[44px] underline underline-offset-2" style="color:var(--ds-navy-600)"><?= htmlspecialchars($tLabel) ?></a>
                <?php endforeach; ?>
            </p>
            <div class="flex gap-2">
                <?php if ($c['manage_url'] && !$muted): ?>
                    <a href="<?= htmlspecialchars($c['manage_url']) ?>" class="ds-btn ds-btn--light ds-btn--sm" aria-describedby="<?= $hid ?>">Verwalten</a>
                <?php endif; ?>
                <?php if ($c['cancellable']): ?>
                    <a href="/kuendigen?vertrag=<?= rawurlencode($c['key']) ?>" class="ds-btn ds-btn--danger ds-btn--sm" aria-describedby="<?= $hid ?>">Kündigen</a>
                <?php endif; ?>
            </div>
        </div>
    </article>
    <?php
};
?>

<div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 mb-6">
    <div>
        <h1 class="font-display font-extrabold text-3xl">Verträge</h1>
        <p class="text-[15px] mt-1" style="color:var(--ds-muted)">
            <?php if ($running): ?>
                <?= count($running) === 1 ? 'Ein Vertrag läuft' : count($running) . ' Verträge laufen' ?><?= $monthly > 0 ? ', zusammen ' . $euro($monthly) . ' im Monat' : '' ?>.
            <?php else: ?>
                Sie haben gerade keinen laufenden Vertrag.
            <?php endif; ?>
        </p>
    </div>
    <a href="/kuendigen" class="ds-btn ds-btn--light ds-btn--sm self-start sm:self-auto"><i class="fas fa-file-circle-xmark text-xs" aria-hidden="true"></i> Verträge hier kündigen</a>
</div>

<?php if (!$contracts): ?>
    <div class="ds-card p-10 md:p-14 text-center">
        <span class="w-14 h-14 rounded-xl grid place-items-center mx-auto mb-4" style="background:var(--ds-gold-tint);color:var(--ds-gold-dark)"><i class="fas fa-file-signature text-xl" aria-hidden="true"></i></span>
        <h2 class="font-display text-xl font-bold mb-2">Noch keine Verträge</h2>
        <p class="text-[15px] mb-6 max-w-md mx-auto" style="color:var(--ds-muted)">Hier erscheinen Monatspakete, Lizenzen, HostDesk, Webspaces, Discord-Bots und Domains, sobald Sie etwas gebucht haben.</p>
        <a href="/services" class="ds-btn ds-btn--navy">Leistungen ansehen</a>
    </div>
<?php else: ?>
    <div class="flex flex-col gap-4">
        <?php foreach ($running as $c) $card($c); ?>
    </div>

    <?php if ($ended): ?>
        <details class="ds-disclosure mt-8">
            <summary class="font-semibold cursor-pointer inline-flex items-center gap-2 min-h-[44px]">Beendete Verträge (<?= count($ended) ?>)</summary>
            <div class="flex flex-col gap-4 mt-3">
                <?php foreach ($ended as $c) $card($c, true); ?>
            </div>
        </details>
    <?php endif; ?>
<?php endif; ?>

<?php if ($cancellations): ?>
    <section class="mt-10" aria-labelledby="cancellations-title">
        <h2 id="cancellations-title" class="font-display font-bold text-xl mb-3">Ihre Kündigungen</h2>
        <ul class="ds-card divide-y" style="border-color:var(--ds-border)">
            <?php foreach ($cancellations as $k): ?>
                <li class="px-5 py-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm" style="border-color:var(--ds-border)">
                    <span class="flex-1 min-w-[12rem]">
                        <span class="block font-semibold break-words"><?= htmlspecialchars($k['contract_label']) ?></span>
                        <span class="block tabular-nums" style="color:var(--ds-muted)">Eingang <?= date('d.m.Y, H:i', strtotime((string) $k['received_at'])) ?> Uhr · <span class="whitespace-nowrap"><?= htmlspecialchars($k['reference']) ?></span></span>
                    </span>
                    <?php if ($k['status'] === 'open'): ?>
                        <span class="ds-status ds-status--open">In Bearbeitung</span>
                    <?php else: ?>
                        <span class="ds-status ds-status--ok"><?= $k['effective_date'] ? 'Endet am ' . $date($k['effective_date']) : 'Bestätigt' ?></span>
                    <?php endif; ?>
                    <?php if ($k['user_id'] === (string) $user['id']): ?>
                        <a href="/kuendigen?bestaetigt=<?= rawurlencode($k['reference']) ?>" class="font-semibold inline-flex items-center min-h-[44px]" style="color:var(--ds-navy-600)">Erklärung ansehen</a>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

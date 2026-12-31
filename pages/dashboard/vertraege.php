<?php
/**
 * Alle Verträge des Kunden auf einen Blick: was läuft, was es kostet, wann es endet, welche Bedingungen gelten.
 * Gekündigt wird über den Kündigungsbutton (/kuendigen, § 312k BGB); die Detailseiten bleiben für die Verwaltung.
 */
requireAuth();
require_once __DIR__ . '/../../includes/contracts.php';
require_once __DIR__ . '/../../includes/contract-documents.php';

$user          = getCurrentUser();
$contracts     = contractsForUser((string) $user['id'], (string) $user['email']);
$cancellations = contractCancellationsForUser((string) $user['id'], (string) $user['email']);
$documents     = contractDocsForUser((string) $user['id']);
$toSign        = array_values(array_filter($documents, fn($d) => in_array($d['status'], ['sent', 'opened'], true) && $d['signing_url']));
$running       = array_values(array_filter($contracts, fn($c) => $c['state'] !== 'ended'));
$ended         = array_values(array_filter($contracts, fn($c) => $c['state'] === 'ended'));
// Monatlich gerechnet; Jahresverträge (Domains) mit einem Zwölftel
$monthly       = array_sum(array_map(fn($c) => $c['state'] === 'ending' || $c['price'] === null ? 0 : $c['price'] / (($c['period'] ?? 'month') === 'year' ? 12 : 1), $running));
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
        'ended'  => 'Beendet',
        default  => 'Bezahlt bis',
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
            <div><dt class="text-xs" style="color:var(--ds-muted)">Preis</dt><dd class="font-semibold tabular-nums"><?= $c['price'] !== null ? $euro($c['price']) . (($c['period'] ?? 'month') === 'year' ? ' / Jahr' : ' / Monat') : '–' ?></dd></div>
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

<?php foreach ($toSign as $d): ?>
    <div class="ds-alert ds-alert--warn mb-6" role="status">
        <i class="fas fa-file-signature mt-0.5" aria-hidden="true"></i>
        <div class="flex-1 flex flex-col sm:flex-row sm:items-center gap-3">
            <span class="flex-1"><strong><?= htmlspecialchars($d['title']) ?></strong> wartet auf Ihre Unterschrift. Mit der Arbeit an Ihrer Website beginne ich nach Ihrer Unterschrift.</span>
            <a href="<?= htmlspecialchars($d['signing_url']) ?>" class="ds-btn ds-btn--gold ds-btn--sm self-start" target="_blank" rel="noopener">Vertrag unterschreiben <i class="fas fa-arrow-up-right-from-square text-xs" aria-hidden="true"></i></a>
        </div>
    </div>
<?php endforeach; ?>

<?php if (!$contracts && !$documents): ?>
    <div class="ds-card p-10 md:p-14 text-center">
        <span class="w-14 h-14 rounded-xl grid place-items-center mx-auto mb-4" style="background:var(--ds-gold-tint);color:var(--ds-gold-dark)"><i class="fas fa-file-signature text-xl" aria-hidden="true"></i></span>
        <h2 class="font-display text-xl font-bold mb-2">Noch keine Verträge</h2>
        <p class="text-[15px] mb-6 max-w-md mx-auto" style="color:var(--ds-muted)">Hier erscheinen Monatspakete, Lizenzen, HostDesk, Webspaces, Discord-Bots, sobald Sie etwas gebucht haben.</p>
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

<?php if ($documents): ?>
    <section class="mt-10" aria-labelledby="documents-title">
        <h2 id="documents-title" class="font-display font-bold text-xl mb-1">Vertragsunterlagen</h2>
        <p class="text-sm mb-3" style="color:var(--ds-muted)">Elektronisch unterschriebene Verträge mit Prüfprotokoll. Bewahren Sie eine Kopie bei Ihren Unterlagen auf.</p>
        <ul class="ds-card divide-y" style="border-color:var(--ds-border)">
            <?php foreach ($documents as $d): [$dLabel, $dClass] = contractDocStateLabel($d['status']); ?>
                <li class="px-5 py-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm" style="border-color:var(--ds-border)">
                    <span class="flex-1 min-w-[12rem]">
                        <span class="block font-semibold break-words"><?= htmlspecialchars($d['title']) ?></span>
                        <span class="block tabular-nums" style="color:var(--ds-muted)">
                            <?= $d['completed_at'] ? 'Unterschrieben am ' . $date($d['completed_at']) : 'Erstellt am ' . $date($d['created_at']) ?>
                        </span>
                    </span>
                    <span class="ds-status <?= $dClass ?>"><?= htmlspecialchars($dLabel) ?></span>
                    <?php if ($d['status'] === 'signed'): ?>
                        <a href="/dashboard/vertraege/datei?id=<?= (int) $d['id'] ?>" class="font-semibold inline-flex items-center gap-1.5 min-h-[44px]" style="color:var(--ds-navy-600)"><i class="fas fa-file-pdf text-xs" aria-hidden="true"></i> Vertrag (PDF)</a>
                        <?php if ($d['audit_path']): ?>
                            <a href="/dashboard/vertraege/datei?id=<?= (int) $d['id'] ?>&amp;art=protokoll" class="font-semibold inline-flex items-center gap-1.5 min-h-[44px]" style="color:var(--ds-navy-600)">Prüfprotokoll</a>
                        <?php endif; ?>
                    <?php elseif (in_array($d['status'], ['sent', 'opened'], true) && $d['signing_url']): ?>
                        <a href="<?= htmlspecialchars($d['signing_url']) ?>" target="_blank" rel="noopener" class="font-semibold inline-flex items-center min-h-[44px]" style="color:var(--ds-navy-600)">Unterschreiben</a>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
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

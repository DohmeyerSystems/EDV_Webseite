<?php
/**
 * Domains: Suche (Verfügbarkeit über Skrime), Preise je Endung, Ablauf mit Freigabe. Bestellt wird im Kundenbereich
 * (/dashboard/domains/order); Ablauf in includes/domains.php.
 */
require_once __DIR__ . '/../includes/domains.php';

$pageTitle = 'Domains – ' . SITE_NAME;
$pageDescription = 'Domain registrieren oder umziehen: .de, .com, .eu und mehr im Jahresabo, mit DNS-Verwaltung im Kundenbereich.';
$hideFooterCta = true;

$tlds   = [];
try {
    $tlds = domainActiveTlds();
} catch (Throwable $e) {
    error_log('[Domains] Preise: ' . $e->getMessage());
}
$query  = trim((string) ($_GET['q'] ?? ''));
$search = $query !== '' ? domainSearch(mb_substr($query, 0, 80)) : null;
$orderUrl = function (string $domain, string $action) {
    $target = '/dashboard/domains/order?domain=' . rawurlencode($domain) . '&action=' . $action;
    return isLoggedIn() ? $target : '/register?redirect=' . rawurlencode($target);
};
$cheapest = $tlds ? min(array_map(fn($t) => (float) $t['price_yearly'], $tlds)) : null;

ob_start();

echo ds_hero([
    'eyebrow' => 'Domains · registriert über Skrime · Verwaltung im Kundenbereich',
    'title'   => 'Ihre Adresse <span class="text-gold-300">im Netz.</span>',
    'text'    => 'Domain suchen, bestellen, nach meiner Prüfung bezahlen. DNS und Nameserver stellen Sie danach selbst im Kundenbereich ein.'
                 . ($cheapest !== null ? ' Ab ' . formatPrice($cheapest) . ' im Jahr.' : ''),
    'buttons' => [
        ['label' => 'Domain suchen', 'href' => '#suche', 'variant' => 'gold', 'icon' => 'fa-arrow-right'],
        ['label' => 'Preise', 'href' => '#preise', 'variant' => 'ghost-dark'],
    ],
    'chips' => [
        ['icon' => 'fas fa-calendar', 'label' => 'Jährlich kündbar'],
        ['icon' => 'fas fa-sliders', 'label' => 'DNS selbst verwalten'],
        ['icon' => 'fas fa-right-left', 'label' => 'Umzug mit Auth-Code'],
    ],
]);
?>

<section id="suche" class="py-14 md:py-20 bg-white" style="border-bottom:1px solid var(--ds-border);">
    <div class="ds-container max-w-3xl">
        <?php echo ds_section_head('Suche', 'Ist Ihre Wunschdomain frei?', 'Mit Endung prüfe ich genau diese, ohne Endung die gängigen.', true); ?>
        <form method="GET" action="/domains#suche" role="search" class="flex flex-col sm:flex-row gap-3">
            <label for="q" class="sr-only">Domainname</label>
            <input type="search" id="q" name="q" value="<?= htmlspecialchars($query) ?>" placeholder="meinefirma oder meinefirma.de"
                   autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="80" class="flex-1 min-w-0" required>
            <button type="submit" class="ds-btn ds-btn--navy justify-center"><i class="fas fa-magnifying-glass text-sm" aria-hidden="true"></i> Prüfen</button>
        </form>

        <?php if ($search): ?>
        <div class="mt-6" aria-live="polite">
            <?php if (!$search['success']): ?>
            <div class="ds-alert ds-alert--error" role="alert"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span><?= htmlspecialchars($search['error']) ?></span></div>
            <?php elseif (!$search['results']): ?>
            <div class="ds-alert ds-alert--info" role="status"><i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i><span>Gerade biete ich noch keine Endungen an. Schreiben Sie mir gern, welche Sie brauchen.</span></div>
            <?php else: ?>
            <ul class="ds-card divide-y overflow-hidden" style="border-color:var(--ds-border)" aria-label="Ergebnisse">
                <?php foreach ($search['results'] as $r):
                    [$label, $tone] = match (true) {
                        $r['available'] === null => ['Nicht prüfbar', 'ds-status--muted'],
                        $r['premium']            => ['Premium', 'ds-status--warn'],
                        $r['available']          => ['Frei', 'ds-status--ok'],
                        default                  => ['Vergeben', 'ds-status--muted'],
                    };
                ?>
                <li class="px-5 py-4 flex flex-col sm:flex-row sm:items-center gap-3" style="border-color:var(--ds-border)">
                    <div class="min-w-0 flex-1 flex flex-wrap items-center gap-x-2.5 gap-y-1">
                        <span class="font-semibold text-[15px] break-all"><?= htmlspecialchars($r['domain']) ?></span>
                        <span class="ds-status <?= $tone ?>"><?= $label ?></span>
                    </div>
                    <?php if ($r['price'] !== null && $r['available'] !== null && !$r['premium']): ?>
                    <span class="text-sm tabular-nums" style="color:var(--ds-muted)"><?= formatPrice($r['price']) ?> / Jahr</span>
                    <?php endif; ?>
                    <?php if ($r['orderable'] && $r['available']): ?>
                    <a href="<?= htmlspecialchars($orderUrl($r['domain'], 'register')) ?>" class="ds-btn ds-btn--gold ds-btn--sm self-start sm:self-auto">Bestellen</a>
                    <?php elseif ($r['orderable'] && $r['available'] === false): ?>
                    <a href="<?= htmlspecialchars($orderUrl($r['domain'], 'transfer')) ?>" class="ds-btn ds-btn--light ds-btn--sm self-start sm:self-auto" aria-label="<?= htmlspecialchars($r['domain']) ?> zu mir umziehen">Gehört mir: umziehen</a>
                    <?php elseif ($r['price'] === null): ?>
                    <span class="text-sm" style="color:var(--ds-muted)">Endung nicht im Angebot</span>
                    <?php elseif ($r['premium']): ?>
                    <a href="/order" class="text-sm underline" style="color:var(--ds-navy-800)">Preis anfragen</a>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
            <p class="ds-hint mt-3"><?= htmlspecialchars(priceTaxNote(false)) ?> Ob eine Domain frei ist, bestätigt erst die Registrierung; dazwischen kann sie jemand anderes nehmen.</p>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</section>

<section class="py-16 md:py-20">
    <div class="ds-container">
        <?php echo ds_section_head('Ablauf', 'Von der Suche zur eigenen Domain', 'Ich prüfe jede Bestellung, bevor sie bezahlt und registriert wird.'); ?>
        <ol class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            <?php foreach ([
                ['fa-magnifying-glass', 'Bestellen', 'Im Kundenbereich, als neue Registrierung oder als Umzug mit Auth-Code. Inhaber sind Sie, mit den Daten aus Ihrem Konto.'],
                ['fa-user-check', 'Freigabe', 'Ich prüfe die Bestellung, meist am selben Werktag. Bis dahin ist nichts bezahlt.'],
                ['fa-credit-card', 'Bezahlen', 'Nach der Freigabe bezahlen Sie das erste Jahr über Stripe. Die Rechnung kommt automatisch.'],
                ['fa-globe', 'Online', 'Die Domain wird auf Sie registriert. DNS-Einträge und Nameserver stellen Sie im Kundenbereich ein.'],
            ] as $i => [$icon, $title, $text]): ?>
            <li class="ds-card p-6">
                <span class="w-10 h-10 rounded-lg grid place-items-center mb-3" style="background:var(--ds-navy-tint);color:var(--ds-navy-800)"><i class="fas <?= $icon ?>" aria-hidden="true"></i></span>
                <h3 class="font-display font-bold text-[17px]"><span class="tabular-nums" style="color:var(--ds-muted)"><?= $i + 1 ?>.</span> <?= $title ?></h3>
                <p class="text-[15px] mt-1.5" style="color:var(--ds-muted)"><?= $text ?></p>
            </li>
            <?php endforeach; ?>
        </ol>
    </div>
</section>

<section id="preise" class="py-16 md:py-20 bg-white" style="border-top:1px solid var(--ds-border);">
    <div class="ds-container max-w-3xl">
        <?php echo ds_section_head('Preise', 'Ein Preis im Jahr, auch fürs zweite', 'Kein Lockangebot im ersten Jahr. Jährlich im Voraus, zum Ende des bezahlten Jahres kündbar.', true); ?>
        <?php if ($tlds): ?>
        <div class="ds-card overflow-hidden">
            <table class="w-full text-[15px]">
                <caption class="sr-only">Preise je Endung</caption>
                <thead><tr style="background:var(--ds-surface-alt)"><th scope="col" class="text-left px-5 py-3 font-semibold">Endung</th><th scope="col" class="text-right px-5 py-3 font-semibold">Pro Jahr</th></tr></thead>
                <tbody>
                <?php foreach ($tlds as $tld => $t): ?>
                    <tr style="border-top:1px solid var(--ds-border)">
                        <th scope="row" class="text-left px-5 py-3 font-semibold">.<?= htmlspecialchars($tld) ?><?php if (!empty($t['description'])): ?> <span class="font-normal text-sm" style="color:var(--ds-muted)"><?= htmlspecialchars($t['description']) ?></span><?php endif; ?></th>
                        <td class="text-right px-5 py-3 tabular-nums"><?= formatPrice((float) $t['price_yearly']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="ds-hint mt-3"><?= htmlspecialchars(priceTaxNote(false)) ?> Ein Umzug kostet dasselbe und enthält das erste Jahr.</p>
        <?php else: ?>
        <p class="text-center" style="color:var(--ds-muted)">Die Preisliste folgt in Kürze.</p>
        <?php endif; ?>
    </div>
</section>

<section id="faq" class="py-16 md:py-20">
    <div class="ds-container max-w-3xl">
        <?php echo ds_section_head('Fragen', 'Häufige Fragen', '', true); ?>
        <div class="flex flex-col gap-3">
            <?php foreach ([
                ['Wem gehört die Domain?', 'Ihnen. Inhaber ist der Kunde mit Name, Firma und Anschrift aus dem Konto. Ich bin nur der Vermittler, registriert wird über meinen Partner Skrime.'],
                ['Kann ich die Domain später mitnehmen?', 'Ja. Den Auth-Code für den Umzug zu einem anderen Anbieter holen Sie sich jederzeit im Kundenbereich.'],
                ['Wie kündige ich?', 'Im Kundenbereich bei der Domain oder über den Kündigungsbutton unten auf jeder Seite, jederzeit zum Ende des bezahlten Jahres. Danach läuft die Domain aus.'],
                ['Funktioniert die Domain mit meinem Webspace?', 'Ja. Sie stellen im Kundenbereich die Nameserver oder einzelne DNS-Einträge auf Ihren Webspace ein, bei mir oder anderswo.'],
            ] as [$q, $a]): ?>
            <details class="ds-card px-5 py-4">
                <summary class="font-semibold cursor-pointer"><?= $q ?></summary>
                <p class="text-[15px] mt-2" style="color:var(--ds-muted)"><?= $a ?></p>
            </details>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php
$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';

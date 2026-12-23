<?php
/**
 * Wartungsbedingungen: Teil A (allgemein) und Teil B (Leistung je Paket). Der Text steht in includes/maintenance-terms.php.
 */
require_once __DIR__ . '/../../includes/maintenance-terms.php';

$pageTitle = 'Wartungsbedingungen – Dohmeyer Systems';
$pageDescription = 'Bedingungen und Leistungsbeschreibungen für Website-Wartung, Softwarepflege, Managed Minecraft und den Betrieb von HostDesk.';

$general  = maintenanceTermsGeneral();
$packages = maintenanceTermsPackages();

/** Absätze nummerieren, Aufzählungen als Liste; Texte stammen aus dem Code, enthalten bewusst Links */
$renderItems = function (array $items): string {
    $out = '';
    $n = 0;
    foreach ($items as $item) {
        if (is_array($item)) {
            $out .= '<ul class="list-disc pl-6 grid gap-1">';
            foreach ($item['list'] as $li) {
                $out .= '<li>' . $li . '</li>';
            }
            $out .= '</ul>';
        } else {
            $out .= '<p><strong>(' . ++$n . ')</strong> ' . $item . '</p>';
        }
    }
    return $out;
};

ob_start();
?>

<section class="py-12 md:py-16">
    <div class="ds-container" style="max-width:860px">
        <header class="mb-8">
            <p class="text-sm font-semibold mb-2" style="color:var(--ds-navy-600)">Ergänzung zu den <a href="/agb" class="underline underline-offset-2">AGB</a></p>
            <h1 class="font-display text-3xl md:text-[40px] font-extrabold leading-tight mb-3">Wartungsbedingungen</h1>
            <p class="text-[15px] leading-relaxed" style="color:var(--ds-muted)">
                Für Website-Wartung, Pflege von Individualsoftware, Managed Minecraft, Plugin-Flat und den Betrieb von HostDesk-Instanzen.
                Teil A gilt für alle, Teil B beschreibt, was jedes Paket enthält. Stand: <?= MAINTENANCE_TERMS_VERSION ?>.
            </p>
        </header>

        <nav class="ds-card p-6 mb-10 text-sm" aria-label="Inhalt">
            <h2 class="font-display text-lg font-bold mb-3">Inhalt</h2>
            <div class="grid gap-6 md:grid-cols-2">
                <div>
                    <p class="font-semibold mb-1.5">Teil A: Allgemeine Regeln</p>
                    <ol class="grid gap-1">
                        <?php foreach ($general as $s): ?>
                            <li><a href="#<?= $s['id'] ?>" class="underline underline-offset-2"><?= $s['num'] ?> <?= htmlspecialchars($s['title']) ?></a></li>
                        <?php endforeach; ?>
                    </ol>
                </div>
                <div>
                    <p class="font-semibold mb-1.5">Teil B: Leistungsbeschreibungen</p>
                    <ol class="grid gap-1">
                        <?php foreach ($packages as $p): ?>
                            <li><a href="#<?= $p['id'] ?>" class="underline underline-offset-2"><?= $p['num'] ?> <?= htmlspecialchars($p['title']) ?></a></li>
                        <?php endforeach; ?>
                    </ol>
                </div>
            </div>
        </nav>

        <h2 class="font-display text-2xl font-extrabold mb-5">Teil A: Allgemeine Regeln</h2>
        <div class="grid gap-4 mb-12">
            <?php foreach ($general as $s): ?>
                <section id="<?= $s['id'] ?>" class="ds-card p-6 md:p-7 scroll-mt-24">
                    <h3 class="font-display text-lg font-bold mb-3"><?= $s['num'] ?> <?= htmlspecialchars($s['title']) ?></h3>
                    <div class="grid gap-2.5 text-sm leading-relaxed"><?= $renderItems($s['items']) ?></div>
                </section>
            <?php endforeach; ?>
        </div>

        <h2 class="font-display text-2xl font-extrabold mb-2">Teil B: Leistungsbeschreibungen</h2>
        <p class="text-sm mb-5" style="color:var(--ds-muted)">Preise zur Orientierung; maßgeblich ist der Preis bei der Buchung oder im Angebot. <?= htmlspecialchars(priceTaxNote(false)) ?></p>
        <div class="grid gap-4 mb-10">
            <?php foreach ($packages as $p): ?>
                <section id="<?= $p['id'] ?>" class="ds-card p-6 md:p-7 scroll-mt-24">
                    <h3 class="font-display text-lg font-bold mb-2"><?= $p['num'] ?> <?= htmlspecialchars($p['title']) ?></h3>
                    <p class="text-sm leading-relaxed mb-4" style="color:var(--ds-muted)"><?= $p['intro'] ?></p>
                    <div class="grid gap-5">
                        <?php foreach ($p['tiers'] as $tier): ?>
                            <div>
                                <p class="text-sm font-semibold mb-1.5"><?= htmlspecialchars($tier['name']) ?> <span class="font-normal" style="color:var(--ds-muted)">· <?= htmlspecialchars($tier['price']) ?></span></p>
                                <ul class="list-disc pl-6 grid gap-1 text-sm leading-relaxed">
                                    <?php foreach ($tier['items'] as $li): ?><li><?= $li ?></li><?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($p['notes']): ?>
                        <div class="grid gap-1.5 text-sm leading-relaxed mt-5 pt-4" style="border-top:1px solid var(--ds-border)">
                            <?php foreach ($p['notes'] as $note): ?><p><?= $note ?></p><?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>

        <p class="text-sm" style="color:var(--ds-muted)">
            Für Geschäftskunden gibt es diese Regeln auch als unterschriebenen Wartungsvertrag mit Leistungsschein und Vertrag zur Auftragsverarbeitung.
            Schreiben Sie an <a href="mailto:vertrieb@dohmeyer-systems.de" class="underline underline-offset-2">vertrieb@dohmeyer-systems.de</a>.
        </p>
    </div>
</section>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';

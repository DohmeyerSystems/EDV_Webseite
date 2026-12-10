<?php
require_once __DIR__ . '/../includes/service-catalog.php';
$services = getServices();
// Je Block nach Preis aufsteigend; bei gleichem Preis Reihenfolge aus dem Katalog (usort ist stabil)
usort($services, fn($a, $b) => (float) $a['base_price'] <=> (float) $b['base_price']);
$blocks = [
    'projekte'     => array_values(array_filter($services, fn($s) => !serviceIsMonthly($s))),
    'monatspakete' => array_values(array_filter($services, fn($s) => serviceIsMonthly($s))),
];

// Kategorien für den Filter, in der Reihenfolge des Katalogs
$categories = [];
foreach ($services as $service) {
    if (!empty($service['category']) && !in_array($service['category'], $categories, true)) {
        $categories[] = $service['category'];
    }
}
$categoryOrder = array_keys(SERVICE_CATEGORIES);
$rank = fn($c) => array_search($c, $categoryOrder, true) === false ? 99 : array_search($c, $categoryOrder, true);
usort($categories, fn($a, $b) => $rank($a) <=> $rank($b));
// Filter: Zahl je Bereich und ein lesbarer Kurzname für ?bereich= (Zustand bleibt beim Teilen und Zurückgehen erhalten)
$categoryCount = array_count_values(array_column($services, 'category'));
$categorySlug  = fn($c) => trim(preg_replace('~[^a-z0-9]+~', '-', strtolower(serviceCategoryLabel($c))), '-');

$pageTitle = t('services.page_title');
$pageDescription = t('services.page_description');

ob_start();
?>

<?php
echo ds_hero([
    'title'   => t('services.hero_title_1') . ' <span class="text-gold-300">' . t('services.hero_title_2') . '</span>',
    'text'    => t('services.hero_subtitle'),
    'buttons' => [
        ['label' => t('landing.hero_cta_start_project'), 'href' => '/order', 'variant' => 'gold', 'icon' => 'fa-arrow-right'],
        ['label' => t('services.process_badge'), 'href' => '#ablauf', 'variant' => 'ghost-dark'],
    ],
]);
?>

<!-- Leistungen -->
<section class="py-14 md:py-20">
    <div class="ds-container">
        <div class="ds-filterbar flex items-center gap-2 mb-8 md:mb-10" role="group" aria-label="<?php echo t('services.filter_category'); ?>">
            <button type="button" onclick="filterCategory('all')" data-category="all" data-slug="" aria-pressed="true" class="category-btn ds-filter"><?php echo t('services.filter_all'); ?> <span class="ds-filter__count"><?php echo count($services); ?></span></button>
            <?php foreach ($categories as $category): ?>
                <button type="button" onclick="filterCategory(this.dataset.category)" data-category="<?php echo htmlspecialchars($category); ?>" data-slug="<?php echo $categorySlug($category); ?>" aria-pressed="false"
                        class="category-btn ds-filter"><?php echo htmlspecialchars(serviceCategoryLabel($category)); ?> <span class="ds-filter__count"><?php echo (int) $categoryCount[$category]; ?></span></button>
            <?php endforeach; ?>
        </div>
        <p id="filterStatus" class="sr-only" aria-live="polite"></p>

        <?php
        $blockHeads = [
            'projekte'     => [t('services.block_projects_title'), t('services.block_projects_text')],
            'monatspakete' => [t('services.block_packages_title'), t('services.block_packages_text')],
        ];
        foreach ($blocks as $blockId => $items): if (!$items) continue; [$blockTitle, $blockText] = $blockHeads[$blockId]; ?>
            <div class="service-block mb-14 last:mb-0" id="<?php echo $blockId; ?>">
                <div class="flex flex-col gap-1.5 mb-6 max-w-2xl">
                    <h2 class="font-display font-extrabold text-2xl md:text-[32px] leading-tight"><?php echo $blockTitle; ?></h2>
                    <p class="text-base" style="color:var(--ds-muted)"><?php echo $blockText; ?></p>
                </div>
                <div class="grid gap-5" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));">
                    <?php foreach ($items as $service):
                        $features = !empty($service['features']) ? (json_decode($service['features'], true) ?: []) : [];
                        $price    = servicePriceParts($service);
                        $monthly  = serviceIsMonthly($service);
                        $action   = serviceActionLabel($service);
                        $listId   = 'features-' . (int) $service['id'];
                    ?>
                        <article class="service-card ds-card p-7 flex flex-col gap-4" data-category="<?php echo htmlspecialchars($service['category']); ?>">
                            <div>
                                <h3 class="font-display text-[22px] font-bold"><?php echo htmlspecialchars($service['name']); ?></h3>
                                <p class="text-[15px] leading-relaxed mt-1.5" style="color:var(--ds-muted)"><?php echo htmlspecialchars($service['description']); ?></p>
                            </div>
                            <?php if ($features): ?>
                                <ul id="<?php echo $listId; ?>" class="ds-features grid gap-2 text-sm" aria-label="<?php echo t('services.features_title'); ?>">
                                    <?php foreach ($features as $feature): ?>
                                        <li class="flex gap-2.5 items-start"><i class="fas fa-check text-xs mt-1 ds-check" aria-hidden="true"></i><span><?php echo htmlspecialchars($feature); ?></span></li>
                                    <?php endforeach; ?>
                                </ul>
                                <?php if (count($features) > 3): ?>
                                    <button type="button" class="ds-features__more sm:hidden self-start inline-flex items-center gap-1.5 min-h-[44px] -my-2 text-sm font-semibold underline underline-offset-2" style="color:var(--ds-navy-700)"
                                            aria-expanded="false" aria-controls="<?php echo $listId; ?>"><?php $rest = count($features) - 3; echo $rest === 1 ? t('services.features_more_one') : sprintf(t('services.features_more'), $rest); ?><span class="sr-only"> – <?php echo htmlspecialchars($service['name']); ?></span></button>
                                <?php endif; ?>
                            <?php endif; ?>
                            <div class="flex flex-wrap items-end justify-between gap-4 mt-auto pt-4" style="border-top:1px solid var(--ds-border)">
                                <div>
                                    <span class="block text-xs" style="color:var(--ds-muted)"><?php echo htmlspecialchars($price['prefix']); ?></span>
                                    <strong class="font-display text-[28px] leading-none"><?php echo $price['amount']; ?></strong><?php if ($price['suffix']): ?><span class="text-sm ml-1" style="color:var(--ds-muted)"><?php echo htmlspecialchars($price['suffix']); ?></span><?php endif; ?>
                                </div>
                                <a href="<?php echo serviceOrderUrl($service); ?>" class="ds-btn ds-btn--navy ds-btn--sm"
                                   aria-label="<?php echo htmlspecialchars($action . ': ' . $service['name']); ?>">
                                    <?php echo $action; ?> <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
                                </a>
                            </div>
                            <?php if (($service['price_model'] ?? '') === 'fixed'): // F36: warum anfragen statt direkt buchen ?>
                                <p class="text-sm -mt-1" style="color:var(--ds-muted)"><?php echo t('services.fixed_note'); ?></p>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <p class="text-sm mt-8" style="color:var(--ds-muted)"><?php echo htmlspecialchars(priceTaxNote(false)); ?></p>
    </div>
</section>

<!-- Ablauf -->
<section id="ablauf" class="py-16 md:py-24 bg-white" style="border-bottom:1px solid var(--ds-border);">
    <div class="ds-container">
        <?php echo ds_section_head(t('services.process_badge'), t('services.process_title_1') . ' ' . t('services.process_title_2'), t('services.process_subtitle')); ?>
        <?php echo ds_steps(array_map(fn($n) => ['title' => t("services.process_step{$n}_title"), 'text' => t("services.process_step{$n}_desc")], [1, 2, 3, 4])); ?>
    </div>
</section>

<!-- FAQ (gleicher Grund wie das Kontakt-Band darunter: unten kein eigener Abstand) -->
<section class="pt-16 md:pt-20">
    <div class="ds-container">
        <?php echo ds_section_head(t('services.faq_badge'), t('services.faq_title'), t('services.faq_subtitle'), true); ?>
        <?php echo ds_faq(array_map(fn($n) => ['q' => t("services.faq_q{$n}"), 'a' => t("services.faq_a{$n}")], [2, 3, 4, 1]))   // Käuferfragen zuerst, Technik zuletzt; ?>
    </div>
</section>



<script>
// Filter nach Bereich: blendet Karten und leere Blöcke aus; der Zustand der Knöpfe steht in aria-pressed
// Handy: Karten zeigen drei Leistungen, der Knopf klappt den Rest auf
document.querySelectorAll('.ds-features__more').forEach(function (btn) {
    var label = btn.firstChild;   // Textknoten; der Name der Leistung (sr-only) bleibt stehen
    var more = label.nodeValue;
    btn.addEventListener('click', function () {
        var list = document.getElementById(btn.getAttribute('aria-controls'));
        var open = list.classList.toggle('is-open');
        btn.setAttribute('aria-expanded', String(open));
        label.nodeValue = open ? <?php echo json_encode(t('services.features_less')); ?> : more;
    });
});
function filterCategory(category, silent) {
    var total = 0, slug = '';
    document.querySelectorAll('.category-btn').forEach(function (btn) {
        var on = btn.dataset.category === category;
        btn.setAttribute('aria-pressed', String(on));
        if (on) slug = btn.dataset.slug;
    });
    document.querySelectorAll('.service-block').forEach(function (block) {
        var visible = 0;
        block.querySelectorAll('.service-card').forEach(function (card) {
            var show = category === 'all' || card.dataset.category === category;
            card.hidden = !show;
            if (show) visible++;
        });
        block.hidden = visible === 0;
        total += visible;
    });
    // Zustand in der URL (teilbar, Zurück-Taste) und Ansage für Screenreader
    var url = new URL(location.href);
    if (slug) url.searchParams.set('bereich', slug); else url.searchParams.delete('bereich');
    history.replaceState(null, '', url);
    if (!silent) document.getElementById('filterStatus').textContent =
        (total === 1 ? <?php echo json_encode(t('services.filter_status_one')); ?> : <?php echo json_encode(t('services.filter_status')); ?>.replace('%d', total));
}
(function () {
    var slug = new URLSearchParams(location.search).get('bereich');
    var btn = slug && document.querySelector('.category-btn[data-slug="' + CSS.escape(slug) + '"]');
    if (btn) filterCategory(btn.dataset.category, true);
})();
</script>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>
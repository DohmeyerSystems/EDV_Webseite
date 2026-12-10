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
            <button type="button" onclick="filterCategory('all')" data-category="all" aria-pressed="true" class="category-btn ds-filter"><?php echo t('services.filter_all'); ?></button>
            <?php foreach ($categories as $category): ?>
                <button type="button" onclick="filterCategory(this.dataset.category)" data-category="<?php echo htmlspecialchars($category); ?>" aria-pressed="false"
                        class="category-btn ds-filter"><?php echo htmlspecialchars(serviceCategoryLabel($category)); ?></button>
            <?php endforeach; ?>
        </div>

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
                                <span class="text-sm" style="color:var(--ds-muted)"><?php echo htmlspecialchars(serviceCategoryLabel($service['category'])); ?></span>
                                <h3 class="font-display text-[22px] font-bold mt-0.5"><?php echo htmlspecialchars($service['name']); ?></h3>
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

<!-- Technologien -->
<section class="py-16 md:py-20">
    <div class="ds-container grid lg:grid-cols-[1fr_2fr] gap-8 items-start">
        <?php echo ds_section_head(t('services.tech_badge'), t('services.tech_title_1') . ' ' . t('services.tech_title_2'), t('services.tech_subtitle')); ?>
        <ul class="flex flex-wrap gap-2.5">
            <?php foreach ([
                ['fab fa-php', 'PHP'], ['fab fa-js', 'JavaScript'], ['fab fa-react', 'React'], ['fas fa-database', 'MySQL'],
                ['fab fa-java', 'Java'], ['fab fa-node-js', 'Node.js'], ['fab fa-docker', 'Docker'], ['fab fa-aws', 'AWS'],
                ['fab fa-git-alt', 'Git'], ['fab fa-linux', 'Linux'], ['fas fa-server', 'Nginx'], ['fas fa-bolt', 'Redis'],
            ] as [$icon, $name]): ?>
                <li class="inline-flex items-center gap-2.5 text-sm font-medium bg-white px-4 py-2.5 rounded-lg" style="border:1px solid var(--ds-border)"><i class="<?php echo $icon; ?>" style="color:var(--ds-gold-dark)" aria-hidden="true"></i><?php echo $name; ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>

<!-- FAQ -->
<section class="py-16 md:py-20 bg-white" style="border-top:1px solid var(--ds-border);">
    <div class="ds-container">
        <?php echo ds_section_head(t('services.faq_badge'), t('services.faq_title'), t('services.faq_subtitle'), true); ?>
        <?php echo ds_faq(array_map(fn($n) => ['q' => t("services.faq_q{$n}"), 'a' => t("services.faq_a{$n}")], [1, 2, 3, 4])); ?>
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
function filterCategory(category) {
    document.querySelectorAll('.category-btn').forEach(function (btn) {
        btn.setAttribute('aria-pressed', String(btn.dataset.category === category));
    });
    document.querySelectorAll('.service-block').forEach(function (block) {
        var visible = 0;
        block.querySelectorAll('.service-card').forEach(function (card) {
            var show = category === 'all' || card.dataset.category === category;
            card.hidden = !show;
            if (show) visible++;
        });
        block.hidden = visible === 0;
    });
}
</script>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>
<?php
$pageTitle = t('projects.page_title');
$pageDescription = 'Referenzen von Dohmeyer Systems: Hosting-Plattformen, Webshops, Panels und FiveM-Scripts – alles live im Einsatz.';

require_once __DIR__ . '/../includes/project-showcases.php';

// Filter
$category = $_GET['kategorie'] ?? 'alle';
$db = getDB();

$categories = $db->fetchAll("SELECT DISTINCT category FROM projects WHERE is_public = 1 ORDER BY category");

if ($category === 'alle') {
    $projects = $db->fetchAll("SELECT * FROM projects WHERE is_public = 1 ORDER BY sort_order ASC, created_at DESC");
} else {
    $projects = $db->fetchAll("SELECT * FROM projects WHERE is_public = 1 AND category = ? ORDER BY sort_order ASC, created_at DESC", [$category]);
}

$statusLabel = fn($s) => match ($s) {
    'live'        => '<span class="ds-live ds-live--light">LIVE</span>',
    'in_progress' => '<span class="text-[11px] font-bold tracking-[.08em] px-2 py-1 rounded-full" style="background:var(--ds-gold-tint);color:var(--ds-gold-ink)">IN ARBEIT</span>',
    default       => '<span class="text-[11px] font-bold tracking-[.08em] px-2 py-1 rounded-full" style="background:#E3E9F2;color:var(--ds-navy-700)">ABGESCHLOSSEN</span>',
};

ob_start();

echo ds_hero([
    'eyebrow' => t('projects.hero_badge'),
    'title'   => 'Was ich <span class="text-gold-300">gebaut habe.</span>',
    'text'    => 'Keine Konzepte, keine Mockups – alles davon läuft live. Von der Hosting-Plattform mit eigenem Panel bis zum FiveM-Store mit eigenen Scripts.',
    'buttons' => [
        ['label' => t('projects.cta_contact_now'), 'href' => '/order', 'variant' => 'gold', 'icon' => 'fa-arrow-right'],
        ['label' => t('projects.cta_discover_services'), 'href' => '/services', 'variant' => 'ghost-dark'],
    ],
]);
?>

<section class="py-14 md:py-20">
    <div class="ds-container">
        <?php if (count($categories) > 1): ?>
        <nav aria-label="Kategorien" class="flex flex-wrap gap-2 mb-10">
            <?php
            $chip = function ($href, $label, $active) {
                $style = $active ? 'background:#0F1D33;color:#fff;border-color:#0F1D33' : 'background:#fff;color:#0E1A2B;border-color:#C9D2E0';
                return '<a href="' . $href . '" class="inline-flex items-center px-4 rounded-full text-sm font-semibold border" style="min-height:40px;' . $style . '"' . ($active ? ' aria-current="page"' : '') . '>' . $label . '</a>';
            };
            echo $chip('/projekte', t('projects.all_projects'), $category === 'alle');
            foreach ($categories as $cat) {
                echo $chip('/projekte?kategorie=' . urlencode($cat['category']), htmlspecialchars($cat['category']), $category === $cat['category']);
            }
            ?>
        </nav>
        <?php endif; ?>

        <?php if (empty($projects)): ?>
            <div class="ds-card p-12 text-center">
                <h2 class="font-display text-2xl font-bold mb-2"><?php echo t('projects.no_projects_title'); ?></h2>
                <p style="color:var(--ds-muted)"><?php echo t('projects.no_projects_text'); ?></p>
                <a href="/projekte" class="ds-btn ds-btn--navy mt-6"><?php echo t('projects.show_all_projects'); ?></a>
            </div>
        <?php else: ?>
            <div class="flex flex-col gap-10">
                <?php foreach ($projects as $i => $project):
                    $sc = getProjectShowcase($project);
                    $tech = $project['technologies'] ? array_map('trim', explode(',', $project['technologies'])) : [];
                    $reverse = $i % 2 === 1;
                ?>
                    <article class="ds-card overflow-hidden grid lg:grid-cols-2" data-reveal>
                        <a href="/projekt/<?php echo htmlspecialchars($project['slug']); ?>" class="flex items-center justify-center relative self-stretch <?php echo $reverse ? 'lg:order-2' : ''; ?>" style="background:var(--ds-navy-800)" tabindex="-1" aria-hidden="true">
                            <?php $img = ds_project_image($project, $sc); if ($img): ?>
                                <img src="<?php echo htmlspecialchars($img); ?>" alt="" loading="lazy" class="w-full h-auto object-contain" style="aspect-ratio:16/10">
                            <?php else: ?>
                                <span class="ds-waves w-full flex items-center justify-center p-10" style="aspect-ratio:16/10">
                                    <span class="font-display font-extrabold text-white text-3xl text-center"><?php echo htmlspecialchars($project['client'] ?: $project['title']); ?></span>
                                </span>
                            <?php endif; ?>
                        </a>
                        <div class="p-7 md:p-10 flex flex-col gap-4">
                            <div class="flex flex-wrap items-center gap-3">
                                <?php echo $statusLabel($project['status']); ?>
                                <span class="text-xs font-bold tracking-[.1em] uppercase" style="color:var(--ds-gold-dark)"><?php echo htmlspecialchars($project['category']); ?></span>
                            </div>
                            <div>
                                <p class="font-display font-bold text-lg" style="color:var(--ds-muted)"><?php echo htmlspecialchars($project['client']); ?></p>
                                <h2 class="font-display font-extrabold text-2xl md:text-[30px] leading-tight mt-1">
                                    <a href="/projekt/<?php echo htmlspecialchars($project['slug']); ?>" class="hover:underline underline-offset-4"><?php echo htmlspecialchars($project['title']); ?></a>
                                </h2>
                            </div>
                            <p class="text-[15px] leading-relaxed" style="color:var(--ds-muted)"><?php echo htmlspecialchars(ds_plain_excerpt($project['description'], 280)); ?></p>
                            <?php if ($sc && $sc['services']): ?>
                                <ul class="grid gap-2 text-sm" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,160px),1fr));">
                                    <?php foreach ($sc['services'] as $sv): ?>
                                        <li class="flex items-center gap-2"><i class="fas <?php echo htmlspecialchars(preg_replace('/[^a-z0-9-]/', '', $sv['icon'] ?? '') ?: 'fa-check'); ?> text-xs" style="color:var(--ds-gold-dark)" aria-hidden="true"></i><?php echo htmlspecialchars($sv['title'] ?? ''); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            <?php if ($tech): ?>
                                <ul class="flex flex-wrap gap-1.5">
                                    <?php foreach (array_slice($tech, 0, 6) as $tt): ?>
                                        <li class="font-mono text-xs px-2 py-1 rounded-md" style="background:var(--ds-info-bg);color:var(--ds-ink-soft)"><?php echo htmlspecialchars($tt); ?></li>
                                    <?php endforeach; ?>
                                    <?php if (count($tech) > 6): ?><li class="font-mono text-xs px-2 py-1" style="color:var(--ds-muted)">+<?php echo count($tech) - 6; ?></li><?php endif; ?>
                                </ul>
                            <?php endif; ?>
                            <div class="flex flex-wrap gap-3 mt-auto pt-2">
                                <a href="/projekt/<?php echo htmlspecialchars($project['slug']); ?>" class="ds-btn ds-btn--navy ds-btn--sm">Fallstudie ansehen <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i></a>
                                <?php if (!empty($project['project_url'])): ?>
                                    <a href="<?php echo htmlspecialchars($project['project_url']); ?>" target="_blank" rel="noopener" class="ds-btn ds-btn--light ds-btn--sm"><?php echo htmlspecialchars(preg_replace('#^https?://#', '', rtrim($project['project_url'], '/'))); ?> <i class="fas fa-arrow-up-right-from-square text-xs" aria-hidden="true"></i></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<script>
(function () {
    var els = document.querySelectorAll('[data-reveal]');
    if (!('IntersectionObserver' in window)) { els.forEach(function (e) { e.classList.add('revealed'); }); return; }
    var o = new IntersectionObserver(function (en) { en.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('revealed'); o.unobserve(e.target); } }); }, { threshold: .1 });
    els.forEach(function (e) { o.observe(e); });
})();
</script>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>

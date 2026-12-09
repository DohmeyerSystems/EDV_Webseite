<?php
$slug = $_GET['slug'] ?? null;
if (!$slug) {
    header('Location: /projekte');
    exit;
}

$db = getDB();
$project = $db->fetch("SELECT * FROM projects WHERE slug = ? AND is_public = 1", [$slug]);
if (!$project) {
    require_once __DIR__ . '/404.php';
    exit;
}

require_once __DIR__ . '/../includes/project-showcases.php';
$sc = getProjectShowcase($project);
$icon = fn($i) => htmlspecialchars(preg_replace('/[^a-z0-9-]/', '', (string) $i) ?: 'fa-check');

$pageTitle = htmlspecialchars(ds_project_name($project)) . ' – Referenz | Dohmeyer Systems';
$pageDescription = htmlspecialchars(ds_plain_excerpt($project['description'], 160));

$technologies = $project['technologies'] ? array_map('trim', explode(',', $project['technologies'])) : [];
$others = $db->fetchAll("SELECT * FROM projects WHERE is_public = 1 AND id != ? ORDER BY sort_order ASC LIMIT 2", [$project['id']]);

$statusText = match ($project['status']) {
    'live'        => 'Live im Einsatz',
    'in_progress' => 'In Arbeit',
    'archived'    => 'Archiviert',
    default       => 'Abgeschlossen',
};
$host = !empty($project['project_url']) ? preg_replace('#^https?://#', '', rtrim($project['project_url'], '/')) : '';

ob_start();
?>

<!-- Hero -->
<section class="ds-waves text-white" style="background:var(--ds-navy-800);">
    <div class="ds-container pt-10 pb-16 md:pb-20">
        <nav aria-label="Brotkrumen" class="text-sm mb-8" style="color:var(--ds-muted-dark)">
            <a href="/projekte" class="hover:text-white"><i class="fas fa-arrow-left text-xs mr-1.5" aria-hidden="true"></i>Alle Projekte</a>
        </nav>
        <div class="grid lg:grid-cols-[1fr_1.15fr] gap-12 items-center">
            <div class="flex flex-col gap-5 min-w-0">
                <div class="flex flex-wrap items-center gap-3">
                    <?php if ($project['status'] === 'live'): ?><span class="ds-live">LIVE</span><?php endif; ?>
                    <span class="text-sm" style="color:var(--ds-muted-dark)"><?php echo htmlspecialchars($project['category']); ?></span>
                </div>
                <h1 class="font-display font-extrabold leading-[1.06] tracking-tight" style="font-size:clamp(34px,4.4vw,56px);">
                    <?php echo htmlspecialchars(ds_project_name($project)); ?>
                </h1>
                <p class="text-xl font-display font-semibold" style="color:var(--ds-gold-light)"><?php echo htmlspecialchars(($sc['tagline'] ?? '') !== '' ? $sc['tagline'] : $project['title']); ?></p>
                <p class="text-lg leading-relaxed" style="color:var(--ds-line-light)"><?php echo htmlspecialchars(ds_plain_excerpt($project['description'], 320)); ?></p>
                <div class="flex flex-wrap gap-3 mt-1">
                    <?php if ($host): ?>
                        <a href="<?php echo htmlspecialchars($project['project_url']); ?>" target="_blank" rel="noopener" class="ds-btn ds-btn--ghost-dark"><?php echo htmlspecialchars($host); ?> besuchen <i class="fas fa-arrow-up-right-from-square text-sm" aria-hidden="true"></i></a>
                    <?php endif; ?>
                    <a href="/order" class="ds-btn ds-btn--gold">Ähnliches Projekt anfragen <i class="fas fa-arrow-right text-sm" aria-hidden="true"></i></a>
                </div>
            </div>
            <?php $heroImg = ds_project_image($project, $sc); if ($heroImg): ?>
                <div class="min-w-0">
                    <img src="<?php echo htmlspecialchars($heroImg); ?>" alt="Ansicht von <?php echo htmlspecialchars(ds_project_name($project)); ?>" class="w-full h-auto rounded-[14px]" style="box-shadow:0 30px 80px rgba(0,0,0,.45);border:1px solid rgba(255,255,255,.10)">
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if ($sc && !empty($sc['stats'])) echo ds_stats(array_map(fn($s) => ['value' => htmlspecialchars($s['value'] ?? ''), 'label' => htmlspecialchars($s['label'] ?? '')], $sc['stats'])); ?>

<!-- Steckbrief + Leistungen -->
<section class="py-16 md:py-24">
    <div class="ds-container grid lg:grid-cols-[320px_1fr] gap-10 items-start">
        <aside class="ds-card p-6 flex flex-col gap-4 lg:sticky" style="top:96px">
            <h2 class="font-display font-bold text-lg">Steckbrief</h2>
            <dl class="flex flex-col gap-3 text-sm">
                <div><dt class="text-xs uppercase tracking-[.08em] font-semibold" style="color:var(--ds-muted)">Projekt</dt><dd class="font-semibold"><?php echo htmlspecialchars(ds_project_name($project)); ?></dd></div>
                <?php if ($sc && $sc['role'] !== ''): ?><div><dt class="text-xs uppercase tracking-[.08em] font-semibold" style="color:var(--ds-muted)">Rolle</dt><dd class="font-semibold"><?php echo htmlspecialchars($sc['role']); ?></dd></div><?php endif; ?>
                <div><dt class="text-xs uppercase tracking-[.08em] font-semibold" style="color:var(--ds-muted)">Kategorie</dt><dd class="font-semibold"><?php echo htmlspecialchars($project['category']); ?></dd></div>
                <div><dt class="text-xs uppercase tracking-[.08em] font-semibold" style="color:var(--ds-muted)">Status</dt><dd class="font-semibold"><?php echo $statusText; ?></dd></div>
                <?php if (!empty($project['year'])): ?><div><dt class="text-xs uppercase tracking-[.08em] font-semibold" style="color:var(--ds-muted)">Seit</dt><dd class="font-semibold"><?php echo (int) $project['year']; ?></dd></div><?php endif; ?>
                <?php if ($host): ?><div><dt class="text-xs uppercase tracking-[.08em] font-semibold" style="color:var(--ds-muted)">Website</dt><dd><a href="<?php echo htmlspecialchars($project['project_url']); ?>" target="_blank" rel="noopener" class="font-semibold underline underline-offset-4"><?php echo htmlspecialchars($host); ?></a></dd></div><?php endif; ?>
            </dl>
            <?php if ($technologies): ?>
                <div>
                    <h3 class="text-xs uppercase tracking-[.08em] font-semibold mb-2" style="color:var(--ds-muted)">Technologien</h3>
                    <ul class="flex flex-wrap gap-1.5">
                        <?php foreach ($technologies as $tt): ?><li class="font-mono text-xs px-2 py-1 rounded-md" style="background:var(--ds-info-bg);color:var(--ds-ink-soft)"><?php echo htmlspecialchars($tt); ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </aside>

        <div class="flex flex-col gap-14 min-w-0">
            <?php
            $longText = trim((string) ($project['content'] ?? ''));
            if ($longText === '' && (mb_strlen($project['description']) > 320 || preg_match('/\*\*|^#{1,4}\s|^\s*[-*]\s/m', $project['description']))) {
                $longText = $project['description'];
            }
            if ($longText !== ''): ?>
                <div>
                    <?php echo ds_section_head('Über das Projekt', htmlspecialchars($sc['tagline'] ?? '') !== '' ? 'Die Geschichte dahinter' : htmlspecialchars($project['title'])); ?>
                    <div class="ds-prose"><?php echo ds_markdown_light($longText); ?></div>
                </div>
            <?php endif; ?>
            <?php if ($sc): ?>
                <?php if (!empty($sc['services'])): ?>
                <div>
                    <?php echo ds_section_head('Umsetzung', 'Was ich gebaut habe'); ?>
                    <?php echo ds_feature_grid(array_map(fn($s) => ['icon' => $icon($s['icon'] ?? ''), 'title' => htmlspecialchars($s['title'] ?? ''), 'text' => htmlspecialchars($s['text'] ?? '')], $sc['services']), 240); ?>
                </div>
                <?php endif; ?>

                <?php if (!empty($sc['gallery'])): ?>
                <div>
                    <?php echo ds_section_head('Einblicke', 'So sieht es live aus'); ?>
                    <div class="grid gap-6">
                        <?php foreach ($sc['gallery'] as $g): $src = $g['src'] ?? ''; $alt = $g['alt'] ?? ''; if ($src === '') continue; ?>
                            <figure class="ds-card overflow-hidden">
                                <div class="flex items-center gap-2 px-4 py-3" style="background:var(--ds-navy-700)">
                                    <span class="w-2.5 h-2.5 rounded-full" style="background:var(--ds-ink-soft)"></span><span class="w-2.5 h-2.5 rounded-full" style="background:var(--ds-ink-soft)"></span><span class="w-2.5 h-2.5 rounded-full" style="background:var(--ds-ink-soft)"></span>
                                    <span class="ml-3 font-mono text-xs" style="color:var(--ds-line-light)"><?php echo htmlspecialchars($host); ?></span>
                                </div>
                                <img src="<?php echo htmlspecialchars($src); ?>" alt="<?php echo htmlspecialchars($alt); ?>" loading="lazy" class="block w-full h-auto">
                                <figcaption class="px-5 py-3 text-sm" style="color:var(--ds-muted)"><?php echo htmlspecialchars($alt); ?></figcaption>
                            </figure>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if ($others): ?>
<section class="py-16 bg-white" style="border-top:1px solid var(--ds-border);">
    <div class="ds-container">
        <?php echo ds_section_head('Weitere Referenzen', 'Mehr aus meiner Werkstatt'); ?>
        <div class="grid gap-5" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));">
            <?php foreach ($others as $o): ?>
                <a href="/projekt/<?php echo htmlspecialchars($o['slug']); ?>" class="ds-card overflow-hidden flex flex-col">
                    <?php if ($o['featured_image']): ?><img src="<?php echo htmlspecialchars($o['featured_image']); ?>" alt="" loading="lazy" class="w-full object-cover" style="aspect-ratio:16/9"><?php endif; ?>
                    <span class="p-5 flex flex-col gap-1">
                        <span class="text-xs font-bold tracking-[.1em] uppercase" style="color:var(--ds-gold-dark)"><?php echo htmlspecialchars($o['category']); ?></span>
                        <strong class="font-display text-lg"><?php echo htmlspecialchars(ds_project_name($o)); ?></strong>
                        <span class="text-sm" style="color:var(--ds-muted)"><?php echo htmlspecialchars($o['title']); ?></span>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>

<?php
$pageTitle = t('meta.default_title');
$pageDescription = t('meta.default_description');

// Auf der Startseite je Bereich der erste Service aus dem Katalog (drei Karten; der Rest steht auf /services)
$services = [];
foreach (getServices() as $s) {
    if (!isset($services[$s['category']])) $services[$s['category']] = $s;
}
$services = array_values($services);

$db = getDB();
// Referenzprojekte für die Startseite
$featuredProjects = $db->fetchAll("SELECT * FROM projects WHERE is_featured = 1 AND is_public = 1 ORDER BY sort_order ASC LIMIT 3");
// Hero: erstes Referenzprojekt mit Bild; Foto des Inhabers, sobald es im Repo liegt
$heroProject = $featuredProjects[0] ?? null;
// Im Browserrahmen nur der reine Screenshot (…-start.webp); das Titelbild ist schon ein Mockup mit eigenem Rahmen
$heroImage = '';
if (!empty($heroProject['featured_image'])) {
    $start = preg_replace('~\.(webp|jpe?g|png)$~i', '-start.webp', $heroProject['featured_image']);
    $heroImage = is_file(__DIR__ . '/..' . $start) ? $start : '';
}
$heroHost = $heroProject && !empty($heroProject['project_url']) ? preg_replace('~^www\.~', '', (string) parse_url($heroProject['project_url'], PHP_URL_HOST)) : '';
$ownerPhoto = '';
foreach (['webp', 'jpg', 'png'] as $ext) {
    if (is_file(__DIR__ . "/../assets/img/phil-dohmeyer.$ext")) { $ownerPhoto = "/assets/img/phil-dohmeyer.$ext"; break; }
}
$projectStatus = fn($p) => ['live' => 'LIVE', 'in_progress' => t('home.status_in_progress')][$p['status'] ?? ''] ?? '';

// Günstigster Discord-Bot-Tarif (Fallback, falls Tabelle fehlt)
$discordFrom = 1.99;
try {
    $row = $db->fetch("SELECT MIN(monthly_price) AS p FROM discord_bot_plans WHERE is_active = 1");
    if (!empty($row['p'])) $discordFrom = (float) $row['p'];
} catch (Throwable $e) { /* Fallback behalten */ }

require_once __DIR__ . '/../includes/products.php';
$fmt = fn($v) => number_format((float) $v, 2, ',', '.') . ' €';

ob_start();
?>

<!-- Hero: ohne Einblenden, der erste Bildschirm steht sofort da -->
<section class="ds-waves text-white" style="background:var(--ds-navy-800);">
    <div class="ds-container py-16 md:py-24">
        <div class="grid lg:grid-cols-[1.05fr_1fr] gap-12 lg:gap-16 items-center">
            <div class="flex flex-col gap-6 min-w-0">
                <h1 class="font-display font-extrabold leading-[1.04] tracking-tight" style="font-size:clamp(34px,5.4vw,68px);">
                    <?php echo t('home.hero_title'); ?>
                </h1>
                <p class="text-lg md:text-xl leading-relaxed max-w-xl" style="color:var(--ds-line-light);"><?php echo t('home.hero_subtitle'); ?></p>
                <div class="flex flex-wrap gap-3 mt-1">
                    <?php if (isLoggedIn()): ?>
                        <a href="/dashboard" class="ds-btn ds-btn--light"><?php echo t('landing.hero_cta_dashboard'); ?> <i class="fas fa-arrow-right text-sm" aria-hidden="true"></i></a>
                        <a href="/services" class="ds-btn ds-btn--ghost-dark"><?php echo t('landing.hero_cta_services'); ?></a>
                    <?php else: ?>
                        <a href="/order" class="ds-btn ds-btn--gold"><?php echo t('landing.hero_cta_start_project'); ?> <i class="fas fa-arrow-right text-sm" aria-hidden="true"></i></a>
                        <a href="/services" class="ds-btn ds-btn--ghost-dark"><?php echo t('landing.hero_cta_services'); ?></a>
                    <?php endif; ?>
                </div>
                <?php if (!isLoggedIn()): ?>
                    <p class="text-sm" style="color:var(--ds-muted-dark)"><i class="fas fa-check mr-1.5" style="color:var(--ds-gold-light)" aria-hidden="true"></i><?php echo t('home.hero_note'); ?></p>
                <?php endif; ?>
                <?php if ($heroProject && $heroImage): // Handy: das Referenzprojekt als kompakte Karte statt des großen Bildes ?>
                    <a href="/projekt/<?php echo htmlspecialchars($heroProject['slug']); ?>" class="sm:hidden flex items-center gap-3 rounded-xl p-2.5 pr-4 mt-1" style="background:var(--ds-navy-700);border:1px solid rgba(255,255,255,.12);">
                        <img src="<?php echo htmlspecialchars($heroImage); ?>" alt="" width="96" height="47" loading="lazy" class="w-24 h-auto rounded-md flex-shrink-0" style="border:1px solid rgba(255,255,255,.10)">
                        <span class="flex flex-col gap-1 leading-tight min-w-0">
                            <span class="flex items-center gap-2">
                                <strong class="text-sm text-white truncate"><?php echo htmlspecialchars($heroProject['client'] ?: $heroProject['title']); ?></strong>
                                <?php if (($heroProject['status'] ?? '') === 'live'): ?><span class="ds-live">LIVE</span><?php endif; ?>
                            </span>
                            <span class="text-xs" style="color:var(--ds-muted-dark)"><?php echo t('home.hero_shot_caption'); ?></span>
                        </span>
                        <i class="fas fa-arrow-right text-xs ml-auto" style="color:var(--ds-gold-light)" aria-hidden="true"></i>
                    </a>
                <?php endif; ?>
            </div>

            <!-- Hero-Visual: echtes Projekt im Browserrahmen, sonst das Code-Fenster -->
            <?php if ($heroProject && $heroImage): ?>
            <a href="/projekt/<?php echo htmlspecialchars($heroProject['slug']); ?>" class="ds-hero-shot relative hidden sm:block pb-10 min-w-0">
                <span class="block rounded-[14px] overflow-hidden" style="background:var(--ds-navy-900);border:1px solid rgba(255,255,255,.10);box-shadow:0 30px 80px rgba(0,0,0,.45);">
                    <span class="flex items-center gap-2 px-4 py-2.5" style="border-bottom:1px solid rgba(255,255,255,.08);">
                        <span class="w-2.5 h-2.5 rounded-full" style="background:var(--ds-ink-soft)"></span>
                        <span class="w-2.5 h-2.5 rounded-full" style="background:var(--ds-ink-soft)"></span>
                        <span class="w-2.5 h-2.5 rounded-full" style="background:var(--ds-ink-soft)"></span>
                        <?php if ($heroHost): ?><span class="ml-3 text-xs px-3 py-1 rounded-md" style="background:rgba(255,255,255,.06);color:var(--ds-muted-dark)"><?php echo htmlspecialchars($heroHost); ?></span><?php endif; ?>
                    </span>
                    <img src="<?php echo htmlspecialchars($heroImage); ?>" alt="<?php echo htmlspecialchars(sprintf(t('home.hero_shot_alt'), $heroProject['client'] ?: $heroProject['title'])); ?>"
                         width="1568" height="772" class="block w-full h-auto" fetchpriority="high">
                </span>
                <span class="absolute left-0 sm:-left-4 bottom-0 flex items-center gap-3 rounded-xl px-4 py-3" style="background:var(--ds-navy-700);border:1px solid rgba(255,255,255,.12);box-shadow:0 16px 40px rgba(0,0,0,.35);">
                    <?php if (($heroProject['status'] ?? '') === 'live'): ?><span class="ds-live">LIVE</span><?php endif; ?>
                    <span class="flex flex-col leading-tight">
                        <strong class="text-sm text-white"><?php echo htmlspecialchars($heroProject['client'] ?: $heroProject['title']); ?></strong>
                        <span class="text-xs" style="color:var(--ds-muted-dark)"><?php echo t('home.hero_shot_caption'); ?></span>
                    </span>
                    <i class="fas fa-arrow-right text-xs ml-1" style="color:var(--ds-gold-light)" aria-hidden="true"></i>
                </span>
            </a>
            <?php else: ?>
            <div class="relative hidden sm:block pb-10 min-w-0" aria-hidden="true">
                <div class="rounded-[14px] overflow-hidden" style="background:var(--ds-navy-900);border:1px solid rgba(255,255,255,.10);box-shadow:0 30px 80px rgba(0,0,0,.45);">
                    <div class="flex items-center gap-2 px-4 py-3" style="border-bottom:1px solid rgba(255,255,255,.08);">
                        <span class="w-2.5 h-2.5 rounded-full" style="background:var(--ds-ink-soft)"></span>
                        <span class="w-2.5 h-2.5 rounded-full" style="background:var(--ds-ink-soft)"></span>
                        <span class="w-2.5 h-2.5 rounded-full" style="background:var(--ds-ink-soft)"></span>
                        <span class="ml-3 font-mono text-xs" style="color:var(--ds-muted-dark)">ProfileListener.java</span>
                    </div>
<pre class="m-0 px-6 pt-5 pb-7 font-mono text-[13px] md:text-sm leading-7 overflow-hidden" style="color:var(--ds-nav-text)"><span style="color:var(--ds-gold-light)">@EventHandler</span>
<span style="color:var(--ds-code-keyword)">public void</span> onJoin(PlayerJoinEvent event) {
    profiles.load(event.getPlayer())
        .thenAccept(<span style="color:var(--ds-code-keyword)">this</span>::greet)
        .exceptionally(log::warn);
}

<span style="color:var(--ds-code-comment)"><?php echo t('home.hero_code_comment'); ?></span></pre>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Versprechen -->
<section aria-label="Versprechen" class="text-white" style="background:var(--ds-navy-900);border-top:1px solid rgba(255,255,255,.06);">
    <div class="ds-container py-7 grid gap-6" style="grid-template-columns:repeat(auto-fit,minmax(230px,1fr));">
        <?php
        $trust = [
            ['fa-user-group', 'home.trust_1_title', 'home.trust_1_text'],
            ['fa-file-signature', 'home.trust_2_title', 'home.trust_2_text'],
            ['fa-code', 'home.trust_3_title', 'home.trust_3_text'],
            ['fa-shield-halved', 'home.trust_4_title', 'home.trust_4_text'],
        ];
        foreach ($trust as [$icon, $title, $text]): ?>
            <div class="flex gap-4 items-start">
                <i class="fas <?php echo $icon; ?> text-xl mt-1" style="color:var(--ds-gold-light)" aria-hidden="true"></i>
                <div>
                    <strong class="block text-[15px]"><?php echo t($title); ?></strong>
                    <span class="text-[13px]" style="color:var(--ds-muted-dark)"><?php echo t($text); ?></span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<!-- Leistungen -->
<section class="py-16 md:py-24">
    <div class="ds-container">
        <div class="flex flex-wrap justify-between items-end gap-4 mb-9">
            <div class="flex flex-col gap-2.5">
                <h2 class="font-display font-extrabold text-3xl md:text-[42px] leading-tight"><?php echo t('home.services_title'); ?></h2>
            </div>
            <a href="/services" class="inline-flex items-center gap-2 font-semibold py-3" style="color:var(--ds-ink)"><?php echo t('home.services_all'); ?> <i class="fas fa-arrow-right text-sm" aria-hidden="true"></i></a>
        </div>

        <div class="grid gap-5" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));">
            <?php foreach ($services as $i => $service):
                $features = !empty($service['features']) ? (json_decode($service['features'], true) ?: []) : [];
            ?>
                <a href="<?php echo serviceOrderUrl($service); ?>" class="ds-card flex flex-col gap-3 p-7" data-reveal data-reveal-delay="<?php echo min($i, 5) * 0.05; ?>">
                    <h3 class="font-display font-bold text-xl"><?php echo htmlspecialchars($service['name']); ?></h3>
                    <span class="text-[15px] leading-relaxed" style="color:var(--ds-muted)"><?php echo htmlspecialchars($service['description']); ?></span>
                    <?php if ($features): ?>
                        <ul class="flex flex-wrap gap-1.5 mt-1">
                            <?php foreach (array_slice($features, 0, 3) as $f): ?>
                                <li class="text-xs px-2 py-1 rounded-md" style="background:var(--ds-info-bg);color:var(--ds-ink-soft);"><?php echo htmlspecialchars($f); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <span class="flex justify-between items-center mt-auto pt-3 text-sm font-semibold">
                        <?php $price = servicePriceParts($service); ?>
                        <span><?php echo htmlspecialchars($price['prefix']); ?> <?php echo $price['amount']; ?><?php echo $price['suffix'] ? ' ' . htmlspecialchars($price['suffix']) : ''; ?></span>
                        <i class="fas fa-arrow-right" aria-hidden="true"></i>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Zielgruppen (gleicher Hintergrund wie die Leistungen darüber: kein Abstand oben) -->
<section class="pb-16 md:pb-24">
    <div class="ds-container grid lg:grid-cols-[1fr_2fr] gap-7 items-stretch">
        <div class="flex flex-col justify-center gap-4 min-w-0">
            <h2 class="font-display font-extrabold text-3xl md:text-[40px] leading-tight"><?php echo t('home.audience_title'); ?></h2>
            <p class="text-base leading-relaxed" style="color:var(--ds-muted)"><?php echo t('home.audience_text'); ?></p>
        </div>
        <div class="grid gap-5 min-w-0" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));">
            <?php
            $audiences = [
                ['biz', '/order', 'ds-btn--navy'],
                ['priv', '/services#monatspakete', 'ds-btn--light'],
            ];
            foreach ($audiences as [$key, $href, $btn]): ?>
                <div class="ds-card overflow-hidden flex flex-col" data-reveal>
                    <div class="p-7 flex flex-col gap-3 flex-1">
                        <h3 class="font-display font-bold text-[21px]"><?php echo t("home.{$key}_title"); ?></h3>
                        <span class="text-[15px] leading-relaxed" style="color:var(--ds-muted)"><?php echo t("home.{$key}_text"); ?></span>
                        <ul class="flex flex-col gap-2 text-sm my-1">
                            <?php for ($n = 1; $n <= 4; $n++): ?>
                                <li class="flex gap-2.5 items-center"><i class="fas fa-check text-xs ds-check" aria-hidden="true"></i><?php echo t("home.{$key}_{$n}"); ?></li>
                            <?php endfor; ?>
                        </ul>
                        <a href="<?php echo $href; ?>" class="ds-btn ds-btn--sm <?php echo $btn; ?> self-start mt-auto"><?php echo t("home.{$key}_cta"); ?> <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i></a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Hosting & Produkte -->
<section class="bg-white py-16 md:py-24" style="border-top:1px solid var(--ds-border);border-bottom:1px solid var(--ds-border);">
    <div class="ds-container">
        <div class="flex flex-col gap-2.5 mb-9 max-w-2xl">
            <h2 class="font-display font-extrabold text-3xl md:text-[42px] leading-tight"><?php echo t('home.products_title'); ?></h2>
            <p class="text-base leading-relaxed" style="color:var(--ds-muted)"><?php echo t('home.products_text'); ?></p>
        </div>
        <div class="grid gap-5" style="grid-template-columns:repeat(auto-fit,minmax(240px,1fr));">
            <?php
            $products = [
                ['/discord-bots', 'Discord Bot Hosting', 'home.prod_discord_text', $discordFrom, true, ''],
                ['/webspace', 'Webspace', 'home.prod_webspace_text', productCheapest(WEBSPACE_PACKAGES), true, ''],
                [RESELLER_SITE_URL, 'Webspace Reselling', 'home.prod_reselling_text', productCheapest(RESELLING_PLANS), true, ''],
                ['/hostdesk', 'HostDesk', 'home.prod_hostdesk_text', HOSTDESK_MONTHLY_PRICE, false, 'Beta'],
            ];
            foreach ($products as [$href, $name, $text, $price, $from, $badge]): ?>
                <a href="<?php echo $href; ?>" class="ds-card flex flex-col gap-2.5 p-6" style="background:var(--ds-surface-alt);">
                    <h3 class="font-display font-bold text-xl flex items-center gap-2"><?php echo $name; ?>
                        <?php if ($badge): ?><span class="text-xs font-semibold px-2 py-0.5 rounded-full" style="background:var(--ds-gold-tint);color:var(--ds-gold-ink)"><?php echo $badge; ?></span><?php endif; ?>
                        <?php if (str_starts_with($href, 'http')): ?><i class="fas fa-arrow-up-right-from-square text-xs" style="color:var(--ds-muted)" aria-hidden="true"></i><span class="sr-only">(eigene Website: <?php echo htmlspecialchars(parse_url($href, PHP_URL_HOST)); ?>)</span><?php endif; ?></h3>
                    <span class="text-sm leading-relaxed" style="color:var(--ds-muted)"><?php echo t($text); ?></span>
                    <span class="mt-auto pt-3">
                        <?php if ($from): ?><span class="text-[13px]" style="color:var(--ds-muted)"><?php echo t('landing.price_from'); ?> </span><?php endif; ?>
                        <strong class="font-display text-2xl"><?php echo $fmt($price); ?></strong>
                        <span class="text-[13px]" style="color:var(--ds-muted)"> <?php echo t('home.per_month'); ?></span>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
        <p class="text-sm mt-5" style="color:var(--ds-muted)"><?php echo htmlspecialchars(priceTaxNote(false)); ?> Monatlich kündbar.</p>
    </div>
</section>

<!-- Ihr Entwickler -->
<section class="py-16 md:py-24" aria-labelledby="person-title">
    <div class="ds-container">
        <div class="grid gap-10 md:grid-cols-[minmax(0,240px)_1fr] lg:gap-16 items-start">
            <?php if ($ownerPhoto): ?>
                <img src="<?php echo $ownerPhoto; ?>" alt="<?php echo t('home.person_photo_alt'); ?>" width="480" height="600" loading="lazy"
                     class="w-40 md:w-full aspect-[4/5] object-cover rounded-[14px]" style="box-shadow:0 20px 50px rgba(15,29,51,.18)">
            <?php else: ?>
                <span class="ds-monogram w-28 md:w-full aspect-square md:aspect-[4/5] rounded-[14px] grid place-items-center font-display font-extrabold" aria-hidden="true">PD</span>
            <?php endif; ?>
            <div class="flex flex-col gap-5 min-w-0">
                <div class="flex flex-col gap-2">
                    <h2 id="person-title" class="font-display font-extrabold text-3xl md:text-[42px] leading-tight"><?php echo t('home.person_title'); ?></h2>
                    <p class="text-[15px] font-semibold" style="color:var(--ds-ink-soft)"><?php echo t('home.person_role'); ?></p>
                </div>
                <p class="text-lg leading-relaxed max-w-2xl" style="color:var(--ds-ink-soft)"><?php echo t('home.why_text'); ?></p>
                <ul class="grid gap-x-10 gap-y-6 md:grid-cols-3 mt-2">
                    <?php foreach ([3, 4, 6] as $n): // die drei, die nicht schon in der Leiste unter dem Hero stehen ?>
                        <li class="flex flex-col gap-1.5 pt-4" style="border-top:2px solid var(--ds-gold-dark)">
                            <strong class="text-[17px]"><?php echo t("landing.why_feature_{$n}_title"); ?></strong>
                            <span class="text-[15px] leading-relaxed" style="color:var(--ds-muted)"><?php echo t("landing.why_feature_{$n}_desc"); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div class="flex flex-wrap items-center gap-x-6 gap-y-3 mt-2">
                    <a href="mailto:<?php echo SITE_EMAIL; ?>" class="ds-btn ds-btn--light"><i class="fas fa-envelope text-sm" aria-hidden="true"></i> <?php echo t('home.person_contact'); ?></a>
                    <a href="tel:<?php echo SITE_PHONE_TEL; ?>" class="inline-flex items-center gap-2 font-semibold underline-offset-4 hover:underline" style="color:var(--ds-ink-soft)"><i class="fas fa-phone text-sm" aria-hidden="true"></i> <?php echo SITE_PHONE; ?></a>
                </div>
            </div>
        </div>
    </div>
</section>

<?php if ($featuredProjects): ?>
<!-- Referenzen -->
<section class="bg-white py-16 md:py-24" style="border-top:1px solid var(--ds-border);" aria-labelledby="refs-title">
    <div class="ds-container">
        <div class="flex flex-wrap justify-between items-end gap-4 mb-9">
            <div class="flex flex-col gap-2.5 max-w-2xl">
                <h2 id="refs-title" class="font-display font-extrabold text-3xl md:text-[42px] leading-tight"><?php echo t('home.refs_title'); ?></h2>
                <p class="text-base leading-relaxed" style="color:var(--ds-muted)"><?php echo t('home.refs_text'); ?></p>
            </div>
            <a href="/projekte" class="inline-flex items-center gap-2 font-semibold py-3" style="color:var(--ds-ink)"><?php echo t('landing.projects_view_all'); ?> <i class="fas fa-arrow-right text-sm" aria-hidden="true"></i></a>
        </div>
        <div class="grid gap-5" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));">
            <?php foreach ($featuredProjects as $i => $project):
                $img = $project['featured_image'] ?? ''; $img = $img && is_file(__DIR__ . '/..' . $img) ? $img : '';
                $badge = $projectStatus($project); ?>
                <a href="/projekt/<?php echo htmlspecialchars($project['slug']); ?>" class="ds-card overflow-hidden flex flex-col" data-reveal data-reveal-delay="<?php echo $i * 0.05; ?>">
                    <?php if ($img): ?>
                        <img src="<?php echo htmlspecialchars($img); ?>" alt="" width="1600" height="1000" loading="lazy" class="block w-full aspect-[16/10] object-cover object-top" style="border-bottom:1px solid var(--ds-border)">
                    <?php endif; ?>
                    <div class="p-6 flex flex-col gap-2 flex-1">
                        <div class="flex items-center gap-2.5">
                            <h3 class="font-display font-bold text-xl"><?php echo htmlspecialchars($project['client'] ?: $project['title']); ?></h3>
                            <?php if ($badge === 'LIVE'): ?><span class="ds-live ds-live--light">LIVE</span><?php elseif ($badge): ?><span class="text-xs font-semibold px-2 py-0.5 rounded-full" style="background:var(--ds-gold-tint);color:var(--ds-gold-ink)"><?php echo $badge; ?></span><?php endif; ?>
                        </div>
                        <span class="text-[15px] leading-relaxed" style="color:var(--ds-muted)"><?php echo htmlspecialchars($project['title']); ?></span>
                        <span class="text-sm mt-auto pt-3" style="color:var(--ds-muted)"><?php echo htmlspecialchars(implode(' · ', array_slice(array_map('trim', explode(',', $project['technologies'] ?? '')), 0, 3))); ?></span>
                    </div>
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

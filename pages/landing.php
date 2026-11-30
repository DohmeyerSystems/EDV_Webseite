<?php
$pageTitle = t('meta.default_title');
$pageDescription = t('meta.default_description');

// Auf der Startseite je Bereich die ersten zwei Services aus dem Katalog
$services = [];
$perCategory = [];
foreach (getServices() as $s) {
    $perCategory[$s['category']] = ($perCategory[$s['category']] ?? 0) + 1;
    if ($perCategory[$s['category']] <= 2) $services[] = $s;
}

$db = getDB();
// Referenzprojekte für die Startseite
$featuredProjects = $db->fetchAll("SELECT * FROM projects WHERE is_featured = 1 AND is_public = 1 ORDER BY sort_order ASC LIMIT 3");

// Günstigster Discord-Bot-Tarif (Fallback, falls Tabelle fehlt)
$discordFrom = 1.99;
try {
    $row = $db->fetch("SELECT MIN(monthly_price) AS p FROM discord_bot_plans WHERE is_active = 1");
    if (!empty($row['p'])) $discordFrom = (float) $row['p'];
} catch (Throwable $e) { /* Fallback behalten */ }

$fmt = fn($v) => number_format((float) $v, 2, ',', '.') . ' €';

// Icon je Leistung (Font Awesome)
$serviceIcon = function (array $s): string {
    $n = mb_strtolower($s['name'] ?? '');
    if (str_contains($n, 'sicherung') || str_contains($n, 'backup')) return 'fa-database';
    if (str_contains($n, 'zusammenbau'))  return 'fa-desktop';
    if (str_contains($n, 'reparatur'))    return 'fa-screwdriver-wrench';
    switch ($s['category'] ?? '') {
        case 'Web Development':      return 'fa-laptop-code';
        case 'Minecraft Plugin':     return 'fa-cube';
        case 'Consulting & Support': return 'fa-comments';
        default:                     return 'fa-code';
    }
};

ob_start();
?>

<!-- Hero -->
<section class="ds-waves text-white" style="background:#0F1D33;">
    <div class="ds-container py-16 md:py-24">
        <div class="grid lg:grid-cols-[1.05fr_1fr] gap-12 lg:gap-16 items-center">
            <div class="flex flex-col gap-6 min-w-0" data-reveal>
                <p class="ds-eyebrow ds-eyebrow--dark"><?php echo t('home.eyebrow'); ?></p>
                <h1 class="font-display font-extrabold leading-[1.04] tracking-tight" style="font-size:clamp(34px,5.4vw,68px);">
                    <?php echo t('home.hero_title'); ?>
                </h1>
                <p class="text-lg md:text-xl leading-relaxed max-w-xl" style="color:#C9D2E0;"><?php echo t('home.hero_subtitle'); ?></p>
                <div class="flex flex-wrap gap-3 mt-1">
                    <?php if (isLoggedIn()): ?>
                        <a href="/dashboard" class="ds-btn ds-btn--gold"><?php echo t('landing.hero_cta_dashboard'); ?> <i class="fas fa-arrow-right text-sm" aria-hidden="true"></i></a>
                        <a href="/services" class="ds-btn ds-btn--ghost-dark"><?php echo t('landing.hero_cta_services'); ?></a>
                    <?php else: ?>
                        <a href="/order" class="ds-btn ds-btn--gold"><?php echo t('landing.hero_cta_start_project'); ?> <i class="fas fa-arrow-right text-sm" aria-hidden="true"></i></a>
                        <a href="/services" class="ds-btn ds-btn--ghost-dark"><?php echo t('landing.hero_cta_services'); ?></a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Hero-Visual: Code-Fenster mit Status-Karten -->
            <div class="relative pt-8 pb-12 sm:pr-6 min-w-0" data-reveal data-reveal-delay="0.1" aria-hidden="true">
                <div class="rounded-[14px] overflow-hidden" style="background:#0A1424;border:1px solid rgba(255,255,255,.10);box-shadow:0 30px 80px rgba(0,0,0,.45);">
                    <div class="flex items-center gap-2 px-4 py-3" style="border-bottom:1px solid rgba(255,255,255,.08);">
                        <span class="w-2.5 h-2.5 rounded-full" style="background:#3A4A63"></span>
                        <span class="w-2.5 h-2.5 rounded-full" style="background:#3A4A63"></span>
                        <span class="w-2.5 h-2.5 rounded-full" style="background:#3A4A63"></span>
                        <span class="ml-3 font-mono text-xs" style="color:#A8B3C5">ProfileListener.java</span>
                    </div>
<pre class="m-0 px-6 pt-5 pb-7 font-mono text-[13px] md:text-sm leading-7 overflow-x-auto" style="color:#DCE3EE"><span style="color:#E2C487">@EventHandler</span>
<span style="color:#8FB4F0">public void</span> onJoin(PlayerJoinEvent event) {
    profiles.load(event.getPlayer())
        .thenAccept(<span style="color:#8FB4F0">this</span>::greet)
        .exceptionally(log::warn);
}

<span style="color:#6F7D93"><?php echo t('home.hero_code_comment'); ?></span></pre>
                </div>

                <div class="absolute right-0 top-0 flex items-center gap-3 rounded-xl px-4 py-3 bg-white" style="color:#0E1A2B;box-shadow:0 16px 40px rgba(0,0,0,.35);">
                    <span class="w-9 h-9 rounded-lg grid place-items-center" style="background:#F4ECDC;color:#8A6A2C"><i class="far fa-clock"></i></span>
                    <span class="flex flex-col leading-tight">
                        <strong class="text-sm"><?php echo t('home.hero_card_response'); ?></strong>
                        <span class="text-xs" style="color:#556274"><?php echo t('home.hero_card_response_sub'); ?></span>
                    </span>
                </div>

                <?php $heroProject = $featuredProjects[0] ?? null; if ($heroProject): ?>
                <div class="absolute left-0 sm:-left-4 bottom-0 flex items-center gap-3 rounded-xl px-4 py-3" style="background:#16284A;border:1px solid rgba(255,255,255,.12);box-shadow:0 16px 40px rgba(0,0,0,.35);">
                    <?php if (($heroProject['status'] ?? '') === 'live'): ?><span class="ds-live">LIVE</span><?php endif; ?>
                    <span class="flex flex-col leading-tight">
                        <strong class="text-sm text-white"><?php echo htmlspecialchars($heroProject['client'] ?: $heroProject['title']); ?></strong>
                        <span class="text-xs" style="color:#A8B3C5"><?php echo htmlspecialchars(implode(' · ', array_slice(array_map('trim', explode(',', $heroProject['technologies'] ?? '')), 0, 3))); ?></span>
                    </span>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- Versprechen -->
<section aria-label="Unsere Versprechen" class="text-white" style="background:#0A1424;border-top:1px solid rgba(255,255,255,.06);">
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
                <i class="fas <?php echo $icon; ?> text-xl mt-1" style="color:#E2C487" aria-hidden="true"></i>
                <div>
                    <strong class="block text-[15px]"><?php echo t($title); ?></strong>
                    <span class="text-[13px]" style="color:#A8B3C5"><?php echo t($text); ?></span>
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
                <p class="ds-eyebrow"><?php echo t('home.services_eyebrow'); ?></p>
                <h2 class="font-display font-extrabold text-3xl md:text-[42px] leading-tight"><?php echo t('home.services_title'); ?></h2>
            </div>
            <a href="/services" class="inline-flex items-center gap-2 font-semibold py-3" style="color:#0E1A2B"><?php echo t('home.services_all'); ?> <i class="fas fa-arrow-right text-sm" aria-hidden="true"></i></a>
        </div>

        <div class="grid gap-5" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));">
            <?php foreach ($services as $i => $service):
                $features = !empty($service['features']) ? (json_decode($service['features'], true) ?: []) : [];
            ?>
                <a href="<?php echo serviceOrderUrl($service); ?>" class="ds-card flex flex-col gap-3 p-7" data-reveal data-reveal-delay="<?php echo min($i, 5) * 0.05; ?>">
                    <i class="fas <?php echo $serviceIcon($service); ?> text-[28px]" style="color:#0E1A2B" aria-hidden="true"></i>
                    <strong class="font-display text-xl mt-2"><?php echo htmlspecialchars($service['name']); ?></strong>
                    <span class="text-[15px] leading-relaxed" style="color:#556274"><?php echo htmlspecialchars($service['description']); ?></span>
                    <?php if ($features): ?>
                        <ul class="flex flex-wrap gap-1.5 mt-1">
                            <?php foreach (array_slice($features, 0, 3) as $f): ?>
                                <li class="text-xs px-2 py-1 rounded-md" style="background:#F2F5FA;color:#3A4A63;"><?php echo htmlspecialchars($f); ?></li>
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

<!-- Kennzahlen -->
<section aria-label="Kennzahlen" class="ds-waves text-white" style="background:#0F1D33;">
    <div class="ds-container py-10 grid gap-7" style="grid-template-columns:repeat(auto-fit,minmax(210px,1fr));">
        <?php for ($n = 1; $n <= 4; $n++): ?>
            <div class="flex items-center gap-4">
                <strong class="font-display font-extrabold text-4xl" style="color:#E2C487"><?php echo t("home.stat_{$n}_value"); ?></strong>
                <span class="text-sm leading-snug" style="color:#C9D2E0"><?php echo t("home.stat_{$n}_label"); ?></span>
            </div>
        <?php endfor; ?>
    </div>
</section>

<!-- Zielgruppen -->
<section class="py-16 md:py-24">
    <div class="ds-container grid lg:grid-cols-[1fr_2fr] gap-7 items-stretch">
        <div class="flex flex-col justify-center gap-4 min-w-0">
            <h2 class="font-display font-extrabold text-3xl md:text-[40px] leading-tight"><?php echo t('home.audience_title'); ?></h2>
            <p class="text-base leading-relaxed" style="color:#556274"><?php echo t('home.audience_text'); ?></p>
        </div>
        <div class="grid gap-5 min-w-0" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));">
            <?php
            $audiences = [
                ['biz', '#0F1D33', ['GET /api/v1/orders · 200', 'Stripe ✓'], '/order', 'ds-btn--gold'],
                ['priv', '#16284A', ['bot · online', 'Diagnose: kostenlos'], '/services', 'ds-btn--light'],
            ];
            foreach ($audiences as [$key, $bg, $chips, $href, $btn]): ?>
                <div class="ds-card overflow-hidden flex flex-col" data-reveal>
                    <div class="ds-waves h-36 flex items-end gap-2.5 p-5" style="background:<?php echo $bg; ?>" aria-hidden="true">
                        <?php foreach ($chips as $c): ?><span class="ds-chip"><?php echo htmlspecialchars($c); ?></span><?php endforeach; ?>
                    </div>
                    <div class="p-6 flex flex-col gap-3 flex-1">
                        <strong class="font-display text-[21px]"><?php echo t("home.{$key}_title"); ?></strong>
                        <span class="text-[15px] leading-relaxed" style="color:#556274"><?php echo t("home.{$key}_text"); ?></span>
                        <ul class="flex flex-col gap-2 text-sm my-1">
                            <?php for ($n = 1; $n <= 4; $n++): ?>
                                <li class="flex gap-2.5 items-center"><i class="fas fa-check text-xs" aria-hidden="true"></i><?php echo t("home.{$key}_{$n}"); ?></li>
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
<section class="bg-white py-16 md:py-24" style="border-top:1px solid #E1E6EE;border-bottom:1px solid #E1E6EE;">
    <div class="ds-container">
        <div class="flex flex-col gap-2.5 mb-9 max-w-2xl">
            <p class="ds-eyebrow"><?php echo t('home.products_eyebrow'); ?></p>
            <h2 class="font-display font-extrabold text-3xl md:text-[42px] leading-tight"><?php echo t('home.products_title'); ?></h2>
            <p class="text-base leading-relaxed" style="color:#556274"><?php echo t('home.products_text'); ?></p>
        </div>
        <div class="grid gap-5" style="grid-template-columns:repeat(auto-fit,minmax(240px,1fr));">
            <?php
            $products = [
                ['/discord-bots', 'Hosting', 'Discord Bot Hosting', 'home.prod_discord_text', $discordFrom, 'home.per_month', false],
                ['/webspace', 'Hosting', 'Webspace', 'home.prod_webspace_text', 2.49, 'home.per_month', false],
                ['/reselling/webspace', 'Partner', 'Webspace Reselling', 'home.prod_reselling_text', 19.99, 'home.per_month', false],
                ['/hostdesk', 'Software · Beta', 'HostDesk', 'home.prod_hostdesk_text', 30, 'home.per_month_net', true],
            ];
            foreach ($products as [$href, $tag, $name, $text, $price, $unit, $dark]): ?>
                <a href="<?php echo $href; ?>" class="ds-card flex flex-col gap-2.5 p-6" style="<?php echo $dark ? 'background:#0F1D33;border-color:#0F1D33;color:#fff;' : 'background:#F8FAFC;'; ?>">
                    <span class="text-xs font-bold tracking-[.1em] uppercase" style="color:<?php echo $dark ? '#E2C487' : '#556274'; ?>"><?php echo $tag; ?></span>
                    <strong class="font-display text-xl"><?php echo $name; ?></strong>
                    <span class="text-sm leading-relaxed" style="color:<?php echo $dark ? '#C9D2E0' : '#556274'; ?>"><?php echo t($text); ?></span>
                    <span class="mt-auto pt-3">
                        <?php if (!$dark): ?><span class="text-[13px]" style="color:#556274"><?php echo t('landing.price_from'); ?> </span><?php endif; ?>
                        <strong class="font-display text-2xl"><?php echo $dark ? rtrim(rtrim(number_format($price, 2, ',', '.'), '0'), ',') . ' €' : $fmt($price); ?></strong>
                        <span class="text-[13px]" style="color:<?php echo $dark ? '#C9D2E0' : '#556274'; ?>"> <?php echo t($unit); ?></span>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Referenzen & Warum wir -->
<section class="py-16 md:py-24">
    <div class="ds-container grid lg:grid-cols-2 gap-12">
        <div class="flex flex-col gap-5 min-w-0">
            <p class="ds-eyebrow"><?php echo t('home.why_eyebrow'); ?></p>
            <h2 class="font-display font-extrabold text-3xl md:text-[42px] leading-tight"><?php echo t('home.why_title'); ?></h2>
            <p class="text-base leading-relaxed" style="color:#556274"><?php echo t('home.why_text'); ?></p>

            <?php if ($featuredProjects): ?>
                <p class="ds-eyebrow mt-4"><?php echo t('home.projects_eyebrow'); ?></p>
                <div class="flex flex-col gap-3">
                    <?php foreach ($featuredProjects as $project): ?>
                        <a href="/projekt/<?php echo htmlspecialchars($project['slug']); ?>" class="flex gap-4 items-center rounded-[14px] px-5 py-4 text-white transition-colors hover:brightness-110" style="background:#0F1D33;">
                            <?php if (($project['status'] ?? '') === 'live'): ?><span class="ds-live">LIVE</span><?php endif; ?>
                            <span class="flex flex-col flex-1 min-w-0">
                                <strong class="text-base truncate"><?php echo htmlspecialchars($project['client'] ?: $project['title']); ?></strong>
                                <span class="text-[13px] truncate" style="color:#A8B3C5"><?php echo htmlspecialchars($project['title']); ?></span>
                            </span>
                            <i class="fas fa-arrow-right" style="color:#E2C487" aria-hidden="true"></i>
                        </a>
                    <?php endforeach; ?>
                </div>
                <a href="/projekte" class="inline-flex items-center gap-2 font-semibold py-2 self-start" style="color:#0E1A2B"><?php echo t('landing.projects_view_all'); ?> <i class="fas fa-arrow-right text-sm" aria-hidden="true"></i></a>
            <?php endif; ?>
        </div>

        <ol class="grid gap-4 self-start min-w-0" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,230px),1fr));">
            <?php for ($n = 1; $n <= 6; $n++): ?>
                <li class="ds-card p-5 flex flex-col gap-1.5" data-reveal data-reveal-delay="<?php echo ($n - 1) * 0.05; ?>">
                    <span class="font-mono text-[13px]" style="color:#8A6A2C"><?php echo sprintf('%02d', $n); ?></span>
                    <strong class="text-base"><?php echo t("landing.why_feature_{$n}_title"); ?></strong>
                    <span class="text-sm leading-relaxed" style="color:#556274"><?php echo t("landing.why_feature_{$n}_desc"); ?></span>
                </li>
            <?php endfor; ?>
        </ol>
    </div>
</section>

<script>
(function () {
    if (!('IntersectionObserver' in window)) {
        document.querySelectorAll('[data-reveal]').forEach(function (el) { el.classList.add('revealed'); });
        return;
    }
    var observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (!entry.isIntersecting) return;
            var delay = parseFloat(entry.target.dataset.revealDelay || 0) * 1000;
            setTimeout(function () { entry.target.classList.add('revealed'); }, delay);
            observer.unobserve(entry.target);
        });
    }, { threshold: 0.12 });
    document.querySelectorAll('[data-reveal]').forEach(function (el) { observer.observe(el); });
})();
</script>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>

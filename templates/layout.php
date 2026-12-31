<?php require_once __DIR__ . '/../includes/products.php'; // RESELLER_SITE_URL für Menü und Footer ?>
<!DOCTYPE html>
<html lang="<?php echo htmlspecialchars(getCurrentLanguage()); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo formatPageTitle($pageTitle ?? ''); ?></title>
    <meta name="description" content="<?php echo $pageDescription ?? 'Professionelle Webentwicklung und Minecraft Java Plugin Development von Dohmeyer Systems. Individuelle Lösungen für Ihre digitalen Projekte.'; ?>">
    <?php require __DIR__ . '/partials/ds-head.php'; ?>

    <!-- Cookie Banner CSS -->
    <link rel="stylesheet" href="/assets/css/cookieBanner.css">

    <!-- Custom Modals CSS -->
    <link rel="stylesheet" href="/assets/css/custom-modals.css">

    <!-- FontAwesome Icons -->
    <link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css">

    <?php if (!empty($extraHead)) echo $extraHead; ?>

</head>
<?php
    $dsPath = trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
    $dsCurrent = function (array $routes) use ($dsPath) {
        foreach ($routes as $r) {
            if ($dsPath === $r || ($r !== '' && strpos($dsPath, $r . '/') === 0)) return ' aria-current="page"';
        }
        return '';
    };
    // Anfrage-Knopf im Kopf (Ein-Licht-Regel): 'auto' = gold, solange kein anderer Gold-Knopf zu sehen ist;
    // 'ghost' auf Seiten mit eigener verbindlicher Aktion (Buchen, Bezahlen); 'none' auf /order selbst
    $navCta = $navCta ?? ($dsPath === 'order' ? 'none' : 'auto');
    // Startzustand ohne Flackern: hat der Inhalt einen eigenen Gold-Knopf (meist im Hero), beginnt der Kopfknopf hell
    $navCtaClass = $navCta === 'ghost' || str_contains($content ?? '', 'ds-btn--gold') ? 'ds-btn--ghost-dark' : 'ds-btn--gold';
?>
<body class="min-h-screen">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[10000] focus:bg-white focus:text-ink focus:px-4 focus:py-2 focus:rounded-md">Zum Inhalt springen</a>

    <!-- Fixed top wrapper: banner sits above nav, both in one fixed container -->
    <div id="top-fixed" style="position:fixed;top:0;left:0;right:0;z-index:9999;">
        <?php $bannerContext = 'public'; require_once __DIR__ . '/../pages/components/site-banners.php'; ?>
    <!-- Navigation -->
    <nav aria-label="Hauptnavigation" class="w-full" style="background:var(--ds-navy-900);border-bottom:1px solid rgba(255,255,255,.08);">
        <div class="ds-container">
            <div class="flex items-center justify-between gap-6" style="height:72px;">
                <a href="/" class="flex items-center gap-3 flex-shrink-0 text-white" aria-label="Dohmeyer Systems – Startseite">
                    <img src="/assets/images/brand/ds-logo-mark-128.webp" srcset="/assets/images/brand/ds-logo-mark-128.webp 1x, /assets/images/brand/ds-logo-mark-256.webp 2x" width="46" height="46" alt="" class="flex-shrink-0">
                    <span class="flex flex-col leading-none">
                        <span class="font-display font-extrabold text-[19px] tracking-tight">Dohmeyer</span>
                        <span class="font-display font-medium text-[15px] mt-[3px]" style="color:var(--ds-line-light);">Systems</span>
                    </span>
                </a>

                <div class="hidden lg:flex items-center gap-0.5">
                    <!-- Leistungen -->
                    <div class="relative" id="servicesDropdown">
                        <button type="button" onclick="toggleServicesDropdown()" aria-haspopup="true" aria-expanded="false" aria-controls="servicesMenu"
                                class="ds-nav-link"<?php echo $dsCurrent(['services', 'discord-bots', 'webspace', 'domains', 'service-abo']); ?>>
                            <?php echo t('nav.services'); ?>
                            <i class="fas fa-chevron-down text-[10px] transition-transform duration-200" id="servicesChevron" aria-hidden="true"></i>
                        </button>
                        <div id="servicesMenu" class="ds-menu hidden absolute left-0 mt-2 w-72 py-2 z-50">
                            <a href="/services#projekte" class="flex flex-col px-4 py-2.5 text-sm transition-colors">
                                <span class="font-semibold text-white">Entwicklung &amp; Beratung</span><span class="text-xs" style="color:var(--ds-muted-dark)">Websites, Software, Plugins, Audits</span>
                            </a>
                            <a href="/services#monatspakete" class="flex flex-col px-4 py-2.5 text-sm transition-colors">
                                <span class="font-semibold text-white">Monatspakete</span><span class="text-xs" style="color:var(--ds-muted-dark)">Wartung, Betreuung, Entwicklung im Abo</span>
                            </a>
                            <div class="border-t my-1" style="border-color:rgba(255,255,255,.08)"></div>
                            <a href="/discord-bots" class="flex items-center gap-3 px-4 py-2.5 text-sm transition-colors">Discord-Bot-Hosting</a>
                            <a href="/webspace" class="flex items-center gap-3 px-4 py-2.5 text-sm transition-colors">Webspace</a>
                            <a href="/domains" class="flex items-center gap-3 px-4 py-2.5 text-sm transition-colors">Domains</a>
                            <a href="<?php echo RESELLER_SITE_URL; ?>" class="flex items-center gap-2 px-4 py-2.5 text-sm transition-colors">Webspace-Reselling <i class="fas fa-arrow-up-right-from-square text-[11px] opacity-70" aria-hidden="true"></i><span class="sr-only"> (eigene Website: dohmeyer-reseller.de)</span></a>
                        </div>
                    </div>

                    <a href="/hostdesk" class="ds-nav-link"<?php echo $dsCurrent(['hostdesk']); ?>>HostDesk</a>
                    <a href="/statusseite" class="ds-nav-link"<?php echo $dsCurrent(['statusseite']); ?>>Statusseite</a>
                    <a href="/projekte" class="ds-nav-link"<?php echo $dsCurrent(['projekte']); ?>><?php echo t('nav.projects'); ?></a>
                </div>

                <div class="hidden lg:flex items-center gap-2">
                    <!-- Language Switcher -->
                    <div class="relative" id="languageDropdown">
                        <button type="button" onclick="toggleLanguageMenu()" aria-haspopup="true" aria-expanded="false" aria-controls="languageMenu" aria-label="Sprache wählen"
                                class="flex items-center gap-1.5 px-2.5 py-2 rounded-md text-sm font-medium transition-colors" style="color:var(--ds-line-light);min-height:40px;">
                            <i class="fas fa-globe text-xs" aria-hidden="true"></i>
                            <span><?php echo htmlspecialchars(strtoupper(getCurrentLanguage())); ?></span>
                        </button>
                        <div id="languageMenu" class="ds-menu hidden absolute right-0 mt-2 w-40 py-1 z-50">
                            <?php foreach (getAvailableLanguages() as $lang): ?>
                                <a href="?lang=<?php echo $lang['code']; ?>" class="block px-4 py-2.5 text-sm transition-colors"<?php echo $lang['code'] === getCurrentLanguage() ? ' aria-current="true"' : ''; ?>><?php echo $lang['name']; ?></a>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <?php if (isLoggedIn()): ?>
                        <!-- User Dropdown (Dashboard + Admin inside) -->
                        <div class="relative" id="userDropdown">
                            <?php
                                // Name aus der Sitzung, sonst aus dem Konto; ohne Namen „Konto“ mit Personen-Icon (nicht „M Mein“)
                                $userName  = trim((string) ($_SESSION['user_name'] ?? ''));
                                if ($userName === '' && ($navUser = getCurrentUser())) $userName = trim(($navUser['first_name'] ?? '') . ' ' . ($navUser['last_name'] ?? ''));
                                $firstName = $userName !== '' ? explode(' ', $userName)[0] : 'Konto';
                                $initial   = $userName !== '' ? strtoupper(mb_substr($firstName, 0, 1)) : '';
                            ?>
                            <button type="button" onclick="toggleUserMenu()" aria-haspopup="true" aria-expanded="false" aria-controls="userMenu"
                                    class="flex items-center gap-2 pl-1.5 pr-3 py-1.5 rounded-lg text-sm font-medium text-white transition-colors" style="background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.10);">
                                <span class="w-7 h-7 rounded-md flex items-center justify-center font-bold text-xs flex-shrink-0" style="background:var(--ds-gold);color:var(--ds-ink);">
                                    <?php echo $initial !== '' ? htmlspecialchars($initial) : '<i class="fas fa-user text-[11px]" aria-hidden="true"></i>'; ?>
                                </span>
                                <span><?php echo htmlspecialchars($firstName); ?></span>
                                <i class="fas fa-chevron-down text-[10px]" style="color:var(--ds-muted-dark)" aria-hidden="true"></i>
                            </button>
                            <div id="userMenu" class="ds-menu hidden absolute right-0 mt-2 w-56 py-1.5 z-50">
                                <div class="px-4 py-2 mb-1" style="border-bottom:1px solid rgba(255,255,255,.08)">
                                    <div class="text-xs font-medium uppercase tracking-wider" style="color:var(--ds-muted-dark)">Eingeloggt als</div>
                                    <div class="text-sm text-white font-semibold truncate"><?php echo htmlspecialchars($userName); ?></div>
                                </div>
                                <a href="/dashboard" class="flex items-center gap-3 px-4 py-2 text-sm transition-colors">
                                    <i class="fas fa-th-large w-4 text-gold-400" aria-hidden="true"></i><?php echo t('nav.dashboard'); ?>
                                </a>
                                <?php if (($_SESSION['user_role'] ?? '') === 'admin'): ?>
                                <a href="/admin" class="flex items-center gap-3 px-4 py-2 text-sm transition-colors">
                                    <i class="fas fa-shield-alt w-4 text-gold-400" aria-hidden="true"></i>Admin-Panel
                                </a>
                                <?php endif; ?>
                                <div class="border-t my-1" style="border-color:rgba(255,255,255,.08)"></div>
                                <a href="/logout" class="flex items-center gap-3 px-4 py-2 text-sm transition-colors" style="color:var(--ds-danger-on-dark)">
                                    <i class="fas fa-sign-out-alt w-4" aria-hidden="true"></i><?php echo t('nav.logout'); ?>
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                        <a href="/login" class="ds-nav-link"><?php echo t('nav.login'); ?></a>
                    <?php endif; ?>
                    <?php if ($navCta !== 'none'): ?><a href="/order" class="ds-btn <?php echo $navCtaClass; ?> ds-btn--sm ml-1" data-nav-cta="<?php echo $navCta; ?>">Projekt anfragen</a><?php endif; ?>
                </div>

                <!-- Handy: Anfrage direkt im Header, nicht erst im Menü -->
                <div class="lg:hidden flex items-center gap-2">
                <?php if ($navCta !== 'none'): ?><a href="/order" class="ds-btn <?php echo $navCtaClass; ?> ds-btn--sm whitespace-nowrap" data-nav-cta="<?php echo $navCta; ?>">Anfragen</a><?php endif; ?>
                <!-- Mobile menu button -->
                <button type="button" onclick="toggleMobileMenu()" aria-controls="mobileMenu" aria-expanded="false" aria-label="Menü öffnen"
                        class="lg:hidden inline-flex items-center justify-center w-11 h-11 rounded-md text-white" style="border:1px solid rgba(255,255,255,.15)">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
                </div>
            </div>
        </div>

        <!-- Mobile menu -->
        <div id="mobileMenu" class="hidden lg:hidden" style="background:var(--ds-navy-800);border-top:1px solid rgba(255,255,255,.08);max-height:calc(100vh - 72px);overflow-y:auto;">
            <div class="ds-container py-3 flex flex-col gap-1 text-[15px]" style="color:var(--ds-nav-text)">
                <span class="block px-3 pt-3 pb-1 text-sm font-semibold text-white"><?php echo t('nav.services'); ?></span>
                <a href="/services#projekte" class="block px-3 py-3 rounded-md hover:bg-white/5">Entwicklung &amp; Beratung</a>
                <a href="/services#monatspakete" class="block px-3 py-3 rounded-md hover:bg-white/5">Monatspakete</a>
                <a href="/discord-bots" class="block px-3 py-3 rounded-md hover:bg-white/5">Discord-Bot-Hosting</a>
                <a href="/webspace" class="block px-3 py-3 rounded-md hover:bg-white/5">Webspace</a>
                <a href="/domains" class="block px-3 py-3 rounded-md hover:bg-white/5">Domains</a>
                <a href="<?php echo RESELLER_SITE_URL; ?>" class="flex items-center gap-2 px-3 py-3 rounded-md hover:bg-white/5">Webspace-Reselling <i class="fas fa-arrow-up-right-from-square text-[11px] opacity-70" aria-hidden="true"></i><span class="sr-only"> (eigene Website: dohmeyer-reseller.de)</span></a>
                <div class="my-1" style="border-top:1px solid rgba(255,255,255,.08)"></div>
                <a href="/hostdesk" class="block px-3 py-3 rounded-md hover:bg-white/5">HostDesk</a>
                <a href="/statusseite" class="block px-3 py-3 rounded-md hover:bg-white/5">Statusseite</a>
                <a href="/projekte" class="block px-3 py-3 rounded-md hover:bg-white/5"><?php echo t('nav.projects'); ?></a>
                <div class="flex gap-2 px-3 py-2">
                    <?php foreach (getAvailableLanguages() as $lang): ?>
                        <a href="?lang=<?php echo $lang['code']; ?>" class="inline-flex items-center min-h-[44px] px-3 rounded-md text-sm" style="border:1px solid rgba(255,255,255,.15)"<?php echo $lang['code'] === getCurrentLanguage() ? ' aria-current="true"' : ''; ?>><?php echo $lang['name']; ?></a>
                    <?php endforeach; ?>
                </div>

                <div class="mt-2 pt-3 flex flex-col gap-2" style="border-top:1px solid rgba(255,255,255,.08)">
                <?php if (isLoggedIn()): ?>
                    <div class="px-3 text-xs font-medium uppercase tracking-wider" style="color:var(--ds-muted-dark)"><?php echo htmlspecialchars(($userName ?? '') ?: 'Mein Konto'); ?></div>
                    <a href="/dashboard" class="flex items-center gap-2 px-3 py-3 rounded-md hover:bg-white/5"><i class="fas fa-th-large w-4 text-gold-400" aria-hidden="true"></i> Dashboard</a>
                    <?php if (($_SESSION['user_role'] ?? '') === 'admin'): ?>
                    <a href="/admin" class="flex items-center gap-2 px-3 py-3 rounded-md hover:bg-white/5"><i class="fas fa-shield-alt w-4 text-gold-400" aria-hidden="true"></i> Admin-Panel</a>
                    <?php endif; ?>
                    <a href="/logout" class="flex items-center gap-2 px-3 py-3 rounded-md hover:bg-white/5" style="color:var(--ds-danger-on-dark)"><i class="fas fa-sign-out-alt w-4" aria-hidden="true"></i> Abmelden</a>
                <?php else: ?>
                    <a href="/login" class="ds-btn ds-btn--ghost-dark ds-btn--sm"><?php echo t('nav.login'); ?></a>
                <?php endif; ?>
                </div>
            </div>
        </div>
    </nav>
    </div><!-- /#top-fixed -->

    <!-- Main Content – padding-top set by JS to match #top-fixed height -->
    <main id="main-content" class="min-h-screen" style="padding-top:72px;">
        <?php echo ds_tight_punctuation($content ?? ''); ?>
    </main>

    <?php if (empty($hideFooterCta)): ?>
    <!-- Kontakt-Band -->
    <section aria-label="Kontakt" style="background:var(--ds-bg);" class="py-16 md:py-20">
        <div class="ds-container">
            <div class="ds-waves rounded-[20px] p-8 md:p-14 flex flex-col lg:flex-row lg:items-center justify-between gap-8" style="background:var(--ds-navy-800);">
                <div class="max-w-2xl flex flex-col gap-3">
                    <h2 class="font-display font-extrabold text-white text-3xl md:text-4xl leading-tight"><?php echo t('footer.cta_title'); ?></h2>
                    <p class="text-lg leading-relaxed" style="color:var(--ds-line-light)"><?php echo t('footer.cta_subtitle'); ?></p>
                    <ul class="flex flex-wrap gap-x-6 gap-y-2 mt-2 text-sm" style="color:var(--ds-nav-text)">
                        <li class="flex items-center gap-2"><i class="fas fa-check text-gold-400" aria-hidden="true"></i>Erste Einschätzung kostenlos</li>
                        <li class="flex items-center gap-2"><i class="fas fa-check text-gold-400" aria-hidden="true"></i>Angebot in 3 Werktagen</li>
                        <li class="flex items-center gap-2"><i class="fas fa-check text-gold-400" aria-hidden="true"></i>Antwort in unter 24 h</li>
                    </ul>
                </div>
                <div class="flex flex-col sm:flex-row gap-3">
                    <a href="/order" class="ds-btn ds-btn--gold"><?php echo t('footer.cta_start_project'); ?> <i class="fas fa-arrow-right text-sm" aria-hidden="true"></i></a>
                    <a href="mailto:<?php echo SITE_EMAIL; ?>" class="ds-btn ds-btn--ghost-dark"><?php echo t('footer.cta_contact'); ?></a>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- Footer -->
    <footer style="background:var(--ds-navy-900);color:var(--ds-muted-dark);" class="text-sm">
        <div class="ds-container pt-16 pb-8">
            <div class="grid gap-10" style="grid-template-columns:repeat(auto-fit,minmax(190px,1fr));">
                <div class="flex flex-col gap-4">
                    <a href="/" class="flex items-center gap-3 text-white self-start" aria-label="Dohmeyer Systems – Startseite">
                        <img src="/assets/images/brand/ds-logo-mark-128.webp" srcset="/assets/images/brand/ds-logo-mark-128.webp 1x, /assets/images/brand/ds-logo-mark-256.webp 2x" width="46" height="46" alt="" loading="lazy">
                        <span class="flex flex-col leading-none">
                            <span class="font-display font-extrabold text-[19px] tracking-tight">Dohmeyer</span>
                            <span class="font-display font-medium text-[15px] mt-[3px]" style="color:var(--ds-line-light);">Systems</span>
                        </span>
                    </a>
                    <p class="leading-relaxed max-w-xs"><?php echo t('footer.company_desc', ['year' => date('Y')]); ?></p>
                    <span class="flex flex-col gap-1.5">
                        <a href="mailto:<?php echo SITE_EMAIL; ?>" class="font-medium self-start" style="color:var(--ds-gold-light)"><?php echo SITE_EMAIL; ?></a>
                        <a href="tel:<?php echo SITE_PHONE_TEL; ?>" class="font-medium self-start hover:text-white transition-colors"><?php echo SITE_PHONE; ?></a>
                    </span>
                </div>

                <div class="ds-footer-links flex flex-col gap-3">
                    <h2 class="text-white font-display font-bold text-xs uppercase tracking-[.08em] mb-1"><?php echo t('footer.services'); ?></h2>
                    <a href="/services?bereich=webentwicklung-software" class="hover:text-white transition-colors"><?php echo t('footer.service_web'); ?></a>
                    <a href="/services?bereich=minecraft" class="hover:text-white transition-colors"><?php echo t('footer.service_minecraft'); ?></a>
                    <a href="/services?bereich=beratung-audits" class="hover:text-white transition-colors"><?php echo t('footer.service_consulting'); ?></a>
                    <a href="/services#monatspakete" class="hover:text-white transition-colors">Monatspakete</a>
                    <a href="/order" class="hover:text-white transition-colors">Projekt anfragen</a>
                </div>

                <div class="ds-footer-links flex flex-col gap-3">
                    <h2 class="text-white font-display font-bold text-xs uppercase tracking-[.08em] mb-1">Hosting &amp; Produkte</h2>
                    <a href="/discord-bots" class="hover:text-white transition-colors">Discord-Bot-Hosting</a>
                    <a href="/webspace" class="hover:text-white transition-colors">Webspace</a>
                    <a href="/domains" class="hover:text-white transition-colors">Domains</a>
                    <a href="<?php echo RESELLER_SITE_URL; ?>" class="inline-flex items-center gap-2 hover:text-white transition-colors">Webspace-Reselling <i class="fas fa-arrow-up-right-from-square text-[11px] opacity-70" aria-hidden="true"></i><span class="sr-only"> (eigene Website: dohmeyer-reseller.de)</span></a>
                    <a href="/hostdesk" class="hover:text-white transition-colors">HostDesk</a>
                    <a href="/statusseite" class="hover:text-white transition-colors">Statusseiten-Software</a>
                    <a href="<?php echo STATUS_PAGE_URL; ?>" class="inline-flex items-center gap-2 hover:text-white transition-colors">Status <i class="fas fa-arrow-up-right-from-square text-[11px] opacity-70" aria-hidden="true"></i><span class="sr-only"> (eigene Seite: status.dohmeyer-systems.de)</span></a>
                </div>

                <div class="ds-footer-links flex flex-col gap-3">
                    <h2 class="text-white font-display font-bold text-xs uppercase tracking-[.08em] mb-1"><?php echo t('footer.quick_links'); ?></h2>
                    <a href="/projekte" class="hover:text-white transition-colors"><?php echo t('nav.projects'); ?></a>
                    <a href="/jobs" class="hover:text-white transition-colors">Karriere</a>
                    <?php if (isLoggedIn()): ?>
                        <a href="/dashboard" class="hover:text-white transition-colors"><?php echo t('nav.dashboard'); ?></a>
                    <?php else: ?>
                        <a href="/login" class="hover:text-white transition-colors"><?php echo t('nav.login'); ?></a>
                        <a href="/register" class="hover:text-white transition-colors"><?php echo t('nav.register'); ?></a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="mt-14 pt-6 flex flex-col md:flex-row justify-between gap-4 text-[13px]" style="border-top:1px solid rgba(255,255,255,.08)">
                <span><?php echo t('footer.copyright', ['year' => date('Y')]); ?> · <?php echo t('footer.made_in'); ?></span>
                <div class="flex flex-wrap gap-x-5">
                    <a href="/impressum" class="inline-flex items-center min-h-[44px] hover:text-white transition-colors"><?php echo t('footer.legal_imprint'); ?></a>
                    <a href="/datenschutz" class="inline-flex items-center min-h-[44px] hover:text-white transition-colors"><?php echo t('footer.legal_privacy'); ?></a>
                    <a href="/agb" class="inline-flex items-center min-h-[44px] hover:text-white transition-colors"><?php echo t('footer.legal_terms'); ?></a>
                    <a href="/widerruf" class="inline-flex items-center min-h-[44px] hover:text-white transition-colors"><?php echo t('footer.legal_withdrawal'); ?></a>
                    <a href="/wartungsbedingungen" class="inline-flex items-center min-h-[44px] hover:text-white transition-colors"><?php echo t('footer.legal_maintenance'); ?></a>
                    <a href="/kuendigen" class="inline-flex items-center min-h-[44px] font-semibold text-white underline underline-offset-4 hover:no-underline"><?php echo t('footer.legal_cancel'); ?></a>
                    <button type="button" onclick="CookieBanner.openSettings()" class="inline-flex items-center min-h-[44px] hover:text-white transition-colors"><?php echo t('footer.legal_cookies'); ?></button>
                </div>
            </div>
        </div>
    </footer>

    <!-- JavaScript -->
    <script>
        // Ein-Licht-Regel: der Anfrage-Knopf im Kopf ist hell, solange ein anderer Gold-Knopf im Bild ist
        (function () {
            var ctas = document.querySelectorAll('[data-nav-cta="auto"]');
            var golds = [].filter.call(document.querySelectorAll('.ds-btn--gold'), function (b) { return !b.closest('nav'); });
            if (!ctas.length || !golds.length || !('IntersectionObserver' in window)) return;
            var visible = new Set();
            var io = new IntersectionObserver(function (entries) {
                entries.forEach(function (e) { e.isIntersecting ? visible.add(e.target) : visible.delete(e.target); });
                ctas.forEach(function (c) {
                    c.classList.toggle('ds-btn--gold', visible.size === 0);
                    c.classList.toggle('ds-btn--ghost-dark', visible.size > 0);
                });
            });
            golds.forEach(function (b) { io.observe(b); });
        })();

        // Central registry: all nav dropdowns with their menu-id and optional chevron-id
        const NAV_DROPDOWNS = [
            { menu: 'servicesMenu',  chevron: 'servicesChevron',  wrapper: 'servicesDropdown' },
            { menu: 'userMenu',      chevron: null,               wrapper: 'userDropdown' },
            { menu: 'languageMenu',  chevron: null,               wrapper: 'languageDropdown' },
        ];

        /** Knopf, der ein Menü öffnet (für aria-expanded und den Fokus nach Escape) */
        function dropdownTrigger(menuId) { return document.querySelector('[aria-controls="' + menuId + '"]'); }

        function closeAllDropdowns(except) {
            NAV_DROPDOWNS.forEach(function(d) {
                if (d.menu === except) return;
                document.getElementById(d.menu)?.classList.add('hidden');
                dropdownTrigger(d.menu)?.setAttribute('aria-expanded', 'false');
                if (d.chevron) document.getElementById(d.chevron)?.classList.remove('rotate-180');
            });
        }

        function toggleDropdown(menuId, chevronId) {
            const menu    = document.getElementById(menuId);
            const chevron = chevronId ? document.getElementById(chevronId) : null;
            const isHidden = menu.classList.contains('hidden');
            closeAllDropdowns(menuId);
            menu.classList.toggle('hidden', !isHidden);
            dropdownTrigger(menuId)?.setAttribute('aria-expanded', String(isHidden));
            chevron?.classList.toggle('rotate-180', isHidden);
        }

        function toggleUserMenu()           { toggleDropdown('userMenu',      null); }
        function toggleLanguageMenu()        { toggleDropdown('languageMenu',   null); }
        function toggleServicesDropdown()    { toggleDropdown('servicesMenu',   'servicesChevron'); }

        function toggleMobileMenu() {
            const menu   = document.getElementById('mobileMenu');
            const button = dropdownTrigger('mobileMenu');
            const open   = menu.classList.toggle('hidden') === false;
            button?.setAttribute('aria-expanded', String(open));
            button?.setAttribute('aria-label', open ? 'Menü schließen' : 'Menü öffnen');
        }

        // Escape schließt offene Menüs und gibt den Fokus an den Auslöser zurück
        document.addEventListener('keydown', function(event) {
            if (event.key !== 'Escape') return;
            // nur Menüs, die es gibt: abgemeldet fehlt das Konto-Menü, sonst gälte es als offen
            const open = NAV_DROPDOWNS.find(function(d) { const m = document.getElementById(d.menu); return m && !m.classList.contains('hidden'); });
            if (open) {
                closeAllDropdowns(null);
                dropdownTrigger(open.menu)?.focus();
            } else if (!document.getElementById('mobileMenu')?.classList.contains('hidden')) {
                toggleMobileMenu();
                dropdownTrigger('mobileMenu')?.focus();
            }
        });

        // Close all dropdowns when clicking outside any of them
        document.addEventListener('click', function(event) {
            const insideAny = NAV_DROPDOWNS.some(function(d) {
                const wrapper = d.wrapper ? document.getElementById(d.wrapper) : null;
                return wrapper && wrapper.contains(event.target);
            });
            if (!insideAny) closeAllDropdowns(null);
        });
        
        // Toast notifications
        function showToast(message, type = 'success') {
            const toast = document.createElement('div');
            toast.className = `fixed top-20 right-4 z-50 px-6 py-4 rounded-lg shadow-lg text-white transform transition-transform duration-300 translate-x-full ${
                type === 'success' ? 'bg-green-500' : 'bg-red-500'
            }`;
            toast.textContent = message;
            
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.style.transform = 'translateX(0)';
            }, 100);
            
            setTimeout(() => {
                toast.style.transform = 'translateX(100%)';
                setTimeout(() => {
                    document.body.removeChild(toast);
                }, 300);
            }, 3000);
        }
        
        // Format price
        function formatPrice(amount) {
            return new Intl.NumberFormat('de-DE', {
                style: 'currency',
                currency: 'EUR'
            }).format(amount);
        }
        
        // Format date
        function formatDate(dateString) {
            return new Date(dateString).toLocaleDateString('de-DE');
        }
        
        // API helper functions
        async function apiRequest(endpoint, options = {}) {
            try {
                const response = await fetch('/api/' + endpoint, {
                    headers: {
                        'Content-Type': 'application/json',
                        ...options.headers
                    },
                    ...options
                });
                
                const data = await response.json();
                
                if (!response.ok) {
                    throw new Error(data.error || 'Request failed');
                }
                
                return data;
            } catch (error) {
                console.error('API Error:', error);
                throw error;
            }
        }
        
        // Cart functionality
        let cart = JSON.parse(localStorage.getItem('cart') || '[]');
        
        function addToCart(serviceId, serviceName, projectTitle, amount) {
            const item = {
                id: Date.now() + Math.random(),
                serviceId,
                serviceName,
                projectTitle,
                amount: parseFloat(amount)
            };
            
            cart.push(item);
            localStorage.setItem('cart', JSON.stringify(cart));
            updateCartUI();
            showToast('Item zum Warenkorb hinzugefügt');
        }
        
        function removeFromCart(itemId) {
            cart = cart.filter(item => item.id !== itemId);
            localStorage.setItem('cart', JSON.stringify(cart));
            updateCartUI();
            showToast('Item aus Warenkorb entfernt');
        }
        
        function clearCart() {
            cart = [];
            localStorage.setItem('cart', JSON.stringify(cart));
            updateCartUI();
        }
        
        function updateCartUI() {
            const cartCount = document.getElementById('cartCount');
            const cartTotal = document.getElementById('cartTotal');
            
            if (cartCount) {
                cartCount.textContent = cart.length;
            }
            
            if (cartTotal) {
                const total = cart.reduce((sum, item) => sum + item.amount, 0);
                cartTotal.textContent = formatPrice(total);
            }
        }
        
        // Initialize cart UI
        document.addEventListener('DOMContentLoaded', function() {
            updateCartUI();
        });
    </script>
    
    <?php if (isset($additionalScripts)): ?>
        <?php echo $additionalScripts; ?>
    <?php endif; ?>

    <!-- Einblend-Animation für Elemente mit data-reveal -->
    <script src="/assets/js/ds-reveal.js"></script>

    <!-- Custom Modals JavaScript -->
    <script src="/assets/js/custom-modals.js"></script>

    <!-- Cookie Banner JavaScript -->
    <script src="/assets/js/cookieBanner.js"></script>
    <script>
    // Keep main padding-top = height of fixed top wrapper (banner + nav)
    function syncMainPadding() {
        var wrapper = document.getElementById('top-fixed');
        var main    = document.getElementById('main-content');
        if (!wrapper || !main) return;
        main.style.paddingTop = wrapper.offsetHeight + 'px';
        document.documentElement.style.setProperty('--ds-top', wrapper.offsetHeight + 'px');
    }
    window.onBannerDismissed = syncMainPadding;
    requestAnimationFrame(function () { requestAnimationFrame(syncMainPadding); });
    window.addEventListener('resize', syncMainPadding);
    window.addEventListener('load',   syncMainPadding);
    </script>
</body>
</html>
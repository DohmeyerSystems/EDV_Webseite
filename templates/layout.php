<!DOCTYPE html>
<html lang="<?php echo htmlspecialchars(getCurrentLanguage()); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle ?? getPageTitle(); ?></title>
    <meta name="description" content="<?php echo $pageDescription ?? 'Professionelle Webentwicklung und Minecraft Java Plugin Development von Dohmeyer Systems. Individuelle Lösungen für Ihre digitalen Projekte.'; ?>">
    <meta name="theme-color" content="#0A1424">
    <script>document.documentElement.classList.add('js');</script>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/images/brand/favicon-32.png">
    <link rel="apple-touch-icon" href="/assets/images/brand/apple-touch-icon.png">

    <!-- Schriften -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        // Design "Navy & Gold": Blau-/Lila-Töne -> Navy, Gelb/Amber -> Gold.
        // So übernehmen auch ältere Seiten automatisch das neue Farbschema.
        (function () {
            var navy = { 50:'#F2F5FA', 100:'#E3E9F2', 200:'#C9D2E0', 300:'#A8B3C5', 400:'#7D8DA8', 500:'#3E5A8C', 600:'#1F3A66', 700:'#16284A', 800:'#0F1D33', 900:'#0A1424', 950:'#060D18' };
            var navyAlt = { 50:'#F3F5F9', 100:'#E4E9F1', 200:'#CBD4E3', 300:'#9FAFC9', 400:'#7287AB', 500:'#4A6596', 600:'#2A4677', 700:'#1C3359', 800:'#132540', 900:'#0C182C', 950:'#070F1C' };
            var gold = { 50:'#FBF7EE', 100:'#F4ECDC', 200:'#EBDDBF', 300:'#E2C487', 400:'#D6B370', 500:'#C49A4E', 600:'#A8803A', 700:'#8A6A2C', 800:'#6B5222', 900:'#4D3B18', 950:'#2E230E' };
            tailwind.config = {
                theme: {
                    extend: {
                        colors: {
                            primary: navy, blue: navy, sky: navy, cyan: navyAlt,
                            indigo: navyAlt, purple: navyAlt, violet: navyAlt,
                            yellow: gold, amber: gold, orange: gold, pink: gold, rose: gold, fuchsia: gold, gold: gold, navy: navy,
                            ink: '#0E1A2B'
                        },
                        fontFamily: {
                            sans: ['Inter', 'system-ui', 'sans-serif'],
                            display: ['"Plus Jakarta Sans"', 'Inter', 'sans-serif'],
                            mono: ['"JetBrains Mono"', 'ui-monospace', 'monospace']
                        }
                    }
                }
            };
        })();
    </script>

    <!-- Design-Theme -->
    <link rel="stylesheet" href="/assets/css/ds-theme.css">

    <!-- Cookie Banner CSS -->
    <link rel="stylesheet" href="/assets/css/cookieBanner.css">

    <!-- Custom Modals CSS -->
    <link rel="stylesheet" href="/assets/css/custom-modals.css">

    <!-- FontAwesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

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
?>
<body class="min-h-screen">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[10000] focus:bg-white focus:text-ink focus:px-4 focus:py-2 focus:rounded-md">Zum Inhalt springen</a>

    <!-- Fixed top wrapper: banner sits above nav, both in one fixed container -->
    <div id="top-fixed" style="position:fixed;top:0;left:0;right:0;z-index:9999;">
        <?php $bannerContext = 'public'; require_once __DIR__ . '/../pages/components/site-banners.php'; ?>
    <!-- Navigation -->
    <nav aria-label="Hauptnavigation" class="w-full" style="background:#0A1424;border-bottom:1px solid rgba(255,255,255,.08);">
        <div class="ds-container">
            <div class="flex items-center justify-between gap-6" style="height:72px;">
                <a href="/" class="flex items-center gap-3 flex-shrink-0 text-white" aria-label="Dohmeyer Systems – Startseite">
                    <img src="/assets/images/brand/ds-logo-mark-128.webp" srcset="/assets/images/brand/ds-logo-mark-128.webp 1x, /assets/images/brand/ds-logo-mark-256.webp 2x" width="46" height="46" alt="" class="flex-shrink-0">
                    <span class="flex flex-col leading-none">
                        <span class="font-display font-extrabold text-[19px] tracking-tight">Dohmeyer</span>
                        <span class="font-display font-medium text-[15px] mt-[3px]" style="color:#C9D2E0;">Systems</span>
                    </span>
                </a>

                <div class="hidden lg:flex items-center gap-0.5">
                    <a href="/" class="ds-nav-link"<?php echo $dsCurrent(['', 'home']); ?>><?php echo t('nav.home'); ?></a>

                    <!-- Services Dropdown -->
                    <div class="relative" id="servicesDropdown">
                        <button type="button" onclick="toggleServicesDropdown()" aria-haspopup="true" aria-controls="servicesMenu"
                                class="ds-nav-link"<?php echo $dsCurrent(['services', 'discord-bots', 'webspace', 'order']); ?>>
                            <?php echo t('nav.services'); ?>
                            <i class="fas fa-chevron-down text-[10px] transition-transform duration-200" id="servicesChevron" aria-hidden="true"></i>
                        </button>
                        <div id="servicesMenu" class="ds-menu hidden absolute left-0 mt-2 w-64 py-2 z-50">
                            <a href="/services" class="flex items-center gap-3 px-4 py-2.5 text-sm transition-colors">
                                <i class="fas fa-th-large w-4 text-gold-400" aria-hidden="true"></i>Alle Services
                            </a>
                            <div class="border-t my-1" style="border-color:rgba(255,255,255,.08)"></div>
                            <a href="/discord-bots" class="flex items-center gap-3 px-4 py-2.5 text-sm transition-colors">
                                <i class="fab fa-discord w-4 text-gold-400" aria-hidden="true"></i>Discord Bot Hosting
                            </a>
                            <a href="/webspace" class="flex items-center gap-3 px-4 py-2.5 text-sm transition-colors">
                                <i class="fas fa-server w-4 text-gold-400" aria-hidden="true"></i>Webspace Hosting
                            </a>
                            <div class="border-t my-1" style="border-color:rgba(255,255,255,.08)"></div>
                            <a href="/order" class="flex items-center gap-3 px-4 py-2.5 text-sm transition-colors">
                                <i class="fas fa-code w-4 text-gold-400" aria-hidden="true"></i>Individualprojekt
                            </a>
                        </div>
                    </div>

                    <!-- Reselling Dropdown -->
                    <div class="relative" id="resellingDropdown">
                        <button type="button" onclick="toggleResellingDropdown()" aria-haspopup="true" aria-controls="resellingMenu"
                                class="ds-nav-link"<?php echo $dsCurrent(['reselling']); ?>>
                            Reselling
                            <i class="fas fa-chevron-down text-[10px] transition-transform duration-200" id="resellingChevron" aria-hidden="true"></i>
                        </button>
                        <div id="resellingMenu" class="ds-menu hidden absolute left-0 mt-2 w-60 py-2 z-50">
                            <a href="/reselling/webspace" class="flex items-center gap-3 px-4 py-2.5 text-sm transition-colors">
                                <i class="fas fa-server w-4 text-gold-400" aria-hidden="true"></i>Webspace Reselling
                            </a>
                        </div>
                    </div>

                    <a href="/hostdesk" class="ds-nav-link"<?php echo $dsCurrent(['hostdesk']); ?>>HostDesk</a>
                    <a href="/projekte" class="ds-nav-link"<?php echo $dsCurrent(['projekte']); ?>><?php echo t('nav.projects'); ?></a>
                    <a href="/jobs" class="ds-nav-link"<?php echo $dsCurrent(['jobs']); ?>>Karriere</a>
                </div>

                <div class="hidden lg:flex items-center gap-2">
                    <!-- Language Switcher -->
                    <div class="relative" id="languageDropdown">
                        <button type="button" onclick="toggleLanguageMenu()" aria-haspopup="true" aria-controls="languageMenu" aria-label="Sprache wählen"
                                class="flex items-center gap-1.5 px-2.5 py-2 rounded-md text-sm font-medium transition-colors" style="color:#C9D2E0;min-height:40px;">
                            <i class="fas fa-globe text-xs" aria-hidden="true"></i>
                            <span><?php echo strtoupper(getCurrentLanguage()); ?></span>
                        </button>
                        <div id="languageMenu" class="ds-menu hidden absolute right-0 mt-2 w-40 py-1 z-50">
                            <?php foreach (getAvailableLanguages() as $lang): ?>
                                <a href="?lang=<?php echo $lang['code']; ?>" class="block px-4 py-2 text-sm transition-colors">
                                    <span class="mr-2"><?php echo $lang['flag']; ?></span><?php echo $lang['name']; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <?php if (isLoggedIn()): ?>
                        <!-- User Dropdown (Dashboard + Admin inside) -->
                        <div class="relative" id="userDropdown">
                            <?php
                                $userName  = $_SESSION['user_name'] ?? 'User';
                                $firstName = explode(' ', $userName)[0];
                                $initial   = strtoupper(mb_substr($firstName, 0, 1));
                            ?>
                            <button type="button" onclick="toggleUserMenu()" aria-haspopup="true" aria-controls="userMenu"
                                    class="flex items-center gap-2 pl-1.5 pr-3 py-1.5 rounded-lg text-sm font-medium text-white transition-colors" style="background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.10);">
                                <span class="w-7 h-7 rounded-md flex items-center justify-center font-bold text-xs flex-shrink-0" style="background:#D6B370;color:#0E1A2B;">
                                    <?php echo htmlspecialchars($initial); ?>
                                </span>
                                <span><?php echo htmlspecialchars($firstName); ?></span>
                                <i class="fas fa-chevron-down text-[10px]" style="color:#A8B3C5" aria-hidden="true"></i>
                            </button>
                            <div id="userMenu" class="ds-menu hidden absolute right-0 mt-2 w-56 py-1.5 z-50">
                                <div class="px-4 py-2 mb-1" style="border-bottom:1px solid rgba(255,255,255,.08)">
                                    <div class="text-xs font-medium uppercase tracking-wider" style="color:#A8B3C5">Eingeloggt als</div>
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
                                <a href="/logout" class="flex items-center gap-3 px-4 py-2 text-sm transition-colors" style="color:#FCA5A5">
                                    <i class="fas fa-sign-out-alt w-4" aria-hidden="true"></i><?php echo t('nav.logout'); ?>
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                        <a href="/login" class="ds-nav-link"><?php echo t('nav.login'); ?></a>
                        <a href="/register" class="ds-nav-link"><?php echo t('nav.register'); ?></a>
                    <?php endif; ?>
                    <a href="/order" class="ds-btn ds-btn--gold ds-btn--sm ml-1">Projekt anfragen</a>
                </div>

                <!-- Mobile menu button -->
                <button type="button" onclick="toggleMobileMenu()" aria-controls="mobileMenu" aria-label="Menü öffnen"
                        class="lg:hidden inline-flex items-center justify-center w-11 h-11 rounded-md text-white" style="border:1px solid rgba(255,255,255,.15)">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
            </div>
        </div>

        <!-- Mobile menu -->
        <div id="mobileMenu" class="hidden lg:hidden" style="background:#0F1D33;border-top:1px solid rgba(255,255,255,.08);max-height:calc(100vh - 72px);overflow-y:auto;">
            <div class="ds-container py-3 flex flex-col gap-1 text-[15px]" style="color:#DCE3EE">
                <a href="/" class="block px-3 py-3 rounded-md hover:bg-white/5">Home</a>
                <a href="/services" class="block px-3 py-3 rounded-md hover:bg-white/5 font-semibold text-white">Services</a>
                <a href="/discord-bots" class="block pl-7 pr-3 py-2.5 rounded-md hover:bg-white/5 text-sm"><i class="fab fa-discord mr-2 text-gold-400" aria-hidden="true"></i>Discord Bot Hosting</a>
                <a href="/webspace" class="block pl-7 pr-3 py-2.5 rounded-md hover:bg-white/5 text-sm"><i class="fas fa-server mr-2 text-gold-400" aria-hidden="true"></i>Webspace Hosting</a>
                <a href="/order" class="block pl-7 pr-3 py-2.5 rounded-md hover:bg-white/5 text-sm"><i class="fas fa-code mr-2 text-gold-400" aria-hidden="true"></i>Individualprojekt</a>
                <span class="block px-3 py-3 font-semibold text-white">Reselling</span>
                <a href="/reselling/webspace" class="block pl-7 pr-3 py-2.5 rounded-md hover:bg-white/5 text-sm"><i class="fas fa-server mr-2 text-gold-400" aria-hidden="true"></i>Webspace Reselling</a>
                <a href="/hostdesk" class="block px-3 py-3 rounded-md hover:bg-white/5">HostDesk</a>
                <a href="/projekte" class="block px-3 py-3 rounded-md hover:bg-white/5">Projekte</a>
                <a href="/jobs" class="block px-3 py-3 rounded-md hover:bg-white/5">Karriere</a>
                <div class="flex gap-2 px-3 py-2">
                    <?php foreach (getAvailableLanguages() as $lang): ?>
                        <a href="?lang=<?php echo $lang['code']; ?>" class="px-3 py-2 rounded-md text-sm" style="border:1px solid rgba(255,255,255,.15)"><?php echo $lang['flag']; ?> <?php echo strtoupper($lang['code']); ?></a>
                    <?php endforeach; ?>
                </div>

                <div class="mt-2 pt-3 flex flex-col gap-2" style="border-top:1px solid rgba(255,255,255,.08)">
                <?php if (isLoggedIn()): ?>
                    <div class="px-3 text-xs font-medium uppercase tracking-wider" style="color:#A8B3C5"><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'User'); ?></div>
                    <a href="/dashboard" class="flex items-center gap-2 px-3 py-3 rounded-md hover:bg-white/5"><i class="fas fa-th-large w-4 text-gold-400" aria-hidden="true"></i> Dashboard</a>
                    <?php if (($_SESSION['user_role'] ?? '') === 'admin'): ?>
                    <a href="/admin" class="flex items-center gap-2 px-3 py-3 rounded-md hover:bg-white/5"><i class="fas fa-shield-alt w-4 text-gold-400" aria-hidden="true"></i> Admin-Panel</a>
                    <?php endif; ?>
                    <a href="/logout" class="flex items-center gap-2 px-3 py-3 rounded-md hover:bg-white/5" style="color:#FCA5A5"><i class="fas fa-sign-out-alt w-4" aria-hidden="true"></i> Abmelden</a>
                <?php else: ?>
                    <div class="grid grid-cols-2 gap-2">
                        <a href="/login" class="ds-btn ds-btn--ghost-dark ds-btn--sm">Login</a>
                        <a href="/register" class="ds-btn ds-btn--ghost-dark ds-btn--sm">Registrieren</a>
                    </div>
                <?php endif; ?>
                    <a href="/order" class="ds-btn ds-btn--gold">Projekt anfragen</a>
                </div>
            </div>
        </div>
    </nav>
    </div><!-- /#top-fixed -->

    <!-- Main Content – padding-top set by JS to match #top-fixed height -->
    <main id="main-content" class="min-h-screen" style="padding-top:72px;">
        <?php echo $content ?? ''; ?>
    </main>

    <?php if (empty($hideFooterCta)): ?>
    <!-- Kontakt-Band -->
    <section aria-label="Kontakt" style="background:#F4F6F9;" class="py-16 md:py-20">
        <div class="ds-container">
            <div class="ds-waves rounded-[20px] p-8 md:p-14 flex flex-col lg:flex-row lg:items-center justify-between gap-8" style="background:#0F1D33;">
                <div class="max-w-2xl flex flex-col gap-3">
                    <h2 class="font-display font-extrabold text-white text-3xl md:text-4xl leading-tight"><?php echo t('footer.cta_title'); ?></h2>
                    <p class="text-lg leading-relaxed" style="color:#C9D2E0"><?php echo t('footer.cta_subtitle'); ?></p>
                    <ul class="flex flex-wrap gap-x-6 gap-y-2 mt-2 text-sm" style="color:#DCE3EE">
                        <li class="flex items-center gap-2"><i class="fas fa-check text-gold-400" aria-hidden="true"></i>Kostenlose Erstberatung</li>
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
    <footer style="background:#0A1424;color:#A8B3C5;" class="text-sm">
        <div class="ds-container pt-16 pb-8">
            <div class="grid gap-10" style="grid-template-columns:repeat(auto-fit,minmax(190px,1fr));">
                <div class="flex flex-col gap-4">
                    <a href="/" class="inline-block" aria-label="Dohmeyer Systems – Startseite">
                        <img src="/assets/images/brand/ds-logo-full-640.webp" width="150" height="131" alt="Dohmeyer Systems" loading="lazy" style="height:auto">
                    </a>
                    <p class="leading-relaxed max-w-xs"><?php echo t('footer.company_desc', ['year' => date('Y')]); ?></p>
                    <a href="mailto:<?php echo SITE_EMAIL; ?>" class="font-medium" style="color:#E2C487"><?php echo SITE_EMAIL; ?></a>
                </div>

                <div class="flex flex-col gap-3">
                    <h2 class="text-white font-display font-bold text-xs uppercase tracking-[.08em] mb-1"><?php echo t('footer.services'); ?></h2>
                    <a href="/services" class="hover:text-white transition-colors"><?php echo t('footer.service_web'); ?></a>
                    <a href="/services" class="hover:text-white transition-colors"><?php echo t('footer.service_minecraft'); ?></a>
                    <a href="/services" class="hover:text-white transition-colors"><?php echo t('footer.service_api'); ?></a>
                    <a href="/services" class="hover:text-white transition-colors"><?php echo t('footer.service_consulting'); ?></a>
                    <a href="/order" class="hover:text-white transition-colors">Individualprojekt</a>
                </div>

                <div class="flex flex-col gap-3">
                    <h2 class="text-white font-display font-bold text-xs uppercase tracking-[.08em] mb-1">Produkte</h2>
                    <a href="/discord-bots" class="hover:text-white transition-colors">Discord Bot Hosting</a>
                    <a href="/webspace" class="hover:text-white transition-colors">Webspace Hosting</a>
                    <a href="/reselling/webspace" class="hover:text-white transition-colors">Webspace Reselling</a>
                    <a href="/hostdesk" class="hover:text-white transition-colors">HostDesk</a>
                    <a href="/status" class="hover:text-white transition-colors">Status</a>
                </div>

                <div class="flex flex-col gap-3">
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
                <span><?php echo t('footer.copyright', ['year' => date('Y')]); ?> · <?php echo t('footer.made_with'); ?> ♥ <?php echo t('footer.in_location'); ?></span>
                <div class="flex flex-wrap gap-x-5 gap-y-2">
                    <a href="/impressum" class="hover:text-white transition-colors"><?php echo t('footer.legal_imprint'); ?></a>
                    <a href="/datenschutz" class="hover:text-white transition-colors"><?php echo t('footer.legal_privacy'); ?></a>
                    <a href="/agb" class="hover:text-white transition-colors"><?php echo t('footer.legal_terms'); ?></a>
                    <a href="/widerruf" class="hover:text-white transition-colors"><?php echo t('footer.legal_withdrawal'); ?></a>
                    <button type="button" onclick="CookieBanner.openSettings()" class="hover:text-white transition-colors"><?php echo t('footer.legal_cookies'); ?></button>
                </div>
            </div>
        </div>
    </footer>

    <!-- JavaScript -->
    <script>
        // Central registry: all nav dropdowns with their menu-id and optional chevron-id
        const NAV_DROPDOWNS = [
            { menu: 'servicesMenu',  chevron: 'servicesChevron',  wrapper: 'servicesDropdown' },
            { menu: 'resellingMenu', chevron: 'resellingChevron', wrapper: 'resellingDropdown' },
            { menu: 'userMenu',      chevron: null,               wrapper: 'userDropdown' },
            { menu: 'languageMenu',  chevron: null,               wrapper: 'languageDropdown' },
        ];

        function closeAllDropdowns(except) {
            NAV_DROPDOWNS.forEach(function(d) {
                if (d.menu === except) return;
                document.getElementById(d.menu)?.classList.add('hidden');
                if (d.chevron) document.getElementById(d.chevron)?.classList.remove('rotate-180');
            });
        }

        function toggleDropdown(menuId, chevronId) {
            const menu    = document.getElementById(menuId);
            const chevron = chevronId ? document.getElementById(chevronId) : null;
            const isHidden = menu.classList.contains('hidden');
            closeAllDropdowns(menuId);
            menu.classList.toggle('hidden', !isHidden);
            chevron?.classList.toggle('rotate-180', isHidden);
        }

        function toggleUserMenu()           { toggleDropdown('userMenu',      null); }
        function toggleLanguageMenu()        { toggleDropdown('languageMenu',   null); }
        function toggleServicesDropdown()    { toggleDropdown('servicesMenu',   'servicesChevron'); }
        function toggleResellingDropdown()   { toggleDropdown('resellingMenu',  'resellingChevron'); }

        function toggleMobileMenu() {
            document.getElementById('mobileMenu').classList.toggle('hidden');
        }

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

    <!-- Einblend-Animation für alle Elemente mit data-reveal (seitenübergreifend) -->
    <script>
    (function () {
        var els = document.querySelectorAll('[data-reveal]:not(.revealed)');
        if (!els.length) return;
        if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            els.forEach(function (el) { el.classList.add('revealed'); });
            return;
        }
        var obs = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) return;
                var delay = parseFloat(entry.target.dataset.revealDelay || 0) * 1000;
                setTimeout(function () { entry.target.classList.add('revealed'); }, delay);
                obs.unobserve(entry.target);
            });
        }, { threshold: 0.1, rootMargin: '0px 0px -40px 0px' });
        els.forEach(function (el) { obs.observe(el); });
        // Sicherheitsnetz: nach 3 s alles sichtbar machen, falls ein Element nie ausgelöst wird
        setTimeout(function () { els.forEach(function (el) { el.classList.add('revealed'); }); }, 3000);
    })();
    </script>

    <!-- Custom Modals JavaScript -->
    <script src="/assets/js/custom-modals.js"></script>

    <!-- Cookie Banner JavaScript -->
    <script src="/assets/js/cookieBanner.js"></script>
    <script>
    // Keep main padding-top = height of fixed top wrapper (banner + nav)
    function syncMainPadding() {
        var wrapper = document.getElementById('top-fixed');
        var main    = document.getElementById('main-content');
        if (wrapper && main) main.style.paddingTop = wrapper.offsetHeight + 'px';
    }
    window.onBannerDismissed = syncMainPadding;
    requestAnimationFrame(function () { requestAnimationFrame(syncMainPadding); });
    window.addEventListener('resize', syncMainPadding);
    window.addEventListener('load',   syncMainPadding);
    </script>
</body>
</html>
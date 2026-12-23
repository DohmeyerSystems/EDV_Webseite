<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php
    // Titel im Kundenbereich immer „Seite – Kundenbereich – Dohmeyer Systems“, egal wie die Seite ihn setzt
    $dashTitle = preg_replace('/\s*[-–|]\s*' . preg_quote(SITE_NAME, '/') . '\s*$/u', '', trim((string) ($pageTitle ?? '')));
    if (!str_contains($dashTitle, 'Kundenbereich')) $dashTitle = trim($dashTitle . ' – Kundenbereich', ' –');
    ?>
    <title><?php echo formatPageTitle($dashTitle); ?></title>
    <meta name="description" content="<?php echo $pageDescription ?? 'Ihr persönliches Dashboard.'; ?>">
    <meta name="robots" content="noindex">
    <?php require __DIR__ . '/partials/ds-head.php'; ?>
    <style>
        /* Kundenbereich – Navigation */
        .ds-side { background: var(--ds-navy-900); border-right: 1px solid rgba(255,255,255,.06); }
        .nav-item {
            display: flex; align-items: center; gap: .7rem;
            padding: .55rem .8rem; border-radius: 8px;
            font-size: 14px; font-weight: 500; color: var(--ds-muted-dark);
            transition: background .15s, color .15s;
        }
        .nav-item:hover { background: rgba(255,255,255,.05); color: #FFFFFF; }
        /* Aktiv: Tönung, Champagner Hell und halbfett; kein Seitenstrich (DESIGN.md: nie mit Seitenstreifen) */
        .nav-item.active { background: rgba(214,179,112,.12); color: var(--ds-gold-light); font-weight: 600; }
        .nav-item .icon { width: 1.1rem; text-align: center; flex-shrink: 0; opacity: .9; }
        .sidebar-section-label {
            padding: 0 .8rem; margin: 1.35rem 0 .35rem;
            font-size: 11px; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--ds-label-dark);
        }
        /* Seiten-Wrapper der einzelnen Dashboard-Seiten an das Layout angleichen */
        #page-content > .min-h-screen { min-height: 0; background: transparent; padding-top: 0; }
        #page-content > .min-h-screen > .max-w-7xl, #page-content > .min-h-screen > .container { padding-left: 0; padding-right: 0; }
        .ds-topbar { background: color-mix(in srgb, var(--ds-bg) 92%, transparent); backdrop-filter: saturate(160%) blur(8px); border-bottom: 1px solid var(--ds-border); }
        /* Seitenleiste auf dem Handy: fährt wie eine Schublade, nicht mit der weichen Standardkurve */
        /* Doppelte Klasse: schlägt Tailwinds transition-transform, dessen Styles das CDN später einfügt */
        .ds-side.ds-drawer { transition-timing-function: var(--ease-drawer, cubic-bezier(0.32, 0.72, 0, 1)); }
        @media (prefers-reduced-motion: reduce) { .ds-side.ds-drawer { transition-duration: 0ms; } }
    </style>
    <link rel="stylesheet" href="/assets/css/custom-modals.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body class="antialiased" style="background:var(--ds-bg)">
<a href="#page-content" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[10000] focus:bg-white focus:px-4 focus:py-2 focus:rounded-md">Zum Inhalt springen</a>

<!-- Banner -->
<div id="top-fixed" style="position:fixed;top:0;left:0;right:0;z-index:9999;">
    <?php $bannerContext = 'dashboard'; require_once __DIR__ . '/../pages/components/site-banners.php'; ?>
</div>

<!-- Mobile overlay -->
<div id="sidebar-overlay" onclick="toggleSidebar()" class="fixed inset-0 z-40 hidden lg:hidden" style="background:rgba(6,13,24,.6)"></div>

<?php
    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    function navActive(string $path, bool $exact = false): string {
        global $uri;
        if ($exact) return $uri === $path ? 'active' : '';
        return (str_starts_with($uri, $path)) ? 'active' : '';
    }
    function navCurrent(string $path, bool $exact = false): string {
        return navActive($path, $exact) ? ' aria-current="page"' : '';
    }
    $dashUser = getCurrentUser();
    $initial  = strtoupper(mb_substr($dashUser['first_name'] ?? 'U', 0, 1));
    $fullName = htmlspecialchars(trim(($dashUser['first_name'] ?? '') . ' ' . ($dashUser['last_name'] ?? '')));
    $email    = htmlspecialchars($dashUser['email'] ?? '');
    // Nur Produktarten, die der Kunde nutzt (oder deren Seite gerade offen ist)
    $usage = customerProductUsage((string) ($_SESSION['user_id'] ?? ''));
    $products = array_values(array_filter([
        ['/dashboard/webspaces', 'fas fa-server', 'Webspaces', false],
        ['/dashboard/discord-bots', 'fab fa-discord', 'Discord-Bots', false],
        ['/dashboard/domains', 'fas fa-globe', 'Domains', false],
        ['/dashboard/licenses', 'fas fa-key', 'Lizenzen', false],
        ['/dashboard/abos', 'fas fa-rotate', 'Service-Abos', false],
    ], fn($item) => ($usage[basename($item[0])] ?? 0) > 0 || navActive($item[0], false)));
    // Vier Gruppen: Übersicht mit Aufträgen, Rechnungen und Verträgen, genutzte Leistungen, Konto, Weitere (unten).
    // Die erste Gruppe trägt kein Label: ihr erster Eintrag heißt schon „Übersicht“
    $navItems = [
        ''               => [
            ['/dashboard', 'fas fa-house', 'Übersicht', true],
            ['/dashboard/orders', 'fas fa-bag-shopping', 'Anfragen & Aufträge', false],
            ['/dashboard/projects', 'fas fa-folder-open', 'Meine Projekte', false],
            ['/dashboard/invoices', 'fas fa-file-invoice', 'Rechnungen', false],
            ['/dashboard/vertraege', 'fas fa-file-signature', 'Verträge', false],
        ],
        'Meine Leistungen' => $products,
        'Konto'          => [
            ['/dashboard/profile', 'fas fa-circle-user', 'Profil', false],
            ['/dashboard/security', 'fas fa-shield-halved', 'Sicherheit', true],
            ['/dashboard/security-log', 'fas fa-list-check', 'Sicherheitsprotokoll', false],
        ],
    ];
?>
<!-- ═══════════════ SIDEBAR ═══════════════ -->
<aside id="sidebar" aria-label="Kundenbereich"
       class="ds-side fixed top-0 left-0 h-screen w-64 z-50 flex flex-col transform -translate-x-full lg:translate-x-0 transition-transform duration-300 ds-drawer">

    <!-- Logo -->
    <div class="flex items-center gap-3 px-5 h-[68px] flex-shrink-0" style="border-bottom:1px solid rgba(255,255,255,.06)">
        <a href="/" class="flex items-center gap-3 text-white" aria-label="Dohmeyer Systems – Website">
            <img src="/assets/images/brand/ds-logo-mark-128.webp" srcset="/assets/images/brand/ds-logo-mark-128.webp 1x, /assets/images/brand/ds-logo-mark-256.webp 2x" width="38" height="38" alt="">
            <span class="flex flex-col leading-none">
                <span class="font-display font-extrabold text-[16px]">Dohmeyer</span>
                <span class="text-[12px] mt-[3px]" style="color:var(--ds-muted-dark)">Kundenbereich</span>
            </span>
        </a>
        <button type="button" id="sidebar-close" onclick="toggleSidebar()" aria-label="Menü schließen"
                class="lg:hidden ml-auto inline-flex items-center justify-center w-11 h-11 rounded-lg text-white" style="border:1px solid rgba(255,255,255,.14)">
            <i class="fas fa-xmark" aria-hidden="true"></i>
        </button>
    </div>

    <!-- User card -->
    <div class="flex items-center gap-3 px-3.5 py-3 mx-3 mt-4 rounded-xl flex-shrink-0" style="background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.07)">
        <div class="w-9 h-9 rounded-lg flex items-center justify-center font-bold text-sm flex-shrink-0" style="background:var(--ds-gold);color:var(--ds-ink)">
            <?= $initial ?>
        </div>
        <div class="min-w-0">
            <div class="text-sm font-semibold text-white truncate"><?= $fullName ?></div>
            <div class="text-xs truncate" style="color:var(--ds-muted-dark)"><?= $email ?></div>
        </div>
    </div>

    <!-- Navigation -->
    <nav class="flex-1 overflow-y-auto px-3 pt-1 pb-4">
        <?php foreach (array_filter($navItems) as $section => $items): ?>
            <?php if ($section !== ''): ?><div class="sidebar-section-label"><?= $section ?></div><?php else: ?><div class="h-3" aria-hidden="true"></div><?php endif; ?>
            <?php foreach ($items as [$href, $icon, $label, $exact]): ?>
                <a href="<?= $href ?>" class="nav-item <?= navActive($href, $exact) ?>"<?= navCurrent($href, $exact) ?>>
                    <i class="icon <?= $icon ?>" aria-hidden="true"></i> <?= $label ?>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>

        <div class="sidebar-section-label">Weitere</div>
        <a href="/ticket" class="nav-item"><i class="icon fas fa-headset" aria-hidden="true"></i> Support-Ticket</a>
        <a href="/services" class="nav-item"><i class="icon fas fa-table-cells-large" aria-hidden="true"></i> Alle Leistungen</a>
        <a href="/" class="nav-item"><i class="icon fas fa-arrow-left" aria-hidden="true"></i> Zur Website</a>
        <a href="/kuendigen" class="nav-item"><i class="icon fas fa-file-circle-xmark" aria-hidden="true"></i> Verträge hier kündigen</a>

        <?php if (($_SESSION['user_role'] ?? '') === 'admin'): ?>
        <div class="sidebar-section-label">Administration</div>
        <a href="/admin" class="nav-item">
            <i class="icon fas fa-shield-halved" aria-hidden="true"></i> <span>Admin-Bereich</span>
            <span class="ml-auto text-[10px] font-bold px-1.5 py-0.5 rounded" style="background:rgba(214,179,112,.16);color:var(--ds-gold-light)">ADMIN</span>
        </a>
        <?php endif; ?>

        <?php if (in_array($_SESSION['user_role'] ?? '', ['admin', 'project_manager'])): ?>
        <?php if (($_SESSION['user_role'] ?? '') === 'project_manager'): ?>
        <div class="sidebar-section-label">Management</div>
        <?php endif; ?>
        <a href="/pm/projects" class="nav-item">
            <i class="icon fas fa-list-check" aria-hidden="true"></i> <span>Projekt-Manager</span>
            <span class="ml-auto text-[10px] font-bold px-1.5 py-0.5 rounded" style="background:rgba(214,179,112,.16);color:var(--ds-gold-light)">PM</span>
        </a>
        <?php endif; ?>
    </nav>

    <!-- Logout -->
    <div class="px-3 py-3 flex-shrink-0" style="border-top:1px solid rgba(255,255,255,.06)">
        <a href="/logout" class="nav-item">
            <i class="icon fas fa-arrow-right-from-bracket" aria-hidden="true"></i> Abmelden
        </a>
    </div>
</aside>

<!-- ═══════════════ MAIN ═══════════════ -->
<main id="main-content" class="lg:ml-64 min-h-screen flex flex-col">

    <?php if (!empty($_SESSION['admin_impersonating'])): ?>
    <div class="sticky top-0 z-40 px-4 py-2 flex items-center justify-between text-sm" style="background:var(--ds-gold);color:var(--ds-ink)">
        <span><i class="fas fa-user-secret mr-2" aria-hidden="true"></i>Admin-Ansicht als <strong><?= htmlspecialchars($_SESSION['user_name']) ?></strong></span>
        <button type="button" onclick="stopImpersonation()" class="px-3 py-1 rounded text-xs font-bold" style="background:rgba(14,26,43,.12)">
            <i class="fas fa-arrow-left mr-1" aria-hidden="true"></i>Zurück
        </button>
    </div>
    <script>
    function stopImpersonation() {
        fetch('/api/stop-impersonation.php', { method: 'POST' })
            .then(r => r.json())
            .then(d => { if (d.success) window.location.href = d.redirect || '/admin/users'; })
            .catch(() => { window.location.href = '/admin/users'; });
    }
    </script>
    <?php endif; ?>

    <!-- Top bar -->
    <div class="ds-topbar sticky top-0 z-30">
        <div class="flex items-center justify-between gap-4 px-4 sm:px-7 lg:px-8 h-[68px] max-w-7xl mx-auto w-full">
            <div class="flex items-center gap-3">
                <button type="button" id="mobile-menu-button" onclick="toggleSidebar()" aria-controls="sidebar" aria-expanded="false" aria-label="Menü öffnen"
                        class="lg:hidden inline-flex items-center justify-center w-11 h-11 rounded-lg" style="border:1px solid var(--ds-line-light);color:var(--ds-ink)">
                    <svg id="hamburger-icon" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    <svg id="close-icon" class="w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
                <span class="text-sm font-semibold" style="color:var(--ds-muted)">Kundenbereich</span>
            </div>
            <div class="flex items-center gap-2">
                <a href="/ticket" class="ds-btn ds-btn--light ds-btn--sm hidden md:inline-flex"><i class="fas fa-headset text-xs" aria-hidden="true"></i> Support</a>
                <a href="/order" class="ds-btn ds-btn--light ds-btn--sm"><i class="fas fa-plus text-xs" aria-hidden="true"></i> <span class="hidden sm:inline">Projekt anfragen</span><span class="sm:hidden">Anfragen</span></a>
            </div>
        </div>
    </div>

    <!-- Page content -->
    <div id="page-content" class="ds-form flex-1 p-4 sm:p-7 lg:p-8 max-w-7xl w-full mx-auto">
        <?php echo ds_tight_punctuation($content); ?>
    </div>
</main>

<script>
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebar-overlay');
    const ham     = document.getElementById('hamburger-icon');
    const close   = document.getElementById('close-icon');
    const isOpen  = !sidebar.classList.contains('-translate-x-full');
    sidebar.classList.toggle('-translate-x-full', isOpen);
    overlay.classList.toggle('hidden', isOpen);
    ham?.classList.toggle('hidden', !isOpen);
    close?.classList.toggle('hidden', isOpen);
    const button = document.getElementById('mobile-menu-button');
    button?.setAttribute('aria-expanded', String(!isOpen));
    button?.setAttribute('aria-label', isOpen ? 'Menü öffnen' : 'Menü schließen');
    // Fokus: beim Öffnen auf das X im Menü, beim Schließen zurück zum Menüknopf
    syncSidebarInert();
    if (window.innerWidth < 1024) (isOpen ? button : document.getElementById('sidebar-close'))?.focus();
}
// Geschlossene Seitenleiste auf dem Handy: aus der Tab-Reihenfolge und dem Vorlesen nehmen
function syncSidebarInert() {
    const sidebar = document.getElementById('sidebar');
    sidebar.inert = window.innerWidth < 1024 && sidebar.classList.contains('-translate-x-full');
}
syncSidebarInert();
window.addEventListener('resize', syncSidebarInert);
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !document.getElementById('sidebar').classList.contains('-translate-x-full') && window.innerWidth < 1024) toggleSidebar();
});
</script>
<script src="/assets/js/custom-modals.js"></script>
<script src="/assets/js/ds-reveal.js"></script>
<script>
function syncBannerOffsets() {
    var h = (document.getElementById('top-fixed') || {}).offsetHeight || 0;
    var sidebar = document.getElementById('sidebar');
    if (sidebar) { sidebar.style.top = h + 'px'; sidebar.style.height = 'calc(100vh - ' + h + 'px)'; }
    document.getElementById('main-content').style.paddingTop = h + 'px';
}
window.onBannerDismissed = syncBannerOffsets;
requestAnimationFrame(function () { requestAnimationFrame(syncBannerOffsets); });
window.addEventListener('resize', syncBannerOffsets);
window.addEventListener('load', syncBannerOffsets);
</script>
<?php if (isset($additionalScripts)) echo $additionalScripts; ?>
</body>
</html>

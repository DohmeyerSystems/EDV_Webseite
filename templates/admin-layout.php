<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo formatPageTitle($pageTitle ?? 'Admin'); ?></title>
    <meta name="description" content="<?php echo $pageDescription ?? 'Admin Dashboard.'; ?>">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: { 400:'#60a5fa', 500:'#3b82f6', 600:'#2563eb', 700:'#1d4ed8' },
                        admin:   { 400:'#fb923c', 500:'#f97316', 600:'#ea580c', 700:'#c2410c' }
                    }
                }
            }
        }
    </script>
    <style>
        .nav-item {
            display: flex;
            align-items: center;
            gap: 0.625rem;
            padding: 0.5rem 0.875rem;
            border-radius: 0.5rem;
            font-size: 0.875rem;
            font-weight: 500;
            color: #9ca3af;
            transition: background 0.15s, color 0.15s;
            position: relative;
        }
        .nav-item:hover { background: rgba(255,255,255,0.06); color: #f9fafb; }
        .nav-item.active { background: rgba(249,115,22,0.15); color: #fb923c; }
        .nav-item.active::before {
            content: '';
            position: absolute;
            left: 0; top: 25%; bottom: 25%;
            width: 3px;
            background: #f97316;
            border-radius: 0 3px 3px 0;
        }
        .nav-item .icon { width: 1.1rem; text-align: center; flex-shrink: 0; }
        .sidebar-section-label {
            padding: 0 0.875rem;
            margin-top: 1.25rem;
            margin-bottom: 0.25rem;
            font-size: 0.65rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #4b5563;
        }
    </style>
    <link rel="stylesheet" href="/assets/css/custom-modals.css">
    <link rel="stylesheet" href="/assets/css/cookieBanner.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body class="bg-gray-50 antialiased">

<!-- Banner -->
<div id="top-fixed" style="position:fixed;top:0;left:0;right:0;z-index:9999;">
    <?php $bannerContext = 'admin'; require_once __DIR__ . '/../pages/components/site-banners.php'; ?>
</div>

<!-- Mobile overlay -->
<div id="sidebar-overlay" onclick="toggleSidebar()"
     class="fixed inset-0 bg-black/50 z-40 hidden lg:hidden"></div>

<!-- ═══════════════ SIDEBAR ═══════════════ -->
<?php
    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    function adminNavActive(string $path, bool $exact = false): string {
        global $uri;
        if ($exact) return $uri === $path ? 'active' : '';
        return str_starts_with($uri, $path) ? 'active' : '';
    }
    $adminUser    = getCurrentUser();
    $adminInitial = strtoupper(mb_substr($adminUser['first_name'] ?? 'A', 0, 1));
    $adminName    = htmlspecialchars(trim(($adminUser['first_name'] ?? '') . ' ' . ($adminUser['last_name'] ?? '')));
    $adminEmail   = htmlspecialchars($adminUser['email'] ?? '');
?>
<aside id="sidebar"
       class="fixed top-0 left-0 h-screen w-60 bg-gray-900 border-r border-gray-800 z-50
              flex flex-col transform -translate-x-full lg:translate-x-0 transition-transform duration-200">

    <!-- Logo -->
    <div class="flex items-center gap-3 px-5 py-5 border-b border-gray-800 flex-shrink-0">
        <a href="/admin" class="flex items-center gap-2.5 group">
            <div class="w-8 h-8 bg-gradient-to-br from-orange-500 to-orange-700 rounded-lg flex items-center justify-center shadow group-hover:scale-105 transition-transform">
                <i class="fas fa-shield-alt text-white text-xs"></i>
            </div>
            <div class="leading-tight">
                <div class="text-sm font-bold text-white">DohmeyerSystems</div>
                <div class="text-xs font-bold text-orange-400 tracking-widest">ADMIN</div>
            </div>
        </a>
    </div>

    <!-- Admin user card -->
    <div class="flex items-center gap-3 px-4 py-3.5 mx-3 mt-3 rounded-xl bg-orange-500/10 border border-orange-500/20 flex-shrink-0">
        <div class="w-9 h-9 rounded-lg bg-gradient-to-br from-orange-500 to-orange-700 flex items-center justify-center text-white font-bold text-sm flex-shrink-0">
            <?= $adminInitial ?>
        </div>
        <div class="min-w-0">
            <div class="text-sm font-semibold text-white truncate"><?= $adminName ?></div>
            <div class="text-xs text-orange-400 font-bold">Administrator</div>
        </div>
    </div>

    <!-- Navigation -->
    <nav class="flex-1 overflow-y-auto px-3 pt-2 pb-4">

        <!-- Übersicht -->
        <div class="sidebar-section-label">Übersicht</div>
        <a href="/admin" class="nav-item <?= adminNavActive('/admin', true) ?>">
            <i class="icon fas fa-home"></i> Dashboard
        </a>

        <!-- Kunden & Bestellungen -->
        <div class="sidebar-section-label">Kunden & Bestellungen</div>
        <a href="/admin/users" class="nav-item <?= adminNavActive('/admin/users') ?>">
            <i class="icon fas fa-users"></i> Benutzer
        </a>
        <a href="/admin/orders" class="nav-item <?= adminNavActive('/admin/orders') ?>">
            <i class="icon fas fa-shopping-bag"></i> Bestellungen
        </a>
        <a href="/admin/quotes" class="nav-item <?= adminNavActive('/admin/quotes') ?>">
            <i class="icon fas fa-file-signature"></i> Angebote
        </a>
        <a href="/admin/invoices" class="nav-item <?= adminNavActive('/admin/invoices') ?>">
            <i class="icon fas fa-file-invoice"></i> Rechnungen
        </a>
        <a href="/admin/tickets" class="nav-item <?= adminNavActive('/admin/tickets') ?>">
            <i class="icon fas fa-headset"></i> Support-Tickets
        </a>

        <!-- Hosting -->
        <div class="sidebar-section-label">Hosting</div>
        <a href="/admin/webspace" class="nav-item <?= adminNavActive('/admin/webspace') ?>">
            <i class="icon fas fa-server"></i> Webspace
        </a>
        <a href="/admin/discord-bots" class="nav-item <?= adminNavActive('/admin/discord-bots') ?>">
            <i class="icon fab fa-discord"></i> Discord Bots
        </a>
        <a href="/admin/domains" class="nav-item <?= adminNavActive('/admin/domains') ?>">
            <i class="icon fas fa-globe"></i> Domains
        </a>
        <a href="/admin/domain-orders" class="nav-item <?= adminNavActive('/admin/domain-orders') ?>">
            <i class="icon fas fa-shopping-cart"></i> Domain-Bestellungen
        </a>

        <!-- Lizenzen -->
        <div class="sidebar-section-label">Lizenzen</div>
        <a href="/admin/licenses" class="nav-item <?= adminNavActive('/admin/licenses', true) ?>">
            <i class="icon fas fa-key"></i> Lizenzen
        </a>
        <a href="/admin/licenses/products" class="nav-item <?= adminNavActive('/admin/licenses/products') ?>">
            <i class="icon fas fa-box"></i> Lizenz-Produkte
        </a>
        <a href="/admin/licenses/releases" class="nav-item <?= adminNavActive('/admin/licenses/releases') ?>">
            <i class="icon fas fa-download"></i> Versionen
        </a>

        <!-- Projekte & Content -->
        <div class="sidebar-section-label">Projekte & Content</div>
        <a href="/admin/projects" class="nav-item <?= adminNavActive('/admin/projects') ?>">
            <i class="icon fas fa-folder-open"></i> Projekte
        </a>
        <a href="/admin/portfolio" class="nav-item <?= adminNavActive('/admin/portfolio') ?>">
            <i class="icon fas fa-images"></i> Portfolio
        </a>
        <a href="/admin/jobs" class="nav-item <?= adminNavActive('/admin/jobs') ?>">
            <i class="icon fas fa-briefcase"></i> Jobs
        </a>
        <a href="/admin/banners" class="nav-item <?= adminNavActive('/admin/banners') ?>">
            <i class="icon fas fa-bullhorn"></i> Banners
        </a>

        <!-- Status-Seite -->
        <div class="sidebar-section-label">Status-Seite</div>
        <a href="/admin/status" class="nav-item <?= adminNavActive('/admin/status', true) ?>">
            <i class="icon fas fa-chart-bar"></i> Übersicht
        </a>
        <a href="/admin/status/services" class="nav-item <?= adminNavActive('/admin/status/services') ?>">
            <i class="icon fas fa-server"></i> Services
        </a>
        <a href="/admin/status/incidents" class="nav-item <?= adminNavActive('/admin/status/incidents') ?>">
            <i class="icon fas fa-exclamation-circle"></i> Incidents
        </a>
        <a href="/admin/status/maintenance" class="nav-item <?= adminNavActive('/admin/status/maintenance') ?>">
            <i class="icon fas fa-tools"></i> Wartungen
        </a>
        <a href="/admin/status/settings" class="nav-item <?= adminNavActive('/admin/status/settings') ?>">
            <i class="icon fas fa-cog"></i> Einstellungen
        </a>

        <!-- Einstellungen & System -->
        <div class="sidebar-section-label">System</div>
        <a href="/admin/services" class="nav-item <?= adminNavActive('/admin/services') ?>">
            <i class="icon fas fa-th-large"></i> Service-Verwaltung
        </a>
        <a href="/admin/stripe-monitor" class="nav-item <?= adminNavActive('/admin/stripe-monitor') ?>">
            <i class="icon fas fa-credit-card"></i> Stripe Monitor
        </a>

        <!-- Navigation -->
        <div class="sidebar-section-label">Navigation</div>
        <a href="/dashboard" class="nav-item">
            <i class="icon fas fa-user-circle"></i> Kunden-Dashboard
        </a>
        <a href="/pm/projects" class="nav-item">
            <i class="icon fas fa-tasks"></i> Projekt Manager
        </a>
        <a href="/" class="nav-item">
            <i class="icon fas fa-arrow-left"></i> Zur Website
        </a>

    </nav>

    <!-- Logout -->
    <div class="px-3 py-3 border-t border-gray-800 flex-shrink-0">
        <a href="/logout" class="nav-item text-red-400 hover:text-red-300 hover:bg-red-500/10">
            <i class="icon fas fa-sign-out-alt"></i> Abmelden
        </a>
    </div>
</aside>

<!-- ═══════════════ MAIN ═══════════════ -->
<main id="main-content" class="lg:ml-60 min-h-screen flex flex-col">

    <!-- Mobile topbar -->
    <div class="lg:hidden sticky top-0 z-30 bg-gray-900 border-b border-gray-800 px-4 py-3 flex items-center justify-between">
        <button id="mobile-menu-button" onclick="toggleSidebar()" class="text-gray-400 hover:text-white transition-colors">
            <svg id="hamburger-icon" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
            </svg>
            <svg id="close-icon" class="w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
        </button>
        <div class="flex items-center gap-2">
            <span class="text-sm font-bold text-white">DohmeyerSystems</span>
            <span class="text-xs font-bold text-orange-400 bg-orange-500/10 px-1.5 py-0.5 rounded tracking-widest">ADMIN</span>
        </div>
        <div class="w-5"></div>
    </div>

    <!-- Page content -->
    <div class="flex-1 p-5 sm:p-7 lg:p-8 max-w-7xl w-full mx-auto">
        <?php echo $content; ?>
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
}
</script>
<script src="/assets/js/custom-modals.js"></script>
<script src="/assets/js/cookieBanner.js"></script>
<script>
function syncBannerOffsets() {
    var h = (document.getElementById('top-fixed') || {}).offsetHeight || 0;
    var sidebar = document.getElementById('sidebar');
    if (sidebar) { sidebar.style.top = h+'px'; sidebar.style.height = 'calc(100vh - '+h+'px)'; }
    document.getElementById('main-content').style.paddingTop = h+'px';
}
window.onBannerDismissed = syncBannerOffsets;
requestAnimationFrame(function(){ requestAnimationFrame(syncBannerOffsets); });
window.addEventListener('resize', syncBannerOffsets);
window.addEventListener('load',   syncBannerOffsets);
</script>
<?php if (isset($additionalScripts)) echo $additionalScripts; ?>
</body>
</html>
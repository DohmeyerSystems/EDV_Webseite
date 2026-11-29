<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle ?? 'Dashboard – Dohmeyer Systems'; ?></title>
    <meta name="description" content="<?php echo $pageDescription ?? 'Ihr persönliches Dashboard.'; ?>">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: {
                            50:  '#eff6ff',
                            100: '#dbeafe',
                            400: '#60a5fa',
                            500: '#3b82f6',
                            600: '#2563eb',
                            700: '#1d4ed8',
                            900: '#1e3a8a',
                        }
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
        .nav-item:hover {
            background: rgba(255,255,255,0.06);
            color: #f9fafb;
        }
        .nav-item.active {
            background: rgba(59,130,246,0.15);
            color: #60a5fa;
        }
        .nav-item.active::before {
            content: '';
            position: absolute;
            left: 0;
            top: 25%;
            bottom: 25%;
            width: 3px;
            background: #3b82f6;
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
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body class="bg-gray-50 antialiased">

<!-- Banner -->
<div id="top-fixed" style="position:fixed;top:0;left:0;right:0;z-index:9999;">
    <?php $bannerContext = 'dashboard'; require_once __DIR__ . '/../pages/components/site-banners.php'; ?>
</div>

<!-- Mobile overlay -->
<div id="sidebar-overlay" onclick="toggleSidebar()"
     class="fixed inset-0 bg-black/50 z-40 hidden lg:hidden"></div>

<!-- ═══════════════ SIDEBAR ═══════════════ -->
<?php
    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    function navActive(string $path, bool $exact = false): string {
        global $uri;
        if ($exact) return $uri === $path ? 'active' : '';
        return (str_starts_with($uri, $path)) ? 'active' : '';
    }
    $dashUser = getCurrentUser();
    $initial  = strtoupper(mb_substr($dashUser['first_name'] ?? 'U', 0, 1));
    $fullName = htmlspecialchars(trim(($dashUser['first_name'] ?? '') . ' ' . ($dashUser['last_name'] ?? '')));
    $email    = htmlspecialchars($dashUser['email'] ?? '');
?>
<aside id="sidebar"
       class="fixed top-0 left-0 h-screen w-60 bg-gray-900 border-r border-gray-800 z-50
              flex flex-col transform -translate-x-full lg:translate-x-0 transition-transform duration-200">

    <!-- Logo -->
    <div class="flex items-center gap-3 px-5 py-5 border-b border-gray-800 flex-shrink-0">
        <a href="/" class="flex items-center gap-2.5 group">
            <div class="w-8 h-8 bg-gradient-to-br from-primary-500 to-primary-700 rounded-lg flex items-center justify-center shadow group-hover:scale-105 transition-transform">
                <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"/>
                </svg>
            </div>
            <span class="text-sm font-bold text-white leading-tight">Dohmeyer<br><span class="text-primary-400">Systems</span></span>
        </a>
    </div>

    <!-- User card -->
    <div class="flex items-center gap-3 px-4 py-3.5 mx-3 mt-3 rounded-xl bg-gray-800/60 border border-gray-700/50 flex-shrink-0">
        <div class="w-9 h-9 rounded-lg bg-gradient-to-br from-primary-500 to-primary-700 flex items-center justify-center text-white font-bold text-sm flex-shrink-0">
            <?= $initial ?>
        </div>
        <div class="min-w-0">
            <div class="text-sm font-semibold text-white truncate"><?= $fullName ?></div>
            <div class="text-xs text-gray-400 truncate"><?= $email ?></div>
        </div>
    </div>

    <!-- Navigation -->
    <nav class="flex-1 overflow-y-auto px-3 pt-2 pb-4">

        <!-- Übersicht -->
        <div class="sidebar-section-label">Übersicht</div>
        <a href="/dashboard" class="nav-item <?= navActive('/dashboard', true) ?>">
            <i class="icon fas fa-home"></i> Dashboard
        </a>

        <!-- Meine Services -->
        <div class="sidebar-section-label">Meine Services</div>
        <a href="/dashboard/webspaces" class="nav-item <?= navActive('/dashboard/webspaces') ?>">
            <i class="icon fas fa-server"></i> Webspaces
        </a>
        <a href="/dashboard/discord-bots" class="nav-item <?= navActive('/dashboard/discord-bots') ?>">
            <i class="icon fab fa-discord"></i> Discord Bots
        </a>
        <a href="/dashboard/licenses" class="nav-item <?= navActive('/dashboard/licenses') ?>">
            <i class="icon fas fa-key"></i> Lizenzen
        </a>

        <!-- Abrechnung -->
        <div class="sidebar-section-label">Abrechnung</div>
        <a href="/dashboard/orders" class="nav-item <?= navActive('/dashboard/orders') ?>">
            <i class="icon fas fa-shopping-bag"></i> Bestellungen
        </a>
        <a href="/dashboard/invoices" class="nav-item <?= navActive('/dashboard/invoices') ?>">
            <i class="icon fas fa-file-invoice"></i> Rechnungen
        </a>

        <!-- Projekte -->
        <div class="sidebar-section-label">Projekte</div>
        <a href="/dashboard/projects" class="nav-item <?= navActive('/dashboard/projects') ?>">
            <i class="icon fas fa-folder-open"></i> Meine Projekte
        </a>

        <!-- Konto -->
        <div class="sidebar-section-label">Konto</div>
        <a href="/dashboard/profile" class="nav-item <?= navActive('/dashboard/profile') ?>">
            <i class="icon fas fa-user-circle"></i> Profil
        </a>
        <a href="/dashboard/security" class="nav-item <?= navActive('/dashboard/security', true) ?>">
            <i class="icon fas fa-shield-alt"></i> Sicherheit
        </a>
        <a href="/dashboard/security-log" class="nav-item <?= navActive('/dashboard/security-log') ?>">
            <i class="icon fas fa-list-alt"></i> Aktivitätslog
        </a>

        <!-- Weitere -->
        <div class="sidebar-section-label">Weitere</div>
        <a href="/hostdesk" class="nav-item">
            <i class="icon fas fa-headset"></i> HostDesk Support
        </a>
        <a href="/services" class="nav-item">
            <i class="icon fas fa-th-large"></i> Alle Services
        </a>
        <a href="/" class="nav-item">
            <i class="icon fas fa-arrow-left"></i> Zurück zur Website
        </a>

        <?php if (($_SESSION['user_role'] ?? '') === 'admin'): ?>
        <div class="sidebar-section-label">Administration</div>
        <a href="/admin" class="nav-item" style="background:rgba(249,115,22,0.12);color:#fb923c;">
            <i class="icon fas fa-shield-alt"></i>
            <span>Admin-Bereich</span>
            <span class="ml-auto text-xs bg-orange-500/20 text-orange-400 px-1.5 py-0.5 rounded font-bold">ADMIN</span>
        </a>
        <?php endif; ?>

        <?php if (in_array($_SESSION['user_role'] ?? '', ['admin', 'project_manager'])): ?>
        <?php if (($_SESSION['user_role'] ?? '') === 'project_manager'): ?>
        <div class="sidebar-section-label">Management</div>
        <?php endif; ?>
        <a href="/pm/projects" class="nav-item" style="background:rgba(139,92,246,0.12);color:#a78bfa;">
            <i class="icon fas fa-tasks"></i>
            <span>Projekt Manager</span>
            <span class="ml-auto text-xs bg-violet-500/20 text-violet-400 px-1.5 py-0.5 rounded font-bold">PM</span>
        </a>
        <?php endif; ?>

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

    <?php if (!empty($_SESSION['admin_impersonating'])): ?>
    <div class="sticky top-0 z-40 bg-amber-500 text-white px-4 py-2 flex items-center justify-between text-sm shadow">
        <span><i class="fas fa-user-secret mr-2"></i>Admin-Ansicht als <strong><?= htmlspecialchars($_SESSION['user_name']) ?></strong></span>
        <button onclick="stopImpersonation()" class="bg-white/20 hover:bg-white/30 px-3 py-0.5 rounded text-xs font-bold transition-colors">
            <i class="fas fa-arrow-left mr-1"></i>Zurück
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
        <span class="text-sm font-bold text-white">Dohmeyer<span class="text-primary-400">Systems</span></span>
        <div class="w-5"></div>
    </div>

    <!-- Page content -->
    <div class="flex-1 p-5 sm:p-7 lg:p-8 max-w-7xl w-full mx-auto">
        <?php echo $content; ?>
    </div>
</main>

<script>
function toggleSidebar() {
    const sidebar   = document.getElementById('sidebar');
    const overlay   = document.getElementById('sidebar-overlay');
    const ham       = document.getElementById('hamburger-icon');
    const close     = document.getElementById('close-icon');
    const isOpen    = !sidebar.classList.contains('-translate-x-full');
    sidebar.classList.toggle('-translate-x-full', isOpen);
    overlay.classList.toggle('hidden', isOpen);
    ham?.classList.toggle('hidden', !isOpen);
    close?.classList.toggle('hidden', isOpen);
}
</script>
<script src="/assets/js/custom-modals.js"></script>
<script>
function syncBannerOffsets() {
    var h = (document.getElementById('top-fixed') || {}).offsetHeight || 0;
    var sidebar = document.getElementById('sidebar');
    if (sidebar) { sidebar.style.top = h+'px'; sidebar.style.height = 'calc(100vh - '+h+'px)'; }
    var topbars = document.querySelectorAll('.lg\\:ml-60 .sticky');
    topbars.forEach(function(el) { /* handled by sticky */ });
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
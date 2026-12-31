<?php
// Sitzung erst nach config.php starten: dort stehen die Cookie-Einstellungen (HttpOnly, Secure, SameSite)
require_once 'config/database.php';
require_once 'config/config.php';
require_once 'includes/functions.php';
require_once 'includes/language.php';
session_start();

// CSRF (includes/csrf.php): Token in HTML-Antworten einsetzen, schreibende Anfragen ohne gültiges Token abweisen.
// Das Token entsteht hier, solange die Sitzung sicher noch offen ist.
csrf_token();
ob_start('csrf_output_filter');

// Initialize language system
initLanguage();

// Angemeldete Sitzung einmal prüfen (Passwort seit der Anmeldung geändert?) und die Rolle frisch laden
if (!empty($_SESSION['user_id'])) {
    isLoggedIn();
}

// Router
$request = $_SERVER['REQUEST_URI'];
$path = parse_url($request, PHP_URL_PATH);

// Entferne führende Slashes und query parameters
$route = trim($path, '/');

csrf_protect($route === 'login'); // includes/csrf.php; bei der Anmeldung auch ohne bestehende Anmeldung

// API Routes
if (strpos($route, 'api/') === 0) {
    require_once 'api/router.php';
    exit;
}


// Web Routes
switch($route) {
    case '':
    case 'home':
        require_once 'pages/landing.php';
        break;
    
    case 'login':
        require_once 'pages/login.php';
        break;
        
    case 'register':
        require_once 'pages/register.php';
        break;
        
    case 'verify-email':
        require_once 'pages/verify-email.php';
        break;

    case 'email-bestaetigen':
        require_once 'pages/email-bestaetigen.php';
        break;
        
    case 'forgot-password':
        require_once 'pages/forgot-password.php';
        break;
		
    case 'reset-password':
        require_once 'pages/reset-password.php';
        break;

		
    case 'status':
    case 'status/api':
    case 'status/api-docs':
        // Der Status läuft auf einer eigenen Seite mit der Statusseiten-Software: dauerhaft dorthin
        require_once 'includes/products.php';
        header('Location: ' . STATUS_PAGE_URL, true, 301);
        exit;

    case 'dashboard':
        requireAuth();
        require_once 'pages/dashboard/main.php';
        break;
        
    case 'services':
        require_once 'pages/services.php';
        break;

    case 'projekte':
        require_once 'pages/projekte.php';
        break;

    case 'order':
        require_once 'pages/order.php';
        break;
        
    case 'checkout':
        require_once 'pages/checkout.php';
        break;

    case 'service-abo':
        require_once 'pages/service-abo.php';
        break;
		
    case 'jobs':
        require_once 'pages/jobs.php';
        break;
		
		
    case 'hostdesk':
        require_once 'pages/hostdesk.php';
        break;

    case 'statusseite':   // Software-Lizenz im Monatsabo; weitere Produkte: LICENSE_PRODUCT_PATHS
        $licenseProductSlug = 'statuspage';
        require_once 'pages/license-product.php';
        break;
		
    case 'webspace':
        require_once 'pages/webspace.php';
        break;

    case 'domains':   // Domains über Skrime im Jahresabo (includes/domains.php)
        require_once 'pages/domains.php';
        break;
		
    case 'reselling/webspace':
        // Webspace-Reselling hat eine eigene Seite: dauerhaft dorthin umleiten
        require_once 'includes/products.php';
        header('Location: ' . RESELLER_SITE_URL, true, 301);
        exit;		
		
    case 'accept-quote':
        require_once 'pages/accept-quote.php';
        break;		
        
    case 'payment/success':
        require_once 'pages/payment/success.php';
        break;
        
    case 'payment/redirect':
        require_once 'pages/payment/redirect.php';
        break;
		
    case 'payment/invoice-success':
        require_once 'pages/payment/invoice-success.php';
        break;		
        
    case 'dashboard/profile':
        requireAuth();
        require_once 'pages/dashboard/profile.php';
        break;
        
    case 'dashboard/orders':
        requireAuth();
        require_once 'pages/dashboard/orders.php';
        break;
        
    case 'dashboard/invoices':
        requireAuth();
        require_once 'pages/dashboard/invoices.php';
        break;
        
    case 'dashboard/projects':
        requireAuth();
        require_once 'pages/dashboard/projects.php';
        break;
        
    case 'dashboard/security':
        requireAuth();
        require_once 'pages/dashboard/security.php';
        break;
        
    case 'dashboard/security-log':
        requireAuth();
        require_once 'pages/dashboard/security-log.php';
        break;

		
		
    case 'discord-bots':
        require_once 'pages/discord-bots.php';
        break;

    case 'dashboard/discord-bots':
        requireAuth();
        require_once 'pages/dashboard/discord-bots.php';
        break;

    case 'dashboard/discord-bots/order':
        requireAuth();
        require_once 'pages/dashboard/discord-bot-order.php';
        break;

    case 'dashboard/discord-bots/manage':
        requireAuth();
        require_once 'pages/dashboard/discord-bot-manage.php';
        break;

    case 'dashboard/licenses':
        requireAuth();
        require_once 'pages/dashboard/licenses.php';
        break;

    case 'dashboard/vertraege':
        requireAuth();
        require_once 'pages/dashboard/vertraege.php';
        break;

    case 'dashboard/vertraege/datei':
        requireAuth();
        require_once 'pages/dashboard/vertrag-datei.php';
        break;

    case 'dashboard/abos':
        requireAuth();
        require_once 'pages/dashboard/abos.php';
        break;
		
    case 'dashboard/domains':
        requireAuth();
        require_once 'pages/dashboard/domains.php';
        break;

    case 'dashboard/domains/order':
        requireAuth();
        require_once 'pages/dashboard/domain-order.php';
        break;

    case 'dashboard/domains/manage':
        requireAuth();
        require_once 'pages/dashboard/domain-manage.php';
        break;

    case 'dashboard/webspaces':
        requireAuth();
        require_once 'pages/dashboard/webspaces.php';
        break;

    case 'dashboard/webspaces/order':
        requireAuth();
        require_once 'pages/dashboard/webspace-order.php';
        break;

    case 'dashboard/webspaces/manage':
        requireAuth();
        require_once 'pages/dashboard/webspace-manage.php';
        break;		
		
    case 'admin/discord-bots':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/discord-bots.php';
        break;		
		
    case 'admin':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/dashboard.php';
        break;
                
    case 'admin/users':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/users.php';
        break;
		        
    case 'admin/projects':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/projects.php';
        break;
        
    case 'admin/orders':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/orders.php';
        break;
		
    case 'admin/quotes':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/quotes.php';
        break;
        
    case 'admin/kuendigungen':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/kuendigungen.php';
        break;

    case 'admin/vertraege':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/vertraege.php';
        break;

    case 'admin/services':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/services.php';
        break;
        
    case 'admin/invoices':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/invoices.php';
        break;
        
    case 'admin/stripe-monitor':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/stripe-monitor.php';
        break;

    case 'admin/portfolio':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/portfolio.php';
        break;
		
    case 'admin/jobs':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/jobs.php';
        break;	

    case 'admin/status':
    case 'admin/status/services':
    case 'admin/status/incidents':
    case 'admin/status/maintenance':
    case 'admin/status/settings':
        // Verwaltet wird der Status in der Statusseiten-Software
        require_once 'includes/products.php';
        header('Location: ' . STATUS_PAGE_URL . '/admin', true, 301);
        exit;

		
		
    case 'admin/banners':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/banners.php';
        break;		
		
    case 'admin/licenses':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/licenses.php';
        break;

    case 'admin/licenses/products':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/license-products.php';
        break;

    case 'admin/licenses/releases':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/license-releases.php';
        break;
		

    case 'admin/webspace':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/webspace.php';
        break;

    case 'admin/domains':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/domains.php';
        break;
		
		
    // Project Manager Routes
    case 'pm':
        requireAuth();
        requireRole(['admin', 'project_manager']);
        header('Location: /pm/projects');
        exit;
        break;

    case 'pm/projects':
        requireAuth();
        requireRole(['admin', 'project_manager']);
        require_once 'pages/pm/projects.php';
        break;
		
		
    // Legal Pages
    case 'impressum':
        require_once 'pages/legal/impressum.php';
        break;

    case 'datenschutz':
        require_once 'pages/legal/datenschutz.php';
        break;

    case 'agb':
        require_once 'pages/legal/agb.php';
        break;

    case 'widerruf':
        require_once 'pages/legal/widerruf.php';
        break;

    case 'wartungsbedingungen':
        require_once 'pages/legal/wartung.php';
        break;

    case 'kuendigen':   // Kündigungsbutton nach § 312k BGB, ohne Anmeldung
        require_once 'pages/kuendigen.php';
        break;

    case 'ticket':
        require_once 'pages/ticket.php';
        break;

    case 'admin/tickets':
        requireAuth();
        requireRole('admin');
        require_once 'pages/admin/tickets.php';
        break;		
		
    case 'logout':
        logout();
        header('Location: /');
        exit;
        break;
        
    default:
        // API Routes - Simple pattern matching
        if (preg_match('#^admin/orders/(\d+)$#', $route, $m)) {
            requireAuth();
            requireRole('admin');
            $_GET['order_id'] = $m[1];
            require_once 'pages/admin/orders.php';
        } elseif ($route === 'api/tickets' || $route === 'api/tickets/lookup' || $route === 'api/tickets/admin') {
            require_once 'api/tickets.php';
        } elseif (strpos($route, 'projekt/') === 0) {
            // Extract slug from route (projekt/{slug})
            $slug = substr($route, 8); // Remove 'projekt/' prefix
            $_GET['slug'] = $slug;
            require_once 'pages/projekt-detail.php';
        } elseif (strpos($route, 'jobs/') === 0) {
            // Extract slug from route (jobs/{slug})
            $slug = substr($route, 5); // Remove 'jobs/' prefix
            $params = ['slug' => $slug];
            require_once 'pages/job-detail.php';
        } else {
            require_once 'pages/404.php';
        }
        break;
}
?>
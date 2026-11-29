<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle ?? getPageTitle(); ?></title>
    <meta name="description" content="<?php echo $pageDescription ?? 'Professionelle Webentwicklung und Minecraft Java Plugin Development von Dohmeyer Systems. Individuelle Lösungen für Ihre digitalen Projekte.'; ?>">
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: {
                            50: '#f0f9ff',
                            500: '#3b82f6',
                            600: '#2563eb',
                            700: '#1d4ed8',
                            900: '#1e3a8a'
                        }
                    }
                }
            }
        }
    </script>
    
    <!-- Custom CSS -->
    <style>
        .gradient-bg {
            background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 50%, #2563eb 100%);
        }
        .gradient-bg-purple {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        .card-hover {
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .card-hover:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        }
        .nav-link {
            position: relative;
            transition: all 0.3s ease;
        }
        .nav-link::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 50%;
            width: 0;
            height: 2px;
            background: linear-gradient(90deg, #3b82f6, #2563eb);
            transition: all 0.3s ease;
            transform: translateX(-50%);
        }
        .nav-link:hover::after {
            width: 100%;
        }
        .hero-gradient {
            background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 50%, #6366f1 100%);
            position: relative;
            overflow: hidden;
        }
        .hero-gradient::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background:
                radial-gradient(circle at 20% 50%, rgba(99, 102, 241, 0.3) 0%, transparent 50%),
                radial-gradient(circle at 80% 80%, rgba(59, 130, 246, 0.3) 0%, transparent 50%);
            animation: pulse 15s ease-in-out infinite;
        }
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }
        .gradient-border {
            position: relative;
        }
        .gradient-border::before {
            content: '';
            position: absolute;
            inset: 0;
            border-radius: inherit;
            padding: 2px;
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            -webkit-mask: linear-gradient(#fff 0 0) content-box, linear-gradient(#fff 0 0);
            -webkit-mask-composite: xor;
            mask-composite: exclude;
        }
    </style>

    <!-- Cookie Banner CSS -->
    <link rel="stylesheet" href="/assets/css/cookieBanner.css">

    <!-- Custom Modals CSS -->
    <link rel="stylesheet" href="/assets/css/custom-modals.css">

    <!-- FontAwesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
	
    <?php if (!empty($extraHead)) echo $extraHead; ?>	
	
</head>
<body class="bg-gray-50 min-h-screen">
    <!-- Fixed top wrapper: banner sits above nav, both in one fixed container -->
    <div id="top-fixed" style="position:fixed;top:0;left:0;right:0;z-index:9999;">
        <?php $bannerContext = 'public'; require_once __DIR__ . '/../pages/components/site-banners.php'; ?>
    <!-- Navigation -->
    <nav class="bg-gradient-to-r from-gray-900 via-gray-800 to-gray-900 shadow-2xl w-full">
        <!-- Decorative gradient line -->
        <div class="absolute bottom-0 left-1/2 transform -translate-x-1/2 w-64 h-1 bg-gradient-to-r from-transparent via-primary-500 to-transparent"></div>

        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-16">
                <div class="flex items-center">
                    <a href="/" class="flex-shrink-0 flex items-center group">
                        <div class="w-10 h-10 bg-gradient-to-br from-primary-500 to-primary-700 rounded-lg flex items-center justify-center mr-3 transform group-hover:scale-110 transition-transform duration-200">
                            <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"></path>
                            </svg>
                        </div>
                        <span class="text-2xl font-bold text-white">Dohmeyer Systems</span>
                    </a>
                </div>

                <div class="hidden md:flex items-center space-x-0.5">
                    <a href="/" class="nav-link text-gray-300 hover:text-white px-3 py-2 rounded-lg text-sm font-medium transition-colors"><?php echo t('nav.home'); ?></a>

                    <!-- Services Dropdown -->
                    <div class="relative" id="servicesDropdown">
                        <button onclick="toggleServicesDropdown()"
                                class="nav-link text-gray-300 hover:text-white px-3 py-2 rounded-lg text-sm font-medium transition-colors inline-flex items-center gap-1">
                            <?php echo t('nav.services'); ?>
                            <i class="fas fa-chevron-down text-xs transition-transform duration-200" id="servicesChevron"></i>
                        </button>
                        <div id="servicesMenu"
                             class="hidden absolute left-0 mt-2 w-56 bg-gray-800 border border-gray-700 rounded-xl shadow-2xl py-2 z-50">
                            <a href="/services"
                               class="flex items-center gap-3 px-4 py-2.5 text-sm text-gray-300 hover:bg-gray-700 hover:text-white transition-colors">
                                <i class="fas fa-th-large w-4 text-primary-400"></i>
                                Alle Services
                            </a>
                            <div class="border-t border-gray-700 my-1"></div>
                            <a href="/discord-bots"
                               class="flex items-center gap-3 px-4 py-2.5 text-sm text-gray-300 hover:bg-gray-700 hover:text-white transition-colors">
                                <i class="fab fa-discord w-4 text-indigo-400"></i>
                                Discord Bot Hosting
                            </a>
                            <a href="/webspace"
                               class="flex items-center gap-3 px-4 py-2.5 text-sm text-gray-300 hover:bg-gray-700 hover:text-white transition-colors">
                                <i class="fas fa-server w-4 text-blue-400"></i>
                                Webspace Hosting
                            </a>
                            <div class="border-t border-gray-700 my-1"></div>
                            <a href="/order"
                               class="flex items-center gap-3 px-4 py-2.5 text-sm text-gray-300 hover:bg-gray-700 hover:text-white transition-colors">
                                <i class="fas fa-code w-4 text-purple-400"></i>
                                Individualprojekt
                            </a>
                        </div>
                    </div>

                    <!-- Reselling Dropdown -->
                    <div class="relative" id="resellingDropdown">
                        <button onclick="toggleResellingDropdown()"
                                class="nav-link text-gray-300 hover:text-white px-3 py-2 rounded-lg text-sm font-medium transition-colors inline-flex items-center gap-1">
                            Reselling
                            <i class="fas fa-chevron-down text-xs transition-transform duration-200" id="resellingChevron"></i>
                        </button>
                        <div id="resellingMenu"
                             class="hidden absolute left-0 mt-2 w-56 bg-gray-800 border border-gray-700 rounded-xl shadow-2xl py-2 z-50">
                            <a href="/reselling/webspace"
                               class="flex items-center gap-3 px-4 py-2.5 text-sm text-gray-300 hover:bg-gray-700 hover:text-white transition-colors">
                                <i class="fas fa-server w-4 text-blue-400"></i>
                                Webspace Reselling
                            </a>
                        </div>
                    </div>

                    <a href="/hostdesk" class="nav-link text-gray-300 hover:text-white px-3 py-2 rounded-lg text-sm font-medium transition-colors">HostDesk</a>
                    <a href="/projekte" class="nav-link text-gray-300 hover:text-white px-3 py-2 rounded-lg text-sm font-medium transition-colors"><?php echo t('nav.projects'); ?></a>
                    <a href="/jobs" class="nav-link text-gray-300 hover:text-white px-3 py-2 rounded-lg text-sm font-medium transition-colors">Karriere</a>

                    <!-- Language Switcher -->
                    <div class="relative ml-1" id="languageDropdown">
                        <button onclick="toggleLanguageMenu()" class="flex items-center gap-1.5 text-gray-300 hover:text-white bg-gray-700/50 hover:bg-gray-700 px-2.5 py-2 rounded-lg text-sm font-medium transition-all">
                            <i class="fas fa-globe text-xs"></i>
                            <span><?php echo strtoupper(getCurrentLanguage()); ?></span>
                            <i class="fas fa-chevron-down text-xs"></i>
                        </button>
                        <div id="languageMenu" class="hidden absolute right-0 mt-2 w-40 bg-gray-800 border border-gray-700 rounded-lg shadow-xl py-1 z-50">
                            <?php foreach (getAvailableLanguages() as $lang): ?>
                                <a href="?lang=<?php echo $lang['code']; ?>" class="block px-4 py-2 text-sm text-gray-300 hover:bg-gray-700 hover:text-white transition-colors">
                                    <span class="mr-2"><?php echo $lang['flag']; ?></span>
                                    <?php echo $lang['name']; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <?php if (isLoggedIn()): ?>
                        <!-- User Dropdown (Dashboard + Admin inside) -->
                        <div class="relative ml-1" id="userDropdown">
                            <?php
                                $userName  = $_SESSION['user_name'] ?? 'User';
                                $firstName = explode(' ', $userName)[0];
                                $initial   = strtoupper(mb_substr($firstName, 0, 1));
                            ?>
                            <button onclick="toggleUserMenu()" class="flex items-center gap-2 text-gray-300 hover:text-white bg-gray-700/60 hover:bg-gray-700 pl-1.5 pr-3 py-1.5 rounded-lg text-sm font-medium transition-all">
                                <span class="w-7 h-7 rounded-md bg-gradient-to-br from-primary-500 to-primary-700 flex items-center justify-center text-white font-bold text-xs flex-shrink-0">
                                    <?php echo htmlspecialchars($initial); ?>
                                </span>
                                <span><?php echo htmlspecialchars($firstName); ?></span>
                                <i class="fas fa-chevron-down text-xs text-gray-400"></i>
                            </button>
                            <div id="userMenu" class="hidden absolute right-0 mt-2 w-52 bg-gray-800 border border-gray-700 rounded-xl shadow-2xl py-1.5 z-50">
                                <div class="px-4 py-2 border-b border-gray-700 mb-1">
                                    <div class="text-xs text-gray-500 font-medium uppercase tracking-wider">Eingeloggt als</div>
                                    <div class="text-sm text-white font-semibold truncate"><?php echo htmlspecialchars($userName); ?></div>
                                </div>
                                <a href="/dashboard" class="flex items-center gap-3 px-4 py-2 text-sm text-gray-300 hover:bg-gray-700 hover:text-white transition-colors">
                                    <i class="fas fa-th-large w-4 text-primary-400"></i>
                                    <?php echo t('nav.dashboard'); ?>
                                </a>
                                <?php if ($_SESSION['user_role'] === 'admin'): ?>
                                <a href="/admin" class="flex items-center gap-3 px-4 py-2 text-sm text-gray-300 hover:bg-gray-700 hover:text-white transition-colors">
                                    <i class="fas fa-shield-alt w-4 text-orange-400"></i>
                                    Admin-Panel
                                </a>
                                <?php endif; ?>
                                <div class="border-t border-gray-700 my-1"></div>
                                <a href="/logout" class="flex items-center gap-3 px-4 py-2 text-sm text-red-400 hover:bg-gray-700 hover:text-red-300 transition-colors">
                                    <i class="fas fa-sign-out-alt w-4"></i>
                                    <?php echo t('nav.logout'); ?>
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                        <a href="/login" class="nav-link text-gray-300 hover:text-white px-3 py-2 rounded-lg text-sm font-medium transition-colors ml-1"><?php echo t('nav.login'); ?></a>
                        <a href="/register" class="bg-gradient-to-r from-primary-600 to-primary-700 hover:from-primary-700 hover:to-primary-800 text-white px-5 py-2 rounded-lg text-sm font-semibold ml-1 transform hover:scale-105 transition-all duration-200 shadow-lg hover:shadow-xl">
                            <?php echo t('nav.register'); ?>
                        </a>
                    <?php endif; ?>
                </div>

                <!-- Mobile menu button -->
                <div class="md:hidden flex items-center">
                    <button onclick="toggleMobileMenu()" class="text-gray-300 hover:text-white focus:outline-none focus:text-white transition-colors">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        <!-- Mobile menu -->
        <div id="mobileMenu" class="hidden md:hidden bg-gray-800 border-t border-gray-700">
            <div class="px-2 pt-2 pb-3 space-y-1">
                <a href="/" class="block px-3 py-2 text-gray-300 hover:text-white hover:bg-gray-700 rounded-lg transition-colors">Home</a>
                <a href="/services" class="block px-3 py-2 text-gray-300 hover:text-white hover:bg-gray-700 rounded-lg transition-colors font-medium">Services</a>
                <a href="/discord-bots" class="block pl-6 px-3 py-2 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition-colors text-sm"><i class="fab fa-discord mr-2 text-indigo-400"></i>Discord Bot Hosting</a>
                <a href="/webspace" class="block pl-6 px-3 py-2 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition-colors text-sm"><i class="fas fa-server mr-2 text-blue-400"></i>Webspace Hosting</a>
                <span class="block px-3 py-2 text-gray-300 font-medium">Reselling</span>
                <a href="/reselling/webspace" class="block pl-6 px-3 py-2 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition-colors text-sm"><i class="fas fa-server mr-2 text-blue-400"></i>Webspace Reselling</a>
                <a href="/hostdesk" class="block px-3 py-2 text-gray-300 hover:text-white hover:bg-gray-700 rounded-lg transition-colors">HostDesk</a>
                <a href="/projekte" class="block px-3 py-2 text-gray-300 hover:text-white hover:bg-gray-700 rounded-lg transition-colors">Projekte</a>
                <a href="/jobs" class="block px-3 py-2 text-gray-300 hover:text-white hover:bg-gray-700 rounded-lg transition-colors">Karriere</a>

                <?php if (isLoggedIn()): ?>
                    <div class="border-t border-gray-700 my-2 pt-2">
                        <div class="px-3 py-1 text-xs text-gray-500 font-medium uppercase tracking-wider"><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'User'); ?></div>
                        <a href="/dashboard" class="flex items-center gap-2 px-3 py-2 text-gray-300 hover:text-white hover:bg-gray-700 rounded-lg transition-colors"><i class="fas fa-th-large w-4 text-primary-400"></i> Dashboard</a>
                        <?php if ($_SESSION['user_role'] === 'admin'): ?>
                        <a href="/admin" class="flex items-center gap-2 px-3 py-2 text-gray-300 hover:text-white hover:bg-gray-700 rounded-lg transition-colors"><i class="fas fa-shield-alt w-4 text-orange-400"></i> Admin-Panel</a>
                        <?php endif; ?>
                        <a href="/logout" class="flex items-center gap-2 px-3 py-2 text-red-400 hover:text-red-300 hover:bg-gray-700 rounded-lg transition-colors"><i class="fas fa-sign-out-alt w-4"></i> Abmelden</a>
                    </div>
                <?php else: ?>
                    <div class="border-t border-gray-700 my-2 pt-2">
                        <a href="/login" class="block px-3 py-2 text-gray-300 hover:text-white hover:bg-gray-700 rounded-lg transition-colors">Login</a>
                        <a href="/register" class="block px-3 py-2 bg-gradient-to-r from-primary-600 to-primary-700 text-white hover:from-primary-700 hover:to-primary-800 rounded-lg transition-all">Registrieren</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </nav>
    </div><!-- /#top-fixed -->

    <!-- Main Content – padding-top set by JS to match #top-fixed height -->
    <main id="main-content" class="min-h-screen" style="padding-top:64px;">
        <?php echo $content ?? ''; ?>
    </main>
    
    <!-- Footer -->
    <footer class="relative bg-gradient-to-br from-gray-900 via-gray-800 to-gray-900">
        <!-- Decorative top border -->
        <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-primary-500 via-primary-600 to-primary-700"></div>

        <!-- Main Footer Content -->
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <!-- Top Section with CTA -->
            <div class="py-12 border-b border-gray-700/50">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 items-center">
                    <div>
                        <h3 class="text-3xl font-bold text-white mb-3"><?php echo t('footer.cta_title'); ?></h3>
                        <p class="text-gray-300 text-lg">
                            <?php echo t('footer.cta_subtitle'); ?>
                        </p>
                    </div>
                    <div class="flex flex-col sm:flex-row gap-4 lg:justify-end">
                        <a href="/services" class="inline-flex items-center justify-center px-8 py-4 bg-primary-600 hover:bg-primary-700 text-white font-semibold rounded-lg transition-all duration-200 transform hover:scale-105 shadow-lg hover:shadow-xl">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                            </svg>
                            <?php echo t('footer.cta_start_project'); ?>
                        </a>
                        <a href="mailto:<?php echo SITE_EMAIL; ?>" class="inline-flex items-center justify-center px-8 py-4 bg-gray-700 hover:bg-gray-600 text-white font-semibold rounded-lg transition-all duration-200 shadow-lg hover:shadow-xl">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                            </svg>
                            <?php echo t('footer.cta_contact'); ?>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Links Section -->
            <div class="py-12">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-8 lg:gap-12">
                    <!-- Company Info -->
                    <div class="lg:col-span-2">
                        <div class="flex items-center mb-4">
                            <div class="w-10 h-10 bg-gradient-to-br from-primary-500 to-primary-700 rounded-lg flex items-center justify-center mr-3">
                                <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"></path>
                                </svg>
                            </div>
                            <h3 class="text-2xl font-bold text-white">Dohmeyer Systems</h3>
                        </div>
                        <p class="text-gray-400 leading-relaxed mb-6">
                            <?php echo t('footer.company_desc', ['year' => date('Y')]); ?>
                        </p>

                        <!-- Contact Info -->
                        <div class="space-y-3">
                            <a href="mailto:<?php echo SITE_EMAIL; ?>" class="flex items-center text-gray-300 hover:text-primary-400 transition-colors group">
                                <svg class="w-5 h-5 mr-3 text-primary-500 group-hover:text-primary-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                </svg>
                                <?php echo SITE_EMAIL; ?>
                            </a>
                            <div class="flex items-center text-gray-300">
                                <svg class="w-5 h-5 mr-3 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"></path>
                                </svg>
                                <a href="<?php echo SITE_URL; ?>" class="hover:text-primary-400 transition-colors"><?php echo str_replace(['https://', 'http://'], '', SITE_URL); ?></a>
                            </div>
                        </div>

                        <!-- Social Media Icons (prepared for future use) -->
                        <!--
                        <div class="flex space-x-4 mt-6">
                            <a href="#" class="w-10 h-10 bg-gray-700 hover:bg-primary-600 rounded-lg flex items-center justify-center transition-colors">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
                            </a>
                            <a href="#" class="w-10 h-10 bg-gray-700 hover:bg-primary-600 rounded-lg flex items-center justify-center transition-colors">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M23.953 4.57a10 10 0 01-2.825.775 4.958 4.958 0 002.163-2.723c-.951.555-2.005.959-3.127 1.184a4.92 4.92 0 00-8.384 4.482C7.69 8.095 4.067 6.13 1.64 3.162a4.822 4.822 0 00-.666 2.475c0 1.71.87 3.213 2.188 4.096a4.904 4.904 0 01-2.228-.616v.06a4.923 4.923 0 003.946 4.827 4.996 4.996 0 01-2.212.085 4.936 4.936 0 004.604 3.417 9.867 9.867 0 01-6.102 2.105c-.39 0-.779-.023-1.17-.067a13.995 13.995 0 007.557 2.209c9.053 0 13.998-7.496 13.998-13.985 0-.21 0-.42-.015-.63A9.935 9.935 0 0024 4.59z"/></svg>
                            </a>
                            <a href="#" class="w-10 h-10 bg-gray-700 hover:bg-primary-600 rounded-lg flex items-center justify-center transition-colors">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 0C5.374 0 0 5.373 0 12c0 5.302 3.438 9.8 8.207 11.387.599.111.793-.261.793-.577v-2.234c-3.338.726-4.033-1.416-4.033-1.416-.546-1.387-1.333-1.756-1.333-1.756-1.089-.745.083-.729.083-.729 1.205.084 1.839 1.237 1.839 1.237 1.07 1.834 2.807 1.304 3.492.997.107-.775.418-1.305.762-1.604-2.665-.305-5.467-1.334-5.467-5.931 0-1.311.469-2.381 1.236-3.221-.124-.303-.535-1.524.117-3.176 0 0 1.008-.322 3.301 1.23A11.509 11.509 0 0112 5.803c1.02.005 2.047.138 3.006.404 2.291-1.552 3.297-1.23 3.297-1.23.653 1.653.242 2.874.118 3.176.77.84 1.235 1.911 1.235 3.221 0 4.609-2.807 5.624-5.479 5.921.43.372.823 1.102.823 2.222v3.293c0 .319.192.694.801.576C20.566 21.797 24 17.3 24 12c0-6.627-5.373-12-12-12z"/></svg>
                            </a>
                        </div>
                        -->
                    </div>

                    <!-- Quick Links -->
                    <div>
                        <h4 class="text-white font-bold text-sm uppercase tracking-wider mb-4 flex items-center">
                            <span class="w-8 h-0.5 bg-primary-500 mr-2"></span>
                            <?php echo t('footer.quick_links'); ?>
                        </h4>
                        <ul class="space-y-3">
                            <li><a href="/" class="text-gray-400 hover:text-primary-400 transition-colors flex items-center group">
                                <span class="w-1.5 h-1.5 bg-primary-500 rounded-full mr-2 opacity-0 group-hover:opacity-100 transition-opacity"></span>
                                <?php echo t('nav.home'); ?>
                            </a></li>
                            <li><a href="/services" class="text-gray-400 hover:text-primary-400 transition-colors flex items-center group">
                                <span class="w-1.5 h-1.5 bg-primary-500 rounded-full mr-2 opacity-0 group-hover:opacity-100 transition-opacity"></span>
                                <?php echo t('nav.services'); ?>
                            </a></li>
                            <?php if (isLoggedIn()): ?>
                                <li><a href="/dashboard" class="text-gray-400 hover:text-primary-400 transition-colors flex items-center group">
                                    <span class="w-1.5 h-1.5 bg-primary-500 rounded-full mr-2 opacity-0 group-hover:opacity-100 transition-opacity"></span>
                                    <?php echo t('nav.dashboard'); ?>
                                </a></li>
                            <?php else: ?>
                                <li><a href="/login" class="text-gray-400 hover:text-primary-400 transition-colors flex items-center group">
                                    <span class="w-1.5 h-1.5 bg-primary-500 rounded-full mr-2 opacity-0 group-hover:opacity-100 transition-opacity"></span>
                                    <?php echo t('nav.login'); ?>
                                </a></li>
                                <li><a href="/register" class="text-gray-400 hover:text-primary-400 transition-colors flex items-center group">
                                    <span class="w-1.5 h-1.5 bg-primary-500 rounded-full mr-2 opacity-0 group-hover:opacity-100 transition-opacity"></span>
                                    <?php echo t('nav.register'); ?>
                                </a></li>
                            <?php endif; ?>
                        </ul>
                    </div>

                    <!-- Services -->
                    <div>
                        <h4 class="text-white font-bold text-sm uppercase tracking-wider mb-4 flex items-center">
                            <span class="w-8 h-0.5 bg-primary-500 mr-2"></span>
                            <?php echo t('footer.services'); ?>
                        </h4>
                        <ul class="space-y-3">
                            <li><a href="/services" class="text-gray-400 hover:text-primary-400 transition-colors flex items-center group">
                                <span class="w-1.5 h-1.5 bg-primary-500 rounded-full mr-2 opacity-0 group-hover:opacity-100 transition-opacity"></span>
                                <?php echo t('footer.service_web'); ?>
                            </a></li>
                            <li><a href="/services" class="text-gray-400 hover:text-primary-400 transition-colors flex items-center group">
                                <span class="w-1.5 h-1.5 bg-primary-500 rounded-full mr-2 opacity-0 group-hover:opacity-100 transition-opacity"></span>
                                <?php echo t('footer.service_minecraft'); ?>
                            </a></li>
                            <li><a href="/services" class="text-gray-400 hover:text-primary-400 transition-colors flex items-center group">
                                <span class="w-1.5 h-1.5 bg-primary-500 rounded-full mr-2 opacity-0 group-hover:opacity-100 transition-opacity"></span>
                                <?php echo t('footer.service_api'); ?>
                            </a></li>
                            <li><a href="/services" class="text-gray-400 hover:text-primary-400 transition-colors flex items-center group">
                                <span class="w-1.5 h-1.5 bg-primary-500 rounded-full mr-2 opacity-0 group-hover:opacity-100 transition-opacity"></span>
                                <?php echo t('footer.service_consulting'); ?>
                            </a></li>
                        </ul>
                    </div>

                    <!-- Legal -->
                    <div>
                        <h4 class="text-white font-bold text-sm uppercase tracking-wider mb-4 flex items-center">
                            <span class="w-8 h-0.5 bg-primary-500 mr-2"></span>
                            <?php echo t('footer.legal'); ?>
                        </h4>
                        <ul class="space-y-3">
                            <li><a href="/impressum" class="text-gray-400 hover:text-primary-400 transition-colors flex items-center group">
                                <span class="w-1.5 h-1.5 bg-primary-500 rounded-full mr-2 opacity-0 group-hover:opacity-100 transition-opacity"></span>
                                <?php echo t('footer.legal_imprint'); ?>
                            </a></li>
                            <li><a href="/datenschutz" class="text-gray-400 hover:text-primary-400 transition-colors flex items-center group">
                                <span class="w-1.5 h-1.5 bg-primary-500 rounded-full mr-2 opacity-0 group-hover:opacity-100 transition-opacity"></span>
                                <?php echo t('footer.legal_privacy'); ?>
                            </a></li>
                            <li><a href="/agb" class="text-gray-400 hover:text-primary-400 transition-colors flex items-center group">
                                <span class="w-1.5 h-1.5 bg-primary-500 rounded-full mr-2 opacity-0 group-hover:opacity-100 transition-opacity"></span>
                                <?php echo t('footer.legal_terms'); ?>
                            </a></li>
                            <li><a href="/widerruf" class="text-gray-400 hover:text-primary-400 transition-colors flex items-center group">
                                <span class="w-1.5 h-1.5 bg-primary-500 rounded-full mr-2 opacity-0 group-hover:opacity-100 transition-opacity"></span>
                                <?php echo t('footer.legal_withdrawal'); ?>
                            </a></li>
                            <li><a href="javascript:void(0)" onclick="CookieBanner.openSettings()" class="text-gray-400 hover:text-primary-400 transition-colors flex items-center group cursor-pointer">
                                <span class="w-1.5 h-1.5 bg-primary-500 rounded-full mr-2 opacity-0 group-hover:opacity-100 transition-opacity"></span>
                                <?php echo t('footer.legal_cookies'); ?>
                            </a></li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- Bottom Bar -->
            <div class="py-6 border-t border-gray-700/50">
                <div class="flex flex-col md:flex-row justify-between items-center space-y-4 md:space-y-0">
                    <div class="flex items-center space-x-2 text-gray-400 text-sm">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-11a1 1 0 10-2 0v2H7a1 1 0 100 2h2v2a1 1 0 102 0v-2h2a1 1 0 100-2h-2V7z" clip-rule="evenodd"/>
                        </svg>
                        <span><?php echo t('footer.copyright', ['year' => date('Y')]); ?></span>
                    </div>

                    <div class="flex items-center space-x-6 text-gray-400 text-sm">
                        <a href="/impressum" class="hover:text-primary-400 transition-colors"><?php echo t('footer.legal_imprint'); ?></a>
                        <span class="text-gray-600">•</span>
                        <a href="/datenschutz" class="hover:text-primary-400 transition-colors"><?php echo t('footer.legal_privacy'); ?></a>
                        <span class="text-gray-600">•</span>
                        <a href="/agb" class="hover:text-primary-400 transition-colors"><?php echo t('footer.legal_terms'); ?></a>
                    </div>

                    <div class="flex items-center space-x-2 text-gray-500 text-xs">
                        <span><?php echo t('footer.made_with'); ?></span>
                        <svg class="w-4 h-4 text-red-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M3.172 5.172a4 4 0 015.656 0L10 6.343l1.172-1.171a4 4 0 115.656 5.656L10 17.657l-6.828-6.829a4 4 0 010-5.656z" clip-rule="evenodd"/>
                        </svg>
                        <span><?php echo t('footer.in_location'); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Decorative bottom gradient -->
        <div class="h-1 bg-gradient-to-r from-primary-700 via-primary-500 to-primary-700"></div>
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
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle ?? 'System Status'); ?></title>
    <meta name="description" content="<?php echo htmlspecialchars($pageDescription ?? 'Aktueller System Status'); ?>">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: {
                            50: '#f0f9ff',
                            100: '#e0f2fe',
                            200: '#bae6fd',
                            300: '#7dd3fc',
                            400: '#38bdf8',
                            500: '#0ea5e9',
                            600: '#0284c7',
                            700: '#0369a1',
                            800: '#075985',
                            900: '#0c4a6e',
                        }
                    }
                }
            }
        }
    </script>

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="/assets/images/favicon.ico">

    <style>
        .status-operational { background-color: #22c55e; }
        .status-degraded { background-color: #eab308; }
        .status-partial_outage { background-color: #f97316; }
        .status-major_outage { background-color: #ef4444; }
        .status-maintenance { background-color: #3b82f6; }

        .status-dot-operational { background-color: #22c55e; }
        .status-dot-degraded { background-color: #eab308; }
        .status-dot-partial_outage { background-color: #f97316; }
        .status-dot-major_outage { background-color: #ef4444; }
        .status-dot-maintenance { background-color: #3b82f6; }

        .status-bg-operational { background-color: #dcfce7; color: #166534; }
        .status-bg-degraded { background-color: #fef9c3; color: #854d0e; }
        .status-bg-partial_outage { background-color: #ffedd5; color: #9a3412; }
        .status-bg-major_outage { background-color: #fee2e2; color: #991b1b; }
        .status-bg-maintenance { background-color: #dbeafe; color: #1e40af; }

        .uptime-bar {
            display: flex;
            gap: 2px;
            height: 34px;
        }

        .uptime-day {
            flex: 1;
            min-width: 3px;
            border-radius: 2px;
            cursor: pointer;
            transition: transform 0.1s;
        }

        .uptime-day:hover {
            transform: scaleY(1.1);
        }

        .pulse-dot {
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }
    </style>
</head>
<body class="bg-gray-50 min-h-screen">
    <!-- Header -->
    <header class="bg-white border-b border-gray-200">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
            <div class="flex items-center justify-between">
                <div class="flex items-center space-x-4">
                    <a href="<?php echo $settings['company_website'] ?? '/'; ?>" class="flex items-center">
                        <?php if (!empty($settings['company_logo'])): ?>
                            <img src="<?php echo htmlspecialchars($settings['company_logo']); ?>" alt="Logo" class="h-8 w-auto">
                        <?php endif; ?>
                        <span class="ml-3 text-xl font-bold text-gray-900"><?php echo htmlspecialchars($settings['company_name'] ?? 'Dohmeyer Systems'); ?></span>
                    </a>
                </div>
                <nav class="flex items-center space-x-6">
                    <a href="/status" class="text-gray-600 hover:text-gray-900 font-medium">Status</a>
                    </a>
                </nav>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main>
        <?php echo $content ?? ''; ?>
    </main>

    <!-- Footer -->
    <footer class="bg-white border-t border-gray-200 mt-16">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
            <div class="flex flex-col md:flex-row justify-between items-center">
                <div class="text-gray-500 text-sm">
                    &copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($settings['company_name'] ?? 'Dohmeyer Systems'); ?>. Alle Rechte vorbehalten.
                </div>
                <div class="flex items-center space-x-6 mt-4 md:mt-0">
                    <a href="<?php echo $settings['company_website'] ?? '/'; ?>" class="text-gray-500 hover:text-gray-700 text-sm">Hauptseite</a>
                    <a href="/impressum" class="text-gray-500 hover:text-gray-700 text-sm">Impressum</a>
                    <a href="/datenschutz" class="text-gray-500 hover:text-gray-700 text-sm">Datenschutz</a>
                </div>
            </div>
        </div>
    </footer>

    <script>
        // Tooltip for uptime bars
        document.querySelectorAll('.uptime-day').forEach(day => {
            day.addEventListener('mouseenter', function(e) {
                const tooltip = document.createElement('div');
                tooltip.className = 'absolute bg-gray-900 text-white text-xs px-2 py-1 rounded z-50';
                tooltip.style.transform = 'translateX(-50%)';
                tooltip.innerHTML = this.dataset.tooltip || '';
                tooltip.id = 'uptime-tooltip';

                const rect = this.getBoundingClientRect();
                tooltip.style.left = (rect.left + rect.width / 2) + 'px';
                tooltip.style.top = (rect.top - 30) + 'px';
                tooltip.style.position = 'fixed';

                document.body.appendChild(tooltip);
            });

            day.addEventListener('mouseleave', function() {
                const tooltip = document.getElementById('uptime-tooltip');
                if (tooltip) tooltip.remove();
            });
        });
    </script>
</body>
</html>
<?php
// Projekt-Slug aus URL extrahieren
$slug = $_GET['slug'] ?? null;

if (!$slug) {
    header('Location: /projekte');
    exit;
}

// Projekt laden
$db = getDB();
$project = $db->fetch("SELECT * FROM projects WHERE slug = ? AND is_public = 1", [$slug]);

if (!$project) {
    require_once __DIR__ . '/404.php';
    exit;
}

$pageTitle = htmlspecialchars($project['title']) . ' - Portfolio | Dohmeyer Systems';
$pageDescription = htmlspecialchars(mb_substr($project['description'], 0, 160));

// Technologien als Array
$technologies = $project['technologies'] ? array_map('trim', explode(',', $project['technologies'])) : [];

// Ähnliche Projekte laden
$similarProjects = $db->fetchAll(
    "SELECT * FROM projects
     WHERE is_public = 1 AND id != ? AND category = ?
     ORDER BY RAND()
     LIMIT 3",
    [$project['id'], $project['category']]
);

ob_start();
?>

<!-- Hero Section mit Projekt-Bild -->
<div class="relative bg-gray-900 text-white">
    <div class="absolute inset-0 overflow-hidden">
        <?php if ($project['featured_image']): ?>
            <img src="<?php echo htmlspecialchars($project['featured_image']); ?>"
                 alt="<?php echo htmlspecialchars($project['title']); ?>"
                 class="w-full h-full object-cover opacity-30">
        <?php endif; ?>
        <div class="absolute inset-0 bg-gradient-to-br from-primary-900/90 to-gray-900/90"></div>
    </div>

    <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-20">
        <!-- Breadcrumb -->
        <nav class="mb-8">
            <ol class="flex items-center space-x-2 text-sm">
                <li><a href="/" class="text-primary-200 hover:text-white transition">Home</a></li>
                <li><span class="text-primary-300">/</span></li>
                <li><a href="/projekte" class="text-primary-200 hover:text-white transition">Projekte</a></li>
                <li><span class="text-primary-300">/</span></li>
                <li class="text-white font-medium"><?php echo htmlspecialchars($project['title']); ?></li>
            </ol>
        </nav>

        <!-- Project Header -->
        <div class="mb-8">
            <div class="flex flex-wrap items-center gap-3 mb-4">
                <span class="px-4 py-1.5 bg-primary-500/30 backdrop-blur-sm border border-primary-400 text-primary-100 text-sm font-semibold rounded-full">
                    <?php echo htmlspecialchars($project['category']); ?>
                </span>
                <span class="px-4 py-1.5 <?php echo $project['status'] === 'live' ? 'bg-green-500/30 border-green-400 text-green-100' : 'bg-blue-500/30 border-blue-400 text-blue-100'; ?> backdrop-blur-sm border text-sm font-bold rounded-full">
                    <?php echo $project['status'] === 'live' ? '🟢 Live' : '✓ Abgeschlossen'; ?>
                </span>
            </div>

            <h1 class="text-4xl md:text-5xl lg:text-6xl font-bold mb-6">
                <?php echo htmlspecialchars($project['title']); ?>
            </h1>

            <p class="text-xl md:text-2xl text-gray-200 mb-8 max-w-4xl">
                <?php echo htmlspecialchars($project['description']); ?>
            </p>

            <!-- Meta Info -->
            <div class="flex flex-wrap items-center gap-6 text-primary-100">
                <?php if ($project['client']): ?>
                    <div class="flex items-center">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                        </svg>
                        <span><strong>Kunde:</strong> <?php echo htmlspecialchars($project['client']); ?></span>
                    </div>
                <?php endif; ?>

                <div class="flex items-center">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                    </svg>
                    <span><strong>Jahr:</strong> <?php echo $project['year']; ?></span>
                </div>

                <?php if ($project['duration']): ?>
                    <div class="flex items-center">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <span><strong>Dauer:</strong> <?php echo htmlspecialchars($project['duration']); ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="flex flex-wrap gap-4">
            <?php if ($project['project_url']): ?>
                <a href="<?php echo htmlspecialchars($project['project_url']); ?>" target="_blank" rel="noopener noreferrer"
                   class="inline-flex items-center px-6 py-3 bg-white text-primary-700 font-bold rounded-lg hover:bg-gray-100 transition shadow-lg hover:shadow-xl">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path>
                    </svg>
                    Projekt ansehen
                </a>
            <?php endif; ?>

            <?php if ($project['github_url']): ?>
                <a href="<?php echo htmlspecialchars($project['github_url']); ?>" target="_blank" rel="noopener noreferrer"
                   class="inline-flex items-center px-6 py-3 bg-gray-800 text-white font-bold rounded-lg hover:bg-gray-700 transition shadow-lg hover:shadow-xl">
                    <svg class="w-5 h-5 mr-2" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M12 0c-6.626 0-12 5.373-12 12 0 5.302 3.438 9.8 8.207 11.387.599.111.793-.261.793-.577v-2.234c-3.338.726-4.033-1.416-4.033-1.416-.546-1.387-1.333-1.756-1.333-1.756-1.089-.745.083-.729.083-.729 1.205.084 1.839 1.237 1.839 1.237 1.07 1.834 2.807 1.304 3.492.997.107-.775.418-1.305.762-1.604-2.665-.305-5.467-1.334-5.467-5.931 0-1.311.469-2.381 1.236-3.221-.124-.303-.535-1.524.117-3.176 0 0 1.008-.322 3.301 1.23.957-.266 1.983-.399 3.003-.404 1.02.005 2.047.138 3.006.404 2.291-1.552 3.297-1.23 3.297-1.23.653 1.653.242 2.874.118 3.176.77.84 1.235 1.911 1.235 3.221 0 4.609-2.807 5.624-5.479 5.921.43.372.823 1.102.823 2.222v3.293c0 .319.192.694.801.576 4.765-1.589 8.199-6.086 8.199-11.386 0-6.627-5.373-12-12-12z"/>
                    </svg>
                    GitHub
                </a>
            <?php endif; ?>

            <?php if ($project['demo_url']): ?>
                <a href="<?php echo htmlspecialchars($project['demo_url']); ?>" target="_blank" rel="noopener noreferrer"
                   class="inline-flex items-center px-6 py-3 bg-primary-600 text-white font-bold rounded-lg hover:bg-primary-700 transition shadow-lg hover:shadow-xl">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"></path>
                    </svg>
                    Live Demo
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Main Content -->
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16">
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-12">
        <!-- Main Column -->
        <div class="lg:col-span-2 space-y-12">
            <!-- Project Image -->
            <?php if ($project['featured_image']): ?>
                <div class="rounded-2xl overflow-hidden shadow-2xl">
                    <img src="<?php echo htmlspecialchars($project['featured_image']); ?>"
                         alt="<?php echo htmlspecialchars($project['title']); ?>"
                         class="w-full h-auto">
                </div>
            <?php endif; ?>

            <!-- Project Description -->
            <div class="prose prose-lg max-w-none">
                <h2 class="text-3xl font-bold text-gray-900 mb-6">Über dieses Projekt</h2>
                <div class="text-gray-700 leading-relaxed whitespace-pre-line">
                    <?php echo nl2br(htmlspecialchars($project['description'])); ?>
                </div>
            </div>
        </div>

        <!-- Sidebar -->
        <div class="space-y-8">
            <!-- Technologies -->
            <?php if (!empty($technologies)): ?>
                <div class="bg-white rounded-xl shadow-lg p-6">
                    <h3 class="text-xl font-bold text-gray-900 mb-4 flex items-center">
                        <svg class="w-6 h-6 mr-2 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"></path>
                        </svg>
                        Technologien
                    </h3>
                    <div class="flex flex-wrap gap-2">
                        <?php foreach ($technologies as $tech): ?>
                            <span class="px-3 py-1.5 bg-gradient-to-r from-primary-50 to-primary-100 text-primary-700 text-sm font-semibold rounded-lg border border-primary-200">
                                <?php echo htmlspecialchars($tech); ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Project Info -->
            <div class="bg-white rounded-xl shadow-lg p-6">
                <h3 class="text-xl font-bold text-gray-900 mb-4">Projekt-Details</h3>
                <div class="space-y-4">
                    <div class="flex items-start">
                        <svg class="w-5 h-5 text-primary-600 mr-3 mt-1 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path>
                        </svg>
                        <div>
                            <div class="text-sm font-medium text-gray-500"><?php echo t('projekt_detail.detail_category'); ?></div>
                            <div class="text-gray-900 font-semibold"><?php echo htmlspecialchars($project['category']); ?></div>
                        </div>
                    </div>

                    <div class="flex items-start">
                        <svg class="w-5 h-5 text-primary-600 mr-3 mt-1 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <div>
                            <div class="text-sm font-medium text-gray-500"><?php echo t('projekt_detail.detail_status'); ?></div>
                            <div class="text-gray-900 font-semibold">
                                <?php
                                echo match($project['status']) {
                                    'live' => t('projekt_detail.status_live_full'),
                                    'completed' => t('projekt_detail.status_completed_full'),
                                    'in_progress' => t('projekt_detail.status_in_progress'),
                                    'archived' => t('projekt_detail.status_archived'),
                                    default => htmlspecialchars($project['status'])
                                };
                                ?>
                            </div>
                        </div>
                    </div>

                    <?php if ($project['client']): ?>
                        <div class="flex items-start">
                            <svg class="w-5 h-5 text-primary-600 mr-3 mt-1 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                            </svg>
                            <div>
                                <div class="text-sm font-medium text-gray-500"><?php echo t('projekt_detail.detail_client'); ?></div>
                                <div class="text-gray-900 font-semibold"><?php echo htmlspecialchars($project['client']); ?></div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="flex items-start">
                        <svg class="w-5 h-5 text-primary-600 mr-3 mt-1 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                        </svg>
                        <div>
                            <div class="text-sm font-medium text-gray-500"><?php echo t('projekt_detail.detail_completed'); ?></div>
                            <div class="text-gray-900 font-semibold"><?php echo $project['year']; ?></div>
                        </div>
                    </div>

                    <?php if ($project['duration']): ?>
                        <div class="flex items-start">
                            <svg class="w-5 h-5 text-primary-600 mr-3 mt-1 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            <div>
                                <div class="text-sm font-medium text-gray-500">Projektdauer</div>
                                <div class="text-gray-900 font-semibold"><?php echo htmlspecialchars($project['duration']); ?></div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- CTA Box -->
            <div class="bg-gradient-to-br from-primary-600 to-primary-700 rounded-xl shadow-lg p-6 text-white">
                <h3 class="text-xl font-bold mb-3">Interessiert?</h3>
                <p class="text-primary-100 mb-4">
                    Lassen Sie uns über Ihr Projekt sprechen!
                </p>
                <a href="mailto:<?php echo SITE_EMAIL; ?>" class="block w-full text-center px-4 py-3 bg-white text-primary-700 font-bold rounded-lg hover:bg-gray-100 transition shadow-md">
                    Jetzt Kontakt aufnehmen
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Similar Projects -->
<?php if (!empty($similarProjects)): ?>
    <div class="bg-gray-50 py-16">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <h2 class="text-3xl font-bold text-gray-900 mb-8">Ähnliche Projekte</h2>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <?php foreach ($similarProjects as $similar): ?>
                    <article class="bg-white rounded-lg shadow-md hover:shadow-xl transition-shadow overflow-hidden">
                        <div class="relative h-48 bg-gradient-to-br from-gray-200 to-gray-300">
                            <?php if ($similar['featured_image']): ?>
                                <img src="<?php echo htmlspecialchars($similar['featured_image']); ?>"
                                     alt="<?php echo htmlspecialchars($similar['title']); ?>"
                                     class="w-full h-full object-cover"
                                     onerror="this.style.display='none'">
                            <?php endif; ?>
                        </div>
                        <div class="p-6">
                            <h3 class="text-lg font-bold text-gray-900 mb-2">
                                <?php echo htmlspecialchars($similar['title']); ?>
                            </h3>
                            <p class="text-gray-600 text-sm mb-4 line-clamp-2">
                                <?php echo htmlspecialchars(mb_substr($similar['description'], 0, 100)); ?>...
                            </p>
                            <a href="/projekt/<?php echo $similar['slug']; ?>"
                               class="inline-flex items-center text-primary-600 hover:text-primary-700 font-semibold">
                                Mehr erfahren
                                <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                </svg>
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <div class="text-center mt-12">
                <a href="/projekte" class="inline-block px-8 py-3 bg-primary-600 text-white font-bold rounded-lg hover:bg-primary-700 transition shadow-md hover:shadow-lg">
                    Alle Projekte ansehen
                </a>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';
?>
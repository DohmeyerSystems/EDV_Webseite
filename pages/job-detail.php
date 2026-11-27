<?php
$db = getDB();

// Get slug from URL
$slug = $params['slug'] ?? '';

if (empty($slug)) {
    header('Location: /jobs');
    exit;
}

// Get job by slug
$job = $db->fetch("
    SELECT * FROM jobs
    WHERE slug = ?
    AND is_active = 1
    AND (published_at IS NULL OR published_at <= NOW())
    AND (expires_at IS NULL OR expires_at > NOW())
", [$slug]);

if (!$job) {
    http_response_code(404);
    $pageTitle = 'Stelle nicht gefunden - Dohmeyer Systems';
    ob_start();
    ?>
    <div class="max-w-4xl mx-auto px-4 py-20 text-center">
        <div class="w-24 h-24 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-6">
            <svg class="w-12 h-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
            </svg>
        </div>
        <h1 class="text-3xl font-bold text-gray-900 mb-4">Stelle nicht gefunden</h1>
        <p class="text-gray-600 mb-8">Diese Stelle existiert nicht mehr oder wurde deaktiviert.</p>
        <a href="/jobs" class="inline-flex items-center bg-primary-600 text-white px-6 py-3 rounded-xl font-bold hover:bg-primary-700 transition-colors">
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
            </svg>
            Zurück zu allen Stellen
        </a>
    </div>
    <?php
    $content = ob_get_clean();
    include 'templates/layout.php';
    exit;
}

// Increment view count
$db->execute("UPDATE jobs SET views_count = views_count + 1 WHERE id = ?", [$job['id']]);

// Employment type labels
$employmentLabels = [
    'full_time' => 'Vollzeit',
    'part_time' => 'Teilzeit',
    'freelance' => 'Freelance',
    'internship' => 'Praktikum',
    'mini_job' => 'Minijob'
];

$pageTitle = htmlspecialchars($job['title']) . ' - Karriere - Dohmeyer Systems';
$pageDescription = htmlspecialchars(mb_substr(strip_tags($job['description']), 0, 160));

ob_start();
?>

<!-- Hero Section -->
<section class="hero-gradient text-white py-16 md:py-20 relative overflow-hidden">
    <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-primary-500 via-primary-600 to-primary-700"></div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <div class="mb-6">
            <a href="/jobs" class="inline-flex items-center text-primary-200 hover:text-white transition-colors">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                </svg>
                Alle Stellen
            </a>
        </div>

        <?php if ($job['is_featured']): ?>
            <div class="mb-4">
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-yellow-400 text-yellow-900">
                    <svg class="w-3 h-3 mr-1" fill="currentColor" viewBox="0 0 20 20">
                        <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"></path>
                    </svg>
                    Featured Position
                </span>
            </div>
        <?php endif; ?>

        <h1 class="text-3xl md:text-4xl lg:text-5xl font-bold mb-6">
            <?php echo htmlspecialchars($job['title']); ?>
        </h1>

        <div class="flex flex-wrap gap-4">
            <?php if (!empty($job['department'])): ?>
                <div class="flex items-center bg-white/10 px-4 py-2 rounded-lg">
                    <svg class="w-5 h-5 mr-2 text-blue-300" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h8a2 2 0 012 2v12a1 1 0 110 2h-3a1 1 0 01-1-1v-2a1 1 0 00-1-1H9a1 1 0 00-1 1v2a1 1 0 01-1 1H4a1 1 0 110-2V4zm3 1h2v2H7V5zm2 4H7v2h2V9zm2-4h2v2h-2V5zm2 4h-2v2h2V9z" clip-rule="evenodd"></path>
                    </svg>
                    <span><?php echo htmlspecialchars($job['department']); ?></span>
                </div>
            <?php endif; ?>

            <div class="flex items-center bg-white/10 px-4 py-2 rounded-lg">
                <svg class="w-5 h-5 mr-2 text-green-300" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd"></path>
                </svg>
                <span><?php echo htmlspecialchars($job['location']); ?></span>
            </div>

            <div class="flex items-center bg-white/10 px-4 py-2 rounded-lg">
                <svg class="w-5 h-5 mr-2 text-purple-300" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z" clip-rule="evenodd"></path>
                </svg>
                <span><?php echo $employmentLabels[$job['employment_type']] ?? $job['employment_type']; ?></span>
            </div>

            <?php if (!empty($job['salary_min']) || !empty($job['salary_max'])): ?>
                <div class="flex items-center bg-white/10 px-4 py-2 rounded-lg">
                    <svg class="w-5 h-5 mr-2 text-yellow-300" fill="currentColor" viewBox="0 0 20 20">
                        <path d="M8.433 7.418c.155-.103.346-.196.567-.267v1.698a2.305 2.305 0 01-.567-.267C8.07 8.34 8 8.114 8 8c0-.114.07-.34.433-.582zM11 12.849v-1.698c.22.071.412.164.567.267.364.243.433.468.433.582 0 .114-.07.34-.433.582a2.305 2.305 0 01-.567.267z"></path>
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-13a1 1 0 10-2 0v.092a4.535 4.535 0 00-1.676.662C6.602 6.234 6 7.009 6 8c0 .99.602 1.765 1.324 2.246.48.32 1.054.545 1.676.662v1.941c-.391-.127-.68-.317-.843-.504a1 1 0 10-1.51 1.31c.562.649 1.413 1.076 2.353 1.253V15a1 1 0 102 0v-.092a4.535 4.535 0 001.676-.662C13.398 13.766 14 12.991 14 12c0-.99-.602-1.765-1.324-2.246A4.535 4.535 0 0011 9.092V7.151c.391.127.68.317.843.504a1 1 0 101.511-1.31c-.563-.649-1.413-1.076-2.354-1.253V5z" clip-rule="evenodd"></path>
                    </svg>
                    <span>
                        <?php
                        $salaryText = '';
                        if (!empty($job['salary_min']) && !empty($job['salary_max'])) {
                            $salaryText = number_format($job['salary_min'], 0, ',', '.') . ' - ' . number_format($job['salary_max'], 0, ',', '.') . '€';
                        } elseif (!empty($job['salary_min'])) {
                            $salaryText = 'ab ' . number_format($job['salary_min'], 0, ',', '.') . '€';
                        } elseif (!empty($job['salary_max'])) {
                            $salaryText = 'bis ' . number_format($job['salary_max'], 0, ',', '.') . '€';
                        }
                        $salaryTypeLabels = ['hourly' => '/Std.', 'monthly' => '/Monat', 'yearly' => '/Jahr', 'project' => ' (Projekt)'];
                        echo $salaryText . ($salaryTypeLabels[$job['salary_type']] ?? '');
                        ?>
                    </span>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="absolute bottom-0 left-0 right-0">
        <svg class="w-full h-12 md:h-16" viewBox="0 0 1440 120" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none">
            <path d="M0,64L48,69.3C96,75,192,85,288,80C384,75,480,53,576,48C672,43,768,53,864,58.7C960,64,1056,64,1152,58.7C1248,53,1344,43,1392,37.3L1440,32L1440,120L1392,120C1344,120,1248,120,1152,120C1056,120,960,120,864,120C768,120,672,120,576,120C480,120,384,120,288,120C192,120,96,120,48,120L0,120Z" fill="white" fill-opacity="1"></path>
        </svg>
    </div>
</section>

<!-- Job Details -->
<section class="py-12 md:py-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Main Content -->
            <div class="lg:col-span-2 space-y-8">
                <!-- Description -->
                <div class="bg-white rounded-2xl shadow-lg p-6 md:p-8 border-2 border-gray-100">
                    <h2 class="text-xl font-bold text-gray-900 mb-4 flex items-center">
                        <svg class="w-6 h-6 mr-2 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                        Stellenbeschreibung
                    </h2>
                    <div class="prose prose-lg max-w-none text-gray-600">
                        <?php echo nl2br(htmlspecialchars($job['description'])); ?>
                    </div>
                </div>

                <!-- Requirements -->
                <?php if (!empty($job['requirements'])): ?>
                <div class="bg-white rounded-2xl shadow-lg p-6 md:p-8 border-2 border-gray-100">
                    <h2 class="text-xl font-bold text-gray-900 mb-4 flex items-center">
                        <svg class="w-6 h-6 mr-2 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        Anforderungen
                    </h2>
                    <div class="prose prose-lg max-w-none text-gray-600">
                        <?php echo nl2br(htmlspecialchars($job['requirements'])); ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Benefits -->
                <?php if (!empty($job['benefits'])): ?>
                <div class="bg-white rounded-2xl shadow-lg p-6 md:p-8 border-2 border-gray-100">
                    <h2 class="text-xl font-bold text-gray-900 mb-4 flex items-center">
                        <svg class="w-6 h-6 mr-2 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"></path>
                        </svg>
                        Was wir bieten
                    </h2>
                    <div class="prose prose-lg max-w-none text-gray-600">
                        <?php echo nl2br(htmlspecialchars($job['benefits'])); ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Sidebar -->
            <div class="space-y-6">
                <!-- Apply Card -->
                <div class="bg-gradient-to-br from-primary-600 to-primary-800 rounded-2xl shadow-xl p-6 text-white sticky top-6">
                    <h3 class="text-xl font-bold mb-4">Interesse geweckt?</h3>
                    <p class="text-primary-100 mb-6">
                        Bewerben Sie sich jetzt auf diese Stelle und werden Sie Teil unseres Teams!
                    </p>

                    <?php if (!empty($job['application_url'])): ?>
                        <a href="<?php echo htmlspecialchars($job['application_url']); ?>" target="_blank"
                           class="block w-full bg-white text-primary-700 text-center px-6 py-4 rounded-xl font-bold text-lg hover:bg-gray-100 transition-colors mb-3">
                            Jetzt bewerben
                        </a>
                    <?php elseif (!empty($job['application_email'])): ?>
                        <a href="mailto:<?php echo htmlspecialchars($job['application_email']); ?>?subject=Bewerbung: <?php echo rawurlencode($job['title']); ?>"
                           class="block w-full bg-white text-primary-700 text-center px-6 py-4 rounded-xl font-bold text-lg hover:bg-gray-100 transition-colors mb-3">
                            Per E-Mail bewerben
                        </a>
                    <?php else: ?>
                        <a href="mailto:<?php echo SITE_EMAIL; ?>?subject=Bewerbung: <?php echo rawurlencode($job['title']); ?>"
                           class="block w-full bg-white text-primary-700 text-center px-6 py-4 rounded-xl font-bold text-lg hover:bg-gray-100 transition-colors mb-3">
                            Jetzt bewerben
                        </a>
                    <?php endif; ?>

                    <p class="text-xs text-primary-200 text-center">
                        Wir melden uns innerhalb von 3 Werktagen
                    </p>
                </div>

                <!-- Job Info Card -->
                <div class="bg-white rounded-2xl shadow-lg p-6 border-2 border-gray-100">
                    <h3 class="text-lg font-bold text-gray-900 mb-4">Job Details</h3>
                    <ul class="space-y-4">
                        <?php if (!empty($job['department'])): ?>
                        <li class="flex items-start">
                            <svg class="w-5 h-5 text-gray-400 mr-3 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h8a2 2 0 012 2v12a1 1 0 110 2h-3a1 1 0 01-1-1v-2a1 1 0 00-1-1H9a1 1 0 00-1 1v2a1 1 0 01-1 1H4a1 1 0 110-2V4zm3 1h2v2H7V5zm2 4H7v2h2V9zm2-4h2v2h-2V5zm2 4h-2v2h2V9z" clip-rule="evenodd"></path>
                            </svg>
                            <div>
                                <div class="text-sm text-gray-500">Abteilung</div>
                                <div class="font-medium text-gray-900"><?php echo htmlspecialchars($job['department']); ?></div>
                            </div>
                        </li>
                        <?php endif; ?>

                        <li class="flex items-start">
                            <svg class="w-5 h-5 text-gray-400 mr-3 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd"></path>
                            </svg>
                            <div>
                                <div class="text-sm text-gray-500">Standort</div>
                                <div class="font-medium text-gray-900"><?php echo htmlspecialchars($job['location']); ?></div>
                            </div>
                        </li>

                        <li class="flex items-start">
                            <svg class="w-5 h-5 text-gray-400 mr-3 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z" clip-rule="evenodd"></path>
                            </svg>
                            <div>
                                <div class="text-sm text-gray-500">Beschäftigungsart</div>
                                <div class="font-medium text-gray-900"><?php echo $employmentLabels[$job['employment_type']] ?? $job['employment_type']; ?></div>
                            </div>
                        </li>

                        <?php if (!empty($job['published_at'])): ?>
                        <li class="flex items-start">
                            <svg class="w-5 h-5 text-gray-400 mr-3 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M6 2a1 1 0 00-1 1v1H4a2 2 0 00-2 2v10a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-1V3a1 1 0 10-2 0v1H7V3a1 1 0 00-1-1zm0 5a1 1 0 000 2h8a1 1 0 100-2H6z" clip-rule="evenodd"></path>
                            </svg>
                            <div>
                                <div class="text-sm text-gray-500">Veröffentlicht</div>
                                <div class="font-medium text-gray-900"><?php echo date('d.m.Y', strtotime($job['published_at'])); ?></div>
                            </div>
                        </li>
                        <?php endif; ?>

                        <?php if (!empty($job['expires_at'])): ?>
                        <li class="flex items-start">
                            <svg class="w-5 h-5 text-gray-400 mr-3 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z" clip-rule="evenodd"></path>
                            </svg>
                            <div>
                                <div class="text-sm text-gray-500">Bewerbungsfrist</div>
                                <div class="font-medium text-gray-900"><?php echo date('d.m.Y', strtotime($job['expires_at'])); ?></div>
                            </div>
                        </li>
                        <?php endif; ?>
                    </ul>
                </div>

                <!-- Share Card -->
                <div class="bg-white rounded-2xl shadow-lg p-6 border-2 border-gray-100">
                    <h3 class="text-lg font-bold text-gray-900 mb-4">Teilen</h3>
                    <div class="flex gap-3">
                        <button onclick="shareJob('linkedin')" class="flex-1 bg-[#0077b5] text-white px-4 py-2 rounded-lg hover:bg-[#006396] transition-colors text-sm font-medium">
                            LinkedIn
                        </button>
                        <button onclick="shareJob('twitter')" class="flex-1 bg-[#1da1f2] text-white px-4 py-2 rounded-lg hover:bg-[#1a91da] transition-colors text-sm font-medium">
                            Twitter
                        </button>
                        <button onclick="copyJobLink()" class="flex-1 bg-gray-600 text-white px-4 py-2 rounded-lg hover:bg-gray-700 transition-colors text-sm font-medium">
                            Link
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
function shareJob(platform) {
    const url = encodeURIComponent(window.location.href);
    const title = encodeURIComponent('<?php echo addslashes($job['title']); ?> - Dohmeyer Systems');

    let shareUrl = '';
    if (platform === 'linkedin') {
        shareUrl = `https://www.linkedin.com/sharing/share-offsite/?url=${url}`;
    } else if (platform === 'twitter') {
        shareUrl = `https://twitter.com/intent/tweet?url=${url}&text=${title}`;
    }

    if (shareUrl) {
        window.open(shareUrl, '_blank', 'width=600,height=400');
    }
}

function copyJobLink() {
    navigator.clipboard.writeText(window.location.href).then(() => {
        alert('Link wurde kopiert!');
    });
}
</script>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>
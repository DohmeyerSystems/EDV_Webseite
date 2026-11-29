<?php
$pageTitle = t('projects.page_title');
$pageDescription = t('projects.page_description');

// Filter
$category = $_GET['kategorie'] ?? 'alle';
$db = getDB();

// Kategorien für Filter laden
$categories = $db->fetchAll("SELECT DISTINCT category FROM projects WHERE is_public = 1 ORDER BY category");

// Projekte laden
if ($category === 'alle') {
    $projects = $db->fetchAll("SELECT * FROM projects WHERE is_public = 1 ORDER BY sort_order ASC, created_at DESC");
} else {
    $projects = $db->fetchAll("SELECT * FROM projects WHERE is_public = 1 AND category = ? ORDER BY sort_order ASC, created_at DESC", [$category]);
}

ob_start();
?>

<!-- Hero Section -->
<section class="hero-gradient text-white py-20 md:py-28 relative overflow-hidden">
    <!-- Decorative top gradient line -->
    <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-primary-500 via-primary-600 to-primary-700"></div>

    <canvas id="pjCanvas" style="position:absolute;inset:0;width:100%;height:100%;z-index:1;pointer-events:none;"></canvas>

    <div class="pj-blob" style="width:480px;height:480px;top:-15%;right:-8%;background:radial-gradient(circle,rgba(255,255,255,.08),transparent 70%);animation-delay:0s;"></div>
    <div class="pj-blob" style="width:480px;height:480px;bottom:-15%;left:-8%;background:radial-gradient(circle,rgba(255,255,255,.06),transparent 70%);animation-delay:-6s;"></div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative" style="z-index:2;">
        <div class="text-center">
            <!-- Badge -->
            <div class="inline-flex items-center px-4 py-2 bg-white/10 backdrop-blur-sm rounded-full text-sm font-semibold mb-6 border border-white/20 shadow-lg">
                <svg class="w-4 h-4 mr-2 text-yellow-300" fill="currentColor" viewBox="0 0 20 20">
                    <path d="M3 4a1 1 0 011-1h12a1 1 0 011 1v2a1 1 0 01-1 1H4a1 1 0 01-1-1V4zM3 10a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H4a1 1 0 01-1-1v-6zM14 9a1 1 0 00-1 1v6a1 1 0 001 1h2a1 1 0 001-1v-6a1 1 0 00-1-1h-2z"></path>
                </svg>
                <?php echo t('projects.hero_badge'); ?>
            </div>

            <h1 class="text-4xl md:text-5xl lg:text-6xl font-bold mb-6 leading-tight">
                <?php echo t('projects.hero_title_1'); ?>
                <span class="block mt-2 bg-gradient-to-r from-yellow-300 via-yellow-200 to-yellow-300 bg-clip-text text-transparent">
                    <?php echo t('projects.hero_title_2'); ?>
                </span>
            </h1>

            <div class="flex items-center justify-center gap-2 text-xl md:text-2xl font-semibold text-primary-200 mb-6" style="min-height:2.25rem;">
                <span>Wir bauen</span>
                <span id="pj-tw" class="text-white font-bold"></span><span id="pj-cursor"></span>
            </div>

            <p class="text-lg md:text-xl lg:text-2xl mb-8 text-gray-200 max-w-4xl mx-auto leading-relaxed">
                <?php echo t('projects.hero_subtitle_1'); ?> <span class="font-semibold text-white"><?php echo t('projects.hero_subtitle_2'); ?></span>.
                <?php echo t('projects.hero_subtitle_3'); ?> <span class="text-yellow-300"><?php echo t('projects.hero_subtitle_4'); ?></span>.
            </p>

            <div class="flex flex-wrap justify-center gap-8 pt-6 border-t border-white/20">
                <div class="flex items-center text-gray-200">
                    <svg class="w-5 h-5 text-green-400 mr-2" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                    </svg>
                    <span class="font-semibold"><?php echo t('projects.hero_projects_count', ['count' => count($projects)]); ?></span>
                </div>
                <div class="flex items-center text-gray-200">
                    <svg class="w-5 h-5 text-blue-400 mr-2" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                    </svg>
                    <span class="font-semibold"><?php echo t('projects.hero_satisfied_clients'); ?></span>
                </div>
            </div>
        </div>
    </div>

    <div class="pj-scroll-indicator">
        <span></span><span></span><span></span>
    </div>

    <!-- Decorative bottom wave -->
    <div class="absolute bottom-0 left-0 right-0">
        <svg class="w-full h-12 md:h-16" viewBox="0 0 1440 120" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none">
            <path d="M0,64L48,69.3C96,75,192,85,288,80C384,75,480,53,576,48C672,43,768,53,864,58.7C960,64,1056,64,1152,58.7C1248,53,1344,43,1392,37.3L1440,32L1440,120L1392,120C1344,120,1248,120,1152,120C1056,120,960,120,864,120C768,120,672,120,576,120C480,120,384,120,288,120C192,120,96,120,48,120L0,120Z" fill="white" fill-opacity="1"></path>
        </svg>
    </div>
</section>

<!-- Filter & Grid Section -->
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16">
    <!-- Filter -->
    <div class="mb-12">
        <div class="flex flex-wrap justify-center gap-3">
            <a href="/projekte?kategorie=alle"
               class="px-6 py-3 rounded-lg font-semibold transition-all duration-200 <?php echo $category === 'alle' ? 'bg-primary-600 text-white shadow-lg' : 'bg-white text-gray-700 hover:bg-gray-50 shadow'; ?>">
                <?php echo t('projects.all_projects'); ?>
            </a>
            <?php foreach ($categories as $cat): ?>
                <a href="/projekte?kategorie=<?php echo urlencode($cat['category']); ?>"
                   class="px-6 py-3 rounded-lg font-semibold transition-all duration-200 <?php echo $category === $cat['category'] ? 'bg-primary-600 text-white shadow-lg' : 'bg-white text-gray-700 hover:bg-gray-50 shadow'; ?>">
                    <?php echo htmlspecialchars($cat['category']); ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Projects Grid -->
    <?php if (!empty($projects)): ?>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
            <?php foreach ($projects as $pi => $project): ?>
                <article class="group bg-white rounded-xl shadow-lg hover:shadow-2xl transition-all duration-300 overflow-hidden transform hover:-translate-y-2 pj-shine" data-reveal data-reveal-delay="<?= ($pi % 3) * 0.1 ?>">
                    <!-- Project Image -->
                    <div class="relative h-64 overflow-hidden bg-gradient-to-br from-gray-200 to-gray-300">
                        <?php if ($project['featured_image']): ?>
                            <img src="<?php echo htmlspecialchars($project['featured_image']); ?>"
                                 alt="<?php echo htmlspecialchars($project['title']); ?>"
                                 class="w-full h-full object-cover transform group-hover:scale-110 transition-transform duration-500"
                                 onerror="this.parentElement.innerHTML='<div class=\'flex items-center justify-center h-full bg-gradient-to-br from-primary-100 to-primary-200\'><svg class=\'w-20 h-20 text-primary-400\' fill=\'none\' stroke=\'currentColor\' viewBox=\'0 0 24 24\'><path stroke-linecap=\'round\' stroke-linejoin=\'round\' stroke-width=\'2\' d=\'M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z\'></path></svg></div>'">
                        <?php else: ?>
                            <div class="flex items-center justify-center h-full bg-gradient-to-br from-primary-100 to-primary-200">
                                <svg class="w-20 h-20 text-primary-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                </svg>
                            </div>
                        <?php endif; ?>

                        <!-- Category Badge -->
                        <div class="absolute top-4 left-4">
                            <span class="px-3 py-1 bg-white/90 backdrop-blur-sm text-primary-700 text-sm font-semibold rounded-full shadow-md">
                                <?php echo htmlspecialchars($project['category']); ?>
                            </span>
                        </div>

                        <!-- Status Badge -->
                        <div class="absolute top-4 right-4">
                            <span class="px-3 py-1 <?php echo $project['status'] === 'live' ? 'bg-green-500' : 'bg-blue-500'; ?> text-white text-xs font-bold rounded-full shadow-md">
                                <?php echo $project['status'] === 'live' ? t('projects.status_live') : t('projects.status_done'); ?>
                            </span>
                        </div>
                    </div>

                    <!-- Project Content -->
                    <div class="p-6">
                        <h3 class="text-xl font-bold text-gray-900 mb-2 group-hover:text-primary-600 transition-colors">
                            <a href="/projekt/<?php echo $project['slug']; ?>" class="hover:underline">
                                <?php echo htmlspecialchars($project['title']); ?>
                            </a>
                        </h3>

                        <?php if ($project['client']): ?>
                            <p class="text-sm text-gray-500 mb-3">
                                <svg class="w-4 h-4 inline mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                </svg>
                                <?php echo htmlspecialchars($project['client']); ?>
                            </p>
                        <?php endif; ?>

                        <p class="text-gray-600 mb-4 line-clamp-3">
                            <?php echo htmlspecialchars(mb_substr($project['description'], 0, 150)); ?><?php echo mb_strlen($project['description']) > 150 ? '...' : ''; ?>
                        </p>

                        <!-- Technologies -->
                        <?php if ($project['technologies']): ?>
                            <div class="flex flex-wrap gap-2 mb-4">
                                <?php
                                $techs = array_slice(explode(',', $project['technologies']), 0, 3);
                                foreach ($techs as $tech):
                                ?>
                                    <span class="px-2 py-1 bg-gray-100 text-gray-700 text-xs rounded-md">
                                        <?php echo htmlspecialchars(trim($tech)); ?>
                                    </span>
                                <?php endforeach; ?>
                                <?php if (count(explode(',', $project['technologies'])) > 3): ?>
                                    <span class="px-2 py-1 bg-gray-100 text-gray-500 text-xs rounded-md">
                                        +<?php echo count(explode(',', $project['technologies'])) - 3; ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Meta Info -->
                        <div class="flex items-center justify-between text-sm text-gray-500 mb-4 pb-4 border-b border-gray-200">
                            <span class="flex items-center">
                                <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                </svg>
                                <?php echo $project['year']; ?>
                            </span>
                            <?php if ($project['duration']): ?>
                                <span class="flex items-center">
                                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                    <?php echo htmlspecialchars($project['duration']); ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <!-- CTA Button -->
                        <a href="/projekt/<?php echo $project['slug']; ?>"
                           class="block w-full text-center px-4 py-3 bg-primary-600 hover:bg-primary-700 text-white font-semibold rounded-lg transition-all duration-200 transform group-hover:scale-105 shadow-md hover:shadow-lg">
                            <?php echo t('projects.view_project'); ?>
                            <svg class="w-4 h-4 inline ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                            </svg>
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <!-- Empty State -->
        <div class="text-center py-20">
            <div class="inline-block p-8 bg-gray-100 rounded-full mb-6">
                <svg class="w-20 h-20 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                </svg>
            </div>
            <h3 class="text-2xl font-bold text-gray-900 mb-2"><?php echo t('projects.no_projects_title'); ?></h3>
            <p class="text-gray-600 mb-6">
                <?php echo t('projects.no_projects_text'); ?>
            </p>
            <a href="/projekte?kategorie=alle" class="inline-block px-6 py-3 bg-primary-600 text-white font-semibold rounded-lg hover:bg-primary-700 transition">
                <?php echo t('projects.show_all_projects'); ?>
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- Counter Strip -->
<section class="py-16 bg-gradient-to-r from-primary-700 via-primary-800 to-primary-900 text-white">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-8 text-center">
            <div data-reveal>
                <div class="text-5xl font-extrabold mb-1">
                    <span class="pj-counter" data-target="50" data-suffix="+">50+</span>
                </div>
                <div class="text-primary-200 font-medium">Projekte</div>
            </div>
            <div data-reveal data-reveal-delay="0.1">
                <div class="text-5xl font-extrabold mb-1">
                    <span class="pj-counter" data-target="30" data-suffix="+">30+</span>
                </div>
                <div class="text-primary-200 font-medium">Kunden</div>
            </div>
            <div data-reveal data-reveal-delay="0.2">
                <div class="text-5xl font-extrabold mb-1">
                    <span class="pj-counter" data-target="5" data-suffix="+">5+</span>
                </div>
                <div class="text-primary-200 font-medium">Jahre Erfahrung</div>
            </div>
            <div data-reveal data-reveal-delay="0.3">
                <div class="text-5xl font-extrabold mb-1">
                    <span class="pj-counter" data-target="100" data-suffix="%">100%</span>
                </div>
                <div class="text-primary-200 font-medium">Zufriedenheit</div>
            </div>
        </div>
    </div>
</section>

<!-- CTA Section -->
<section class="relative py-24 bg-gradient-to-br from-gray-900 via-primary-900 to-gray-900 text-white overflow-hidden">
    <!-- Decorative top gradient line -->
    <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-primary-500 via-primary-400 to-primary-500"></div>

    <div class="pj-blob" style="width:380px;height:380px;top:10%;left:20%;background:radial-gradient(circle,rgba(255,255,255,.07),transparent 70%);animation-delay:-3s;"></div>
    <div class="pj-blob" style="width:380px;height:380px;bottom:10%;right:20%;background:radial-gradient(circle,rgba(147,197,253,.1),transparent 70%);animation-delay:-8s;"></div>

    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center relative z-10">
        <!-- Badge -->
        <div class="inline-flex items-center px-4 py-2 bg-white/10 backdrop-blur-sm rounded-full text-sm font-semibold mb-6 border border-white/20" data-reveal>
            <svg class="w-4 h-4 mr-2 text-yellow-300" fill="currentColor" viewBox="0 0 20 20">
                <path d="M2.003 5.884L10 9.882l7.997-3.998A2 2 0 0016 4H4a2 2 0 00-1.997 1.884z"></path>
                <path d="M18 8.118l-8 4-8-4V14a2 2 0 002 2h12a2 2 0 002-2V8.118z"></path>
            </svg>
            <?php echo t('projects.cta_badge'); ?>
        </div>

        <h2 class="text-3xl md:text-4xl lg:text-5xl font-bold mb-6 leading-tight" data-reveal data-reveal-delay="0.1">
            <?php echo t('projects.cta_title_1'); ?>
            <span class="block mt-2 bg-gradient-to-r from-yellow-300 via-yellow-200 to-yellow-300 bg-clip-text text-transparent">
                <?php echo t('projects.cta_title_2'); ?>
            </span>
        </h2>

        <p class="text-lg md:text-xl text-gray-300 mb-10 max-w-2xl mx-auto leading-relaxed" data-reveal data-reveal-delay="0.2">
            <?php echo t('projects.cta_subtitle'); ?>
        </p>

        <div class="flex flex-col sm:flex-row gap-4 justify-center" data-reveal data-reveal-delay="0.3">
            <a href="/services" class="pj-mag group px-8 py-4 bg-white text-primary-700 font-bold rounded-lg shadow-xl hover:shadow-2xl">
                <span class="flex items-center justify-center">
                    <?php echo t('projects.cta_discover_services'); ?>
                    <svg class="w-5 h-5 ml-2 group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"></path>
                    </svg>
                </span>
            </a>
            <a href="mailto:<?php echo SITE_EMAIL; ?>" class="pj-mag group px-8 py-4 bg-gradient-to-r from-primary-600 to-primary-700 text-white font-bold rounded-lg border-2 border-white/20 hover:border-white/40 shadow-xl hover:shadow-2xl">
                <span class="flex items-center justify-center">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                    </svg>
                    <?php echo t('projects.cta_contact_now'); ?>
                </span>
            </a>
        </div>

        <!-- Trust indicators -->
        <div class="flex flex-wrap justify-center gap-8 pt-12 mt-12 border-t border-white/10">
            <div class="flex items-center text-gray-300">
                <svg class="w-5 h-5 text-green-400 mr-2" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                </svg>
                <span class="font-semibold"><?php echo t('projects.cta_fast_response'); ?></span>
            </div>
            <div class="flex items-center text-gray-300">
                <svg class="w-5 h-5 text-blue-400 mr-2" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                </svg>
                <span class="font-semibold"><?php echo t('projects.cta_individual_solutions'); ?></span>
            </div>
            <div class="flex items-center text-gray-300">
                <svg class="w-5 h-5 text-yellow-400 mr-2" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                </svg>
                <span class="font-semibold"><?php echo t('projects.cta_long_term_support'); ?></span>
            </div>
        </div>
    </div>

    <!-- Decorative bottom gradient line -->
    <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-primary-500 via-primary-400 to-primary-500"></div>
</section>

<style>
[data-reveal]{opacity:0;transform:translateY(30px);transition:opacity .6s ease,transform .6s ease;}
[data-reveal].revealed{opacity:1;transform:none;}
#pj-cursor{display:inline-block;width:2px;height:1.2em;background:white;vertical-align:middle;margin-left:2px;animation:pjBlink .8s step-end infinite;}
@keyframes pjBlink{0%,100%{opacity:1;}50%{opacity:0;}}
.pj-blob{position:absolute;border-radius:50%;filter:blur(80px);animation:pjBlobFloat 14s ease-in-out infinite alternate;pointer-events:none;}
@keyframes pjBlobFloat{from{transform:translateY(0) scale(1);}to{transform:translateY(-30px) scale(1.08);}}
.pj-scroll-indicator{position:absolute;bottom:80px;left:50%;transform:translateX(-50%);display:flex;flex-direction:column;align-items:center;gap:6px;z-index:2;}
.pj-scroll-indicator span{display:block;width:8px;height:8px;border-radius:50%;background:rgba(255,255,255,.6);animation:pjScrollBounce 1.4s ease-in-out infinite;}
.pj-scroll-indicator span:nth-child(2){animation-delay:.2s;}
.pj-scroll-indicator span:nth-child(3){animation-delay:.4s;}
@keyframes pjScrollBounce{0%,100%{opacity:.3;transform:translateY(0);}50%{opacity:1;transform:translateY(6px);}}
.pj-shine{position:relative;overflow:hidden;}
.pj-shine::after{content:'';position:absolute;top:-50%;left:-75%;width:50%;height:200%;background:linear-gradient(120deg,rgba(255,255,255,0) 0%,rgba(255,255,255,.15) 50%,rgba(255,255,255,0) 100%);transform:skewX(-20deg);transition:left .55s ease;pointer-events:none;}
.pj-shine:hover::after{left:125%;}
.pj-mag{display:inline-flex;align-items:center;transform-style:preserve-3d;will-change:transform;}
</style>
<script>
(function(){
    const obs = new IntersectionObserver(entries=>{
        entries.forEach(e=>{
            if(!e.isIntersecting) return;
            const d = parseFloat(e.target.dataset.revealDelay||0);
            setTimeout(()=>e.target.classList.add('revealed'), d*1000);
            obs.unobserve(e.target);
        });
    },{threshold:.15});
    document.querySelectorAll('[data-reveal]').forEach(el=>obs.observe(el));

    /* ---------- canvas particles ---------- */
    const canvas = document.getElementById('pjCanvas');
    if(canvas){
        const ctx = canvas.getContext('2d');
        let W, H, pts = [];
        const N = 55, MAX_DIST = 130;
        function resize(){ W = canvas.width = canvas.offsetWidth; H = canvas.height = canvas.offsetHeight; }
        resize();
        window.addEventListener('resize', resize);
        for(let i = 0; i < N; i++) pts.push({
            x: Math.random()*W, y: Math.random()*H,
            vx: (Math.random()-.5)*.6, vy: (Math.random()-.5)*.6,
            r: Math.random()*2+1
        });
        function draw(){
            ctx.clearRect(0,0,W,H);
            pts.forEach(p=>{
                p.x += p.vx; p.y += p.vy;
                if(p.x<0||p.x>W) p.vx*=-1;
                if(p.y<0||p.y>H) p.vy*=-1;
                ctx.beginPath(); ctx.arc(p.x,p.y,p.r,0,Math.PI*2);
                ctx.fillStyle='rgba(255,255,255,.6)'; ctx.fill();
            });
            for(let i=0;i<pts.length;i++) for(let j=i+1;j<pts.length;j++){
                const dx=pts[i].x-pts[j].x, dy=pts[i].y-pts[j].y, d=Math.sqrt(dx*dx+dy*dy);
                if(d<MAX_DIST){
                    ctx.beginPath(); ctx.moveTo(pts[i].x,pts[i].y); ctx.lineTo(pts[j].x,pts[j].y);
                    ctx.strokeStyle=`rgba(255,255,255,${.4*(1-d/MAX_DIST)})`; ctx.lineWidth=.6; ctx.stroke();
                }
            }
            requestAnimationFrame(draw);
        }
        draw();
    }

    /* ---------- typewriter ---------- */
    const twEl = document.getElementById('pj-tw');
    if(twEl){
        const words = ['Webseiten','Discord Bots','E-Commerce','Software','APIs','Dashboards'];
        let wi = 0, ci = 0, deleting = false;
        function tick(){
            const word = words[wi];
            twEl.textContent = deleting ? word.slice(0,ci--) : word.slice(0,ci++);
            if(!deleting && ci > word.length){ deleting = true; setTimeout(tick, 1200); return; }
            if(deleting && ci < 0){ deleting = false; wi = (wi+1)%words.length; ci = 0; setTimeout(tick, 400); return; }
            setTimeout(tick, deleting ? 60 : 110);
        }
        tick();
    }

    /* ---------- counters ---------- */
    const counterSeen = new WeakSet();
    const counterObs = new IntersectionObserver(entries=>{
        entries.forEach(e=>{
            if(!e.isIntersecting || counterSeen.has(e.target)) return;
            counterSeen.add(e.target);
            const target = +e.target.dataset.target, suffix = e.target.dataset.suffix||'';
            const dur = 1600, start = performance.now();
            function ease(t){ return 1-Math.pow(1-t,4); }
            function step(now){
                const t = Math.min((now-start)/dur, 1);
                e.target.textContent = Math.round(ease(t)*target)+suffix;
                if(t<1) requestAnimationFrame(step);
            }
            requestAnimationFrame(step);
        });
    },{threshold:.3});
    document.querySelectorAll('.pj-counter').forEach(el=>counterObs.observe(el));

    /* ---------- magnetic buttons ---------- */
    document.querySelectorAll('.pj-mag').forEach(btn=>{
        btn.addEventListener('mousemove', e=>{
            const r = btn.getBoundingClientRect();
            const tx = ((e.clientX-r.left)/r.width -.5)*18;
            const ty = ((e.clientY-r.top) /r.height-.5)*12;
            btn.style.transition = 'transform .1s ease';
            btn.style.transform  = `perspective(500px) translate3d(${tx}px,${ty}px,0) rotateX(${-ty*.7}deg) rotateY(${tx*.7}deg) scale(1.06)`;
        });
        btn.addEventListener('mouseleave', ()=>{
            btn.style.transition = 'transform .5s cubic-bezier(0.25,0.46,0.45,0.94)';
            btn.style.transform  = 'perspective(500px) translate3d(0,0,0) rotateX(0deg) rotateY(0deg) scale(1)';
        });
    });
})();
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';
?>
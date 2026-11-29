<?php
$pageTitle = t('meta.default_title');
$pageDescription = t('meta.default_description');

$services = getServices();

// Load featured projects for showcase slider
$db = getDB();
$featuredProjects = $db->fetchAll("SELECT * FROM projects WHERE is_featured = 1 AND is_public = 1 ORDER BY sort_order ASC LIMIT 6");

ob_start();
?>

<!-- Hero Section -->
<section class="hero-gradient text-white py-24 md:py-32 relative overflow-hidden">
    <!-- Decorative top gradient line -->
    <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-primary-500 via-primary-600 to-primary-700"></div>

    <!-- Particle canvas -->
    <canvas id="heroCanvas" class="absolute inset-0 w-full h-full pointer-events-none" style="z-index:1;"></canvas>

    <!-- Animated background blobs -->
    <div class="absolute inset-0 overflow-hidden" style="z-index:0;">
        <div class="hero-blob" style="width:600px;height:600px;top:-15%;right:-10%;background:radial-gradient(circle,rgba(96,165,250,0.25),transparent 70%);animation-delay:0s;"></div>
        <div class="hero-blob" style="width:500px;height:500px;bottom:-10%;left:-8%;background:radial-gradient(circle,rgba(59,130,246,0.2),transparent 70%);animation-delay:3s;"></div>
        <div class="hero-blob" style="width:380px;height:380px;top:30%;left:40%;background:radial-gradient(circle,rgba(139,92,246,0.15),transparent 70%);animation-delay:6s;"></div>
    </div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative" style="z-index:2;">
        <div class="text-center">
            <!-- Badge -->
            <div class="inline-flex items-center px-4 py-2 bg-white/10 backdrop-blur-sm rounded-full text-sm font-semibold mb-6 border border-white/20 shadow-lg">
                <svg class="w-4 h-4 mr-2 text-yellow-300" fill="currentColor" viewBox="0 0 20 20">
                    <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"></path>
                </svg>
                <?php echo t('landing.hero_badge'); ?>
            </div>

            <h1 class="text-4xl md:text-6xl lg:text-7xl font-bold mb-4 leading-tight">
                <?php echo t('landing.hero_title'); ?>
            </h1>

            <!-- Typewriter line -->
            <div class="flex items-center justify-center gap-2 text-xl md:text-2xl font-semibold text-yellow-200 mb-6" style="min-height:2.25rem;">
                <span>Ihr Spezialist für</span>
                <span id="tw-text" class="text-white font-bold"></span><span id="tw-cursor" class="inline-block w-0.5 bg-white ml-0.5 align-middle" style="height:1.3em;"></span>
            </div>

            <p class="text-lg md:text-xl lg:text-2xl mb-10 text-gray-200 max-w-4xl mx-auto leading-relaxed">
                <?php echo t('landing.hero_subtitle'); ?>
            </p>

            <div class="flex flex-col sm:flex-row gap-4 justify-center items-center mb-12">
                <?php if (isLoggedIn()): ?>
                    <a href="/dashboard" class="magnetic-btn group inline-flex items-center justify-center bg-white text-primary-700 px-8 py-4 rounded-xl font-bold text-lg hover:bg-gray-100 shadow-2xl hover:shadow-3xl">
                        <svg class="w-5 h-5 mr-2 group-hover:rotate-12 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                        </svg>
                        <?php echo t('landing.hero_cta_dashboard'); ?>
                    </a>
                    <a href="/services" class="magnetic-btn group inline-flex items-center justify-center border-2 border-white/80 text-white px-8 py-4 rounded-xl font-bold text-lg hover:bg-white hover:text-primary-700 shadow-xl backdrop-blur-sm">
                        <?php echo t('landing.hero_cta_services'); ?>
                        <svg class="w-5 h-5 ml-2 group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"></path>
                        </svg>
                    </a>
                <?php else: ?>
                    <a href="/services" class="magnetic-btn group inline-flex items-center justify-center bg-white text-primary-700 px-8 py-4 rounded-xl font-bold text-lg hover:bg-gray-100 shadow-2xl hover:shadow-3xl">
                        <svg class="w-5 h-5 mr-2 group-hover:rotate-12 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                        </svg>
                        <?php echo t('landing.hero_cta_services'); ?>
                    </a>
                    <a href="/order" class="magnetic-btn group inline-flex items-center justify-center border-2 border-white/80 text-white px-8 py-4 rounded-xl font-bold text-lg hover:bg-white hover:text-primary-700 shadow-xl backdrop-blur-sm">
                        <?php echo t('landing.hero_cta_start_project'); ?>
                        <svg class="w-5 h-5 ml-2 group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"></path>
                        </svg>
                    </a>
                <?php endif; ?>
            </div>

            <!-- Trust indicators -->
            <div class="flex flex-wrap justify-center gap-8 pt-8 border-t border-white/20">
                <div class="flex items-center text-gray-200">
                    <svg class="w-5 h-5 text-green-400 mr-2" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                    </svg>
                    <span class="font-semibold"><?php echo t('landing.trust_fast'); ?></span>
                </div>
                <div class="flex items-center text-gray-200">
                    <svg class="w-5 h-5 text-blue-400 mr-2" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                    </svg>
                    <span class="font-semibold"><?php echo t('landing.trust_quality'); ?></span>
                </div>
                <div class="flex items-center text-gray-200">
                    <svg class="w-5 h-5 text-yellow-400 mr-2" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                    </svg>
                    <span class="font-semibold"><?php echo t('landing.trust_support'); ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Scroll indicator -->
    <div class="absolute bottom-20 md:bottom-24 left-1/2 -translate-x-1/2 flex flex-col items-center gap-1 scroll-indicator" style="z-index:2;">
        <span class="text-white/40 text-xs font-semibold tracking-widest uppercase">Scroll</span>
        <svg class="w-5 h-5 text-white/40" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
        </svg>
    </div>

    <!-- Decorative bottom wave -->
    <div class="absolute bottom-0 left-0 right-0">
        <svg class="w-full h-16 md:h-24" viewBox="0 0 1440 120" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none">
            <path d="M0,64L48,69.3C96,75,192,85,288,80C384,75,480,53,576,48C672,43,768,53,864,58.7C960,64,1056,64,1152,58.7C1248,53,1344,43,1392,37.3L1440,32L1440,120L1392,120C1344,120,1248,120,1152,120C1056,120,960,120,864,120C768,120,672,120,576,120C480,120,384,120,288,120C192,120,96,120,48,120L0,120Z" fill="white" fill-opacity="1"></path>
        </svg>
    </div>
</section>

<!-- Featured Projects Showcase -->
<?php if (!empty($featuredProjects)): ?>
<section class="py-20 bg-gradient-to-b from-gray-50 to-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-12" data-reveal>
            <h2 class="text-3xl md:text-4xl font-bold text-gray-900 mb-4"><?php echo t('landing.projects_title'); ?></h2>
            <p class="text-xl text-gray-600 max-w-2xl mx-auto">
                <?php echo t('landing.projects_subtitle'); ?>
            </p>
        </div>

        <!-- Slider Container -->
        <div class="relative">
            <!-- Slider Wrapper -->
            <div class="overflow-hidden">
                <div id="projectSlider" class="flex transition-transform duration-500 ease-in-out">
                    <?php foreach ($featuredProjects as $project): ?>
                        <div class="w-full md:w-1/2 lg:w-1/3 flex-shrink-0 px-3">
                            <div class="group bg-white rounded-xl shadow-lg hover:shadow-2xl transition-all duration-300 overflow-hidden h-full">
                                <!-- Project Image -->
                                <div class="relative h-56 overflow-hidden bg-gradient-to-br from-gray-200 to-gray-300">
                                    <?php if ($project['featured_image']): ?>
                                        <img src="<?php echo htmlspecialchars($project['featured_image']); ?>"
                                             alt="<?php echo htmlspecialchars($project['title']); ?>"
                                             class="w-full h-full object-cover transform group-hover:scale-110 transition-transform duration-500"
                                             onerror="this.parentElement.innerHTML='<div class=\'flex items-center justify-center h-full bg-gradient-to-br from-primary-100 to-primary-200\'><svg class=\'w-16 h-16 text-primary-400\' fill=\'none\' stroke=\'currentColor\' viewBox=\'0 0 24 24\'><path stroke-linecap=\'round\' stroke-linejoin=\'round\' stroke-width=\'2\' d=\'M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z\'></path></svg></div>'">
                                    <?php else: ?>
                                        <div class="flex items-center justify-center h-full bg-gradient-to-br from-primary-100 to-primary-200">
                                            <svg class="w-16 h-16 text-primary-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                            </svg>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Category Badge -->
                                    <div class="absolute top-4 left-4">
                                        <span class="px-3 py-1 bg-white/95 backdrop-blur-sm text-primary-700 text-sm font-semibold rounded-full shadow-md">
                                            <?php echo htmlspecialchars($project['category']); ?>
                                        </span>
                                    </div>

                                    <!-- Status Badge -->
                                    <div class="absolute top-4 right-4">
                                        <span class="px-3 py-1 <?php echo $project['status'] === 'live' ? 'bg-green-500' : 'bg-blue-500'; ?> text-white text-xs font-bold rounded-full shadow-md">
                                            <?php echo $project['status'] === 'live' ? t('landing.project_status_live') : t('landing.project_status_done'); ?>
                                        </span>
                                    </div>
                                </div>

                                <!-- Project Content -->
                                <div class="p-6">
                                    <h3 class="text-xl font-bold text-gray-900 mb-2 group-hover:text-primary-600 transition-colors">
                                        <?php echo htmlspecialchars($project['title']); ?>
                                    </h3>

                                    <?php if ($project['client']): ?>
                                        <p class="text-sm text-gray-500 mb-3">
                                            <svg class="w-4 h-4 inline mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                            </svg>
                                            <?php echo htmlspecialchars($project['client']); ?>
                                        </p>
                                    <?php endif; ?>

                                    <p class="text-gray-600 mb-4 line-clamp-2">
                                        <?php echo htmlspecialchars(mb_substr($project['description'], 0, 100)); ?><?php echo mb_strlen($project['description']) > 100 ? '...' : ''; ?>
                                    </p>

                                    <!-- Technologies (max 3) -->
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
                                        </div>
                                    <?php endif; ?>

                                    <!-- CTA Button -->
                                    <a href="/projekt/<?php echo $project['slug']; ?>"
                                       class="block w-full text-center px-4 py-3 bg-primary-600 hover:bg-primary-700 text-white font-semibold rounded-lg transition-all duration-200 transform group-hover:scale-105 shadow-md hover:shadow-lg">
                                        <?php echo t('landing.project_view'); ?>
                                        <svg class="w-4 h-4 inline ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                        </svg>
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Navigation Arrows -->
            <?php if (count($featuredProjects) > 3): ?>
                <button id="prevBtn" class="absolute left-0 top-1/2 -translate-y-1/2 -translate-x-4 bg-white rounded-full p-3 shadow-lg hover:bg-gray-100 transition-all duration-200 z-10 hidden lg:block">
                    <svg class="w-6 h-6 text-gray-800" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                </button>
                <button id="nextBtn" class="absolute right-0 top-1/2 -translate-y-1/2 translate-x-4 bg-white rounded-full p-3 shadow-lg hover:bg-gray-100 transition-all duration-200 z-10 hidden lg:block">
                    <svg class="w-6 h-6 text-gray-800" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                </button>
            <?php endif; ?>
        </div>

        <!-- Slider Dots -->
        <?php if (count($featuredProjects) > 3): ?>
            <div class="flex justify-center mt-8 gap-2" id="sliderDots">
                <?php
                $totalSlides = count($featuredProjects);
                $slidesPerView = 3; // lg screens show 3
                $totalDots = max(1, ceil($totalSlides - $slidesPerView + 1));
                for ($i = 0; $i < $totalDots; $i++):
                ?>
                    <button class="slider-dot w-3 h-3 rounded-full transition-all duration-200 <?php echo $i === 0 ? 'bg-primary-600 w-8' : 'bg-gray-300 hover:bg-gray-400'; ?>"
                            data-slide="<?php echo $i; ?>"></button>
                <?php endfor; ?>
            </div>
        <?php endif; ?>

        <!-- View All Button -->
        <div class="text-center mt-12" data-reveal>
            <a href="/projekte" class="inline-flex items-center px-8 py-4 bg-white text-primary-600 border-2 border-primary-600 font-bold rounded-lg hover:bg-primary-600 hover:text-white transition-all duration-300 shadow-md hover:shadow-lg">
                <?php echo t('landing.projects_view_all'); ?>
                <svg class="w-5 h-5 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"></path>
                </svg>
            </a>
        </div>
    </div>
</section>

<!-- Slider JavaScript -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const slider = document.getElementById('projectSlider');
    const prevBtn = document.getElementById('prevBtn');
    const nextBtn = document.getElementById('nextBtn');
    const dots = document.querySelectorAll('.slider-dot');

    if (!slider) return;

    let currentIndex = 0;
    const totalSlides = <?php echo count($featuredProjects); ?>;
    let slidesPerView = getSlidesPerView();
    const maxIndex = Math.max(0, totalSlides - slidesPerView);

    function getSlidesPerView() {
        if (window.innerWidth >= 1024) return 3; // lg
        if (window.innerWidth >= 768) return 2;  // md
        return 1; // mobile
    }

    function updateSlider() {
        const slideWidth = slider.children[0].offsetWidth;
        slider.style.transform = `translateX(-${currentIndex * slideWidth}px)`;

        // Update dots
        dots.forEach((dot, index) => {
            if (index === currentIndex) {
                dot.classList.add('bg-primary-600', 'w-8');
                dot.classList.remove('bg-gray-300', 'w-3');
            } else {
                dot.classList.remove('bg-primary-600', 'w-8');
                dot.classList.add('bg-gray-300', 'w-3');
            }
        });
    }

    function nextSlide() {
        currentIndex = currentIndex >= maxIndex ? 0 : currentIndex + 1;
        updateSlider();
    }

    function prevSlide() {
        currentIndex = currentIndex <= 0 ? maxIndex : currentIndex - 1;
        updateSlider();
    }

    // Navigation buttons
    if (prevBtn) prevBtn.addEventListener('click', prevSlide);
    if (nextBtn) nextBtn.addEventListener('click', nextSlide);

    // Dot navigation
    dots.forEach((dot, index) => {
        dot.addEventListener('click', () => {
            currentIndex = index;
            updateSlider();
        });
    });

    // Auto-slide every 5 seconds
    let autoSlide = setInterval(nextSlide, 5000);

    // Pause auto-slide on hover
    slider.addEventListener('mouseenter', () => clearInterval(autoSlide));
    slider.addEventListener('mouseleave', () => {
        autoSlide = setInterval(nextSlide, 5000);
    });

    // Handle window resize
    let resizeTimer;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
            slidesPerView = getSlidesPerView();
            const newMaxIndex = Math.max(0, totalSlides - slidesPerView);
            if (currentIndex > newMaxIndex) {
                currentIndex = newMaxIndex;
            }
            updateSlider();
        }, 250);
    });
});
</script>
<?php endif; ?>

<!-- Services Overview -->
<section class="py-20 bg-gradient-to-b from-white via-gray-50 to-white relative">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <!-- Section Header -->
        <div class="text-center mb-16" data-reveal>
            <div class="inline-flex items-center px-4 py-2 bg-primary-100 rounded-full text-sm font-semibold text-primary-700 mb-4">
                <svg class="w-4 h-4 mr-2" fill="currentColor" viewBox="0 0 20 20">
                    <path d="M3 4a1 1 0 011-1h12a1 1 0 011 1v2a1 1 0 01-1 1H4a1 1 0 01-1-1V4zM3 10a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H4a1 1 0 01-1-1v-6zM14 9a1 1 0 00-1 1v6a1 1 0 001 1h2a1 1 0 001-1v-6a1 1 0 00-1-1h-2z"></path>
                </svg>
                <?php echo t('landing.services_badge'); ?>
            </div>
            <h2 class="text-4xl md:text-5xl font-bold text-gray-900 mb-4">
                <?php echo t('landing.services_title'); ?>
            </h2>
            <p class="text-xl text-gray-600 max-w-3xl mx-auto">
                <?php echo t('landing.services_subtitle'); ?>
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
            <?php foreach ($services as $idx => $service): ?>
                <div data-reveal data-reveal-delay="<?= $idx * 0.1 ?>" class="group shine bg-white rounded-2xl shadow-xl hover:shadow-2xl p-8 card-hover border-2 border-gray-100 hover:border-primary-200 transition-all duration-300 relative overflow-hidden">
                    <!-- Gradient background on hover -->
                    <div class="absolute inset-0 bg-gradient-to-br from-primary-50 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>

                    <!-- Content -->
                    <div class="relative z-10">
                        <!-- Category Badge with Icon -->
                        <div class="flex items-center justify-between mb-6">
                            <span class="inline-flex items-center px-4 py-2 text-sm font-bold text-white bg-gradient-to-r from-primary-600 to-primary-700 rounded-full shadow-lg transform group-hover:scale-110 transition-transform duration-200">
                                <svg class="w-4 h-4 mr-1.5" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                                </svg>
                                <?php echo htmlspecialchars($service['category']); ?>
                            </span>

                            <!-- Decorative icon -->
                            <div class="w-12 h-12 bg-gradient-to-br from-primary-100 to-primary-200 rounded-xl flex items-center justify-center transform group-hover:rotate-12 transition-transform duration-300">
                                <svg class="w-6 h-6 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                                </svg>
                            </div>
                        </div>

                        <h3 class="text-2xl font-bold text-gray-900 mb-3 group-hover:text-primary-700 transition-colors">
                            <?php echo htmlspecialchars($service['name']); ?>
                        </h3>

                        <p class="text-gray-600 mb-6 leading-relaxed">
                            <?php echo htmlspecialchars($service['description']); ?>
                        </p>

                        <?php if (!empty($service['features'])): ?>
                            <?php $features = json_decode($service['features'], true); ?>
                            <ul class="text-sm text-gray-600 mb-6 space-y-2">
                                <?php foreach (array_slice($features, 0, 3) as $feature): ?>
                                    <li class="flex items-start">
                                        <svg class="w-5 h-5 text-green-500 mr-2 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                        </svg>
                                        <span><?php echo htmlspecialchars($feature); ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>

                        <!-- Price and CTA -->
                        <div class="flex items-center justify-between pt-6 border-t-2 border-gray-100">
                            <div>
                                <p class="text-sm text-gray-500 mb-1"><?php echo t('landing.price_from'); ?></p>
                                <span class="text-3xl font-bold bg-gradient-to-r from-primary-600 to-primary-700 bg-clip-text text-transparent">
                                    <?php echo formatPrice($service['base_price']); ?>
                                </span>
                            </div>
                            <a href="/order?service=<?php echo $service['id']; ?>"
                               class="inline-flex items-center bg-gradient-to-r from-primary-600 to-primary-700 hover:from-primary-700 hover:to-primary-800 text-white px-6 py-3 rounded-xl font-bold transition-all duration-200 transform hover:scale-105 shadow-lg hover:shadow-xl">
                                <?php echo t('landing.order_now'); ?>
                                <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                </svg>
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- CTA Below Services -->
        <div class="mt-16 text-center" data-reveal>
            <a href="/services" class="inline-flex items-center px-8 py-4 bg-gradient-to-r from-gray-900 to-gray-800 hover:from-gray-800 hover:to-gray-900 text-white font-bold rounded-xl transition-all duration-300 transform hover:scale-105 shadow-2xl hover:shadow-3xl">
                <?php echo t('landing.services_view_all'); ?>
                <svg class="w-5 h-5 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"></path>
                </svg>
            </a>
        </div>
    </div>
</section>

<!-- Counter Strip -->
<section class="py-16 bg-gradient-to-r from-primary-700 via-primary-800 to-primary-900 text-white relative overflow-hidden">
    <!-- Subtle background pattern -->
    <div class="absolute inset-0 opacity-5">
        <div class="absolute top-0 left-1/4 w-64 h-64 bg-white rounded-full blur-3xl"></div>
        <div class="absolute bottom-0 right-1/4 w-64 h-64 bg-white rounded-full blur-3xl"></div>
    </div>

    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-8 text-center">

            <div data-reveal data-reveal-delay="0" class="flex flex-col items-center gap-2">
                <div class="flex items-end gap-0.5">
                    <span class="counter text-5xl md:text-6xl font-extrabold leading-none" data-target="50" data-suffix="+">0</span>
                </div>
                <p class="text-primary-200 font-semibold text-sm uppercase tracking-widest">Projekte</p>
            </div>

            <div data-reveal data-reveal-delay="0.1" class="flex flex-col items-center gap-2">
                <div class="flex items-end gap-0.5">
                    <span class="counter text-5xl md:text-6xl font-extrabold leading-none" data-target="5" data-suffix="+">0</span>
                </div>
                <p class="text-primary-200 font-semibold text-sm uppercase tracking-widest">Jahre Erfahrung</p>
            </div>

            <div data-reveal data-reveal-delay="0.2" class="flex flex-col items-center gap-2">
                <div class="flex items-end gap-0.5">
                    <span class="counter text-5xl md:text-6xl font-extrabold leading-none" data-target="99" data-suffix=".9%">0</span>
                </div>
                <p class="text-primary-200 font-semibold text-sm uppercase tracking-widest">Uptime</p>
            </div>

            <div data-reveal data-reveal-delay="0.3" class="flex flex-col items-center gap-2">
                <div class="flex items-end gap-0.5">
                    <span class="counter text-5xl md:text-6xl font-extrabold leading-none" data-target="24" data-suffix="/7">0</span>
                </div>
                <p class="text-primary-200 font-semibold text-sm uppercase tracking-widest">Support</p>
            </div>

        </div>
    </div>
</section>

<!-- Why Choose Us -->
<section class="py-20 bg-gradient-to-b from-gray-50 via-white to-gray-50 relative overflow-hidden">
    <!-- Decorative elements -->
    <div class="absolute top-0 right-0 w-96 h-96 bg-primary-100 rounded-full blur-3xl opacity-20"></div>
    <div class="absolute bottom-0 left-0 w-96 h-96 bg-blue-100 rounded-full blur-3xl opacity-20"></div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <div class="text-center mb-16" data-reveal>
            <div class="inline-flex items-center px-4 py-2 bg-gradient-to-r from-primary-100 to-blue-100 rounded-full text-sm font-semibold text-primary-700 mb-4">
                <svg class="w-4 h-4 mr-2" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M6.267 3.455a3.066 3.066 0 001.745-.723 3.066 3.066 0 013.976 0 3.066 3.066 0 001.745.723 3.066 3.066 0 012.812 2.812c.051.643.304 1.254.723 1.745a3.066 3.066 0 010 3.976 3.066 3.066 0 00-.723 1.745 3.066 3.066 0 01-2.812 2.812 3.066 3.066 0 00-1.745.723 3.066 3.066 0 01-3.976 0 3.066 3.066 0 00-1.745-.723 3.066 3.066 0 01-2.812-2.812 3.066 3.066 0 00-.723-1.745 3.066 3.066 0 010-3.976 3.066 3.066 0 00.723-1.745 3.066 3.066 0 012.812-2.812zm7.44 5.252a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                </svg>
                <?php echo t('landing.why_badge'); ?>
            </div>
            <h2 class="text-4xl md:text-5xl font-bold text-gray-900 mb-4">
                <?php echo t('landing.why_title'); ?>
            </h2>
            <p class="text-xl text-gray-600 max-w-3xl mx-auto">
                <?php echo t('landing.why_subtitle'); ?>
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
            <!-- Feature 1 -->
            <div data-reveal data-reveal-delay="0" class="group shine overflow-hidden bg-white rounded-2xl shadow-xl hover:shadow-2xl p-8 transition-all duration-300 transform hover:-translate-y-2 border-2 border-transparent hover:border-primary-200">
                <div class="bg-gradient-to-br from-primary-500 to-primary-700 w-16 h-16 rounded-2xl flex items-center justify-center mb-6 transform group-hover:scale-110 group-hover:rotate-6 transition-all duration-300 shadow-lg">
                    <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-3 group-hover:text-primary-600 transition-colors"><?php echo t('landing.why_feature_1_title'); ?></h3>
                <p class="text-gray-600 leading-relaxed"><?php echo t('landing.why_feature_1_desc'); ?></p>
            </div>

            <!-- Feature 2 -->
            <div data-reveal data-reveal-delay="0.1" class="group shine overflow-hidden bg-white rounded-2xl shadow-xl hover:shadow-2xl p-8 transition-all duration-300 transform hover:-translate-y-2 border-2 border-transparent hover:border-green-200">
                <div class="bg-gradient-to-br from-green-500 to-green-700 w-16 h-16 rounded-2xl flex items-center justify-center mb-6 transform group-hover:scale-110 group-hover:rotate-6 transition-all duration-300 shadow-lg">
                    <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-3 group-hover:text-green-600 transition-colors"><?php echo t('landing.why_feature_2_title'); ?></h3>
                <p class="text-gray-600 leading-relaxed"><?php echo t('landing.why_feature_2_desc'); ?></p>
            </div>

            <!-- Feature 3 -->
            <div data-reveal data-reveal-delay="0.2" class="group shine overflow-hidden bg-white rounded-2xl shadow-xl hover:shadow-2xl p-8 transition-all duration-300 transform hover:-translate-y-2 border-2 border-transparent hover:border-purple-200">
                <div class="bg-gradient-to-br from-purple-500 to-purple-700 w-16 h-16 rounded-2xl flex items-center justify-center mb-6 transform group-hover:scale-110 group-hover:rotate-6 transition-all duration-300 shadow-lg">
                    <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192L5.636 18.364M12 3v6m0 6v6m6-12h-6m-6 0h6"></path>
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-3 group-hover:text-purple-600 transition-colors"><?php echo t('landing.why_feature_3_title'); ?></h3>
                <p class="text-gray-600 leading-relaxed"><?php echo t('landing.why_feature_3_desc'); ?></p>
            </div>

            <!-- Feature 4 -->
            <div data-reveal data-reveal-delay="0.3" class="group shine overflow-hidden bg-white rounded-2xl shadow-xl hover:shadow-2xl p-8 transition-all duration-300 transform hover:-translate-y-2 border-2 border-transparent hover:border-blue-200">
                <div class="bg-gradient-to-br from-blue-500 to-blue-700 w-16 h-16 rounded-2xl flex items-center justify-center mb-6 transform group-hover:scale-110 group-hover:rotate-6 transition-all duration-300 shadow-lg">
                    <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8h2a2 2 0 012 2v6a2 2 0 01-2 2h-2v4l-4-4H9a1.994 1.994 0 01-1.414-.586m0 0L11 14h4a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2v4l.586-.586z"></path>
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-3 group-hover:text-blue-600 transition-colors"><?php echo t('landing.why_feature_4_title'); ?></h3>
                <p class="text-gray-600 leading-relaxed"><?php echo t('landing.why_feature_4_desc'); ?></p>
            </div>

            <!-- Feature 5 -->
            <div data-reveal data-reveal-delay="0.4" class="group shine overflow-hidden bg-white rounded-2xl shadow-xl hover:shadow-2xl p-8 transition-all duration-300 transform hover:-translate-y-2 border-2 border-transparent hover:border-red-200">
                <div class="bg-gradient-to-br from-red-500 to-red-700 w-16 h-16 rounded-2xl flex items-center justify-center mb-6 transform group-hover:scale-110 group-hover:rotate-6 transition-all duration-300 shadow-lg">
                    <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path>
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-3 group-hover:text-red-600 transition-colors"><?php echo t('landing.why_feature_5_title'); ?></h3>
                <p class="text-gray-600 leading-relaxed"><?php echo t('landing.why_feature_5_desc'); ?></p>
            </div>

            <!-- Feature 6 -->
            <div data-reveal data-reveal-delay="0.5" class="group shine overflow-hidden bg-white rounded-2xl shadow-xl hover:shadow-2xl p-8 transition-all duration-300 transform hover:-translate-y-2 border-2 border-transparent hover:border-yellow-200">
                <div class="bg-gradient-to-br from-yellow-500 to-yellow-700 w-16 h-16 rounded-2xl flex items-center justify-center mb-6 transform group-hover:scale-110 group-hover:rotate-6 transition-all duration-300 shadow-lg">
                    <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path>
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-3 group-hover:text-yellow-600 transition-colors"><?php echo t('landing.why_feature_6_title'); ?></h3>
                <p class="text-gray-600 leading-relaxed"><?php echo t('landing.why_feature_6_desc'); ?></p>
            </div>
        </div>
    </div>
</section>

<!-- Who We Are Section -->
<section class="py-20 bg-white">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex flex-col lg:flex-row gap-16 items-center">
            <!-- Text -->
            <div class="lg:w-1/2">
                <div class="inline-flex items-center px-4 py-2 bg-primary-100 rounded-full text-sm font-semibold text-primary-700 mb-6">
                    Wer hinter Dohmeyer Systems steckt
                </div>
                <h2 class="text-3xl md:text-4xl font-bold text-gray-900 mb-6 leading-tight">
                    Entwickler, keine Verkäufer.
                </h2>
                <p class="text-gray-600 text-lg mb-5 leading-relaxed">
                    Dohmeyer Systems ist kein Konzern und auch keine Fullservice-Agentur mit Dutzend Abteilungen. Wir sind ein kleines, spezialisiertes Team – die meisten von uns schreiben seit dem Teenageralter Code.
                </p>
                <p class="text-gray-600 text-lg mb-5 leading-relaxed">
                    Das bedeutet: Wenn Sie mit uns sprechen, sprechen Sie direkt mit dem Menschen, der Ihr Projekt umsetzt. Keine Staffelübergaben, kein "Der Zuständige meldet sich".
                </p>
                <p class="text-gray-600 text-lg leading-relaxed">
                    Wir nehmen Projekte an, die wir auch wirklich gut umsetzen können. Wenn etwas außerhalb unseres Bereichs liegt, sagen wir das – bevor wir anfangen, nicht nachher.
                </p>
            </div>

            <!-- Stats Grid -->
            <div class="lg:w-1/2 grid grid-cols-2 gap-5">
                <div class="bg-gray-50 rounded-2xl p-7 border-2 border-transparent hover:border-primary-200 transition-colors duration-200">
                    <div class="text-4xl font-bold text-primary-600 mb-2">50+</div>
                    <div class="text-gray-600 text-sm leading-snug">Projekte erfolgreich abgeschlossen und im Einsatz</div>
                </div>
                <div class="bg-gray-50 rounded-2xl p-7 border-2 border-transparent hover:border-primary-200 transition-colors duration-200">
                    <div class="text-4xl font-bold text-primary-600 mb-2">&lt; 24h</div>
                    <div class="text-gray-600 text-sm leading-snug">Garantierte Antwortzeit auf jede Kundenanfrage</div>
                </div>
                <div class="bg-gray-50 rounded-2xl p-7 border-2 border-transparent hover:border-primary-200 transition-colors duration-200">
                    <div class="text-4xl font-bold text-primary-600 mb-2">100%</div>
                    <div class="text-gray-600 text-sm leading-snug">In-house entwickelt – kein Outsourcing, keine Subunternehmer</div>
                </div>
                <div class="bg-gray-50 rounded-2xl p-7 border-2 border-transparent hover:border-primary-200 transition-colors duration-200">
                    <div class="text-4xl font-bold text-primary-600 mb-2">Immer</div>
                    <div class="text-gray-600 text-sm leading-snug">Schriftliches Konzept und Festpreis bevor ein Cent fließt</div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- CTA Section -->
<section class="relative py-24 bg-gradient-to-br from-gray-900 via-primary-900 to-gray-900 text-white overflow-hidden">
    <!-- Decorative gradient line -->
    <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-primary-500 via-primary-600 to-primary-700"></div>

    <!-- Animated background -->
    <div class="absolute inset-0 opacity-20">
        <div class="absolute top-0 left-1/4 w-96 h-96 bg-primary-500 rounded-full blur-3xl animate-pulse"></div>
        <div class="absolute bottom-0 right-1/4 w-96 h-96 bg-blue-500 rounded-full blur-3xl animate-pulse" style="animation-delay: 2s;"></div>
    </div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <div class="text-center">
            <!-- Badge -->
            <div data-reveal class="inline-flex items-center px-4 py-2 bg-white/10 backdrop-blur-sm rounded-full text-sm font-semibold mb-6 border border-white/20">
                <svg class="w-4 h-4 mr-2 text-yellow-300" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M11.3 1.046A1 1 0 0112 2v5h4a1 1 0 01.82 1.573l-7 10A1 1 0 018 18v-5H4a1 1 0 01-.82-1.573l7-10a1 1 0 011.12-.38z" clip-rule="evenodd"></path>
                </svg>
                <?php echo t('landing.cta_badge'); ?>
            </div>

            <h2 data-reveal data-reveal-delay="0.1" class="text-4xl md:text-5xl lg:text-6xl font-bold mb-6">
                <?php echo t('landing.cta_title'); ?>
                <span class="block mt-2 bg-gradient-to-r from-yellow-300 via-yellow-200 to-yellow-300 bg-clip-text text-transparent">
                    <?php echo t('landing.cta_title_highlight'); ?>
                </span>
            </h2>

            <p data-reveal data-reveal-delay="0.2" class="text-xl md:text-2xl mb-10 text-gray-200 max-w-3xl mx-auto leading-relaxed">
                <?php echo t('landing.cta_subtitle'); ?>
            </p>

            <div data-reveal data-reveal-delay="0.3" class="flex flex-col sm:flex-row gap-6 justify-center items-center mb-12">
                <a href="/order" class="group inline-flex items-center justify-center bg-white text-primary-700 px-10 py-5 rounded-xl font-bold text-lg hover:bg-gray-100 transition-all duration-200 transform hover:scale-105 shadow-2xl hover:shadow-3xl">
                    <svg class="w-6 h-6 mr-2 group-hover:rotate-12 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                    </svg>
                    <?php echo t('landing.cta_start_project'); ?>
                </a>
                <a href="mailto:<?php echo SITE_EMAIL; ?>" class="group inline-flex items-center justify-center border-2 border-white/80 text-white px-10 py-5 rounded-xl font-bold text-lg hover:bg-white hover:text-primary-700 transition-all duration-200 transform hover:scale-105 shadow-xl backdrop-blur-sm">
                    <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                    </svg>
                    <?php echo t('landing.cta_contact'); ?>
                    <svg class="w-5 h-5 ml-2 group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"></path>
                    </svg>
                </a>
            </div>

            <!-- Trust indicators -->
            <div class="flex flex-wrap justify-center gap-8 pt-8 border-t border-white/20">
                <div class="flex items-center text-gray-200">
                    <svg class="w-5 h-5 text-green-400 mr-2" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                    </svg>
                    <span><?php echo t('landing.cta_trust_1'); ?></span>
                </div>
                <div class="flex items-center text-gray-200">
                    <svg class="w-5 h-5 text-blue-400 mr-2" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                    </svg>
                    <span><?php echo t('landing.cta_trust_2'); ?></span>
                </div>
                <div class="flex items-center text-gray-200">
                    <svg class="w-5 h-5 text-yellow-400 mr-2" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                    </svg>
                    <span><?php echo t('landing.cta_trust_3'); ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Decorative bottom gradient -->
    <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-primary-700 via-primary-500 to-primary-700"></div>
</section>

<script>
/* ── Magnetic buttons ─────────────────────────────────────── */
(function () {
    document.querySelectorAll('.magnetic-btn').forEach(function (btn) {
        btn.addEventListener('mousemove', function (e) {
            var rect = btn.getBoundingClientRect();
            var cx   = rect.left + rect.width  / 2;
            var cy   = rect.top  + rect.height / 2;
            var dx   = (e.clientX - cx) / (rect.width  / 2); // -1 to +1
            var dy   = (e.clientY - cy) / (rect.height / 2); // -1 to +1
            var tx   = dx * 7;
            var ty   = dy * 4;
            var rx   = -dy * 10;
            var ry   =  dx * 10;
            btn.style.transition = 'box-shadow 0.2s ease';
            btn.style.transform  =
                'perspective(500px) translate3d(' + tx + 'px,' + ty + 'px,0) ' +
                'rotateX(' + rx + 'deg) rotateY(' + ry + 'deg) scale(1.06)';
        });

        btn.addEventListener('mouseleave', function () {
            btn.style.transition = 'transform 0.5s cubic-bezier(0.25,0.46,0.45,0.94), box-shadow 0.2s ease';
            btn.style.transform  = 'perspective(500px) translate3d(0,0,0) rotateX(0deg) rotateY(0deg) scale(1)';
            setTimeout(function () {
                btn.style.transition = '';
                btn.style.transform  = '';
            }, 500);
        });
    });
})();
</script>

<script>
/* ── Number Counters ──────────────────────────────────────── */
(function () {
    var counters = document.querySelectorAll('.counter');
    if (!counters.length) return;

    var started = new WeakSet();

    function animateCounter(el) {
        if (started.has(el)) return;
        started.add(el);

        var target   = parseInt(el.dataset.target, 10);
        var suffix   = el.dataset.suffix || '';
        var duration = 1600;
        var start    = null;

        function easeOutQuart(t) { return 1 - Math.pow(1 - t, 4); }

        function step(ts) {
            if (!start) start = ts;
            var progress = Math.min((ts - start) / duration, 1);
            var value    = Math.round(easeOutQuart(progress) * target);
            el.textContent = value + suffix;
            if (progress < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
    }

    var obs = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) animateCounter(entry.target);
        });
    }, { threshold: 0.4 });

    counters.forEach(function (el) { obs.observe(el); });
})();
</script>

<script>
/* ── Typewriter ───────────────────────────────────────────── */
(function () {
    var words       = ['Webentwicklung', 'Discord Bots', 'Webspace Hosting', 'Domains', 'Full-Stack Software', 'E-Commerce'];
    var el          = document.getElementById('tw-text');
    if (!el) return;

    var wordIdx     = 0;
    var charIdx     = 0;
    var deleting    = false;
    var TYPE_SPEED  = 80;
    var DEL_SPEED   = 45;
    var PAUSE       = 1800;

    function tick() {
        var word = words[wordIdx];
        if (!deleting) {
            charIdx++;
            el.textContent = word.slice(0, charIdx);
            if (charIdx === word.length) {
                deleting = true;
                setTimeout(tick, PAUSE);
                return;
            }
        } else {
            charIdx--;
            el.textContent = word.slice(0, charIdx);
            if (charIdx === 0) {
                deleting = false;
                wordIdx  = (wordIdx + 1) % words.length;
            }
        }
        setTimeout(tick, deleting ? DEL_SPEED : TYPE_SPEED);
    }

    setTimeout(tick, 900);
})();
</script>

<script>
/* ── Hero Canvas Particles ────────────────────────────────── */
(function () {
    var canvas  = document.getElementById('heroCanvas');
    if (!canvas) return;
    var ctx     = canvas.getContext('2d');
    var section = canvas.parentElement;
    var W, H, particles;

    var COUNT        = 55;
    var MAX_DIST     = 130;
    var PARTICLE_R   = 2.2;
    var COLOR        = 'rgba(255,255,255,';

    function resize() {
        W = canvas.width  = section.offsetWidth;
        H = canvas.height = section.offsetHeight;
    }

    function Particle() {
        this.x  = Math.random() * W;
        this.y  = Math.random() * H;
        this.vx = (Math.random() - 0.5) * 0.5;
        this.vy = (Math.random() - 0.5) * 0.5;
        this.r  = PARTICLE_R + Math.random() * 1.2;
    }

    function init() {
        resize();
        particles = Array.from({length: COUNT}, function () { return new Particle(); });
    }

    function draw() {
        ctx.clearRect(0, 0, W, H);

        // Draw connecting lines
        for (var i = 0; i < particles.length; i++) {
            for (var j = i + 1; j < particles.length; j++) {
                var dx   = particles[i].x - particles[j].x;
                var dy   = particles[i].y - particles[j].y;
                var dist = Math.sqrt(dx * dx + dy * dy);
                if (dist < MAX_DIST) {
                    var alpha = (1 - dist / MAX_DIST) * 0.35;
                    ctx.beginPath();
                    ctx.strokeStyle = COLOR + alpha + ')';
                    ctx.lineWidth   = 0.8;
                    ctx.moveTo(particles[i].x, particles[i].y);
                    ctx.lineTo(particles[j].x, particles[j].y);
                    ctx.stroke();
                }
            }
        }

        // Draw dots
        particles.forEach(function (p) {
            ctx.beginPath();
            ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
            ctx.fillStyle = COLOR + '0.6)';
            ctx.fill();
        });
    }

    function update() {
        particles.forEach(function (p) {
            p.x += p.vx;
            p.y += p.vy;
            if (p.x < 0 || p.x > W) p.vx *= -1;
            if (p.y < 0 || p.y > H) p.vy *= -1;
        });
    }

    function loop() {
        update();
        draw();
        requestAnimationFrame(loop);
    }

    window.addEventListener('resize', resize);
    init();
    loop();
})();
</script>

<style>
/* ── Hero blobs ───────────────────────────────────────────── */
.hero-blob {
    position: absolute;
    border-radius: 50%;
    filter: blur(60px);
    animation: blobFloat 12s ease-in-out infinite alternate;
    will-change: transform;
}
@keyframes blobFloat {
    0%   { transform: translate(0, 0)    scale(1);    }
    25%  { transform: translate(40px,-30px) scale(1.08); }
    50%  { transform: translate(-20px,50px) scale(0.95); }
    75%  { transform: translate(60px,20px) scale(1.05); }
    100% { transform: translate(-30px,-40px) scale(1.1); }
}

/* ── Scroll indicator ─────────────────────────────────────── */
.scroll-indicator {
    animation: scrollBounce 2.2s ease-in-out infinite;
}
@keyframes scrollBounce {
    0%, 100% { transform: translateX(-50%) translateY(0);   opacity: 0.4; }
    50%       { transform: translateX(-50%) translateY(7px); opacity: 0.85; }
}

/* ── Typewriter cursor ────────────────────────────────────── */
@keyframes twBlink { 0%, 100% { opacity: 1; } 50% { opacity: 0; } }
#tw-cursor { animation: twBlink 0.85s step-end infinite; }

/* ── Magnetic buttons ─────────────────────────────────────── */
.magnetic-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: background-color 0.2s ease, color 0.2s ease,
                border-color 0.2s ease, box-shadow 0.2s ease;
    will-change: transform;
}

/* ── Card shine / glare ───────────────────────────────────── */
.shine { position: relative; }
.shine::after {
    content: '';
    position: absolute;
    top: 0; left: -80%;
    width: 55%; height: 100%;
    background: linear-gradient(
        to right,
        rgba(255,255,255,0)    0%,
        rgba(255,255,255,0.22) 50%,
        rgba(255,255,255,0)    100%
    );
    transform: skewX(-18deg);
    transition: left 0.55s ease;
    pointer-events: none;
    z-index: 10;
}
.shine:hover::after { left: 125%; }

/* ── Scroll-Reveal ────────────────────────────────────────── */
[data-reveal] {
    opacity: 0;
    transform: translateY(32px);
    transition: opacity 0.65s ease, transform 0.65s ease;
}
[data-reveal].revealed {
    opacity: 1;
    transform: translateY(0);
}
</style>

<script>
(function () {
    var observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (!entry.isIntersecting) return;
            var delay = parseFloat(entry.target.dataset.revealDelay || 0) * 1000;
            setTimeout(function () {
                entry.target.classList.add('revealed');
            }, delay);
            observer.unobserve(entry.target);
        });
    }, { threshold: 0.12 });

    document.querySelectorAll('[data-reveal]').forEach(function (el) {
        observer.observe(el);
    });
})();
</script>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>
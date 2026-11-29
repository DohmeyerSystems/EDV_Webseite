<?php
$services = getServices();

// Get unique categories for the filter
$categories = [];
foreach ($services as $service) {
    if (!empty($service['category']) && !in_array($service['category'], $categories)) {
        $categories[] = $service['category'];
    }
}
sort($categories);

$pageTitle = t('services.page_title');
$pageDescription = t('services.page_description');

ob_start();
?>

<!-- Hero Section -->
<section class="hero-gradient text-white py-20 md:py-28 relative overflow-hidden">
    <!-- Decorative top gradient line -->
    <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-primary-500 via-primary-600 to-primary-700"></div>

    <canvas id="svCanvas" style="position:absolute;inset:0;width:100%;height:100%;z-index:1;pointer-events:none;"></canvas>

    <div class="sv-blob" style="width:480px;height:480px;top:-15%;right:-8%;background:radial-gradient(circle,rgba(255,255,255,.08),transparent 70%);animation-delay:0s;"></div>
    <div class="sv-blob" style="width:480px;height:480px;bottom:-15%;left:-8%;background:radial-gradient(circle,rgba(255,255,255,.06),transparent 70%);animation-delay:-6s;"></div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative" style="z-index:2;">
        <div class="text-center">
            <!-- Badge -->
            <div class="inline-flex items-center px-4 py-2 bg-white/10 backdrop-blur-sm rounded-full text-sm font-semibold mb-6 border border-white/20 shadow-lg">
                <svg class="w-4 h-4 mr-2 text-yellow-300" fill="currentColor" viewBox="0 0 20 20">
                    <path d="M3 4a1 1 0 011-1h12a1 1 0 011 1v2a1 1 0 01-1 1H4a1 1 0 01-1-1V4zM3 10a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H4a1 1 0 01-1-1v-6zM14 9a1 1 0 00-1 1v6a1 1 0 001 1h2a1 1 0 001-1v-6a1 1 0 00-1-1h-2z"></path>
                </svg>
                <?php echo t('services.hero_badge'); ?>
            </div>

            <h1 class="text-4xl md:text-5xl lg:text-6xl font-bold mb-6 leading-tight">
                <?php echo t('services.hero_title_1'); ?>
                <span class="block mt-2 bg-gradient-to-r from-yellow-300 via-yellow-200 to-yellow-300 bg-clip-text text-transparent">
                    <?php echo t('services.hero_title_2'); ?>
                </span>
            </h1>

            <div class="flex items-center justify-center gap-2 text-xl md:text-2xl font-semibold text-primary-200 mb-6" style="min-height:2.25rem;">
                <span>Wir entwickeln</span>
                <span id="sv-tw" class="text-white font-bold"></span><span id="sv-cursor"></span>
            </div>

            <p class="text-lg md:text-xl lg:text-2xl mb-8 text-gray-200 max-w-4xl mx-auto leading-relaxed">
                <?php echo t('services.hero_subtitle_1'); ?> <span class="font-semibold text-white"><?php echo t('services.hero_subtitle_2'); ?></span>.
                <?php echo t('services.hero_subtitle_3'); ?> <span class="text-yellow-300"><?php echo t('services.hero_subtitle_4'); ?></span>.
            </p>
        </div>
    </div>

    <div class="sv-scroll-indicator">
        <span></span><span></span><span></span>
    </div>

    <!-- Decorative bottom wave -->
    <div class="absolute bottom-0 left-0 right-0">
        <svg class="w-full h-12 md:h-16" viewBox="0 0 1440 120" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none">
            <path d="M0,64L48,69.3C96,75,192,85,288,80C384,75,480,53,576,48C672,43,768,53,864,58.7C960,64,1056,64,1152,58.7C1248,53,1344,43,1392,37.3L1440,32L1440,120L1392,120C1344,120,1248,120,1152,120C1056,120,960,120,864,120C768,120,672,120,576,120C480,120,384,120,288,120C192,120,96,120,48,120L0,120Z" fill="white" fill-opacity="1"></path>
        </svg>
    </div>
</section>

<!-- Services Grid -->
<section class="py-20 bg-gradient-to-b from-white via-gray-50 to-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

        <!-- Filter and Sort Controls -->
        <div class="mb-10 bg-white rounded-2xl shadow-lg p-6 border-2 border-gray-100">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
                <!-- Category Filter -->
                <div class="flex flex-col sm:flex-row sm:items-center gap-4">
                    <span class="text-sm font-bold text-gray-700 whitespace-nowrap"><?php echo t('services.filter_category'); ?></span>
                    <div class="flex flex-wrap gap-2" id="category-filters">
                        <button onclick="filterCategory('all')"
                                class="category-btn active px-4 py-2 rounded-full text-sm font-semibold transition-all duration-200 bg-primary-600 text-white"
                                data-category="all">
                            <?php echo t('services.filter_all'); ?>
                        </button>
                        <?php foreach ($categories as $category): ?>
                            <button onclick="filterCategory('<?php echo htmlspecialchars(addslashes($category)); ?>')"
                                    class="category-btn px-4 py-2 rounded-full text-sm font-semibold transition-all duration-200 bg-gray-100 text-gray-700 hover:bg-gray-200"
                                    data-category="<?php echo htmlspecialchars($category); ?>">
                                <?php echo htmlspecialchars($category); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Price Sort -->
                <div class="flex items-center gap-4">
                    <span class="text-sm font-bold text-gray-700 whitespace-nowrap"><?php echo t('services.filter_sort_price'); ?></span>
                    <div class="flex gap-2">
                        <button onclick="sortByPrice('asc')"
                                class="sort-btn px-4 py-2 rounded-full text-sm font-semibold transition-all duration-200 bg-gray-100 text-gray-700 hover:bg-gray-200 flex items-center gap-1"
                                data-sort="asc">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4h13M3 8h9m-9 4h6m4 0l4-4m0 0l4 4m-4-4v12"></path>
                            </svg>
                            <?php echo t('services.filter_sort_asc'); ?>
                        </button>
                        <button onclick="sortByPrice('desc')"
                                class="sort-btn px-4 py-2 rounded-full text-sm font-semibold transition-all duration-200 bg-gray-100 text-gray-700 hover:bg-gray-200 flex items-center gap-1"
                                data-sort="desc">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4h13M3 8h9m-9 4h9m5-4v12m0 0l-4-4m4 4l4-4"></path>
                            </svg>
                            <?php echo t('services.filter_sort_desc'); ?>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Results count -->
            <div class="mt-4 pt-4 border-t border-gray-100">
                <p class="text-sm text-gray-600">
                    <span id="results-count"><?php echo count($services); ?></span> <?php echo t('services.results_count', ['count' => '']); ?>
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-16" id="services-grid">
            <?php foreach ($services as $service): ?>
                <div class="service-card group bg-white rounded-2xl shadow-xl hover:shadow-2xl p-8 transition-all duration-300 transform hover:-translate-y-2 border-2 border-gray-100 hover:border-primary-200 relative overflow-hidden sv-shine"
                     data-category="<?php echo htmlspecialchars($service['category']); ?>"
                     data-price="<?php echo floatval($service['base_price']); ?>">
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
                            <div class="w-14 h-14 bg-gradient-to-br from-primary-100 to-primary-200 rounded-xl flex items-center justify-center transform group-hover:rotate-12 transition-transform duration-300 shadow-lg">
                                <svg class="w-7 h-7 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                                </svg>
                            </div>
                        </div>

                        <h3 class="text-2xl md:text-3xl font-bold text-gray-900 mb-4 group-hover:text-primary-700 transition-colors">
                            <?php echo htmlspecialchars($service['name']); ?>
                        </h3>

                        <p class="text-gray-600 mb-6 leading-relaxed text-lg">
                            <?php echo htmlspecialchars($service['description']); ?>
                        </p>

                        <?php if (!empty($service['features'])): ?>
                            <?php $features = json_decode($service['features'], true); ?>
                            <div class="mb-6">
                                <h4 class="font-bold text-gray-900 mb-4 flex items-center text-lg">
                                    <svg class="w-5 h-5 text-primary-600 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"></path>
                                    </svg>
                                    <?php echo t('services.features_title'); ?>
                                </h4>
                                <ul class="space-y-3">
                                    <?php foreach ($features as $feature): ?>
                                        <li class="flex items-start">
                                            <svg class="w-5 h-5 text-green-500 mr-3 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                            </svg>
                                            <span class="text-gray-700"><?php echo htmlspecialchars($feature); ?></span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <!-- Price and CTA -->
                        <div class="flex flex-col sm:flex-row items-center justify-between pt-6 border-t-2 border-gray-100 gap-4">
                            <div>
                                <p class="text-sm text-gray-500 mb-1"><?php echo t('services.price_from'); ?></p>
                                <span class="text-3xl md:text-4xl font-bold bg-gradient-to-r from-primary-600 to-primary-700 bg-clip-text text-transparent">
                                    <?php echo formatPrice($service['base_price']); ?>
                                </span>
                            </div>
                            <a href="/order?service=<?php echo $service['id']; ?>"
                               class="w-full sm:w-auto inline-flex items-center justify-center bg-gradient-to-r from-primary-600 to-primary-700 hover:from-primary-700 hover:to-primary-800 text-white px-8 py-4 rounded-xl font-bold text-lg transition-all duration-200 transform hover:scale-105 shadow-lg hover:shadow-xl">
                                <?php echo t('services.order_now'); ?>
                                <svg class="w-5 h-5 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"></path>
                                </svg>
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Counter Strip -->
<section class="py-16 bg-gradient-to-r from-primary-700 via-primary-800 to-primary-900 text-white">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-8 text-center">
            <div data-reveal>
                <div class="text-5xl font-extrabold mb-1">
                    <span class="sv-counter" data-target="50" data-suffix="+">50+</span>
                </div>
                <div class="text-primary-200 font-medium">Projekte geliefert</div>
            </div>
            <div data-reveal data-reveal-delay="0.1">
                <div class="text-5xl font-extrabold mb-1">
                    <span class="sv-counter" data-target="30" data-suffix="+">30+</span>
                </div>
                <div class="text-primary-200 font-medium">Stammkunden</div>
            </div>
            <div data-reveal data-reveal-delay="0.2">
                <div class="text-5xl font-extrabold mb-1">
                    <span class="sv-counter" data-target="12" data-suffix="">12</span>
                </div>
                <div class="text-primary-200 font-medium">Technologien im Einsatz</div>
            </div>
            <div data-reveal data-reveal-delay="0.3">
                <div class="text-5xl font-extrabold mb-1">
                    <span class="sv-counter" data-target="24" data-suffix="/7">24/7</span>
                </div>
                <div class="text-primary-200 font-medium">Erreichbar</div>
            </div>
        </div>
    </div>
</section>

<!-- Process Section -->
<section class="py-20 bg-gradient-to-b from-gray-50 via-white to-gray-50 relative overflow-hidden">
    <!-- Decorative elements -->
    <div class="absolute top-0 right-0 w-96 h-96 bg-primary-100 rounded-full blur-3xl opacity-20"></div>
    <div class="absolute bottom-0 left-0 w-96 h-96 bg-blue-100 rounded-full blur-3xl opacity-20"></div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <div class="text-center mb-16" data-reveal>
            <div class="inline-flex items-center px-4 py-2 bg-gradient-to-r from-primary-100 to-blue-100 rounded-full text-sm font-semibold text-primary-700 mb-4">
                <svg class="w-4 h-4 mr-2" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M6 2a1 1 0 00-1 1v1H4a2 2 0 00-2 2v10a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-1V3a1 1 0 10-2 0v1H7V3a1 1 0 00-1-1zm0 5a1 1 0 000 2h8a1 1 0 100-2H6z" clip-rule="evenodd"></path>
                </svg>
                <?php echo t('services.process_badge'); ?>
            </div>
            <h2 class="text-4xl md:text-5xl font-bold text-gray-900 mb-4">
                <?php echo t('services.process_title_1'); ?> <span class="bg-gradient-to-r from-primary-600 to-primary-700 bg-clip-text text-transparent"><?php echo t('services.process_title_2'); ?></span>
            </h2>
            <p class="text-xl text-gray-600 max-w-3xl mx-auto">
                <?php echo t('services.process_subtitle'); ?>
            </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-8">
            <?php
            $process_steps = [
                [
                    'number' => '1',
                    'title' => t('services.process_step1_title'),
                    'description' => t('services.process_step1_desc'),
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"></path>',
                    'color' => 'from-blue-500 to-blue-700'
                ],
                [
                    'number' => '2',
                    'title' => t('services.process_step2_title'),
                    'description' => t('services.process_step2_desc'),
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"></path>',
                    'color' => 'from-yellow-500 to-yellow-700'
                ],
                [
                    'number' => '3',
                    'title' => t('services.process_step3_title'),
                    'description' => t('services.process_step3_desc'),
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"></path>',
                    'color' => 'from-green-500 to-green-700'
                ],
                [
                    'number' => '4',
                    'title' => t('services.process_step4_title'),
                    'description' => t('services.process_step4_desc'),
                    'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192L5.636 18.364M12 12h.01M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0"></path>',
                    'color' => 'from-purple-500 to-purple-700'
                ]
            ];
            ?>

            <?php foreach ($process_steps as $si => $step): ?>
                <div class="group text-center" data-reveal data-reveal-delay="<?= $si * 0.1 ?>">
                    <div class="relative mb-6">
                        <div class="w-20 h-20 bg-gradient-to-br <?php echo $step['color']; ?> rounded-2xl flex items-center justify-center mx-auto transform group-hover:scale-110 group-hover:rotate-6 transition-all duration-300 shadow-xl">
                            <svg class="w-10 h-10 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <?php echo $step['icon']; ?>
                            </svg>
                        </div>
                        <div class="absolute -top-2 -right-2 w-8 h-8 bg-white rounded-full flex items-center justify-center shadow-lg border-2 border-primary-200">
                            <span class="text-sm font-bold text-primary-600"><?php echo $step['number']; ?></span>
                        </div>
                    </div>
                    <h3 class="text-xl font-bold text-gray-900 mb-3 group-hover:text-primary-600 transition-colors"><?php echo $step['title']; ?></h3>
                    <p class="text-gray-600 leading-relaxed"><?php echo $step['description']; ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Technologies Section -->
<section class="py-20 bg-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-16" data-reveal>
            <div class="inline-flex items-center px-4 py-2 bg-primary-100 rounded-full text-sm font-semibold text-primary-700 mb-4">
                <svg class="w-4 h-4 mr-2" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M12.316 3.051a1 1 0 01.633 1.265l-4 12a1 1 0 11-1.898-.632l4-12a1 1 0 011.265-.633zM5.707 6.293a1 1 0 010 1.414L3.414 10l2.293 2.293a1 1 0 11-1.414 1.414l-3-3a1 1 0 010-1.414l3-3a1 1 0 011.414 0zm8.586 0a1 1 0 011.414 0l3 3a1 1 0 010 1.414l-3 3a1 1 0 11-1.414-1.414L16.586 10l-2.293-2.293a1 1 0 010-1.414z" clip-rule="evenodd"></path>
                </svg>
                <?php echo t('services.tech_badge'); ?>
            </div>
            <h2 class="text-4xl md:text-5xl font-bold text-gray-900 mb-4">
                <?php echo t('services.tech_title_1'); ?> <span class="bg-gradient-to-r from-primary-600 to-primary-700 bg-clip-text text-transparent"><?php echo t('services.tech_title_2'); ?></span>
            </h2>
            <p class="text-xl text-gray-600 max-w-3xl mx-auto">
                <?php echo t('services.tech_subtitle'); ?>
            </p>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-6">
            <?php
            $technologies = [
                ['name' => 'PHP', 'icon' => '🐘', 'color' => 'from-purple-500 to-purple-700'],
                ['name' => 'JavaScript', 'icon' => '⚡', 'color' => 'from-yellow-500 to-yellow-700'],
                ['name' => 'React', 'icon' => '⚛️', 'color' => 'from-blue-500 to-blue-700'],
                ['name' => 'MySQL', 'icon' => '🗄️', 'color' => 'from-blue-600 to-blue-800'],
                ['name' => 'Java', 'icon' => '☕', 'color' => 'from-red-500 to-red-700'],
                ['name' => 'Node.js', 'icon' => '🟢', 'color' => 'from-green-500 to-green-700'],
                ['name' => 'Docker', 'icon' => '🐳', 'color' => 'from-blue-400 to-blue-600'],
                ['name' => 'AWS', 'icon' => '☁️', 'color' => 'from-orange-500 to-orange-700'],
                ['name' => 'Git', 'icon' => '📝', 'color' => 'from-red-600 to-red-800'],
                ['name' => 'Linux', 'icon' => '🐧', 'color' => 'from-gray-700 to-gray-900'],
                ['name' => 'Nginx', 'icon' => '🚀', 'color' => 'from-green-600 to-green-800'],
                ['name' => 'Redis', 'icon' => '🔴', 'color' => 'from-red-500 to-red-700']
            ];
            ?>

            <?php foreach ($technologies as $ti => $tech): ?>
                <div class="group" data-reveal data-reveal-delay="<?= ($ti % 6) * 0.07 ?>">
                    <div class="bg-white rounded-2xl shadow-lg hover:shadow-xl p-6 text-center transition-all duration-300 transform hover:-translate-y-2 border-2 border-gray-100 hover:border-primary-200 sv-shine overflow-hidden">
                        <div class="text-4xl mb-3 transform group-hover:scale-125 transition-transform duration-300"><?php echo $tech['icon']; ?></div>
                        <div class="text-sm font-bold text-gray-900"><?php echo $tech['name']; ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- FAQ Section -->
<section class="py-20 bg-gradient-to-b from-gray-50 to-white">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-16" data-reveal>
            <div class="inline-flex items-center px-4 py-2 bg-primary-100 rounded-full text-sm font-semibold text-primary-700 mb-4">
                <svg class="w-4 h-4 mr-2" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-8-3a1 1 0 00-.867.5 1 1 0 11-1.731-1A3 3 0 0113 8a3.001 3.001 0 01-2 2.83V11a1 1 0 11-2 0v-1a1 1 0 011-1 1 1 0 100-2zm0 8a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd"></path>
                </svg>
                <?php echo t('services.faq_badge'); ?>
            </div>
            <h2 class="text-4xl md:text-5xl font-bold text-gray-900 mb-4">
                <span class="bg-gradient-to-r from-primary-600 to-primary-700 bg-clip-text text-transparent"><?php echo t('services.faq_title'); ?></span>
            </h2>
            <p class="text-xl text-gray-600">
                <?php echo t('services.faq_subtitle'); ?>
            </p>
        </div>

        <div class="space-y-4">
            <?php
            $faqs = [
                [
                    'question' => t('services.faq_q1'),
                    'answer' => t('services.faq_a1')
                ],
                [
                    'question' => t('services.faq_q2'),
                    'answer' => t('services.faq_a2')
                ],
                [
                    'question' => t('services.faq_q3'),
                    'answer' => t('services.faq_a3')
                ],
                [
                    'question' => t('services.faq_q4'),
                    'answer' => t('services.faq_a4')
                ]
            ];
            ?>

            <?php foreach ($faqs as $index => $faq): ?>
                <div class="bg-white rounded-2xl shadow-lg hover:shadow-xl transition-all duration-300 border-2 border-gray-100 hover:border-primary-200 overflow-hidden" data-reveal data-reveal-delay="<?= $index * 0.1 ?>">
                    <button onclick="toggleFAQ(<?php echo $index; ?>)" class="w-full text-left p-6 focus:outline-none group">
                        <div class="flex items-center justify-between">
                            <h3 class="text-lg font-bold text-gray-900 group-hover:text-primary-600 transition-colors pr-8">
                                <?php echo $faq['question']; ?>
                            </h3>
                            <svg class="w-6 h-6 text-primary-600 transform transition-transform duration-300 flex-shrink-0" id="faq-icon-<?php echo $index; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                            </svg>
                        </div>
                    </button>
                    <div id="faq-content-<?php echo $index; ?>" class="hidden">
                        <div class="px-6 pb-6 text-gray-600 leading-relaxed">
                            <?php echo $faq['answer']; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- CTA Section -->
<section class="relative py-24 bg-gradient-to-br from-gray-900 via-primary-900 to-gray-900 text-white overflow-hidden">
    <!-- Decorative gradient line -->
    <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-primary-500 via-primary-600 to-primary-700"></div>

    <div class="sv-blob" style="width:380px;height:380px;top:0%;left:25%;background:radial-gradient(circle,rgba(255,255,255,.07),transparent 70%);animation-delay:-3s;"></div>
    <div class="sv-blob" style="width:380px;height:380px;bottom:0%;right:25%;background:radial-gradient(circle,rgba(147,197,253,.12),transparent 70%);animation-delay:-8s;"></div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <div class="text-center">
            <!-- Badge -->
            <div class="inline-flex items-center px-4 py-2 bg-white/10 backdrop-blur-sm rounded-full text-sm font-semibold mb-6 border border-white/20" data-reveal>
                <svg class="w-4 h-4 mr-2 text-yellow-300" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M11.3 1.046A1 1 0 0112 2v5h4a1 1 0 01.82 1.573l-7 10A1 1 0 018 18v-5H4a1 1 0 01-.82-1.573l7-10a1 1 0 011.12-.38z" clip-rule="evenodd"></path>
                </svg>
                <?php echo t('services.cta_badge'); ?>
            </div>

            <h2 class="text-4xl md:text-5xl lg:text-6xl font-bold mb-6" data-reveal data-reveal-delay="0.1">
                <?php echo t('services.cta_title_1'); ?>
                <span class="block mt-2 bg-gradient-to-r from-yellow-300 via-yellow-200 to-yellow-300 bg-clip-text text-transparent">
                    <?php echo t('services.cta_title_2'); ?>
                </span>
            </h2>

            <p class="text-xl md:text-2xl mb-10 text-gray-200 max-w-3xl mx-auto leading-relaxed" data-reveal data-reveal-delay="0.2">
                <?php echo t('services.cta_subtitle_1'); ?> <span class="font-semibold text-white"><?php echo t('services.cta_subtitle_2'); ?></span>
                <?php echo t('services.cta_subtitle_3'); ?> <span class="text-yellow-300"><?php echo t('services.cta_subtitle_4'); ?></span>.
            </p>

            <div class="flex flex-col sm:flex-row gap-6 justify-center items-center" data-reveal data-reveal-delay="0.3">
                <a href="/order" class="sv-mag group inline-flex items-center justify-center bg-white text-primary-700 px-10 py-5 rounded-xl font-bold text-lg hover:bg-gray-100 shadow-2xl">
                    <svg class="w-6 h-6 mr-2 group-hover:rotate-12 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                    </svg>
                    <?php echo t('services.cta_start_project'); ?>
                </a>
                <a href="mailto:<?php echo SITE_EMAIL; ?>" class="sv-mag group inline-flex items-center justify-center border-2 border-white/80 text-white px-10 py-5 rounded-xl font-bold text-lg hover:bg-white hover:text-primary-700 shadow-xl backdrop-blur-sm">
                    <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                    </svg>
                    <?php echo t('services.cta_request_consultation'); ?>
                    <svg class="w-5 h-5 ml-2 group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"></path>
                    </svg>
                </a>
            </div>
        </div>
    </div>

    <!-- Decorative bottom gradient -->
    <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-primary-700 via-primary-500 to-primary-700"></div>
</section>

<style>
[data-reveal]{opacity:0;transform:translateY(30px);transition:opacity .6s ease,transform .6s ease;}
[data-reveal].revealed{opacity:1;transform:none;}
#sv-cursor{display:inline-block;width:2px;height:1.2em;background:white;vertical-align:middle;margin-left:2px;animation:svBlink .8s step-end infinite;}
@keyframes svBlink{0%,100%{opacity:1;}50%{opacity:0;}}
.sv-blob{position:absolute;border-radius:50%;filter:blur(80px);animation:svBlobFloat 14s ease-in-out infinite alternate;pointer-events:none;}
@keyframes svBlobFloat{from{transform:translateY(0) scale(1);}to{transform:translateY(-30px) scale(1.08);}}
.sv-scroll-indicator{position:absolute;bottom:80px;left:50%;transform:translateX(-50%);display:flex;flex-direction:column;align-items:center;gap:6px;z-index:2;}
.sv-scroll-indicator span{display:block;width:8px;height:8px;border-radius:50%;background:rgba(255,255,255,.6);animation:svScrollBounce 1.4s ease-in-out infinite;}
.sv-scroll-indicator span:nth-child(2){animation-delay:.2s;}
.sv-scroll-indicator span:nth-child(3){animation-delay:.4s;}
@keyframes svScrollBounce{0%,100%{opacity:.3;transform:translateY(0);}50%{opacity:1;transform:translateY(6px);}}
.sv-shine{position:relative;overflow:hidden;}
.sv-shine::after{content:'';position:absolute;top:-50%;left:-75%;width:50%;height:200%;background:linear-gradient(120deg,rgba(255,255,255,0) 0%,rgba(255,255,255,.15) 50%,rgba(255,255,255,0) 100%);transform:skewX(-20deg);transition:left .55s ease;pointer-events:none;}
.sv-shine:hover::after{left:125%;}
.sv-mag{display:inline-flex;align-items:center;transform-style:preserve-3d;will-change:transform;}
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
    const canvas = document.getElementById('svCanvas');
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
    const twEl = document.getElementById('sv-tw');
    if(twEl){
        const words = ['Webentwicklung','E-Commerce','Discord Bots','Webspace','Full-Stack','Software, die läuft.'];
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
    document.querySelectorAll('.sv-counter').forEach(el=>counterObs.observe(el));

    /* ---------- magnetic buttons ---------- */
    document.querySelectorAll('.sv-mag').forEach(btn=>{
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

<script>
function toggleFAQ(index) {
    const content = document.getElementById('faq-content-' + index);
    const icon = document.getElementById('faq-icon-' + index);

    if (content.classList.contains('hidden')) {
        content.classList.remove('hidden');
        icon.style.transform = 'rotate(180deg)';
    } else {
        content.classList.add('hidden');
        icon.style.transform = 'rotate(0deg)';
    }
}

// Service filtering and sorting
let currentCategory = 'all';
let currentSort = null;

function filterCategory(category) {
    currentCategory = category;

    // Update button states
    document.querySelectorAll('.category-btn').forEach(btn => {
        if (btn.dataset.category === category) {
            btn.classList.remove('bg-gray-100', 'text-gray-700', 'hover:bg-gray-200');
            btn.classList.add('bg-primary-600', 'text-white', 'active');
        } else {
            btn.classList.add('bg-gray-100', 'text-gray-700', 'hover:bg-gray-200');
            btn.classList.remove('bg-primary-600', 'text-white', 'active');
        }
    });

    applyFiltersAndSort();
}

function sortByPrice(direction) {
    currentSort = direction;

    // Update button states
    document.querySelectorAll('.sort-btn').forEach(btn => {
        if (btn.dataset.sort === direction) {
            btn.classList.remove('bg-gray-100', 'text-gray-700', 'hover:bg-gray-200');
            btn.classList.add('bg-primary-600', 'text-white', 'active');
        } else {
            btn.classList.add('bg-gray-100', 'text-gray-700', 'hover:bg-gray-200');
            btn.classList.remove('bg-primary-600', 'text-white', 'active');
        }
    });

    applyFiltersAndSort();
}

function applyFiltersAndSort() {
    const grid = document.getElementById('services-grid');
    const cards = Array.from(grid.querySelectorAll('.service-card'));

    // Filter cards
    let visibleCount = 0;
    cards.forEach(card => {
        const cardCategory = card.dataset.category;
        const show = currentCategory === 'all' || cardCategory === currentCategory;

        if (show) {
            card.classList.remove('hidden');
            visibleCount++;
        } else {
            card.classList.add('hidden');
        }
    });

    // Sort visible cards
    if (currentSort) {
        const visibleCards = cards.filter(card => !card.classList.contains('hidden'));

        visibleCards.sort((a, b) => {
            const priceA = parseFloat(a.dataset.price);
            const priceB = parseFloat(b.dataset.price);

            if (currentSort === 'asc') {
                return priceA - priceB;
            } else {
                return priceB - priceA;
            }
        });

        // Reorder in DOM
        visibleCards.forEach(card => {
            grid.appendChild(card);
        });

        // Move hidden cards to end
        cards.filter(card => card.classList.contains('hidden')).forEach(card => {
            grid.appendChild(card);
        });
    }

    // Update results count
    document.getElementById('results-count').textContent = visibleCount;
}
</script>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>
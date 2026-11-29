<?php
$db = getDB();

// Get all active jobs
$jobs = $db->fetchAll("
    SELECT * FROM jobs
    WHERE is_active = 1
    AND (published_at IS NULL OR published_at <= NOW())
    AND (expires_at IS NULL OR expires_at > NOW())
    ORDER BY is_featured DESC, published_at DESC
");

// Get unique departments for filter
$departments = [];
foreach ($jobs as $job) {
    if (!empty($job['department']) && !in_array($job['department'], $departments)) {
        $departments[] = $job['department'];
    }
}
sort($departments);

// Employment type labels - now using translations
$employmentLabels = [
    'full_time' => t('jobs.employment_full_time'),
    'part_time' => t('jobs.employment_part_time'),
    'freelance' => t('jobs.employment_freelance'),
    'internship' => t('jobs.employment_internship'),
    'mini_job' => t('jobs.employment_mini_job')
];

// Salary type labels
$salaryTypeLabels = [
    'hourly' => t('jobs.salary_hourly'),
    'monthly' => t('jobs.salary_monthly'),
    'yearly' => t('jobs.salary_yearly'),
    'project' => t('jobs.salary_project')
];

$pageTitle = t('jobs.page_title');
$pageDescription = t('jobs.page_description');

ob_start();
?>

<!-- Hero Section -->
<section class="hero-gradient text-white py-20 md:py-28 relative overflow-hidden">
    <canvas id="jbCanvas"></canvas>
    <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-primary-500 via-primary-600 to-primary-700"></div>

    <div class="absolute inset-0 overflow-hidden opacity-10">
        <div class="absolute -top-1/2 -right-1/2 w-full h-full bg-gradient-to-br from-primary-400 to-transparent rounded-full blur-3xl jb-blob-1"></div>
        <div class="absolute -bottom-1/2 -left-1/2 w-full h-full bg-gradient-to-tr from-primary-600 to-transparent rounded-full blur-3xl jb-blob-2"></div>
    </div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <div class="text-center">
            <div class="inline-flex items-center px-4 py-2 bg-white/10 backdrop-blur-sm rounded-full text-sm font-semibold mb-6 border border-white/20 shadow-lg">
                <svg class="w-4 h-4 mr-2 text-yellow-300" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M6 6V5a3 3 0 013-3h2a3 3 0 013 3v1h2a2 2 0 012 2v3.57A22.952 22.952 0 0110 13a22.95 22.95 0 01-8-1.43V8a2 2 0 012-2h2zm2-1a1 1 0 011-1h2a1 1 0 011 1v1H8V5zm1 5a1 1 0 011-1h.01a1 1 0 110 2H10a1 1 0 01-1-1z" clip-rule="evenodd"></path>
                    <path d="M2 13.692V16a2 2 0 002 2h12a2 2 0 002-2v-2.308A24.974 24.974 0 0110 15c-2.796 0-5.487-.46-8-1.308z"></path>
                </svg>
                <?php echo t('jobs.hero_badge'); ?>
            </div>

            <h1 class="text-4xl md:text-5xl lg:text-6xl font-bold mb-6 leading-tight">
                <?php echo t('jobs.hero_title_1'); ?>
                <span class="block mt-2 bg-gradient-to-r from-yellow-300 via-yellow-200 to-yellow-300 bg-clip-text text-transparent">
                    <?php echo t('jobs.hero_title_2'); ?>
                </span>
            </h1>

            <div class="text-xl md:text-2xl font-semibold mb-4 text-white/90">
                Wir suchen <span id="jb-tw" class="text-yellow-300 font-bold"></span><span id="jb-cursor" class="text-yellow-300 font-bold">|</span>
            </div>

            <p class="text-lg md:text-xl lg:text-2xl mb-8 text-gray-200 max-w-4xl mx-auto leading-relaxed">
                <?php echo t('jobs.hero_subtitle_1'); ?> <span class="text-yellow-300"><?php echo t('jobs.hero_subtitle_2'); ?></span>.
            </p>

            <div class="flex justify-center items-center gap-4 text-sm">
                <div class="flex items-center bg-white/10 px-4 py-2 rounded-lg">
                    <svg class="w-5 h-5 mr-2 text-green-400" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                    </svg>
                    <span><?php echo t('jobs.open_positions', ['count' => count($jobs)]); ?></span>
                </div>
                <div class="flex items-center bg-white/10 px-4 py-2 rounded-lg">
                    <svg class="w-5 h-5 mr-2 text-blue-400" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd"></path>
                    </svg>
                    <span><?php echo t('jobs.remote_friendly'); ?></span>
                </div>
            </div>
        </div>
    </div>

    <div class="absolute flex flex-col items-center gap-1" style="bottom:80px;left:50%;transform:translateX(-50%)">
        <div class="jb-scroll-dot"></div>
        <div class="jb-scroll-dot"></div>
        <div class="jb-scroll-dot"></div>
    </div>

    <div class="absolute bottom-0 left-0 right-0">
        <svg class="w-full h-12 md:h-16" viewBox="0 0 1440 120" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none">
            <path d="M0,64L48,69.3C96,75,192,85,288,80C384,75,480,53,576,48C672,43,768,53,864,58.7C960,64,1056,64,1152,58.7C1248,53,1344,43,1392,37.3L1440,32L1440,120L1392,120C1344,120,1248,120,1152,120C1056,120,960,120,864,120C768,120,672,120,576,120C480,120,384,120,288,120C192,120,96,120,48,120L0,120Z" fill="white" fill-opacity="1"></path>
        </svg>
    </div>
</section>

<!-- Jobs Section -->
<section class="py-20 bg-gradient-to-b from-white via-gray-50 to-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

        <?php if (empty($jobs)): ?>
            <!-- No Jobs Message -->
            <div class="text-center py-16">
                <div class="w-24 h-24 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-6">
                    <svg class="w-12 h-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                    </svg>
                </div>
                <h2 class="text-2xl font-bold text-gray-900 mb-4"><?php echo t('jobs.no_jobs_title'); ?></h2>
                <p class="text-gray-600 max-w-lg mx-auto mb-8">
                    <?php echo t('jobs.no_jobs_text'); ?>
                </p>
                <a href="mailto:<?php echo SITE_EMAIL; ?>?subject=Initiativbewerbung"
                   class="inline-flex items-center bg-primary-600 text-white px-6 py-3 rounded-xl font-bold hover:bg-primary-700 transition-colors">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                    </svg>
                    <?php echo t('jobs.send_initiative'); ?>
                </a>
            </div>
        <?php else: ?>
            <!-- Filter Controls -->
            <?php if (count($departments) > 1): ?>
            <div class="mb-10 bg-white rounded-2xl shadow-lg p-6 border-2 border-gray-100">
                <div class="flex flex-col sm:flex-row sm:items-center gap-4">
                    <span class="text-sm font-bold text-gray-700 whitespace-nowrap"><?php echo t('jobs.filter_department'); ?></span>
                    <div class="flex flex-wrap gap-2" id="department-filters">
                        <button onclick="filterJobs('all')"
                                class="department-btn active px-4 py-2 rounded-full text-sm font-semibold transition-all duration-200 bg-primary-600 text-white"
                                data-department="all">
                            <?php echo t('jobs.filter_all'); ?>
                        </button>
                        <?php foreach ($departments as $dept): ?>
                            <button onclick="filterJobs('<?php echo htmlspecialchars(addslashes($dept)); ?>')"
                                    class="department-btn px-4 py-2 rounded-full text-sm font-semibold transition-all duration-200 bg-gray-100 text-gray-700 hover:bg-gray-200"
                                    data-department="<?php echo htmlspecialchars($dept); ?>">
                                <?php echo htmlspecialchars($dept); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Jobs List -->
            <div class="space-y-6" id="jobs-list">
                <?php foreach ($jobs as $ji => $job): ?>
                    <div class="job-card bg-white rounded-2xl shadow-lg hover:shadow-xl p-6 md:p-8 transition-all duration-300 border-2 border-gray-100 hover:border-primary-200 overflow-hidden jb-shine <?php echo $job['is_featured'] ? 'ring-2 ring-yellow-400' : ''; ?>" data-reveal data-reveal-delay="<?= $ji * 0.08 ?>"
                         data-department="<?php echo htmlspecialchars($job['department']); ?>">

                        <?php if ($job['is_featured']): ?>
                            <div class="mb-4">
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-yellow-100 text-yellow-800">
                                    <svg class="w-3 h-3 mr-1" fill="currentColor" viewBox="0 0 20 20">
                                        <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"></path>
                                    </svg>
                                    <?php echo t('jobs.featured'); ?>
                                </span>
                            </div>
                        <?php endif; ?>

                        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
                            <div class="flex-1">
                                <h2 class="text-xl md:text-2xl font-bold text-gray-900 mb-3 group-hover:text-primary-600">
                                    <?php echo htmlspecialchars($job['title']); ?>
                                </h2>

                                <div class="flex flex-wrap gap-3 mb-4">
                                    <?php if (!empty($job['department'])): ?>
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-800">
                                            <svg class="w-3 h-3 mr-1" fill="currentColor" viewBox="0 0 20 20">
                                                <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h8a2 2 0 012 2v12a1 1 0 110 2h-3a1 1 0 01-1-1v-2a1 1 0 00-1-1H9a1 1 0 00-1 1v2a1 1 0 01-1 1H4a1 1 0 110-2V4zm3 1h2v2H7V5zm2 4H7v2h2V9zm2-4h2v2h-2V5zm2 4h-2v2h2V9z" clip-rule="evenodd"></path>
                                            </svg>
                                            <?php echo htmlspecialchars($job['department']); ?>
                                        </span>
                                    <?php endif; ?>

                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800">
                                        <svg class="w-3 h-3 mr-1" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd"></path>
                                        </svg>
                                        <?php echo htmlspecialchars($job['location']); ?>
                                    </span>

                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-purple-100 text-purple-800">
                                        <svg class="w-3 h-3 mr-1" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z" clip-rule="evenodd"></path>
                                        </svg>
                                        <?php echo $employmentLabels[$job['employment_type']] ?? $job['employment_type']; ?>
                                    </span>

                                    <?php if (!empty($job['salary_min']) || !empty($job['salary_max'])): ?>
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-yellow-100 text-yellow-800">
                                            <svg class="w-3 h-3 mr-1" fill="currentColor" viewBox="0 0 20 20">
                                                <path d="M8.433 7.418c.155-.103.346-.196.567-.267v1.698a2.305 2.305 0 01-.567-.267C8.07 8.34 8 8.114 8 8c0-.114.07-.34.433-.582zM11 12.849v-1.698c.22.071.412.164.567.267.364.243.433.468.433.582 0 .114-.07.34-.433.582a2.305 2.305 0 01-.567.267z"></path>
                                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-13a1 1 0 10-2 0v.092a4.535 4.535 0 00-1.676.662C6.602 6.234 6 7.009 6 8c0 .99.602 1.765 1.324 2.246.48.32 1.054.545 1.676.662v1.941c-.391-.127-.68-.317-.843-.504a1 1 0 10-1.51 1.31c.562.649 1.413 1.076 2.353 1.253V15a1 1 0 102 0v-.092a4.535 4.535 0 001.676-.662C13.398 13.766 14 12.991 14 12c0-.99-.602-1.765-1.324-2.246A4.535 4.535 0 0011 9.092V7.151c.391.127.68.317.843.504a1 1 0 101.511-1.31c-.563-.649-1.413-1.076-2.354-1.253V5z" clip-rule="evenodd"></path>
                                            </svg>
                                            <?php
                                            $salaryText = '';
                                            if (!empty($job['salary_min']) && !empty($job['salary_max'])) {
                                                $salaryText = number_format($job['salary_min'], 0, ',', '.') . ' - ' . number_format($job['salary_max'], 0, ',', '.') . '€';
                                            } elseif (!empty($job['salary_min'])) {
                                                $salaryText = t('jobs.salary_from') . ' ' . number_format($job['salary_min'], 0, ',', '.') . '€';
                                            } elseif (!empty($job['salary_max'])) {
                                                $salaryText = t('jobs.salary_up_to') . ' ' . number_format($job['salary_max'], 0, ',', '.') . '€';
                                            }
                                            echo $salaryText . ($salaryTypeLabels[$job['salary_type']] ?? '');
                                            ?>
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <p class="text-gray-600 leading-relaxed">
                                    <?php echo htmlspecialchars(mb_substr(strip_tags($job['description']), 0, 200)) . '...'; ?>
                                </p>
                            </div>

                            <div class="flex-shrink-0">
                                <a href="/jobs/<?php echo htmlspecialchars($job['slug']); ?>"
                                   class="inline-flex items-center justify-center bg-gradient-to-r from-primary-600 to-primary-700 hover:from-primary-700 hover:to-primary-800 text-white px-6 py-3 rounded-xl font-bold transition-all duration-200 transform hover:scale-105 shadow-lg">
                                    <?php echo t('jobs.view_details'); ?>
                                    <svg class="w-5 h-5 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"></path>
                                    </svg>
                                </a>
                            </div>
                        </div>

                        <?php if (!empty($job['published_at'])): ?>
                            <div class="mt-4 pt-4 border-t border-gray-100 text-sm text-gray-500">
                                <?php echo t('jobs.published_on'); ?> <?php echo date('d.m.Y', strtotime($job['published_at'])); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Counter Strip -->
        <div class="mt-16 jb-counter-strip rounded-2xl p-8 grid grid-cols-2 md:grid-cols-4 gap-6 text-white text-center">
            <div data-reveal>
                <div class="jb-counter-val text-4xl font-bold" data-target="<?= count($jobs) ?>" data-suffix="+">0</div>
                <div class="text-sm mt-1 text-blue-200">Offene Stellen</div>
            </div>
            <div data-reveal data-reveal-delay="0.1">
                <div class="jb-counter-val text-4xl font-bold" data-target="100" data-suffix="%">100%</div>
                <div class="text-sm mt-1 text-blue-200">Remote-Option</div>
            </div>
            <div data-reveal data-reveal-delay="0.2">
                <div class="jb-counter-val text-4xl font-bold" data-target="5" data-suffix="+">5+</div>
                <div class="text-sm mt-1 text-blue-200">Jahre Erfahrung</div>
            </div>
            <div data-reveal data-reveal-delay="0.3">
                <div class="jb-counter-val text-4xl font-bold" data-target="50" data-suffix="+">50+</div>
                <div class="text-sm mt-1 text-blue-200">Kundenprojekte</div>
            </div>
        </div>

        <!-- Initiative Application CTA -->
        <div class="mt-16 bg-gradient-to-br from-primary-600 to-primary-800 rounded-3xl p-8 md:p-12 text-center text-white relative overflow-hidden">
            <div class="absolute inset-0 opacity-10">
                <div class="absolute top-0 left-1/4 w-64 h-64 bg-white rounded-full blur-3xl"></div>
                <div class="absolute bottom-0 right-1/4 w-64 h-64 bg-white rounded-full blur-3xl"></div>
            </div>

            <div class="relative z-10">
                <h2 class="text-2xl md:text-3xl font-bold mb-4" data-reveal><?php echo t('jobs.cta_title'); ?></h2>
                <p class="text-lg text-primary-100 mb-8 max-w-2xl mx-auto" data-reveal data-reveal-delay="0.1">
                    <?php echo t('jobs.cta_subtitle'); ?>
                </p>
                <a href="mailto:<?php echo SITE_EMAIL; ?>?subject=Initiativbewerbung"
                   class="inline-flex items-center bg-white text-primary-700 px-8 py-4 rounded-xl font-bold text-lg hover:bg-gray-100 shadow-xl jb-mag" data-reveal data-reveal-delay="0.2">
                    <svg class="w-6 h-6 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                    </svg>
                    <?php echo t('jobs.send_initiative'); ?>
                </a>
            </div>
        </div>
    </div>
</section>

<style>
/* Step 1: Scroll-reveal */
[data-reveal]{opacity:0;transform:translateY(30px);transition:opacity .6s ease,transform .6s ease}
[data-reveal].revealed{opacity:1;transform:none}
/* Step 2: Canvas */
#jbCanvas{position:absolute;inset:0;width:100%;height:100%;pointer-events:none}
/* Step 3: Typewriter cursor */
#jb-cursor{animation:jb-blink .7s step-end infinite}
@keyframes jb-blink{50%{opacity:0}}
/* Step 4: Blobs */
.jb-blob-1{animation:jb-float1 8s ease-in-out infinite alternate}
.jb-blob-2{animation:jb-float2 10s ease-in-out infinite alternate}
@keyframes jb-float1{from{transform:translate(0,0) scale(1)}to{transform:translate(-30px,20px) scale(1.1)}}
@keyframes jb-float2{from{transform:translate(0,0) scale(1)}to{transform:translate(30px,-20px) scale(1.15)}}
/* Step 4: Scroll indicator */
.jb-scroll-dot{width:8px;height:8px;background:rgba(255,255,255,.7);border-radius:50%;animation:jb-bounce 1.2s ease-in-out infinite}
.jb-scroll-dot:nth-child(2){animation-delay:.2s}
.jb-scroll-dot:nth-child(3){animation-delay:.4s}
@keyframes jb-bounce{0%,100%{transform:translateY(0);opacity:.7}50%{transform:translateY(-8px);opacity:1}}
/* Step 5: Counter strip */
.jb-counter-strip{background:linear-gradient(135deg,#1d4ed8,#1e40af)}
/* Step 6: Card shine */
.jb-shine{position:relative}
.jb-shine::after{content:'';position:absolute;top:0;left:-75%;width:50%;height:100%;background:linear-gradient(120deg,transparent,rgba(255,255,255,.25),transparent);transform:skewX(-20deg);transition:none;pointer-events:none}
.jb-shine:hover::after{left:125%;transition:left .6s ease}
/* Step 7: Magnetic button */
.jb-mag{transition:transform .3s cubic-bezier(.34,1.56,.64,1),box-shadow .3s ease;will-change:transform}
</style>

<script>
(function(){
  // Step 1: IntersectionObserver scroll-reveal
  var obs=new IntersectionObserver(function(entries){
    entries.forEach(function(e){
      if(e.isIntersecting){
        var d=parseFloat(e.target.dataset.revealDelay||0);
        setTimeout(function(){e.target.classList.add('revealed')},d*1000);
        obs.unobserve(e.target);
      }
    });
  },{threshold:0.15});
  document.querySelectorAll('[data-reveal]').forEach(function(el){obs.observe(el)});

  // Step 2: Canvas particles
  var canvas=document.getElementById('jbCanvas');
  if(canvas){
    var ctx=canvas.getContext('2d');
    var W,H,dots=[];
    var N=60,MAX_DIST=120;
    function resize(){W=canvas.width=canvas.offsetWidth;H=canvas.height=canvas.offsetHeight}
    resize();
    window.addEventListener('resize',resize);
    for(var i=0;i<N;i++)dots.push({x:Math.random()*W,y:Math.random()*H,vx:(Math.random()-.5)*.4,vy:(Math.random()-.5)*.4,r:Math.random()*2+1});
    function frame(){
      ctx.clearRect(0,0,W,H);
      dots.forEach(function(d){
        d.x+=d.vx;d.y+=d.vy;
        if(d.x<0||d.x>W)d.vx*=-1;
        if(d.y<0||d.y>H)d.vy*=-1;
        ctx.beginPath();ctx.arc(d.x,d.y,d.r,0,Math.PI*2);
        ctx.fillStyle='rgba(255,255,255,0.6)';ctx.fill();
      });
      for(var i=0;i<dots.length;i++)for(var j=i+1;j<dots.length;j++){
        var dx=dots[i].x-dots[j].x,dy=dots[i].y-dots[j].y;
        var dist=Math.sqrt(dx*dx+dy*dy);
        if(dist<MAX_DIST){ctx.beginPath();ctx.moveTo(dots[i].x,dots[i].y);ctx.lineTo(dots[j].x,dots[j].y);ctx.strokeStyle='rgba(255,255,255,'+(1-dist/MAX_DIST)*0.3+')';ctx.lineWidth=1;ctx.stroke()}
      }
      requestAnimationFrame(frame);
    }
    frame();
  }

  // Step 3: Typewriter
  var tw=document.getElementById('jb-tw');
  if(tw){
    var words=['Entwickler','Designer','Freelancer','Talente','Innovatoren','Macher'];
    var wi=0,ci=0,deleting=false;
    function type(){
      var w=words[wi];
      if(!deleting){
        tw.textContent=w.slice(0,++ci);
        if(ci===w.length){deleting=true;setTimeout(type,1200);return}
        setTimeout(type,110);
      } else {
        tw.textContent=w.slice(0,--ci);
        if(ci===0){deleting=false;wi=(wi+1)%words.length;setTimeout(type,400);return}
        setTimeout(type,60);
      }
    }
    type();
  }

  // Step 5: Counter animation
  var jbCounted=new WeakSet();
  var jbCounterObs=new IntersectionObserver(function(entries){
    entries.forEach(function(e){
      if(e.isIntersecting&&!jbCounted.has(e.target)){
        jbCounted.add(e.target);
        var target=parseInt(e.target.dataset.target,10);
        var suffix=e.target.dataset.suffix||'';
        var duration=1600,startTime=null;
        function easeOutQuart(t){return 1-Math.pow(1-t,4)}
        function step(ts){
          if(!startTime)startTime=ts;
          var p=Math.min((ts-startTime)/duration,1);
          e.target.textContent=Math.round(easeOutQuart(p)*target)+suffix;
          if(p<1)requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
        jbCounterObs.unobserve(e.target);
      }
    });
  },{threshold:0.5});
  document.querySelectorAll('.jb-counter-val').forEach(function(el){jbCounterObs.observe(el)});

  // Step 7: Magnetic buttons
  document.querySelectorAll('.jb-mag').forEach(function(btn){
    btn.addEventListener('mousemove',function(e){
      var r=btn.getBoundingClientRect();
      var x=e.clientX-r.left-r.width/2;
      var y=e.clientY-r.top-r.height/2;
      btn.style.transform='perspective(500px) translate3d('+x*.15+'px,'+y*.15+'px,0) rotateX('+(-y*.1)+'deg) rotateY('+(x*.1)+'deg)';
    });
    btn.addEventListener('mouseleave',function(){
      btn.style.transform='perspective(500px) translate3d(0,0,0) rotateX(0) rotateY(0)';
    });
  });
})();
</script>

<script>
function filterJobs(department) {
    // Update button states
    document.querySelectorAll('.department-btn').forEach(btn => {
        if (btn.dataset.department === department) {
            btn.classList.remove('bg-gray-100', 'text-gray-700', 'hover:bg-gray-200');
            btn.classList.add('bg-primary-600', 'text-white', 'active');
        } else {
            btn.classList.add('bg-gray-100', 'text-gray-700', 'hover:bg-gray-200');
            btn.classList.remove('bg-primary-600', 'text-white', 'active');
        }
    });

    // Filter job cards
    document.querySelectorAll('.job-card').forEach(card => {
        const cardDepartment = card.dataset.department;
        if (department === 'all' || cardDepartment === department) {
            card.classList.remove('hidden');
        } else {
            card.classList.add('hidden');
        }
    });
}
</script>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>
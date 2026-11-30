<?php
$services = getServices();
// Standard: Preis aufsteigend; bei gleichem Preis Reihenfolge aus dem Katalog (usort ist stabil)
usort($services, fn($a, $b) => (float) $a['base_price'] <=> (float) $b['base_price']);

// Get unique categories for the filter
$categories = [];
foreach ($services as $service) {
    if (!empty($service['category']) && !in_array($service['category'], $categories)) {
        $categories[] = $service['category'];
    }
}
// Reihenfolge wie im Katalog: Webentwicklung, Minecraft, Beratung; unbekannte dahinter
$categoryOrder = array_keys(SERVICE_CATEGORIES);
usort($categories, fn($a, $b) => (array_search($a, $categoryOrder, true) === false ? 99 : array_search($a, $categoryOrder, true))
                              <=> (array_search($b, $categoryOrder, true) === false ? 99 : array_search($b, $categoryOrder, true)));

$pageTitle = t('services.page_title');
$pageDescription = t('services.page_description');

ob_start();
?>

<?php
$catLabel = fn(string $c): string => serviceCategoryLabel($c);
$svIcon = function (array $s): string {
    $n = mb_strtolower($s['name'] ?? '');
    if (str_contains($n, 'sicherung') || str_contains($n, 'backup')) return 'fa-database';
    if (str_contains($n, 'zusammenbau')) return 'fa-desktop';
    if (str_contains($n, 'reparatur'))   return 'fa-screwdriver-wrench';
    if (serviceIsMonthly($s)) return ['Minecraft Plugin' => 'fa-server', 'Consulting & Support' => 'fa-handshake'][$s['category'] ?? ''] ?? 'fa-rotate';
    if (str_contains($n, 'audit') || str_contains($n, 'check')) return 'fa-shield-halved';
    return ['Web Development' => 'fa-laptop-code', 'Minecraft Plugin' => 'fa-cube', 'Consulting & Support' => 'fa-comments'][$s['category'] ?? ''] ?? 'fa-code';
};

echo ds_hero([
    'eyebrow' => t('services.hero_badge'),
    'title'   => t('services.hero_title_1') . ' <span class="text-gold-300">' . t('services.hero_title_2') . '</span>',
    'text'    => t('services.hero_subtitle_1') . ' <strong class="text-white">' . t('services.hero_subtitle_2') . '</strong> ' . t('services.hero_subtitle_3') . ' <strong class="text-white">' . t('services.hero_subtitle_4') . '</strong>',
    'buttons' => [
        ['label' => t('landing.hero_cta_start_project'), 'href' => '/order', 'variant' => 'gold', 'icon' => 'fa-arrow-right'],
        ['label' => t('services.process_badge'), 'href' => '#ablauf', 'variant' => 'ghost-dark'],
    ],
    'chips' => [
        ['icon' => 'fas fa-file-signature', 'label' => 'Festpreis vor Start'],
        ['icon' => 'fas fa-clock', 'label' => 'Angebot in 3 Werktagen'],
        ['icon' => 'fas fa-user-group', 'label' => 'Direkt zum Entwickler'],
    ],
]);
?>

<!-- Leistungen -->
<section class="py-14 md:py-20">
    <div class="ds-container">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-6">
            <div class="flex flex-wrap items-center gap-2" role="group" aria-label="<?php echo t('services.filter_category'); ?>">
                <span class="text-sm font-semibold mr-1" style="color:#556274"><?php echo t('services.filter_category'); ?></span>
                <button type="button" onclick="filterCategory('all')" data-category="all"
                        class="category-btn active bg-primary-600 text-white px-4 rounded-full text-sm font-semibold transition-colors" style="min-height:40px"><?php echo t('services.filter_all'); ?></button>
                <?php foreach ($categories as $category): ?>
                    <button type="button" onclick="filterCategory('<?php echo htmlspecialchars(addslashes($category)); ?>')" data-category="<?php echo htmlspecialchars($category); ?>"
                            class="category-btn bg-gray-100 text-gray-700 hover:bg-gray-200 px-4 rounded-full text-sm font-semibold transition-colors" style="min-height:40px"><?php echo htmlspecialchars($catLabel($category)); ?></button>
                <?php endforeach; ?>
            </div>
            <div class="flex flex-wrap items-center gap-2" role="group" aria-label="<?php echo t('services.filter_sort_price'); ?>">
                <span class="text-sm font-semibold mr-1" style="color:#556274"><?php echo t('services.filter_sort_price'); ?></span>
                <button type="button" onclick="sortByPrice('asc')" data-sort="asc" aria-pressed="true" class="sort-btn active bg-primary-600 text-white px-4 rounded-full text-sm font-semibold transition-colors inline-flex items-center gap-1.5" style="min-height:40px"><i class="fas fa-arrow-up-short-wide text-xs" aria-hidden="true"></i><?php echo t('services.filter_sort_asc'); ?></button>
                <button type="button" onclick="sortByPrice('desc')" data-sort="desc" aria-pressed="false" class="sort-btn bg-gray-100 text-gray-700 hover:bg-gray-200 px-4 rounded-full text-sm font-semibold transition-colors inline-flex items-center gap-1.5" style="min-height:40px"><i class="fas fa-arrow-down-wide-short text-xs" aria-hidden="true"></i><?php echo t('services.filter_sort_desc'); ?></button>
            </div>
        </div>
        <p class="text-sm mb-6" style="color:#556274" aria-live="polite"><span id="results-count"><?php echo count($services); ?></span> <?php echo t('services.results_count', ['count' => '']); ?></p>

        <div class="grid gap-5" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));" id="services-grid">
            <?php foreach ($services as $service):
                $features = !empty($service['features']) ? (json_decode($service['features'], true) ?: []) : [];
                $price    = servicePriceParts($service);
            ?>
                <article class="service-card ds-card p-7 flex flex-col gap-4"
                         data-category="<?php echo htmlspecialchars($service['category']); ?>"
                         data-price="<?php echo floatval($service['base_price']); ?>">
                    <div class="flex items-start justify-between gap-4">
                        <span class="w-11 h-11 rounded-lg grid place-items-center" style="background:#F4ECDC;color:#8A6A2C"><i class="fas <?php echo $svIcon($service); ?> text-lg" aria-hidden="true"></i></span>
                        <span class="text-xs font-bold tracking-[.1em] uppercase" style="color:#8A6A2C"><?php echo htmlspecialchars($catLabel($service['category'])); ?></span>
                    </div>
                    <div>
                        <h2 class="font-display text-[22px] font-bold"><?php echo htmlspecialchars($service['name']); ?></h2>
                        <p class="text-[15px] leading-relaxed mt-1.5" style="color:#556274"><?php echo htmlspecialchars($service['description']); ?></p>
                    </div>
                    <?php if ($features): ?>
                        <div>
                            <h3 class="text-xs font-bold uppercase tracking-[.08em] mb-2.5" style="color:#556274"><?php echo t('services.features_title'); ?></h3>
                            <ul class="grid gap-x-4 gap-y-2 text-sm" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));">
                                <?php foreach ($features as $feature): ?>
                                    <li class="flex gap-2.5 items-start"><i class="fas fa-check text-xs mt-1" aria-hidden="true"></i><span><?php echo htmlspecialchars($feature); ?></span></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                    <div class="flex items-end justify-between gap-4 mt-auto pt-4" style="border-top:1px solid #E1E6EE">
                        <div>
                            <span class="block text-xs" style="color:#556274"><?php echo htmlspecialchars($price['prefix']); ?></span>
                            <strong class="font-display text-[28px] leading-none"><?php echo $price['amount']; ?></strong><?php if ($price['suffix']): ?><span class="text-sm ml-1" style="color:#556274"><?php echo htmlspecialchars($price['suffix']); ?></span><?php endif; ?>
                            <?php if (serviceIsMonthly($service)): ?><span class="block text-xs mt-1" style="color:#556274"><?php echo getCurrentLanguage() === 'de' ? 'monatlich kündbar' : 'cancel monthly'; ?></span><?php endif; ?>
                        </div>
                        <a href="<?php echo serviceOrderUrl($service); ?>" class="ds-btn ds-btn--navy ds-btn--sm"><?php echo serviceIsMonthly($service) ? (getCurrentLanguage() === 'de' ? 'Abo buchen' : 'Subscribe') : t('services.order_now'); ?> <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i></a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php echo ds_stats([
    ['value' => '50+', 'label' => 'Projekte geliefert'],
    ['value' => '30+', 'label' => 'Stammkunden'],
    ['value' => '12', 'label' => 'Technologien im Einsatz'],
    ['value' => '24/7', 'label' => 'Erreichbar'],
]); ?>

<!-- Ablauf -->
<section id="ablauf" class="py-16 md:py-24 bg-white" style="border-bottom:1px solid #E1E6EE;">
    <div class="ds-container">
        <?php echo ds_section_head(t('services.process_badge'), t('services.process_title_1') . ' ' . t('services.process_title_2'), t('services.process_subtitle')); ?>
        <?php echo ds_steps(array_map(fn($n) => ['title' => t("services.process_step{$n}_title"), 'text' => t("services.process_step{$n}_desc")], [1, 2, 3, 4])); ?>
    </div>
</section>

<!-- Technologien -->
<section class="py-16 md:py-20">
    <div class="ds-container grid lg:grid-cols-[1fr_2fr] gap-8 items-start">
        <?php echo ds_section_head(t('services.tech_badge'), t('services.tech_title_1') . ' ' . t('services.tech_title_2'), t('services.tech_subtitle')); ?>
        <ul class="flex flex-wrap gap-2.5">
            <?php foreach ([
                ['fab fa-php', 'PHP'], ['fab fa-js', 'JavaScript'], ['fab fa-react', 'React'], ['fas fa-database', 'MySQL'],
                ['fab fa-java', 'Java'], ['fab fa-node-js', 'Node.js'], ['fab fa-docker', 'Docker'], ['fab fa-aws', 'AWS'],
                ['fab fa-git-alt', 'Git'], ['fab fa-linux', 'Linux'], ['fas fa-server', 'Nginx'], ['fas fa-bolt', 'Redis'],
            ] as [$icon, $name]): ?>
                <li class="inline-flex items-center gap-2.5 font-mono text-sm bg-white px-4 py-2.5 rounded-lg" style="border:1px solid #E1E6EE"><i class="<?php echo $icon; ?>" style="color:#8A6A2C" aria-hidden="true"></i><?php echo $name; ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>

<!-- FAQ -->
<section class="py-16 md:py-20 bg-white" style="border-top:1px solid #E1E6EE;">
    <div class="ds-container">
        <?php echo ds_section_head(t('services.faq_badge'), t('services.faq_title'), t('services.faq_subtitle'), true); ?>
        <?php echo ds_faq(array_map(fn($n) => ['q' => t("services.faq_q{$n}"), 'a' => t("services.faq_a{$n}")], [1, 2, 3, 4])); ?>
    </div>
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
let currentSort = 'asc'; // wie vom Server ausgeliefert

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
        btn.setAttribute('aria-pressed', String(btn.dataset.sort === direction));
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
<?php
/**
 * Discord Bot Hosting - Public Page
 * Shows available plans and allows customers to order
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$db = getDB();

// Get active plans
$plans = $db->query("
    SELECT * FROM discord_bot_plans
    WHERE is_active = 1
    ORDER BY sort_order ASC
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Discord Bot Hosting - ' . SITE_NAME;
$pageDescription = t('discord_bots.page_description');

ob_start();
?>

<!-- Hero Section -->
<section class="bg-gradient-to-br from-indigo-900 via-purple-900 to-indigo-900 text-white py-20 relative overflow-hidden">
    <canvas id="dbCanvas" style="position:absolute;inset:0;width:100%;height:100%;z-index:1;pointer-events:none;"></canvas>
    <div class="db-blob" style="width:280px;height:280px;top:10%;left:8%;background:radial-gradient(circle,rgba(167,139,250,.55),transparent 70%);animation-delay:0s;"></div>
    <div class="db-blob" style="width:380px;height:380px;bottom:5%;right:6%;background:radial-gradient(circle,rgba(236,72,153,.45),transparent 70%);animation-delay:-4s;"></div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative" style="z-index:2;">
        <div class="text-center">
            <div class="inline-flex items-center px-4 py-2 bg-white/10 rounded-full mb-6 backdrop-blur-sm">
                <i class="fab fa-discord text-2xl mr-2"></i>
                <span class="font-semibold"><?php echo t('discord_bots.hero_badge'); ?></span>
            </div>

            <h1 class="text-5xl md:text-6xl font-bold mb-6">
                <?php echo t('discord_bots.hero_h1_line1'); ?><br>
                <span class="bg-gradient-to-r from-purple-400 to-pink-400 text-transparent bg-clip-text"><?php echo t('discord_bots.hero_h1_line2'); ?></span>
            </h1>

            <div class="flex items-center justify-center gap-2 text-xl md:text-2xl font-semibold text-purple-200 mb-6" style="min-height:2.25rem;">
                <span><?php echo t('discord_bots.hero_tw_prefix'); ?></span>
                <span id="db-tw" class="text-white font-bold"></span><span id="db-cursor"></span>
            </div>

            <p class="text-xl text-gray-300 max-w-2xl mx-auto mb-10">
                <?php echo t('discord_bots.hero_desc'); ?>
            </p>

            <div class="flex flex-wrap justify-center gap-4">
                <a href="#plans" class="db-mag inline-flex items-center px-8 py-4 bg-white text-indigo-900 font-bold rounded-xl shadow-lg hover:shadow-xl">
                    <i class="fas fa-rocket mr-2"></i>
                    <?php echo t('discord_bots.hero_cta_start'); ?>
                </a>
                <a href="#features" class="db-mag inline-flex items-center px-8 py-4 bg-white/10 backdrop-blur-sm text-white font-bold rounded-xl border border-white/20">
                    <i class="fas fa-info-circle mr-2"></i>
                    <?php echo t('discord_bots.hero_cta_more'); ?>
                </a>
            </div>
        </div>

        <div class="db-scroll-indicator">
            <span></span><span></span><span></span>
        </div>

        <!-- Language Badges -->
        <div class="flex justify-center gap-8 mt-16">
            <div class="flex items-center gap-2 bg-white/10 backdrop-blur-sm px-4 py-2 rounded-lg">
                <i class="fab fa-node-js text-2xl text-green-400"></i>
                <span>Node.js</span>
            </div>
            <div class="flex items-center gap-2 bg-white/10 backdrop-blur-sm px-4 py-2 rounded-lg">
                <i class="fab fa-python text-2xl text-yellow-400"></i>
                <span>Python</span>
            </div>
            <div class="flex items-center gap-2 bg-white/10 backdrop-blur-sm px-4 py-2 rounded-lg">
                <i class="fab fa-java text-2xl text-red-400"></i>
                <span>Java</span>
            </div>
        </div>
    </div>
</section>

<!-- Features Section -->
<section id="features" class="py-20 bg-gray-50">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-16" data-reveal>
            <h2 class="text-4xl font-bold text-gray-900 mb-4"><?php echo t('discord_bots.features_h2'); ?></h2>
            <p class="text-xl text-gray-600"><?php echo t('discord_bots.features_sub'); ?></p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
            <!-- Feature 1 -->
            <div class="bg-white rounded-2xl p-8 shadow-lg hover:shadow-xl transition-shadow db-shine" data-reveal data-reveal-delay="0">
                <div class="w-14 h-14 bg-gradient-to-br from-green-500 to-emerald-600 rounded-xl flex items-center justify-center mb-6">
                    <i class="fas fa-power-off text-2xl text-white"></i>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-3"><?php echo t('discord_bots.feat_power_title'); ?></h3>
                <p class="text-gray-600"><?php echo t('discord_bots.feat_power_desc'); ?></p>
            </div>

            <!-- Feature 2 -->
            <div class="bg-white rounded-2xl p-8 shadow-lg hover:shadow-xl transition-shadow db-shine" data-reveal data-reveal-delay="0.1">
                <div class="w-14 h-14 bg-gradient-to-br from-blue-500 to-indigo-600 rounded-xl flex items-center justify-center mb-6">
                    <i class="fas fa-terminal text-2xl text-white"></i>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-3"><?php echo t('discord_bots.feat_console_title'); ?></h3>
                <p class="text-gray-600"><?php echo t('discord_bots.feat_console_desc'); ?></p>
            </div>

            <!-- Feature 3 -->
            <div class="bg-white rounded-2xl p-8 shadow-lg hover:shadow-xl transition-shadow db-shine" data-reveal data-reveal-delay="0.2">
                <div class="w-14 h-14 bg-gradient-to-br from-purple-500 to-pink-600 rounded-xl flex items-center justify-center mb-6">
                    <i class="fas fa-folder-open text-2xl text-white"></i>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-3"><?php echo t('discord_bots.feat_files_title'); ?></h3>
                <p class="text-gray-600"><?php echo t('discord_bots.feat_files_desc'); ?></p>
            </div>

            <!-- Feature 4 -->
            <div class="bg-white rounded-2xl p-8 shadow-lg hover:shadow-xl transition-shadow db-shine" data-reveal data-reveal-delay="0.3">
                <div class="w-14 h-14 bg-gradient-to-br from-orange-500 to-red-600 rounded-xl flex items-center justify-center mb-6">
                    <i class="fas fa-cloud-download-alt text-2xl text-white"></i>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-3"><?php echo t('discord_bots.feat_backup_title'); ?></h3>
                <p class="text-gray-600"><?php echo t('discord_bots.feat_backup_desc'); ?></p>
            </div>

            <!-- Feature 5 -->
            <div class="bg-white rounded-2xl p-8 shadow-lg hover:shadow-xl transition-shadow db-shine" data-reveal data-reveal-delay="0.4">
                <div class="w-14 h-14 bg-gradient-to-br from-cyan-500 to-blue-600 rounded-xl flex items-center justify-center mb-6">
                    <i class="fas fa-chart-line text-2xl text-white"></i>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-3"><?php echo t('discord_bots.feat_monitor_title'); ?></h3>
                <p class="text-gray-600"><?php echo t('discord_bots.feat_monitor_desc'); ?></p>
            </div>

            <!-- Feature 6 -->
            <div class="bg-white rounded-2xl p-8 shadow-lg hover:shadow-xl transition-shadow db-shine" data-reveal data-reveal-delay="0.5">
                <div class="w-14 h-14 bg-gradient-to-br from-yellow-500 to-orange-600 rounded-xl flex items-center justify-center mb-6">
                    <i class="fas fa-headset text-2xl text-white"></i>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-3"><?php echo t('discord_bots.feat_support_title'); ?></h3>
                <p class="text-gray-600"><?php echo t('discord_bots.feat_support_desc'); ?></p>
            </div>
        </div>
    </div>
</section>

<!-- Counter Strip -->
<section class="py-16 bg-gradient-to-r from-indigo-700 via-purple-800 to-indigo-900 text-white">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-8 text-center">
            <div data-reveal>
                <div class="text-5xl font-extrabold mb-1">
                    <span class="db-counter" data-target="50" data-suffix="+">50+</span>
                </div>
                <div class="text-indigo-200 font-medium"><?php echo t('discord_bots.counter_bots'); ?></div>
            </div>
            <div data-reveal data-reveal-delay="0.1">
                <div class="text-5xl font-extrabold mb-1">
                    <span class="db-counter" data-target="3" data-suffix="">3</span>
                </div>
                <div class="text-indigo-200 font-medium"><?php echo t('discord_bots.counter_languages'); ?></div>
            </div>
            <div data-reveal data-reveal-delay="0.2">
                <div class="text-5xl font-extrabold mb-1">
                    <span class="db-counter" data-target="99" data-suffix=".9%">99.9%</span>
                </div>
                <div class="text-indigo-200 font-medium"><?php echo t('discord_bots.counter_uptime'); ?></div>
            </div>
            <div data-reveal data-reveal-delay="0.3">
                <div class="text-5xl font-extrabold mb-1">
                    <span class="db-counter" data-target="24" data-suffix="/7">24/7</span>
                </div>
                <div class="text-indigo-200 font-medium"><?php echo t('discord_bots.counter_support'); ?></div>
            </div>
        </div>
    </div>
</section>

<!-- Pricing Section -->
<section id="plans" class="py-20 bg-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-16" data-reveal>
            <h2 class="text-4xl font-bold text-gray-900 mb-4"><?php echo t('discord_bots.plans_h2'); ?></h2>
            <p class="text-xl text-gray-600"><?php echo t('discord_bots.plans_sub'); ?></p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
            <?php foreach ($plans as $index => $plan): ?>
                <?php
                $isPopular = $index === 1; // Middle plan is popular
                $features = json_decode($plan['features'], true) ?? [];
                $languages = json_decode($plan['supported_languages'], true) ?? [];
                ?>
                <div class="relative bg-white rounded-2xl border-2 <?= $isPopular ? 'border-purple-500 shadow-2xl scale-105' : 'border-gray-200 shadow-lg' ?> overflow-hidden db-shine" data-reveal data-reveal-delay="<?= $index * 0.1 ?>">
                    <?php if ($isPopular): ?>
                        <div class="absolute top-0 right-0 bg-gradient-to-r from-purple-500 to-pink-500 text-white text-sm font-bold px-4 py-1 rounded-bl-xl">
                            <?php echo t('discord_bots.plan_popular_badge'); ?>
                        </div>
                    <?php endif; ?>

                    <div class="p-8">
                        <h3 class="text-2xl font-bold text-gray-900 mb-2"><?= htmlspecialchars($plan['name']) ?></h3>
                        <p class="text-gray-600 mb-6"><?= htmlspecialchars($plan['description']) ?></p>

                        <div class="mb-6">
                            <span class="text-5xl font-bold text-gray-900"><?= number_format($plan['monthly_price'], 2, ',', '.') ?></span>
                            <span class="text-gray-500"><?php echo t('discord_bots.plan_price_suffix'); ?></span>
                        </div>

                        <!-- Resources -->
                        <div class="grid grid-cols-3 gap-4 mb-6 p-4 bg-gray-50 rounded-xl">
                            <div class="text-center">
                                <div class="text-2xl font-bold text-indigo-600"><?= $plan['ram_mb'] ?></div>
                                <div class="text-xs text-gray-500">MB RAM</div>
                            </div>
                            <div class="text-center border-x border-gray-200">
                                <div class="text-2xl font-bold text-indigo-600"><?= $plan['cpu_percent'] ?>%</div>
                                <div class="text-xs text-gray-500">CPU</div>
                            </div>
                            <div class="text-center">
                                <div class="text-2xl font-bold text-indigo-600"><?= round($plan['disk_mb'] / 1024, 1) ?></div>
                                <div class="text-xs text-gray-500">GB SSD</div>
                            </div>
                        </div>

                        <!-- Languages -->
                        <div class="flex justify-center gap-3 mb-6">
                            <?php if (in_array('nodejs', $languages)): ?>
                                <span class="inline-flex items-center px-3 py-1 rounded-full bg-green-100 text-green-800 text-sm">
                                    <i class="fab fa-node-js mr-1"></i> Node.js
                                </span>
                            <?php endif; ?>
                            <?php if (in_array('python', $languages)): ?>
                                <span class="inline-flex items-center px-3 py-1 rounded-full bg-yellow-100 text-yellow-800 text-sm">
                                    <i class="fab fa-python mr-1"></i> Python
                                </span>
                            <?php endif; ?>
                            <?php if (in_array('java', $languages)): ?>
                                <span class="inline-flex items-center px-3 py-1 rounded-full bg-red-100 text-red-800 text-sm">
                                    <i class="fab fa-java mr-1"></i> Java
                                </span>
                            <?php endif; ?>
                        </div>

                        <!-- Features -->
                        <ul class="space-y-3 mb-8">
                            <?php foreach ($features as $feature): ?>
                                <li class="flex items-center text-gray-700">
                                    <i class="fas fa-check text-green-500 mr-3"></i>
                                    <?= htmlspecialchars($feature) ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>

                        <a href="<?= isLoggedIn() ? '/dashboard/discord-bots/order?plan=' . $plan['slug'] : '/register?redirect=/dashboard/discord-bots/order?plan=' . $plan['slug'] ?>"
                           class="block w-full text-center py-4 px-6 rounded-xl font-bold transition-all <?= $isPopular
                                ? 'bg-gradient-to-r from-purple-600 to-pink-600 text-white hover:from-purple-700 hover:to-pink-700 shadow-lg hover:shadow-xl'
                                : 'bg-gray-100 text-gray-900 hover:bg-gray-200' ?>">
                            <i class="fas fa-shopping-cart mr-2"></i>
                            <?php echo t('discord_bots.plan_order_btn'); ?>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (empty($plans)): ?>
            <div class="text-center py-16">
                <div class="w-24 h-24 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-6">
                    <i class="fas fa-robot text-4xl text-gray-400"></i>
                </div>
                <h3 class="text-2xl font-bold text-gray-900 mb-2"><?php echo t('discord_bots.plans_empty_h3'); ?></h3>
                <p class="text-gray-600"><?php echo t('discord_bots.plans_empty_desc'); ?></p>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- FAQ Section -->
<section class="py-20 bg-gray-50">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-16" data-reveal>
            <h2 class="text-4xl font-bold text-gray-900 mb-4"><?php echo t('discord_bots.faq_h2'); ?></h2>
        </div>

        <div class="space-y-4">
            <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                <button class="w-full px-6 py-4 text-left font-bold flex justify-between items-center" onclick="this.nextElementSibling.classList.toggle('hidden')">
                    <?php echo t('discord_bots.faq_1_q'); ?>
                    <i class="fas fa-chevron-down"></i>
                </button>
                <div class="px-6 pb-4 hidden">
                    <p class="text-gray-600">
                        <?php echo t('discord_bots.faq_1_a'); ?>
                    </p>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                <button class="w-full px-6 py-4 text-left font-bold flex justify-between items-center" onclick="this.nextElementSibling.classList.toggle('hidden')">
                    <?php echo t('discord_bots.faq_2_q'); ?>
                    <i class="fas fa-chevron-down"></i>
                </button>
                <div class="px-6 pb-4 hidden">
                    <p class="text-gray-600">
                        <?php echo t('discord_bots.faq_2_a'); ?>
                    </p>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                <button class="w-full px-6 py-4 text-left font-bold flex justify-between items-center" onclick="this.nextElementSibling.classList.toggle('hidden')">
                    <?php echo t('discord_bots.faq_3_q'); ?>
                    <i class="fas fa-chevron-down"></i>
                </button>
                <div class="px-6 pb-4 hidden">
                    <p class="text-gray-600">
                        <?php echo t('discord_bots.faq_3_a'); ?>
                    </p>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                <button class="w-full px-6 py-4 text-left font-bold flex justify-between items-center" onclick="this.nextElementSibling.classList.toggle('hidden')">
                    <?php echo t('discord_bots.faq_4_q'); ?>
                    <i class="fas fa-chevron-down"></i>
                </button>
                <div class="px-6 pb-4 hidden">
                    <p class="text-gray-600">
                        <?php echo t('discord_bots.faq_4_a'); ?>
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- CTA Section -->
<section class="py-20 bg-gradient-to-r from-indigo-600 to-purple-600 text-white">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
        <h2 class="text-4xl font-bold mb-6" data-reveal><?php echo t('discord_bots.cta_h2'); ?></h2>
        <p class="text-xl text-indigo-100 mb-10" data-reveal data-reveal-delay="0.1">
            <?php echo t('discord_bots.cta_desc'); ?>
        </p>
        <a href="#plans" class="db-mag inline-flex items-center px-10 py-5 bg-white text-indigo-600 font-bold rounded-xl shadow-xl text-lg" data-reveal data-reveal-delay="0.2">
            <i class="fas fa-rocket mr-3"></i>
            <?php echo t('discord_bots.cta_btn'); ?>
        </a>
    </div>
</section>

<style>
[data-reveal]{opacity:0;transform:translateY(30px);transition:opacity .6s ease,transform .6s ease;}
[data-reveal].revealed{opacity:1;transform:none;}
#db-cursor{display:inline-block;width:2px;height:1.2em;background:white;vertical-align:middle;margin-left:2px;animation:dbBlink .8s step-end infinite;}
@keyframes dbBlink{0%,100%{opacity:1;}50%{opacity:0;}}
.db-blob{position:absolute;border-radius:50%;filter:blur(80px);animation:dbBlobFloat 13s ease-in-out infinite alternate;pointer-events:none;}
@keyframes dbBlobFloat{from{transform:translateY(0) scale(1);}to{transform:translateY(-30px) scale(1.08);}}
.db-scroll-indicator{position:absolute;bottom:28px;left:50%;transform:translateX(-50%);display:flex;flex-direction:column;align-items:center;gap:6px;z-index:2;}
.db-scroll-indicator span{display:block;width:8px;height:8px;border-radius:50%;background:rgba(255,255,255,.6);animation:dbScrollBounce 1.4s ease-in-out infinite;}
.db-scroll-indicator span:nth-child(2){animation-delay:.2s;}
.db-scroll-indicator span:nth-child(3){animation-delay:.4s;}
@keyframes dbScrollBounce{0%,100%{opacity:.3;transform:translateY(0);}50%{opacity:1;transform:translateY(6px);}}
.db-shine{position:relative;overflow:hidden;}
.db-shine::after{content:'';position:absolute;top:-50%;left:-75%;width:50%;height:200%;background:linear-gradient(120deg,rgba(255,255,255,0) 0%,rgba(255,255,255,.18) 50%,rgba(255,255,255,0) 100%);transform:skewX(-20deg);transition:left .55s ease;pointer-events:none;}
.db-shine:hover::after{left:125%;}
.db-mag{display:inline-flex;align-items:center;transform-style:preserve-3d;will-change:transform;}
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
    const canvas = document.getElementById('dbCanvas');
    if(canvas){
        const ctx = canvas.getContext('2d');
        let W, H, pts = [];
        const N = 50, MAX_DIST = 130;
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
                ctx.fillStyle='rgba(196,181,253,.7)'; ctx.fill();
            });
            for(let i=0;i<pts.length;i++) for(let j=i+1;j<pts.length;j++){
                const dx=pts[i].x-pts[j].x, dy=pts[i].y-pts[j].y, d=Math.sqrt(dx*dx+dy*dy);
                if(d<MAX_DIST){
                    ctx.beginPath(); ctx.moveTo(pts[i].x,pts[i].y); ctx.lineTo(pts[j].x,pts[j].y);
                    ctx.strokeStyle=`rgba(196,181,253,${.5*(1-d/MAX_DIST)})`; ctx.lineWidth=.6; ctx.stroke();
                }
            }
            requestAnimationFrame(draw);
        }
        draw();
    }

    /* ---------- typewriter ---------- */
    const twEl = document.getElementById('db-tw');
    if(twEl){
        const words = ['Discord.js','discord.py','JDA','Eris','Pycord','Nextcord'];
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
    document.querySelectorAll('.db-counter').forEach(el=>counterObs.observe(el));

    /* ---------- magnetic buttons ---------- */
    document.querySelectorAll('.db-mag').forEach(btn=>{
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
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
$hideFooterCta = true; // eigenes Schluss-Band

ob_start();
?>

<?php
$dsCode = '<span style="color:#8FB4F0">const</span> { Client } = require(<span style="color:#E2C487">\'discord.js\'</span>);
<span style="color:#8FB4F0">const</span> bot = <span style="color:#8FB4F0">new</span> Client({ intents: [<span style="color:#E2C487">\'Guilds\'</span>] });

bot.once(<span style="color:#E2C487">\'ready\'</span>, () =&gt; console.log(<span style="color:#E2C487">\'online\'</span>));
bot.login(process.env.TOKEN);

<span style="color:#6F7D93">// läuft rund um die Uhr – auch nachts</span>';
$dsAside = '<div class="relative pt-6 pb-10">' . ds_code_window('bot.js', $dsCode)
    . '<div class="absolute right-0 top-0 flex items-center gap-3 rounded-xl px-4 py-3 bg-white" style="color:#0E1A2B;box-shadow:0 16px 40px rgba(0,0,0,.35);">'
    . '<span class="ds-live" style="background:#E7F8EE;color:#15803D">ONLINE</span><span class="text-sm font-semibold">Uptime-Monitor</span></div>'
    . '<div class="absolute left-0 bottom-0 flex items-center gap-3 rounded-xl px-4 py-3" style="background:#16284A;border:1px solid rgba(255,255,255,.12);box-shadow:0 16px 40px rgba(0,0,0,.35);">'
    . '<i class="fas fa-terminal" style="color:#E2C487"></i><span class="text-sm text-white">Live-Konsole · Dateimanager · Backups</span></div></div>';

echo ds_hero([
    'eyebrow' => t('discord_bots.hero_badge'),
    'title'   => t('discord_bots.hero_h1_line1') . ' <span class="text-gold-300">' . t('discord_bots.hero_h1_line2') . '</span>',
    'text'    => t('discord_bots.hero_desc'),
    'buttons' => [
        ['label' => t('discord_bots.hero_cta_start'), 'href' => '#plans', 'variant' => 'gold', 'icon' => 'fa-arrow-right'],
        ['label' => t('discord_bots.hero_cta_more'), 'href' => '#features', 'variant' => 'ghost-dark'],
    ],
    'chips' => [
        ['icon' => 'fab fa-node-js', 'label' => 'Node.js'],
        ['icon' => 'fab fa-python', 'label' => 'Python'],
        ['icon' => 'fab fa-java', 'label' => 'Java'],
    ],
    'aside' => $dsAside,
]);
?>

<!-- Features -->
<section id="features" class="py-16 md:py-24">
    <div class="ds-container">
        <?php echo ds_section_head('Funktionen', t('discord_bots.features_h2'), t('discord_bots.features_sub')); ?>
        <?php echo ds_feature_grid([
            ['icon' => 'fa-power-off',         'title' => t('discord_bots.feat_power_title'),   'text' => t('discord_bots.feat_power_desc')],
            ['icon' => 'fa-terminal',          'title' => t('discord_bots.feat_console_title'), 'text' => t('discord_bots.feat_console_desc')],
            ['icon' => 'fa-folder-open',       'title' => t('discord_bots.feat_files_title'),   'text' => t('discord_bots.feat_files_desc')],
            ['icon' => 'fa-cloud-arrow-down',  'title' => t('discord_bots.feat_backup_title'),  'text' => t('discord_bots.feat_backup_desc')],
            ['icon' => 'fa-chart-line',        'title' => t('discord_bots.feat_monitor_title'), 'text' => t('discord_bots.feat_monitor_desc')],
            ['icon' => 'fa-headset',           'title' => t('discord_bots.feat_support_title'), 'text' => t('discord_bots.feat_support_desc')],
        ]); ?>
    </div>
</section>

<?php echo ds_stats([
    ['value' => '50+',   'label' => t('discord_bots.counter_bots')],
    ['value' => '3',     'label' => t('discord_bots.counter_languages')],
    ['value' => '99,9 %', 'label' => t('discord_bots.counter_uptime')],
    ['value' => '24/7',  'label' => t('discord_bots.counter_support')],
]); ?>

<!-- Tarife -->
<section id="plans" class="py-16 md:py-24 bg-white" style="border-bottom:1px solid #E1E6EE;">
    <div class="ds-container">
        <?php echo ds_section_head('Tarife', t('discord_bots.plans_h2'), t('discord_bots.plans_sub'), true); ?>
        <div class="grid gap-6 items-stretch max-w-5xl mx-auto" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,280px),1fr));">
            <?php foreach ($plans as $index => $plan):
                $features  = json_decode($plan['features'], true) ?? [];
                $languages = json_decode($plan['supported_languages'], true) ?? [];
                $langLabels = ['nodejs' => '<i class="fab fa-node-js"></i> Node.js', 'python' => '<i class="fab fa-python"></i> Python', 'java' => '<i class="fab fa-java"></i> Java'];
                $langHtml = '<div class="flex flex-wrap gap-1.5">';
                foreach ($languages as $lng) {
                    if (isset($langLabels[$lng])) $langHtml .= '<span class="text-xs px-2 py-1 rounded-md" style="background:' . ($index === 1 ? 'rgba(255,255,255,.08);color:#DCE3EE' : '#F2F5FA;color:#3A4A63') . '">' . $langLabels[$lng] . '</span>';
                }
                $langHtml .= '</div>';
                $orderUrl = isLoggedIn() ? '/dashboard/discord-bots/order?plan=' . $plan['slug'] : '/register?redirect=/dashboard/discord-bots/order?plan=' . $plan['slug'];
                echo ds_price_card([
                    'name'     => $plan['name'],
                    'desc'     => $plan['description'],
                    'price'    => $plan['monthly_price'],
                    'unit'     => trim(str_replace('€', '', t('discord_bots.plan_price_suffix'))),
                    'featured' => $index === 1,
                    'badge'    => $index === 1 ? t('discord_bots.plan_popular_badge') : '',
                    'specs'    => [[$plan['ram_mb'], 'MB RAM'], [$plan['cpu_percent'] . '%', 'CPU'], [round($plan['disk_mb'] / 1024, 1), 'GB SSD']],
                    'extra'    => $langHtml,
                    'features' => array_map(fn($x) => htmlspecialchars(is_array($x) ? implode(' ', $x) : (string) $x), is_array($features) ? array_values($features) : []),
                    'cta'      => ['label' => t('discord_bots.plan_order_btn'), 'href' => $orderUrl],
                ]);
            endforeach; ?>
        </div>

        <?php if (empty($plans)): ?>
            <div class="text-center py-16">
                <i class="fas fa-robot text-4xl mb-4" style="color:#A8B3C5" aria-hidden="true"></i>
                <h3 class="font-display text-2xl font-bold mb-2"><?php echo t('discord_bots.plans_empty_h3'); ?></h3>
                <p style="color:#556274"><?php echo t('discord_bots.plans_empty_desc'); ?></p>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- FAQ -->
<section class="py-16 md:py-24">
    <div class="ds-container">
        <?php echo ds_section_head('FAQ', t('discord_bots.faq_h2'), '', true); ?>
        <?php echo ds_faq(array_map(fn($n) => ['q' => t("discord_bots.faq_{$n}_q"), 'a' => t("discord_bots.faq_{$n}_a")], [1, 2, 3, 4])); ?>
    </div>
</section>

<?php echo ds_cta_band(t('discord_bots.cta_h2'), t('discord_bots.cta_desc'), [
    ['label' => t('discord_bots.cta_btn'), 'href' => '#plans', 'variant' => 'gold', 'icon' => 'fa-arrow-right'],
]); ?>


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
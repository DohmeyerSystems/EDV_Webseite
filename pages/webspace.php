<?php
$pageTitle = 'Webspace Hosting – ' . SITE_NAME;
$pageDescription = 'Zuverlässiges Webspace Hosting mit Plesk – Starter, Medium oder Business. Jetzt bestellen und sofort loslegen.';

$packages = [
    [
        'slug'           => 'starter',
        'name'           => 'Starter',
        'price'          => 2.49,
        'storage_gb'     => 10,
        'domains'        => 2,
        'subdomains'     => 25,
        'databases'      => 1,
        'email_accounts' => 1,
        'ftp_users'      => 5,
        'color'          => 'blue',
        'popular'        => false,
    ],
    [
        'slug'           => 'medium',
        'name'           => 'Medium',
        'price'          => 4.49,
        'storage_gb'     => 20,
        'domains'        => 4,
        'subdomains'     => 50,
        'databases'      => 5,
        'email_accounts' => 3,
        'ftp_users'      => 10,
        'color'          => 'purple',
        'popular'        => true,
    ],
    [
        'slug'           => 'business',
        'name'           => 'Business',
        'price'          => 8.49,
        'storage_gb'     => 30,
        'domains'        => 10,
        'subdomains'     => -1,
        'databases'      => 10,
        'email_accounts' => 10,
        'ftp_users'      => 25,
        'color'          => 'orange',
        'popular'        => false,
    ],
];

$colorMap = [
    'blue'   => ['gradient' => 'from-blue-600 to-blue-700',   'badge' => 'bg-blue-100 text-blue-700',   'price' => 'text-blue-600',   'border' => 'border-blue-500',   'btn' => 'from-blue-600 to-blue-700 hover:from-blue-700 hover:to-blue-800'],
    'purple' => ['gradient' => 'from-purple-600 to-purple-700', 'badge' => 'bg-purple-100 text-purple-700', 'price' => 'text-purple-600', 'border' => 'border-purple-500', 'btn' => 'from-purple-600 to-purple-700 hover:from-purple-700 hover:to-purple-800'],
    'orange' => ['gradient' => 'from-orange-500 to-orange-600', 'badge' => 'bg-orange-100 text-orange-700', 'price' => 'text-orange-600', 'border' => 'border-orange-500', 'btn' => 'from-orange-500 to-orange-600 hover:from-orange-600 hover:to-orange-700'],
];

ob_start();
?>

<!-- Hero -->
<section class="bg-gradient-to-br from-blue-900 via-blue-800 to-indigo-900 text-white py-20 relative overflow-hidden">
    <canvas id="wsCanvas" style="position:absolute;inset:0;width:100%;height:100%;z-index:1;pointer-events:none;"></canvas>
    <div class="ws-blob" style="width:280px;height:280px;top:10%;left:8%;background:radial-gradient(circle,rgba(96,165,250,.55),transparent 70%);animation-delay:0s;"></div>
    <div class="ws-blob" style="width:380px;height:380px;bottom:5%;right:6%;background:radial-gradient(circle,rgba(99,102,241,.45),transparent 70%);animation-delay:-5s;"></div>
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 relative text-center" style="z-index:2;">
        <div class="inline-flex items-center gap-2 bg-blue-500/20 border border-blue-400/30 rounded-full px-4 py-2 text-sm text-blue-200 mb-6">
            <i class="fas fa-server"></i> Managed Webspace – Plesk Obsidian, Rechenzentrum Deutschland
        </div>
        <h1 class="text-4xl md:text-6xl font-extrabold mb-6 leading-tight">
            Webspace,<br>
            <span class="text-transparent bg-clip-text bg-gradient-to-r from-blue-300 to-indigo-300">der einfach läuft.</span>
        </h1>

        <div class="flex items-center justify-center gap-2 text-xl md:text-2xl font-semibold text-blue-200 mb-6" style="min-height:2.25rem;">
            <span>Perfekt für</span>
            <span id="ws-tw" class="text-white font-bold"></span><span id="ws-cursor"></span>
        </div>

        <p class="text-xl text-blue-100 max-w-2xl mx-auto mb-10">
            Plesk-Vollzugang, tägliche Backups und SSL ohne Aufpreis – ab dem ersten Tag. Kein Support-Ticket, kein Warten auf Freischaltung.
        </p>
        <a href="#pakete"
           class="ws-mag inline-flex items-center gap-2 px-8 py-4 bg-white text-blue-900 font-bold rounded-xl shadow-xl text-lg">
            <i class="fas fa-rocket"></i> Jetzt Paket wählen
        </a>
    </div>

    <div class="ws-scroll-indicator">
        <span></span><span></span><span></span>
    </div>
</section>

<!-- Features -->
<section class="py-14 bg-white">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-6 text-center">
            <?php foreach ([
                ['fas fa-shield-alt',  'text-green-500', 'SSL inklusive',       'Kostenloses Let\'s Encrypt SSL'],
                ['fas fa-tachometer-alt','text-blue-500', 'SSD Speicher',        'Schnelle NVMe SSD'],
                ['fas fa-headset',     'text-purple-500','Deutscher Support',    'Support auf Deutsch'],
                ['fas fa-sync-alt',    'text-orange-500','Tägl. Backups',        '7 Tage Backup-History'],
            ] as $fi => [$icon, $color, $title, $sub]): ?>
            <div class="p-5 rounded-2xl bg-gray-50" data-reveal data-reveal-delay="<?= $fi * 0.1 ?>">
                <i class="<?= $icon ?> text-3xl <?= $color ?> mb-3 block"></i>
                <div class="font-bold text-gray-900"><?= $title ?></div>
                <div class="text-sm text-gray-500 mt-1"><?= $sub ?></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Counter Strip -->
<section class="py-16 bg-gradient-to-r from-blue-700 via-blue-800 to-indigo-900 text-white">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-8 text-center">
            <div data-reveal>
                <div class="text-5xl font-extrabold mb-1">
                    <span class="ws-counter" data-target="100" data-suffix="+">100+</span>
                </div>
                <div class="text-blue-200 font-medium">Webspaces aktiv</div>
            </div>
            <div data-reveal data-reveal-delay="0.1">
                <div class="text-5xl font-extrabold mb-1">
                    <span class="ws-counter" data-target="99" data-suffix=".9%">99.9%</span>
                </div>
                <div class="text-blue-200 font-medium">Uptime</div>
            </div>
            <div data-reveal data-reveal-delay="0.2">
                <div class="text-5xl font-extrabold mb-1">
                    <span class="ws-counter" data-target="24" data-suffix="/7">24/7</span>
                </div>
                <div class="text-blue-200 font-medium">Support</div>
            </div>
            <div data-reveal data-reveal-delay="0.3">
                <div class="text-5xl font-extrabold mb-1">
                    <span class="ws-counter" data-target="7" data-suffix=" Tage">7 Tage</span>
                </div>
                <div class="text-blue-200 font-medium">Backup-History</div>
            </div>
        </div>
    </div>
</section>

<!-- Pakete -->
<section id="pakete" class="py-16 bg-gray-50">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-12" data-reveal>
            <h2 class="text-3xl font-extrabold text-gray-900 mb-3">Wähle dein Paket</h2>
            <p class="text-gray-500 text-lg">Bezahlst du heute, bist du heute online. Monatlich kündbar, keine versteckten Kosten.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
            <?php foreach ($packages as $pi => $pkg):
                $col = $colorMap[$pkg['color']];
            ?>
            <div class="relative bg-white rounded-2xl shadow-lg border-2 <?= $pkg['popular'] ? 'border-purple-500 scale-105' : 'border-gray-100' ?> flex flex-col overflow-hidden transition-transform hover:-translate-y-1 hover:shadow-xl duration-200 ws-shine" data-reveal data-reveal-delay="<?= $pi * 0.1 ?>">
                <?php if ($pkg['popular']): ?>
                <div class="bg-gradient-to-r from-purple-600 to-purple-700 text-white text-xs font-bold text-center py-2 tracking-widest uppercase">
                    ⭐ Beliebtestes Paket
                </div>
                <?php endif; ?>

                <div class="p-7 flex-1">
                    <h3 class="text-2xl font-extrabold text-gray-900 mb-1"><?= $pkg['name'] ?></h3>
                    <div class="text-4xl font-extrabold <?= $col['price'] ?> mb-1">
                        <?= number_format($pkg['price'], 2, ',', '.') ?> €
                    </div>
                    <div class="text-sm text-gray-400 mb-6">pro Monat, inkl. MwSt.</div>

                    <ul class="space-y-3 mb-8">
                        <?php foreach ([
                            ['fas fa-hdd',      $pkg['storage_gb'] . ' GB SSD Speicher'],
                            ['fas fa-globe',    $pkg['domains'] . ' Domains'],
                            ['fas fa-sitemap',  ($pkg['subdomains'] < 0 ? 'Unbegrenzt' : $pkg['subdomains']) . ' Subdomains'],
                            ['fas fa-database', $pkg['databases'] . ' Datenbank' . ($pkg['databases'] > 1 ? 'en' : '')],
                            ['fas fa-envelope', $pkg['email_accounts'] . ' E-Mail-Konto' . ($pkg['email_accounts'] > 1 ? 's' : '')],
                            ['fas fa-user',     $pkg['ftp_users'] . ' FTP-Benutzer'],
                        ] as [$icon, $label]): ?>
                        <li class="flex items-center gap-3 text-sm text-gray-700">
                            <span class="w-5 h-5 rounded-full bg-green-100 flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-check text-green-600 text-xs"></i>
                            </span>
                            <?= $label ?>
                        </li>
                        <?php endforeach; ?>
                        <li class="flex items-center gap-3 text-sm text-gray-700">
                            <span class="w-5 h-5 rounded-full bg-green-100 flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-check text-green-600 text-xs"></i>
                            </span>
                            SSL-Zertifikat inklusive
                        </li>
                        <li class="flex items-center gap-3 text-sm text-gray-700">
                            <span class="w-5 h-5 rounded-full bg-green-100 flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-check text-green-600 text-xs"></i>
                            </span>
                            Plesk Obsidian Zugang
                        </li>
                    </ul>

                    <?php if (isLoggedIn()): ?>
                    <a href="/dashboard/webspaces/order?package=<?= $pkg['slug'] ?>"
                       class="block w-full py-3 text-center bg-gradient-to-r <?= $col['btn'] ?> text-white font-bold rounded-xl transition-all shadow-md text-sm">
                        <i class="fas fa-shopping-cart mr-2"></i>Jetzt bestellen
                    </a>
                    <?php else: ?>
                    <a href="/register?redirect=/dashboard/webspaces/order?package=<?= $pkg['slug'] ?>"
                       class="block w-full py-3 text-center bg-gradient-to-r <?= $col['btn'] ?> text-white font-bold rounded-xl transition-all shadow-md text-sm">
                        <i class="fas fa-user-plus mr-2"></i>Jetzt bestellen
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <p class="text-center text-sm text-gray-400 mt-8">
            <i class="fas fa-lock mr-1"></i>Sichere Zahlung über Mollie &nbsp;·&nbsp;
            <i class="fas fa-sync-alt mr-1"></i>Monatlich kündbar &nbsp;·&nbsp;
            <i class="fas fa-headset mr-1"></i>Support auf Deutsch
        </p>
    </div>
</section>

<!-- FAQ -->
<section class="py-16 bg-white">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
        <h2 class="text-3xl font-extrabold text-gray-900 text-center mb-10" data-reveal>Häufige Fragen</h2>
        <div class="space-y-4" id="faq">
            <?php foreach ([
                ['Wie schnell ist mein Webspace aktiv?', 'Dein Webspace wird vollautomatisch direkt nach erfolgreicher Zahlung eingerichtet. Du erhältst deine Zugangsdaten sofort im Dashboard.'],
                ['Kann ich meinen Webspace kündigen?', 'Ja, du kannst jederzeit monatlich kündigen. Dein Webspace bleibt bis zum Ende des bezahlten Monats aktiv.'],
                ['Brauche ich eine eigene Domain?', 'Nein – du kannst eine kostenlose Subdomain unter dohmeyer-systems.de nutzen, z.B. meinshop.dohmeyer-systems.de. Eigene Domains sind natürlich auch möglich.'],
                ['Was ist Plesk Obsidian?', 'Plesk Obsidian ist ein professionelles Hosting-Control-Panel. Du kannst damit Domains, E-Mails, Datenbanken und FTP-Zugänge einfach selbst verwalten.'],
                ['Gibt es automatische Backups?', 'Ja, wir erstellen täglich Backups mit einer 7-tägigen Aufbewahrungszeit.'],
            ] as $i => [$q, $a]): ?>
            <div class="border border-gray-200 rounded-xl overflow-hidden" data-reveal data-reveal-delay="<?= $i * 0.08 ?>">
                <button onclick="toggleFaq(<?= $i ?>)"
                        class="w-full flex items-center justify-between px-6 py-4 text-left font-semibold text-gray-900 hover:bg-gray-50 transition-colors">
                    <?= $q ?>
                    <i class="fas fa-chevron-down text-gray-400 transition-transform duration-200" id="faq-chevron-<?= $i ?>"></i>
                </button>
                <div id="faq-<?= $i ?>" class="hidden px-6 pb-4 text-gray-600 text-sm leading-relaxed">
                    <?= $a ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- CTA -->
<section class="py-16 bg-gradient-to-r from-blue-600 to-indigo-700 text-white text-center">
    <div class="max-w-2xl mx-auto px-4">
        <h2 class="text-3xl font-extrabold mb-4" data-reveal>Webspace in Minuten – nicht Tagen.</h2>
        <p class="text-blue-100 text-lg mb-8" data-reveal data-reveal-delay="0.1">Paket wählen, bezahlen, loslegen. Kein Warten auf manuelle Freischaltung.</p>
        <a href="#pakete"
           class="ws-mag inline-flex items-center gap-2 px-8 py-4 bg-white text-blue-700 font-bold rounded-xl shadow-xl text-lg" data-reveal data-reveal-delay="0.2">
            <i class="fas fa-rocket"></i> Paket wählen
        </a>
    </div>
</section>

<style>
[data-reveal]{opacity:0;transform:translateY(30px);transition:opacity .6s ease,transform .6s ease;}
[data-reveal].revealed{opacity:1;transform:none;}
#ws-cursor{display:inline-block;width:2px;height:1.2em;background:white;vertical-align:middle;margin-left:2px;animation:wsBlink .8s step-end infinite;}
@keyframes wsBlink{0%,100%{opacity:1;}50%{opacity:0;}}
.ws-blob{position:absolute;border-radius:50%;filter:blur(80px);animation:wsBlobFloat 12s ease-in-out infinite alternate;pointer-events:none;}
@keyframes wsBlobFloat{from{transform:translateY(0) scale(1);}to{transform:translateY(-28px) scale(1.07);}}
.ws-scroll-indicator{position:absolute;bottom:28px;left:50%;transform:translateX(-50%);display:flex;flex-direction:column;align-items:center;gap:6px;z-index:2;}
.ws-scroll-indicator span{display:block;width:8px;height:8px;border-radius:50%;background:rgba(255,255,255,.6);animation:wsScrollBounce 1.4s ease-in-out infinite;}
.ws-scroll-indicator span:nth-child(2){animation-delay:.2s;}
.ws-scroll-indicator span:nth-child(3){animation-delay:.4s;}
@keyframes wsScrollBounce{0%,100%{opacity:.3;transform:translateY(0);}50%{opacity:1;transform:translateY(6px);}}
.ws-shine{position:relative;overflow:hidden;}
.ws-shine::after{content:'';position:absolute;top:-50%;left:-75%;width:50%;height:200%;background:linear-gradient(120deg,rgba(255,255,255,0) 0%,rgba(255,255,255,.18) 50%,rgba(255,255,255,0) 100%);transform:skewX(-20deg);transition:left .55s ease;pointer-events:none;}
.ws-shine:hover::after{left:125%;}
.ws-mag{display:inline-flex;align-items:center;transform-style:preserve-3d;will-change:transform;}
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
    const canvas = document.getElementById('wsCanvas');
    if(canvas){
        const ctx = canvas.getContext('2d');
        let W, H, pts = [];
        const N = 45, MAX_DIST = 120;
        function resize(){ W = canvas.width = canvas.offsetWidth; H = canvas.height = canvas.offsetHeight; }
        resize();
        window.addEventListener('resize', resize);
        for(let i = 0; i < N; i++) pts.push({
            x: Math.random()*W, y: Math.random()*H,
            vx: (Math.random()-.5)*.55, vy: (Math.random()-.5)*.55,
            r: Math.random()*2+1
        });
        function draw(){
            ctx.clearRect(0,0,W,H);
            pts.forEach(p=>{
                p.x += p.vx; p.y += p.vy;
                if(p.x<0||p.x>W) p.vx*=-1;
                if(p.y<0||p.y>H) p.vy*=-1;
                ctx.beginPath(); ctx.arc(p.x,p.y,p.r,0,Math.PI*2);
                ctx.fillStyle='rgba(147,197,253,.7)'; ctx.fill();
            });
            for(let i=0;i<pts.length;i++) for(let j=i+1;j<pts.length;j++){
                const dx=pts[i].x-pts[j].x, dy=pts[i].y-pts[j].y, d=Math.sqrt(dx*dx+dy*dy);
                if(d<MAX_DIST){
                    ctx.beginPath(); ctx.moveTo(pts[i].x,pts[i].y); ctx.lineTo(pts[j].x,pts[j].y);
                    ctx.strokeStyle=`rgba(147,197,253,${.45*(1-d/MAX_DIST)})`; ctx.lineWidth=.6; ctx.stroke();
                }
            }
            requestAnimationFrame(draw);
        }
        draw();
    }

    /* ---------- typewriter ---------- */
    const twEl = document.getElementById('ws-tw');
    if(twEl){
        const words = ['Agenturen','Freelancer','Online-Shops','WordPress-Sites','Startups','Portfolios'];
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
    document.querySelectorAll('.ws-counter').forEach(el=>counterObs.observe(el));

    /* ---------- magnetic buttons ---------- */
    document.querySelectorAll('.ws-mag').forEach(btn=>{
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
function toggleFaq(i) {
    const el      = document.getElementById('faq-' + i);
    const chevron = document.getElementById('faq-chevron-' + i);
    el.classList.toggle('hidden');
    chevron.classList.toggle('rotate-180');
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';
?>
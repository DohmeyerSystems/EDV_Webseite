<?php
$pageTitle = 'Webspace Reselling – ' . SITE_NAME;
$pageDescription = 'Werde Webspace Reseller bei Dohmeyer Systems. Biete deinen Kunden professionelles Webspace Hosting unter deiner eigenen Marke an.';

$plans = [
    [
        'name'      => 'Starter Reseller',
        'price'     => 19.99,
        'storage'   => 50,
        'slots'     => 10,
        'domains'   => 25,
        'color'     => 'blue',
        'popular'   => false,
        'features'  => [
            '50 GB SSD Speicher gesamt',
            'Bis zu 10 Hosting-Accounts',
            '25 Domains verwaltbar',
            'Plesk Reseller-Zugang',
            'Weiterverkauf mit eigenem Branding',
            'Technischer Support inklusive',
        ],
    ],
    [
        'name'      => 'Business Reseller',
        'price'     => 39.99,
        'storage'   => 150,
        'slots'     => 30,
        'domains'   => 100,
        'color'     => 'purple',
        'popular'   => true,
        'features'  => [
            '150 GB SSD Speicher gesamt',
            'Bis zu 30 Hosting-Accounts',
            '100 Domains verwaltbar',
            'Plesk Reseller-Zugang',
            'White-Label Branding',
            'Prioritäts-Support',
            'Eigene Nameserver möglich',
        ],
    ],
    [
        'name'      => 'Pro Reseller',
        'price'     => 69.99,
        'storage'   => 400,
        'slots'     => -1,
        'domains'   => -1,
        'color'     => 'orange',
        'popular'   => false,
        'features'  => [
            '400 GB SSD Speicher gesamt',
            'Unbegrenzte Hosting-Accounts',
            'Unbegrenzte Domains',
            'Plesk Reseller-Zugang (voll)',
            'Vollständiges White-Label',
            'Dedizierter Ansprechpartner',
            'Eigene Nameserver inklusive',
            'WHMCS-Integration möglich',
        ],
    ],
];

$colorMap = [
    'blue'   => ['gradient' => 'from-blue-600 to-blue-700',   'price' => 'text-blue-600',   'border' => 'border-blue-500',   'btn' => 'from-blue-600 to-blue-700 hover:from-blue-700 hover:to-blue-800',   'badge' => 'bg-blue-100 text-blue-700'],
    'purple' => ['gradient' => 'from-purple-600 to-purple-700', 'price' => 'text-purple-600', 'border' => 'border-purple-500', 'btn' => 'from-purple-600 to-purple-700 hover:from-purple-700 hover:to-purple-800', 'badge' => 'bg-purple-100 text-purple-700'],
    'orange' => ['gradient' => 'from-orange-500 to-orange-600', 'price' => 'text-orange-600', 'border' => 'border-orange-500', 'btn' => 'from-orange-500 to-orange-600 hover:from-orange-600 hover:to-orange-700', 'badge' => 'bg-orange-100 text-orange-700'],
];

ob_start();
?>

<!-- Hero -->
<section class="bg-gradient-to-br from-gray-900 via-blue-900 to-indigo-900 text-white py-20 relative overflow-hidden">
    <canvas id="rsCanvas" style="position:absolute;inset:0;width:100%;height:100%;z-index:1;pointer-events:none;"></canvas>
    <div class="rs-blob" style="width:280px;height:280px;top:8%;left:6%;background:radial-gradient(circle,rgba(96,165,250,.5),transparent 70%);animation-delay:0s;"></div>
    <div class="rs-blob" style="width:360px;height:360px;bottom:4%;right:5%;background:radial-gradient(circle,rgba(167,139,250,.45),transparent 70%);animation-delay:-5s;"></div>
    <div class="rs-blob" style="width:240px;height:240px;top:40%;left:45%;background:radial-gradient(circle,rgba(99,102,241,.4),transparent 70%);animation-delay:-2.5s;"></div>
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 relative text-center" style="z-index:2;">
        <div class="inline-flex items-center gap-2 bg-blue-500/20 border border-blue-400/30 rounded-full px-4 py-2 text-sm text-blue-200 mb-6">
            <i class="fas fa-handshake"></i> Webspace Reselling Partner-Programm
        </div>
        <h1 class="text-4xl md:text-6xl font-extrabold mb-6 leading-tight">
            Webspace Reselling<br>
            <span class="text-transparent bg-clip-text bg-gradient-to-r from-blue-300 to-purple-300">unter deiner Marke</span>
        </h1>

        <div class="flex items-center justify-center gap-2 text-xl md:text-2xl font-semibold text-blue-200 mb-6" style="min-height:2.25rem;">
            <span>Ideal für</span>
            <span id="rs-tw" class="text-white font-bold"></span><span id="rs-cursor"></span>
        </div>

        <p class="text-xl text-blue-100 max-w-3xl mx-auto mb-10">
            Du bietest es an, wir betreiben es. Deine Kunden sehen deinen Namen – wir bleiben im Hintergrund und kümmern uns um die Infrastruktur.
        </p>
        <div class="flex flex-col sm:flex-row gap-4 justify-center">
            <a href="#pakete"
               class="rs-mag inline-flex items-center gap-2 px-8 py-4 bg-white text-blue-900 font-bold rounded-xl shadow-xl text-lg">
                <i class="fas fa-rocket"></i> Pakete ansehen
            </a>
            <a href="mailto:<?= SITE_EMAIL ?>"
               class="rs-mag inline-flex items-center gap-2 px-8 py-4 bg-blue-500/20 border border-blue-400/40 text-white font-bold rounded-xl text-lg">
                <i class="fas fa-envelope"></i> Kontakt aufnehmen
            </a>
        </div>
    </div>

    <div class="rs-scroll-indicator">
        <span></span><span></span><span></span>
    </div>
</section>

<!-- Why Resell -->
<section class="py-16 bg-white">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-12" data-reveal>
            <h2 class="text-3xl font-extrabold text-gray-900 mb-3">Was du bekommst – und was du nicht brauchst.</h2>
            <p class="text-gray-500 text-lg max-w-2xl mx-auto">Du baust das Kundenverhältnis, wir bauen die Infrastruktur. Kein Serverwartungs-Stress, keine Supportnächte für Technikprobleme.</p>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
            <?php foreach ([
                ['fas fa-tag',         'text-blue-500',   'bg-blue-50',   'Eigenes Branding',       'Präsentiere das Hosting unter deiner eigenen Marke. Deine Kunden sehen nur deinen Namen.'],
                ['fas fa-euro-sign',   'text-green-500',  'bg-green-50',  'Attraktive Margen',      'Kaufe günstig ein und verkaufe zu deinen eigenen Preisen. Du bestimmst deine Marge.'],
                ['fas fa-headset',     'text-purple-500', 'bg-purple-50', 'Technischer Support',    'Wir kümmern uns um die Infrastruktur, du kümmerst dich um deine Kunden.'],
                ['fas fa-tachometer-alt','text-orange-500','bg-orange-50','Hochleistungs-Infra',    'NVMe SSD, schnelle Anbindung und tägliche Backups – alles inklusive.'],
                ['fas fa-shield-alt',  'text-red-500',    'bg-red-50',    'Sicherheit inklusive',   'SSL-Zertifikate, DDoS-Schutz und regelmäßige Updates sind Standard.'],
                ['fas fa-plug',        'text-indigo-500', 'bg-indigo-50', 'Plesk Reseller-Panel',   'Vollständiger Zugriff auf Plesk mit eigenem Reseller-Panel zum Verwalten aller Accounts.'],
            ] as $fi => [$icon, $color, $bg, $title, $desc]): ?>
            <div class="p-6 rounded-2xl <?= $bg ?> border border-gray-100 rs-shine overflow-hidden" data-reveal data-reveal-delay="<?= ($fi % 3) * 0.1 ?>">
                <div class="w-12 h-12 rounded-xl bg-white shadow flex items-center justify-center mb-4">
                    <i class="<?= $icon ?> text-xl <?= $color ?>"></i>
                </div>
                <h3 class="font-bold text-gray-900 mb-2"><?= $title ?></h3>
                <p class="text-sm text-gray-600 leading-relaxed"><?= $desc ?></p>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Counter Strip -->
<section class="py-16 bg-gradient-to-r from-gray-900 via-blue-900 to-indigo-900 text-white">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-8 text-center">
            <div data-reveal>
                <div class="text-5xl font-extrabold mb-1">
                    <span class="rs-counter" data-target="10" data-suffix="+">10+</span>
                </div>
                <div class="text-blue-200 font-medium">Reseller aktiv</div>
            </div>
            <div data-reveal data-reveal-delay="0.1">
                <div class="text-5xl font-extrabold mb-1">
                    <span class="rs-counter" data-target="400" data-suffix=" GB">400 GB</span>
                </div>
                <div class="text-blue-200 font-medium">Max. SSD Speicher</div>
            </div>
            <div data-reveal data-reveal-delay="0.2">
                <div class="text-5xl font-extrabold mb-1">
                    <span class="rs-counter" data-target="99" data-suffix=".9%">99.9%</span>
                </div>
                <div class="text-blue-200 font-medium">Uptime</div>
            </div>
            <div data-reveal data-reveal-delay="0.3">
                <div class="text-5xl font-extrabold mb-1">
                    <span class="rs-counter" data-target="24" data-suffix="/7">24/7</span>
                </div>
                <div class="text-blue-200 font-medium">Support</div>
            </div>
        </div>
    </div>
</section>

<!-- Pakete -->
<section id="pakete" class="py-16 bg-gray-50">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-12" data-reveal>
            <h2 class="text-3xl font-extrabold text-gray-900 mb-3">Reseller-Pakete</h2>
            <p class="text-gray-500 text-lg">Monatlich kündbar. Sofort nach Freischaltung einsatzbereit.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
            <?php foreach ($plans as $pi => $plan):
                $col = $colorMap[$plan['color']];
            ?>
            <div class="relative bg-white rounded-2xl shadow-lg border-2 <?= $plan['popular'] ? 'border-purple-500 scale-105' : 'border-gray-100' ?> flex flex-col overflow-hidden transition-transform hover:-translate-y-1 hover:shadow-xl duration-200 rs-shine" data-reveal data-reveal-delay="<?= $pi * 0.1 ?>">
                <?php if ($plan['popular']): ?>
                <div class="bg-gradient-to-r from-purple-600 to-purple-700 text-white text-xs font-bold text-center py-2 tracking-widest uppercase">
                    ⭐ Beliebtestes Paket
                </div>
                <?php endif; ?>

                <div class="p-7 flex-1 flex flex-col">
                    <h3 class="text-xl font-extrabold text-gray-900 mb-1"><?= $plan['name'] ?></h3>
                    <div class="text-4xl font-extrabold <?= $col['price'] ?> mb-1">
                        <?= number_format($plan['price'], 2, ',', '.') ?> €
                    </div>
                    <div class="text-sm text-gray-400 mb-6">pro Monat, inkl. MwSt.</div>

                    <ul class="space-y-3 mb-8 flex-1">
                        <?php foreach ($plan['features'] as $feature): ?>
                        <li class="flex items-start gap-3 text-sm text-gray-700">
                            <span class="w-5 h-5 rounded-full bg-green-100 flex items-center justify-center flex-shrink-0 mt-0.5">
                                <i class="fas fa-check text-green-600 text-xs"></i>
                            </span>
                            <?= htmlspecialchars($feature) ?>
                        </li>
                        <?php endforeach; ?>
                    </ul>

                    <a href="mailto:<?= SITE_EMAIL ?>?subject=Reseller+Anfrage:+<?= urlencode($plan['name']) ?>"
                       class="block w-full py-3 text-center bg-gradient-to-r <?= $col['btn'] ?> text-white font-bold rounded-xl transition-all shadow-md text-sm">
                        <i class="fas fa-envelope mr-2"></i>Paket anfragen
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <p class="text-center text-sm text-gray-400 mt-8">
            <i class="fas fa-info-circle mr-1"></i>Reseller-Pakete werden manuell freigeschaltet. Bitte kontaktiere uns per E-Mail.
        </p>
    </div>
</section>

<!-- How it works -->
<section class="py-16 bg-white">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <h2 class="text-3xl font-extrabold text-gray-900 text-center mb-12" data-reveal>So funktioniert's</h2>
        <div class="space-y-6">
            <?php foreach ([
                ['1', 'blue',   'Paket anfragen',         'Schreib uns eine E-Mail mit dem gewünschten Reseller-Paket. Wir melden uns innerhalb von 24 Stunden.'],
                ['2', 'purple', 'Account einrichten',     'Nach Freischaltung erhältst du Zugang zum Plesk Reseller-Panel und kannst sofort loslegen.'],
                ['3', 'green',  'Hosting-Accounts anlegen','Erstelle für jeden deiner Kunden einen eigenen Hosting-Account direkt über das Plesk-Panel.'],
                ['4', 'orange', 'Verdiene deine Marge',   'Setze deine eigenen Preise, stelle deinen Kunden Rechnung und behalte den Gewinn.'],
            ] as $si => [$step, $color, $title, $desc]): ?>
            <div class="flex gap-5 items-start" data-reveal data-reveal-delay="<?= $si * 0.1 ?>">
                <div class="w-10 h-10 rounded-full bg-<?= $color ?>-100 border-2 border-<?= $color ?>-400 flex items-center justify-center font-extrabold text-<?= $color ?>-700 flex-shrink-0 text-lg">
                    <?= $step ?>
                </div>
                <div class="pt-1">
                    <div class="font-bold text-gray-900 mb-1"><?= $title ?></div>
                    <div class="text-gray-500 text-sm leading-relaxed"><?= $desc ?></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- FAQ -->
<section class="py-16 bg-gray-50">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
        <h2 class="text-3xl font-extrabold text-gray-900 text-center mb-10" data-reveal>Was Reseller wissen wollen</h2>
        <div class="space-y-4">
            <?php foreach ([
                ['Kann ich das Hosting unter meiner eigenen Marke anbieten?',   'Ja, vollständig. Deine Kunden sehen nur deinen Markennamen. Wir agieren als stiller Partner im Hintergrund.'],
                ['Wie schnell werde ich als Reseller freigeschaltet?',           'Nach Eingang deiner Anfrage und Zahlungsbestätigung schalten wir deinen Account in der Regel innerhalb von 24 Stunden frei.'],
                ['Kann ich eigene Nameserver verwenden?',                        'Ab dem Business Reseller-Paket ist der Einsatz eigener Nameserver möglich. Im Pro-Paket sind sie inklusive.'],
                ['Gibt es eine WHMCS-Integration?',                              'Im Pro-Paket kann eine WHMCS-Anbindung eingerichtet werden. Sprich uns dazu gerne direkt an.'],
                ['Kann ich das Paket jederzeit wechseln?',                       'Ja, du kannst jederzeit auf ein größeres Paket upgraden. Ein Downgrade ist zum Ende des Monats möglich.'],
            ] as $i => [$q, $a]): ?>
            <div class="border border-gray-200 rounded-xl overflow-hidden bg-white" data-reveal data-reveal-delay="<?= $i * 0.08 ?>">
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
<section class="py-16 bg-gradient-to-r from-blue-700 to-indigo-800 text-white text-center">
    <div class="max-w-2xl mx-auto px-4">
        <h2 class="text-3xl font-extrabold mb-4" data-reveal>Dein Reseller-Account – in 24 Stunden aktiv.</h2>
        <p class="text-blue-100 text-lg mb-8" data-reveal data-reveal-delay="0.1">Anfragen, freischalten, loslegen. Wir richten alles ein – du kümmerst dich um deine Kunden.</p>
        <a href="mailto:<?= SITE_EMAIL ?>?subject=Webspace+Reselling+Anfrage"
           class="rs-mag inline-flex items-center gap-2 px-8 py-4 bg-white text-blue-700 font-bold rounded-xl shadow-xl text-lg" data-reveal data-reveal-delay="0.2">
            <i class="fas fa-paper-plane"></i> Jetzt anfragen
        </a>
    </div>
</section>

<style>
[data-reveal]{opacity:0;transform:translateY(30px);transition:opacity .6s ease,transform .6s ease;}
[data-reveal].revealed{opacity:1;transform:none;}
#rs-cursor{display:inline-block;width:2px;height:1.2em;background:white;vertical-align:middle;margin-left:2px;animation:rsBlink .8s step-end infinite;}
@keyframes rsBlink{0%,100%{opacity:1;}50%{opacity:0;}}
.rs-blob{position:absolute;border-radius:50%;filter:blur(80px);animation:rsBlobFloat 14s ease-in-out infinite alternate;pointer-events:none;}
@keyframes rsBlobFloat{from{transform:translateY(0) scale(1);}to{transform:translateY(-28px) scale(1.07);}}
.rs-scroll-indicator{position:absolute;bottom:28px;left:50%;transform:translateX(-50%);display:flex;flex-direction:column;align-items:center;gap:6px;z-index:2;}
.rs-scroll-indicator span{display:block;width:8px;height:8px;border-radius:50%;background:rgba(255,255,255,.6);animation:rsScrollBounce 1.4s ease-in-out infinite;}
.rs-scroll-indicator span:nth-child(2){animation-delay:.2s;}
.rs-scroll-indicator span:nth-child(3){animation-delay:.4s;}
@keyframes rsScrollBounce{0%,100%{opacity:.3;transform:translateY(0);}50%{opacity:1;transform:translateY(6px);}}
.rs-shine{position:relative;overflow:hidden;}
.rs-shine::after{content:'';position:absolute;top:-50%;left:-75%;width:50%;height:200%;background:linear-gradient(120deg,rgba(255,255,255,0) 0%,rgba(255,255,255,.18) 50%,rgba(255,255,255,0) 100%);transform:skewX(-20deg);transition:left .55s ease;pointer-events:none;}
.rs-shine:hover::after{left:125%;}
.rs-mag{display:inline-flex;align-items:center;transform-style:preserve-3d;will-change:transform;}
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
    const canvas = document.getElementById('rsCanvas');
    if(canvas){
        const ctx = canvas.getContext('2d');
        let W, H, pts = [];
        const N = 50, MAX_DIST = 125;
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
                ctx.fillStyle='rgba(147,197,253,.65)'; ctx.fill();
            });
            for(let i=0;i<pts.length;i++) for(let j=i+1;j<pts.length;j++){
                const dx=pts[i].x-pts[j].x, dy=pts[i].y-pts[j].y, d=Math.sqrt(dx*dx+dy*dy);
                if(d<MAX_DIST){
                    ctx.beginPath(); ctx.moveTo(pts[i].x,pts[i].y); ctx.lineTo(pts[j].x,pts[j].y);
                    ctx.strokeStyle=`rgba(167,139,250,${.45*(1-d/MAX_DIST)})`; ctx.lineWidth=.6; ctx.stroke();
                }
            }
            requestAnimationFrame(draw);
        }
        draw();
    }

    /* ---------- typewriter ---------- */
    const twEl = document.getElementById('rs-tw');
    if(twEl){
        const words = ['Agenturen','Web-Designer','IT-Dienstleister','Freelancer','Startups','Digital-Agenturen'];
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
    document.querySelectorAll('.rs-counter').forEach(el=>counterObs.observe(el));

    /* ---------- magnetic buttons ---------- */
    document.querySelectorAll('.rs-mag').forEach(btn=>{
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
include __DIR__ . '/../../templates/layout.php';
?>
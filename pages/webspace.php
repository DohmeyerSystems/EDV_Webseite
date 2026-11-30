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

$hideFooterCta = true; // eigenes Schluss-Band

ob_start();
?>

<?php
$wsRows = '';
foreach ([['meinshop.de', 'SSL aktiv'], ['blog.meinshop.de', 'SSL aktiv'], ['mail.meinshop.de', '3 Postfächer']] as [$d, $s]) {
    $wsRows .= '<div class="flex items-center justify-between gap-3 px-4 py-3" style="border-top:1px solid rgba(255,255,255,.06)">'
        . '<span class="flex items-center gap-3 min-w-0"><i class="fas fa-globe" style="color:#7D8DA8"></i><span class="font-mono text-sm truncate" style="color:#DCE3EE">' . $d . '</span></span>'
        . '<span class="text-xs px-2 py-1 rounded-md flex-shrink-0" style="background:rgba(74,222,128,.12);color:#86EFAC">' . $s . '</span></div>';
}
$wsAside = '<div class="relative pt-6 pb-10"><div class="rounded-[14px] overflow-hidden" style="background:#0A1424;border:1px solid rgba(255,255,255,.10);box-shadow:0 30px 80px rgba(0,0,0,.45);">'
    . '<div class="flex items-center justify-between px-4 py-3"><span class="text-sm font-semibold text-white">Plesk Obsidian · Domains</span><span class="text-xs" style="color:#A8B3C5">Medium-Paket</span></div>'
    . $wsRows
    . '<div class="grid grid-cols-3 gap-2 p-4" style="border-top:1px solid rgba(255,255,255,.06)">'
    . '<div><div class="text-xs" style="color:#A8B3C5">Speicher</div><div class="font-display font-bold text-white">4,2 / 20 GB</div></div>'
    . '<div><div class="text-xs" style="color:#A8B3C5">Datenbanken</div><div class="font-display font-bold text-white">2 / 5</div></div>'
    . '<div><div class="text-xs" style="color:#A8B3C5">Backup</div><div class="font-display font-bold text-white">heute 03:00</div></div></div></div>'
    . '<div class="absolute right-0 top-0 flex items-center gap-3 rounded-xl px-4 py-3 bg-white" style="color:#0E1A2B;box-shadow:0 16px 40px rgba(0,0,0,.35);">'
    . '<span class="w-9 h-9 rounded-lg grid place-items-center" style="background:#F4ECDC;color:#8A6A2C"><i class="fas fa-bolt"></i></span>'
    . '<span class="flex flex-col leading-tight"><strong class="text-sm">Sofort aktiv</strong><span class="text-xs" style="color:#556274">nach Zahlung</span></span></div></div>';

echo ds_hero([
    'eyebrow' => 'Managed Webspace · Plesk Obsidian · Rechenzentrum Deutschland',
    'title'   => 'Webspace, <span class="text-gold-300">der einfach läuft.</span>',
    'text'    => 'Plesk-Vollzugang, tägliche Backups und SSL ohne Aufpreis – ab dem ersten Tag. Kein Support-Ticket, kein Warten auf Freischaltung.',
    'buttons' => [
        ['label' => 'Paket wählen', 'href' => '#pakete', 'variant' => 'gold', 'icon' => 'fa-arrow-right'],
        ['label' => 'Häufige Fragen', 'href' => '#faq', 'variant' => 'ghost-dark'],
    ],
    'chips' => [
        ['icon' => 'fas fa-lock', 'label' => 'SSL inklusive'],
        ['icon' => 'fas fa-hard-drive', 'label' => 'NVMe-SSD'],
        ['icon' => 'fas fa-rotate', 'label' => 'Tägliche Backups'],
    ],
    'aside' => $wsAside,
]);
?>

<!-- Vorteile -->
<section class="py-16 md:py-20">
    <div class="ds-container">
        <?php echo ds_section_head('Inklusive', 'Alles drin, was eine Website braucht.', 'Ohne Aufpreis in jedem Paket – vom ersten Tag an.'); ?>
        <?php echo ds_feature_grid([
            ['icon' => 'fa-shield-halved', 'title' => 'SSL inklusive', 'text' => 'Kostenloses Let&#39;s-Encrypt-Zertifikat für jede Domain, automatisch verlängert.'],
            ['icon' => 'fa-gauge-high', 'title' => 'NVMe-SSD-Speicher', 'text' => 'Schnelle Ladezeiten für Website, Shop und Datenbank.'],
            ['icon' => 'fa-headset', 'title' => 'Deutscher Support', 'text' => 'Direkter Kontakt auf Deutsch – ohne Callcenter.'],
            ['icon' => 'fa-rotate', 'title' => 'Tägliche Backups', 'text' => '7 Tage Backup-Historie, damit nichts verloren geht.'],
        ], 240); ?>
    </div>
</section>

<?php echo ds_stats([
    ['value' => '100+', 'label' => 'Webspaces aktiv'],
    ['value' => '99,9 %', 'label' => 'Uptime'],
    ['value' => '24/7', 'label' => 'Support'],
    ['value' => '7 Tage', 'label' => 'Backup-Historie'],
]); ?>

<!-- Pakete -->
<section id="pakete" class="py-16 md:py-24 bg-white" style="border-bottom:1px solid #E1E6EE;">
    <div class="ds-container">
        <?php echo ds_section_head('Pakete', 'Wähle dein Paket', 'Bezahlst du heute, bist du heute online. Monatlich kündbar, keine versteckten Kosten.', true); ?>
        <div class="grid gap-6 items-stretch max-w-5xl mx-auto" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,280px),1fr));">
            <?php foreach ($packages as $pkg):
                $href = isLoggedIn() ? '/dashboard/webspaces/order?package=' . $pkg['slug'] : '/register?redirect=/dashboard/webspaces/order?package=' . $pkg['slug'];
                echo ds_price_card([
                    'name'     => $pkg['name'],
                    'price'    => $pkg['price'],
                    'unit'     => '/ Monat inkl. MwSt.',
                    'featured' => $pkg['popular'],
                    'badge'    => $pkg['popular'] ? 'Beliebtestes Paket' : '',
                    'specs'    => [[$pkg['storage_gb'] . ' GB', 'SSD'], [$pkg['domains'], 'Domains'], [$pkg['databases'], 'Datenbanken']],
                    'features' => [
                        ($pkg['subdomains'] < 0 ? 'Unbegrenzte' : $pkg['subdomains']) . ' Subdomains',
                        $pkg['email_accounts'] . ' E-Mail-Konto' . ($pkg['email_accounts'] > 1 ? 's' : ''),
                        $pkg['ftp_users'] . ' FTP-Benutzer',
                        'SSL-Zertifikat inklusive',
                        'Plesk-Obsidian-Zugang',
                    ],
                    'cta'      => ['label' => 'Jetzt bestellen', 'href' => $href],
                ]);
            endforeach; ?>
        </div>
        <p class="text-center text-sm mt-8" style="color:#556274">
            <i class="fas fa-lock mr-1" aria-hidden="true"></i>Sichere Zahlung über Stripe &nbsp;·&nbsp;
            <i class="fas fa-rotate mr-1" aria-hidden="true"></i>Monatlich kündbar &nbsp;·&nbsp;
            <i class="fas fa-headset mr-1" aria-hidden="true"></i>Support auf Deutsch
        </p>
    </div>
</section>

<!-- FAQ -->
<section id="faq" class="py-16 md:py-24">
    <div class="ds-container">
        <?php echo ds_section_head('FAQ', 'Häufige Fragen', '', true); ?>
        <?php echo ds_faq([
            ['q' => 'Wie schnell ist mein Webspace aktiv?', 'a' => 'Dein Webspace wird vollautomatisch direkt nach erfolgreicher Zahlung eingerichtet. Du erhältst deine Zugangsdaten sofort im Dashboard.'],
            ['q' => 'Kann ich meinen Webspace kündigen?', 'a' => 'Ja, du kannst jederzeit monatlich kündigen. Dein Webspace bleibt bis zum Ende des bezahlten Monats aktiv.'],
            ['q' => 'Brauche ich eine eigene Domain?', 'a' => 'Nein – du kannst eine kostenlose Subdomain unter dohmeyer-systems.de nutzen, z. B. meinshop.dohmeyer-systems.de. Eigene Domains sind natürlich auch möglich.'],
            ['q' => 'Was ist Plesk Obsidian?', 'a' => 'Plesk Obsidian ist ein professionelles Hosting-Control-Panel. Du kannst damit Domains, E-Mails, Datenbanken und FTP-Zugänge einfach selbst verwalten.'],
            ['q' => 'Gibt es automatische Backups?', 'a' => 'Ja, wir erstellen täglich Backups mit einer 7-tägigen Aufbewahrungszeit.'],
        ]); ?>
    </div>
</section>

<?php echo ds_cta_band('Webspace in Minuten – nicht Tagen.', 'Paket wählen, bezahlen, loslegen. Kein Warten auf manuelle Freischaltung.', [
    ['label' => 'Paket wählen', 'href' => '#pakete', 'variant' => 'gold', 'icon' => 'fa-arrow-right'],
]); ?>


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
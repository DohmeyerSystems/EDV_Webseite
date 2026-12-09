<?php
$pageTitle = 'Webspace Reselling – ' . SITE_NAME;
$pageDescription = 'Werden Sie Webspace-Reseller bei Dohmeyer Systems und bieten Sie Ihren Kunden professionelles Webspace-Hosting unter Ihrer eigenen Marke an.';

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

$hideFooterCta = true; // eigenes Schluss-Band

ob_start();
?>

<?php
$rsAside = '<div class="relative pt-6 pb-10"><div class="rounded-[14px] overflow-hidden" style="background:#0A1424;border:1px solid rgba(255,255,255,.10);box-shadow:0 30px 80px rgba(0,0,0,.45);">'
    . '<div class="flex items-center justify-between px-4 py-3"><span class="text-sm font-semibold text-white">Reseller-Panel · Ihre Marke</span><span class="text-xs" style="color:#A8B3C5">Business Reseller</span></div>';
foreach ([['kunde-a.de', '12,90 €'], ['agentur-b.de', '19,90 €'], ['shop-c.de', '9,90 €']] as [$d, $p]) {
    $rsAside .= '<div class="flex items-center justify-between gap-3 px-4 py-3" style="border-top:1px solid rgba(255,255,255,.06)">'
        . '<span class="flex items-center gap-3 min-w-0"><i class="fas fa-user" style="color:#7D8DA8"></i><span class="font-mono text-sm truncate" style="color:#DCE3EE">' . $d . '</span></span>'
        . '<span class="text-sm font-semibold flex-shrink-0" style="color:#E2C487">' . $p . ' / Monat</span></div>';
}
$rsAside .= '</div><div class="absolute right-0 top-0 flex items-center gap-3 rounded-xl px-4 py-3 bg-white" style="color:#0E1A2B;box-shadow:0 16px 40px rgba(0,0,0,.35);">'
    . '<span class="w-9 h-9 rounded-lg grid place-items-center" style="background:#F4ECDC;color:#8A6A2C"><i class="fas fa-tag"></i></span>'
    . '<span class="flex flex-col leading-tight"><strong class="text-sm">Ihre Preise</strong><span class="text-xs" style="color:#556274">Ihre Marge</span></span></div>'
    . '<div class="absolute left-0 bottom-0 flex items-center gap-3 rounded-xl px-4 py-3" style="background:#16284A;border:1px solid rgba(255,255,255,.12);box-shadow:0 16px 40px rgba(0,0,0,.35);">'
    . '<i class="fas fa-server" style="color:#E2C487"></i><span class="text-sm text-white">Technik: Dohmeyer Systems</span></div></div>';

echo ds_hero([
    'eyebrow' => 'Webspace Reselling · Partner-Programm',
    'title'   => 'Webspace Reselling <span class="text-gold-300">unter Ihrer Marke.</span>',
    'text'    => 'Sie bieten es an, wir betreiben es. Ihre Kunden sehen Ihren Namen – wir bleiben im Hintergrund und kümmern uns um die Infrastruktur.',
    'buttons' => [
        ['label' => 'Pakete ansehen', 'href' => '#pakete', 'variant' => 'gold', 'icon' => 'fa-arrow-right'],
        ['label' => 'Kontakt aufnehmen', 'href' => 'mailto:' . SITE_EMAIL . '?subject=Webspace+Reselling+Anfrage', 'variant' => 'ghost-dark'],
    ],
    'chips' => [
        ['icon' => 'fas fa-tag', 'label' => 'White-Label'],
        ['icon' => 'fas fa-plug', 'label' => 'Plesk-Reseller-Panel'],
        ['icon' => 'fas fa-clock', 'label' => 'Aktiv in 24 h'],
    ],
    'aside' => $rsAside,
]);
?>

<!-- Vorteile -->
<section class="py-16 md:py-24">
    <div class="ds-container">
        <?php echo ds_section_head('Vorteile', 'Was Sie bekommen – und was Sie nicht brauchen.', 'Sie pflegen das Kundenverhältnis, wir betreiben die Infrastruktur. Kein Serverwartungs-Stress, keine Supportnächte für Technikprobleme.'); ?>
        <?php echo ds_feature_grid([
            ['icon' => 'fa-tag', 'title' => 'Eigenes Branding', 'text' => 'Sie präsentieren das Hosting unter Ihrer eigenen Marke. Ihre Kunden sehen nur Ihren Namen.'],
            ['icon' => 'fa-euro-sign', 'title' => 'Attraktive Margen', 'text' => 'Sie kaufen günstig ein und verkaufen zu Ihren eigenen Preisen. Die Marge bestimmen Sie.'],
            ['icon' => 'fa-headset', 'title' => 'Technischer Support', 'text' => 'Wir kümmern uns um die Infrastruktur, Sie kümmern sich um Ihre Kunden.'],
            ['icon' => 'fa-gauge-high', 'title' => 'Hochleistungs-Infrastruktur', 'text' => 'NVMe-SSD, schnelle Anbindung und tägliche Backups – alles inklusive.'],
            ['icon' => 'fa-shield-halved', 'title' => 'Sicherheit inklusive', 'text' => 'SSL-Zertifikate, DDoS-Schutz und regelmäßige Updates sind Standard.'],
            ['icon' => 'fa-plug', 'title' => 'Plesk-Reseller-Panel', 'text' => 'Vollständiger Zugriff auf Plesk mit eigenem Reseller-Panel zum Verwalten aller Accounts.'],
        ]); ?>
    </div>
</section>

<?php echo ds_stats([
    ['value' => '10+', 'label' => 'Reseller aktiv'],
    ['value' => '400 GB', 'label' => 'max. SSD-Speicher'],
    ['value' => '99,9 %', 'label' => 'Uptime'],
    ['value' => '24/7', 'label' => 'Support'],
]); ?>

<!-- Pakete -->
<section id="pakete" class="py-16 md:py-24 bg-white" style="border-bottom:1px solid #E1E6EE;">
    <div class="ds-container">
        <?php echo ds_section_head('Pakete', 'Reseller-Pakete', 'Monatlich kündbar. Sofort nach Freischaltung einsatzbereit.', true); ?>
        <div class="grid gap-6 items-stretch max-w-5xl mx-auto" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,280px),1fr));">
            <?php foreach ($plans as $plan) {
                echo ds_price_card([
                    'name'     => $plan['name'],
                    'price'    => $plan['price'],
                    'unit'     => '/ Monat · ' . priceTaxNote(),
                    'featured' => $plan['popular'],
                    'badge'    => $plan['popular'] ? 'Beliebtestes Paket' : '',
                    'features' => array_map('htmlspecialchars', $plan['features']),
                    'cta'      => ['label' => 'Paket anfragen', 'href' => 'mailto:' . SITE_EMAIL . '?subject=Reseller+Anfrage:+' . urlencode($plan['name'])],
                ]);
            } ?>
        </div>
        <p class="text-center text-sm mt-8" style="color:#556274"><i class="fas fa-circle-info mr-1" aria-hidden="true"></i>Reseller-Pakete werden manuell freigeschaltet. Bitte kontaktieren Sie uns per E-Mail.</p>
    </div>
</section>

<!-- Ablauf -->
<section class="py-16 md:py-24 bg-white" style="border-bottom:1px solid #E1E6EE;">
    <div class="ds-container">
        <?php echo ds_section_head('Ablauf', 'So funktioniert&#39;s'); ?>
        <?php echo ds_steps([
            ['title' => 'Paket anfragen', 'text' => 'Schreib uns eine E-Mail mit dem gewünschten Reseller-Paket. Wir melden uns innerhalb von 24 Stunden.'],
            ['title' => 'Account einrichten', 'text' => 'Nach der Freischaltung erhalten Sie Zugang zum Plesk-Reseller-Panel und können sofort loslegen.'],
            ['title' => 'Hosting-Accounts anlegen', 'text' => 'Sie legen für jeden Ihrer Kunden einen eigenen Hosting-Account direkt im Plesk-Panel an.'],
            ['title' => 'Marge verdienen', 'text' => 'Sie setzen Ihre eigenen Preise, stellen Ihren Kunden Rechnungen und behalten den Gewinn.'],
        ]); ?>
    </div>
</section>

<!-- FAQ -->
<section class="py-16 md:py-24">
    <div class="ds-container">
        <?php echo ds_section_head('FAQ', 'Was Reseller wissen wollen', '', true); ?>
        <?php echo ds_faq([
            ['q' => 'Kann ich das Hosting unter meiner eigenen Marke anbieten?', 'a' => 'Ja, vollständig. Ihre Kunden sehen nur Ihren Markennamen. Wir agieren als stiller Partner im Hintergrund.'],
            ['q' => 'Wie schnell werde ich als Reseller freigeschaltet?', 'a' => 'Nach Eingang Ihrer Anfrage und der Zahlung schalten wir Ihren Account in der Regel innerhalb von 24 Stunden frei.'],
            ['q' => 'Kann ich eigene Nameserver verwenden?', 'a' => 'Ab dem Business-Reseller-Paket ist der Einsatz eigener Nameserver möglich. Im Pro-Paket sind sie inklusive.'],
            ['q' => 'Gibt es eine WHMCS-Integration?', 'a' => 'Im Pro-Paket kann eine WHMCS-Anbindung eingerichtet werden. Sprich uns dazu gerne direkt an.'],
            ['q' => 'Kann ich das Paket jederzeit wechseln?', 'a' => 'Ja, Sie können jederzeit auf ein größeres Paket wechseln. Ein Downgrade ist zum Ende des Monats möglich.'],
        ]); ?>
    </div>
</section>

<?php echo ds_cta_band('Ihr Reseller-Account – in 24 Stunden aktiv.', 'Anfragen, freischalten, loslegen. Wir richten alles ein – Sie kümmern sich um Ihre Kunden.', [
    ['label' => 'Jetzt anfragen', 'href' => 'mailto:' . SITE_EMAIL . '?subject=Webspace+Reselling+Anfrage', 'variant' => 'gold', 'icon' => 'fa-arrow-right'],
]); ?>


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
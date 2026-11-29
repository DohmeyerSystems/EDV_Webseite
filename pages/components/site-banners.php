<?php
/**
 * Site-wide announcement banners component.
 * Renders banner bars with NO fixed positioning – the including layout
 * decides how to position them (wrapper div, sticky header, etc.).
 *
 * Set $bannerContext before including: 'public' | 'dashboard' | 'admin'
 */

if (!isset($bannerContext)) $bannerContext = 'public';

$db  = getDB();
$pdo = $db->getConnection();

$_banners = (new BannerService($pdo))->getActive($bannerContext);
if (empty($_banners)) return;

$_typeStyles = [
    'info'    => ['from' => '#2563eb', 'to' => '#1d4ed8', 'icon' => '📢', 'shadow' => 'rgba(37,99,235,0.45)'],
    'warning' => ['from' => '#d97706', 'to' => '#b45309', 'icon' => '⚠️', 'shadow' => 'rgba(217,119,6,0.45)'],
    'alert'   => ['from' => '#dc2626', 'to' => '#b91c1c', 'icon' => '🚨', 'shadow' => 'rgba(220,38,38,0.45)'],
    'success' => ['from' => '#16a34a', 'to' => '#15803d', 'icon' => '✅', 'shadow' => 'rgba(22,163,74,0.45)'],
];
?>
<style>
.site-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 13px 24px;
    color: #fff;
    font-size: 0.92rem;
    font-weight: 600;
    letter-spacing: 0.01em;
    border-bottom: 1px solid rgba(255,255,255,0.15);
    animation: bannerSlideIn 0.3s ease;
}
@keyframes bannerSlideIn {
    from { opacity: 0; transform: translateY(-6px); }
    to   { opacity: 1; transform: translateY(0); }
}
.site-banner-icon {
    font-size: 1.25rem;
    flex-shrink: 0;
    animation: bannerPulse 2.4s ease-in-out infinite;
}
@keyframes bannerPulse {
    0%, 100% { transform: scale(1); }
    50%       { transform: scale(1.2); }
}
.site-banner-msg { flex: 1; line-height: 1.4; }
.site-banner-close {
    background: rgba(255,255,255,0.2);
    border: 1px solid rgba(255,255,255,0.35);
    color: #fff;
    border-radius: 6px;
    padding: 2px 10px;
    font-size: 1.15rem;
    cursor: pointer;
    flex-shrink: 0;
    transition: background 0.2s;
    line-height: 1.5;
}
.site-banner-close:hover { background: rgba(255,255,255,0.38); }
</style>

<div id="site-banners">
<?php foreach ($_banners as $_b):
    $_s = $_typeStyles[$_b['type']] ?? $_typeStyles['info'];
?>
<div id="site-banner-<?= $_b['id'] ?>"
     class="site-banner"
     role="alert"
     style="background:linear-gradient(90deg,<?= $_s['from'] ?>,<?= $_s['to'] ?>);box-shadow:0 3px 16px <?= $_s['shadow'] ?>;">
    <span class="site-banner-icon"><?= $_s['icon'] ?></span>
    <span class="site-banner-msg"><?= nl2br(htmlspecialchars($_b['message'])) ?></span>
    <?php if ($_b['dismissible']): ?>
    <button class="site-banner-close" onclick="dismissBanner(<?= $_b['id'] ?>)" title="Schließen">&times;</button>
    <?php endif; ?>
</div>
<?php endforeach; ?>
</div>

<script>
// Dismiss previously closed banners (localStorage)
(function () {
    var dismissed = JSON.parse(localStorage.getItem('ds_dismissed_banners') || '[]');
    dismissed.forEach(function (id) {
        var el = document.getElementById('site-banner-' + id);
        if (el) el.remove();
    });
    if (!document.querySelector('#site-banners .site-banner')) {
        var w = document.getElementById('site-banners');
        if (w) w.remove();
    }
})();

function dismissBanner(id) {
    var el = document.getElementById('site-banner-' + id);
    if (el) {
        el.style.transition = 'max-height 0.35s ease, opacity 0.25s ease, padding 0.35s ease';
        el.style.maxHeight  = el.offsetHeight + 'px';
        el.style.overflow   = 'hidden';
        requestAnimationFrame(function () {
            el.style.maxHeight    = '0';
            el.style.opacity      = '0';
            el.style.paddingTop   = '0';
            el.style.paddingBottom= '0';
        });
        setTimeout(function () {
            el.remove();
            if (!document.querySelector('#site-banners .site-banner')) {
                var w = document.getElementById('site-banners');
                if (w) w.remove();
            }
            if (typeof window.onBannerDismissed === 'function') window.onBannerDismissed();
        }, 370);
    }
    var dismissed = JSON.parse(localStorage.getItem('ds_dismissed_banners') || '[]');
    if (!dismissed.includes(id)) { dismissed.push(id); localStorage.setItem('ds_dismissed_banners', JSON.stringify(dismissed)); }
}
</script>
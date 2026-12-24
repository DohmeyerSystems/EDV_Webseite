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

require_once __DIR__ . '/../../includes/site-banner.php';

echo siteBannerStyles();
?>
<div id="site-banners">
<?php foreach ($_banners as $_b) {
    echo renderSiteBanner($_b);
} ?>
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
        el.style.maxHeight = el.offsetHeight + 'px';
        el.classList.add('is-closing');
        requestAnimationFrame(function () {
            el.style.maxHeight = '0';
            el.style.opacity   = '0';
        });
        setTimeout(function () {
            el.remove();
            if (!document.querySelector('#site-banners .site-banner')) {
                var w = document.getElementById('site-banners');
                if (w) w.remove();
            }
            if (typeof window.onBannerDismissed === 'function') window.onBannerDismissed();
        }, 210);
    }
    var dismissed = JSON.parse(localStorage.getItem('ds_dismissed_banners') || '[]');
    if (!dismissed.includes(id)) { dismissed.push(id); localStorage.setItem('ds_dismissed_banners', JSON.stringify(dismissed)); }
}
</script>
<?php
// Antwort von csrf_reject() (includes/csrf.php) auf ein Formular ohne gültiges Token.
// Erwartet $csrfTooLarge (Upload über post_max_size). Zurück geht es auf die Seite, von der das Formular kam, frisch geladen.
$hideFooterCta = true;
$pageTitle = t('errors.csrf_page_title');

$csrfBack = '/dashboard';
$referer = $_SERVER['HTTP_REFERER'] ?? '';
if ($referer !== '' && csrf_is_same_origin($referer)) {
    $parts = parse_url($referer);
    $csrfBack = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
}

ob_start();
?>
<section class="px-4 py-16 md:py-24" style="min-height:calc(100vh - 72px)">
    <div class="ds-card max-w-md mx-auto p-7 md:p-9">
        <h1 class="font-display font-extrabold text-[28px] leading-tight" style="color:var(--ds-ink)"><?= htmlspecialchars(t('errors.csrf_title')) ?></h1>
        <div class="ds-alert ds-alert--error mt-5" role="alert">
            <i class="fas fa-circle-exclamation mt-1" aria-hidden="true"></i>
            <span><?= htmlspecialchars(t($csrfTooLarge ? 'errors.csrf_too_large' : 'errors.csrf_message')) ?></span>
        </div>
        <a href="<?= htmlspecialchars($csrfBack) ?>" class="ds-btn ds-btn--navy w-full justify-center mt-6"><?= htmlspecialchars(t('errors.csrf_reload')) ?></a>
    </div>
</section>
<?php
$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';

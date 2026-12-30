<?php
/** Link aus der Mail zum Wechsel der E-Mail-Adresse einlösen (includes/email-change.php) */
$hideFooterCta = true;
require_once __DIR__ . '/../includes/email-change.php';

$db = getDB();
$result = ['ok' => false, 'error' => 'invalid'];
try {
    $result = emailChangeConfirm($db, (string) ($_GET['token'] ?? ''));
} catch (Throwable $e) {
    error_log('E-Mail-Wechsel bestätigen: ' . $e->getMessage());
    $result = ['ok' => false, 'error' => 'failed'];
}

if ($result['ok']) {
    securityLog('log', $result['user_id'], 'email_changed', ['old' => $result['old_email'], 'new' => $result['new_email']]);
    if (isLoggedIn() && (string) $_SESSION['user_id'] === (string) $result['user_id']) {
        $_SESSION['user_email'] = $result['new_email'];
    }
    try {
        syncUserToHaben($result['user_id']);
    } catch (Throwable $e) {
        error_log('E-Mail-Wechsel: Abgleich mit Haben fehlgeschlagen: ' . $e->getMessage());
    }
}

$messages = [
    'invalid' => 'Dieser Link ist ungültig, abgelaufen oder wurde schon benutzt. Ändern Sie die Adresse bei Bedarf im Profil noch einmal.',
    'taken'   => 'Diese E-Mail-Adresse gehört inzwischen zu einem anderen Kundenkonto. Ihre bisherige Adresse bleibt bestehen.',
    'failed'  => 'Ein Fehler ist aufgetreten. Bitte versuchen Sie es später erneut.',
];

$pageTitle = 'E-Mail-Adresse bestätigen';
$pageDescription = 'Neue E-Mail-Adresse für Ihr Kundenkonto bestätigen.';

ob_start();
?>

<?php echo ds_auth_open('Kundenkonto', 'Neue E-Mail-Adresse.'); ?>
    <div class="ds-card max-w-md w-full p-7 md:p-9">
    <?php if ($result['ok']): ?>
        <h1 class="font-display font-extrabold text-[28px] leading-tight" style="color:var(--ds-ink)">E-Mail-Adresse geändert</h1>
        <div class="ds-alert ds-alert--success mt-5" role="status">
            <i class="fas fa-circle-check mt-1" aria-hidden="true"></i>
            <span>Ihr Kundenkonto nutzt jetzt <?= htmlspecialchars($result['new_email']) ?>. Melden Sie sich künftig mit dieser Adresse an.</span>
        </div>
        <a href="<?= isLoggedIn() ? '/dashboard/profile' : '/login' ?>" class="ds-btn ds-btn--navy w-full justify-center mt-6"><?= isLoggedIn() ? 'Zum Profil' : 'Zur Anmeldung' ?></a>
    <?php else: ?>
        <h1 class="font-display font-extrabold text-[28px] leading-tight" style="color:var(--ds-ink)">Bestätigung fehlgeschlagen</h1>
        <div class="ds-alert ds-alert--error mt-5" role="alert">
            <i class="fas fa-circle-exclamation mt-1" aria-hidden="true"></i>
            <span><?= htmlspecialchars($messages[$result['error']] ?? $messages['failed']) ?></span>
        </div>
        <a href="<?= isLoggedIn() ? '/dashboard/profile' : '/login' ?>" class="ds-btn ds-btn--navy w-full justify-center mt-6"><?= isLoggedIn() ? 'Zum Profil' : 'Zur Anmeldung' ?></a>
    <?php endif; ?>
    </div>
<?php echo ds_auth_close(); ?>

<?php
$content = ob_get_clean();
include 'templates/layout.php';

<?php
$hideFooterCta = true; // Redesign: kein Kontakt-Band auf Formularseiten
// Ziel nach der Anmeldung (z. B. Paket buchen, Angebot annehmen); nur Pfade dieser Website
$redirect = loginRedirectPath($_POST['redirect'] ?? $_GET['redirect'] ?? null);
$afterLogin = $redirect ?? '/dashboard';
if (isLoggedIn()) {
    header('Location: ' . $afterLogin);
    exit;
}

$error = '';
$success = '';
$require2FA = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitizeInput($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $twoFactorCode = $_POST['2fa_code'] ?? null;

    if (isset($_POST['step']) && $_POST['step'] === '2fa') {
        // Second step: 2FA verification
        if (empty($twoFactorCode)) {
            $error = t('login.error_2fa_required');
            $require2FA = true;
        } else {
            // Passwort wurde im ersten Schritt geprüft – hier nur noch der Code
            $loginResult = completeTwoFactorLogin($twoFactorCode);

            if ($loginResult === true) {
                header('Location: ' . $afterLogin);
                exit;
            } elseif ($loginResult === 'invalid_2fa') {
                $error = t('login.error_2fa_invalid');
                $require2FA = true;
            } elseif ($loginResult === 'expired' || $loginResult === 'too_many_attempts') {
                // Zurück zum ersten Schritt
                $error = t('login.error_2fa_expired');
                $require2FA = false;
            } else {
                $error = t('login.error_2fa_failed');
                $require2FA = true;
            }
        }
    } else {
        // First step: Turnstile bot-check, then email/password validation
        $turnstileToken = $_POST['cf-turnstile-response'] ?? '';
        if (!verifyTurnstile($turnstileToken, $_SERVER['REMOTE_ADDR'] ?? '')) {
            $error = 'Bitte bestätigen Sie, dass Sie kein Roboter sind.';
        } elseif (empty($email) || empty($password)) {
            $error = t('login.error_required');
        } elseif (!validateEmail($email)) {
            $error = t('login.error_invalid_email');
        } else {
            $loginResult = login($email, $password);

            if ($loginResult === true) {
                header('Location: ' . $afterLogin);
                exit;
            } elseif ($loginResult === 'require_2fa') {
                $require2FA = true;
                $success = t('login.success_2fa_required');
            } elseif ($loginResult === 'email_not_verified') {
                $error = t('login.error_email_not_verified');
            } elseif ($loginResult === 'too_many_attempts') {
                $error = t('login.error_too_many');
            } else {
                $error = t('login.error_invalid');
            }
        }
    }
}

$pageTitle = t('login.page_title');
$pageDescription = t('login.page_description');

// Load Turnstile JS only when a site key is configured
$extraHead = defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)
    ? '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>'
    : '';

ob_start();
?>

<?php echo ds_auth_open('Kundenkonto', $redirect ? 'Anmelden oder Konto anlegen.' : 'Willkommen zurück.'); ?>
    <div class="ds-card max-w-md w-full p-7 md:p-9">
        <h1 class="font-display font-extrabold text-[28px] leading-tight" style="color:var(--ds-ink)"><?php echo t('login.title'); ?></h1>
        <?php if ($context = loginContextText($redirect)): ?>
            <p class="mt-2 text-[15px]" style="color:var(--ds-muted)"><?php echo htmlspecialchars($context); ?></p>
        <?php endif; ?>

        <form class="mt-7 flex flex-col gap-5" method="POST">
            <?php if ($redirect): ?>
                <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($redirect); ?>">
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="ds-alert ds-alert--error" role="alert">
                    <i class="fas fa-circle-exclamation mt-1" aria-hidden="true"></i>
                    <span><?php echo htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>

            <?php if ($success && !$require2FA): ?>
                <div class="ds-alert ds-alert--success" role="status">
                    <i class="fas fa-circle-check mt-1" aria-hidden="true"></i>
                    <span><?php echo htmlspecialchars($success); ?></span>
                </div>
            <?php endif; ?>

            <?php if ($require2FA): ?>
                <input type="hidden" name="step" value="2fa">
                <div class="ds-alert ds-alert--info">
                    <i class="fas fa-lock mt-1" aria-hidden="true"></i>
                    <span><strong class="block"><?php echo t('login.2fa_title'); ?></strong><?php echo t('login.2fa_description'); ?></span>
                </div>
                <div>
                    <label for="2fa_code" class="ds-label"><?php echo t('login.2fa_code_label'); ?></label>
                    <input id="2fa_code" name="2fa_code" type="text" inputmode="numeric" maxlength="8" autocomplete="one-time-code" required autofocus
                           class="text-center tracking-[0.3em]" placeholder="000000">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <a href="/login<?php echo $redirect ? '?redirect=' . urlencode($redirect) : ''; ?>" class="ds-btn ds-btn--light justify-center"><?php echo t('login.2fa_back_button'); ?></a>
                    <button type="submit" class="ds-btn ds-btn--navy justify-center"><?php echo t('login.2fa_verify_button'); ?></button>
                </div>
            <?php else: ?>
                <div>
                    <label for="email" class="ds-label"><?php echo t('login.email_label'); ?></label>
                    <input id="email" name="email" type="email" autocomplete="email" required
                           value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                </div>
                <div>
                    <div class="flex items-baseline justify-between gap-3">
                        <label for="password" class="ds-label"><?php echo t('login.password_label'); ?></label>
                        <a href="/forgot-password" class="text-sm font-semibold underline underline-offset-2" style="color:var(--ds-navy-700)"><?php echo t('login.forgot_password'); ?></a>
                    </div>
                    <input id="password" name="password" type="password" autocomplete="current-password" required>
                </div>

                <?php if (defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)): ?>
                <div class="flex flex-col items-center gap-2">
                    <div class="cf-turnstile"
                         data-sitekey="<?php echo htmlspecialchars(TURNSTILE_SITE_KEY); ?>"
                         data-theme="light"
                         data-size="normal"
                         data-appearance="always"
                         data-execution="render"
                         data-callback="onTurnstileSuccess"
                         data-error-callback="onTurnstileError"
                         data-expired-callback="onTurnstileExpired"></div>
                    <p id="turnstile-error" class="hidden text-sm text-center" style="color:var(--ds-danger)">
                        Das CAPTCHA konnte nicht geladen werden. Bitte laden Sie die Seite neu oder deaktivieren Sie Ihren Adblocker.
                    </p>
                </div>
                <script>
                function onTurnstileSuccess() { document.getElementById('turnstile-error').classList.add('hidden'); }
                function onTurnstileError(errorCode) {
                    document.getElementById('turnstile-error').classList.remove('hidden');
                    console.error('[Turnstile] Error:', errorCode);
                }
                function onTurnstileExpired() { document.getElementById('turnstile-error').classList.remove('hidden'); }
                // Fehlermeldung, wenn das Turnstile-Skript nach 5 s nicht geladen ist
                setTimeout(function () {
                    if (typeof turnstile === 'undefined') document.getElementById('turnstile-error').classList.remove('hidden');
                }, 5000);
                </script>
                <?php endif; ?>

                <button type="submit" class="ds-btn ds-btn--navy w-full justify-center"><?php echo t('login.login_button'); ?></button>
            <?php endif; ?>
        </form>

        <?php if (!$require2FA): ?>
            <div class="mt-7 pt-6 border-t" style="border-color:var(--ds-border)">
                <p class="text-[15px] mb-3" style="color:var(--ds-muted)"><?php echo t('login.no_account'); ?></p>
                <a href="/register<?php echo $redirect ? '?redirect=' . urlencode($redirect) : ''; ?>" class="ds-btn ds-btn--light w-full justify-center"><?php echo t('login.register_link'); ?></a>
            </div>
        <?php endif; ?>
    </div>
<?php echo ds_auth_close(); ?>

<?php
$content = ob_get_clean();
// Mit Ziel (Buchen, Angebot, Rechnung) führt der Kopfknopf „Projekt anfragen“ weg vom Vorhaben: nicht gold
if ($redirect) $navCta = 'ghost';
include 'templates/layout.php';
?>
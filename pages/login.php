<?php
$hideFooterCta = true; // Redesign: kein Kontakt-Band auf Formularseiten
if (isLoggedIn()) {
    header('Location: /dashboard');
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
                header('Location: /dashboard');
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
                header('Location: /dashboard');
                exit;
            } elseif ($loginResult === 'require_2fa') {
                $require2FA = true;
                $success = t('login.success_2fa_required');
            } elseif ($loginResult === 'email_not_verified') {
                $error = t('login.error_email_not_verified');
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

<?php echo ds_auth_open('Kundenkonto', 'Willkommen zurück.'); ?>
    <?php if (defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)): ?>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    <?php endif; ?>
    <div class="ds-card max-w-md w-full space-y-7 p-7 md:p-9">
        <div>
            <h2 class="mt-6 text-center text-3xl font-extrabold text-gray-900">
                <?php echo t('login.title'); ?>
            </h2>
            <p class="mt-2 text-center text-sm text-gray-600">
                <?php echo t('login.subtitle'); ?>
                <a href="/register" class="font-medium text-primary-600 hover:text-primary-500">
                    <?php echo t('login.create_account'); ?>
                </a>
            </p>
        </div>

        <form class="mt-8 space-y-6" method="POST">
            <?php if ($error): ?>
                <div class="rounded-md bg-red-50 p-4">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <svg class="h-5 w-5 text-red-400" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd" />
                            </svg>
                        </div>
                        <div class="ml-3">
                            <h3 class="text-sm font-medium text-red-800">
                                <?php echo htmlspecialchars($error); ?>
                            </h3>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="rounded-md bg-green-50 p-4">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <svg class="h-5 w-5 text-green-400" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                            </svg>
                        </div>
                        <div class="ml-3">
                            <h3 class="text-sm font-medium text-green-800">
                                <?php echo htmlspecialchars($success); ?>
                            </h3>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($require2FA): ?>
                <!-- 2FA Step -->
                <input type="hidden" name="step" value="2fa">

                <div class="text-center mb-6">
                    <div class="bg-blue-50 p-4 rounded-lg">
                        <div class="flex items-center justify-center mb-3">
                            <svg class="h-8 w-8 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                        </div>
                        <h3 class="text-lg font-medium text-blue-900 mb-2"><?php echo t('login.2fa_title'); ?></h3>
                        <p class="text-sm text-blue-700">
                            <?php echo t('login.2fa_description'); ?>
                        </p>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="2fa_code" class="block text-sm font-medium text-gray-700 mb-2"><?php echo t('login.2fa_code_label'); ?></label>
                    <input id="2fa_code" name="2fa_code" type="text" maxlength="8" autocomplete="off" required
                           class="appearance-none relative block w-full px-3 py-3 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500 text-center text-lg tracking-widest"
                           placeholder="000000">
                </div>

                <div class="flex space-x-3">
                    <button type="submit" class="flex-1 group relative flex justify-center py-2 px-4 border border-transparent text-sm font-medium rounded-md text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                        <?php echo t('login.2fa_verify_button'); ?>
                    </button>
                    <a href="/login" class="flex-1 group relative flex justify-center py-2 px-4 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                        <?php echo t('login.2fa_back_button'); ?>
                    </a>
                </div>
            <?php else: ?>
                <!-- Normal Login Step -->
                <div class="rounded-md shadow-sm -space-y-px">
                    <div>
                        <label for="email" class="sr-only"><?php echo t('login.email_label'); ?></label>
                        <input id="email" name="email" type="email" required
                               class="appearance-none rounded-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-t-md focus:outline-none focus:ring-primary-500 focus:border-primary-500 focus:z-10 sm:text-sm"
                               placeholder="<?php echo t('login.email_placeholder'); ?>"
                           value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                </div>
                <div>
                    <label for="password" class="sr-only"><?php echo t('login.password_label'); ?></label>
                    <input id="password" name="password" type="password" required
                           class="appearance-none rounded-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-b-md focus:outline-none focus:ring-primary-500 focus:border-primary-500 focus:z-10 sm:text-sm"
                           placeholder="<?php echo t('login.password_placeholder'); ?>">
                </div>
            </div>

            <div class="flex items-center justify-between">
                <div class="flex items-center">
                    <input id="remember-me" name="remember-me" type="checkbox"
                           class="h-4 w-4 text-primary-600 focus:ring-primary-500 border-gray-300 rounded">
                    <label for="remember-me" class="ml-2 block text-sm text-gray-900">
                        <?php echo t('login.remember_me'); ?>
                    </label>
                </div>

                <div class="text-sm">
                    <a href="/forgot-password" class="font-medium text-primary-600 hover:text-primary-500">
                        <?php echo t('login.forgot_password'); ?>
                    </a>
                </div>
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
                <p id="turnstile-error" class="hidden text-sm text-red-600 text-center">
                    Das CAPTCHA konnte nicht geladen werden. Bitte laden Sie die Seite neu oder deaktivieren Sie Ihren Adblocker.
                </p>
            </div>
            <script>
            function onTurnstileSuccess(token) {
                document.getElementById('turnstile-error').classList.add('hidden');
            }
            function onTurnstileError(errorCode) {
                document.getElementById('turnstile-error').classList.remove('hidden');
                console.error('[Turnstile] Error:', errorCode);
            }
            function onTurnstileExpired() {
                document.getElementById('turnstile-error').classList.remove('hidden');
            }
            // Show error message if Turnstile script fails to load after 5s
            setTimeout(function() {
                if (typeof turnstile === 'undefined') {
                    document.getElementById('turnstile-error').classList.remove('hidden');
                }
            }, 5000);
            </script>
            <?php endif; ?>

            <div>
                <button type="submit"
                        class="group relative w-full flex justify-center py-2 px-4 border border-transparent text-sm font-medium rounded-md text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                    <span class="absolute left-0 inset-y-0 flex items-center pl-3">
                        <svg class="h-5 w-5 text-primary-500 group-hover:text-primary-400" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
                        </svg>
                    </span>
                    <?php echo t('login.login_button'); ?>
                </button>
            </div>
            <?php endif; ?>
        </form>
    </div>
<?php echo ds_auth_close(); ?>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>
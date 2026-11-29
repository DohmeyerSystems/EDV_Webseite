<?php
$hideFooterCta = true; // Redesign: kein Kontakt-Band auf Formularseiten
if (isLoggedIn()) {
    header('Location: /dashboard');
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = sanitizeInput($_POST['firstName'] ?? '');
    $lastName = sanitizeInput($_POST['lastName'] ?? '');
    $email = sanitizeInput($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirmPassword'] ?? '';
    $company = sanitizeInput($_POST['company'] ?? '');
    $street = sanitizeInput($_POST['street'] ?? '');
    $zip = sanitizeInput($_POST['zip'] ?? '');
    $city = sanitizeInput($_POST['city'] ?? '');
    $country = sanitizeInput($_POST['country'] ?? 'DE');
    $phone = sanitizeInput($_POST['phone'] ?? '');

    // Turnstile bot-check before any further processing
    $turnstileToken = $_POST['cf-turnstile-response'] ?? '';
    if (!verifyTurnstile($turnstileToken, $_SERVER['REMOTE_ADDR'] ?? '')) {
        $error = 'Bitte bestätigen Sie, dass Sie kein Roboter sind.';
    }

    if (empty($error)) {
    $errors = validateRequired(['firstName', 'lastName', 'email', 'password'], $_POST);

    if (!empty($errors)) {
        $error = 'Bitte füllen Sie alle Pflichtfelder aus: ' . implode(', ', $errors);
    } elseif (!validateEmail($email)) {
        $error = t('register.error_invalid_email');
    } elseif (strlen($password) < 8) {
        $error = t('register.error_password_short');
    } elseif ($password !== $confirmPassword) {
        $error = t('register.error_passwords_mismatch');
    } else {
        $addressData = [
            'company' => $company,
            'street' => $street,
            'zip' => $zip,
            'city' => $city,
            'country' => $country,
            'phone' => $phone
        ];

        $userId = register($firstName, $lastName, $email, $password, $addressData);
        if ($userId) {
            $success = t('register.success');
        } else {
            $error = t('register.error_email_exists');
        }
    }
    } // end if (empty($error)) – Turnstile guard
}

$pageTitle = t('register.page_title');
$pageDescription = t('register.page_description');

$extraHead = defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)
    ? '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>'
    : '';

ob_start();
?>

<?php echo ds_auth_open('Kundenkonto', 'Jetzt Konto anlegen.'); ?>
    <?php if (defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)): ?>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    <?php endif; ?>
    <div class="ds-card max-w-md w-full space-y-7 p-7 md:p-9">
        <div>
            <h2 class="mt-6 text-center text-3xl font-extrabold text-gray-900">
                <?php echo t('register.title'); ?>
            </h2>
            <p class="mt-2 text-center text-sm text-gray-600">
                <?php echo t('register.subtitle'); ?>
                <a href="/login" class="font-medium text-primary-600 hover:text-primary-500">
                    <?php echo t('register.login_link'); ?>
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
            
            <div class="space-y-4">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="firstName" class="block text-sm font-medium text-gray-700"><?php echo t('register.first_name_label'); ?></label>
                        <input id="firstName" name="firstName" type="text" required
                               class="mt-1 appearance-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm"
                               placeholder="<?php echo t('register.first_name_placeholder'); ?>"
                               value="<?php echo htmlspecialchars($_POST['firstName'] ?? ''); ?>">
                    </div>
                    <div>
                        <label for="lastName" class="block text-sm font-medium text-gray-700"><?php echo t('register.last_name_label'); ?></label>
                        <input id="lastName" name="lastName" type="text" required
                               class="mt-1 appearance-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm"
                               placeholder="<?php echo t('register.last_name_placeholder'); ?>"
                               value="<?php echo htmlspecialchars($_POST['lastName'] ?? ''); ?>">
                    </div>
                </div>

                <div>
                    <label for="email" class="block text-sm font-medium text-gray-700"><?php echo t('register.email_label'); ?></label>
                    <input id="email" name="email" type="email" required
                           class="mt-1 appearance-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm"
                           placeholder="<?php echo t('register.email_placeholder'); ?>"
                           value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-gray-700"><?php echo t('register.password_label'); ?></label>
                    <input id="password" name="password" type="password" required
                           class="mt-1 appearance-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm"
                           placeholder="<?php echo t('register.password_placeholder'); ?>">
                </div>

                <div>
                    <label for="confirmPassword" class="block text-sm font-medium text-gray-700"><?php echo t('register.password_confirm_label'); ?></label>
                    <input id="confirmPassword" name="confirmPassword" type="password" required
                           class="mt-1 appearance-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm"
                           placeholder="<?php echo t('register.password_confirm_placeholder'); ?>">
                </div>
            </div>
            
            <!-- Address -->
            <div class="space-y-3 pt-2 border-t border-gray-200">
                <p class="text-sm font-medium text-gray-700"><?php echo t('register.address_section') ?: 'Rechnungsadresse'; ?></p>
                <div>
                    <label for="company" class="block text-sm font-medium text-gray-700"><?php echo t('register.company_label') ?: 'Firma'; ?> <span class="text-gray-400 font-normal">(optional)</span></label>
                    <input id="company" name="company" type="text"
                           class="mt-1 appearance-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm"
                           placeholder="Musterfirma GmbH"
                           value="<?php echo htmlspecialchars($_POST['company'] ?? ''); ?>">
                </div>
                <div>
                    <label for="street" class="block text-sm font-medium text-gray-700"><?php echo t('register.street_label') ?: 'Straße &amp; Hausnummer'; ?></label>
                    <input id="street" name="street" type="text"
                           class="mt-1 appearance-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm"
                           placeholder="Musterstraße 1"
                           value="<?php echo htmlspecialchars($_POST['street'] ?? ''); ?>">
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label for="zip" class="block text-sm font-medium text-gray-700"><?php echo t('register.zip_label') ?: 'PLZ'; ?></label>
                        <input id="zip" name="zip" type="text"
                               class="mt-1 appearance-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm"
                               placeholder="12345"
                               value="<?php echo htmlspecialchars($_POST['zip'] ?? ''); ?>">
                    </div>
                    <div class="col-span-2">
                        <label for="city" class="block text-sm font-medium text-gray-700"><?php echo t('register.city_label') ?: 'Ort'; ?></label>
                        <input id="city" name="city" type="text"
                               class="mt-1 appearance-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm"
                               placeholder="Berlin"
                               value="<?php echo htmlspecialchars($_POST['city'] ?? ''); ?>">
                    </div>
                </div>
                <div>
                    <label for="country" class="block text-sm font-medium text-gray-700"><?php echo t('register.country_label') ?: 'Land'; ?></label>
                    <select id="country" name="country"
                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm">
                        <option value="DE" <?php echo ($_POST['country'] ?? 'DE') === 'DE' ? 'selected' : ''; ?>>Deutschland</option>
                        <option value="AT" <?php echo ($_POST['country'] ?? '') === 'AT' ? 'selected' : ''; ?>>Österreich</option>
                        <option value="CH" <?php echo ($_POST['country'] ?? '') === 'CH' ? 'selected' : ''; ?>>Schweiz</option>
                        <option value="LU" <?php echo ($_POST['country'] ?? '') === 'LU' ? 'selected' : ''; ?>>Luxemburg</option>
                        <option value="NL" <?php echo ($_POST['country'] ?? '') === 'NL' ? 'selected' : ''; ?>>Niederlande</option>
                        <option value="BE" <?php echo ($_POST['country'] ?? '') === 'BE' ? 'selected' : ''; ?>>Belgien</option>
                    </select>
                </div>
            </div>

            <div class="flex items-center">
                <input id="terms" name="terms" type="checkbox" required
                       class="h-4 w-4 text-primary-600 focus:ring-primary-500 border-gray-300 rounded">
                <label for="terms" class="ml-2 block text-sm text-gray-900">
                    <?php echo t('register.terms_prefix'); ?> <a href="/terms" class="text-primary-600 hover:text-primary-500"><?php echo t('register.terms_link_text'); ?></a>
                    <?php echo t('register.terms_middle'); ?> <a href="/privacy" class="text-primary-600 hover:text-primary-500"><?php echo t('register.privacy_link_text'); ?></a><?php echo t('register.terms_suffix'); ?>
                </label>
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
                            <path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd" />
                        </svg>
                    </span>
                    <?php echo t('register.register_button'); ?>
                </button>
            </div>
        </form>
    </div>
<?php echo ds_auth_close(); ?>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>
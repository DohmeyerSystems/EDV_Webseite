<?php
$hideFooterCta = true; // Redesign: kein Kontakt-Band auf Formularseiten
// Ziel nach der Anmeldung (z. B. Paket buchen); reist über die Bestätigungs-Mail mit
$redirect = loginRedirectPath($_POST['redirect'] ?? $_GET['redirect'] ?? null);
if (isLoggedIn()) {
    header('Location: ' . ($redirect ?? '/dashboard'));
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
    $customer = customerTypeInput($_POST);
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
    } elseif (mb_strlen($password) < PASSWORD_MIN_LENGTH) {
        $error = t('register.error_password_short', ['min' => PASSWORD_MIN_LENGTH]);
    } elseif ($password !== $confirmPassword) {
        $error = t('register.error_passwords_mismatch');
    } elseif ($customer['errors']) {
        $error = t('register.error_' . array_key_first($customer['errors']));
    } else {
        $addressData = [
            'customer_type' => $customer['type'],
            'company' => $customer['company'],
            'vat_id' => $customer['vat_id'],
            'street' => $street,
            'zip' => $zip,
            'city' => $city,
            'country' => $country,
            'phone' => $phone
        ];

        $userId = register($firstName, $lastName, $email, $password, $addressData, $redirect);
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

<?php echo ds_auth_open('Kundenkonto', 'Konto anlegen, dann geht es weiter.'); ?>
    <div class="ds-card max-w-md w-full p-7 md:p-9">
    <?php if ($success): ?>
        <h1 class="font-display font-extrabold text-[28px] leading-tight" style="color:var(--ds-ink)"><?php echo t('register.success_title'); ?></h1>
        <div class="ds-alert ds-alert--success mt-5" role="status">
            <i class="fas fa-envelope-circle-check mt-1" aria-hidden="true"></i>
            <span><?php echo htmlspecialchars(sprintf(t('register.success_text'), $email)); ?></span>
        </div>
        <?php if ($redirect && ($purpose = loginPurpose($redirect))): ?>
            <p class="mt-4 text-[15px]" style="color:var(--ds-muted)"><?php echo htmlspecialchars(sprintf(t('register.success_next'), $purpose)); ?></p>
        <?php endif; ?>
        <p class="mt-4 text-sm" style="color:var(--ds-muted)"><?php echo t('register.success_spam'); ?></p>
    <?php else: ?>
        <h1 class="font-display font-extrabold text-[28px] leading-tight" style="color:var(--ds-ink)"><?php echo t('register.title'); ?></h1>
        <?php if ($context = loginContextText($redirect, 'register')): ?>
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

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="firstName" class="ds-label"><?php echo t('register.first_name_label'); ?></label>
                    <input id="firstName" name="firstName" type="text" autocomplete="given-name" required
                           value="<?php echo htmlspecialchars($_POST['firstName'] ?? ''); ?>">
                </div>
                <div>
                    <label for="lastName" class="ds-label"><?php echo t('register.last_name_label'); ?></label>
                    <input id="lastName" name="lastName" type="text" autocomplete="family-name" required
                           value="<?php echo htmlspecialchars($_POST['lastName'] ?? ''); ?>">
                </div>
            </div>
            <div>
                <label for="email" class="ds-label"><?php echo t('register.email_label'); ?></label>
                <input id="email" name="email" type="email" autocomplete="email" required
                       value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
            </div>
            <div>
                <label for="password" class="ds-label"><?php echo t('register.password_label'); ?></label>
                <p id="password-hint" class="ds-hint"><?php echo t('register.password_hint', ['min' => PASSWORD_MIN_LENGTH]); ?></p>
                <input id="password" name="password" type="password" autocomplete="new-password" minlength="<?php echo PASSWORD_MIN_LENGTH; ?>" required aria-describedby="password-hint">
            </div>
            <div>
                <label for="confirmPassword" class="ds-label"><?php echo t('register.password_confirm_label'); ?></label>
                <input id="confirmPassword" name="confirmPassword" type="password" autocomplete="new-password" minlength="<?php echo PASSWORD_MIN_LENGTH; ?>" required>
            </div>

            <?php $postedType = (string) ($_POST['customer_type'] ?? ''); ?>
            <fieldset>
                <legend class="ds-label"><?php echo t('register.customer_type_label'); ?></legend>
                <div class="flex flex-col sm:flex-row gap-2 sm:gap-6">
                    <?php foreach (['private' => t('register.customer_type_private'), 'business' => t('register.customer_type_business')] as $val => $lbl): ?>
                        <label class="flex gap-2.5 items-center text-[15px] min-h-[44px]">
                            <input type="radio" name="customer_type" value="<?php echo $val; ?>" required data-customer-type <?php echo $postedType === $val ? 'checked' : ''; ?>>
                            <span><?php echo $lbl; ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <div class="flex flex-col gap-4" data-business-fields <?php echo $postedType === 'business' ? '' : 'hidden'; ?>>
                <div>
                    <label for="company" class="ds-label"><?php echo t('register.company_label'); ?></label>
                    <input id="company" name="company" type="text" maxlength="255" autocomplete="organization" placeholder="Muster GmbH" data-company
                           value="<?php echo htmlspecialchars($_POST['company'] ?? ''); ?>" <?php echo $postedType === 'business' ? 'required' : ''; ?>>
                </div>
                <div>
                    <label for="vat_id" class="ds-label"><?php echo t('register.vat_id_label'); ?> <span class="font-normal" style="color:var(--ds-muted)">(<?php echo t('register.vat_id_optional'); ?>)</span></label>
                    <input id="vat_id" name="vat_id" type="text" maxlength="20" autocomplete="off" spellcheck="false" placeholder="DE123456789"
                           value="<?php echo htmlspecialchars($_POST['vat_id'] ?? ''); ?>">
                </div>
            </div>
            <script>
            (function () {
                var radios = document.querySelectorAll('[data-customer-type]');
                var box = document.querySelector('[data-business-fields]');
                var company = document.querySelector('[data-company]');
                function sync() {
                    var checked = document.querySelector('[data-customer-type]:checked');
                    var business = !!checked && checked.value === 'business';
                    box.hidden = !business;
                    company.required = business;
                }
                radios.forEach(function (r) { r.addEventListener('change', sync); });
            })();
            </script>

            <details class="ds-disclosure" <?php echo !empty($_POST['street']) ? 'open' : ''; ?>>
                <summary><?php echo t('register.address_section'); ?> <i class="fas fa-chevron-down text-xs" aria-hidden="true"></i></summary>
                <p class="ds-hint mt-2"><?php echo t('register.address_hint'); ?></p>
                <div class="flex flex-col gap-4 mt-3">
                    <div>
                        <label for="street" class="ds-label"><?php echo t('register.street_label'); ?></label>
                        <input id="street" name="street" type="text" autocomplete="street-address" value="<?php echo htmlspecialchars($_POST['street'] ?? ''); ?>">
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label for="zip" class="ds-label"><?php echo t('register.zip_label'); ?></label>
                            <input id="zip" name="zip" type="text" inputmode="numeric" autocomplete="postal-code" value="<?php echo htmlspecialchars($_POST['zip'] ?? ''); ?>">
                        </div>
                        <div class="col-span-2">
                            <label for="city" class="ds-label"><?php echo t('register.city_label'); ?></label>
                            <input id="city" name="city" type="text" autocomplete="address-level2" value="<?php echo htmlspecialchars($_POST['city'] ?? ''); ?>">
                        </div>
                    </div>
                    <div>
                        <label for="country" class="ds-label"><?php echo t('register.country_label'); ?></label>
                        <select id="country" name="country" autocomplete="country">
                            <?php foreach (['DE' => 'Deutschland', 'AT' => 'Österreich', 'CH' => 'Schweiz', 'LU' => 'Luxemburg', 'NL' => 'Niederlande', 'BE' => 'Belgien'] as $code => $label): ?>
                                <option value="<?php echo $code; ?>" <?php echo ($_POST['country'] ?? 'DE') === $code ? 'selected' : ''; ?>><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </details>

            <label class="flex gap-3 items-start text-[15px] leading-snug" for="terms">
                <input id="terms" name="terms" type="checkbox" required class="mt-0.5">
                <span><?php echo sprintf(t('register.terms_text'),
                    '<a href="/agb" class="underline underline-offset-2" style="color:var(--ds-navy-700)">' . t('register.terms_link_text') . '</a>',
                    '<a href="/datenschutz" class="underline underline-offset-2" style="color:var(--ds-navy-700)">' . t('register.privacy_link_text') . '</a>'); ?></span>
            </label>

            <?php if (defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)): ?>
            <div class="flex flex-col items-center gap-2">
                <div class="cf-turnstile"
                     data-sitekey="<?php echo htmlspecialchars(TURNSTILE_SITE_KEY); ?>"
                     data-theme="light" data-size="normal" data-appearance="always" data-execution="render"
                     data-callback="onTurnstileSuccess" data-error-callback="onTurnstileError" data-expired-callback="onTurnstileExpired"></div>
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

            <button type="submit" class="ds-btn ds-btn--navy w-full justify-center"><?php echo t('register.register_button'); ?></button>
        </form>

        <div class="mt-7 pt-6 border-t" style="border-color:var(--ds-border)">
            <p class="text-[15px] mb-3" style="color:var(--ds-muted)"><?php echo t('register.have_account'); ?></p>
            <a href="/login<?php echo $redirect ? '?redirect=' . urlencode($redirect) : ''; ?>" class="ds-btn ds-btn--light w-full justify-center"><?php echo t('register.login_button'); ?></a>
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
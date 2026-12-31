<?php
if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$pageTitle = t('profile.page_title');
$pageDescription = t('profile.page_description');

$uid = $_SESSION['user_id'];
$db = getDB();
$user = getCurrentUser();
$success = '';
$error = '';
// Vom Angebot oder einer Buchung hierher geschickt: nach dem Speichern der Anschrift dorthin zurück
$returnTo = profileReturnPath($_POST['return'] ?? $_GET['return'] ?? null);
$toBooking = $returnTo && strpos($returnTo, '/service-abo') === 0;
customerTypeEnsureColumns(); // Kundenart, Firma, USt-IdNr.: Spalten anlegen, bevor gelesen wird
require_once __DIR__ . '/../../includes/email-change.php';

/** Kontakt in Haben nachziehen; ein Fehler dort darf das Speichern hier nicht verhindern */
$syncHaben = function () use ($uid): void {
    try {
        syncUserToHaben($uid);
    } catch (\Throwable $e) {
        error_log('Profil: Abgleich mit Haben fehlgeschlagen: ' . $e->getMessage());
    }
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $firstName = trim($_POST['first_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $email = trim($_POST['email'] ?? '');

        $emailChange = $email !== '' && strcasecmp($email, trim((string) $user['email'])) !== 0;
        $changeError = null;
        if ($firstName === '' || $lastName === '' || $email === '') {
            $error = t('profile.fields_required');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = t('profile.invalid_email');
        } elseif ($emailChange && ($changeError = emailChangeCheck($db, $user, $email, (string) ($_POST['email_password'] ?? ''))) !== null) {
            $error = t($changeError === 'taken' ? 'profile.email_taken' : 'profile.email_password_wrong');
        } else {
            try {
                // Die E-Mail-Adresse gilt erst nach dem Link an die neue Adresse (includes/email-change.php)
                $db->execute("UPDATE users SET first_name = ?, last_name = ? WHERE id = ?", [$firstName, $lastName, $uid]);
                $_SESSION['user_name'] = trim($firstName . ' ' . $lastName);
                $syncHaben();
                securityLog('logProfileUpdate', $uid);
                $success = t('profile.profile_updated');
                if ($emailChange) {
                    $token = emailChangeCreate($db, $uid, $email);
                    $success = emailChangeSendMails($db, $user, $email, $token)
                        ? t('profile.email_change_sent', ['email' => $email])
                        : t('profile.email_change_mail_failed');
                }
                $user = getCurrentUser();
            } catch (Exception $e) {
                error_log('Profil speichern: ' . $e->getMessage());
                $error = t('profile.profile_error');
            }
        }
    }

    if ($action === 'update_address') {
        $customer = customerTypeInput($_POST);
        $street = trim($_POST['street'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $zip = trim($_POST['zip'] ?? '');
        $country = trim($_POST['country'] ?? 'DE');

        if ($customer['errors']) {
            $error = reset($customer['errors']);
        } elseif ($returnTo && ($street === '' || $zip === '' || $city === '')) {
            $error = 'Bitte geben Sie Straße, PLZ und Ort vollständig an.';
        } else {
            try {
                $cols = ['street' => $street, 'city' => $city, 'zip' => $zip, 'country' => $country];
                $names = array_keys($cols);
                $db->execute(
                    "INSERT INTO user_billing_addresses (user_id, " . implode(', ', $names) . ", created_at, updated_at)
                     VALUES (?" . str_repeat(', ?', count($cols)) . ", NOW(), NOW())
                     ON DUPLICATE KEY UPDATE " . implode(', ', array_map(fn($n) => "$n = VALUES($n)", $names)) . ", updated_at = NOW()",
                    array_merge([$uid], array_values($cols))
                );
                // Kundenart, Firma und USt-IdNr.; bei Privatpersonen werden Firma und USt-IdNr. geleert
                customerTypeSave($uid, $customer['type'], $customer['company'], $customer['vat_id']);
                $syncHaben();
                if ($returnTo) {
                    header('Location: ' . $returnTo);
                    exit;
                }
                $success = t('profile.address_updated');
            } catch (Exception $e) {
                error_log('Anschrift speichern: ' . $e->getMessage());
                $error = t('profile.address_error');
            }
        }
    }

    if ($action === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $error = t('profile.password_fields_required');
        } elseif ($newPassword !== $confirmPassword) {
            $error = t('profile.passwords_no_match');
        } elseif (mb_strlen($newPassword) < PASSWORD_MIN_LENGTH) {
            $error = t('profile.password_too_short', ['min' => PASSWORD_MIN_LENGTH]);
        } elseif (!password_verify($currentPassword, $user['hashed_password'])) {
            $error = t('profile.current_password_wrong');
        } else {
            try {
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $db->execute("UPDATE users SET hashed_password = ? WHERE id = ?", [$newHash, $uid]);
                securityLog('logPasswordChange', $uid);
                authSessionAfterPasswordChange((string) $uid, $newHash);
                $success = t('profile.password_changed');
            } catch (Exception $e) {
                error_log('Passwort ändern: ' . $e->getMessage());
                $error = t('profile.password_error');
            }
        }
    }
}

try {
    $billingAddress = $db->fetch("SELECT * FROM user_billing_addresses WHERE user_id = ?", [$uid]) ?: [];
} catch (Exception $e) {
    error_log('Rechnungsanschrift laden: ' . $e->getMessage());
    $billingAddress = [];
}
// Nach einem Fehler die Eingaben behalten, sonst die gespeicherten Werte
$posted = fn(string $action) => $error !== '' && ($_POST['action'] ?? '') === $action;
$field = fn(string $name, array $saved, string $action) => htmlspecialchars((string) ($posted($action) ? ($_POST[$name] ?? '') : ($saved[$name] ?? '')));

$is2FAEnabled = false;
try {
    $twoFactor = $db->fetch("SELECT is_enabled FROM two_factor_auth WHERE user_id = ?", [$uid]);
    $is2FAEnabled = !empty($twoFactor['is_enabled']);
} catch (Exception $e) {
    error_log('2FA-Status laden: ' . $e->getMessage());
}

$countries = ['DE' => t('profile.country_de'), 'AT' => t('profile.country_at'), 'CH' => t('profile.country_ch'), 'LU' => t('profile.country_lu')];
$selectedCountry = $posted('update_address') ? ($_POST['country'] ?? 'DE') : ($billingAddress['country'] ?? 'DE');

ob_start();
?>

<header class="mb-6">
    <h1 class="font-display font-extrabold text-3xl">Profil</h1>
    <p class="text-[15px] mt-1" style="color:var(--ds-muted)">Ihre Kontaktdaten, die Anschrift für Rechnungen und Ihre Anmeldung.</p>
</header>

<?php if ($success): ?>
<div class="ds-alert ds-alert--success mb-5" role="status"><i class="fas fa-circle-check mt-0.5" aria-hidden="true"></i><span><?= htmlspecialchars($success) ?></span></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="ds-alert ds-alert--error mb-5" role="alert"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span><?= htmlspecialchars($error) ?></span></div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
    <section class="ds-card p-6 sm:p-7" aria-labelledby="h-contact">
        <h2 id="h-contact" class="font-display font-bold text-[21px]">Kontaktdaten</h2>
        <p class="text-[15px] mt-1 mb-5" style="color:var(--ds-muted)">An diese Adresse gehen Angebote, Rechnungen und Hinweise zu Ihren Aufträgen.</p>
        <form method="POST" class="flex flex-col gap-4">
            <input type="hidden" name="action" value="update_profile">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="first_name" class="ds-label"><?= t('profile.first_name') ?></label>
                    <input type="text" id="first_name" name="first_name" autocomplete="given-name" required value="<?= $field('first_name', $user, 'update_profile') ?>">
                </div>
                <div>
                    <label for="last_name" class="ds-label"><?= t('profile.last_name') ?></label>
                    <input type="text" id="last_name" name="last_name" autocomplete="family-name" required value="<?= $field('last_name', $user, 'update_profile') ?>">
                </div>
            </div>
            <div>
                <label for="email" class="ds-label"><?= t('profile.email') ?></label>
                <input type="email" id="email" name="email" autocomplete="email" inputmode="email" required value="<?= $field('email', $user, 'update_profile') ?>">
                <?php if ($pendingEmail = emailChangePending($db, $uid)): ?>
                <p class="text-sm mt-1.5" style="color:var(--ds-muted)"><?= htmlspecialchars(t('profile.email_change_pending', ['email' => $pendingEmail['new_email']])) ?></p>
                <?php endif; ?>
            </div>
            <div>
                <label for="email_password" class="ds-label"><?= t('profile.email_password') ?></label>
                <input type="password" id="email_password" name="email_password" autocomplete="current-password" aria-describedby="email_password_hint">
                <p id="email_password_hint" class="text-sm mt-1.5" style="color:var(--ds-muted)"><?= t('profile.email_password_hint') ?></p>
            </div>
            <div><button type="submit" class="ds-btn ds-btn--navy">Kontaktdaten speichern</button></div>
        </form>
    </section>

    <section class="ds-card p-6 sm:p-7" id="rechnungsanschrift" aria-labelledby="h-billing">
        <h2 id="h-billing" class="font-display font-bold text-[21px]">Rechnungsanschrift</h2>
        <p class="text-[15px] mt-1 mb-5" style="color:var(--ds-muted)">So steht es auf Ihren Rechnungen. Ich brauche sie, bevor ich eine Rechnung stellen kann.</p>
        <?php if ($returnTo): ?>
        <div class="ds-alert ds-alert--info mb-5"><i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i><span>Nach dem Speichern geht es zurück zu <?= $toBooking ? 'Ihrer Buchung' : 'Ihrem Angebot' ?>.</span></div>
        <?php endif; ?>
        <form method="POST" class="flex flex-col gap-4">
            <input type="hidden" name="action" value="update_address">
            <?php if ($returnTo): ?><input type="hidden" name="return" value="<?= htmlspecialchars($returnTo) ?>"><?php endif; ?>
            <?php $currentType = $posted('update_address') ? (string) ($_POST['customer_type'] ?? '') : (string) ($user['customer_type'] ?? ''); ?>
            <fieldset>
                <legend class="ds-label">Sie sind</legend>
                <div class="flex flex-col sm:flex-row gap-2 sm:gap-6">
                    <?php foreach (['private' => 'Privatperson', 'business' => 'Unternehmen, Verein oder Behörde'] as $val => $lbl): ?>
                    <label class="flex gap-2.5 items-center text-[15px] min-h-[44px]">
                        <input type="radio" name="customer_type" value="<?= $val ?>" required data-customer-type<?= $currentType === $val ? ' checked' : '' ?>>
                        <span><?= $lbl ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <div class="flex flex-col gap-4" data-business-fields<?= $currentType === 'business' ? '' : ' hidden' ?>>
                <div>
                    <label for="company" class="ds-label">Firma mit Rechtsform</label>
                    <input type="text" id="company" name="company" maxlength="255" autocomplete="organization" placeholder="Muster GmbH" data-company
                           value="<?= $field('company', $billingAddress, 'update_address') ?>"<?= $currentType === 'business' ? ' required' : '' ?>>
                </div>
                <div>
                    <label for="vat_id" class="ds-label">USt-IdNr. <span class="font-normal" style="color:var(--ds-muted)">(falls vorhanden)</span></label>
                    <input type="text" id="vat_id" name="vat_id" maxlength="20" autocomplete="off" spellcheck="false" placeholder="DE123456789"
                           value="<?= $field('vat_id', $billingAddress, 'update_address') ?>">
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
            <div>
                <label for="street" class="ds-label"><?= t('profile.street') ?></label>
                <input type="text" id="street" name="street" autocomplete="street-address" value="<?= $field('street', $billingAddress, 'update_address') ?>"<?= $returnTo ? ' required' : '' ?>>
            </div>
            <div class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-4">
                <div>
                    <label for="zip" class="ds-label"><?= t('profile.zip') ?></label>
                    <input type="text" id="zip" name="zip" autocomplete="postal-code" inputmode="numeric" value="<?= $field('zip', $billingAddress, 'update_address') ?>"<?= $returnTo ? ' required' : '' ?>>
                </div>
                <div>
                    <label for="city" class="ds-label"><?= t('profile.city') ?></label>
                    <input type="text" id="city" name="city" autocomplete="address-level2" value="<?= $field('city', $billingAddress, 'update_address') ?>"<?= $returnTo ? ' required' : '' ?>>
                </div>
            </div>
            <div>
                <label for="country" class="ds-label"><?= t('profile.country') ?></label>
                <select id="country" name="country" autocomplete="country">
                    <?php foreach ($countries as $code => $name): ?>
                    <option value="<?= $code ?>"<?= $selectedCountry === $code ? ' selected' : '' ?>><?= $name ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div><button type="submit" class="ds-btn ds-btn--navy"><?= $returnTo ? ($toBooking ? 'Speichern und zurück zur Buchung' : 'Speichern und zurück zum Angebot') : 'Anschrift speichern' ?></button></div>
        </form>
    </section>

    <section class="ds-card p-6 sm:p-7 lg:col-span-2" aria-labelledby="h-login">
        <h2 id="h-login" class="font-display font-bold text-[21px]">Anmeldung</h2>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-x-10 gap-y-8 mt-5">
            <form method="POST" class="flex flex-col gap-4" aria-labelledby="h-password">
                <input type="hidden" name="action" value="change_password">
                <h3 id="h-password" class="font-semibold text-base">Passwort ändern</h3>
                <div>
                    <label for="current_password" class="ds-label"><?= t('profile.current_password') ?></label>
                    <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                </div>
                <div>
                    <label for="new_password" class="ds-label"><?= t('profile.new_password') ?></label>
                    <p id="new-password-hint" class="ds-hint"><?= t('profile.min_chars', ['min' => PASSWORD_MIN_LENGTH]) ?></p>
                    <input type="password" id="new_password" name="new_password" autocomplete="new-password" minlength="<?= PASSWORD_MIN_LENGTH ?>" required aria-describedby="new-password-hint">
                </div>
                <div>
                    <label for="confirm_password" class="ds-label"><?= t('profile.confirm_password') ?></label>
                    <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" minlength="<?= PASSWORD_MIN_LENGTH ?>" required>
                </div>
                <div><button type="submit" class="ds-btn ds-btn--navy">Passwort ändern</button></div>
            </form>

            <div class="lg:pl-10 lg:border-l" style="border-color:var(--ds-border)">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <h3 class="font-semibold text-base"><?= t('profile.two_factor_auth') ?></h3>
                    <span class="ds-status <?= $is2FAEnabled ? 'ds-status--ok' : 'ds-status--muted' ?>"><?= $is2FAEnabled ? 'Aktiv' : 'Aus' ?></span>
                </div>
                <p class="text-[15px] mt-2" style="color:var(--ds-muted)">
                    <?= $is2FAEnabled
                        ? 'Beim Anmelden fragt die Seite zusätzlich nach einem Code aus Ihrer Authenticator-App.'
                        : 'Mit einem zweiten Schritt beim Anmelden bleibt Ihr Konto sicher, auch wenn jemand Ihr Passwort kennt.' ?>
                </p>
                <a href="/dashboard/security" class="ds-btn ds-btn--light ds-btn--sm mt-4"><?= $is2FAEnabled ? 'Verwalten' : 'Einrichten' ?></a>
            </div>
        </div>
    </section>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

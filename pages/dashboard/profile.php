<?php
if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$pageTitle = t('profile.page_title');
$pageDescription = t('profile.page_description');

$user = getCurrentUser();
$success = '';
$error = '';
// Vom Angebot oder einer Buchung hierher geschickt: nach dem Speichern der Anschrift dorthin zurück
$returnTo = profileReturnPath($_POST['return'] ?? $_GET['return'] ?? null);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_profile') {
        $firstName = trim($_POST['first_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        
        if (empty($firstName) || empty($lastName) || empty($email)) {
            $error = t('profile.fields_required');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = t('profile.invalid_email');
        } else {
            try {
                $db = getDB();
                $db->execute(
                    "UPDATE users SET first_name = ?, last_name = ?, email = ? WHERE id = ?",
                    [$firstName, $lastName, $email, $_SESSION['user_id']]
                );

                // Update session
                $_SESSION['user_email'] = $email;
                $_SESSION['user_name'] = trim($firstName . ' ' . $lastName);

                $success = t('profile.profile_updated');
                $user = getCurrentUser(); // Refresh user data
            } catch (Exception $e) {
                $error = t('profile.profile_error') . ' ' . $e->getMessage();
            }
        }
    }
    
    if ($action === 'update_address') {
        $street = trim($_POST['street'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $zip = trim($_POST['zip'] ?? '');
        $country = trim($_POST['country'] ?? '');

        try {
            $db = getDB();
            // Check if billing address exists
            $stmt = $db->prepare("SELECT user_id FROM user_billing_addresses WHERE user_id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $existingAddress = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existingAddress) {
                $stmt = $db->prepare("UPDATE user_billing_addresses SET street = ?, city = ?, zip = ?, country = ?, updated_at = NOW() WHERE user_id = ?");
                $stmt->execute([$street, $city, $zip, $country, $_SESSION['user_id']]);
            } else {
                $stmt = $db->prepare("INSERT INTO user_billing_addresses (user_id, street, city, zip, country, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())");
                $stmt->execute([$_SESSION['user_id'], $street, $city, $zip, $country]);
            }

            $success = t('profile.address_updated');
            if ($returnTo && $street !== '' && $zip !== '' && $city !== '') {
                header('Location: ' . $returnTo);
                exit;
            }
            if ($returnTo) {
                $success = '';
                $error = 'Bitte geben Sie Straße, PLZ und Ort vollständig an.';
            }
        } catch (Exception $e) {
            $error = t('profile.address_error') . ' ' . $e->getMessage();
        }
    }
    
    if ($action === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        
        if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
            $error = t('profile.password_fields_required');
        } elseif ($newPassword !== $confirmPassword) {
            $error = t('profile.passwords_no_match');
        } elseif (strlen($newPassword) < 6) {
            $error = t('profile.password_too_short');
        } elseif (!password_verify($currentPassword, $user['hashed_password'])) {
            $error = t('profile.current_password_wrong');
        } else {
            try {
                $db = getDB();
                $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                $db->execute(
                    "UPDATE users SET hashed_password = ? WHERE id = ?",
                    [$hashedPassword, $_SESSION['user_id']]
                );

                $success = t('profile.password_changed');
            } catch (Exception $e) {
                $error = t('profile.password_error') . ' ' . $e->getMessage();
            }
        }
    }
}

// Get billing address
$billingAddress = null;
try {
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM user_billing_addresses WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $billingAddress = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    // Address doesn't exist yet
    error_log('Billing address query error: ' . $e->getMessage());
}

// Get 2FA status
$is2FAEnabled = false;
try {
    $stmt = $db->prepare("SELECT is_enabled FROM two_factor_auth WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $twoFactorData = $stmt->fetch(PDO::FETCH_ASSOC);
    $is2FAEnabled = $twoFactorData && $twoFactorData['is_enabled'];
} catch (Exception $e) {
    error_log('2FA status query error: ' . $e->getMessage());
}

ob_start();
?>

<div class="min-h-screen bg-gray-50 py-8">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <!-- Header -->
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-900"><?php echo t('profile.title'); ?></h1>
            <p class="text-gray-600 mt-2"><?php echo t('profile.subtitle'); ?></p>
        </div>

        <!-- Back to Dashboard -->
        <div class="mb-6">
            <a href="/dashboard" class="text-primary-600 hover:text-primary-700 flex items-center">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                <?php echo t('profile.back_to_dashboard'); ?>
            </a>
        </div>

        <!-- Success/Error Messages -->
        <?php if ($success): ?>
            <div class="bg-green-50 border border-green-200 rounded-md p-4 mb-6">
                <div class="flex">
                    <svg class="h-5 w-5 text-green-400" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                    </svg>
                    <div class="ml-3">
                        <p class="text-sm text-green-800"><?php echo htmlspecialchars($success); ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="bg-red-50 border border-red-200 rounded-md p-4 mb-6">
                <div class="flex">
                    <svg class="h-5 w-5 text-red-400" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                    </svg>
                    <div class="ml-3">
                        <p class="text-sm text-red-800"><?php echo htmlspecialchars($error); ?></p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
            <!-- Personal Information -->
            <div class="bg-white shadow rounded-lg p-6">
                <h2 class="text-xl font-semibold text-gray-900 mb-6"><?php echo t('profile.personal_info'); ?></h2>

                <form method="POST">
                    <input type="hidden" name="action" value="update_profile">

                    <div class="space-y-4">
                        <div>
                            <label for="first_name" class="block text-sm font-medium text-gray-700"><?php echo t('profile.first_name'); ?></label>
                            <input type="text" id="first_name" name="first_name" value="<?php echo htmlspecialchars($user['first_name'] ?? ''); ?>"
                                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500" required>
                        </div>

                        <div>
                            <label for="last_name" class="block text-sm font-medium text-gray-700"><?php echo t('profile.last_name'); ?></label>
                            <input type="text" id="last_name" name="last_name" value="<?php echo htmlspecialchars($user['last_name'] ?? ''); ?>"
                                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500" required>
                        </div>

                        <div>
                            <label for="email" class="block text-sm font-medium text-gray-700"><?php echo t('profile.email'); ?></label>
                            <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>"
                                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500" required>
                        </div>
                    </div>

                    <div class="mt-6">
                        <button type="submit" class="w-full bg-primary-600 text-white py-2 px-4 rounded-md hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500">
                            <?php echo t('profile.update_profile'); ?>
                        </button>
                    </div>
                </form>
            </div>

            <!-- Billing Address -->
            <div class="bg-white shadow rounded-lg p-6" id="rechnungsanschrift">
                <h2 class="text-xl font-semibold text-gray-900 mb-6"><?php echo t('profile.billing_address'); ?></h2>
                <?php if ($returnTo): ?>
                    <div class="ds-alert ds-alert--info mb-5"><i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i>
                        <span><?php echo strpos($returnTo, '/service-abo') === 0 ? 'Nach dem Speichern geht es zurück zu Ihrer Buchung.' : 'Nach dem Speichern geht es zurück zu Ihrem Angebot.'; ?></span></div>
                <?php endif; ?>

                <form method="POST">
                    <input type="hidden" name="action" value="update_address">
                    <?php if ($returnTo): ?><input type="hidden" name="return" value="<?php echo htmlspecialchars($returnTo); ?>"><?php endif; ?>

                    <div class="space-y-4">
                        <div>
                            <label for="street" class="block text-sm font-medium text-gray-700"><?php echo t('profile.street'); ?></label>
                            <input type="text" id="street" name="street" value="<?php echo htmlspecialchars($billingAddress['street'] ?? ''); ?>" <?php echo $returnTo ? 'required' : ''; ?>
                                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500">
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label for="zip" class="block text-sm font-medium text-gray-700"><?php echo t('profile.zip'); ?></label>
                                <input type="text" id="zip" name="zip" value="<?php echo htmlspecialchars($billingAddress['zip'] ?? ''); ?>" <?php echo $returnTo ? 'required' : ''; ?>
                                       class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500">
                            </div>

                            <div>
                                <label for="city" class="block text-sm font-medium text-gray-700"><?php echo t('profile.city'); ?></label>
                                <input type="text" id="city" name="city" value="<?php echo htmlspecialchars($billingAddress['city'] ?? ''); ?>" <?php echo $returnTo ? 'required' : ''; ?>
                                       class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500">
                            </div>
                        </div>

                        <div>
                            <label for="country" class="block text-sm font-medium text-gray-700"><?php echo t('profile.country'); ?></label>
                            <select id="country" name="country" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                <option value="DE" <?php echo ($billingAddress['country'] ?? '') === 'DE' ? 'selected' : ''; ?>><?php echo t('profile.country_de'); ?></option>
                                <option value="AT" <?php echo ($billingAddress['country'] ?? '') === 'AT' ? 'selected' : ''; ?>><?php echo t('profile.country_at'); ?></option>
                                <option value="CH" <?php echo ($billingAddress['country'] ?? '') === 'CH' ? 'selected' : ''; ?>><?php echo t('profile.country_ch'); ?></option>
                                <option value="LU" <?php echo ($billingAddress['country'] ?? '') === 'LU' ? 'selected' : ''; ?>><?php echo t('profile.country_lu'); ?></option>
                            </select>
                        </div>
                    </div>

                    <div class="mt-6">
                        <button type="submit" class="w-full bg-primary-600 text-white py-2 px-4 rounded-md hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500">
                            <?php echo $returnTo ? (strpos($returnTo, '/service-abo') === 0 ? 'Speichern und zurück zur Buchung' : 'Speichern und zurück zum Angebot') : t('profile.update_address'); ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Password Change -->
        <div class="mt-8 bg-white shadow rounded-lg p-6">
            <h2 class="text-xl font-semibold text-gray-900 mb-6"><?php echo t('profile.change_password'); ?></h2>

            <form method="POST" class="max-w-md">
                <input type="hidden" name="action" value="change_password">

                <div class="space-y-4">
                    <div>
                        <label for="current_password" class="block text-sm font-medium text-gray-700"><?php echo t('profile.current_password'); ?></label>
                        <input type="password" id="current_password" name="current_password"
                               class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500" required>
                    </div>

                    <div>
                        <label for="new_password" class="block text-sm font-medium text-gray-700"><?php echo t('profile.new_password'); ?></label>
                        <input type="password" id="new_password" name="new_password"
                               class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500" required>
                        <p class="mt-1 text-sm text-gray-500"><?php echo t('profile.min_chars'); ?></p>
                    </div>

                    <div>
                        <label for="confirm_password" class="block text-sm font-medium text-gray-700"><?php echo t('profile.confirm_password'); ?></label>
                        <input type="password" id="confirm_password" name="confirm_password"
                               class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500" required>
                    </div>
                </div>

                <div class="mt-6">
                    <button type="submit" class="w-full bg-primary-800 text-white py-2 px-4 rounded-md hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-gold-400">
                        <?php echo t('profile.change_password'); ?>
                    </button>
                </div>
            </form>
        </div>

        <!-- Security Settings -->
        <div class="bg-white shadow rounded-lg p-6 lg:col-span-2">
            <h2 class="text-xl font-semibold text-gray-900 mb-6">
                <i class="fas fa-shield-alt mr-2 text-blue-600"></i>
                <?php echo t('profile.security_settings'); ?>
            </h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- 2FA Status -->
                <div class="p-4 border border-gray-200 rounded-lg">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="font-medium text-gray-900"><?php echo t('profile.two_factor_auth'); ?></h3>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $is2FAEnabled ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800'; ?>">
                            <i class="fas <?php echo $is2FAEnabled ? 'fa-check-circle' : 'fa-times-circle'; ?> mr-1"></i>
                            <?php echo $is2FAEnabled ? t('profile.enabled') : t('profile.disabled'); ?>
                        </span>
                    </div>
                    <p class="text-sm text-gray-600 mb-4">
                        <?php echo t('profile.2fa_description'); ?>
                    </p>
                    <a href="/dashboard/security" class="inline-flex items-center px-3 py-2 text-sm font-medium text-blue-600 bg-blue-50 border border-blue-200 rounded-md hover:bg-blue-100">
                        <i class="fas fa-shield-alt mr-2"></i>
                        <?php echo t('profile.manage_2fa'); ?>
                    </a>
                </div>

                <!-- Email Notifications -->
                <div class="p-4 border border-gray-200 rounded-lg">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="font-medium text-gray-900"><?php echo t('profile.email_notifications'); ?></h3>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                            <i class="fas fa-check-circle mr-1"></i>
                            <?php echo t('profile.enabled'); ?>
                        </span>
                    </div>
                    <p class="text-sm text-gray-600 mb-4">
                        <?php echo t('profile.email_notifications_desc'); ?>
                    </p>
                    <div class="text-xs text-gray-500">
                        <p>✓ <?php echo t('profile.order_confirmations'); ?></p>
                        <p>✓ <?php echo t('profile.project_completion'); ?></p>
                        <p>✓ <?php echo t('profile.security_alerts'); ?></p>
                    </div>
                </div>
            </div>

            <!-- Account Security Tips -->
            <div class="mt-6 p-4 bg-blue-50 border border-blue-200 rounded-lg">
                <h3 class="font-medium text-blue-900 mb-2">
                    <i class="fas fa-lightbulb mr-2"></i>
                    <?php echo t('profile.security_tips'); ?>
                </h3>
                <ul class="text-sm text-blue-800 space-y-1">
                    <li>• <?php echo t('profile.tip_strong_password'); ?></li>
                    <li>• <?php echo t('profile.tip_enable_2fa'); ?></li>
                    <li>• <?php echo t('profile.tip_logout'); ?></li>
                    <li>• <?php echo t('profile.tip_no_sharing'); ?></li>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';
?>
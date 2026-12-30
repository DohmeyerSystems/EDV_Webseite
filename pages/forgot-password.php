<?php
$hideFooterCta = true; // Redesign: kein Kontakt-Band auf Formularseiten
if (isLoggedIn()) {
    header('Location: /dashboard');
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/../includes/auth-throttle.php';
    $email = sanitizeInput($_POST['email'] ?? '');

    if (empty($email)) {
        $error = 'Bitte geben Sie Ihre E-Mail-Adresse ein.';
    } elseif (!validateEmail($email)) {
        $error = 'Bitte geben Sie eine gültige E-Mail-Adresse ein.';
    } elseif (authThrottleExceeded('reset_email', $email) || authThrottleExceeded('reset_ip', authThrottleIp())) {
        // Begrenzung: höchstens 3 Mails je Adresse und 10 je IP in der Stunde (kein Mail-Bombing über dieses Formular)
        $error = 'Es wurden gerade schon mehrere Links angefordert. Bitte prüfen Sie Ihr Postfach oder versuchen Sie es in einer Stunde erneut.';
    } else {
        authThrottleHit('reset_email', $email);
        authThrottleHit('reset_ip', authThrottleIp());
        // Check if user exists
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT id, email, first_name, last_name FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            // Generate reset token
            $resetToken = bin2hex(random_bytes(32));
            $expiresAt = date('Y-m-d H:i:s', time() + 3600); // 1 hour from now

            // Delete any existing reset tokens for this user
            $stmt = $db->prepare("DELETE FROM password_reset_tokens WHERE user_id = ?");
            $stmt->execute([$user['id']]);

            // Insert new reset token
            $stmt = $db->prepare("INSERT INTO password_reset_tokens (user_id, token, expires_at) VALUES (?, ?, ?)");
            $stmt->execute([$user['id'], $resetToken, $expiresAt]);

            // Send reset email
            require_once __DIR__ . '/../includes/EmailService.php';
            $emailService = new EmailService($db);
            $userName = $user['first_name'] . ' ' . $user['last_name'];

            $emailSent = $emailService->sendPasswordResetEmail(
                $user['id'],
                $user['email'],
                $userName,
                $resetToken
            );

            if ($emailSent) {
                $success = 'Falls ein Konto mit dieser Adresse existiert, ist eine E-Mail mit einem Link zum Zurücksetzen unterwegs. Bitte prüfen Sie Ihr Postfach.';
            } else {
                $error = 'Es gab ein Problem beim Versenden der E-Mail. Bitte versuchen Sie es später erneut.';
            }
        } else {
            // For security reasons, show the same success message even if user doesn't exist
            $success = 'Falls ein Konto mit dieser Adresse existiert, ist eine E-Mail mit einem Link zum Zurücksetzen unterwegs. Bitte prüfen Sie Ihr Postfach.';
        }
    }
}

$pageTitle = 'Passwort vergessen';
$pageDescription = 'Setzen Sie Ihr Passwort zurück';

ob_start();
?>

<?php echo ds_auth_open('Kundenkonto', 'Zugang wiederherstellen.'); ?>
    <div class="ds-card max-w-md w-full space-y-7 p-7 md:p-9">
        <div>
            <h1 class="mt-6 text-center text-3xl font-extrabold text-gray-900">
                Passwort vergessen?
            </h1>
            <p class="mt-2 text-center text-sm text-gray-600">
                Geben Sie Ihre E-Mail-Adresse ein, dann erhalten Sie einen Link zum Zurücksetzen Ihres Passworts.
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

            <?php if (!$success): ?>
                <div class="rounded-md shadow-sm">
                    <div>
                        <label for="email" class="block text-sm font-medium text-gray-700 mb-2">
                            E-Mail-Adresse
                        </label>
                        <input id="email" name="email" type="email" required
                               class="appearance-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500 focus:z-10 sm:text-sm"
                               placeholder="ihre@email.de"
                               value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                    </div>
                </div>

                <div>
                    <button type="submit"
                            class="group relative w-full flex justify-center py-2 px-4 border border-transparent text-sm font-medium rounded-md text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                        <span class="absolute left-0 inset-y-0 flex items-center pl-3">
                            <svg class="h-5 w-5 text-primary-500 group-hover:text-primary-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                            </svg>
                        </span>
                        Link zum Zurücksetzen senden
                    </button>
                </div>
            <?php endif; ?>

            <div class="text-center">
                <a href="/login" class="font-medium text-primary-600 hover:text-primary-500">
                    Zurück zur Anmeldung
                </a>
            </div>
        </form>
    </div>
<?php echo ds_auth_close(); ?>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>
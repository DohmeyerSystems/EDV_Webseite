<?php
$hideFooterCta = true; // Redesign: kein Kontakt-Band auf Formularseiten
if (isLoggedIn()) {
    header('Location: /dashboard');
    exit;
}

$error = '';
$success = '';
$validToken = false;
$token = $_GET['token'] ?? '';

// Validate token
if (!empty($token)) {
    $db = Database::getInstance()->getConnection();
    $stmt = $db->prepare("
        SELECT prt.*, u.email, u.first_name, u.last_name
        FROM password_reset_tokens prt
        JOIN users u ON prt.user_id = u.id
        WHERE prt.token = ? AND prt.expires_at > NOW()
    ");
    $stmt->execute([$token]);
    $resetData = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($resetData) {
        $validToken = true;
    } else {
        $error = 'Dieser Link ist ungültig oder abgelaufen. Bitte fordern Sie einen neuen Link an.';
    }
} else {
    $error = 'Es wurde kein gültiger Token bereitgestellt.';
}

// Process password reset
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $validToken) {
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (empty($password) || empty($confirmPassword)) {
        $error = 'Bitte füllen Sie alle Felder aus.';
    } elseif (mb_strlen($password) < PASSWORD_MIN_LENGTH) {
        $error = 'Das Passwort muss mindestens ' . PASSWORD_MIN_LENGTH . ' Zeichen lang sein.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Die Passwörter stimmen nicht überein.';
    } else {
        // Update password
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $db->prepare("UPDATE users SET hashed_password = ? WHERE id = ?");
        $success = $stmt->execute([$hashedPassword, $resetData['user_id']]);

        if ($success) {
            // Delete used token
            $stmt = $db->prepare("DELETE FROM password_reset_tokens WHERE token = ?");
            $stmt->execute([$token]);

            // Log security event
            if (class_exists('SecurityLogger')) {
                $securityLogger = new SecurityLogger($db);
                $securityLogger->logPasswordReset($resetData['user_id']);
            }

            $success = 'Ihr Passwort wurde erfolgreich zurückgesetzt. Sie können sich jetzt mit Ihrem neuen Passwort anmelden.';
            $validToken = false; // Hide form after successful reset
        } else {
            $error = 'Es gab ein Problem beim Zurücksetzen Ihres Passworts. Bitte versuchen Sie es später erneut.';
        }
    }
}

$pageTitle = 'Passwort zurücksetzen';
$pageDescription = 'Setzen Sie ein neues Passwort';

ob_start();
?>

<?php echo ds_auth_open('Kundenkonto', 'Neues Passwort festlegen.'); ?>
    <div class="ds-card max-w-md w-full space-y-7 p-7 md:p-9">
        <div>
            <h1 class="mt-6 text-center text-3xl font-extrabold text-gray-900">
                Neues Passwort erstellen
            </h1>
            <p class="mt-2 text-center text-sm text-gray-600">
                Bitte geben Sie Ihr neues Passwort ein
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

                <div class="text-center">
                    <a href="/login" class="inline-flex justify-center py-2 px-4 border border-transparent text-sm font-medium rounded-md text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                        Zur Anmeldung
                    </a>
                </div>
            <?php endif; ?>

            <?php if ($validToken && !$success): ?>
                <div class="space-y-4">
                    <div>
                        <label for="password" class="block text-sm font-medium text-gray-700 mb-2">
                            Neues Passwort
                        </label>
                        <input id="password" name="password" type="password" required minlength="<?php echo PASSWORD_MIN_LENGTH; ?>"
                               class="appearance-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500 focus:z-10 sm:text-sm"
                               placeholder="Mindestens <?php echo PASSWORD_MIN_LENGTH; ?> Zeichen">
                    </div>

                    <div>
                        <label for="confirm_password" class="block text-sm font-medium text-gray-700 mb-2">
                            Passwort bestätigen
                        </label>
                        <input id="confirm_password" name="confirm_password" type="password" required minlength="<?php echo PASSWORD_MIN_LENGTH; ?>"
                               class="appearance-none relative block w-full px-3 py-2 border border-gray-300 placeholder-gray-500 text-gray-900 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500 focus:z-10 sm:text-sm"
                               placeholder="Passwort wiederholen">
                    </div>
                </div>

                <div class="bg-blue-50 p-4 rounded-md">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <svg class="h-5 w-5 text-blue-400" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
                            </svg>
                        </div>
                        <div class="ml-3">
                            <h3 class="text-sm font-medium text-blue-800">
                                Passwort-Anforderungen
                            </h3>
                            <div class="mt-2 text-sm text-blue-700">
                                <ul class="list-disc list-inside space-y-1">
                                    <li>Mindestens <?php echo PASSWORD_MIN_LENGTH; ?> Zeichen lang</li>
                                    <li>Verwenden Sie eine Kombination aus Buchstaben und Zahlen</li>
                                    <li>Vermeiden Sie leicht zu erratende Passwörter</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <div>
                    <button type="submit"
                            class="group relative w-full flex justify-center py-2 px-4 border border-transparent text-sm font-medium rounded-md text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                        <span class="absolute left-0 inset-y-0 flex items-center pl-3">
                            <svg class="h-5 w-5 text-primary-500 group-hover:text-primary-400" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd" />
                            </svg>
                        </span>
                        Passwort zurücksetzen
                    </button>
                </div>
            <?php endif; ?>

            <?php if (!$validToken && !$success): ?>
                <div class="text-center">
                    <a href="/forgot-password" class="font-medium text-primary-600 hover:text-primary-500">
                        Neuen Link anfordern
                    </a>
                </div>
            <?php endif; ?>
        </form>
    </div>
<?php echo ds_auth_close(); ?>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>
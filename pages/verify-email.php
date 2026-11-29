<?php
$hideFooterCta = true; // Redesign: kein Kontakt-Band auf Formularseiten
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$message = '';
$error = '';
$success = false;

if (isset($_GET['token'])) {
    $token = $_GET['token'];
    $db = getDB();
    
    try {
        // Verify token and check expiration
        $verification = $db->fetch(
            "SELECT ev.*, u.email, u.first_name, u.last_name 
             FROM email_verification ev 
             JOIN users u ON ev.user_id = u.id 
             WHERE ev.token = ? AND ev.expires_at > NOW()",
            [$token]
        );
        
        if ($verification) {
            // Verify email and mark user as verified
            $db->execute(
                "UPDATE users SET email_verified = TRUE, email_verified_at = NOW() WHERE id = ?",
                [$verification['user_id']]
            );
            
            // Delete verification token
            $db->execute("DELETE FROM email_verification WHERE token = ?", [$token]);
            
            $success = true;
            $message = 'Ihre E-Mail-Adresse wurde erfolgreich bestätigt! Sie können sich jetzt anmelden.';
            
            // Send welcome email
            try {
                require_once __DIR__ . '/../includes/EmailService.php';
                $emailService = new EmailService($db->getPDO());
                $userName = trim($verification['first_name'] . ' ' . $verification['last_name']);
                $emailService->sendRegistrationEmail($verification['user_id'], $verification['email'], $userName);
            } catch (Exception $e) {
                error_log("Welcome email failed: " . $e->getMessage());
            }
            
        } else {
            // Check if token exists but expired
            $expiredToken = $db->fetch("SELECT user_id FROM email_verification WHERE token = ?", [$token]);
            if ($expiredToken) {
                $error = 'Der Bestätigungslink ist abgelaufen. Bitte registrieren Sie sich erneut.';
            } else {
                $error = 'Ungültiger Bestätigungslink. Bitte überprüfen Sie den Link oder registrieren Sie sich erneut.';
            }
        }
        
    } catch (Exception $e) {
        error_log("Email verification error: " . $e->getMessage());
        $error = 'Ein Fehler ist aufgetreten. Bitte versuchen Sie es später erneut.';
    }
} else {
    $error = 'Kein Bestätigungstoken gefunden.';
}

$pageTitle = 'E-Mail-Bestätigung - Dohmeyer Systems';
$pageDescription = 'Bestätigen Sie Ihre E-Mail-Adresse um Ihr Konto zu aktivieren.';

ob_start();
?>

<?php echo ds_auth_open('Kundenkonto', 'Fast geschafft.'); ?>
    <div class="ds-card max-w-md w-full space-y-7 p-7 md:p-9">
        <div>
            <div class="text-center">
                <?php if ($success): ?>
                    <div class="mx-auto h-16 w-16 text-green-600 mb-4">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <h2 class="mt-6 text-center text-3xl font-extrabold text-gray-900">
                        E-Mail bestätigt!
                    </h2>
                <?php else: ?>
                    <div class="mx-auto h-16 w-16 text-red-600 mb-4">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z" />
                        </svg>
                    </div>
                    <h2 class="mt-6 text-center text-3xl font-extrabold text-gray-900">
                        Bestätigung fehlgeschlagen
                    </h2>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="mt-8 space-y-6">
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
                                <?= htmlspecialchars($message) ?>
                            </h3>
                        </div>
                    </div>
                </div>
                
                <div class="text-center">
                    <a href="/login" class="group relative w-full flex justify-center py-2 px-4 border border-transparent text-sm font-medium rounded-md text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                        <span class="absolute left-0 inset-y-0 flex items-center pl-3">
                            <svg class="h-5 w-5 text-primary-500 group-hover:text-primary-400" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 616 0z" clip-rule="evenodd" />
                            </svg>
                        </span>
                        Jetzt anmelden
                    </a>
                </div>
                
            <?php else: ?>
                <div class="rounded-md bg-red-50 p-4">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <svg class="h-5 w-5 text-red-400" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd" />
                            </svg>
                        </div>
                        <div class="ml-3">
                            <h3 class="text-sm font-medium text-red-800">
                                <?= htmlspecialchars($error) ?>
                            </h3>
                        </div>
                    </div>
                </div>
                
                <div class="text-center space-y-4">
                    <a href="/register" class="group relative w-full flex justify-center py-2 px-4 border border-transparent text-sm font-medium rounded-md text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                        Erneut registrieren
                    </a>
                    
                    <a href="/" class="group relative w-full flex justify-center py-2 px-4 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                        Zur Startseite
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php echo ds_auth_close(); ?>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>
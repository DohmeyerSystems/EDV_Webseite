<?php
$hideFooterCta = true; // Redesign: kein Kontakt-Band auf Formularseiten
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$message = '';
$error = '';
$success = false;
$resent = false;
// Ziel nach der Anmeldung aus der Registrierung (z. B. das Paket), nur Pfade dieser Website
$weiter = loginRedirectPath($_GET['weiter'] ?? null);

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
            $message = 'Ihre E-Mail-Adresse ist bestätigt. Sie können sich jetzt anmelden.';
            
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
            $expiredToken = $db->fetch(
                "SELECT ev.user_id, u.email, u.first_name, u.last_name FROM email_verification ev
                 JOIN users u ON ev.user_id = u.id WHERE ev.token = ?",
                [$token]
            );
            if ($expiredToken) {
                // Neu registrieren ginge nicht (Adresse vergeben): neuen Link schicken
                $newToken = generateToken(32);
                $db->execute("DELETE FROM email_verification WHERE user_id = ?", [$expiredToken['user_id']]);
                $db->execute("INSERT INTO email_verification (user_id, token, expires_at) VALUES (?, ?, ?)",
                    [$expiredToken['user_id'], $newToken, date('Y-m-d H:i:s', strtotime('+24 hours'))]);
                try {
                    require_once __DIR__ . '/../includes/EmailService.php';
                    (new EmailService($db->getPDO()))->sendVerificationEmail($expiredToken['user_id'], $expiredToken['email'],
                        trim($expiredToken['first_name'] . ' ' . $expiredToken['last_name']), $newToken, $weiter);
                    $error = 'Der Bestätigungslink war abgelaufen. Ich habe Ihnen gerade einen neuen an ' . $expiredToken['email'] . ' geschickt; er gilt 24 Stunden.';
                } catch (Exception $e) {
                    error_log('Neuer Bestätigungslink fehlgeschlagen: ' . $e->getMessage());
                    $error = 'Der Bestätigungslink war abgelaufen, und der neue konnte nicht verschickt werden. Bitte schreiben Sie mir an ' . SITE_EMAIL . '.';
                }
                $resent = true;
            } else {
                $error = 'Dieser Bestätigungslink ist ungültig oder wurde schon benutzt. Haben Sie Ihre Adresse schon bestätigt, melden Sie sich einfach an.';
            }
        }
        
    } catch (Exception $e) {
        error_log("Email verification error: " . $e->getMessage());
        $error = 'Ein Fehler ist aufgetreten. Bitte versuchen Sie es später erneut.';
    }
} else {
    $error = 'Kein Bestätigungstoken gefunden.';
}

$pageTitle = 'E-Mail-Bestätigung';
$pageDescription = 'Bestätigen Sie Ihre E-Mail-Adresse um Ihr Konto zu aktivieren.';

ob_start();
?>

<?php echo ds_auth_open('Kundenkonto', 'Fast geschafft.'); ?>
    <div class="ds-card max-w-md w-full p-7 md:p-9">
    <?php if ($success): ?>
        <h2 class="font-display font-extrabold text-[28px] leading-tight" style="color:var(--ds-ink)">E-Mail-Adresse bestätigt</h2>
        <div class="ds-alert ds-alert--success mt-5" role="status">
            <i class="fas fa-circle-check mt-1" aria-hidden="true"></i>
            <span><?= htmlspecialchars($message) ?></span>
        </div>
        <?php if ($weiter && ($purpose = loginPurpose($weiter))): ?>
            <p class="mt-4 text-[15px]" style="color:var(--ds-muted)">Nach der Anmeldung geht es direkt weiter, <?= htmlspecialchars($purpose) ?>.</p>
        <?php endif; ?>
        <a href="/login<?= $weiter ? '?redirect=' . urlencode($weiter) : '' ?>" class="ds-btn ds-btn--navy w-full justify-center mt-6">Jetzt anmelden</a>
    <?php else: ?>
        <h2 class="font-display font-extrabold text-[28px] leading-tight" style="color:var(--ds-ink)"><?= $resent ? 'Neuer Link unterwegs' : 'Bestätigung fehlgeschlagen' ?></h2>
        <div class="ds-alert <?= $resent ? 'ds-alert--info' : 'ds-alert--error' ?> mt-5" role="alert">
            <i class="fas <?= $resent ? 'fa-envelope' : 'fa-circle-exclamation' ?> mt-1" aria-hidden="true"></i>
            <span><?= htmlspecialchars($error) ?></span>
        </div>
        <div class="grid sm:grid-cols-2 gap-3 mt-6">
            <a href="/" class="ds-btn ds-btn--light justify-center">Zur Startseite</a>
            <a href="/login<?= $weiter ? '?redirect=' . urlencode($weiter) : '' ?>" class="ds-btn ds-btn--navy justify-center">Zur Anmeldung</a>
        </div>
    <?php endif; ?>
    </div>
<?php echo ds_auth_close(); ?>

<?php
$content = ob_get_clean();
include 'templates/layout.php';
?>
<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/TwoFactorAuthExtended.php';

if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$pageTitle = 'Sicherheitseinstellungen - Dashboard';
$pageDescription = 'Verwalten Sie Ihre Kontosicherheit und 2FA-Einstellungen.';

$db = getDB();
$twoFactorAuth = new TwoFactorAuthExtended($db->getConnection());
$userId = $_SESSION['user_id'];

$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'setup_2fa':
            try {
                $setup = $twoFactorAuth->setupTwoFactor($userId);
                $_SESSION['2fa_setup'] = $setup;
                $message = '2FA-Setup gestartet. Scannen Sie den QR-Code mit Ihrer Authenticator-App.';
            } catch (Exception $e) {
                $error = 'Fehler beim Einrichten der 2FA: ' . $e->getMessage();
            }
            break;
            
        case 'verify_2fa':
            try {
                $code = $_POST['code'] ?? '';
                $setup = $_SESSION['2fa_setup'] ?? null;
                
                if (!$setup || !$code) {
                    throw new Exception('Ungültiger Verifizierungscode oder Setup-Daten');
                }
                
                if ($twoFactorAuth->verifyTOTP($setup['secret'], $code)) {
                    $twoFactorAuth->enableTwoFactor($userId);
                    unset($_SESSION['2fa_setup']);
                    
                    // Log 2FA activation
                    require_once __DIR__ . '/../../includes/SecurityLogger.php';
                    $logger = new SecurityLogger($db->getPDO());
                    $logger->log2FAChange($userId, true);
                    
                    $message = '2FA erfolgreich aktiviert! Ihre Backup-Codes wurden generiert.';
                } else {
                    $error = 'Ungültiger Verifizierungscode. Bitte versuchen Sie es erneut.';
                }
            } catch (Exception $e) {
                $error = 'Fehler bei der Verifizierung: ' . $e->getMessage();
            }
            break;
            
        case 'disable_2fa':
            try {
                $password = $_POST['password'] ?? '';
                $code = $_POST['code'] ?? '';

                // Verify password – column is hashed_password, not password
                $user = $db->fetch("SELECT hashed_password FROM users WHERE id = ?", [$userId]);
                if (!$user || !password_verify($password, $user['hashed_password'])) {
                    throw new Exception('Falsches Passwort');
                }
                
                // Verify 2FA code
                $userTwoFactor = $twoFactorAuth->getUserTwoFactor($userId);
                if (!$twoFactorAuth->verifyTOTP($userTwoFactor['secret'], $code)) {
                    throw new Exception('Ungültiger 2FA-Code');
                }
                
                $twoFactorAuth->disableTwoFactor($userId);
                
                // Log 2FA deactivation
                require_once __DIR__ . '/../../includes/SecurityLogger.php';
                $logger = new SecurityLogger($db->getPDO());
                $logger->log2FAChange($userId, false);
                
                $message = '2FA wurde erfolgreich deaktiviert.';
            } catch (Exception $e) {
                $error = 'Fehler beim Deaktivieren der 2FA: ' . $e->getMessage();
            }
            break;
            
        case 'regenerate_backup_codes':
            try {
                $password = $_POST['password'] ?? '';

                // Verify password – column is hashed_password, not password
                $user = $db->fetch("SELECT hashed_password FROM users WHERE id = ?", [$userId]);
                if (!$user || !password_verify($password, $user['hashed_password'])) {
                    throw new Exception('Falsches Passwort');
                }
                
                $newCodes = $twoFactorAuth->regenerateBackupCodes($userId);
                $message = 'Neue Backup-Codes wurden generiert.';
            } catch (Exception $e) {
                $error = 'Fehler beim Generieren neuer Backup-Codes: ' . $e->getMessage();
            }
            break;
    }
}

// Get current 2FA status
$twoFactorData = $twoFactorAuth->getUserTwoFactor($userId);
$is2FAEnabled = $twoFactorData && $twoFactorData['is_enabled'];
$setup = $_SESSION['2fa_setup'] ?? null;

ob_start();
?>

<div class="min-h-screen bg-gray-50 py-8">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <!-- Header -->
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-900">Sicherheitseinstellungen</h1>
            <p class="text-gray-600 mt-2">Verwalten Sie Ihre Kontosicherheit und 2FA-Einstellungen</p>
        </div>

        <!-- Back to Dashboard -->
        <div class="mb-6">
            <a href="/dashboard" class="text-primary-600 hover:text-primary-700 flex items-center">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                Zurück zum Dashboard
            </a>
        </div>

        <!-- Success/Error Messages -->
        <?php if ($message): ?>
            <div class="bg-green-50 border border-green-200 rounded-md p-4 mb-6">
                <div class="flex">
                    <svg class="h-5 w-5 text-green-400" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                    </svg>
                    <div class="ml-3">
                        <p class="text-sm text-green-800"><?php echo htmlspecialchars($message); ?></p>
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

        <!-- Two-Factor Authentication -->
        <div class="bg-white shadow rounded-lg p-6">
            <div class="flex items-center justify-between mb-6">
                <div>
                    <h2 class="text-xl font-semibold text-gray-900">
                        <i class="fas fa-shield-alt mr-2 text-blue-600"></i>
                        Zwei-Faktor-Authentifizierung
                    </h2>
                    <p class="text-gray-600 mt-2">
                        Erhöhen Sie die Sicherheit Ihres Kontos mit einem zusätzlichen Schutzfaktor
                    </p>
                </div>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $is2FAEnabled ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                    <i class="fas <?= $is2FAEnabled ? 'fa-check-circle' : 'fa-times-circle' ?> mr-1"></i>
                    <?= $is2FAEnabled ? 'Aktiviert' : 'Deaktiviert' ?>
                </span>
            </div>

                <?php if (!$is2FAEnabled && !$setup): ?>
                    <!-- Setup 2FA -->
                    <div class="border border-gray-200 rounded-lg p-4">
                        <h3 class="text-sm font-medium text-gray-900 mb-2">2FA einrichten</h3>
                        <p class="text-sm text-gray-600 mb-4">
                            Installieren Sie eine Authenticator-App wie Google Authenticator oder Authy auf Ihrem Smartphone.
                        </p>
                        <form method="POST">
                            <input type="hidden" name="action" value="setup_2fa">
                            <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-md text-sm hover:bg-blue-700">
                                <i class="fas fa-shield-alt mr-2"></i>
                                2FA einrichten
                            </button>
                        </form>
                    </div>
                <?php endif; ?>

                <?php if ($setup): ?>
                    <!-- QR Code and Verification -->
                    <div class="border border-gray-200 rounded-lg p-4">
                        <h3 class="text-sm font-medium text-gray-900 mb-4">2FA-Setup abschließen</h3>
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <h4 class="text-sm font-medium text-gray-900 mb-2">1. QR-Code scannen</h4>
                                <div class="bg-white p-4 border border-gray-200 rounded-lg text-center">
                                    <?php
                                    $username = $_SESSION['email'] ?? $_SESSION['user_id'] ?? 'User';
                                    $qrCodeUrl = "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode(
                                        "otpauth://totp/Dohmeyer-Systems:" . $username . "?secret=" . $setup['secret'] . "&issuer=Dohmeyer-Systems"
                                    );
                                    ?>
                                    <img src="<?= $qrCodeUrl ?>" alt="2FA QR Code" class="mx-auto">
                                </div>
                                <p class="text-xs text-gray-500 mt-2">
                                    Oder manuell eingeben: <code class="bg-gray-100 px-1 rounded"><?= $setup['secret'] ?></code>
                                </p>
                            </div>
                            
                            <div>
                                <h4 class="text-sm font-medium text-gray-900 mb-2">2. Code eingeben</h4>
                                <form method="POST">
                                    <input type="hidden" name="action" value="verify_2fa">
                                    <div class="space-y-3">
                                        <input type="text" name="code" placeholder="6-stelliger Code" maxlength="6" required
                                               class="w-full border border-gray-300 rounded-md px-3 py-2 text-center text-lg tracking-widest">
                                        <button type="submit" class="w-full bg-green-600 text-white px-4 py-2 rounded-md text-sm hover:bg-green-700">
                                            <i class="fas fa-check mr-2"></i>
                                            2FA aktivieren
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Backup Codes Preview -->
                        <div class="mt-6 p-4 bg-yellow-50 border border-yellow-200 rounded-md">
                            <h4 class="text-sm font-medium text-yellow-800 mb-2">Backup-Codes</h4>
                            <p class="text-sm text-yellow-700 mb-3">
                                Nach der Aktivierung erhalten Sie Backup-Codes. Bewahren Sie diese sicher auf!
                            </p>
                            <div class="grid grid-cols-2 gap-2 text-xs font-mono">
                                <?php foreach ($setup['backup_codes'] as $code): ?>
                                    <div class="bg-white p-2 rounded border"><?= $code ?></div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($is2FAEnabled): ?>
                    <!-- 2FA Management -->
                    <div class="space-y-4">
                        <!-- Backup Codes -->
                        <div class="border border-gray-200 rounded-lg p-4">
                            <div class="flex items-center justify-between mb-3">
                                <h3 class="text-sm font-medium text-gray-900">Backup-Codes</h3>
                                <button onclick="toggleBackupCodes()" class="text-sm text-blue-600 hover:text-blue-800">
                                    <span id="toggle-text">Anzeigen</span>
                                </button>
                            </div>
                            
                            <div id="backup-codes" class="hidden">
                                <?php if ($twoFactorData['backup_codes']): ?>
                                    <?php $backupCodes = json_decode($twoFactorData['backup_codes'], true); ?>
                                    <div class="grid grid-cols-2 gap-2 text-xs font-mono mb-4">
                                        <?php foreach ($backupCodes as $code): ?>
                                            <div class="bg-gray-50 p-2 rounded border"><?= $code ?></div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                
                                <form method="POST" class="inline">
                                    <input type="hidden" name="action" value="regenerate_backup_codes">
                                    <input type="password" name="password" placeholder="Passwort bestätigen" required
                                           class="border border-gray-300 rounded-md px-3 py-1 text-sm mr-2">
                                    <button type="submit" class="bg-yellow-600 text-white px-3 py-1 rounded-md text-sm hover:bg-yellow-700">
                                        Neue Codes generieren
                                    </button>
                                </form>
                            </div>
                        </div>

                        <!-- Disable 2FA -->
                        <div class="border border-red-200 rounded-lg p-4 bg-red-50">
                            <h3 class="text-sm font-medium text-red-900 mb-2">2FA deaktivieren</h3>
                            <p class="text-sm text-red-700 mb-4">
                                Warnung: Das Deaktivieren der 2FA verringert die Sicherheit Ihres Kontos.
                            </p>
                            
                            <form method="POST" onsubmit="return confirm('Sind Sie sicher, dass Sie 2FA deaktivieren möchten?')">
                                <input type="hidden" name="action" value="disable_2fa">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    <input type="password" name="password" placeholder="Aktuelles Passwort" required
                                           class="border border-gray-300 rounded-md px-3 py-2 text-sm">
                                    <input type="text" name="code" placeholder="2FA-Code" maxlength="6" required
                                           class="border border-gray-300 rounded-md px-3 py-2 text-sm">
                                </div>
                                <button type="submit" class="mt-3 bg-red-600 text-white px-4 py-2 rounded-md text-sm hover:bg-red-700">
                                    <i class="fas fa-times mr-2"></i>
                                    2FA deaktivieren
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>



        <!-- Security Log -->
        <div class="bg-white shadow rounded-lg p-6">
            <div class="flex items-center justify-between mb-6">
                <div>
                    <h2 class="text-xl font-semibold text-gray-900">
                        <i class="fas fa-history mr-2 text-blue-600"></i>
                        Sicherheitsprotokoll
                    </h2>
                    <p class="text-gray-600 mt-2">
                        Übersicht über Ihre letzten Sicherheitsereignisse
                    </p>
                </div>
                <a href="/dashboard/security-log" class="inline-flex items-center px-3 py-2 text-sm font-medium text-blue-600 bg-blue-50 border border-blue-200 rounded-md hover:bg-blue-100">
                    <i class="fas fa-list mr-2"></i>
                    Vollständiges Protokoll
                </a>
            </div>
            
            <?php
            // Get recent security logs for preview
            try {
                $stmt = $db->prepare("
                    SELECT * FROM security_logs 
                    WHERE user_id = ? 
                    ORDER BY created_at DESC 
                    LIMIT 3
                ");
                $stmt->execute([$userId]);
                $recentLogs = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $actionLabels = [
                    'login' => 'Anmeldung',
                    'logout' => 'Abmeldung',
                    'failed_login' => 'Fehlgeschlagene Anmeldung',
                    'password_change' => 'Passwort geändert',
                    '2fa_enabled' => '2FA aktiviert',
                    '2fa_disabled' => '2FA deaktiviert',
                    'profile_update' => 'Profil aktualisiert'
                ];
                
                $actionIcons = [
                    'login' => 'fa-sign-in-alt',
                    'logout' => 'fa-sign-out-alt',
                    'failed_login' => 'fa-exclamation-triangle',
                    'password_change' => 'fa-key',
                    '2fa_enabled' => 'fa-shield-alt',
                    '2fa_disabled' => 'fa-shield-alt',
                    'profile_update' => 'fa-user-edit'
                ];
            } catch (Exception $e) {
                $recentLogs = [];
            }
            ?>
            
            <?php if (empty($recentLogs)): ?>
                <div class="text-center py-8">
                    <i class="fas fa-shield-alt text-3xl text-gray-300 mb-3"></i>
                    <p class="text-gray-500">Keine aktuellen Sicherheitsereignisse</p>
                </div>
            <?php else: ?>
                <div class="space-y-3">
                    <?php foreach ($recentLogs as $log): ?>
                        <?php
                        $action = $log['action'];
                        $label = $actionLabels[$action] ?? ucfirst($action);
                        $icon = $actionIcons[$action] ?? 'fa-info-circle';
                        ?>
                        <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                            <div class="flex items-center">
                                <div class="flex-shrink-0">
                                    <i class="fas <?php echo $icon; ?> text-gray-600"></i>
                                </div>
                                <div class="ml-3">
                                    <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($label); ?></p>
                                    <p class="text-xs text-gray-500">IP: <?php echo htmlspecialchars($log['ip_address']); ?></p>
                                </div>
                            </div>
                            <span class="text-xs text-gray-500">
                                <?php echo date('d.m.Y H:i', strtotime($log['created_at'])); ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function toggleBackupCodes() {
    const element = document.getElementById('backup-codes');
    const toggleText = document.getElementById('toggle-text');
    
    if (element.classList.contains('hidden')) {
        element.classList.remove('hidden');
        toggleText.textContent = 'Verbergen';
    } else {
        element.classList.add('hidden');
        toggleText.textContent = 'Anzeigen';
    }
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';
?>
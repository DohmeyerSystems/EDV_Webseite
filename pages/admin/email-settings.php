<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/PHPMailer/Exception.php';
require_once __DIR__ . '/../../includes/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/../../includes/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Check if user is admin
requireRole('admin');

$db = getDB();
$configFile = __DIR__ . '/../../config/smtp-config.json';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_smtp') {
        $smtpConfig = [
            'host' => $_POST['smtp_host'] ?? '',
            'port' => (int)($_POST['smtp_port'] ?? 587),
            'username' => $_POST['smtp_username'] ?? '',
            'password' => $_POST['smtp_password'] ?? '',
            'from_email' => $_POST['smtp_from_email'] ?? '',
            'from_name' => $_POST['smtp_from_name'] ?? '',
            'encryption' => $_POST['smtp_encryption'] ?? 'tls'
        ];

        // Save to JSON file
        file_put_contents($configFile, json_encode($smtpConfig, JSON_PRETTY_PRINT));

        $success = 'SMTP-Einstellungen wurden erfolgreich gespeichert.';
    } elseif ($action === 'test_email') {
        // Load current config
        $smtpConfig = [];
        if (file_exists($configFile)) {
            $smtpConfig = json_decode(file_get_contents($configFile), true);
        }

        $testEmail = $_POST['test_email'] ?? '';

        if (empty($testEmail)) {
            $error = 'Bitte geben Sie eine Test-E-Mail-Adresse ein.';
        } elseif (empty($smtpConfig) || empty($smtpConfig['host'])) {
            $error = 'Bitte speichern Sie zuerst die SMTP-Einstellungen.';
        } else {
            // Send test email using PHPMailer
            $debugOutput = '';

            try {
                $mail = new PHPMailer(true);

                // Server settings
                $mail->isSMTP();
                $mail->Host = $smtpConfig['host'];
                $mail->SMTPAuth = true;
                $mail->Username = $smtpConfig['username'];
                $mail->Password = $smtpConfig['password'];
                $mail->SMTPSecure = $smtpConfig['encryption'];
                $mail->Port = $smtpConfig['port'];
                $mail->CharSet = 'UTF-8';

                // Enable debug output for testing
                $mail->SMTPDebug = 2;
                $mail->Debugoutput = function($str, $level) use (&$debugOutput) {
                    $debugOutput .= htmlspecialchars($str) . "<br>";
                };

                // Disable SSL verification for development
                if (DEBUG) {
                    $mail->SMTPOptions = [
                        'ssl' => [
                            'verify_peer' => false,
                            'verify_peer_name' => false,
                            'allow_self_signed' => true
                        ]
                    ];
                }

                // Recipients
                $mail->setFrom($smtpConfig['from_email'], $smtpConfig['from_name']);
                $mail->addAddress($testEmail);

                // Content
                $mail->isHTML(true);
                $mail->Subject = 'Test-E-Mail von Dohmeyer Systems';
                $mail->Body = '
                <!DOCTYPE html>
                <html>
                <head>
                    <meta charset="UTF-8">
                    <title>Test-E-Mail</title>
                </head>
                <body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333;">
                    <div style="max-width: 600px; margin: 0 auto; padding: 20px;">
                        <div style="text-align: center; margin-bottom: 30px;">
                            <h1 style="color: #2563eb;">Dohmeyer Systems</h1>
                        </div>

                        <h2>SMTP Test erfolgreich! ✓</h2>

                        <p>Diese Test-E-Mail wurde erfolgreich über Ihren SMTP-Server versendet.</p>

                        <div style="background-color: #f0fdf4; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #22c55e;">
                            <h3 style="color: #16a34a; margin-top: 0;">SMTP-Konfiguration:</h3>
                            <p><strong>Host:</strong> ' . htmlspecialchars($smtpConfig['host']) . '</p>
                            <p><strong>Port:</strong> ' . htmlspecialchars($smtpConfig['port']) . '</p>
                            <p><strong>Verschlüsselung:</strong> ' . htmlspecialchars(strtoupper($smtpConfig['encryption'])) . '</p>
                            <p><strong>Absender:</strong> ' . htmlspecialchars($smtpConfig['from_email']) . '</p>
                            <p><strong>Zeitstempel:</strong> ' . date('d.m.Y H:i:s') . '</p>
                        </div>

                        <p>Ihre E-Mail-Konfiguration funktioniert einwandfrei!</p>

                        <p style="color: #666; font-size: 14px; text-align: center; margin-top: 40px;">
                            Dohmeyer Systems Admin Panel
                        </p>
                    </div>
                </body>
                </html>';

                $mail->AltBody = 'SMTP Test erfolgreich! Diese Test-E-Mail wurde über Ihren SMTP-Server versendet.';

                // Send email
                $mail->send();

                $success = 'Test-E-Mail wurde erfolgreich an ' . htmlspecialchars($testEmail) . ' versendet! Bitte überprüfen Sie Ihr Postfach.';
            } catch (Exception $e) {
                $error = 'Test-E-Mail konnte nicht versendet werden. Fehler: ' . $mail->ErrorInfo;
                if (!empty($debugOutput)) {
                    $error .= '<br><br><strong>Debug-Ausgabe:</strong><br><pre style="background: #f5f5f5; padding: 10px; border-radius: 4px; overflow-x: auto;">' . $debugOutput . '</pre>';
                }
            }
        }
    }
}

// Load current SMTP config
$smtpConfig = [];
if (file_exists($configFile)) {
    $smtpConfig = json_decode(file_get_contents($configFile), true);
}

// If no config exists, use defaults from constants
if (empty($smtpConfig)) {
    $smtpConfig = [
        'host' => defined('SMTP_HOST') ? SMTP_HOST : '',
        'port' => defined('SMTP_PORT') ? SMTP_PORT : 587,
        'username' => defined('SMTP_USERNAME') ? SMTP_USERNAME : '',
        'password' => defined('SMTP_PASSWORD') ? SMTP_PASSWORD : '',
        'from_email' => defined('SMTP_FROM_EMAIL') ? SMTP_FROM_EMAIL : 'noreply@dohmeyer-systems.de',
        'from_name' => defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : 'Dohmeyer Systems',
        'encryption' => defined('SMTP_ENCRYPTION') ? SMTP_ENCRYPTION : 'tls'
    ];
}

$pageTitle = 'E-Mail-Einstellungen - Admin - Dohmeyer Systems';
ob_start();
?>

<div class="container mx-auto px-4 py-8">
    <div class="mb-8">
        <h1 class="text-3xl font-bold text-gray-900">E-Mail-Einstellungen (SMTP)</h1>
        <p class="text-gray-600 mt-2">Konfigurieren Sie Ihren SMTP-Server für den E-Mail-Versand</p>
    </div>

    <?php if (isset($error)): ?>
        <div class="mb-6 rounded-md bg-red-50 p-4 border border-red-200">
            <div class="flex">
                <div class="flex-shrink-0">
                    <i class="fas fa-exclamation-circle text-red-400"></i>
                </div>
                <div class="ml-3">
                    <div class="text-sm text-red-800"><?php echo $error; ?></div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (isset($success)): ?>
        <div class="mb-6 rounded-md bg-green-50 p-4 border border-green-200">
            <div class="flex">
                <div class="flex-shrink-0">
                    <i class="fas fa-check-circle text-green-400"></i>
                </div>
                <div class="ml-3">
                    <div class="text-sm text-green-800"><?php echo $success; ?></div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- SMTP Configuration Form -->
        <div class="lg:col-span-2">
            <div class="bg-white shadow-md rounded-lg overflow-hidden">
                <div class="px-6 py-4 bg-gray-50 border-b border-gray-200">
                    <h3 class="text-lg font-medium text-gray-900">
                        <i class="fas fa-server mr-2"></i>SMTP-Server-Konfiguration
                    </h3>
                </div>

                <form method="POST" class="p-6">
                    <input type="hidden" name="action" value="save_smtp">

                    <div class="space-y-6">
                        <div>
                            <label for="smtp_host" class="block text-sm font-medium text-gray-700 mb-1">
                                SMTP Host *
                            </label>
                            <input type="text" id="smtp_host" name="smtp_host" required
                                   value="<?php echo htmlspecialchars($smtpConfig['host'] ?? ''); ?>"
                                   placeholder="z.B. smtp.gmail.com, smtp.strato.de"
                                   class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-primary-500 focus:border-primary-500">
                            <p class="mt-1 text-xs text-gray-500">Der Hostname Ihres SMTP-Servers</p>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label for="smtp_port" class="block text-sm font-medium text-gray-700 mb-1">
                                    SMTP Port *
                                </label>
                                <input type="number" id="smtp_port" name="smtp_port" required
                                       value="<?php echo htmlspecialchars($smtpConfig['port'] ?? 587); ?>"
                                       class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-primary-500 focus:border-primary-500">
                                <p class="mt-1 text-xs text-gray-500">587 für TLS, 465 für SSL</p>
                            </div>

                            <div>
                                <label for="smtp_encryption" class="block text-sm font-medium text-gray-700 mb-1">
                                    Verschlüsselung *
                                </label>
                                <select id="smtp_encryption" name="smtp_encryption" required
                                        class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-primary-500 focus:border-primary-500">
                                    <option value="tls" <?php echo ($smtpConfig['encryption'] ?? 'tls') === 'tls' ? 'selected' : ''; ?>>TLS</option>
                                    <option value="ssl" <?php echo ($smtpConfig['encryption'] ?? 'tls') === 'ssl' ? 'selected' : ''; ?>>SSL</option>
                                </select>
                                <p class="mt-1 text-xs text-gray-500">TLS (empfohlen) oder SSL</p>
                            </div>
                        </div>

                        <div>
                            <label for="smtp_username" class="block text-sm font-medium text-gray-700 mb-1">
                                Benutzername *
                            </label>
                            <input type="text" id="smtp_username" name="smtp_username" required
                                   value="<?php echo htmlspecialchars($smtpConfig['username'] ?? ''); ?>"
                                   placeholder="meist Ihre E-Mail-Adresse"
                                   class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-primary-500 focus:border-primary-500">
                        </div>

                        <div>
                            <label for="smtp_password" class="block text-sm font-medium text-gray-700 mb-1">
                                Passwort *
                            </label>
                            <input type="password" id="smtp_password" name="smtp_password" required
                                   value="<?php echo htmlspecialchars($smtpConfig['password'] ?? ''); ?>"
                                   placeholder="SMTP-Passwort"
                                   class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-primary-500 focus:border-primary-500">
                            <p class="mt-1 text-xs text-gray-500">Bei Gmail: App-Passwort erforderlich</p>
                        </div>

                        <div class="border-t border-gray-200 pt-6">
                            <h4 class="text-sm font-medium text-gray-900 mb-4">Absender-Informationen</h4>

                            <div class="space-y-4">
                                <div>
                                    <label for="smtp_from_email" class="block text-sm font-medium text-gray-700 mb-1">
                                        Absender E-Mail *
                                    </label>
                                    <input type="email" id="smtp_from_email" name="smtp_from_email" required
                                           value="<?php echo htmlspecialchars($smtpConfig['from_email'] ?? ''); ?>"
                                           placeholder="noreply@dohmeyer-systems.de"
                                           class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-primary-500 focus:border-primary-500">
                                </div>

                                <div>
                                    <label for="smtp_from_name" class="block text-sm font-medium text-gray-700 mb-1">
                                        Absender Name *
                                    </label>
                                    <input type="text" id="smtp_from_name" name="smtp_from_name" required
                                           value="<?php echo htmlspecialchars($smtpConfig['from_name'] ?? ''); ?>"
                                           placeholder="Dohmeyer Systems"
                                           class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-primary-500 focus:border-primary-500">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end">
                        <button type="submit" class="bg-primary-600 hover:bg-primary-700 text-white px-6 py-2 rounded-md font-medium">
                            <i class="fas fa-save mr-2"></i>Einstellungen speichern
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Test Email -->
        <div class="lg:col-span-1">
            <div class="bg-white shadow-md rounded-lg overflow-hidden">
                <div class="px-6 py-4 bg-gray-50 border-b border-gray-200">
                    <h3 class="text-lg font-medium text-gray-900">
                        <i class="fas fa-paper-plane mr-2"></i>Test-E-Mail senden
                    </h3>
                </div>

                <form method="POST" class="p-6">
                    <input type="hidden" name="action" value="test_email">

                    <div>
                        <label for="test_email" class="block text-sm font-medium text-gray-700 mb-2">
                            Test-E-Mail-Adresse
                        </label>
                        <input type="email" id="test_email" name="test_email" required
                               placeholder="ihre-email@example.com"
                               class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-primary-500 focus:border-primary-500">
                        <p class="mt-2 text-xs text-gray-500">
                            Geben Sie eine E-Mail-Adresse ein, an die eine Test-E-Mail gesendet werden soll.
                        </p>
                    </div>

                    <div class="mt-6">
                        <button type="submit" class="w-full bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-md font-medium">
                            <i class="fas fa-paper-plane mr-2"></i>Test-E-Mail senden
                        </button>
                    </div>
                </form>

                <div class="px-6 py-4 bg-yellow-50 border-t border-yellow-200">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <i class="fas fa-info-circle text-yellow-600"></i>
                        </div>
                        <div class="ml-3">
                            <p class="text-xs text-yellow-800">
                                <strong>Hinweis:</strong> Speichern Sie zuerst Ihre SMTP-Einstellungen, bevor Sie eine Test-E-Mail versenden.
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Config Examples -->
            <div class="mt-6 bg-white shadow-md rounded-lg overflow-hidden">
                <div class="px-6 py-4 bg-gray-50 border-b border-gray-200">
                    <h3 class="text-sm font-medium text-gray-900">
                        <i class="fas fa-book mr-2"></i>Schnellkonfiguration
                    </h3>
                </div>

                <div class="p-4 space-y-3 text-xs">
                    <div class="border-l-4 border-blue-400 pl-3">
                        <p class="font-semibold text-gray-900">Gmail</p>
                        <p class="text-gray-600">Host: smtp.gmail.com</p>
                        <p class="text-gray-600">Port: 587 (TLS)</p>
                        <p class="text-red-600 text-xs mt-1">⚠️ App-Passwort erforderlich!</p>
                    </div>

                    <div class="border-l-4 border-green-400 pl-3">
                        <p class="font-semibold text-gray-900">Strato</p>
                        <p class="text-gray-600">Host: smtp.strato.de</p>
                        <p class="text-gray-600">Port: 465 (SSL)</p>
                    </div>

                    <div class="border-l-4 border-purple-400 pl-3">
                        <p class="font-semibold text-gray-900">IONOS</p>
                        <p class="text-gray-600">Host: smtp.ionos.de</p>
                        <p class="text-gray-600">Port: 587 (TLS)</p>
                    </div>

                    <div class="border-l-4 border-orange-400 pl-3">
                        <p class="font-semibold text-gray-900">Office 365</p>
                        <p class="text-gray-600">Host: smtp.office365.com</p>
                        <p class="text-gray-600">Port: 587 (TLS)</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
?>
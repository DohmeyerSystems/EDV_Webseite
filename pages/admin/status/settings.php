<?php
requireAuth();
requireRole('admin');

require_once __DIR__ . '/../../../includes/StatusService.php';

$statusService = new StatusService();
$db = getDB();

$message = '';
$messageType = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save_settings';

    if ($action === 'save_settings') {
        try {
            $settings = [
                'company_name' => $_POST['company_name'] ?? 'Dohmeyer Systems',
                'status_page_title' => $_POST['status_page_title'] ?? 'System Status',
                'status_page_description' => $_POST['status_page_description'] ?? '',
                'status_page_url' => $_POST['status_page_url'] ?? 'https://dohmeyer-systems.de/status',
                'discord_webhook_url' => $_POST['discord_webhook_url'] ?? '',
                'discord_notifications_enabled' => isset($_POST['discord_notifications_enabled']) ? '1' : '0',
                'email_notifications_enabled' => isset($_POST['email_notifications_enabled']) ? '1' : '0',
                'auto_check_enabled' => isset($_POST['auto_check_enabled']) ? '1' : '0',
                'auto_check_interval' => $_POST['auto_check_interval'] ?? '60',
                'show_uptime_percentage' => isset($_POST['show_uptime_percentage']) ? '1' : '0',
                'show_response_time' => isset($_POST['show_response_time']) ? '1' : '0',
                'public_history_days' => $_POST['public_history_days'] ?? '90'
            ];

            foreach ($settings as $key => $value) {
                $statusService->updateSetting($key, $value);
            }

            $message = 'Einstellungen erfolgreich gespeichert.';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Fehler beim Speichern: ' . $e->getMessage();
            $messageType = 'error';
        }
    }

    if ($action === 'test_discord') {
        try {
            $webhookUrl = $_POST['discord_webhook_url'] ?? '';
            if (empty($webhookUrl)) {
                throw new Exception('Discord Webhook URL ist erforderlich');
            }

            $payload = [
                'embeds' => [[
                    'title' => 'Test-Benachrichtigung',
                    'description' => 'Dies ist eine Test-Benachrichtigung von Ihrem Status-System.',
                    'color' => 0x22c55e,
                    'timestamp' => date('c'),
                    'footer' => ['text' => 'Dohmeyer Systems Status']
                ]]
            ];

            $ch = curl_init($webhookUrl);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($payload),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10
            ]);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode >= 200 && $httpCode < 300) {
                $message = 'Test-Benachrichtigung erfolgreich gesendet!';
                $messageType = 'success';
            } else {
                throw new Exception('Discord hat mit HTTP ' . $httpCode . ' geantwortet');
            }
        } catch (Exception $e) {
            $message = 'Fehler: ' . $e->getMessage();
            $messageType = 'error';
        }
    }

    if ($action === 'send_discord_overview') {
        try {
            $result = $statusService->sendDiscordStatusOverview();
            if ($result) {
                $message = 'Status-Übersicht erfolgreich an Discord gesendet!';
                $messageType = 'success';
            } else {
                throw new Exception('Discord Benachrichtigungen sind nicht aktiviert oder kein Webhook konfiguriert');
            }
        } catch (Exception $e) {
            $message = 'Fehler: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}

// Get current settings
$settings = $statusService->getSettings();

// Get subscribers count
$subscriberCount = $db->fetch("SELECT COUNT(*) as count FROM status_subscribers WHERE is_verified = 1")['count'] ?? 0;

$pageTitle = 'Status Einstellungen - Admin';
$pageDescription = 'Konfiguration der Status-Seite';

ob_start();
?>

<!-- Header -->
<div class="mb-8">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="flex items-center mb-2">
                <a href="/admin/status" class="text-gray-500 hover:text-gray-700 mr-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                </a>
                <h1 class="text-3xl md:text-4xl font-bold text-gray-900">
                    Status <span class="bg-gradient-to-r from-admin-600 to-admin-700 bg-clip-text text-transparent">Einstellungen</span>
                </h1>
            </div>
            <p class="text-gray-600">Konfiguration der Status-Seite und Benachrichtigungen</p>
        </div>
    </div>
</div>

<!-- Message -->
<?php if ($message): ?>
    <div class="mb-6 p-4 rounded-lg <?php echo $messageType === 'success' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>">
        <?php echo htmlspecialchars($message); ?>
    </div>
<?php endif; ?>

<form method="POST">
    <input type="hidden" name="action" value="save_settings">

    <div class="space-y-8">
        <!-- General Settings -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-6">
            <h2 class="text-lg font-bold text-gray-900 mb-6 flex items-center">
                <svg class="w-5 h-5 mr-2 text-admin-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                </svg>
                Allgemeine Einstellungen
            </h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Firmenname</label>
                    <input type="text" name="company_name" value="<?php echo htmlspecialchars($settings['company_name'] ?? 'Dohmeyer Systems'); ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Seitentitel</label>
                    <input type="text" name="status_page_title" value="<?php echo htmlspecialchars($settings['status_page_title'] ?? 'System Status'); ?>"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                </div>
            </div>

            <div class="mt-6">
                <label class="block text-sm font-medium text-gray-700 mb-2">Beschreibung</label>
                <textarea name="status_page_description" rows="2"
                          class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500"><?php echo htmlspecialchars($settings['status_page_description'] ?? ''); ?></textarea>
            </div>

            <div class="mt-6">
                <label class="block text-sm font-medium text-gray-700 mb-2">Status-Seiten URL</label>
                <input type="url" name="status_page_url" value="<?php echo htmlspecialchars($settings['status_page_url'] ?? 'https://dohmeyer-systems.de/status'); ?>"
                       class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500"
                       placeholder="https://status.example.com">
                <p class="mt-1 text-sm text-gray-500">URL für die Discord-Benachrichtigungen und den Button-Link</p>
            </div>
        </div>

        <!-- Display Settings -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-6">
            <h2 class="text-lg font-bold text-gray-900 mb-6 flex items-center">
                <svg class="w-5 h-5 mr-2 text-admin-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                </svg>
                Anzeigeoptionen
            </h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Historie-Zeitraum (Tage)</label>
                    <input type="number" name="public_history_days" value="<?php echo htmlspecialchars($settings['public_history_days'] ?? '90'); ?>" min="7" max="365"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                </div>
            </div>

            <div class="mt-6 flex flex-wrap gap-6">
                <label class="flex items-center">
                    <input type="checkbox" name="show_uptime_percentage" <?php echo ($settings['show_uptime_percentage'] ?? '1') === '1' ? 'checked' : ''; ?>
                           class="w-4 h-4 text-admin-600 border-gray-300 rounded focus:ring-admin-500">
                    <span class="ml-2 text-gray-700">Uptime-Prozentsatz anzeigen</span>
                </label>
                <label class="flex items-center">
                    <input type="checkbox" name="show_response_time" <?php echo ($settings['show_response_time'] ?? '1') === '1' ? 'checked' : ''; ?>
                           class="w-4 h-4 text-admin-600 border-gray-300 rounded focus:ring-admin-500">
                    <span class="ml-2 text-gray-700">Response-Zeit anzeigen</span>
                </label>
            </div>
        </div>

        <!-- Health Check Settings -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-6">
            <h2 class="text-lg font-bold text-gray-900 mb-6 flex items-center">
                <svg class="w-5 h-5 mr-2 text-admin-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
                Automatische Health Checks
            </h2>

            <div class="flex items-center mb-6">
                <label class="flex items-center">
                    <input type="checkbox" name="auto_check_enabled" <?php echo ($settings['auto_check_enabled'] ?? '0') === '1' ? 'checked' : ''; ?>
                           class="w-4 h-4 text-admin-600 border-gray-300 rounded focus:ring-admin-500">
                    <span class="ml-2 text-gray-700">Automatische Health Checks aktivieren</span>
                </label>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Check-Intervall (Sekunden)</label>
                <select name="auto_check_interval" class="w-full md:w-64 px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500">
                    <option value="30" <?php echo ($settings['auto_check_interval'] ?? '60') === '30' ? 'selected' : ''; ?>>30 Sekunden</option>
                    <option value="60" <?php echo ($settings['auto_check_interval'] ?? '60') === '60' ? 'selected' : ''; ?>>1 Minute</option>
                    <option value="120" <?php echo ($settings['auto_check_interval'] ?? '60') === '120' ? 'selected' : ''; ?>>2 Minuten</option>
                    <option value="300" <?php echo ($settings['auto_check_interval'] ?? '60') === '300' ? 'selected' : ''; ?>>5 Minuten</option>
                    <option value="600" <?php echo ($settings['auto_check_interval'] ?? '60') === '600' ? 'selected' : ''; ?>>10 Minuten</option>
                </select>
            </div>

            <div class="mt-6 p-4 bg-blue-50 rounded-lg">
                <h3 class="font-medium text-blue-900 mb-2">Cron Job Einrichtung</h3>
                <p class="text-sm text-blue-700 mb-2">Fügen Sie diesen Cron-Eintrag hinzu, um automatische Checks zu aktivieren:</p>
                <code class="block p-3 bg-blue-100 rounded text-sm text-blue-900 font-mono">
                    * * * * * curl -s -H "X-Cron-Token: your-secret-cron-token" <?php echo (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST']; ?>/api/status/run-checks > /dev/null 2>&1
                </code>
            </div>
        </div>

        <!-- Discord Notifications -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-6">
            <h2 class="text-lg font-bold text-gray-900 mb-6 flex items-center">
                <svg class="w-5 h-5 mr-2 text-admin-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path>
                </svg>
                Discord Benachrichtigungen
            </h2>

            <div class="flex items-center mb-6">
                <label class="flex items-center">
                    <input type="checkbox" name="discord_notifications_enabled" <?php echo ($settings['discord_notifications_enabled'] ?? '0') === '1' ? 'checked' : ''; ?>
                           class="w-4 h-4 text-admin-600 border-gray-300 rounded focus:ring-admin-500">
                    <span class="ml-2 text-gray-700">Discord Benachrichtigungen aktivieren</span>
                </label>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Discord Webhook URL</label>
                <div class="flex space-x-4">
                    <input type="url" name="discord_webhook_url" id="discordWebhookUrl" value="<?php echo htmlspecialchars($settings['discord_webhook_url'] ?? ''); ?>"
                           class="flex-1 px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-admin-500 focus:border-admin-500"
                           placeholder="https://discord.com/api/webhooks/...">
                    <button type="button" onclick="testDiscord()" class="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-colors">
                        Testen
                    </button>
                </div>
            </div>

            <div class="mt-6 p-4 bg-indigo-50 rounded-lg">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="font-medium text-indigo-900">Status-Übersicht an Discord senden</h3>
                        <p class="text-sm text-indigo-700">Sendet den aktuellen Status aller Dienste mit farbigen Status-Indikatoren an Discord.</p>
                    </div>
                    <button type="button" onclick="sendDiscordOverview()" class="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-colors flex items-center">
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path>
                        </svg>
                        Jetzt senden
                    </button>
                </div>
            </div>
        </div>

        <!-- Email Notifications -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-6">
            <h2 class="text-lg font-bold text-gray-900 mb-6 flex items-center">
                <svg class="w-5 h-5 mr-2 text-admin-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                </svg>
                E-Mail Benachrichtigungen
            </h2>

            <div class="flex items-center mb-6">
                <label class="flex items-center">
                    <input type="checkbox" name="email_notifications_enabled" <?php echo ($settings['email_notifications_enabled'] ?? '1') === '1' ? 'checked' : ''; ?>
                           class="w-4 h-4 text-admin-600 border-gray-300 rounded focus:ring-admin-500">
                    <span class="ml-2 text-gray-700">E-Mail Benachrichtigungen aktivieren</span>
                </label>
            </div>

            <div class="p-4 bg-gray-50 rounded-lg">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="font-medium text-gray-900">Aktive Abonnenten</p>
                        <p class="text-sm text-gray-500">Verifizierte E-Mail-Abonnenten</p>
                    </div>
                    <span class="text-2xl font-bold text-admin-600"><?php echo $subscriberCount; ?></span>
                </div>
            </div>
        </div>

        <!-- Save Button -->
        <div class="flex justify-end">
            <button type="submit" class="px-6 py-3 bg-admin-600 text-white rounded-lg hover:bg-admin-700 transition-colors font-medium">
                Einstellungen speichern
            </button>
        </div>
    </div>
</form>

<!-- Discord Test Form -->
<form id="discordTestForm" method="POST" class="hidden">
    <input type="hidden" name="action" value="test_discord">
    <input type="hidden" name="discord_webhook_url" id="discordTestUrl" value="">
</form>

<!-- Discord Overview Form -->
<form id="discordOverviewForm" method="POST" class="hidden">
    <input type="hidden" name="action" value="send_discord_overview">
</form>

<script>
function testDiscord() {
    const webhookUrl = document.getElementById('discordWebhookUrl').value;
    if (!webhookUrl) {
        alert('Bitte geben Sie eine Discord Webhook URL ein.');
        return;
    }
    document.getElementById('discordTestUrl').value = webhookUrl;
    document.getElementById('discordTestForm').submit();
}

function sendDiscordOverview() {
    document.getElementById('discordOverviewForm').submit();
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../../templates/admin-layout.php';
?>
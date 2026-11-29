<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$pageTitle = 'Sicherheitsprotokoll - Dashboard';
$pageDescription = 'Übersicht über alle Sicherheitsereignisse Ihres Kontos.';

$db = getDB();
$userId = $_SESSION['user_id'];

// Get security logs for this user
$logs = [];
try {
    $stmt = $db->prepare("
        SELECT * FROM security_logs 
        WHERE user_id = ? 
        ORDER BY created_at DESC 
        LIMIT 50
    ");
    $stmt->execute([$userId]);
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log('Security logs query error: ' . $e->getMessage());
}

// Define action icons and colors
$actionIcons = [
    'login' => ['icon' => 'fa-sign-in-alt', 'color' => 'text-green-600'],
    'logout' => ['icon' => 'fa-sign-out-alt', 'color' => 'text-gray-600'],
    'failed_login' => ['icon' => 'fa-exclamation-triangle', 'color' => 'text-red-600'],
    'password_change' => ['icon' => 'fa-key', 'color' => 'text-blue-600'],
    '2fa_enabled' => ['icon' => 'fa-shield-alt', 'color' => 'text-green-600'],
    '2fa_disabled' => ['icon' => 'fa-shield-alt', 'color' => 'text-red-600'],
    'profile_update' => ['icon' => 'fa-user-edit', 'color' => 'text-blue-600'],
    'order_placed' => ['icon' => 'fa-shopping-cart', 'color' => 'text-purple-600'],
    'suspicious_activity' => ['icon' => 'fa-exclamation-circle', 'color' => 'text-red-600']
];

$actionLabels = [
    'login' => 'Anmeldung',
    'logout' => 'Abmeldung',
    'failed_login' => 'Fehlgeschlagene Anmeldung',
    'password_change' => 'Passwort geändert',
    '2fa_enabled' => '2FA aktiviert',
    '2fa_disabled' => '2FA deaktiviert',
    'profile_update' => 'Profil aktualisiert',
    'order_placed' => 'Bestellung aufgegeben',
    'suspicious_activity' => 'Verdächtige Aktivität'
];

ob_start();
?>

<div class="min-h-screen bg-gray-50 py-8">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <!-- Header -->
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-900">Sicherheitsprotokoll</h1>
            <p class="text-gray-600 mt-2">Übersicht über alle Sicherheitsereignisse Ihres Kontos</p>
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

        <!-- Security Logs -->
        <div class="bg-white shadow rounded-lg p-6">
            <div class="flex items-center justify-between mb-6">
                <div>
                    <h2 class="text-xl font-semibold text-gray-900">
                        <i class="fas fa-history mr-2 text-blue-600"></i>
                        Sicherheitsereignisse
                    </h2>
                    <p class="text-gray-600 mt-2">
                        Die letzten 50 Sicherheitsereignisse Ihres Kontos
                    </p>
                </div>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                    <i class="fas fa-database mr-1"></i>
                    <?php echo count($logs); ?> Einträge
                </span>
            </div>

            <?php if (empty($logs)): ?>
                <div class="text-center py-12">
                    <i class="fas fa-shield-alt text-4xl text-gray-300 mb-4"></i>
                    <h3 class="text-lg font-medium text-gray-900 mb-2">Keine Sicherheitsereignisse</h3>
                    <p class="text-gray-500">Es wurden noch keine Sicherheitsereignisse aufgezeichnet.</p>
                </div>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($logs as $log): ?>
                        <?php
                        $action = $log['action'];
                        $iconData = $actionIcons[$action] ?? ['icon' => 'fa-info-circle', 'color' => 'text-gray-600'];
                        $label = $actionLabels[$action] ?? ucfirst($action);
                        $details = json_decode($log['details'], true) ?? [];
                        ?>
                        
                        <div class="flex items-start p-4 border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors">
                            <div class="flex-shrink-0">
                                <div class="w-8 h-8 bg-gray-100 rounded-full flex items-center justify-center">
                                    <i class="fas <?php echo $iconData['icon']; ?> <?php echo $iconData['color']; ?>"></i>
                                </div>
                            </div>
                            
                            <div class="ml-4 flex-1">
                                <div class="flex items-center justify-between">
                                    <h3 class="text-sm font-medium text-gray-900">
                                        <?php echo htmlspecialchars($label); ?>
                                    </h3>
                                    <span class="text-xs text-gray-500">
                                        <?php echo date('d.m.Y H:i', strtotime($log['created_at'])); ?>
                                    </span>
                                </div>
                                
                                <div class="mt-1 text-sm text-gray-600">
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <span class="font-medium">IP-Adresse:</span>
                                            <span class="font-mono text-xs"><?php echo htmlspecialchars($log['ip_address'] ?? 'Unbekannt'); ?></span>
                                        </div>
                                        
                                        <?php if (!empty($details['location'])): ?>
                                            <div>
                                                <span class="font-medium">Standort:</span>
                                                <?php echo htmlspecialchars($details['location']); ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($details['browser'])): ?>
                                            <div class="md:col-span-2">
                                                <span class="font-medium">Browser:</span>
                                                <?php echo htmlspecialchars($details['browser']); ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($details['description'])): ?>
                                            <div class="md:col-span-2">
                                                <span class="font-medium">Details:</span>
                                                <?php echo htmlspecialchars($details['description']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <?php if ($action === 'failed_login' || $action === 'suspicious_activity'): ?>
                                    <div class="mt-2 p-2 bg-red-50 border border-red-200 rounded text-xs text-red-800">
                                        <i class="fas fa-exclamation-triangle mr-1"></i>
                                        Sicherheitswarnung: Überprüfen Sie diese Aktivität
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Pagination Info -->
                <div class="mt-6 p-4 bg-gray-50 rounded-lg">
                    <div class="flex items-center justify-between text-sm text-gray-600">
                        <div class="flex items-center">
                            <i class="fas fa-info-circle mr-2"></i>
                            Zeige die letzten 50 Sicherheitsereignisse
                        </div>
                        <div>
                            Automatische Löschung nach 90 Tagen
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Security Tips -->
            <div class="mt-8 p-4 bg-blue-50 border border-blue-200 rounded-lg">
                <h3 class="font-medium text-blue-900 mb-3">
                    <i class="fas fa-lightbulb mr-2"></i>
                    Sicherheitstipps
                </h3>
                <ul class="text-sm text-blue-800 space-y-2">
                    <li class="flex items-start">
                        <i class="fas fa-check-circle mr-2 mt-1 text-blue-600"></i>
                        Überprüfen Sie regelmäßig Ihr Sicherheitsprotokoll auf ungewöhnliche Aktivitäten
                    </li>
                    <li class="flex items-start">
                        <i class="fas fa-check-circle mr-2 mt-1 text-blue-600"></i>
                        Melden Sie verdächtige Anmeldungen sofort an den Support
                    </li>
                    <li class="flex items-start">
                        <i class="fas fa-check-circle mr-2 mt-1 text-blue-600"></i>
                        Aktivieren Sie die Zwei-Faktor-Authentifizierung für zusätzliche Sicherheit
                    </li>
                    <li class="flex items-start">
                        <i class="fas fa-check-circle mr-2 mt-1 text-blue-600"></i>
                        Verwenden Sie unterschiedliche Passwörter für verschiedene Dienste
                    </li>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';
?>
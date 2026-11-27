<?php
requireAuth();
requireRole('admin');

require_once __DIR__ . '/../../../includes/StatusService.php';

$statusService = new StatusService();
$settings = $statusService->getSettings();
$summary = $statusService->getStatusSummary();

$db = getDB();

// Get statistics
$totalServices = count($summary['services']);
$operationalServices = count(array_filter($summary['services'], fn($s) => $s['current_status'] === 'operational'));
$activeIncidents = count($summary['active_incidents']);
$scheduledMaintenance = count($summary['upcoming_maintenance']);

// Get recent checks
$recentChecks = $db->fetchAll("
    SELECT c.*, s.name as service_name
    FROM status_checks c
    JOIN status_services s ON c.service_id = s.id
    ORDER BY c.checked_at DESC
    LIMIT 20
");

// Get subscriber count
$subscriberCount = $db->fetch("SELECT COUNT(*) as count FROM status_subscribers WHERE is_verified = 1")['count'] ?? 0;

$pageTitle = 'Status Dashboard - Admin';
$pageDescription = 'Verwaltung der Status-Seite und Systemüberwachung';

ob_start();
?>

<!-- Header -->
<div class="mb-8">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-3xl md:text-4xl font-bold text-gray-900 mb-2">
                Status <span class="bg-gradient-to-r from-admin-600 to-admin-700 bg-clip-text text-transparent">Dashboard</span>
            </h1>
            <p class="text-gray-600 flex items-center">
                <svg class="w-5 h-5 mr-2 text-admin-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                </svg>
                Systemstatus und Monitoring
            </p>
        </div>
        <div class="flex items-center space-x-4 mt-4 sm:mt-0">
            <a href="/status" target="_blank" class="inline-flex items-center px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition-colors">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path>
                </svg>
                Status-Seite
            </a>
            <a href="/admin/status/settings" class="inline-flex items-center px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition-colors">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                </svg>
                Einstellungen
            </a>
        </div>
    </div>
</div>

<!-- Overall Status Banner -->
<div class="mb-8 p-6 rounded-2xl <?php
    echo match($summary['overall_status']) {
        'operational' => 'bg-green-500',
        'degraded' => 'bg-yellow-500',
        'partial_outage' => 'bg-orange-500',
        'major_outage' => 'bg-red-500',
        'maintenance' => 'bg-blue-500',
        default => 'bg-gray-500'
    };
?>">
    <div class="flex items-center justify-between">
        <div class="flex items-center">
            <?php if ($summary['overall_status'] === 'operational'): ?>
                <svg class="w-10 h-10 text-white mr-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
            <?php else: ?>
                <svg class="w-10 h-10 text-white mr-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                </svg>
            <?php endif; ?>
            <div>
                <h2 class="text-2xl font-bold text-white">
                    <?php echo StatusService::STATUS_LABELS[$summary['overall_status']] ?? 'Unbekannt'; ?>
                </h2>
                <p class="text-white/80 mt-1">
                    <?php echo $operationalServices; ?> von <?php echo $totalServices; ?> Diensten betriebsbereit
                </p>
            </div>
        </div>
        <div class="text-right">
            <p class="text-white/80 text-sm">Gesamtuptime (90 Tage)</p>
            <p class="text-3xl font-bold text-white"><?php echo number_format($summary['overall_uptime'], 2); ?>%</p>
        </div>
    </div>
</div>

<!-- Statistics Cards -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
    <!-- Services -->
    <a href="/admin/status/services" class="group bg-white overflow-hidden shadow-xl rounded-2xl border border-gray-100 card-hover relative">
        <div class="absolute inset-0 bg-gradient-to-br from-blue-50 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
        <div class="p-6 relative z-10">
            <div class="flex items-center justify-between mb-4">
                <p class="text-sm font-semibold text-gray-600 uppercase tracking-wide">Dienste</p>
                <div class="w-12 h-12 bg-gradient-to-br from-blue-500 to-blue-700 rounded-xl flex items-center justify-center shadow-lg transform group-hover:scale-110 transition-transform">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01"></path>
                    </svg>
                </div>
            </div>
            <p class="text-3xl font-bold text-gray-900"><?php echo $totalServices; ?></p>
            <p class="text-sm text-green-600 mt-1"><?php echo $operationalServices; ?> betriebsbereit</p>
        </div>
        <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-blue-500 to-blue-700"></div>
    </a>

    <!-- Active Incidents -->
    <a href="/admin/status/incidents" class="group bg-white overflow-hidden shadow-xl rounded-2xl border border-gray-100 card-hover relative">
        <div class="absolute inset-0 bg-gradient-to-br from-red-50 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
        <div class="p-6 relative z-10">
            <div class="flex items-center justify-between mb-4">
                <p class="text-sm font-semibold text-gray-600 uppercase tracking-wide">Aktive Vorfälle</p>
                <div class="w-12 h-12 bg-gradient-to-br from-red-500 to-red-700 rounded-xl flex items-center justify-center shadow-lg transform group-hover:scale-110 transition-transform">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                    </svg>
                </div>
            </div>
            <p class="text-3xl font-bold text-gray-900"><?php echo $activeIncidents; ?></p>
            <p class="text-sm text-gray-500 mt-1"><?php echo $activeIncidents === 0 ? 'Keine Vorfälle' : 'Vorfälle aktiv'; ?></p>
        </div>
        <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-red-500 to-red-700"></div>
    </a>

    <!-- Scheduled Maintenance -->
    <a href="/admin/status/maintenance" class="group bg-white overflow-hidden shadow-xl rounded-2xl border border-gray-100 card-hover relative">
        <div class="absolute inset-0 bg-gradient-to-br from-purple-50 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300"></div>
        <div class="p-6 relative z-10">
            <div class="flex items-center justify-between mb-4">
                <p class="text-sm font-semibold text-gray-600 uppercase tracking-wide">Geplante Wartungen</p>
                <div class="w-12 h-12 bg-gradient-to-br from-purple-500 to-purple-700 rounded-xl flex items-center justify-center shadow-lg transform group-hover:scale-110 transition-transform">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                    </svg>
                </div>
            </div>
            <p class="text-3xl font-bold text-gray-900"><?php echo $scheduledMaintenance; ?></p>
            <p class="text-sm text-gray-500 mt-1"><?php echo $scheduledMaintenance === 0 ? 'Keine geplant' : 'Wartungen geplant'; ?></p>
        </div>
        <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-purple-500 to-purple-700"></div>
    </a>

    <!-- Subscribers -->
    <div class="group bg-white overflow-hidden shadow-xl rounded-2xl border border-gray-100 relative">
        <div class="p-6 relative z-10">
            <div class="flex items-center justify-between mb-4">
                <p class="text-sm font-semibold text-gray-600 uppercase tracking-wide">Abonnenten</p>
                <div class="w-12 h-12 bg-gradient-to-br from-green-500 to-green-700 rounded-xl flex items-center justify-center shadow-lg">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                    </svg>
                </div>
            </div>
            <p class="text-3xl font-bold text-gray-900"><?php echo $subscriberCount; ?></p>
            <p class="text-sm text-gray-500 mt-1">Verifizierte Abonnenten</p>
        </div>
        <div class="absolute bottom-0 left-0 right-0 h-1 bg-gradient-to-r from-green-500 to-green-700"></div>
    </div>
</div>

<!-- Quick Actions -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
    <!-- Create Incident -->
    <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-6">
        <h3 class="text-lg font-bold text-gray-900 mb-4">Schnellaktionen</h3>
        <div class="grid grid-cols-2 gap-4">
            <a href="/admin/status/incidents?action=create" class="flex items-center p-4 bg-red-50 rounded-xl hover:bg-red-100 transition-colors">
                <div class="w-10 h-10 bg-red-500 rounded-lg flex items-center justify-center mr-3">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                    </svg>
                </div>
                <div>
                    <p class="font-semibold text-red-900">Vorfall melden</p>
                    <p class="text-sm text-red-600">Neuen Incident erstellen</p>
                </div>
            </a>

            <a href="/admin/status/maintenance?action=create" class="flex items-center p-4 bg-blue-50 rounded-xl hover:bg-blue-100 transition-colors">
                <div class="w-10 h-10 bg-blue-500 rounded-lg flex items-center justify-center mr-3">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                    </svg>
                </div>
                <div>
                    <p class="font-semibold text-blue-900">Wartung planen</p>
                    <p class="text-sm text-blue-600">Maintenance erstellen</p>
                </div>
            </a>

            <a href="/admin/status/services?action=create" class="flex items-center p-4 bg-green-50 rounded-xl hover:bg-green-100 transition-colors">
                <div class="w-10 h-10 bg-green-500 rounded-lg flex items-center justify-center mr-3">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                    </svg>
                </div>
                <div>
                    <p class="font-semibold text-green-900">Dienst hinzufügen</p>
                    <p class="text-sm text-green-600">Neuen Service anlegen</p>
                </div>
            </a>

            <button onclick="runHealthChecks()" class="flex items-center p-4 bg-purple-50 rounded-xl hover:bg-purple-100 transition-colors text-left">
                <div class="w-10 h-10 bg-purple-500 rounded-lg flex items-center justify-center mr-3">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                    </svg>
                </div>
                <div>
                    <p class="font-semibold text-purple-900">Health Checks</p>
                    <p class="text-sm text-purple-600">Jetzt ausführen</p>
                </div>
            </button>
        </div>
    </div>

    <!-- Services Overview -->
    <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-6">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-lg font-bold text-gray-900">Dienste Übersicht</h3>
            <a href="/admin/status/services" class="text-admin-600 hover:text-admin-700 text-sm font-medium">Alle anzeigen</a>
        </div>
        <div class="space-y-3">
            <?php foreach (array_slice($summary['services'], 0, 5) as $service): ?>
                <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                    <div class="flex items-center">
                        <div class="w-3 h-3 rounded-full mr-3 <?php
                            echo match($service['current_status']) {
                                'operational' => 'bg-green-500',
                                'degraded' => 'bg-yellow-500',
                                'partial_outage' => 'bg-orange-500',
                                'major_outage' => 'bg-red-500',
                                'maintenance' => 'bg-blue-500',
                                default => 'bg-gray-500'
                            };
                        ?>"></div>
                        <span class="font-medium text-gray-900"><?php echo htmlspecialchars($service['name']); ?></span>
                    </div>
                    <div class="flex items-center space-x-4">
                        <?php if ($service['response_time_ms']): ?>
                            <span class="text-sm text-gray-500"><?php echo $service['response_time_ms']; ?>ms</span>
                        <?php endif; ?>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php
                            echo match($service['current_status']) {
                                'operational' => 'bg-green-100 text-green-800',
                                'degraded' => 'bg-yellow-100 text-yellow-800',
                                'partial_outage' => 'bg-orange-100 text-orange-800',
                                'major_outage' => 'bg-red-100 text-red-800',
                                'maintenance' => 'bg-blue-100 text-blue-800',
                                default => 'bg-gray-100 text-gray-800'
                            };
                        ?>">
                            <?php echo StatusService::STATUS_LABELS[$service['current_status']] ?? 'Unbekannt'; ?>
                        </span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Recent Health Checks -->
<div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-6">
    <div class="flex items-center justify-between mb-4">
        <h3 class="text-lg font-bold text-gray-900">Letzte Health Checks</h3>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full">
            <thead>
                <tr class="border-b border-gray-200">
                    <th class="text-left py-3 px-4 text-xs font-semibold text-gray-500 uppercase tracking-wider">Dienst</th>
                    <th class="text-left py-3 px-4 text-xs font-semibold text-gray-500 uppercase tracking-wider">Status</th>
                    <th class="text-left py-3 px-4 text-xs font-semibold text-gray-500 uppercase tracking-wider">Response Zeit</th>
                    <th class="text-left py-3 px-4 text-xs font-semibold text-gray-500 uppercase tracking-wider">HTTP Code</th>
                    <th class="text-left py-3 px-4 text-xs font-semibold text-gray-500 uppercase tracking-wider">Zeitpunkt</th>
                    <th class="text-left py-3 px-4 text-xs font-semibold text-gray-500 uppercase tracking-wider">Fehler</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php if (empty($recentChecks)): ?>
                    <tr>
                        <td colspan="6" class="text-center py-8 text-gray-500">
                            Noch keine Health Checks durchgeführt
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recentChecks as $check): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="py-3 px-4 font-medium text-gray-900">
                                <?php echo htmlspecialchars($check['service_name']); ?>
                            </td>
                            <td class="py-3 px-4">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php
                                    echo match($check['status']) {
                                        'operational' => 'bg-green-100 text-green-800',
                                        'degraded' => 'bg-yellow-100 text-yellow-800',
                                        'partial_outage' => 'bg-orange-100 text-orange-800',
                                        'major_outage' => 'bg-red-100 text-red-800',
                                        default => 'bg-gray-100 text-gray-800'
                                    };
                                ?>">
                                    <?php echo StatusService::STATUS_LABELS[$check['status']] ?? 'Unbekannt'; ?>
                                </span>
                            </td>
                            <td class="py-3 px-4 text-gray-600">
                                <?php echo $check['response_time_ms'] ? $check['response_time_ms'] . ' ms' : '-'; ?>
                            </td>
                            <td class="py-3 px-4 text-gray-600">
                                <?php echo $check['status_code'] ?? '-'; ?>
                            </td>
                            <td class="py-3 px-4 text-gray-600">
                                <?php echo date('d.m.Y H:i:s', strtotime($check['checked_at'])); ?>
                            </td>
                            <td class="py-3 px-4 text-gray-600 text-sm">
                                <?php echo $check['error_message'] ? htmlspecialchars(substr($check['error_message'], 0, 50)) . '...' : '-'; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function runHealthChecks() {
    const button = event.currentTarget;
    const originalHtml = button.innerHTML;
    button.innerHTML = '<div class="w-10 h-10 bg-purple-500 rounded-lg flex items-center justify-center mr-3"><svg class="w-5 h-5 text-white animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg></div><div><p class="font-semibold text-purple-900">Wird ausgeführt...</p><p class="text-sm text-purple-600">Bitte warten</p></div>';
    button.disabled = true;

    fetch('/api/status/run-checks', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            window.location.reload();
        } else {
            alert('Fehler: ' + (data.error || 'Unbekannter Fehler'));
            button.innerHTML = originalHtml;
            button.disabled = false;
        }
    })
    .catch(error => {
        alert('Fehler beim Ausführen der Health Checks');
        button.innerHTML = originalHtml;
        button.disabled = false;
    });
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../../templates/admin-layout.php';
?>
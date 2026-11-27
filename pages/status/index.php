<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/StatusService.php';

$statusService = new StatusService();
$settings = $statusService->getSettings();
$summary = $statusService->getStatusSummary();

$overallStatus = $summary['overall_status'];
$services = $summary['services'];
$activeIncidents = $summary['active_incidents'];
$activeMaintenance = $summary['active_maintenance'];
$upcomingMaintenance = $summary['upcoming_maintenance'];

// Group services by category
$servicesByCategory = [];
foreach ($services as $service) {
    $category = $service['category'] ?? 'other';
    if (!isset($servicesByCategory[$category])) {
        $servicesByCategory[$category] = [];
    }
    $servicesByCategory[$category][] = $service;
}

$categoryLabels = [
    'core' => 'Kernsysteme',
    'infrastructure' => 'Infrastruktur',
    'integrations' => 'Integrationen',
    'other' => 'Sonstige'
];

$pageTitle = $settings['page_title'] ?? 'System Status';
$pageDescription = $settings['page_description'] ?? 'Aktueller Status aller Dienste';

ob_start();
?>

<!-- Overall Status Banner -->
<div class="status-<?php echo $overallStatus; ?> py-8">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-center">
            <?php if ($overallStatus === 'operational'): ?>
                <svg class="w-8 h-8 text-white mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
            <?php elseif ($overallStatus === 'maintenance'): ?>
                <svg class="w-8 h-8 text-white mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                </svg>
            <?php else: ?>
                <svg class="w-8 h-8 text-white mr-3 pulse-dot" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                </svg>
            <?php endif; ?>
            <h1 class="text-2xl md:text-3xl font-bold text-white">
                <?php echo StatusService::STATUS_LABELS[$overallStatus] ?? 'Unbekannt'; ?>
            </h1>
        </div>
        <?php if ($overallStatus === 'operational'): ?>
            <p class="text-center text-white/90 mt-2">
                <?php echo htmlspecialchars($settings['all_operational_message'] ?? 'Alle Systeme funktionieren einwandfrei.'); ?>
            </p>
        <?php endif; ?>
    </div>
</div>

<div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

    <!-- Active Incidents -->
    <?php if (!empty($activeIncidents)): ?>
        <div class="mb-8">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">Aktive Vorfälle</h2>
            <div class="space-y-4">
                <?php foreach ($activeIncidents as $incident): ?>
                    <div class="bg-white rounded-lg border-l-4 border-<?php echo $incident['impact'] === 'critical' ? 'red' : ($incident['impact'] === 'major' ? 'orange' : 'yellow'); ?>-500 shadow-sm p-6">
                        <div class="flex items-start justify-between">
                            <div>
                                <h3 class="font-semibold text-gray-900"><?php echo htmlspecialchars($incident['title']); ?></h3>
                                <p class="text-sm text-gray-500 mt-1">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium status-bg-<?php echo $incident['impact'] === 'critical' ? 'major_outage' : 'degraded'; ?>">
                                        <?php echo StatusService::INCIDENT_STATUS_LABELS[$incident['status']]; ?>
                                    </span>
                                    <?php if ($incident['affected_services']): ?>
                                        <span class="ml-2">Betrifft: <?php echo htmlspecialchars($incident['affected_services']); ?></span>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <span class="text-sm text-gray-400"><?php echo date('d.m.Y H:i', strtotime($incident['started_at'])); ?></span>
                        </div>
                        <p class="mt-3 text-gray-600"><?php echo nl2br(htmlspecialchars($incident['message'])); ?></p>
                        <a href="/status/incident/<?php echo htmlspecialchars($incident['slug']); ?>" class="text-primary-600 hover:text-primary-700 text-sm font-medium mt-3 inline-block">
                            Details anzeigen &rarr;
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Active Maintenance -->
    <?php if (!empty($activeMaintenance)): ?>
        <div class="mb-8">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">Laufende Wartung</h2>
            <div class="space-y-4">
                <?php foreach ($activeMaintenance as $maintenance): ?>
                    <div class="bg-blue-50 border border-blue-200 rounded-lg p-6">
                        <div class="flex items-center">
                            <svg class="w-5 h-5 text-blue-600 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                            </svg>
                            <h3 class="font-semibold text-blue-900"><?php echo htmlspecialchars($maintenance['title']); ?></h3>
                        </div>
                        <p class="text-blue-700 mt-2"><?php echo nl2br(htmlspecialchars($maintenance['description'])); ?></p>
                        <p class="text-sm text-blue-600 mt-2">
                            Geplantes Ende: <?php echo date('d.m.Y H:i', strtotime($maintenance['scheduled_end'])); ?>
                        </p>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Services Status -->
    <div class="mb-8">
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-lg font-semibold text-gray-900">Systemstatus</h2>
            <div class="flex items-center space-x-4 text-sm">
                <div class="flex items-center">
                    <div class="w-3 h-3 rounded-full status-dot-operational mr-2"></div>
                    <span class="text-gray-600">Betriebsbereit</span>
                </div>
                <div class="flex items-center">
                    <div class="w-3 h-3 rounded-full status-dot-degraded mr-2"></div>
                    <span class="text-gray-600">Eingeschränkt</span>
                </div>
                <div class="flex items-center">
                    <div class="w-3 h-3 rounded-full status-dot-major_outage mr-2"></div>
                    <span class="text-gray-600">Ausfall</span>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-sm border border-gray-200 divide-y divide-gray-200">
            <?php foreach ($servicesByCategory as $category => $categoryServices): ?>
                <div class="p-4">
                    <h3 class="text-sm font-medium text-gray-500 uppercase tracking-wide mb-3">
                        <?php echo $categoryLabels[$category] ?? ucfirst($category); ?>
                    </h3>
                    <div class="space-y-3">
                        <?php foreach ($categoryServices as $service): ?>
                            <div class="flex items-center justify-between py-2">
                                <div class="flex items-center">
                                    <div class="w-3 h-3 rounded-full status-dot-<?php echo $service['current_status']; ?> mr-3 <?php echo $service['current_status'] !== 'operational' ? 'pulse-dot' : ''; ?>"></div>
                                    <div>
                                        <span class="font-medium text-gray-900"><?php echo htmlspecialchars($service['name']); ?></span>
                                        <?php if ($service['description']): ?>
                                            <p class="text-sm text-gray-500"><?php echo htmlspecialchars($service['description']); ?></p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="flex items-center space-x-4">
                                    <?php if ($settings['show_response_time'] ?? true && $service['response_time_ms']): ?>
                                        <span class="text-sm text-gray-400"><?php echo $service['response_time_ms']; ?>ms</span>
                                    <?php endif; ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium status-bg-<?php echo $service['current_status']; ?>">
                                        <?php echo StatusService::STATUS_LABELS[$service['current_status']]; ?>
                                    </span>
                                </div>
                            </div>

                            <!-- Uptime Bar -->
                            <?php if ($settings['show_uptime_percentage'] ?? true):
                                $uptimeHistory = $statusService->getUptimeHistory($service['id'], 90);
                                $uptimeDays = [];
                                for ($i = 89; $i >= 0; $i--) {
                                    $date = date('Y-m-d', strtotime("-$i days"));
                                    $uptimeDays[$date] = null;
                                }
                                foreach ($uptimeHistory as $day) {
                                    $uptimeDays[$day['date']] = $day;
                                }
                            ?>
                            <div class="ml-6 mt-2">
                                <div class="uptime-bar">
                                    <?php foreach ($uptimeDays as $date => $dayData): ?>
                                        <?php
                                        $status = 'operational';
                                        $uptime = 100;
                                        if ($dayData) {
                                            $status = $dayData['worst_status'];
                                            $uptime = $dayData['uptime_percentage'];
                                        }
                                        $tooltip = date('d.m.Y', strtotime($date)) . " - " . number_format($uptime, 1) . "% Uptime";
                                        ?>
                                        <div class="uptime-day status-dot-<?php echo $status; ?>"
                                             data-tooltip="<?php echo htmlspecialchars($tooltip); ?>"
                                             style="opacity: <?php echo $dayData ? '1' : '0.3'; ?>">
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="flex justify-between text-xs text-gray-400 mt-1">
                                    <span>90 Tage</span>
                                    <span><?php echo number_format($service['uptime_percentage'] ?? 100, 2); ?>% Uptime</span>
                                    <span>Heute</span>
                                </div>
                            </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Upcoming Maintenance -->
    <?php if (!empty($upcomingMaintenance)): ?>
        <div class="mb-8">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">Geplante Wartungen</h2>
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 divide-y divide-gray-200">
                <?php foreach ($upcomingMaintenance as $maintenance): ?>
                    <div class="p-4">
                        <div class="flex items-start justify-between">
                            <div>
                                <h3 class="font-medium text-gray-900"><?php echo htmlspecialchars($maintenance['title']); ?></h3>
                                <p class="text-sm text-gray-500 mt-1"><?php echo htmlspecialchars($maintenance['description']); ?></p>
                                <?php if ($maintenance['affected_services']): ?>
                                    <p class="text-sm text-gray-400 mt-1">Betrifft: <?php echo htmlspecialchars($maintenance['affected_services']); ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="text-right">
                                <div class="text-sm font-medium text-gray-900">
                                    <?php echo date('d.m.Y', strtotime($maintenance['scheduled_start'])); ?>
                                </div>
                                <div class="text-sm text-gray-500">
                                    <?php echo date('H:i', strtotime($maintenance['scheduled_start'])); ?> - <?php echo date('H:i', strtotime($maintenance['scheduled_end'])); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Recent Incidents -->
    <?php
    $recentIncidents = $statusService->getAllIncidents(true, 10);
    if (!empty($recentIncidents)):
    ?>
        <div>
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold text-gray-900">Letzte Vorfälle</h2>
                <a href="/status/history" class="text-primary-600 hover:text-primary-700 text-sm font-medium">
                    Alle anzeigen &rarr;
                </a>
            </div>
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 divide-y divide-gray-200">
                <?php foreach ($recentIncidents as $incident): ?>
                    <div class="p-4">
                        <div class="flex items-start justify-between">
                            <div class="flex items-start">
                                <div class="w-3 h-3 rounded-full mt-1.5 mr-3 <?php echo $incident['status'] === 'resolved' ? 'bg-green-500' : 'bg-yellow-500'; ?>"></div>
                                <div>
                                    <h3 class="font-medium text-gray-900"><?php echo htmlspecialchars($incident['title']); ?></h3>
                                    <p class="text-sm text-gray-500 mt-1">
                                        <?php echo StatusService::INCIDENT_STATUS_LABELS[$incident['status']]; ?>
                                        <?php if ($incident['resolved_at']): ?>
                                            - Behoben am <?php echo date('d.m.Y H:i', strtotime($incident['resolved_at'])); ?>
                                        <?php endif; ?>
                                    </p>
                                </div>
                            </div>
                            <span class="text-sm text-gray-400"><?php echo date('d.m.Y', strtotime($incident['started_at'])); ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/status-layout.php';
?>
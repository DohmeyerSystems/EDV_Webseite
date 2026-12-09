<?php
/**
 * Discord Bot Dashboard - Customer Overview
 * Shows all customer's bots and their status
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/PterodactylService.php';

if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$db = getDB();
$userId = $_SESSION['user_id'];

// Initialize Pterodactyl service
$pterodactyl = new PterodactylService($db->getConnection());

// Get user's bot servers (including suspended ones)
$servers = $db->query("
    SELECT
        dbs.*,
        dbp.name as plan_name,
        dbp.ram_mb,
        dbp.cpu_percent,
        dbp.disk_mb,
        dbp.monthly_price,
        dbsub.status as subscription_status,
        dbsub.next_billing_date
    FROM discord_bot_servers dbs
    JOIN discord_bot_plans dbp ON dbs.plan_id = dbp.id
    LEFT JOIN discord_bot_subscriptions dbsub ON dbs.subscription_id = dbsub.id
    WHERE dbs.user_id = ? AND dbs.status IN ('active', 'suspended')
    ORDER BY dbs.created_at DESC
", [$userId])->fetchAll(PDO::FETCH_ASSOC);

// Fetch live status from Pterodactyl for each server and calculate payment status
foreach ($servers as &$server) {
    $server['live_status'] = null;
    $server['resources'] = null;
    $server['is_locked'] = false;
    $server['days_overdue'] = 0;

    // Calculate if server is locked due to overdue payment
    if ($server['next_billing_date']) {
        $nextBilling = new DateTime($server['next_billing_date']);
        $now = new DateTime();
        $diff = $now->diff($nextBilling);
        $daysUntilBilling = $diff->days;
        if ($nextBilling < $now) {
            $daysUntilBilling = -$daysUntilBilling;
            if ($daysUntilBilling <= -1) {
                $server['is_locked'] = true;
                $server['days_overdue'] = abs($daysUntilBilling);
            }
        }
    }

    // Skip API calls for suspended servers to avoid errors
    if ($server['status'] === 'suspended') {
        $server['live_status'] = 'suspended';
    } elseif ($server['pterodactyl_server_identifier'] && $pterodactyl->isConfigured()) {
        try {
            $resources = $pterodactyl->getServerResources($server['pterodactyl_server_identifier']);
            $server['live_status'] = $resources['current_state'] ?? 'unknown';
            $server['resources'] = $resources;
        } catch (ServerSuspendedException $e) {
            // Server was suspended via API, update local status
            $server['live_status'] = 'suspended';
            error_log("Discord Bot Resources Error: " . $e->getMessage());
        } catch (Exception $e) {
            $server['live_status'] = 'error';
            error_log("Discord Bot Resources Error: " . $e->getMessage());
        }
    }
}
unset($server);

// Get available plans for upsell
$plans = $db->query("
    SELECT * FROM discord_bot_plans
    WHERE is_active = 1
    ORDER BY sort_order ASC
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Discord Bots - Dashboard';
$pageDescription = 'Verwalte deine Discord Bots';

ob_start();
?>

<div class="min-h-screen bg-gray-50 py-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <!-- Header -->
        <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-8">
            <div>
                <h1 class="text-3xl font-bold text-gray-900 flex items-center gap-3">
                    <i class="fab fa-discord text-indigo-600"></i>
                    Discord Bots
                </h1>
                <p class="text-gray-600 mt-1">Verwalte deine Discord Bot Server</p>
            </div>
            <div class="mt-4 md:mt-0">
                <a href="/dashboard/discord-bots/order" class="inline-flex items-center px-6 py-3 bg-gradient-to-r from-indigo-600 to-purple-600 text-white font-bold rounded-xl hover:from-indigo-700 hover:to-purple-700 transition shadow-lg">
                    <i class="fas fa-plus mr-2"></i>
                    Neuen Bot erstellen
                </a>
            </div>
        </div>

        <?php if (empty($servers)): ?>
            <!-- Empty State -->
            <div class="bg-white rounded-2xl shadow-lg p-12 text-center">
                <div class="w-24 h-24 bg-gradient-to-br from-indigo-100 to-purple-100 rounded-full flex items-center justify-center mx-auto mb-6">
                    <i class="fab fa-discord text-5xl text-indigo-600"></i>
                </div>
                <h2 class="text-2xl font-bold text-gray-900 mb-3">Noch keine Bots</h2>
                <p class="text-gray-600 mb-8 max-w-md mx-auto">
                    Du hast noch keinen Discord Bot Server. Erstelle jetzt deinen ersten Bot und hoste ihn 24/7 auf unserer Infrastruktur.
                </p>
                <a href="/dashboard/discord-bots/order" class="inline-flex items-center px-8 py-4 bg-gradient-to-r from-indigo-600 to-purple-600 text-white font-bold rounded-xl hover:from-indigo-700 hover:to-purple-700 transition shadow-lg">
                    <i class="fas fa-rocket mr-2"></i>
                    Ersten Bot erstellen
                </a>

                <!-- Plans Preview -->
                <div class="mt-12 grid grid-cols-1 md:grid-cols-3 gap-6">
                    <?php foreach ($plans as $plan): ?>
                        <div class="bg-gray-50 rounded-xl p-6 text-left">
                            <h3 class="font-bold text-gray-900 mb-2"><?= htmlspecialchars($plan['name']) ?></h3>
                            <p class="text-3xl font-bold text-indigo-600 mb-2">
                                <?= number_format($plan['monthly_price'], 2, ',', '.') ?> €
                                <span class="text-sm text-gray-500 font-normal">/Monat</span>
                            </p>
                            <div class="text-sm text-gray-600">
                                <?= $plan['ram_mb'] ?> MB RAM • <?= $plan['cpu_percent'] ?>% CPU • <?= round($plan['disk_mb']/1024, 1) ?> GB SSD
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php else: ?>
            <!-- Servers Grid -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <?php foreach ($servers as $server): ?>
                    <?php
                    $statusColors = [
                        'running' => 'bg-green-100 text-green-800',
                        'starting' => 'bg-yellow-100 text-yellow-800',
                        'stopping' => 'bg-orange-100 text-orange-800',
                        'offline' => 'bg-gray-100 text-gray-800',
                        'suspended' => 'bg-red-100 text-red-800',
                        'error' => 'bg-red-100 text-red-800',
                        'unknown' => 'bg-gray-100 text-gray-800'
                    ];
                    $statusLabels = [
                        'running' => 'Online',
                        'starting' => 'Startet...',
                        'stopping' => 'Stoppt...',
                        'offline' => 'Offline',
                        'suspended' => 'Gesperrt',
                        'error' => 'Fehler',
                        'unknown' => 'Unbekannt'
                    ];
                    // If server is suspended in database, always show suspended status
                    $status = ($server['status'] === 'suspended') ? 'suspended' : ($server['live_status'] ?? 'unknown');
                    $languageIcons = [
                        'nodejs' => 'fab fa-node-js text-green-600',
                        'python' => 'fab fa-python text-yellow-600',
                        'java' => 'fab fa-java text-red-600'
                    ];
                    ?>
                    <div class="bg-white rounded-2xl shadow-lg overflow-hidden hover:shadow-xl transition-shadow"
                         data-server-id="<?= $server['id'] ?>"
                         data-server-identifier="<?= htmlspecialchars($server['pterodactyl_server_identifier'] ?? '') ?>"
                         data-ram-limit="<?= $server['ram_mb'] ?>"
                         data-disk-limit="<?= $server['disk_mb'] ?>">
                        <!-- Server Header -->
                        <div class="p-6 border-b border-gray-100">
                            <div class="flex items-start justify-between">
                                <div class="flex items-center gap-4">
                                    <div class="w-14 h-14 bg-gradient-to-br from-indigo-500 to-purple-600 rounded-xl flex items-center justify-center">
                                        <i class="<?= $languageIcons[$server['language']] ?? 'fab fa-discord' ?> text-2xl text-white"></i>
                                    </div>
                                    <div>
                                        <h3 class="text-xl font-bold text-gray-900"><?= htmlspecialchars($server['name']) ?></h3>
                                        <p class="text-gray-500 text-sm">
                                            <?= htmlspecialchars($server['plan_name']) ?>
                                            <?php if ($server['ip_address'] && $server['port']): ?>
                                                • <?= $server['ip_address'] ?>:<?= $server['port'] ?>
                                            <?php endif; ?>
                                        </p>
                                    </div>
                                </div>
                                <span class="server-status inline-flex items-center px-3 py-1 rounded-full text-sm font-medium <?= $statusColors[$status] ?>" data-status="<?= $status ?>">
                                    <?php if ($status === 'running'): ?>
                                        <span class="w-2 h-2 bg-green-500 rounded-full mr-2 animate-pulse"></span>
                                    <?php endif; ?>
                                    <span class="status-text"><?= $statusLabels[$status] ?></span>
                                </span>
                            </div>
                        </div>

                        <!-- Resources (Live Updated) -->
                        <div class="px-6 py-4 bg-gray-50 server-resources">
                            <div class="grid grid-cols-3 gap-4">
                                <div>
                                    <div class="text-xs text-gray-500 mb-1">CPU</div>
                                    <?php $cpuUsage = $server['resources'] ? min(100, round($server['resources']['resources']['cpu_absolute'] ?? 0, 1)) : 0; ?>
                                    <div class="flex items-center gap-2">
                                        <div class="flex-1 h-2 bg-gray-200 rounded-full overflow-hidden">
                                            <div class="cpu-bar h-full bg-indigo-500 rounded-full transition-[width] duration-500 ease-out" style="width: <?= $cpuUsage ?>%"></div>
                                        </div>
                                        <span class="cpu-text text-sm font-medium w-12 text-right"><?= $cpuUsage ?>%</span>
                                    </div>
                                </div>
                                <div>
                                    <div class="text-xs text-gray-500 mb-1">RAM</div>
                                    <?php
                                    $ramUsed = $server['resources'] ? round(($server['resources']['resources']['memory_bytes'] ?? 0) / (1024 * 1024)) : 0;
                                    $ramLimit = $server['ram_mb'];
                                    $ramPercent = $ramLimit > 0 ? min(100, round(($ramUsed / $ramLimit) * 100)) : 0;
                                    ?>
                                    <div class="flex items-center gap-2">
                                        <div class="flex-1 h-2 bg-gray-200 rounded-full overflow-hidden">
                                            <div class="ram-bar h-full bg-purple-500 rounded-full transition-[width] duration-500 ease-out" style="width: <?= $ramPercent ?>%"></div>
                                        </div>
                                        <span class="ram-text text-sm font-medium w-20 text-right"><?= $ramUsed ?>/<?= $ramLimit ?> MB</span>
                                    </div>
                                </div>
                                <div>
                                    <div class="text-xs text-gray-500 mb-1">Disk</div>
                                    <?php
                                    $diskUsed = $server['resources'] ? round(($server['resources']['resources']['disk_bytes'] ?? 0) / (1024 * 1024)) : 0;
                                    $diskLimit = $server['disk_mb'];
                                    $diskPercent = $diskLimit > 0 ? min(100, round(($diskUsed / $diskLimit) * 100)) : 0;
                                    ?>
                                    <div class="flex items-center gap-2">
                                        <div class="flex-1 h-2 bg-gray-200 rounded-full overflow-hidden">
                                            <div class="disk-bar h-full bg-pink-500 rounded-full transition-[width] duration-500 ease-out" style="width: <?= $diskPercent ?>%"></div>
                                        </div>
                                        <span class="disk-text text-sm font-medium w-12 text-right"><?= $diskPercent ?>%</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Payment Overdue Warning -->
                        <?php if ($server['is_locked']): ?>
                        <div class="px-6 py-3 bg-red-50 border-t border-red-100">
                            <div class="flex items-center gap-2 text-red-700">
                                <i class="fas fa-exclamation-triangle"></i>
                                <span class="text-sm font-medium">
                                    Zugang gesperrt - Zahlung <?= $server['days_overdue'] ?> <?= $server['days_overdue'] === 1 ? 'Tag' : 'Tage' ?> überfällig
                                </span>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- Actions -->
                        <div class="p-6">
                            <div class="flex flex-wrap gap-3 server-actions" data-status="<?= $status ?>" data-locked="<?= $server['is_locked'] ? 'true' : 'false' ?>">
                                <?php if ($server['is_locked']): ?>
                                    <!-- Locked State - Disabled Buttons -->
                                    <span class="inline-flex items-center px-4 py-2 bg-gray-200 text-gray-500 rounded-lg cursor-not-allowed">
                                        <i class="fas fa-lock mr-2"></i> Gesperrt
                                    </span>
                                <?php else: ?>
                                    <!-- Power Controls -->
                                    <?php if ($server['status'] === 'active' && $server['pterodactyl_server_identifier']): ?>
                                        <?php if ($status === 'running'): ?>
                                            <button onclick="serverAction('<?= $server['pterodactyl_server_identifier'] ?>', 'restart')"
                                                    class="btn-restart inline-flex items-center px-4 py-2 bg-yellow-100 text-yellow-800 rounded-lg hover:bg-yellow-200 transition-colors">
                                                <i class="fas fa-redo mr-2"></i> Restart
                                            </button>
                                            <button onclick="serverAction('<?= $server['pterodactyl_server_identifier'] ?>', 'stop')"
                                                    class="btn-stop inline-flex items-center px-4 py-2 bg-red-100 text-red-800 rounded-lg hover:bg-red-200 transition-colors">
                                                <i class="fas fa-stop mr-2"></i> Stop
                                            </button>
                                        <?php else: ?>
                                            <button onclick="serverAction('<?= $server['pterodactyl_server_identifier'] ?>', 'start')"
                                                    class="btn-start inline-flex items-center px-4 py-2 bg-green-100 text-green-800 rounded-lg hover:bg-green-200 transition-colors">
                                                <i class="fas fa-play mr-2"></i> Start
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                <?php endif; ?>

                                <!-- Subscription Details Button -->
                                <a href="/dashboard/discord-bots/manage?id=<?= $server['id'] ?>"
                                   class="inline-flex items-center px-4 py-2 bg-gray-100 text-gray-800 rounded-lg hover:bg-gray-200 transition-colors">
                                    <i class="fas fa-cog mr-2"></i> Details
                                </a>

                                <!-- Pterodactyl Panel Button -->
                                <?php if ($server['pterodactyl_server_identifier']): ?>
                                    <?php if ($server['is_locked']): ?>
                                    <span class="inline-flex items-center px-4 py-2 bg-gray-200 text-gray-500 rounded-lg cursor-not-allowed" title="Zugang gesperrt wegen ausstehender Zahlung">
                                        <i class="fas fa-terminal mr-2"></i> Server
                                    </span>
                                    <?php else: ?>
                                    <a href="<?= rtrim(PTERODACTYL_PANEL_URL, '/') ?>/server/<?= $server['pterodactyl_server_identifier'] ?>"
                                       target="_blank"
                                       class="inline-flex items-center px-4 py-2 bg-indigo-100 text-indigo-800 rounded-lg hover:bg-indigo-200 transition-colors">
                                        <i class="fas fa-terminal mr-2"></i> Server
                                    </a>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>

                            <!-- Subscription Info -->
                            <?php if ($server['next_billing_date']): ?>
                                <div class="mt-4 pt-4 border-t border-gray-100 text-sm <?= $server['is_locked'] ? 'text-red-500' : 'text-gray-500' ?>">
                                    <i class="fas fa-calendar-alt mr-1"></i>
                                    <?php if ($server['is_locked']): ?>
                                        Zahlung überfällig seit: <?= date('d.m.Y', strtotime($server['next_billing_date'])) ?>
                                    <?php else: ?>
                                        Nächste Abrechnung: <?= date('d.m.Y', strtotime($server['next_billing_date'])) ?>
                                    <?php endif; ?>
                                    (<?= number_format($server['monthly_price'], 2, ',', '.') ?> €)
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Custom Modal -->
<div id="customModal" class="fixed inset-0 z-50 hidden">
    <div class="fixed inset-0 bg-black/50 backdrop-blur-sm transition-opacity" onclick="closeModal()"></div>
    <div class="fixed inset-0 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full transform transition scale-95 opacity-0" id="modalContent">
            <div class="p-6">
                <div class="flex items-center gap-4 mb-4">
                    <div id="modalIcon" class="w-12 h-12 rounded-full flex items-center justify-center">
                        <i class="fas fa-question text-xl"></i>
                    </div>
                    <div>
                        <h3 id="modalTitle" class="text-xl font-bold text-gray-900"></h3>
                        <p id="modalMessage" class="text-gray-600 mt-1"></p>
                    </div>
                </div>
            </div>
            <div class="px-6 pb-6 flex gap-3 justify-end">
                <button onclick="closeModal()" class="px-5 py-2.5 bg-gray-100 text-gray-700 font-medium rounded-xl hover:bg-gray-200 transition-colors">
                    Abbrechen
                </button>
                <button id="modalConfirmBtn" class="px-5 py-2.5 font-medium rounded-xl transition-colors">
                    Bestätigen
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// Custom Modal System
let modalCallback = null;

function showModal(options) {
    const modal = document.getElementById('customModal');
    const content = document.getElementById('modalContent');
    const icon = document.getElementById('modalIcon');
    const title = document.getElementById('modalTitle');
    const message = document.getElementById('modalMessage');
    const confirmBtn = document.getElementById('modalConfirmBtn');

    // Set content
    title.textContent = options.title || 'Bestätigung';
    message.textContent = options.message || '';

    // Set icon style based on type
    const iconStyles = {
        'start': { bg: 'bg-green-100', color: 'text-green-600', icon: 'fa-play' },
        'stop': { bg: 'bg-red-100', color: 'text-red-600', icon: 'fa-stop' },
        'restart': { bg: 'bg-yellow-100', color: 'text-yellow-600', icon: 'fa-redo' },
        'kill': { bg: 'bg-red-100', color: 'text-red-600', icon: 'fa-skull' },
        'info': { bg: 'bg-blue-100', color: 'text-blue-600', icon: 'fa-info' },
        'error': { bg: 'bg-red-100', color: 'text-red-600', icon: 'fa-exclamation-triangle' },
        'success': { bg: 'bg-green-100', color: 'text-green-600', icon: 'fa-check' }
    };

    const style = iconStyles[options.type] || iconStyles['info'];
    icon.className = `w-12 h-12 rounded-full flex items-center justify-center ${style.bg}`;
    icon.innerHTML = `<i class="fas ${style.icon} text-xl ${style.color}"></i>`;

    // Set confirm button style
    const btnStyles = {
        'start': 'bg-green-600 hover:bg-green-700 text-white',
        'stop': 'bg-red-600 hover:bg-red-700 text-white',
        'restart': 'bg-yellow-600 hover:bg-yellow-700 text-white',
        'kill': 'bg-red-600 hover:bg-red-700 text-white',
        'info': 'bg-indigo-600 hover:bg-indigo-700 text-white',
        'error': 'bg-red-600 hover:bg-red-700 text-white',
        'success': 'bg-green-600 hover:bg-green-700 text-white'
    };
    confirmBtn.className = `px-5 py-2.5 font-medium rounded-xl transition-colors ${btnStyles[options.type] || btnStyles['info']}`;
    confirmBtn.textContent = options.confirmText || 'Bestätigen';

    modalCallback = options.onConfirm;

    // Show modal with animation
    modal.classList.remove('hidden');
    requestAnimationFrame(() => {
        content.classList.remove('scale-95', 'opacity-0');
        content.classList.add('scale-100', 'opacity-100');
    });
}

function closeModal() {
    const modal = document.getElementById('customModal');
    const content = document.getElementById('modalContent');

    content.classList.remove('scale-100', 'opacity-100');
    content.classList.add('scale-95', 'opacity-0');

    setTimeout(() => {
        modal.classList.add('hidden');
        modalCallback = null;
    }, 200);
}

function confirmModal() {
    if (modalCallback) {
        modalCallback();
    }
    closeModal();
}

document.getElementById('modalConfirmBtn').addEventListener('click', confirmModal);

// Server Action with Custom Modal
async function serverAction(identifier, action) {
    const actionLabels = {
        'start': { label: 'starten', title: 'Server starten', confirmText: 'Starten' },
        'stop': { label: 'stoppen', title: 'Server stoppen', confirmText: 'Stoppen' },
        'restart': { label: 'neustarten', title: 'Server neustarten', confirmText: 'Neustarten' },
        'kill': { label: 'beenden', title: 'Server beenden', confirmText: 'Beenden' }
    };

    const actionInfo = actionLabels[action];

    showModal({
        type: action,
        title: actionInfo.title,
        message: `Möchtest du den Server wirklich ${actionInfo.label}?`,
        confirmText: actionInfo.confirmText,
        onConfirm: async () => {
            await executeServerAction(identifier, action);
        }
    });
}

async function executeServerAction(identifier, action) {
    // Show loading state
    const serverCard = document.querySelector(`[data-server-identifier="${identifier}"]`);
    if (serverCard) {
        const statusBadge = serverCard.querySelector('.server-status');
        if (statusBadge) {
            statusBadge.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Wird ausgeführt...';
            statusBadge.className = 'server-status inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-blue-100 text-blue-800';
        }
    }

    try {
        const response = await fetch('/api/discord-bot-action.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ identifier, action })
        });

        const data = await response.json();

        if (data.success) {
            showModal({
                type: 'success',
                title: 'Erfolgreich',
                message: 'Die Aktion wurde erfolgreich ausgeführt.',
                confirmText: 'OK',
                onConfirm: () => location.reload()
            });
        } else {
            showModal({
                type: 'error',
                title: 'Fehler',
                message: data.error || 'Ein unbekannter Fehler ist aufgetreten.',
                confirmText: 'OK'
            });
        }
    } catch (error) {
        console.error(error);
        showModal({
            type: 'error',
            title: 'Verbindungsfehler',
            message: 'Fehler bei der Verbindung zum Server.',
            confirmText: 'OK'
        });
    }
}

// Live Resource Updates
const REFRESH_INTERVAL = 10000; // 10 seconds for responsive live updates

async function updateServerResources() {
    const serverCards = document.querySelectorAll('[data-server-identifier]');

    for (const card of serverCards) {
        const identifier = card.dataset.serverIdentifier;
        if (!identifier) continue;

        try {
            const response = await fetch(`/api/discord-bot-resources.php?identifier=${encodeURIComponent(identifier)}`, {
                credentials: 'same-origin'
            });
            const data = await response.json();

            if (data.success && data.resources) {
                updateResourceUI(card, data);
            }
        } catch (error) {
            console.error(`Error fetching resources for ${identifier}:`, error);
        }
    }
}

function updateResourceUI(card, data) {
    const resources = data.resources;
    const ramLimit = parseInt(card.dataset.ramLimit) || 512;
    const diskLimit = parseInt(card.dataset.diskLimit) || 2048;

    // Update status
    const statusBadge = card.querySelector('.server-status');
    if (statusBadge && data.status) {
        const statusColors = {
            'running': 'bg-green-100 text-green-800',
            'starting': 'bg-yellow-100 text-yellow-800',
            'stopping': 'bg-orange-100 text-orange-800',
            'offline': 'bg-gray-100 text-gray-800',
            'suspended': 'bg-red-100 text-red-800',
            'error': 'bg-red-100 text-red-800',
            'unknown': 'bg-gray-100 text-gray-800'
        };
        const statusLabels = {
            'running': 'Online',
            'starting': 'Startet...',
            'stopping': 'Stoppt...',
            'offline': 'Offline',
            'suspended': 'Pausiert',
            'error': 'Fehler',
            'unknown': 'Unbekannt'
        };

        const status = data.status;
        const oldStatus = statusBadge.dataset.status;

        if (status !== oldStatus) {
            statusBadge.dataset.status = status;
            statusBadge.className = `server-status inline-flex items-center px-3 py-1 rounded-full text-sm font-medium ${statusColors[status] || statusColors['unknown']}`;

            let statusHTML = '';
            if (status === 'running') {
                statusHTML = '<span class="w-2 h-2 bg-green-500 rounded-full mr-2 animate-pulse"></span>';
            }
            statusHTML += `<span class="status-text">${statusLabels[status] || 'Unbekannt'}</span>`;
            statusBadge.innerHTML = statusHTML;

            // Update action buttons based on new status
            updateActionButtons(card, status);
        }
    }

    // Update CPU
    const cpuUsage = Math.min(100, Math.round(resources.cpu_absolute || 0));
    const cpuBar = card.querySelector('.cpu-bar');
    const cpuText = card.querySelector('.cpu-text');
    if (cpuBar) cpuBar.style.width = cpuUsage + '%';
    if (cpuText) cpuText.textContent = cpuUsage + '%';

    // Update RAM
    const ramUsed = Math.round((resources.memory_bytes || 0) / (1024 * 1024));
    const ramPercent = Math.min(100, Math.round((ramUsed / ramLimit) * 100));
    const ramBar = card.querySelector('.ram-bar');
    const ramText = card.querySelector('.ram-text');
    if (ramBar) ramBar.style.width = ramPercent + '%';
    if (ramText) ramText.textContent = `${ramUsed}/${ramLimit} MB`;

    // Update Disk
    const diskUsed = Math.round((resources.disk_bytes || 0) / (1024 * 1024));
    const diskPercent = Math.min(100, Math.round((diskUsed / diskLimit) * 100));
    const diskBar = card.querySelector('.disk-bar');
    const diskText = card.querySelector('.disk-text');
    if (diskBar) diskBar.style.width = diskPercent + '%';
    if (diskText) diskText.textContent = diskPercent + '%';
}

function updateActionButtons(card, status) {
    const actionsDiv = card.querySelector('.server-actions');
    if (!actionsDiv) return;

    const identifier = card.dataset.serverIdentifier;
    const btnRestart = actionsDiv.querySelector('.btn-restart');
    const btnStop = actionsDiv.querySelector('.btn-stop');
    const btnStart = actionsDiv.querySelector('.btn-start');

    if (status === 'running') {
        // Show restart and stop, hide start
        if (btnStart) btnStart.classList.add('hidden');
        if (btnRestart) btnRestart.classList.remove('hidden');
        if (btnStop) btnStop.classList.remove('hidden');

        // Create buttons if they don't exist
        if (!btnRestart && !btnStop) {
            const restartBtn = document.createElement('button');
            restartBtn.className = 'btn-restart inline-flex items-center px-4 py-2 bg-yellow-100 text-yellow-800 rounded-lg hover:bg-yellow-200 transition-colors';
            restartBtn.innerHTML = '<i class="fas fa-redo mr-2"></i> Restart';
            restartBtn.onclick = () => serverAction(identifier, 'restart');

            const stopBtn = document.createElement('button');
            stopBtn.className = 'btn-stop inline-flex items-center px-4 py-2 bg-red-100 text-red-800 rounded-lg hover:bg-red-200 transition-colors';
            stopBtn.innerHTML = '<i class="fas fa-stop mr-2"></i> Stop';
            stopBtn.onclick = () => serverAction(identifier, 'stop');

            actionsDiv.insertBefore(stopBtn, actionsDiv.firstChild);
            actionsDiv.insertBefore(restartBtn, actionsDiv.firstChild);
        }
    } else {
        // Show start, hide restart and stop
        if (btnRestart) btnRestart.classList.add('hidden');
        if (btnStop) btnStop.classList.add('hidden');
        if (btnStart) btnStart.classList.remove('hidden');

        // Create start button if it doesn't exist
        if (!btnStart) {
            const startBtn = document.createElement('button');
            startBtn.className = 'btn-start inline-flex items-center px-4 py-2 bg-green-100 text-green-800 rounded-lg hover:bg-green-200 transition-colors';
            startBtn.innerHTML = '<i class="fas fa-play mr-2"></i> Start';
            startBtn.onclick = () => serverAction(identifier, 'start');
            actionsDiv.insertBefore(startBtn, actionsDiv.firstChild);
        }
    }
}

// Start live updates
document.addEventListener('DOMContentLoaded', () => {
    // Initial update after page load
    setTimeout(updateServerResources, 1000);

    // Start periodic updates
    setInterval(updateServerResources, REFRESH_INTERVAL);
});

// Close modal on Escape key
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        closeModal();
    }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';
?>
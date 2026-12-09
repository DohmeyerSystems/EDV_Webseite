<?php
/**
 * Discord Bot Subscription Management
 * View and manage subscription details, payments, etc.
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$db = getDB();
$userId = $_SESSION['user_id'];
$serverId = (int)($_GET['id'] ?? 0);

if (!$serverId) {
    header('Location: /dashboard/discord-bots');
    exit;
}

// Get server with subscription details
$server = $db->query("
    SELECT
        dbs.*,
        dbp.name as plan_name,
        dbp.ram_mb,
        dbp.cpu_percent,
        dbp.disk_mb,
        dbp.monthly_price,
        dbsub.id as subscription_id,
        dbsub.status as subscription_status,
        dbsub.current_period_start as start_date,
        dbsub.next_billing_date,
        dbsub.cancelled_at,
        dbsub.stripe_subscription_id
    FROM discord_bot_servers dbs
    JOIN discord_bot_plans dbp ON dbs.plan_id = dbp.id
    LEFT JOIN discord_bot_subscriptions dbsub ON dbs.subscription_id = dbsub.id
    WHERE dbs.id = ? AND dbs.user_id = ?
", [$serverId, $userId])->fetch(PDO::FETCH_ASSOC);

if (!$server) {
    header('Location: /dashboard/discord-bots');
    exit;
}

// Get payment history
$payments = $db->query("
    SELECT * FROM discord_bot_payments
    WHERE subscription_id = ?
    ORDER BY created_at DESC
    LIMIT 10
", [$server['subscription_id']])->fetchAll(PDO::FETCH_ASSOC);

// Get all available plans for upgrade/downgrade
$allPlans = $db->query("
    SELECT * FROM discord_bot_plans
    WHERE is_active = 1
    ORDER BY monthly_price ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Get Pterodactyl credentials
$pterodactylCredentials = null;
if ($server['pterodactyl_user_id']) {
    $pterodactylCredentials = $db->query("
        SELECT * FROM pterodactyl_users WHERE pterodactyl_user_id = ?
    ", [$server['pterodactyl_user_id']])->fetch(PDO::FETCH_ASSOC);
}

// Calculate days until next billing
$daysUntilBilling = null;
$isServerLocked = false;
if ($server['next_billing_date']) {
    $nextBilling = new DateTime($server['next_billing_date']);
    $now = new DateTime();
    $daysUntilBilling = $now->diff($nextBilling)->days;
    if ($nextBilling < $now) {
        $daysUntilBilling = -$daysUntilBilling;
        // Lock server if payment is more than 1 day overdue
        if ($daysUntilBilling <= -1) {
            $isServerLocked = true;
        }
    }
}

$pageTitle = $server['name'] . ' - Subscription - Dashboard';

ob_start();
?>

<div class="min-h-screen bg-gray-50 py-8">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <!-- Back Button -->
        <a href="/dashboard/discord-bots" class="inline-flex items-center text-gray-600 hover:text-gray-900 mb-6">
            <i class="fas fa-arrow-left mr-2"></i> Zurück zur Übersicht
        </a>

        <!-- Bot Header -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-6 mb-6">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-4">
                    <div class="w-16 h-16 bg-indigo-100 rounded-xl flex items-center justify-center">
                        <i class="fas fa-robot text-2xl text-indigo-600"></i>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold text-gray-900"><?= htmlspecialchars($server['name']) ?></h1>
                        <p class="text-gray-500"><?= htmlspecialchars($server['plan_name']) ?> Plan</p>
                    </div>
                </div>
                <?php if ($server['pterodactyl_server_identifier']): ?>
                    <?php if ($isServerLocked): ?>
                    <span class="inline-flex items-center px-4 py-2 bg-gray-400 text-white rounded-lg cursor-not-allowed" title="Zugang gesperrt wegen ausstehender Zahlung">
                        <i class="fas fa-lock mr-2"></i> Server gesperrt
                    </span>
                    <?php else: ?>
                    <a href="<?= rtrim(PTERODACTYL_PANEL_URL, '/') ?>/server/<?= $server['pterodactyl_server_identifier'] ?>"
                       target="_blank"
                       class="inline-flex items-center px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-colors">
                        <i class="fas fa-external-link-alt mr-2"></i> Server verwalten
                    </a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($isServerLocked): ?>
        <!-- Payment Overdue Warning -->
        <div class="bg-red-50 border border-red-200 rounded-2xl p-6 mb-6">
            <div class="flex items-start gap-4">
                <div class="w-12 h-12 bg-red-100 rounded-xl flex items-center justify-center flex-shrink-0">
                    <i class="fas fa-exclamation-triangle text-xl text-red-600"></i>
                </div>
                <div class="flex-1">
                    <h3 class="text-lg font-semibold text-red-800">Zugang gesperrt</h3>
                    <p class="text-red-700 mt-1">
                        Die Zahlung ist seit <?= abs($daysUntilBilling) ?> <?= abs($daysUntilBilling) === 1 ? 'Tag' : 'Tagen' ?> überfällig.
                        Der Zugriff auf die Serververwaltung wurde gesperrt.
                    </p>
                    <div class="mt-4">
                        <button onclick="renewSubscription()"
                                class="inline-flex items-center px-6 py-3 bg-green-600 text-white font-semibold rounded-xl hover:bg-green-700 transition-colors">
                            <i class="fas fa-credit-card mr-2"></i>
                            Jetzt bezahlen (<?= number_format($server['monthly_price'], 2, ',', '.') ?> €)
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Subscription Status -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-6">
                <h2 class="text-lg font-semibold text-gray-900 mb-4">
                    <i class="fas fa-credit-card text-indigo-500 mr-2"></i> Subscription
                </h2>

                <div class="space-y-4">
                    <div class="flex justify-between items-center py-3 border-b border-gray-100">
                        <span class="text-gray-600">Status</span>
                        <?php
                        $statusColors = [
                            'active' => 'bg-green-100 text-green-800',
                            'pending' => 'bg-yellow-100 text-yellow-800',
                            'cancelled' => 'bg-red-100 text-red-800',
                            'expired' => 'bg-gray-100 text-gray-800'
                        ];
                        $statusLabels = [
                            'active' => 'Aktiv',
                            'pending' => 'Ausstehend',
                            'cancelled' => 'Gekündigt',
                            'expired' => 'Abgelaufen'
                        ];
                        $status = $server['subscription_status'] ?? 'pending';
                        ?>
                        <span class="px-3 py-1 rounded-full text-sm font-medium <?= $statusColors[$status] ?? 'bg-gray-100 text-gray-800' ?>">
                            <?= $statusLabels[$status] ?? ucfirst($status) ?>
                        </span>
                    </div>

                    <div class="flex justify-between items-center py-3 border-b border-gray-100">
                        <span class="text-gray-600">Monatlicher Preis</span>
                        <span class="font-semibold text-gray-900"><?= number_format($server['monthly_price'], 2, ',', '.') ?> €</span>
                    </div>

                    <?php if ($server['start_date']): ?>
                    <div class="flex justify-between items-center py-3 border-b border-gray-100">
                        <span class="text-gray-600">Gestartet am</span>
                        <span class="text-gray-900"><?= date('d.m.Y', strtotime($server['start_date'])) ?></span>
                    </div>
                    <?php endif; ?>

                    <?php if ($server['next_billing_date']): ?>
                    <div class="flex justify-between items-center py-3 border-b border-gray-100">
                        <span class="text-gray-600">Nächste Zahlung</span>
                        <div class="text-right">
                            <span class="text-gray-900"><?= date('d.m.Y', strtotime($server['next_billing_date'])) ?></span>
                            <?php if ($daysUntilBilling !== null): ?>
                            <span class="block text-sm <?= $daysUntilBilling < 0 ? 'text-red-500' : ($daysUntilBilling <= 3 ? 'text-yellow-600' : 'text-gray-500') ?>">
                                <?php if ($daysUntilBilling < 0): ?>
                                    <?= abs($daysUntilBilling) ?> Tage überfällig
                                <?php elseif ($daysUntilBilling === 0): ?>
                                    Heute fällig
                                <?php else: ?>
                                    in <?= $daysUntilBilling ?> Tagen
                                <?php endif; ?>
                            </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($server['cancelled_at']): ?>
                    <div class="flex justify-between items-center py-3 border-b border-gray-100">
                        <span class="text-gray-600">Gekündigt am</span>
                        <span class="text-red-600"><?= date('d.m.Y', strtotime($server['cancelled_at'])) ?></span>
                    </div>
                    <?php endif; ?>
                </div>

                <?php if ($status === 'active' && !$server['cancelled_at']): ?>
                <div class="mt-6 pt-4 border-t border-gray-200">
                    <button onclick="confirmCancel()" class="w-full px-4 py-2 bg-red-50 text-red-600 rounded-lg hover:bg-red-100 transition-colors">
                        <i class="fas fa-times-circle mr-2"></i> Subscription kündigen
                    </button>
                </div>
                <?php endif; ?>
            </div>

            <!-- Pterodactyl Panel Access -->
            <?php if ($pterodactylCredentials && $server['pterodactyl_server_identifier']): ?>
            <div class="bg-gradient-to-br from-indigo-50 to-blue-50 rounded-2xl shadow-sm border-2 border-indigo-200 p-6">
                <h2 class="text-lg font-semibold text-gray-900 mb-4 flex items-center">
                    <i class="fas fa-key text-indigo-500 mr-2"></i> Panel-Zugangsdaten
                </h2>

                <div class="space-y-4">
                    <div class="bg-white rounded-xl p-4 border border-indigo-100">
                        <label class="text-sm text-gray-600 mb-1 block">Panel-URL</label>
                        <div class="flex items-center gap-2">
                            <input type="text"
                                   value="<?= htmlspecialchars(rtrim(PTERODACTYL_PANEL_URL, '/')) ?>"
                                   readonly
                                   class="flex-1 px-3 py-2 bg-gray-50 border border-gray-200 rounded-lg font-mono text-sm"
                                   id="panelUrl">
                            <button onclick="copyToClipboard('panelUrl', this)"
                                    class="px-4 py-2 bg-indigo-100 text-indigo-700 rounded-lg hover:bg-indigo-200 transition-colors">
                                <i class="fas fa-copy"></i>
                            </button>
                            <a href="<?= htmlspecialchars(rtrim(PTERODACTYL_PANEL_URL, '/')) ?>"
                               target="_blank"
                               class="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-colors">
                                <i class="fas fa-external-link-alt"></i>
                            </a>
                        </div>
                    </div>

                    <div class="bg-white rounded-xl p-4 border border-indigo-100">
                        <label class="text-sm text-gray-600 mb-1 block">Benutzername</label>
                        <div class="flex items-center gap-2">
                            <input type="text"
                                   value="<?= htmlspecialchars($pterodactylCredentials['pterodactyl_username']) ?>"
                                   readonly
                                   class="flex-1 px-3 py-2 bg-gray-50 border border-gray-200 rounded-lg font-mono text-sm"
                                   id="username">
                            <button onclick="copyToClipboard('username', this)"
                                    class="px-4 py-2 bg-indigo-100 text-indigo-700 rounded-lg hover:bg-indigo-200 transition-colors">
                                <i class="fas fa-copy"></i>
                            </button>
                        </div>
                    </div>

                    <?php if (!empty($pterodactylCredentials['pterodactyl_password']) && ($pterodactylCredentials['password_visible'] ?? true)): ?>
                    <div class="bg-white rounded-xl p-4 border border-indigo-100">
                        <label class="text-sm text-gray-600 mb-1 block">Passwort</label>
                        <div class="flex items-center gap-2">
                            <input type="password"
                                   value="<?= htmlspecialchars($pterodactylCredentials['pterodactyl_password']) ?>"
                                   readonly
                                   class="flex-1 px-3 py-2 bg-gray-50 border border-gray-200 rounded-lg font-mono text-sm"
                                   id="password">
                            <button onclick="togglePasswordVisibility()"
                                    class="px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition-colors"
                                    id="togglePasswordBtn">
                                <i class="fas fa-eye" id="togglePasswordIcon"></i>
                            </button>
                            <button onclick="copyToClipboard('password', this)"
                                    class="px-4 py-2 bg-indigo-100 text-indigo-700 rounded-lg hover:bg-indigo-200 transition-colors">
                                <i class="fas fa-copy"></i>
                            </button>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="bg-blue-50 border border-blue-200 rounded-xl p-4">
                        <div class="flex items-start gap-3">
                            <i class="fas fa-info-circle text-blue-600 mt-1"></i>
                            <div class="text-sm text-blue-800">
                                <p class="font-semibold mb-1">Wichtiger Hinweis:</p>
                                <p>Mit diesen Zugangsdaten greifen Sie direkt auf Ihr Pterodactyl-Panel zu. Dort starten und stoppen Sie Ihren Bot, verwalten Dateien und sehen die Konsole.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Server Resources -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-6">
                <h2 class="text-lg font-semibold text-gray-900 mb-4">
                    <i class="fas fa-server text-indigo-500 mr-2"></i> Server-Ressourcen
                </h2>

                <div class="space-y-4">
                    <div class="flex justify-between items-center py-3 border-b border-gray-100">
                        <span class="text-gray-600"><i class="fas fa-microchip mr-2"></i> CPU</span>
                        <span class="font-semibold text-gray-900"><?= $server['cpu_percent'] ?>%</span>
                    </div>

                    <div class="flex justify-between items-center py-3 border-b border-gray-100">
                        <span class="text-gray-600"><i class="fas fa-memory mr-2"></i> RAM</span>
                        <span class="font-semibold text-gray-900"><?= $server['ram_mb'] ?> MB</span>
                    </div>

                    <div class="flex justify-between items-center py-3 border-b border-gray-100">
                        <span class="text-gray-600"><i class="fas fa-hdd mr-2"></i> Speicher</span>
                        <span class="font-semibold text-gray-900"><?= $server['disk_mb'] ?> MB</span>
                    </div>

                    <div class="flex justify-between items-center py-3">
                        <span class="text-gray-600"><i class="fas fa-fingerprint mr-2"></i> Server-ID</span>
                        <span class="font-mono text-sm text-gray-500"><?= htmlspecialchars($server['pterodactyl_server_identifier'] ?? 'N/A') ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Plan Upgrade/Downgrade -->
        <?php if ($status === 'active' && !$server['cancelled_at']): ?>
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-6 mt-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">
                <i class="fas fa-exchange-alt text-indigo-500 mr-2"></i> Plan wechseln
            </h2>

            <p class="text-gray-600 text-sm mb-6">
                Sie können jederzeit auf einen größeren Plan wechseln. Die Differenz wird anteilig berechnet.
                Downgrades sind zum nächsten Abrechnungszeitraum möglich.
            </p>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <?php foreach ($allPlans as $plan): ?>
                <?php
                    $isCurrentPlan = $plan['id'] == $server['plan_id'];
                    $isUpgrade = $plan['monthly_price'] > $server['monthly_price'];
                    $isDowngrade = $plan['monthly_price'] < $server['monthly_price'];

                    // Calculate prorated amount for upgrades
                    $proratedAmount = 0;
                    if ($isUpgrade && $server['next_billing_date']) {
                        $now = new DateTime();
                        $nextBilling = new DateTime($server['next_billing_date']);
                        $totalDays = (new DateTime($server['start_date']))->diff($nextBilling)->days;
                        $remainingDays = $now->diff($nextBilling)->days;

                        if ($totalDays > 0) {
                            $usedAmount = ($server['monthly_price'] / $totalDays) * ($totalDays - $remainingDays);
                            $newAmount = ($plan['monthly_price'] / $totalDays) * $remainingDays;
                            $proratedAmount = max(0, $newAmount - ($server['monthly_price'] - $usedAmount));
                        }
                    }
                ?>
                <div class="border-2 <?= $isCurrentPlan ? 'border-indigo-500 bg-indigo-50' : 'border-gray-200 hover:border-indigo-300' ?> rounded-xl p-4 transition">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="font-bold text-gray-900"><?= htmlspecialchars($plan['name']) ?></h3>
                        <?php if ($isCurrentPlan): ?>
                        <span class="px-2 py-1 bg-indigo-600 text-white text-xs font-semibold rounded-full">Aktuell</span>
                        <?php elseif ($isUpgrade): ?>
                        <span class="px-2 py-1 bg-green-100 text-green-700 text-xs font-semibold rounded-full">
                            <i class="fas fa-arrow-up mr-1"></i> Upgrade
                        </span>
                        <?php else: ?>
                        <span class="px-2 py-1 bg-orange-100 text-orange-700 text-xs font-semibold rounded-full">
                            <i class="fas fa-arrow-down mr-1"></i> Downgrade
                        </span>
                        <?php endif; ?>
                    </div>

                    <div class="text-2xl font-bold text-gray-900 mb-4">
                        <?= number_format($plan['monthly_price'], 2, ',', '.') ?> €
                        <span class="text-sm font-normal text-gray-500">/Monat</span>
                    </div>

                    <div class="space-y-2 text-sm text-gray-600 mb-4">
                        <div class="flex items-center">
                            <i class="fas fa-memory w-5 text-indigo-500"></i>
                            <span class="ml-2"><?= $plan['ram_mb'] ?> MB RAM</span>
                        </div>
                        <div class="flex items-center">
                            <i class="fas fa-microchip w-5 text-indigo-500"></i>
                            <span class="ml-2"><?= $plan['cpu_percent'] ?>% CPU</span>
                        </div>
                        <div class="flex items-center">
                            <i class="fas fa-hdd w-5 text-indigo-500"></i>
                            <span class="ml-2"><?= $plan['disk_mb'] ?> MB Speicher</span>
                        </div>
                    </div>

                    <?php if (!$isCurrentPlan): ?>
                        <?php if ($isUpgrade): ?>
                        <button onclick="upgradePlan(<?= $plan['id'] ?>, '<?= htmlspecialchars($plan['name']) ?>', <?= $plan['monthly_price'] ?>, <?= number_format($proratedAmount, 2, '.', '') ?>)"
                                class="w-full px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 transition-colors font-medium">
                            <i class="fas fa-arrow-up mr-2"></i>
                            Jetzt upgraden
                            <?php if ($proratedAmount > 0): ?>
                                <span class="block text-xs mt-1 opacity-90">
                                    (Heute: <?= number_format($proratedAmount, 2, ',', '.') ?> €)
                                </span>
                            <?php endif; ?>
                        </button>
                        <?php else: ?>
                        <button onclick="downgradePlan(<?= $plan['id'] ?>, '<?= htmlspecialchars($plan['name']) ?>', <?= $plan['monthly_price'] ?>)"
                                class="w-full px-4 py-2 bg-orange-600 text-white rounded-lg hover:bg-orange-700 transition-colors font-medium">
                            <i class="fas fa-arrow-down mr-2"></i>
                            Zum <?= $server['next_billing_date'] ? date('d.m.Y', strtotime($server['next_billing_date'])) : 'nächsten Zeitraum' ?> downgraden
                        </button>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Payment History -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-6 mt-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">
                <i class="fas fa-history text-indigo-500 mr-2"></i> Zahlungsverlauf
            </h2>

            <?php if (empty($payments)): ?>
            <p class="text-gray-500 text-center py-8">Keine Zahlungen vorhanden</p>
            <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="text-left text-gray-500 text-sm border-b border-gray-200">
                            <th class="pb-3 font-medium">Datum</th>
                            <th class="pb-3 font-medium">Betrag</th>
                            <th class="pb-3 font-medium">Status</th>
                            <th class="pb-3 font-medium">Rechnung</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($payments as $payment): ?>
                        <tr>
                            <td class="py-3 text-gray-900">
                                <?= date('d.m.Y H:i', strtotime($payment['created_at'])) ?>
                            </td>
                            <td class="py-3 font-semibold text-gray-900">
                                <?= number_format($payment['amount'], 2, ',', '.') ?> €
                            </td>
                            <td class="py-3">
                                <?php
                                $paymentStatusColors = [
                                    'paid' => 'bg-green-100 text-green-800',
                                    'pending' => 'bg-yellow-100 text-yellow-800',
                                    'failed' => 'bg-red-100 text-red-800',
                                    'refunded' => 'bg-gray-100 text-gray-800'
                                ];
                                $paymentStatusLabels = [
                                    'paid' => 'Bezahlt',
                                    'pending' => 'Ausstehend',
                                    'failed' => 'Fehlgeschlagen',
                                    'refunded' => 'Erstattet'
                                ];
                                ?>
                                <span class="px-2 py-1 rounded-full text-xs font-medium <?= $paymentStatusColors[$payment['status']] ?? 'bg-gray-100 text-gray-800' ?>">
                                    <?= $paymentStatusLabels[$payment['status']] ?? ucfirst($payment['status']) ?>
                                </span>
                            </td>
                            <td class="py-3">
                                <?php if (!empty($payment['receipt_link'])): ?>
                                <a href="<?= htmlspecialchars($payment['receipt_link']) ?>"
                                   target="_blank"
                                   class="inline-flex items-center px-3 py-1 bg-indigo-100 text-indigo-700 rounded-lg text-sm hover:bg-indigo-200 transition-colors">
                                    <i class="fas fa-file-invoice mr-1"></i> PDF
                                </a>
                                <?php else: ?>
                                <span class="text-gray-400 text-sm">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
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
            <div class="px-6 pb-6 flex gap-3 justify-end" id="modalButtons">
                <button onclick="closeModal()" id="modalCancelBtn" class="px-5 py-2.5 bg-gray-100 text-gray-700 font-medium rounded-xl hover:bg-gray-200 transition-colors">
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
let modalCallback = null;
let modalAutoClose = true;

function showModal(options) {
    const modal = document.getElementById('customModal');
    const content = document.getElementById('modalContent');
    const icon = document.getElementById('modalIcon');
    const title = document.getElementById('modalTitle');
    const message = document.getElementById('modalMessage');
    const confirmBtn = document.getElementById('modalConfirmBtn');
    const cancelBtn = document.getElementById('modalCancelBtn');

    title.textContent = options.title || 'Bestätigung';
    message.textContent = options.message || '';

    const iconStyles = {
        'warning': { bg: 'bg-yellow-100', color: 'text-yellow-600', icon: 'fa-exclamation-triangle' },
        'danger': { bg: 'bg-red-100', color: 'text-red-600', icon: 'fa-times-circle' },
        'success': { bg: 'bg-green-100', color: 'text-green-600', icon: 'fa-check-circle' },
        'info': { bg: 'bg-blue-100', color: 'text-blue-600', icon: 'fa-info-circle' }
    };

    const style = iconStyles[options.type] || iconStyles['info'];
    icon.className = `w-12 h-12 rounded-full flex items-center justify-center ${style.bg}`;
    icon.innerHTML = `<i class="fas ${style.icon} text-xl ${style.color}"></i>`;

    const btnStyles = {
        'warning': 'bg-yellow-600 hover:bg-yellow-700 text-white',
        'danger': 'bg-red-600 hover:bg-red-700 text-white',
        'success': 'bg-green-600 hover:bg-green-700 text-white',
        'info': 'bg-indigo-600 hover:bg-indigo-700 text-white'
    };
    confirmBtn.className = `px-5 py-2.5 font-medium rounded-xl transition-colors ${btnStyles[options.type] || btnStyles['info']}`;
    confirmBtn.textContent = options.confirmText || 'Bestätigen';

    cancelBtn.style.display = options.showCancel === false ? 'none' : 'block';

    modalCallback = options.onConfirm;
    modalAutoClose = options.autoClose !== false; // Default to true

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
        modalAutoClose = true;
    }, 200);
}

document.getElementById('modalConfirmBtn').addEventListener('click', () => {
    if (modalCallback) {
        modalCallback();
    }
    if (modalAutoClose) {
        closeModal();
    }
});

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeModal();
});

function confirmCancel() {
    showModal({
        type: 'danger',
        title: 'Subscription kündigen',
        message: 'Möchten Sie wirklich kündigen? Der Server bleibt bis zum Ende des Abrechnungszeitraums aktiv.',
        confirmText: 'Ja, kündigen',
        autoClose: false,
        onConfirm: cancelSubscription
    });
}

async function cancelSubscription() {
    // Close the confirmation modal first
    closeModal();

    const btn = document.querySelector('button[onclick="confirmCancel()"]');
    const originalText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Wird gekündigt...';

    try {
        const response = await fetch('/api/discord-bot-subscription.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'cancel',
                server_id: <?= $serverId ?>
            })
        });

        const data = await response.json();

        // Wait for previous modal to fully close
        await new Promise(resolve => setTimeout(resolve, 250));

        if (data.success) {
            showModal({
                type: 'success',
                title: 'Erfolgreich gekündigt',
                message: data.message,
                confirmText: 'OK',
                showCancel: false,
                onConfirm: () => location.reload()
            });
        } else {
            showModal({
                type: 'danger',
                title: 'Fehler',
                message: data.error || 'Ein unbekannter Fehler ist aufgetreten.',
                confirmText: 'OK',
                showCancel: false
            });
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
    } catch (error) {
        // Wait for previous modal to fully close
        await new Promise(resolve => setTimeout(resolve, 250));

        showModal({
            type: 'danger',
            title: 'Verbindungsfehler',
            message: 'Ein Fehler ist aufgetreten. Bitte versuche es später erneut.',
            confirmText: 'OK',
            showCancel: false
        });
        btn.disabled = false;
        btn.innerHTML = originalText;
    }
}

async function renewSubscription() {
    showModal({
        type: 'info',
        title: 'Subscription verlängern',
        message: 'Möchten Sie das Abo verlängern und die offene Zahlung jetzt begleichen?',
        confirmText: 'Ja, jetzt bezahlen',
        autoClose: false,
        onConfirm: processRenewal
    });
}

async function processRenewal() {
    closeModal();

    const btn = document.querySelector('button[onclick="renewSubscription()"]');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Wird verarbeitet...';
    }

    try {
        const response = await fetch('/api/discord-bot-subscription.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'renew',
                server_id: <?= $serverId ?>
            })
        });

        const data = await response.json();

        if (data.success && data.checkout_url) {
            // Weiter zu Stripe Checkout
            window.location.href = data.checkout_url;
        } else if (data.success) {
            // Kündigung bei Stripe zurückgenommen, das Abo läuft weiter
            await new Promise(resolve => setTimeout(resolve, 250));
            showModal({
                type: 'success',
                title: 'Abo verlängert',
                message: data.message,
                confirmText: 'OK',
                showCancel: false,
                onConfirm: () => location.reload()
            });
        } else {
            await new Promise(resolve => setTimeout(resolve, 250));
            showModal({
                type: 'danger',
                title: 'Fehler',
                message: data.error || 'Ein unbekannter Fehler ist aufgetreten.',
                confirmText: 'OK',
                showCancel: false
            });
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-credit-card mr-2"></i> Jetzt bezahlen (<?= number_format($server['monthly_price'], 2, ',', '.') ?> €)';
            }
        }
    } catch (error) {
        await new Promise(resolve => setTimeout(resolve, 250));
        showModal({
            type: 'danger',
            title: 'Verbindungsfehler',
            message: 'Ein Fehler ist aufgetreten. Bitte versuche es später erneut.',
            confirmText: 'OK',
            showCancel: false
        });
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-credit-card mr-2"></i> Jetzt bezahlen (<?= number_format($server['monthly_price'], 2, ',', '.') ?> €)';
        }
    }
}

function upgradePlan(planId, planName, planPrice, proratedAmount) {
    const message = proratedAmount > 0
        ? `Sie wechseln auf den Plan "${planName}". Heute zahlen Sie ${proratedAmount.toFixed(2).replace('.', ',')} € (anteilig), ab dem nächsten Abrechnungszeitraum ${planPrice.toFixed(2).replace('.', ',')} € im Monat.`
        : `Sie wechseln auf den Plan "${planName}". Der neue Preis beträgt ${planPrice.toFixed(2).replace('.', ',')} € im Monat.`;

    showModal({
        type: 'success',
        title: 'Plan upgraden',
        message: message,
        confirmText: 'Jetzt upgraden',
        autoClose: false,
        onConfirm: () => processUpgrade(planId, proratedAmount)
    });
}

async function processUpgrade(planId, proratedAmount) {
    closeModal();

    try {
        const response = await fetch('/api/discord-bot-subscription.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'upgrade',
                server_id: <?= $serverId ?>,
                plan_id: planId
            })
        });

        const data = await response.json();

        await new Promise(resolve => setTimeout(resolve, 250));

        if (data.success) {
            if (data.checkout_url) {
                // Redirect to payment if prorated amount needs to be paid
                window.location.href = data.checkout_url;
            } else {
                // No payment needed, just reload
                showModal({
                    type: 'success',
                    title: 'Erfolgreich',
                    message: 'Plan wurde erfolgreich upgegradet!',
                    confirmText: 'OK',
                    showCancel: false,
                    onConfirm: () => location.reload()
                });
            }
        } else {
            showModal({
                type: 'danger',
                title: 'Fehler',
                message: data.error || 'Ein unbekannter Fehler ist aufgetreten.',
                confirmText: 'OK',
                showCancel: false
            });
        }
    } catch (error) {
        await new Promise(resolve => setTimeout(resolve, 250));
        showModal({
            type: 'danger',
            title: 'Verbindungsfehler',
            message: 'Ein Fehler ist aufgetreten. Bitte versuche es später erneut.',
            confirmText: 'OK',
            showCancel: false
        });
    }
}

function downgradePlan(planId, planName, planPrice) {
    const nextBillingDate = <?= $server['next_billing_date'] ? '"' . date('d.m.Y', strtotime($server['next_billing_date'])) . '"' : 'null' ?>;
    const message = nextBillingDate
        ? `Sie wechseln auf den kleineren Plan "${planName}". Er gilt ab dem ${nextBillingDate} und kostet ${planPrice.toFixed(2).replace('.', ',')} € im Monat.`
        : `Sie wechseln auf den kleineren Plan "${planName}". Er gilt ab dem nächsten Abrechnungszeitraum und kostet ${planPrice.toFixed(2).replace('.', ',')} € im Monat.`;

    showModal({
        type: 'warning',
        title: 'Plan downgraden',
        message: message,
        confirmText: 'Downgrade bestätigen',
        autoClose: false,
        onConfirm: () => processDowngrade(planId)
    });
}

async function processDowngrade(planId) {
    closeModal();

    try {
        const response = await fetch('/api/discord-bot-subscription.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'downgrade',
                server_id: <?= $serverId ?>,
                plan_id: planId
            })
        });

        const data = await response.json();

        await new Promise(resolve => setTimeout(resolve, 250));

        if (data.success) {
            showModal({
                type: 'success',
                title: 'Erfolgreich',
                message: data.message || 'Plan-Downgrade wurde geplant!',
                confirmText: 'OK',
                showCancel: false,
                onConfirm: () => location.reload()
            });
        } else {
            showModal({
                type: 'danger',
                title: 'Fehler',
                message: data.error || 'Ein unbekannter Fehler ist aufgetreten.',
                confirmText: 'OK',
                showCancel: false
            });
        }
    } catch (error) {
        await new Promise(resolve => setTimeout(resolve, 250));
        showModal({
            type: 'danger',
            title: 'Verbindungsfehler',
            message: 'Ein Fehler ist aufgetreten. Bitte versuche es später erneut.',
            confirmText: 'OK',
            showCancel: false
        });
    }
}

// Copy to clipboard function
function copyToClipboard(inputId, button) {
    const input = document.getElementById(inputId);
    const textToCopy = input.value;

    // Try modern Clipboard API first
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(textToCopy).then(() => {
            showCopySuccess(button);
        }).catch(err => {
            // Fallback to old method
            fallbackCopy(textToCopy, button);
        });
    } else {
        // Fallback for older browsers
        fallbackCopy(textToCopy, button);
    }
}

// Fallback copy method for older browsers
function fallbackCopy(text, button) {
    // Create temporary input element
    const tempInput = document.createElement('input');
    tempInput.type = 'text';
    tempInput.value = text;
    tempInput.style.position = 'absolute';
    tempInput.style.left = '-9999px';
    document.body.appendChild(tempInput);

    // Select and copy
    tempInput.select();
    tempInput.setSelectionRange(0, 99999);

    try {
        document.execCommand('copy');
        showCopySuccess(button);
    } catch (err) {
        console.error('Failed to copy:', err);
    }

    // Remove temporary element
    document.body.removeChild(tempInput);
}

// Show copy success feedback
function showCopySuccess(button) {
    const originalHtml = button.innerHTML;
    button.innerHTML = '<i class="fas fa-check"></i>';
    button.classList.remove('bg-indigo-100', 'text-indigo-700', 'hover:bg-indigo-200', 'bg-gray-100', 'text-gray-700', 'hover:bg-gray-200');
    button.classList.add('bg-green-100', 'text-green-700');

    setTimeout(() => {
        button.innerHTML = originalHtml;
        button.classList.remove('bg-green-100', 'text-green-700');

        // Restore original classes based on original HTML content
        if (originalHtml.includes('fa-copy')) {
            button.classList.add('bg-indigo-100', 'text-indigo-700', 'hover:bg-indigo-200');
        }
    }, 2000);
}

// Toggle password visibility
function togglePasswordVisibility() {
    const passwordInput = document.getElementById('password');
    const toggleIcon = document.getElementById('togglePasswordIcon');

    if (passwordInput.type === 'password') {
        passwordInput.type = 'text';
        toggleIcon.classList.remove('fa-eye');
        toggleIcon.classList.add('fa-eye-slash');
    } else {
        passwordInput.type = 'password';
        toggleIcon.classList.remove('fa-eye-slash');
        toggleIcon.classList.add('fa-eye');
    }
}
</script>

<?php
$content = ob_get_clean();
require_once __DIR__ . '/../../templates/dashboard-layout.php';
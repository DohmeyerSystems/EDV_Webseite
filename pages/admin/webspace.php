<?php
require_once __DIR__ . '/../../includes/secret-box.php'; // Plesk-Passwörter verschlüsselt speichern
requireAuth();
requireRole('admin');

$pageTitle = 'Webspace-Verwaltung';
$db  = getDB();
$pdo = $db->getConnection();

require_once __DIR__ . '/../../includes/PleskService.php';
$plesk = new PleskService();

// Auto-migrate (same as order page)
$pdo->exec("CREATE TABLE IF NOT EXISTS webspace_subscriptions (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    user_id             VARCHAR(50) NOT NULL,
    package             VARCHAR(20)  NOT NULL,
    package_name        VARCHAR(100) NOT NULL,
    domain              VARCHAR(255) NOT NULL,
    monthly_price       DECIMAL(10,2) NOT NULL,
    status              ENUM('pending_payment','active','suspended','cancelled') DEFAULT 'pending_payment',
    plesk_client_id     VARCHAR(100) NULL,
    plesk_sub_id        VARCHAR(100) NULL,
    plesk_username      VARCHAR(100) NULL,
    plesk_password      VARCHAR(255) NULL,
    plesk_ftp_login     VARCHAR(100) NULL,
    plesk_ftp_password  VARCHAR(255) NULL,
    stripe_customer_id  VARCHAR(64) NULL,
    stripe_subscription_id VARCHAR(64) NULL,
    current_period_start DATE NULL,
    current_period_end  DATE NULL,
    legacy_link_sent_at DATETIME NULL,
    next_billing_date   DATE NULL,
    cancelled_at        DATETIME NULL,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$pdo->exec("CREATE TABLE IF NOT EXISTS webspace_payments (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    subscription_id     INT NOT NULL,
    user_id             VARCHAR(50) NOT NULL,
    stripe_invoice_id   VARCHAR(64) NULL,
    amount              DECIMAL(10,2) NOT NULL,
    status              VARCHAR(50) NOT NULL DEFAULT 'pending',
    lexware_invoice_id  VARCHAR(255) NULL,
    haben_invoice_id    VARCHAR(64) NULL,
    haben_invoice_number VARCHAR(64) NULL,
    paid_at             DATETIME NULL,
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$flash   = '';
$flashOk = false;
$pleskConfigFile = __DIR__ . '/../../config/plesk-config.json';

// ── Save Plesk settings ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_plesk_settings') {
    $pleskSettings = [
        'host'           => rtrim(trim($_POST['plesk_host'] ?? ''), '/'),
        'api_key'        => trim($_POST['plesk_api_key'] ?? ''),
        'subdomain_base' => trim($_POST['subdomain_base'] ?? 'dohmeyer-systems.de'),
    ];
    // Keep existing api_key if left blank; HostDesk-Einstellungen (hostdesk_*, server_ip) bleiben erhalten
    $existing = file_exists($pleskConfigFile) ? (json_decode(file_get_contents($pleskConfigFile), true) ?: []) : [];
    if (empty($pleskSettings['api_key'])) {
        $pleskSettings['api_key'] = $existing['api_key'] ?? '';
    }
    file_put_contents($pleskConfigFile, json_encode($pleskSettings + $existing, JSON_PRETTY_PRINT));
    // Reload constants via new values directly
    $flash   = 'Plesk-Einstellungen gespeichert.';
    $flashOk = true;
    header('Location: /admin/webspace');
    exit;
}

// Load current Plesk config for the form
$pleskFormConfig = file_exists($pleskConfigFile)
    ? json_decode(file_get_contents($pleskConfigFile), true)
    : ['host' => PLESK_HOST, 'username' => PLESK_USERNAME, 'api_key' => '', 'subdomain_base' => WEBSPACE_SUBDOMAIN_BASE];

// ── Manual provisioning ───────────────────────────────────────────────────────
// ── Manual create subscription ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'manual_create') {
    $targetUserId   = trim($_POST['target_user_id'] ?? '');
    $manualPkg      = $_POST['package'] ?? '';
    $adminDomainType = $_POST['domain_type'] ?? 'subdomain';
    if ($adminDomainType === 'subdomain') {
        $prefix       = trim(strtolower($_POST['domain_prefix'] ?? ''));
        $manualDomain = $prefix . '.' . WEBSPACE_SUBDOMAIN_BASE;
    } else {
        $manualDomain = trim(strtolower($_POST['domain_own'] ?? ''));
    }
    $provision = !empty($_POST['provision_plesk']);

    $pkgData = [
        'starter'  => ['name' => 'Starter',  'price' => 2.49, 'plesk_plan' => 'Starter'],
        'medium'   => ['name' => 'Medium',   'price' => 4.49, 'plesk_plan' => 'Medium'],
        'business' => ['name' => 'Business', 'price' => 8.49, 'plesk_plan' => 'Business'],
    ];

    $domainValid = ($adminDomainType === 'subdomain')
        ? preg_match('/^[a-z0-9][a-z0-9\-]{1,30}$/', $prefix ?? '')
        : preg_match('/^[a-z0-9][a-z0-9\-\.]{1,61}[a-z0-9]\.[a-z]{2,}$/', $manualDomain);

    if (empty($targetUserId) || !isset($pkgData[$manualPkg]) || !$domainValid) {
        $flash = 'Bitte alle Felder korrekt ausfüllen.';
    } else {
        $pkg      = $pkgData[$manualPkg];
        $targetUser = $db->fetch("SELECT * FROM users WHERE id = ?", [$targetUserId]);
        if (!$targetUser) {
            $flash = 'Benutzer nicht gefunden.';
        } else {
            try {
                $db->execute(
                    "INSERT INTO webspace_subscriptions (user_id, package, package_name, domain, monthly_price, status) VALUES (?,?,?,?,?,'active')",
                    [$targetUserId, $manualPkg, $pkg['name'], $manualDomain, $pkg['price']]
                );
                $newSubId = $db->lastInsertId();
                $flash    = 'Webspace-Abonnement für ' . htmlspecialchars($targetUser['email']) . ' erstellt (ID ' . $newSubId . ').';
                $flashOk  = true;

                if ($provision && $plesk->isConfigured()) {
                    $customerName = trim(($targetUser['first_name'] ?? '') . ' ' . ($targetUser['last_name'] ?? ''));
                    $clientResult = $plesk->getOrCreateClient([
                        'name'    => $customerName ?: $targetUser['email'],
                        'email'   => $targetUser['email'],
                        'user_id' => $targetUserId,
                    ]);
                    if ($clientResult['success']) {
                        $pleskClientId = $clientResult['client_id'];
                        $pleskUsername = $clientResult['username'];
                        $pleskPassword = $clientResult['password'];
                        if ($clientResult['existing'] && !$pleskPassword) {
                            $rr = $plesk->resetPassword($pleskClientId);
                            $pleskPassword = $rr['password'] ?? null;
                        }
                        $ftpLogin    = substr('ws_' . preg_replace('/[^a-z0-9]/', '', strtolower(explode('.', $manualDomain)[0])), 0, 20);
                        $ftpPassword = $plesk->generatePassword();
                        $subResult   = $plesk->createSubscription([
                            'client_id'    => $pleskClientId,
                            'domain'       => $manualDomain,
                            'plan_name'    => $pkg['plesk_plan'],
                            'ftp_login'    => $ftpLogin,
                            'ftp_password' => $ftpPassword,
                        ]);
                        if ($subResult['success']) {
                            $db->execute(
                                "UPDATE webspace_subscriptions SET plesk_client_id=?, plesk_sub_id=?, plesk_username=?, plesk_password=?, plesk_ftp_login=?, plesk_ftp_password=?, updated_at=NOW() WHERE id=?",
                                [$pleskClientId, $subResult['subscription_id'], $pleskUsername, secretSeal($pleskPassword), $ftpLogin, secretSeal($ftpPassword), $newSubId]
                            );
                            $flash .= ' Plesk-Account provisioniert.';
                        } else {
                            $flash .= ' Plesk-Fehler: ' . ($subResult['error'] ?? 'Unbekannt');
                        }
                    } else {
                        $flash .= ' Plesk-Client-Fehler: ' . ($clientResult['error'] ?? 'Unbekannt');
                    }
                }
            } catch (\Exception $e) {
                $flash = 'Fehler: ' . $e->getMessage();
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'provision') {
    $subId = (int)($_POST['sub_id'] ?? 0);
    $sub   = $db->fetch("SELECT ws.*, u.email, u.first_name, u.last_name FROM webspace_subscriptions ws JOIN users u ON u.id = ws.user_id WHERE ws.id = ?", [$subId]);

    if ($sub && $plesk->isConfigured()) {
        try {
            $packagePlanMap = ['starter'=>'Starter','medium'=>'Medium','business'=>'Business'];
            $pleskPlanName  = $packagePlanMap[$sub['package']] ?? $sub['package'];
            $customerName   = trim($sub['first_name'] . ' ' . $sub['last_name']);

            $clientResult = $plesk->getOrCreateClient([
                'name'    => $customerName ?: $sub['email'],
                'email'   => $sub['email'],
                'user_id' => $sub['user_id'],
            ]);
            if (!$clientResult['success']) throw new \RuntimeException($clientResult['error'] ?? 'Client error');

            $pleskClientId = $clientResult['client_id'];
            $pleskUsername = $clientResult['username'];
            $pleskPassword = $clientResult['password'];
            if ($clientResult['existing'] && !$pleskPassword) {
                $rr = $plesk->resetPassword($pleskClientId);
                $pleskPassword = $rr['password'] ?? null;
            }

            $ftpLogin    = substr('ws_' . preg_replace('/[^a-z0-9]/', '', strtolower(explode('.', $sub['domain'])[0])), 0, 20);
            $ftpPassword = $plesk->generatePassword();

            $subResult = $plesk->createSubscription([
                'client_id'    => $pleskClientId,
                'domain'       => $sub['domain'],
                'plan_name'    => $pleskPlanName,
                'ftp_login'    => $ftpLogin,
                'ftp_password' => $ftpPassword,
            ]);
            if (!$subResult['success']) throw new \RuntimeException($subResult['error'] ?? 'Subscription error');

            $db->execute(
                "UPDATE webspace_subscriptions SET status='active', plesk_client_id=?, plesk_sub_id=?, plesk_username=?, plesk_password=?, plesk_ftp_login=?, plesk_ftp_password=?, updated_at=NOW() WHERE id=?",
                [$pleskClientId, $subResult['subscription_id'], $pleskUsername, secretSeal($pleskPassword), $ftpLogin, secretSeal($ftpPassword), $subId]
            );
            $flash = 'Webspace erfolgreich provisioniert.'; $flashOk = true;
        } catch (\Exception $e) {
            $flash = 'Fehler: ' . $e->getMessage();
        }
    } else {
        $flash = $plesk->isConfigured() ? 'Subscription nicht gefunden.' : 'Plesk nicht konfiguriert.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    $subId     = (int)($_POST['sub_id'] ?? 0);
    $newStatus = $_POST['new_status'] ?? '';
    if (in_array($newStatus, ['pending_payment','active','suspended','cancelled'])) {
        $db->execute("UPDATE webspace_subscriptions SET status = ?, updated_at = NOW() WHERE id = ?", [$newStatus, $subId]);
        $flash = 'Status aktualisiert.'; $flashOk = true;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $subId = (int)($_POST['sub_id'] ?? 0);
    $sub   = $db->fetch("SELECT * FROM webspace_subscriptions WHERE id = ?", [$subId]);
    if ($sub) {
        if ($sub['plesk_sub_id'] && $plesk->isConfigured()) {
            $plesk->deleteDomain($sub['plesk_sub_id']);
        }
        $db->execute("DELETE FROM webspace_payments WHERE subscription_id = ?", [$subId]);
        $db->execute("DELETE FROM webspace_subscriptions WHERE id = ?", [$subId]);
        $flash = 'Webspace gelöscht.'; $flashOk = true;
    }
}

// Users for dropdown
$allUsers = $db->fetchAll("SELECT id, first_name, last_name, email FROM users WHERE role != 'admin' ORDER BY first_name, last_name");

// Load all subscriptions
$subscriptions = $db->fetchAll("
    SELECT ws.*, u.first_name, u.last_name, u.email
    FROM webspace_subscriptions ws
    LEFT JOIN users u ON u.id = ws.user_id
    ORDER BY ws.created_at DESC
");

$stats = [
    'total'   => count($subscriptions),
    'active'  => count(array_filter($subscriptions, fn($s) => $s['status'] === 'active')),
    'pending' => count(array_filter($subscriptions, fn($s) => $s['status'] === 'pending_payment')),
    'revenue' => array_sum(array_map(fn($s) => $s['status'] === 'active' ? (float)$s['monthly_price'] : 0, $subscriptions)),
];

$statusLabels = [
    'pending_payment' => ['Zahlung ausstehend', 'yellow'],
    'active'          => ['Aktiv',              'green'],
    'suspended'       => ['Gesperrt',           'red'],
    'cancelled'       => ['Gekündigt',          'gray'],
];

ob_start();
?>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

    <nav class="mb-6 text-sm text-gray-600">
        <a href="/admin" class="hover:text-orange-600">Admin Dashboard</a>
        <span class="mx-2">/</span>
        <span class="text-gray-900">Webspace</span>
    </nav>

    <div class="flex items-center justify-between mb-8 flex-wrap gap-4">
        <div>
            <h1 class="text-3xl font-bold text-gray-900">Webspace-Verwaltung</h1>
            <p class="text-gray-600">Alle Webspace-Abonnements und Plesk-Accounts</p>
        </div>
        <div class="flex items-center gap-3">
            <span class="text-sm <?= $plesk->isConfigured() ? 'text-green-600' : 'text-red-600' ?>">
                <i class="fas fa-circle text-xs mr-1"></i>Plesk <?= $plesk->isConfigured() ? 'konfiguriert' : 'nicht konfiguriert' ?>
            </span>
            <button onclick="document.getElementById('createModal').classList.remove('hidden')"
                    class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg text-sm transition-colors">
                <i class="fas fa-plus"></i> Manuell erstellen
            </button>
        </div>
    </div>

    <!-- Create modal -->
    <div id="createModal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
                <h2 class="text-lg font-bold text-gray-900"><i class="fas fa-plus text-blue-600 mr-2"></i>Webspace manuell erstellen</h2>
                <button onclick="document.getElementById('createModal').classList.add('hidden')"
                        class="text-gray-400 hover:text-gray-600 text-xl">&times;</button>
            </div>
            <form method="POST" class="p-6 space-y-5">
                <input type="hidden" name="action" value="manual_create">

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kunde *</label>
                    <select name="target_user_id" required
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
                        <option value="">– Benutzer wählen –</option>
                        <?php foreach ($allUsers as $u): ?>
                        <option value="<?= htmlspecialchars($u['id']) ?>">
                            <?= htmlspecialchars(trim($u['first_name'].' '.$u['last_name'])) ?>
                            (<?= htmlspecialchars($u['email']) ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Paket *</label>
                    <select name="package" required
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
                        <option value="starter">Starter – 2,49 €/Monat (10 GB)</option>
                        <option value="medium" selected>Medium – 4,49 €/Monat (20 GB)</option>
                        <option value="business">Business – 8,49 €/Monat (30 GB)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Domain-Typ *</label>
                    <div class="flex gap-3 mb-3">
                        <label class="flex-1 cursor-pointer">
                            <input type="radio" name="domain_type" value="subdomain" class="sr-only peer" checked
                                   onchange="adminToggleDomain(this.value)">
                            <div class="border-2 rounded-lg p-3 text-center transition text-sm
                                        peer-checked:border-blue-500 peer-checked:bg-blue-50
                                        hover:border-gray-300 border-gray-200">
                                <i class="fas fa-sitemap text-blue-500 mr-1"></i> Subdomain<br>
                                <span class="text-xs text-gray-500">*.<?= htmlspecialchars(WEBSPACE_SUBDOMAIN_BASE) ?></span>
                            </div>
                        </label>
                        <label class="flex-1 cursor-pointer">
                            <input type="radio" name="domain_type" value="own" class="sr-only peer"
                                   onchange="adminToggleDomain(this.value)">
                            <div class="border-2 rounded-lg p-3 text-center transition text-sm
                                        peer-checked:border-blue-500 peer-checked:bg-blue-50
                                        hover:border-gray-300 border-gray-200">
                                <i class="fas fa-globe text-blue-500 mr-1"></i> Eigene Domain<br>
                                <span class="text-xs text-gray-500">z.B. meinedomain.de</span>
                            </div>
                        </label>
                    </div>

                    <!-- Subdomain input -->
                    <div id="admin-field-subdomain">
                        <div class="flex items-center">
                            <input type="text" name="domain_prefix" id="admin_domain_prefix" required
                                   placeholder="meinshop"
                                   class="flex-1 border border-r-0 border-gray-300 rounded-l-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none">
                            <span class="inline-flex items-center px-3 py-2 border border-l-0 border-gray-300 bg-gray-50 text-gray-500 text-sm rounded-r-lg whitespace-nowrap">
                                .<?= htmlspecialchars(WEBSPACE_SUBDOMAIN_BASE) ?>
                            </span>
                        </div>
                    </div>

                    <!-- Own domain input -->
                    <div id="admin-field-own" class="hidden">
                        <input type="text" name="domain_own" id="admin_domain_own"
                               placeholder="meinedomain.de"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>

                <label class="flex items-center gap-3 cursor-pointer">
                    <input type="checkbox" name="provision_plesk" value="1" class="rounded"
                           <?= $plesk->isConfigured() ? 'checked' : 'disabled' ?>>
                    <span class="text-sm text-gray-700">
                        Direkt in Plesk provisionieren
                        <?php if (!$plesk->isConfigured()): ?>
                        <span class="text-red-500 text-xs">(Plesk nicht konfiguriert)</span>
                        <?php endif; ?>
                    </span>
                </label>

                <div class="flex justify-end gap-3 pt-2">
                    <button type="button"
                            onclick="document.getElementById('createModal').classList.add('hidden')"
                            class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg text-sm hover:bg-gray-50">
                        Abbrechen
                    </button>
                    <button type="submit"
                            class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg text-sm">
                        <i class="fas fa-check mr-1"></i>Erstellen
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($flash): ?>
    <div class="mb-6 rounded-xl p-4 <?= $flashOk ? 'bg-green-50 border border-green-200 text-green-800' : 'bg-red-50 border border-red-200 text-red-800' ?>">
        <i class="fas fa-<?= $flashOk ? 'check-circle' : 'exclamation-circle' ?> mr-2"></i><?= htmlspecialchars($flash) ?>
    </div>
    <?php endif; ?>

    <!-- Plesk Settings -->
    <div class="bg-white rounded-xl shadow-lg p-6 mb-8">
        <h2 class="text-lg font-bold text-gray-900 mb-5"><i class="fas fa-cog text-blue-600 mr-2"></i>Plesk-Einstellungen</h2>
        <form method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <input type="hidden" name="action" value="save_plesk_settings">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Plesk URL (inkl. Port)</label>
                <input type="text" name="plesk_host"
                       value="<?= htmlspecialchars($pleskFormConfig['host'] ?? '') ?>"
                       placeholder="https://plesk.example.com:8443"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">API-Key</label>
                <input type="password" name="plesk_api_key"
                       placeholder="<?= !empty($pleskFormConfig['api_key']) ? '••••••••••••' : 'API-Key eingeben' ?>"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
                <p class="text-xs text-gray-400 mt-0.5">Leer lassen um den gespeicherten Key zu behalten.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Subdomain-Basis</label>
                <input type="text" name="subdomain_base"
                       value="<?= htmlspecialchars($pleskFormConfig['subdomain_base'] ?? 'dohmeyer-systems.de') ?>"
                       placeholder="dohmeyer-systems.de"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="md:col-span-2 flex justify-end">
                <button type="submit"
                        class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-lg text-sm">
                    <i class="fas fa-save mr-1"></i>Speichern
                </button>
            </div>
        </form>
    </div>

    <!-- Stats -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
        <?php foreach ([
            ['Gesamt',   $stats['total'],              'blue',   'server'],
            ['Aktiv',    $stats['active'],             'green',  'check-circle'],
            ['Ausstehend',$stats['pending'],           'yellow', 'clock'],
            ['Monatl. Umsatz', number_format($stats['revenue'],2,',','.').' €', 'purple','euro-sign'],
        ] as [$label, $val, $color, $icon]): ?>
        <div class="bg-white rounded-xl shadow p-5 border-l-4 border-<?= $color ?>-500">
            <div class="flex items-center gap-3">
                <div class="p-2 bg-<?= $color ?>-100 rounded-lg">
                    <i class="fas fa-<?= $icon ?> text-<?= $color ?>-600"></i>
                </div>
                <div>
                    <div class="text-xs text-gray-500"><?= $label ?></div>
                    <div class="text-xl font-bold text-gray-900"><?= $val ?></div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-xl shadow-lg overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 bg-gradient-to-r from-blue-600 to-blue-700">
            <h2 class="text-lg font-bold text-white"><i class="fas fa-server mr-2"></i>Alle Abonnements (<?= count($subscriptions) ?>)</h2>
        </div>
        <?php if (empty($subscriptions)): ?>
        <div class="p-12 text-center text-gray-500">Noch keine Webspace-Bestellungen vorhanden.</div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">Kunde</th>
                        <th class="px-4 py-3 text-left">Domain</th>
                        <th class="px-4 py-3 text-left">Paket</th>
                        <th class="px-4 py-3 text-left">Plesk</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Erstellt</th>
                        <th class="px-4 py-3 text-left">Aktionen</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($subscriptions as $sub):
                        [$stLabel, $stColor] = $statusLabels[$sub['status']] ?? [$sub['status'], 'gray'];
                    ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-900"><?= htmlspecialchars(trim($sub['first_name'].' '.$sub['last_name'])) ?></div>
                            <div class="text-xs text-gray-400"><?= htmlspecialchars($sub['email'] ?? '') ?></div>
                        </td>
                        <td class="px-4 py-3 font-mono text-gray-800"><?= htmlspecialchars($sub['domain']) ?></td>
                        <td class="px-4 py-3">
                            <div class="font-medium"><?= htmlspecialchars($sub['package_name']) ?></div>
                            <div class="text-xs text-gray-400"><?= number_format($sub['monthly_price'],2,',','.') ?> €/Monat</div>
                        </td>
                        <td class="px-4 py-3 text-xs font-mono">
                            <?php if ($sub['plesk_username']): ?>
                            <div class="text-gray-700"><?= htmlspecialchars($sub['plesk_username']) ?></div>
                            <div class="text-gray-400">ID: <?= htmlspecialchars($sub['plesk_client_id'] ?? '–') ?></div>
                            <?php else: ?>
                            <span class="text-gray-400">–</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-<?= $stColor ?>-100 text-<?= $stColor ?>-700">
                                <?= $stLabel ?>
                            </span>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-500"><?= date('d.m.Y', strtotime($sub['created_at'])) ?></td>
                        <td class="px-4 py-3">
                            <div class="flex gap-2 flex-wrap">
                                <?php if ($sub['status'] === 'active' && !$sub['plesk_sub_id'] && $plesk->isConfigured()): ?>
                                <form method="POST">
                                    <input type="hidden" name="action" value="provision">
                                    <input type="hidden" name="sub_id" value="<?= $sub['id'] ?>">
                                    <button class="px-2 py-1 bg-blue-500 hover:bg-blue-600 text-white text-xs rounded-lg">
                                        <i class="fas fa-play mr-1"></i>Provisionieren
                                    </button>
                                </form>
                                <?php endif; ?>
                                <form method="POST" class="flex items-center gap-1">
                                    <input type="hidden" name="action" value="update_status">
                                    <input type="hidden" name="sub_id" value="<?= $sub['id'] ?>">
                                    <select name="new_status" class="text-xs border border-gray-300 rounded px-1 py-0.5">
                                        <?php foreach (array_keys($statusLabels) as $s): ?>
                                        <option value="<?= $s ?>" <?= $sub['status'] === $s ? 'selected' : '' ?>><?= $statusLabels[$s][0] ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button class="px-2 py-1 bg-gray-500 hover:bg-gray-600 text-white text-xs rounded-lg">OK</button>
                                </form>
                                <form method="POST" onsubmit="return confirm('Webspace #<?= $sub['id'] ?> (<?= htmlspecialchars($sub['domain']) ?>) wirklich löschen? Diese Aktion kann nicht rückgängig gemacht werden!')">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="sub_id" value="<?= $sub['id'] ?>">
                                    <button class="px-2 py-1 bg-red-500 hover:bg-red-600 text-white text-xs rounded-lg">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
function adminToggleDomain(type) {
    document.getElementById('admin-field-subdomain').classList.toggle('hidden', type !== 'subdomain');
    document.getElementById('admin-field-own').classList.toggle('hidden', type !== 'own');
    document.getElementById('admin_domain_prefix').required = (type === 'subdomain');
    document.getElementById('admin_domain_own').required    = (type === 'own');
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>
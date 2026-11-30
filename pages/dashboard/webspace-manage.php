<?php
if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$db     = getDB();
$userId = $_SESSION['user_id'];
$subId  = (int)($_GET['id'] ?? 0);

if (!$subId) {
    header('Location: /dashboard/webspaces');
    exit;
}

$sub = $db->fetch(
    "SELECT * FROM webspace_subscriptions WHERE id = ? AND user_id = ?",
    [$subId, $userId]
);

if (!$sub) {
    header('Location: /dashboard/webspaces');
    exit;
}

$flash   = '';
$flashOk = false;

require_once __DIR__ . '/../../includes/PleskService.php';
$plesk = new PleskService();

// ── Handle actions ────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'reset_password' && $sub['plesk_client_id']) {
        $result = $plesk->resetPassword($sub['plesk_client_id']);
        if ($result['success']) {
            $newPwd = $result['password'];
            $db->execute(
                "UPDATE webspace_subscriptions SET plesk_password = ?, updated_at = NOW() WHERE id = ?",
                [$newPwd, $subId]
            );
            $sub['plesk_password'] = $newPwd;
            $flash   = 'Passwort wurde erfolgreich zurückgesetzt.';
            $flashOk = true;
        } else {
            $flash = 'Fehler beim Zurücksetzen: ' . ($result['error'] ?? 'Unbekannt');
        }
    }

    if ($action === 'cancel') {
        // Stripe-Abo sofort beenden, damit keine weitere Abbuchung kommt (der Webspace wird gleich gelöscht)
        if (!empty($sub['stripe_subscription_id'])) {
            require_once __DIR__ . '/../../includes/payments.php';
            $stripeCancel = stripe()->cancelSubscription($sub['stripe_subscription_id']);
            if (!$stripeCancel['success'] && ($stripeCancel['code'] ?? '') !== 'resource_missing') {
                error_log('[Webspace] Stripe-Kündigung fehlgeschlagen: ' . $stripeCancel['error']);
                header('Location: /dashboard/webspaces/manage?id=' . urlencode((string) $subId) . '&error=stripe');
                exit;
            }
        }
        // Delete domain in Plesk if provisioned
        if ($sub['plesk_sub_id'] && $plesk->isConfigured()) {
            $plesk->deleteDomain($sub['plesk_sub_id']);
        }
        $db->execute(
            "UPDATE webspace_subscriptions SET status = 'cancelled', cancelled_at = NOW() WHERE id = ? AND user_id = ?",
            [$subId, $userId]
        );
        header('Location: /dashboard/webspaces?cancelled=1');
        exit;
    }
}

// ── Direct login (auto-submit POST to Plesk) ─────────────────────────────────
if (isset($_GET['action']) && $_GET['action'] === 'login') {
    if (!empty($sub['plesk_username']) && !empty($sub['plesk_password'])) {
        $pleskLoginUrl = rtrim(PLESK_HOST, '/') . '/login_up.php';
        ?><!DOCTYPE html>
<html>
<head><title>Weiterleitung zu Plesk...</title></head>
<body>
<form id="pf" method="POST" action="<?= htmlspecialchars($pleskLoginUrl) ?>" target="_blank">
    <input type="hidden" name="login_name" value="<?= htmlspecialchars($sub['plesk_username']) ?>">
    <input type="hidden" name="passwd"     value="<?= htmlspecialchars($sub['plesk_password']) ?>">
</form>
<script>document.getElementById('pf').submit();</script>
</body>
</html><?php
        exit;
    }
    $flash = 'Keine Plesk-Zugangsdaten gespeichert. Bitte zuerst ein Passwort-Reset durchführen.';
}

// ── FTP users from Plesk ──────────────────────────────────────────────────────
$ftpUsers = [];
if ($sub['plesk_sub_id'] && $plesk->isConfigured()) {
    $ftpResult = $plesk->getFtpUsers($sub['plesk_sub_id']);
    if ($ftpResult['success'] && !empty($ftpResult['data'])) {
        $ftpUsers = $ftpResult['data'];
    }
}

$packageFeatures = [
    'starter'  => ['storage_gb'=>10,'domains'=>2,'subdomains'=>25,'databases'=>1,'email_accounts'=>1,'ftp_users'=>5],
    'medium'   => ['storage_gb'=>20,'domains'=>4,'subdomains'=>50,'databases'=>5,'email_accounts'=>3,'ftp_users'=>10],
    'business' => ['storage_gb'=>30,'domains'=>10,'subdomains'=>-1,'databases'=>10,'email_accounts'=>10,'ftp_users'=>25],
];
$features = $packageFeatures[$sub['package']] ?? [];

$pageTitle = 'Webspace verwalten – ' . $sub['domain'];
ob_start();
?>

<div class="min-h-screen bg-gray-50 py-8">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">

        <!-- Header -->
        <div class="mb-8">
            <a href="/dashboard/webspaces" class="text-blue-600 hover:text-blue-700 inline-flex items-center mb-4">
                <i class="fas fa-arrow-left mr-2"></i> Zurück zur Übersicht
            </a>
            <div class="flex items-center justify-between flex-wrap gap-4">
                <div>
                    <h1 class="text-3xl font-bold text-gray-900">
                        <i class="fas fa-globe text-blue-600 mr-3"></i><?= htmlspecialchars($sub['domain']) ?>
                    </h1>
                    <p class="text-gray-500 mt-1"><?= htmlspecialchars($sub['package_name']) ?> –
                        <?= number_format($sub['monthly_price'], 2, ',', '.') ?> €/Monat</p>
                </div>
                <!-- Direct Login -->
                <?php if ($sub['plesk_client_id'] && $plesk->isConfigured()): ?>
                <a href="/dashboard/webspaces/manage?id=<?= $subId ?>&action=login"
                   class="inline-flex items-center gap-2 px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl shadow transition-colors">
                    <i class="fas fa-external-link-alt"></i> Direkt in Plesk einloggen
                </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($flash): ?>
        <div class="mb-6 rounded-xl p-4 <?= $flashOk ? 'bg-green-50 border border-green-200 text-green-800' : 'bg-red-50 border border-red-200 text-red-800' ?>">
            <i class="fas fa-<?= $flashOk ? 'check-circle' : 'exclamation-circle' ?> mr-2"></i>
            <?= htmlspecialchars($flash) ?>
        </div>
        <?php endif; ?>

        <div class="space-y-6">

            <!-- Zugangsdaten -->
            <div class="bg-white rounded-2xl shadow-lg p-6">
                <h2 class="text-lg font-bold text-gray-900 mb-5">
                    <i class="fas fa-key text-blue-500 mr-2"></i>Zugangsdaten
                </h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

                    <!-- Username -->
                    <div class="bg-gray-50 rounded-xl p-4">
                        <div class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">Benutzername</div>
                        <div class="flex items-center justify-between gap-2">
                            <code class="font-mono text-gray-900 text-sm break-all">
                                <?= $sub['plesk_username'] ? htmlspecialchars($sub['plesk_username']) : '–' ?>
                            </code>
                            <?php if ($sub['plesk_username']): ?>
                            <button type="button" onclick="copyText('<?= htmlspecialchars($sub['plesk_username']) ?>', this)"
                                    class="text-gray-400 hover:text-blue-600 flex-shrink-0" title="Kopieren">
                                <i class="fas fa-copy"></i>
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Password -->
                    <div class="bg-gray-50 rounded-xl p-4">
                        <div class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">Passwort</div>
                        <div class="flex items-center justify-between gap-2">
                            <code class="font-mono text-gray-900 text-sm break-all" id="pw-display">
                                <?php if ($sub['plesk_password']): ?>
                                <span id="pw-hidden">••••••••••••••••</span>
                                <span id="pw-plain" class="hidden"><?= htmlspecialchars($sub['plesk_password']) ?></span>
                                <?php else: ?>–<?php endif; ?>
                            </code>
                            <?php if ($sub['plesk_password']): ?>
                            <div class="flex gap-2 flex-shrink-0">
                                <button type="button" onclick="togglePassword()" title="Anzeigen/Verstecken"
                                        class="text-gray-400 hover:text-blue-600">
                                    <i class="fas fa-eye" id="pw-eye"></i>
                                </button>
                                <button type="button" onclick="copyText('<?= htmlspecialchars($sub['plesk_password']) ?>', this)"
                                        title="Kopieren" class="text-gray-400 hover:text-blue-600">
                                    <i class="fas fa-copy"></i>
                                </button>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Plesk URL -->
                    <div class="bg-gray-50 rounded-xl p-4">
                        <div class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">Plesk Panel URL</div>
                        <code class="font-mono text-sm text-blue-600">
                            <?= defined('PLESK_HOST') && PLESK_HOST ? htmlspecialchars(PLESK_HOST) : '–' ?>
                        </code>
                    </div>

                    <!-- Domain -->
                    <div class="bg-gray-50 rounded-xl p-4">
                        <div class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">Primäre Domain</div>
                        <code class="font-mono text-sm text-gray-900"><?= htmlspecialchars($sub['domain']) ?></code>
                    </div>
                </div>

                <!-- Reset password -->
                <?php if ($sub['plesk_client_id'] && $plesk->isConfigured()): ?>
                <form method="POST" class="mt-5"
                      onsubmit="return confirm('Passwort wirklich zurücksetzen? Das aktuelle Passwort wird ungültig.')">
                    <input type="hidden" name="action" value="reset_password">
                    <button type="submit"
                            class="inline-flex items-center gap-2 px-4 py-2 bg-yellow-500 hover:bg-yellow-600 text-white font-semibold rounded-lg transition-colors text-sm">
                        <i class="fas fa-sync-alt"></i> Passwort zurücksetzen
                    </button>
                </form>
                <?php endif; ?>
            </div>

            <!-- FTP-Daten -->
            <div class="bg-white rounded-2xl shadow-lg p-6">
                <h2 class="text-lg font-bold text-gray-900 mb-5">
                    <i class="fas fa-folder-open text-blue-500 mr-2"></i>FTP-Zugangsdaten
                </h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="bg-gray-50 rounded-xl p-4">
                        <div class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">FTP-Host</div>
                        <code class="font-mono text-sm text-gray-900"><?= htmlspecialchars($sub['domain']) ?></code>
                    </div>
                    <div class="bg-gray-50 rounded-xl p-4">
                        <div class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">Port</div>
                        <code class="font-mono text-sm text-gray-900">21</code>
                    </div>
                    <div class="bg-gray-50 rounded-xl p-4">
                        <div class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">FTP-Benutzer</div>
                        <div class="flex items-center justify-between gap-2">
                            <code class="font-mono text-sm text-gray-900 break-all">
                                <?= $sub['plesk_ftp_login'] ? htmlspecialchars($sub['plesk_ftp_login']) : ($sub['plesk_username'] ? htmlspecialchars($sub['plesk_username']) : '–') ?>
                            </code>
                            <?php $ftpLogin = $sub['plesk_ftp_login'] ?: $sub['plesk_username']; ?>
                            <?php if ($ftpLogin): ?>
                            <button type="button" onclick="copyText('<?= htmlspecialchars($ftpLogin) ?>', this)"
                                    class="text-gray-400 hover:text-blue-600 flex-shrink-0"><i class="fas fa-copy"></i></button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="bg-gray-50 rounded-xl p-4">
                        <div class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">FTP-Passwort</div>
                        <div class="flex items-center justify-between gap-2">
                            <code class="font-mono text-sm text-gray-900 break-all" id="ftp-display">
                                <?php $ftpPwd = $sub['plesk_ftp_password'] ?: $sub['plesk_password']; ?>
                                <?php if ($ftpPwd): ?>
                                <span id="ftp-hidden">••••••••••••••••</span>
                                <span id="ftp-plain" class="hidden"><?= htmlspecialchars($ftpPwd) ?></span>
                                <?php else: ?>–<?php endif; ?>
                            </code>
                            <?php if ($ftpPwd): ?>
                            <div class="flex gap-2 flex-shrink-0">
                                <button type="button" onclick="toggleFtpPw()" title="Anzeigen"
                                        class="text-gray-400 hover:text-blue-600"><i class="fas fa-eye" id="ftp-eye"></i></button>
                                <button type="button" onclick="copyText('<?= htmlspecialchars($ftpPwd) ?>', this)"
                                        title="Kopieren" class="text-gray-400 hover:text-blue-600"><i class="fas fa-copy"></i></button>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Paket-Details -->
            <?php if (!empty($features)): ?>
            <div class="bg-white rounded-2xl shadow-lg p-6">
                <h2 class="text-lg font-bold text-gray-900 mb-5">
                    <i class="fas fa-box text-blue-500 mr-2"></i>Paket-Details
                </h2>
                <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                    <?php
                    $featureItems = [
                        ['icon'=>'hdd','label'=>'Speicherplatz','value'=> $features['storage_gb'].' GB'],
                        ['icon'=>'globe','label'=>'Domains','value'=> $features['domains']],
                        ['icon'=>'sitemap','label'=>'Subdomains','value'=> $features['subdomains'] < 0 ? 'Unbegrenzt' : $features['subdomains']],
                        ['icon'=>'database','label'=>'Datenbanken','value'=> $features['databases']],
                        ['icon'=>'envelope','label'=>'E-Mail-Konten','value'=> $features['email_accounts']],
                        ['icon'=>'user','label'=>'FTP-Benutzer','value'=> $features['ftp_users']],
                    ];
                    foreach ($featureItems as $fi):
                    ?>
                    <div class="bg-gray-50 rounded-xl p-4 text-center">
                        <i class="fas fa-<?= $fi['icon'] ?> text-blue-400 text-xl mb-2"></i>
                        <div class="text-xl font-bold text-gray-900"><?= $fi['value'] ?></div>
                        <div class="text-xs text-gray-500"><?= $fi['label'] ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Danger Zone -->
            <div class="bg-white rounded-2xl shadow-lg p-6 border border-red-100">
                <h2 class="text-lg font-bold text-red-600 mb-4">
                    <i class="fas fa-exclamation-triangle mr-2"></i>Kündigung
                </h2>
                <p class="text-gray-600 text-sm mb-4">
                    Mit der Kündigung werden alle Daten auf dem Webspace unwiderruflich gelöscht. Diese Aktion kann nicht rückgängig gemacht werden.
                </p>
                <form method="POST" onsubmit="return confirm('Webspace wirklich kündigen? Alle Daten werden dauerhaft gelöscht!')">
                    <input type="hidden" name="action" value="cancel">
                    <button type="submit"
                            class="inline-flex items-center gap-2 px-4 py-2 bg-red-600 hover:bg-red-700 text-white font-semibold rounded-lg transition-colors text-sm">
                        <i class="fas fa-times-circle"></i> Webspace kündigen
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function togglePassword() {
    const hidden = document.getElementById('pw-hidden');
    const plain  = document.getElementById('pw-plain');
    const eye    = document.getElementById('pw-eye');
    hidden.classList.toggle('hidden');
    plain.classList.toggle('hidden');
    eye.classList.toggle('fa-eye');
    eye.classList.toggle('fa-eye-slash');
}

function toggleFtpPw() {
    const hidden = document.getElementById('ftp-hidden');
    const plain  = document.getElementById('ftp-plain');
    const eye    = document.getElementById('ftp-eye');
    hidden.classList.toggle('hidden');
    plain.classList.toggle('hidden');
    eye.classList.toggle('fa-eye');
    eye.classList.toggle('fa-eye-slash');
}

function copyText(text, btn) {
    navigator.clipboard.writeText(text).then(() => {
        const icon = btn.querySelector('i');
        icon.classList.replace('fa-copy', 'fa-check');
        setTimeout(() => icon.classList.replace('fa-check', 'fa-copy'), 1500);
    });
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';
?>
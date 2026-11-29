<?php
if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$db     = getDB();
$userId = $_SESSION['user_id'];

// Auto-migrate table (idempotent)
try {
    $db->getConnection()->exec("CREATE TABLE IF NOT EXISTS webspace_subscriptions (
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
} catch (\Exception $e) { /* already exists */ }

$subscriptions = $db->fetchAll(
    "SELECT * FROM webspace_subscriptions WHERE user_id = ? ORDER BY created_at DESC",
    [$userId]
);

$statusLabels = [
    'pending_payment' => ['label' => 'Zahlung ausstehend', 'color' => 'yellow'],
    'active'          => ['label' => 'Aktiv',              'color' => 'green'],
    'suspended'       => ['label' => 'Gesperrt',           'color' => 'red'],
    'cancelled'       => ['label' => 'Gekündigt',          'color' => 'gray'],
];

$paymentSuccess = ($_GET['payment'] ?? '') === 'success';

$pageTitle = 'Mein Webspace';
ob_start();
?>

<div class="min-h-screen bg-gray-50 py-8">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">

        <!-- Header -->
        <div class="flex items-center justify-between mb-8 flex-wrap gap-4">
            <div>
                <h1 class="text-3xl font-bold text-gray-900">
                    <i class="fas fa-server text-blue-600 mr-3"></i>Mein Webspace
                </h1>
                <p class="text-gray-600 mt-1">Verwalte deine Webspace-Pakete</p>
            </div>
            <a href="/dashboard/webspaces/order"
               class="inline-flex items-center gap-2 px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-semibold rounded-xl shadow transition-colors">
                <i class="fas fa-plus"></i> Neuen Webspace bestellen
            </a>
        </div>

        <?php if ($paymentSuccess): ?>
        <div class="bg-green-50 border border-green-200 text-green-800 rounded-xl p-4 mb-6">
            <i class="fas fa-check-circle mr-2"></i>
            <strong>Zahlung erfolgreich!</strong> Dein Webspace wird gerade eingerichtet. Du erhältst deine Zugangsdaten sobald die Provisionierung abgeschlossen ist.
        </div>
        <?php endif; ?>

        <?php if (empty($subscriptions)): ?>
        <!-- Empty state -->
        <div class="bg-white rounded-2xl shadow-lg p-12 text-center">
            <div class="w-20 h-20 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-6">
                <i class="fas fa-server text-blue-600 text-3xl"></i>
            </div>
            <h2 class="text-2xl font-bold text-gray-900 mb-3">Noch kein Webspace</h2>
            <p class="text-gray-600 mb-8 max-w-md mx-auto">Bestelle jetzt deinen ersten Webspace und deine Webseite geht in wenigen Minuten online.</p>

            <!-- Package teaser -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8 text-left max-w-3xl mx-auto">
                <?php
                $teaser = [
                    ['name'=>'Starter','price'=>'2,49','storage'=>'10 GB','color'=>'blue'],
                    ['name'=>'Medium', 'price'=>'4,49','storage'=>'20 GB','color'=>'purple'],
                    ['name'=>'Business','price'=>'8,49','storage'=>'30 GB','color'=>'orange'],
                ];
                foreach ($teaser as $t): ?>
                <div class="border border-gray-200 rounded-xl p-4">
                    <div class="font-bold text-gray-900 mb-1"><?= $t['name'] ?></div>
                    <div class="text-2xl font-bold text-<?= $t['color'] ?>-600"><?= $t['price'] ?> €<span class="text-sm text-gray-500 font-normal">/Mtl.</span></div>
                    <div class="text-sm text-gray-500 mt-1"><?= $t['storage'] ?> Speicher</div>
                </div>
                <?php endforeach; ?>
            </div>

            <a href="/dashboard/webspaces/order"
               class="inline-flex items-center gap-2 px-8 py-3 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl shadow-lg transition-colors text-lg">
                <i class="fas fa-rocket"></i> Jetzt Webspace bestellen
            </a>
        </div>

        <?php else: ?>
        <!-- Subscription list -->
        <div class="space-y-4">
            <?php foreach ($subscriptions as $sub):
                $st = $statusLabels[$sub['status']] ?? ['label' => $sub['status'], 'color' => 'gray'];
            ?>
            <div class="bg-white rounded-2xl shadow-lg overflow-hidden">
                <div class="p-6 flex items-center justify-between flex-wrap gap-4">
                    <div class="flex items-center gap-4">
                        <div class="w-12 h-12 bg-blue-100 rounded-xl flex items-center justify-center flex-shrink-0">
                            <i class="fas fa-globe text-blue-600 text-xl"></i>
                        </div>
                        <div>
                            <div class="font-bold text-gray-900 text-lg"><?= htmlspecialchars($sub['domain']) ?></div>
                            <div class="text-sm text-gray-500">
                                <?= htmlspecialchars($sub['package_name']) ?> –
                                <?= number_format($sub['monthly_price'], 2, ',', '.') ?> €/Monat
                            </div>
                            <?php if ($sub['next_billing_date']): ?>
                            <div class="text-xs text-gray-400 mt-0.5">
                                Nächste Zahlung: <?= date('d.m.Y', strtotime($sub['next_billing_date'])) ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="flex items-center gap-3 flex-wrap">
                        <span class="px-3 py-1 rounded-full text-xs font-semibold bg-<?= $st['color'] ?>-100 text-<?= $st['color'] ?>-700">
                            <?= $st['label'] ?>
                        </span>
                        <?php if ($sub['status'] === 'active'): ?>
                        <a href="/dashboard/webspaces/manage?id=<?= $sub['id'] ?>"
                           class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg transition-colors">
                            <i class="fas fa-cog mr-1"></i> Verwalten
                        </a>
                        <?php elseif ($sub['status'] === 'pending_payment'): ?>
                        <span class="text-sm text-yellow-600"><i class="fas fa-clock mr-1"></i>Zahlung wird verarbeitet…</span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($sub['status'] === 'active' && $sub['plesk_username']): ?>
                <div class="border-t border-gray-100 px-6 py-3 bg-gray-50 flex flex-wrap gap-6 text-sm text-gray-600">
                    <span><i class="fas fa-user mr-1 text-gray-400"></i>Benutzer: <code class="font-mono bg-white px-1 rounded"><?= htmlspecialchars($sub['plesk_username']) ?></code></span>
                    <?php if ($sub['plesk_ftp_login']): ?>
                    <span><i class="fas fa-folder-open mr-1 text-gray-400"></i>FTP: <code class="font-mono bg-white px-1 rounded"><?= htmlspecialchars($sub['plesk_ftp_login']) ?></code></span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';
?>
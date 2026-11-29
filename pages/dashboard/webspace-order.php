<?php
if (!isLoggedIn()) {
    header('Location: /login?redirect=/dashboard/webspaces/order');
    exit;
}

$db     = getDB();
$userId = $_SESSION['user_id'];

// ── Package definitions ───────────────────────────────────────────────────────
$packages = [
    'starter' => [
        'slug'           => 'starter',
        'name'           => 'Starter',
        'price'          => 2.49,
        'storage_gb'     => 10,
        'domains'        => 2,
        'subdomains'     => 25,
        'databases'      => 1,
        'email_accounts' => 1,
        'ftp_users'      => 5,
        'plesk_plan'     => 'Starter',
        'color'          => 'blue',
        'popular'        => false,
    ],
    'medium' => [
        'slug'           => 'medium',
        'name'           => 'Medium',
        'price'          => 4.49,
        'storage_gb'     => 20,
        'domains'        => 4,
        'subdomains'     => 50,
        'databases'      => 5,
        'email_accounts' => 3,
        'ftp_users'      => 10,
        'plesk_plan'     => 'Medium',
        'color'          => 'purple',
        'popular'        => true,
    ],
    'business' => [
        'slug'           => 'business',
        'name'           => 'Business',
        'price'          => 8.49,
        'storage_gb'     => 30,
        'domains'        => 10,
        'subdomains'     => -1,
        'databases'      => 10,
        'email_accounts' => 10,
        'ftp_users'      => 25,
        'plesk_plan'     => 'Business',
        'color'          => 'orange',
        'popular'        => false,
    ],
];

$error   = '';
$success = '';

// ── Handle POST ───────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $packageSlug = $_POST['package'] ?? '';
    $domainType  = $_POST['domain_type'] ?? 'subdomain';

    if ($domainType === 'subdomain') {
        $prefix = trim(strtolower($_POST['domain_prefix'] ?? ''));
        $domain = $prefix . '.' . WEBSPACE_SUBDOMAIN_BASE;
    } else {
        $domain = trim(strtolower($_POST['domain_own'] ?? ''));
    }

    if (!isset($packages[$packageSlug])) {
        $error = 'Bitte wähle ein Paket aus.';
    } elseif ($domainType === 'subdomain' && !preg_match('/^[a-z0-9][a-z0-9\-]{1,30}$/', $prefix ?? '')) {
        $error = 'Bitte gib einen gültigen Subdomain-Präfix ein (nur Buchstaben, Zahlen, Bindestriche).';
    } elseif ($domainType === 'own' && !preg_match('/^[a-z0-9][a-z0-9\-\.]{1,61}[a-z0-9]\.[a-z]{2,}$/', $domain)) {
        $error = 'Bitte gib eine gültige Domain ein (z.B. meinedomain.de).';
    } else {
        $pkg  = $packages[$packageSlug];
        $user = $db->fetch("SELECT * FROM users WHERE id = ?", [$userId]);

        try {
            require_once __DIR__ . '/../../includes/mollie.php';

            // Auto-migrate table
            $pdo = $db->getConnection();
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
                mollie_payment_id   VARCHAR(100) NULL,
                mollie_mandate_id   VARCHAR(100) NULL,
                next_billing_date   DATE NULL,
                cancelled_at        DATETIME NULL,
                created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $pdo->exec("CREATE TABLE IF NOT EXISTS webspace_payments (
                id                  INT AUTO_INCREMENT PRIMARY KEY,
                subscription_id     INT NOT NULL,
                user_id             VARCHAR(50) NOT NULL,
                mollie_payment_id   VARCHAR(100) NOT NULL,
                amount              DECIMAL(10,2) NOT NULL,
                status              VARCHAR(50) NOT NULL DEFAULT 'pending',
                lexware_invoice_id  VARCHAR(255) NULL,
                haben_invoice_id    VARCHAR(64) NULL,
                haben_invoice_number VARCHAR(64) NULL,
                paid_at             DATETIME NULL,
                created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            // Create pending subscription
            $db->execute(
                "INSERT INTO webspace_subscriptions (user_id, package, package_name, domain, monthly_price)
                 VALUES (?, ?, ?, ?, ?)",
                [$userId, $packageSlug, $pkg['name'], $domain, $pkg['price']]
            );
            $subscriptionId = $db->lastInsertId();

            // Mollie customer
            $mollieService  = new MollieService();
            $customerName   = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
            if (empty($user['mollie_customer_id'])) {
                $mc = $mollieService->createCustomer($user['email'], $customerName);
                if ($mc && isset($mc['id'])) {
                    $db->execute("UPDATE users SET mollie_customer_id = ? WHERE id = ?", [$mc['id'], $userId]);
                    $user['mollie_customer_id'] = $mc['id'];
                }
            }

            $paymentData = [
                'amount'      => ['currency' => 'EUR', 'value' => number_format($pkg['price'], 2, '.', '')],
                'description' => 'Webspace ' . $pkg['name'] . ' – ' . $domain,
                'redirectUrl' => SITE_URL . '/dashboard/webspaces?payment=success&sub=' . $subscriptionId,
                'webhookUrl'  => SITE_URL . '/api/webhook/webspace-payment.php',
                'metadata'    => [
                    'type'            => 'webspace_subscription',
                    'subscription_id' => $subscriptionId,
                    'user_id'         => $userId,
                    'package'         => $packageSlug,
                    'domain'          => $domain,
                ],
                'customerId'   => $user['mollie_customer_id'],
                'sequenceType' => 'first',
            ];

            try {
                $payment = $mollieService->createPayment($paymentData);
            } catch (Exception $me) {
                if (strpos($me->getMessage(), 'wrong mode') !== false) {
                    $mc = $mollieService->createCustomer($user['email'], $customerName);
                    if ($mc && isset($mc['id'])) {
                        $db->execute("UPDATE users SET mollie_customer_id = ? WHERE id = ?", [$mc['id'], $userId]);
                        $paymentData['customerId'] = $mc['id'];
                        $payment = $mollieService->createPayment($paymentData);
                    } else {
                        throw $me;
                    }
                } else {
                    throw $me;
                }
            }

            if ($payment && isset($payment['_links']['checkout']['href'])) {
                $db->execute(
                    "INSERT INTO webspace_payments (subscription_id, user_id, mollie_payment_id, amount)
                     VALUES (?, ?, ?, ?)",
                    [$subscriptionId, $userId, $payment['id'], $pkg['price']]
                );
                $db->execute("UPDATE webspace_subscriptions SET mollie_payment_id = ? WHERE id = ?",
                    [$payment['id'], $subscriptionId]);
                header('Location: ' . $payment['_links']['checkout']['href']);
                exit;
            } else {
                $error = 'Fehler beim Erstellen der Zahlung. Bitte versuche es erneut.';
            }
        } catch (Exception $e) {
            error_log('[Webspace Order] ' . $e->getMessage());
            $error = 'Ein Fehler ist aufgetreten: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'Webspace bestellen';
ob_start();
?>

<div class="min-h-screen bg-gray-50 py-8">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">

        <!-- Header -->
        <div class="mb-8">
            <a href="/dashboard/webspaces" class="text-blue-600 hover:text-blue-700 inline-flex items-center mb-4">
                <i class="fas fa-arrow-left mr-2"></i> Zurück zur Übersicht
            </a>
            <h1 class="text-3xl font-bold text-gray-900 mt-2">
                <i class="fas fa-server text-blue-600 mr-3"></i>Webspace bestellen
            </h1>
            <p class="text-gray-600 mt-1">Wähle dein Paket und starte direkt.</p>
        </div>

        <?php if ($error): ?>
        <div class="bg-red-50 border border-red-200 text-red-800 rounded-xl p-4 mb-6">
            <i class="fas fa-exclamation-circle mr-2"></i><?= htmlspecialchars($error) ?>
        </div>
        <?php endif; ?>

        <form method="POST" id="orderForm" class="space-y-8">

            <!-- Step 1: Paket -->
            <div class="bg-white rounded-2xl shadow-lg p-6">
                <h2 class="text-xl font-bold text-gray-900 mb-6">
                    <span class="inline-flex items-center justify-center w-8 h-8 bg-blue-100 text-blue-600 rounded-full mr-3 text-sm font-bold">1</span>
                    Paket wählen
                </h2>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                    <?php foreach ($packages as $pkg): ?>
                    <?php
                    $c = $pkg['color'];
                    $colorMap = [
                        'blue'   => ['border' => 'blue-500',   'bg' => 'blue-50',   'badge' => 'blue-100 text-blue-700',   'price' => 'text-blue-600'],
                        'purple' => ['border' => 'purple-500', 'bg' => 'purple-50', 'badge' => 'purple-100 text-purple-700', 'price' => 'text-purple-600'],
                        'orange' => ['border' => 'orange-500', 'bg' => 'orange-50', 'badge' => 'orange-100 text-orange-700', 'price' => 'text-orange-600'],
                    ];
                    $col = $colorMap[$c];
                    ?>
                    <label class="cursor-pointer relative">
                        <?php if ($pkg['popular']): ?>
                        <div class="absolute -top-3 left-1/2 -translate-x-1/2 z-10">
                            <span class="bg-purple-600 text-white text-xs font-bold px-3 py-1 rounded-full">Beliebt</span>
                        </div>
                        <?php endif; ?>
                        <input type="radio" name="package" value="<?= $pkg['slug'] ?>"
                               class="sr-only peer" <?= ($pkg['slug'] === 'medium') ? 'checked' : '' ?>>
                        <div class="border-2 rounded-xl p-5 transition-all h-full
                                    peer-checked:border-<?= $col['border'] ?> peer-checked:bg-<?= $col['bg'] ?>
                                    hover:border-gray-300 border-gray-200">
                            <div class="flex justify-between items-start mb-3">
                                <h3 class="font-bold text-lg text-gray-900"><?= $pkg['name'] ?></h3>
                                <div class="w-5 h-5 border-2 rounded-full plan-dot border-gray-300 flex-shrink-0"></div>
                            </div>
                            <div class="text-3xl font-bold <?= $col['price'] ?> mb-4">
                                <?= number_format($pkg['price'], 2, ',', '.') ?> €
                                <span class="text-sm text-gray-500 font-normal">/Monat</span>
                            </div>
                            <ul class="space-y-2 text-sm text-gray-700">
                                <li class="flex items-center gap-2"><i class="fas fa-hdd w-4 text-gray-400"></i><?= $pkg['storage_gb'] ?> GB Speicherplatz</li>
                                <li class="flex items-center gap-2"><i class="fas fa-globe w-4 text-gray-400"></i><?= $pkg['domains'] ?> Domains</li>
                                <li class="flex items-center gap-2"><i class="fas fa-sitemap w-4 text-gray-400"></i><?= $pkg['subdomains'] < 0 ? 'Unbegrenzt' : $pkg['subdomains'] ?> Subdomains</li>
                                <li class="flex items-center gap-2"><i class="fas fa-database w-4 text-gray-400"></i><?= $pkg['databases'] ?> Datenbank<?= $pkg['databases'] > 1 ? 'en' : '' ?></li>
                                <li class="flex items-center gap-2"><i class="fas fa-envelope w-4 text-gray-400"></i><?= $pkg['email_accounts'] ?> E-Mail-Konto<?= $pkg['email_accounts'] > 1 ? 's' : '' ?></li>
                                <li class="flex items-center gap-2"><i class="fas fa-user w-4 text-gray-400"></i><?= $pkg['ftp_users'] ?> FTP-Benutzer</li>
                            </ul>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Step 2: Domain -->
            <div class="bg-white rounded-2xl shadow-lg p-6">
                <h2 class="text-xl font-bold text-gray-900 mb-6">
                    <span class="inline-flex items-center justify-center w-8 h-8 bg-blue-100 text-blue-600 rounded-full mr-3 text-sm font-bold">2</span>
                    Domain angeben
                </h2>

                <!-- Domain type toggle -->
                <div class="flex gap-3 mb-5">
                    <label class="flex-1 cursor-pointer">
                        <input type="radio" name="domain_type" value="subdomain" class="sr-only peer"
                               <?= (($_POST['domain_type'] ?? 'subdomain') === 'subdomain') ? 'checked' : '' ?>>
                        <div class="border-2 rounded-xl p-4 text-center transition-all
                                    peer-checked:border-blue-500 peer-checked:bg-blue-50
                                    hover:border-gray-300 border-gray-200">
                            <i class="fas fa-sitemap text-blue-500 mb-1 block text-xl"></i>
                            <div class="font-semibold text-gray-900 text-sm">Subdomain</div>
                            <div class="text-xs text-gray-500 mt-0.5">*.<?= htmlspecialchars(WEBSPACE_SUBDOMAIN_BASE) ?></div>
                        </div>
                    </label>
                    <label class="flex-1 cursor-pointer">
                        <input type="radio" name="domain_type" value="own" class="sr-only peer"
                               <?= (($_POST['domain_type'] ?? '') === 'own') ? 'checked' : '' ?>>
                        <div class="border-2 rounded-xl p-4 text-center transition-all
                                    peer-checked:border-blue-500 peer-checked:bg-blue-50
                                    hover:border-gray-300 border-gray-200">
                            <i class="fas fa-globe text-blue-500 mb-1 block text-xl"></i>
                            <div class="font-semibold text-gray-900 text-sm">Eigene Domain</div>
                            <div class="text-xs text-gray-500 mt-0.5">z.B. meinedomain.de</div>
                        </div>
                    </label>
                </div>

                <!-- Subdomain input -->
                <div id="field-subdomain">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Subdomain-Präfix *</label>
                    <div class="flex items-center gap-0">
                        <span class="inline-flex items-center px-4 py-3 rounded-l-xl border border-r-0 border-gray-300 bg-gray-50 text-gray-500">
                            <i class="fas fa-globe mr-2"></i>
                        </span>
                        <input type="text" name="domain_prefix" id="domain_prefix"
                               value="<?= htmlspecialchars($_POST['domain_prefix'] ?? '') ?>"
                               class="flex-1 px-3 py-3 border-y border-gray-300 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 focus:outline-none"
                               placeholder="meinshop">
                        <span class="inline-flex items-center px-4 py-3 rounded-r-xl border border-l-0 border-gray-300 bg-gray-50 text-gray-500 text-sm whitespace-nowrap">
                            .<?= htmlspecialchars(WEBSPACE_SUBDOMAIN_BASE) ?>
                        </span>
                    </div>
                    <p class="text-sm text-gray-500 mt-1">Nur Buchstaben (a–z), Zahlen und Bindestriche. Kein DNS-Setup nötig.</p>
                </div>

                <!-- Own domain input -->
                <div id="field-own" class="hidden">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Domain *</label>
                    <div class="relative">
                        <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-400"><i class="fas fa-globe"></i></span>
                        <input type="text" name="domain_own" id="domain_own"
                               value="<?= htmlspecialchars($_POST['domain_own'] ?? '') ?>"
                               class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                               placeholder="meinedomain.de">
                    </div>
                    <p class="text-sm text-gray-500 mt-1">Die Domain muss auf unsere Nameserver zeigen. Du kannst sie danach in Plesk verwalten.</p>
                </div>
            </div>

            <!-- Step 3: Zusammenfassung -->
            <div class="bg-white rounded-2xl shadow-lg p-6">
                <h2 class="text-xl font-bold text-gray-900 mb-6">
                    <span class="inline-flex items-center justify-center w-8 h-8 bg-blue-100 text-blue-600 rounded-full mr-3 text-sm font-bold">3</span>
                    Zusammenfassung
                </h2>
                <div class="bg-gray-50 rounded-xl p-5 mb-6 space-y-3">
                    <div class="flex justify-between"><span class="text-gray-600">Paket</span><span class="font-bold" id="sum-package">–</span></div>
                    <div class="flex justify-between"><span class="text-gray-600">Domain</span><span class="font-bold" id="sum-domain">–</span></div>
                    <div class="border-t border-gray-200 pt-3 flex justify-between">
                        <span class="text-gray-600">Monatlich</span>
                        <span class="font-bold text-blue-600 text-lg" id="sum-price">–</span>
                    </div>
                </div>
                <p class="text-sm text-gray-500 mb-5">
                    <i class="fas fa-info-circle mr-1"></i>
                    Dein Webspace wird direkt nach erfolgreicher Zahlung eingerichtet. Das Abonnement verlängert sich monatlich automatisch.
                </p>
                <button type="submit"
                        class="w-full py-4 bg-gradient-to-r from-blue-600 to-blue-700 text-white font-bold rounded-xl hover:from-blue-700 hover:to-blue-800 transition-all shadow-lg text-lg">
                    <i class="fas fa-shopping-cart mr-2"></i>Jetzt bestellen & bezahlen
                </button>
                <p class="text-center text-sm text-gray-500 mt-3"><i class="fas fa-lock mr-1"></i>Sichere Zahlung über Mollie</p>
            </div>
        </form>
    </div>
</div>

<script>
const packages = <?= json_encode(array_values($packages)) ?>;
const subdomainBase = <?= json_encode(WEBSPACE_SUBDOMAIN_BASE) ?>;

function getDomainValue() {
    const type = document.querySelector('input[name="domain_type"]:checked')?.value ?? 'subdomain';
    if (type === 'subdomain') {
        const prefix = document.getElementById('domain_prefix').value.trim();
        return prefix ? prefix + '.' + subdomainBase : '';
    }
    return document.getElementById('domain_own').value.trim();
}

function updateDomainFields() {
    const type = document.querySelector('input[name="domain_type"]:checked')?.value ?? 'subdomain';
    document.getElementById('field-subdomain').classList.toggle('hidden', type !== 'subdomain');
    document.getElementById('field-own').classList.toggle('hidden', type !== 'own');
    // required only on visible field
    document.getElementById('domain_prefix').required = (type === 'subdomain');
    document.getElementById('domain_own').required    = (type === 'own');
    updateSummary();
}

function updateSummary() {
    const selected = document.querySelector('input[name="package"]:checked');
    const domain   = getDomainValue();
    if (!selected) return;
    const pkg = packages.find(p => p.slug === selected.value);
    if (!pkg) return;
    document.getElementById('sum-package').textContent = pkg.name;
    document.getElementById('sum-domain').textContent  = domain || '–';
    document.getElementById('sum-price').textContent   = pkg.price.toFixed(2).replace('.', ',') + ' €';

    // Update visual dot
    document.querySelectorAll('input[name="package"]').forEach(inp => {
        const dot = inp.closest('label').querySelector('.plan-dot');
        if (inp.checked) {
            dot.classList.add('bg-blue-500', 'border-blue-500');
            dot.classList.remove('border-gray-300');
        } else {
            dot.classList.remove('bg-blue-500', 'border-blue-500');
            dot.classList.add('border-gray-300');
        }
    });
}

document.querySelectorAll('input[name="package"]').forEach(i => i.addEventListener('change', updateSummary));
document.querySelectorAll('input[name="domain_type"]').forEach(i => i.addEventListener('change', updateDomainFields));
document.getElementById('domain_prefix').addEventListener('input', updateSummary);
document.getElementById('domain_own').addEventListener('input', updateSummary);

updateDomainFields();
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';
?>
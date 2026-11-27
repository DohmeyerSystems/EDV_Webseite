<?php
/**
 * Discord Bot Order Page
 * Allows customers to order a new bot hosting plan
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    header('Location: /login?redirect=/dashboard/discord-bots/order');
    exit;
}

$db = getDB();
$userId = $_SESSION['user_id'];

// Get available plans
$plans = $db->query("
    SELECT * FROM discord_bot_plans
    WHERE is_active = 1
    ORDER BY sort_order ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Get selected plan from URL
$selectedPlanSlug = $_GET['plan'] ?? null;
$selectedPlan = null;
if ($selectedPlanSlug) {
    foreach ($plans as $plan) {
        if ($plan['slug'] === $selectedPlanSlug) {
            $selectedPlan = $plan;
            break;
        }
    }
}

$error = '';
$success = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $planId = $_POST['plan_id'] ?? null;
    $botName = trim($_POST['bot_name'] ?? '');
    $language = $_POST['language'] ?? 'nodejs';

    // Validate
    if (!$planId) {
        $error = 'Bitte wähle einen Plan aus.';
    } elseif (empty($botName)) {
        $error = 'Bitte gib einen Namen für deinen Bot an.';
    } elseif (strlen($botName) < 3 || strlen($botName) > 50) {
        $error = 'Der Bot-Name muss zwischen 3 und 50 Zeichen lang sein.';
    } elseif (!in_array($language, ['nodejs', 'python', 'java'])) {
        $error = 'Ungültige Programmiersprache.';
    } else {
        // Get plan details
        $plan = $db->query("SELECT * FROM discord_bot_plans WHERE id = ? AND is_active = 1", [$planId])->fetch(PDO::FETCH_ASSOC);

        if (!$plan) {
            $error = 'Der gewählte Plan ist nicht verfügbar.';
        } else {
            // Check if language is supported by plan
            $supportedLanguages = json_decode($plan['supported_languages'], true) ?? [];
            if (!in_array($language, $supportedLanguages)) {
                $error = 'Diese Sprache wird von diesem Plan nicht unterstützt.';
            } else {
                // Get user details for Mollie
                $user = $db->query("SELECT * FROM users WHERE id = ?", [$userId])->fetch(PDO::FETCH_ASSOC);

                try {
                    // Create bot server entry (pending)
                    $db->query("
                        INSERT INTO discord_bot_servers (user_id, plan_id, name, language, status, created_at)
                        VALUES (?, ?, ?, ?, 'pending', NOW())
                    ", [$userId, $planId, $botName, $language]);

                    $serverId = $db->lastInsertId();

                    // Create subscription entry (pending)
                    $db->query("
                        INSERT INTO discord_bot_subscriptions
                        (user_id, server_id, plan_id, status, amount, billing_cycle, created_at)
                        VALUES (?, ?, ?, 'pending', ?, 'monthly', NOW())
                    ", [$userId, $serverId, $planId, $plan['monthly_price']]);

                    $subscriptionId = $db->lastInsertId();

                    // Update server with subscription ID
                    $db->query("UPDATE discord_bot_servers SET subscription_id = ? WHERE id = ?", [$subscriptionId, $serverId]);

                    // Create Mollie payment
                    require_once __DIR__ . '/../../includes/mollie.php';
                    $mollieService = new MollieService();

                    // Ensure customer has Mollie ID (or create new one)
                    $customerName = trim($user['first_name'] . ' ' . $user['last_name']);
                    if (empty($user['mollie_customer_id'])) {
                        $mollieCustomer = $mollieService->createCustomer($user['email'], $customerName);
                        if ($mollieCustomer && isset($mollieCustomer['id'])) {
                            $db->query("UPDATE users SET mollie_customer_id = ? WHERE id = ?", [$mollieCustomer['id'], $userId]);
                            $user['mollie_customer_id'] = $mollieCustomer['id'];
                        }
                    }

                    // Create first payment (with retry if customer is in wrong mode)
                    $paymentData = [
                        'amount' => [
                            'currency' => 'EUR',
                            'value' => number_format($plan['monthly_price'], 2, '.', '')
                        ],
                        'description' => 'Discord Bot Hosting: ' . $plan['name'] . ' - ' . $botName,
                        'redirectUrl' => SITE_URL . '/dashboard/discord-bots?payment=success&subscription=' . $subscriptionId,
                        'webhookUrl' => SITE_URL . '/api/webhook/discord-bot-payment.php',
                        'metadata' => [
                            'type' => 'discord_bot_subscription',
                            'subscription_id' => $subscriptionId,
                            'server_id' => $serverId,
                            'user_id' => $userId,
                            'plan_id' => $planId
                        ],
                        'customerId' => $user['mollie_customer_id'],
                        'sequenceType' => 'first' // For recurring payments
                    ];

                    try {
                        $payment = $mollieService->createPayment($paymentData);
                    } catch (Exception $mollieEx) {
                        // If customer is in wrong mode (test vs live), create new customer
                        if (strpos($mollieEx->getMessage(), 'wrong mode') !== false) {
                            $mollieCustomer = $mollieService->createCustomer($user['email'], $customerName);
                            if ($mollieCustomer && isset($mollieCustomer['id'])) {
                                $db->query("UPDATE users SET mollie_customer_id = ? WHERE id = ?", [$mollieCustomer['id'], $userId]);
                                $paymentData['customerId'] = $mollieCustomer['id'];
                                $payment = $mollieService->createPayment($paymentData);
                            } else {
                                throw $mollieEx;
                            }
                        } else {
                            throw $mollieEx;
                        }
                    }

                    if ($payment && isset($payment['_links']['checkout']['href'])) {
                        // Save payment ID
                        $db->query("
                            INSERT INTO discord_bot_payments
                            (subscription_id, user_id, mollie_payment_id, amount, status, created_at)
                            VALUES (?, ?, ?, ?, 'pending', NOW())
                        ", [$subscriptionId, $userId, $payment['id'], $plan['monthly_price']]);

                        // Redirect to Mollie
                        header('Location: ' . $payment['_links']['checkout']['href']);
                        exit;
                    } else {
                        $error = 'Fehler beim Erstellen der Zahlung. Bitte versuche es erneut.';
                    }
                } catch (Exception $e) {
                    error_log("Discord Bot Order Error: " . $e->getMessage());
                    $error = 'Ein Fehler ist aufgetreten. Bitte versuche es später erneut.';
                }
            }
        }
    }
}

$pageTitle = 'Discord Bot bestellen - Dashboard';
$pageDescription = 'Bestelle deinen Discord Bot Hosting Plan';

ob_start();
?>

<div class="min-h-screen bg-gray-50 py-8">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <!-- Header -->
        <div class="mb-8">
            <a href="/dashboard/discord-bots" class="text-indigo-600 hover:text-indigo-700 mb-4 inline-flex items-center">
                <i class="fas fa-arrow-left mr-2"></i> Zurück zur Übersicht
            </a>
            <h1 class="text-3xl font-bold text-gray-900 mt-4">
                <i class="fab fa-discord text-indigo-600 mr-3"></i>
                Neuen Bot erstellen
            </h1>
            <p class="text-gray-600 mt-2">Wähle einen Plan und konfiguriere deinen Discord Bot</p>
        </div>

        <?php if ($error): ?>
            <div class="bg-red-50 border border-red-200 text-red-800 rounded-xl p-4 mb-6">
                <i class="fas fa-exclamation-circle mr-2"></i>
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="space-y-8">
            <!-- Step 1: Select Plan -->
            <div class="bg-white rounded-2xl shadow-lg p-6">
                <h2 class="text-xl font-bold text-gray-900 mb-6">
                    <span class="inline-flex items-center justify-center w-8 h-8 bg-indigo-100 text-indigo-600 rounded-full mr-3 text-sm font-bold">1</span>
                    Plan auswählen
                </h2>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <?php foreach ($plans as $plan): ?>
                        <?php
                        $features = json_decode($plan['features'], true) ?? [];
                        $languages = json_decode($plan['supported_languages'], true) ?? [];
                        $isSelected = $selectedPlan && $selectedPlan['id'] === $plan['id'];
                        ?>
                        <label class="cursor-pointer">
                            <input type="radio" name="plan_id" value="<?= $plan['id'] ?>"
                                   class="sr-only peer" <?= $isSelected ? 'checked' : '' ?>
                                   data-languages='<?= json_encode($languages) ?>'>
                            <div class="border-2 rounded-xl p-5 transition-all
                                        peer-checked:border-indigo-500 peer-checked:bg-indigo-50
                                        hover:border-gray-300 border-gray-200">
                                <div class="flex justify-between items-start mb-3">
                                    <h3 class="font-bold text-gray-900"><?= htmlspecialchars($plan['name']) ?></h3>
                                    <div class="plan-radio-circle w-5 h-5 border-2 rounded-full flex items-center justify-center border-gray-300 <?= $isSelected ? 'bg-indigo-500 border-indigo-500' : '' ?>">
                                    </div>
                                </div>

                                <div class="text-3xl font-bold text-indigo-600 mb-3">
                                    <?= number_format($plan['monthly_price'], 2, ',', '.') ?> €
                                    <span class="text-sm text-gray-500 font-normal">/Monat</span>
                                </div>

                                <div class="text-sm text-gray-600 mb-3">
                                    <?= $plan['ram_mb'] ?> MB RAM •
                                    <?= $plan['cpu_percent'] ?>% CPU •
                                    <?= round($plan['disk_mb'] / 1024, 1) ?> GB SSD
                                </div>

                                <div class="flex flex-wrap gap-1 mb-3">
                                    <?php foreach ($languages as $lang): ?>
                                        <span class="inline-block px-2 py-0.5 bg-gray-100 text-gray-700 rounded text-xs">
                                            <?= ucfirst($lang) ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>

                                <ul class="text-sm text-gray-600 space-y-1">
                                    <?php foreach (array_slice($features, 0, 3) as $feature): ?>
                                        <li><i class="fas fa-check text-green-500 mr-1"></i> <?= htmlspecialchars($feature) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Step 2: Configure Bot -->
            <div class="bg-white rounded-2xl shadow-lg p-6">
                <h2 class="text-xl font-bold text-gray-900 mb-6">
                    <span class="inline-flex items-center justify-center w-8 h-8 bg-indigo-100 text-indigo-600 rounded-full mr-3 text-sm font-bold">2</span>
                    Bot konfigurieren
                </h2>

                <div class="space-y-6">
                    <div>
                        <label for="bot_name" class="block text-sm font-medium text-gray-700 mb-2">Bot Name *</label>
                        <input type="text" id="bot_name" name="bot_name"
                               value="<?= htmlspecialchars($_POST['bot_name'] ?? '') ?>"
                               class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                               placeholder="Mein Discord Bot"
                               required minlength="3" maxlength="50">
                        <p class="text-sm text-gray-500 mt-1">Der Name deines Bot-Servers (3-50 Zeichen)</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Programmiersprache *</label>
                        <div class="grid grid-cols-3 gap-4" id="language-options">
                            <label class="cursor-pointer language-option" data-lang="nodejs">
                                <input type="radio" name="language" value="nodejs" class="sr-only peer" checked>
                                <div class="border-2 rounded-xl p-4 text-center transition-all
                                            peer-checked:border-green-500 peer-checked:bg-green-50
                                            peer-disabled:opacity-50 peer-disabled:cursor-not-allowed
                                            hover:border-gray-300 border-gray-200">
                                    <i class="fab fa-node-js text-4xl text-green-600 mb-2"></i>
                                    <div class="font-medium">Node.js</div>
                                    <div class="text-xs text-gray-500">Discord.js</div>
                                </div>
                            </label>

                            <label class="cursor-pointer language-option" data-lang="python">
                                <input type="radio" name="language" value="python" class="sr-only peer">
                                <div class="border-2 rounded-xl p-4 text-center transition-all
                                            peer-checked:border-yellow-500 peer-checked:bg-yellow-50
                                            peer-disabled:opacity-50 peer-disabled:cursor-not-allowed
                                            hover:border-gray-300 border-gray-200">
                                    <i class="fab fa-python text-4xl text-yellow-600 mb-2"></i>
                                    <div class="font-medium">Python</div>
                                    <div class="text-xs text-gray-500">discord.py</div>
                                </div>
                            </label>

                            <label class="cursor-pointer language-option" data-lang="java">
                                <input type="radio" name="language" value="java" class="sr-only peer">
                                <div class="border-2 rounded-xl p-4 text-center transition-all
                                            peer-checked:border-red-500 peer-checked:bg-red-50
                                            peer-disabled:opacity-50 peer-disabled:cursor-not-allowed
                                            hover:border-gray-300 border-gray-200">
                                    <i class="fab fa-java text-4xl text-red-600 mb-2"></i>
                                    <div class="font-medium">Java</div>
                                    <div class="text-xs text-gray-500">JDA</div>
                                </div>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Step 3: Summary & Checkout -->
            <div class="bg-white rounded-2xl shadow-lg p-6">
                <h2 class="text-xl font-bold text-gray-900 mb-6">
                    <span class="inline-flex items-center justify-center w-8 h-8 bg-indigo-100 text-indigo-600 rounded-full mr-3 text-sm font-bold">3</span>
                    Zusammenfassung
                </h2>

                <div class="bg-gray-50 rounded-xl p-6 mb-6">
                    <div class="flex justify-between items-center mb-4">
                        <span class="text-gray-600">Gewählter Plan:</span>
                        <span class="font-bold" id="summary-plan">-</span>
                    </div>
                    <div class="flex justify-between items-center mb-4">
                        <span class="text-gray-600">Monatliche Kosten:</span>
                        <span class="font-bold text-indigo-600" id="summary-price">-</span>
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-gray-600">Erste Zahlung:</span>
                        <span class="font-bold text-indigo-600" id="summary-first-payment">-</span>
                    </div>
                </div>

                <div class="text-sm text-gray-500 mb-6">
                    <p><i class="fas fa-info-circle mr-1"></i> Das Abonnement verlängert sich automatisch jeden Monat. Du kannst jederzeit kündigen.</p>
                </div>

                <button type="submit"
                        class="w-full py-4 px-6 bg-gradient-to-r from-indigo-600 to-purple-600 text-white font-bold rounded-xl
                               hover:from-indigo-700 hover:to-purple-700 transition-all shadow-lg hover:shadow-xl">
                    <i class="fas fa-shopping-cart mr-2"></i>
                    Jetzt bestellen & bezahlen
                </button>

                <p class="text-center text-sm text-gray-500 mt-4">
                    <i class="fas fa-lock mr-1"></i> Sichere Zahlung über Mollie
                </p>
            </div>
        </form>
    </div>
</div>

<script>
// Plan data
const plans = <?= json_encode($plans) ?>;
let selectedPlanId = null;

// Update summary and language options when plan is selected
document.querySelectorAll('input[name="plan_id"]').forEach(input => {
    input.addEventListener('change', function() {
        selectedPlanId = parseInt(this.value);
        updateSummary();
        updateLanguageOptions();
        updatePlanSelection();
    });

    // Check initial state
    if (input.checked) {
        selectedPlanId = parseInt(input.value);
        updateSummary();
        updateLanguageOptions();
        updatePlanSelection();
    }
});

function updatePlanSelection() {
    document.querySelectorAll('input[name="plan_id"]').forEach(input => {
        const circle = input.closest('label').querySelector('.plan-radio-circle');
        if (input.checked) {
            circle.classList.add('bg-indigo-500', 'border-indigo-500');
            circle.classList.remove('border-gray-300');
        } else {
            circle.classList.remove('bg-indigo-500', 'border-indigo-500');
            circle.classList.add('border-gray-300');
        }
    });
}

function updateSummary() {
    const plan = plans.find(p => p.id === selectedPlanId);
    if (plan) {
        document.getElementById('summary-plan').textContent = plan.name;
        document.getElementById('summary-price').textContent = parseFloat(plan.monthly_price).toFixed(2).replace('.', ',') + ' €';
        document.getElementById('summary-first-payment').textContent = parseFloat(plan.monthly_price).toFixed(2).replace('.', ',') + ' €';
    }
}

function updateLanguageOptions() {
    const plan = plans.find(p => p.id === selectedPlanId);
    if (!plan) return;

    const supportedLanguages = JSON.parse(plan.supported_languages || '[]');

    document.querySelectorAll('.language-option').forEach(option => {
        const lang = option.dataset.lang;
        const input = option.querySelector('input');

        if (supportedLanguages.includes(lang)) {
            input.disabled = false;
            option.classList.remove('opacity-50', 'pointer-events-none');
        } else {
            input.disabled = true;
            input.checked = false;
            option.classList.add('opacity-50', 'pointer-events-none');
        }
    });

    // Select first available language if current is disabled
    const currentSelected = document.querySelector('input[name="language"]:checked');
    if (!currentSelected || currentSelected.disabled) {
        const firstAvailable = document.querySelector('input[name="language"]:not(:disabled)');
        if (firstAvailable) {
            firstAvailable.checked = true;
        }
    }
}

// Initial update
updateSummary();
updateLanguageOptions();
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';
?>
<?php
$hideFooterCta = true; // Redesign: kein Kontakt-Band auf Formularseiten
/**
 * Domain Checkout Page
 *
 * Handles domain order checkout with contact details and payment
 */

if (!isLoggedIn()) {
    header('Location: /login?redirect=' . urlencode($_SERVER['REQUEST_URI']));
    exit;
}

$pageTitle = 'Domain Checkout - Dohmeyer Systems';
$pageDescription = 'Schließen Sie Ihre Domain-Bestellung ab';

$db = getDB();
$error = '';
$success = '';

// Get order ID from URL
$orderId = intval($_GET['order'] ?? 0);

if (!$orderId) {
    header('Location: /domains');
    exit;
}

// Get domain order - TLD can be in tld column or via tld_id join
$domainOrder = null;
try {
    $domainOrder = $db->fetch("
        SELECT do.*, COALESCE(do.tld, dt.tld) as tld
        FROM domain_orders do
        LEFT JOIN domain_tlds dt ON do.tld_id = dt.id
        WHERE do.id = ? AND do.user_id = ?
    ", [$orderId, $_SESSION['user_id']]);
} catch (Exception $e) {
    error_log("Domain order lookup error: " . $e->getMessage());
}

if (!$domainOrder) {
    header('Location: /domains');
    exit;
}

// Check if order is already paid/completed
if (in_array($domainOrder['status'], ['active', 'completed', 'processing'])) {
    header('Location: /dashboard/domains');
    exit;
}

$fullDomain = $domainOrder['domain_name'] . $domainOrder['tld'];
$isTransfer = $domainOrder['order_type'] === 'transfer';

// Get user info for pre-filling
$user = $db->fetch("SELECT * FROM users WHERE id = ?", [$_SESSION['user_id']]);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'checkout') {
        // Validate contact details
        $contact = [
            'company' => trim($_POST['company'] ?? ''),
            'firstname' => trim($_POST['firstname'] ?? ''),
            'lastname' => trim($_POST['lastname'] ?? ''),
            'street' => trim($_POST['street'] ?? ''),
            'number' => trim($_POST['number'] ?? ''),
            'postcode' => trim($_POST['postcode'] ?? ''),
            'city' => trim($_POST['city'] ?? ''),
            'state' => trim($_POST['state'] ?? ''),
            'country' => trim($_POST['country'] ?? 'DE'),
            'email' => trim($_POST['email'] ?? ''),
            'phone' => trim($_POST['phone'] ?? '')
        ];

        $authCode = trim($_POST['auth_code'] ?? $domainOrder['auth_code'] ?? '');

        // Validate required fields
        $requiredFields = ['firstname', 'lastname', 'street', 'number', 'postcode', 'city', 'country', 'email', 'phone'];
        $missingFields = [];
        foreach ($requiredFields as $field) {
            if (empty($contact[$field])) {
                $missingFields[] = $field;
            }
        }

        if ($isTransfer && empty($authCode)) {
            $missingFields[] = 'auth_code';
        }

        if (!empty($missingFields)) {
            $error = 'Bitte füllen Sie alle Pflichtfelder aus.';
        } elseif (!filter_var($contact['email'], FILTER_VALIDATE_EMAIL)) {
            $error = 'Bitte geben Sie eine gültige E-Mail-Adresse ein.';
        } elseif (!isset($_POST['tos']) || $_POST['tos'] !== '1') {
            $error = 'Bitte akzeptieren Sie die AGB und das Widerrufsrecht.';
        } else {
            // Save contact details to order
            try {
                $db->execute("
                    UPDATE domain_orders
                    SET contact_data = ?, auth_code = ?, updated_at = NOW()
                    WHERE id = ?
                ", [json_encode($contact), $authCode ?: null, $orderId]);

                // Zahlung über Stripe Checkout
                require_once __DIR__ . '/../includes/payment-handlers.php';
                $totalAmount = floatval($domainOrder['total_amount']);
                $label = 'Domain: ' . $fullDomain . ' (' . ($isTransfer ? 'Transfer' : 'Registrierung') . ')';
                $checkout = stripeCheckoutPayment([
                    'amount'              => $totalAmount,
                    'name'                => $label,
                    'payment_description' => $label,
                    'metadata'            => [
                        'type'            => 'domain_order',
                        'domain_order_id' => $orderId,
                        'domain'          => $fullDomain,
                        'order_type'      => $domainOrder['order_type'],
                        'user_id'         => $_SESSION['user_id'],
                    ],
                    'customer'    => stripeCustomerForUser($_SESSION['user_id']),
                    'success_url' => stripeReturnUrl('/domain-checkout', ['order' => $orderId, 'payment' => 'complete']),
                    'cancel_url'  => SITE_URL . '/domain-checkout?order=' . urlencode((string) $orderId) . '&payment=cancelled',
                    'reference'   => 'domain-' . $orderId,
                ]);
                if (!$checkout['success']) {
                    error_log("Stripe checkout for domain order $orderId failed: " . $checkout['error']);
                    throw new Exception('Zahlung konnte nicht erstellt werden');
                }

                $db->execute("
                    UPDATE domain_orders
                    SET stripe_session_id = ?, status = 'payment_pending', updated_at = NOW()
                    WHERE id = ?
                ", [$checkout['id'], $orderId]);

                header('Location: ' . $checkout['url']);
                exit;

            } catch (Exception $e) {
                error_log("Domain checkout error: " . $e->getMessage());
                $error = 'Fehler bei der Zahlungsverarbeitung. Bitte versuchen Sie es erneut.';
            }
        }
    }
}

// Handle payment return
if (isset($_GET['payment']) && $_GET['payment'] === 'complete') {
    // Stand bei Stripe prüfen; bezahlt startet derselbe Handler wie der Webhook die Registrierung
    try {
        require_once __DIR__ . '/../includes/payment-handlers.php';
        $state = paymentCheckReturn($_GET['session_id'] ?? null, 'domain_order', 'domain_order_id', (string) $orderId);
        if ($state === 'paid') {
            $success = 'Zahlung erfolgreich! Ihre Domain wird jetzt registriert.';
        } elseif ($state === 'failed') {
            $error = 'Zahlung fehlgeschlagen oder abgebrochen. Bitte versuchen Sie es erneut.';
            $db->execute("UPDATE domain_orders SET status = 'pending', stripe_session_id = NULL WHERE id = ? AND status IN ('payment_pending', 'payment_failed')",
                [$orderId]);
        } elseif ($state !== 'unknown') {
            $success = 'Zahlung wird verarbeitet. Sie erhalten eine Bestätigung per E-Mail.';
        }
    } catch (Exception $e) {
        error_log("Payment check error: " . $e->getMessage());
    }

    // Reload order data
    $domainOrder = $db->fetch("
        SELECT do.*, COALESCE(do.tld, dt.tld) as tld
        FROM domain_orders do
        LEFT JOIN domain_tlds dt ON do.tld_id = dt.id
        WHERE do.id = ? AND do.user_id = ?
    ", [$orderId, $_SESSION['user_id']]);
}

// Pre-fill contact data if available
$contactData = [];
if (!empty($domainOrder['contact_data'])) {
    $contactData = json_decode($domainOrder['contact_data'], true) ?: [];
}

ob_start();
?>

<div class="min-h-screen bg-gray-50 py-8">
    <div class="max-w-4xl mx-auto px-4">
        <!-- Header -->
        <div class="mb-8">
            <a href="/domains" class="text-blue-600 hover:text-blue-700 flex items-center mb-4">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                Zurück zur Domain-Suche
            </a>
            <h1 class="text-3xl font-bold text-gray-900">Domain Checkout</h1>
        </div>

        <?php if ($error): ?>
            <div class="mb-6 bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="mb-6 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg">
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <?php if ($domainOrder['status'] === 'processing' || $domainOrder['status'] === 'active'): ?>
            <!-- Order complete -->
            <div class="bg-white rounded-xl shadow-lg p-8 text-center">
                <div class="w-20 h-20 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
                    <span class="text-green-600 text-4xl">✓</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900 mb-2">Bestellung erfolgreich!</h2>
                <p class="text-gray-600 mb-6">
                    Ihre Domain <strong><?php echo htmlspecialchars($fullDomain); ?></strong> wird jetzt <?php echo $isTransfer ? 'transferiert' : 'registriert'; ?>.
                    Sie erhalten eine Bestätigung per E-Mail.
                </p>
                <a href="/dashboard/domains" class="inline-flex items-center px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-semibold">
                    Zu meinen Domains
                </a>
            </div>
        <?php else: ?>
            <div class="grid md:grid-cols-3 gap-8">
                <!-- Order Form -->
                <div class="md:col-span-2">
                    <form method="POST" class="space-y-6">
                        <input type="hidden" name="action" value="checkout">

                        <!-- Domain Info Card -->
                        <div class="bg-gradient-to-r from-blue-600 to-blue-700 rounded-xl p-6 text-white">
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="text-blue-100 text-sm mb-1"><?php echo $isTransfer ? 'Domain Transfer' : 'Neue Domain'; ?></p>
                                    <p class="text-2xl font-bold"><?php echo htmlspecialchars($fullDomain); ?></p>
                                </div>
                                <div class="text-right">
                                    <p class="text-blue-100 text-sm"><?php echo $domainOrder['years']; ?> Jahr(e)</p>
                                    <p class="text-2xl font-bold"><?php echo number_format($domainOrder['total_amount'], 2, ',', '.'); ?> €</p>
                                </div>
                            </div>
                        </div>

                        <?php if ($isTransfer): ?>
                            <!-- Auth Code for Transfer -->
                            <div class="bg-white rounded-xl shadow-lg p-6">
                                <h2 class="text-lg font-bold text-gray-900 mb-4">
                                    <span class="mr-2">🔑</span> Auth-Code
                                </h2>
                                <p class="text-gray-600 text-sm mb-4">
                                    Für den Transfer benötigen Sie den Auth-Code (EPP-Code) von Ihrem aktuellen Provider.
                                </p>
                                <input type="text" name="auth_code" id="auth_code"
                                       value="<?php echo htmlspecialchars($domainOrder['auth_code'] ?? ''); ?>"
                                       placeholder="Auth-Code eingeben"
                                       class="w-full px-4 py-3 border-2 border-gray-300 rounded-lg focus:border-blue-500 focus:ring-2 focus:ring-blue-200"
                                       required>
                            </div>
                        <?php endif; ?>

                        <!-- Contact Details -->
                        <div class="bg-white rounded-xl shadow-lg p-6">
                            <h2 class="text-lg font-bold text-gray-900 mb-4">
                                <span class="mr-2">👤</span> Inhaberdaten
                            </h2>
                            <p class="text-gray-600 text-sm mb-6">
                                Diese Daten werden als Domain-Inhaber (Registrant) eingetragen.
                            </p>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div class="md:col-span-2">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Firma (optional)</label>
                                    <input type="text" name="company"
                                           value="<?php echo htmlspecialchars($contactData['company'] ?? ''); ?>"
                                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Vorname *</label>
                                    <input type="text" name="firstname" required
                                           value="<?php echo htmlspecialchars($contactData['firstname'] ?? $user['first_name'] ?? ''); ?>"
                                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Nachname *</label>
                                    <input type="text" name="lastname" required
                                           value="<?php echo htmlspecialchars($contactData['lastname'] ?? $user['last_name'] ?? ''); ?>"
                                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                </div>

                                <div class="md:col-span-2 grid grid-cols-3 gap-4">
                                    <div class="col-span-2">
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Straße *</label>
                                        <input type="text" name="street" required
                                               value="<?php echo htmlspecialchars($contactData['street'] ?? ''); ?>"
                                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Hausnr. *</label>
                                        <input type="text" name="number" required
                                               value="<?php echo htmlspecialchars($contactData['number'] ?? ''); ?>"
                                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">PLZ *</label>
                                    <input type="text" name="postcode" required
                                           value="<?php echo htmlspecialchars($contactData['postcode'] ?? ''); ?>"
                                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Stadt *</label>
                                    <input type="text" name="city" required
                                           value="<?php echo htmlspecialchars($contactData['city'] ?? ''); ?>"
                                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Bundesland</label>
                                    <input type="text" name="state"
                                           value="<?php echo htmlspecialchars($contactData['state'] ?? ''); ?>"
                                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Land *</label>
                                    <select name="country" required
                                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                        <option value="DE" <?php echo ($contactData['country'] ?? 'DE') === 'DE' ? 'selected' : ''; ?>>Deutschland</option>
                                        <option value="AT" <?php echo ($contactData['country'] ?? '') === 'AT' ? 'selected' : ''; ?>>Österreich</option>
                                        <option value="CH" <?php echo ($contactData['country'] ?? '') === 'CH' ? 'selected' : ''; ?>>Schweiz</option>
                                        <option value="LU" <?php echo ($contactData['country'] ?? '') === 'LU' ? 'selected' : ''; ?>>Luxemburg</option>										
                                        <option value="NL" <?php echo ($contactData['country'] ?? '') === 'NL' ? 'selected' : ''; ?>>Niederlande</option>
                                        <option value="BE" <?php echo ($contactData['country'] ?? '') === 'BE' ? 'selected' : ''; ?>>Belgien</option>
                                        <option value="FR" <?php echo ($contactData['country'] ?? '') === 'FR' ? 'selected' : ''; ?>>Frankreich</option>
                                        <option value="GB" <?php echo ($contactData['country'] ?? '') === 'GB' ? 'selected' : ''; ?>>Großbritannien</option>
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">E-Mail *</label>
                                    <input type="email" name="email" required
                                           value="<?php echo htmlspecialchars($contactData['email'] ?? $user['email'] ?? ''); ?>"
                                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Telefon *</label>
                                    <input type="tel" name="phone" required placeholder="+49.123456789"
                                           value="<?php echo htmlspecialchars($contactData['phone'] ?? ''); ?>"
                                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                                </div>
                            </div>
                        </div>

                        <!-- Terms & Conditions -->
                        <div class="bg-white rounded-xl shadow-lg p-6">
                            <h2 class="text-lg font-bold text-gray-900 mb-4">
                                <span class="mr-2">📋</span> Rechtliches
                            </h2>
                            <div class="space-y-3">
                                <label class="flex items-start">
                                    <input type="checkbox" name="tos" value="1" required
                                           class="mt-1 mr-3 h-4 w-4 text-blue-600 rounded border-gray-300 focus:ring-blue-500">
                                    <span class="text-sm text-gray-600">
                                        Ich akzeptiere die <a href="/agb" target="_blank" class="text-blue-600 hover:underline">AGB</a>,
                                        die <a href="/datenschutz" target="_blank" class="text-blue-600 hover:underline">Datenschutzerklärung</a>
                                        und das <a href="/widerruf" target="_blank" class="text-blue-600 hover:underline">Widerrufsrecht</a>. *
                                    </span>
                                </label>
                                <label class="flex items-start">
                                    <input type="checkbox" name="cancellation" value="1" required
                                           class="mt-1 mr-3 h-4 w-4 text-blue-600 rounded border-gray-300 focus:ring-blue-500">
                                    <span class="text-sm text-gray-600">
                                        Ich bin damit einverstanden, dass die Domain-Registrierung sofort nach Zahlungseingang beginnt.
                                        Ich verstehe, dass ich mein Widerrufsrecht verliere, sobald die Domain registriert wurde. *
                                    </span>
                                </label>
                            </div>
                        </div>

                        <!-- Submit Button -->
                        <button type="submit"
                                class="w-full py-4 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-xl font-bold text-lg hover:from-green-700 hover:to-green-800 transition shadow-lg">
                            <span class="mr-2">💳</span>
                            Jetzt bezahlen (<?php echo number_format($domainOrder['total_amount'], 2, ',', '.'); ?> €)
                        </button>
                    </form>
                </div>

                <!-- Order Summary -->
                <div>
                    <div class="bg-white rounded-xl shadow-lg p-6 sticky top-8">
                        <h2 class="text-lg font-bold text-gray-900 mb-4">Zusammenfassung</h2>

                        <div class="space-y-4">
                            <div class="flex items-center gap-4 pb-4 border-b">
                                <div class="w-12 h-12 bg-blue-100 rounded-lg flex items-center justify-center">
                                    <span class="text-blue-600 font-bold"><?php echo strtoupper(substr($domainOrder['tld'], 1, 2)); ?></span>
                                </div>
                                <div>
                                    <p class="font-semibold text-gray-900"><?php echo htmlspecialchars($fullDomain); ?></p>
                                    <p class="text-sm text-gray-500"><?php echo $isTransfer ? 'Transfer' : 'Registrierung'; ?></p>
                                </div>
                            </div>

                            <div class="space-y-2 text-sm">
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Laufzeit</span>
                                    <span class="font-medium"><?php echo $domainOrder['years']; ?> Jahr(e)</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Preis pro Jahr</span>
                                    <span class="font-medium"><?php echo number_format($domainOrder['total_amount'] / $domainOrder['years'], 2, ',', '.'); ?> €</span>
                                </div>
                            </div>

                            <div class="pt-4 border-t">
                                <div class="flex justify-between text-lg">
                                    <span class="font-bold text-gray-900">Gesamt</span>
                                    <span class="font-bold text-green-600"><?php echo number_format($domainOrder['total_amount'], 2, ',', '.'); ?> €</span>
                                </div>
                                <p class="text-xs text-gray-500 mt-1"><?php echo htmlspecialchars(priceTaxNote()); ?></p>
                            </div>
                        </div>

                        <!-- Payment Methods -->
                        <div class="mt-6 pt-6 border-t">
                            <p class="text-sm text-gray-600 mb-3">Sichere Zahlung mit:</p>
                            <div class="flex flex-wrap gap-2">
                                <span class="px-2 py-1 bg-gray-100 rounded text-xs text-gray-600">Kreditkarte</span>
                                <span class="px-2 py-1 bg-gray-100 rounded text-xs text-gray-600">PayPal</span>
                                <span class="px-2 py-1 bg-gray-100 rounded text-xs text-gray-600">SEPA</span>
                                <span class="px-2 py-1 bg-gray-100 rounded text-xs text-gray-600">Sofort</span>
                            </div>
                        </div>

                        <!-- Trust Badges -->
                        <div class="mt-6 pt-6 border-t text-center">
                            <div class="flex items-center justify-center gap-4 text-gray-400">
                                <span class="text-2xl">🔒</span>
                                <span class="text-2xl">✓</span>
                                <span class="text-2xl">🛡️</span>
                            </div>
                            <p class="text-xs text-gray-500 mt-2">SSL-verschlüsselt & sicher</p>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';
?>
<?php
$hideFooterCta = true; // Redesign: kein Kontakt-Band auf Formularseiten
$orderId = $_GET['order'] ?? '';
$invoiceId = $_GET['invoice'] ?? '';

// Determine checkout mode: order or invoice
$isInvoiceCheckout = !empty($invoiceId);
$order = null;
$invoice = null;
$error = '';
$success = '';

if ($isInvoiceCheckout) {
    // Rechnung aus der Buchhaltung (Haben) bezahlen
    if (!isLoggedIn()) {
        header('Location: /login?redirect=' . urlencode('/checkout?invoice=' . $invoiceId));
        exit;
    }

    try {
        $db = getDB();
        $user = $db->fetch("SELECT id, email, first_name, last_name FROM users WHERE id = ?", [$_SESSION['user_id']]);
        $payable = habenPayableInvoice($invoiceId, $_SESSION['user_id']);

        if (!$payable['ok']) {
            $error = $payable['error'][1];
        } else {
            $habenInvoice = $payable['invoice'];
            $invoice = [
                'id' => $invoiceId,
                'invoice_number' => $habenInvoice['number'] ?? $invoiceId,
                'title' => $habenInvoice['title'] ?? 'Rechnung',
                'total_amount' => $payable['amount'],
                'due_date' => $habenInvoice['due_date'] ?? '',
                'voucher_date' => $habenInvoice['issue_date'] ?? '',
                'status' => HabenService::displayStatus($habenInvoice),
                'user' => $user
            ];
        }
    } catch (Exception $e) {
        error_log('Checkout invoice error: ' . $e->getMessage());
        $error = 'Fehler beim Laden der Rechnung.';
    }
} else {
    // Bestellung bezahlen: nur die eigene, nur in einem zahlbaren Status, zum Angebotspreis
    if (empty($orderId)) {
        header('Location: /order');
        exit;
    }
    if (!isLoggedIn()) {
        header('Location: /login?redirect=' . urlencode('/checkout?order=' . $orderId));
        exit;
    }

    require_once __DIR__ . '/../includes/payment-handlers.php';
    $order = getOrder($orderId) ?: null;
    $orderError = orderCheckoutError($order, $_SESSION['user_id']);
    if ($orderError !== null) {
        $error = $orderError;
        $order = null;
    } else {
        $order['total_amount'] = orderPayAmount($order);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($error)) {
    try {
        require_once __DIR__ . '/../includes/payment-handlers.php';
        if (!stripeConfigured()) {
            throw new Exception('Zahlungssystem nicht konfiguriert');
        }

        if ($isInvoiceCheckout) {
            // Rechnung aus Haben über Stripe bezahlen
            if (!$invoice) {
                throw new Exception('Rechnungsdaten unvollständig');
            }
            $checkout = paymentCheckoutForHabenInvoice($payable, $_SESSION['user_id']);
            if (!$checkout['success']) {
                throw new Exception($checkout['error'] ?? 'Zahlung konnte nicht gestartet werden');
            }
            header('Location: ' . $checkout['url']);
            exit;

        } else {
            // Standard order checkout
            if (!$order || empty($order['email'])) {
                throw new Exception('Bestelldaten unvollständig');
            }

            $db = getDB();
            $checkout = paymentCheckoutForOrder($order);
            if (!$checkout['success']) {
                throw new Exception($checkout['error'] ?? 'Zahlung konnte nicht gestartet werden');
            }

            require_once __DIR__ . '/../includes/EmailService.php';
            $emailService = new EmailService($db->getPDO());

            $userName = $order['first_name'] . ' ' . $order['last_name'];
            $orderDetails = [
                'order_id' => $orderId,
                'service_name' => $order['project_title'],
                'amount' => $order['total_amount'],
                'status' => 'Bestellung erhalten'
            ];

            $userId = $order['user_id'] ?? $orderId;
            $emailService->sendOrderConfirmationEmail($userId, $order['email'], $userName, $orderDetails);

            header('Location: ' . $checkout['url']);
            exit;
        }

    } catch (Exception $e) {
        error_log('Checkout Error: ' . $e->getMessage());
        $error = 'Fehler beim Erstellen der Zahlung: ' . $e->getMessage();
    }
}

$pageTitle = $isInvoiceCheckout ? 'Rechnung bezahlen - Dohmeyer Systems' : 'Checkout - Dohmeyer Systems';
$pageDescription = $isInvoiceCheckout
    ? 'Bezahlen Sie Ihre Rechnung sicher mit Stripe.'
    : 'Schließen Sie Ihre Bestellung ab und bezahlen Sie sicher mit Stripe.';

// Determine the display amount
$displayAmount = $isInvoiceCheckout ? ($invoice['total_amount'] ?? 0) : ($order['total_amount'] ?? 0);

ob_start();
?>

<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="mb-8">
        <?php if ($isInvoiceCheckout): ?>
            <h1 class="text-3xl font-bold text-gray-900">Rechnung bezahlen</h1>
            <p class="text-gray-600">Überprüfen Sie die Rechnungsdetails und schließen Sie die Zahlung ab</p>
        <?php else: ?>
            <h1 class="text-3xl font-bold text-gray-900">Checkout</h1>
            <p class="text-gray-600">Überprüfen Sie Ihre Bestellung und schließen Sie den Kauf ab</p>
        <?php endif; ?>
    </div>

    <?php if ($error): ?>
        <div class="mb-6 rounded-md bg-red-50 p-4">
            <div class="flex">
                <svg class="h-5 w-5 text-red-400 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                <div class="text-sm text-red-800"><?php echo htmlspecialchars($error); ?></div>
            </div>
        </div>
        <div class="text-center">
            <a href="<?php echo $isInvoiceCheckout ? '/dashboard/invoices' : '/dashboard/orders'; ?>" class="text-primary-600 hover:text-primary-500 text-sm font-medium">
                <?php echo $isInvoiceCheckout ? '← Zurück zu Rechnungen' : '← Zurück zu meinen Anfragen'; ?>
            </a>
        </div>
    <?php elseif ($isInvoiceCheckout && $invoice): ?>
        <!-- Invoice Checkout -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <div class="lg:col-span-2">
                <div class="bg-white shadow rounded-lg p-6 mb-6">
                    <div class="flex items-center mb-4">
                        <svg class="w-6 h-6 text-blue-600 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        <h2 class="text-xl font-semibold text-gray-900">Rechnungsdetails</h2>
                    </div>

                    <div class="border-b border-gray-200 pb-4 mb-4">
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <p class="text-sm text-gray-500">Rechnungsnummer</p>
                                <p class="font-medium text-gray-900"><?php echo htmlspecialchars($invoice['invoice_number']); ?></p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500">Titel</p>
                                <p class="font-medium text-gray-900"><?php echo htmlspecialchars($invoice['title']); ?></p>
                            </div>
                            <?php if (!empty($invoice['voucher_date'])): ?>
                            <div>
                                <p class="text-sm text-gray-500">Rechnungsdatum</p>
                                <p class="font-medium text-gray-900"><?php echo date('d.m.Y', strtotime($invoice['voucher_date'])); ?></p>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($invoice['due_date'])): ?>
                            <div>
                                <p class="text-sm text-gray-500">Fällig am</p>
                                <p class="font-medium <?php echo $invoice['status'] === 'overdue' ? 'text-red-600' : 'text-gray-900'; ?>">
                                    <?php echo date('d.m.Y', strtotime($invoice['due_date'])); ?>
                                    <?php if ($invoice['status'] === 'overdue'): ?>
                                        <span class="text-xs text-red-600 ml-1">(Überfällig)</span>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="flex justify-between items-center text-lg font-semibold">
                        <span>Rechnungsbetrag:</span>
                        <span class="text-primary-600"><?php echo formatPrice($invoice['total_amount']); ?></span>
                    </div>
                </div>

                <!-- User Info -->
                <div class="bg-white shadow rounded-lg p-6">
                    <h2 class="text-xl font-semibold text-gray-900 mb-4">Ihre Daten</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                        <div>
                            <span class="font-medium text-gray-700">Name:</span>
                            <span class="text-gray-900"><?php echo htmlspecialchars($invoice['user']['first_name'] . ' ' . $invoice['user']['last_name']); ?></span>
                        </div>
                        <div>
                            <span class="font-medium text-gray-700">E-Mail:</span>
                            <span class="text-gray-900"><?php echo htmlspecialchars($invoice['user']['email']); ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Payment Section -->
            <div class="lg:col-span-1">
                <div class="bg-white shadow rounded-lg p-6 sticky top-8">
                    <h2 class="text-xl font-semibold text-gray-900 mb-4">Zahlung</h2>

                    <div class="mb-6">
                        <div class="flex justify-between items-center py-2">
                            <span class="text-gray-600">Rechnungsbetrag:</span>
                            <span class="font-medium"><?php echo formatPrice($invoice['total_amount']); ?></span>
                        </div>
                        <div class="flex justify-between items-center py-2 border-t border-gray-200">
                            <span class="font-semibold text-gray-900">Gesamt:</span>
                            <span class="font-bold text-lg text-primary-600"><?php echo formatPrice($invoice['total_amount']); ?></span>
                        </div>
                    </div>

                    <!-- Payment Methods Info -->
                    <div class="mb-6">
                        <h3 class="font-medium text-gray-900 mb-3">Verfügbare Zahlungsmethoden:</h3>
                        <div class="space-y-2 text-sm text-gray-600">
                            <div class="flex items-center">
                                <svg class="w-4 h-4 mr-2 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                </svg>
                                Kreditkarte (Visa, Mastercard)
                            </div>
                            <div class="flex items-center">
                                <svg class="w-4 h-4 mr-2 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                </svg>
                                PayPal
                            </div>
                            <div class="flex items-center">
                                <svg class="w-4 h-4 mr-2 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                </svg>
                                SEPA Lastschrift
                            </div>
                            <div class="flex items-center">
                                <svg class="w-4 h-4 mr-2 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                </svg>
                                Klarna
                            </div>
                            <p class="text-xs text-gray-500 pt-1">Welche Zahlungsarten angeboten werden, zeigt die nächste Seite von Stripe.</p>
                        </div>
                    </div>

                    <form method="POST">
                        <button type="submit"
                                class="w-full bg-green-600 text-white py-3 px-4 rounded-lg font-semibold hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-green-500 transition-colors">
                            <svg class="w-5 h-5 inline mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                            </svg>
                            Jetzt bezahlen
                        </button>
                    </form>

                    <div class="mt-4 text-center">
                        <p class="text-xs text-gray-500">
                            Sichere Zahlung über
                            <a href="https://stripe.com/de" target="_blank" rel="noopener" class="text-primary-600 hover:text-primary-500">Stripe</a>
                        </p>
                    </div>

                    <!-- Security Info -->
                    <div class="mt-6 p-3 bg-gray-50 rounded-lg">
                        <div class="flex items-start">
                            <svg class="w-5 h-5 text-green-500 mr-2 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path>
                            </svg>
                            <div>
                                <h4 class="text-sm font-medium text-gray-900">Sicher & Verschlüsselt</h4>
                                <p class="text-xs text-gray-600 mt-1">
                                    Ihre Zahlungsdaten werden sicher über SSL verschlüsselt übertragen.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Back Button -->
        <div class="mt-8 text-center">
            <a href="/dashboard/invoices" class="text-primary-600 hover:text-primary-500 text-sm font-medium">
                ← Zurück zu Rechnungen
            </a>
        </div>

    <?php elseif ($order): ?>
        <!-- Standard Order Checkout -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <div class="lg:col-span-2">
                <div class="bg-white shadow rounded-lg p-6 mb-6">
                    <h2 class="text-xl font-semibold text-gray-900 mb-4">Bestellübersicht</h2>

                    <div class="border-b border-gray-200 pb-4 mb-4">
                        <h3 class="font-medium text-gray-900"><?php echo htmlspecialchars($order['project_title']); ?></h3>
                        <p class="text-gray-600"><?php echo htmlspecialchars($order['service_name'] ?? 'Service'); ?></p>
                        <p class="text-sm text-gray-500"><?php echo htmlspecialchars($order['service_category'] ?? ''); ?></p>
                    </div>

                    <div class="flex justify-between items-center text-lg font-semibold">
                        <span>Gesamtbetrag:</span>
                        <span class="text-primary-600"><?php echo formatPrice($order['total_amount']); ?></span>
                    </div>
                </div>

                <!-- Billing Information -->
                <div class="bg-white shadow rounded-lg p-6">
                    <h2 class="text-xl font-semibold text-gray-900 mb-4">Rechnungsadresse</h2>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                        <div>
                            <span class="font-medium text-gray-700">Name:</span>
                            <span class="text-gray-900"><?php echo htmlspecialchars($order['first_name'] . ' ' . $order['last_name']); ?></span>
                        </div>

                        <?php if (!empty($order['company'])): ?>
                            <div>
                                <span class="font-medium text-gray-700">Firma:</span>
                                <span class="text-gray-900"><?php echo htmlspecialchars($order['company']); ?></span>
                            </div>
                        <?php endif; ?>

                        <div class="md:col-span-2">
                            <span class="font-medium text-gray-700">E-Mail:</span>
                            <span class="text-gray-900"><?php echo htmlspecialchars($order['email']); ?></span>
                        </div>

                        <div class="md:col-span-2">
                            <span class="font-medium text-gray-700">Adresse:</span>
                            <span class="text-gray-900">
                                <?php echo htmlspecialchars($order['street']); ?><br>
                                <?php echo htmlspecialchars($order['zip'] . ' ' . $order['city']); ?><br>
                                <?php echo htmlspecialchars($order['country']); ?>
                            </span>
                        </div>

                        <?php if (!empty($order['phone'])): ?>
                            <div>
                                <span class="font-medium text-gray-700">Telefon:</span>
                                <span class="text-gray-900"><?php echo htmlspecialchars($order['phone']); ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Payment Section -->
            <div class="lg:col-span-1">
                <div class="bg-white shadow rounded-lg p-6 sticky top-8">
                    <h2 class="text-xl font-semibold text-gray-900 mb-4">Zahlung</h2>

                    <div class="mb-6">
                        <div class="flex justify-between items-center py-2">
                            <span class="text-gray-600">Projektsumme:</span>
                            <span class="font-medium"><?php echo formatPrice($order['total_amount']); ?></span>
                        </div>
                        <div class="flex justify-between items-center py-2 border-t border-gray-200">
                            <span class="font-semibold text-gray-900">Gesamt:</span>
                            <span class="font-bold text-lg text-primary-600"><?php echo formatPrice($order['total_amount']); ?></span>
                        </div>
                    </div>

                    <!-- Payment Methods Info -->
                    <div class="mb-6">
                        <h3 class="font-medium text-gray-900 mb-3">Verfügbare Zahlungsmethoden:</h3>
                        <div class="space-y-2 text-sm text-gray-600">
                            <div class="flex items-center">
                                <svg class="w-4 h-4 mr-2 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                </svg>
                                Kreditkarte (Visa, Mastercard)
                            </div>
                            <div class="flex items-center">
                                <svg class="w-4 h-4 mr-2 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                </svg>
                                PayPal
                            </div>
                            <div class="flex items-center">
                                <svg class="w-4 h-4 mr-2 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                </svg>
                                SEPA Lastschrift
                            </div>
                            <div class="flex items-center">
                                <svg class="w-4 h-4 mr-2 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                </svg>
                                Klarna
                            </div>
                            <p class="text-xs text-gray-500 pt-1">Welche Zahlungsarten angeboten werden, zeigt die nächste Seite von Stripe.</p>
                        </div>
                    </div>

                    <form method="POST">
                        <button type="submit"
                                class="w-full bg-primary-600 text-white py-3 px-4 rounded-lg font-semibold hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 transition-colors">
                            Zur sicheren Zahlung
                        </button>
                    </form>

                    <div class="mt-4 text-center">
                        <p class="text-xs text-gray-500">
                            Sichere Zahlung über
                            <a href="https://stripe.com/de" target="_blank" rel="noopener" class="text-primary-600 hover:text-primary-500">Stripe</a>
                        </p>
                    </div>

                    <!-- Security Info -->
                    <div class="mt-6 p-3 bg-gray-50 rounded-lg">
                        <div class="flex items-start">
                            <svg class="w-5 h-5 text-green-500 mr-2 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path>
                            </svg>
                            <div>
                                <h4 class="text-sm font-medium text-gray-900">Sicher & Verschlüsselt</h4>
                                <p class="text-xs text-gray-600 mt-1">
                                    Ihre Zahlungsdaten werden sicher über SSL verschlüsselt übertragen.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Back Button -->
        <div class="mt-8 text-center">
            <a href="/order" class="text-primary-600 hover:text-primary-500 text-sm font-medium">
                ← Zurück zur Bestellung
            </a>
        </div>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
$navCta = 'ghost';   // eigene verbindliche Aktion: Bezahlen
include __DIR__ . '/../templates/layout.php';
?>
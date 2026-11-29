<?php
require_once __DIR__ . '/../includes/functions.php';

$error = '';
$success = '';
$order = null;

// Get order by token or order_id
$orderToken = $_GET['token'] ?? '';
$orderId = $_GET['order'] ?? '';

if (empty($orderToken) && empty($orderId)) {
    $error = 'Ungültiger Link.';
} else {
    $db = getDB();

    // Try to find order
    if (!empty($orderToken)) {
        // In a real implementation, you would use a secure token system
        // For now, we'll use order_id as token
        $order = $db->fetch(
            "SELECT o.*, s.name as service_name, s.description as service_description,
                    ci.first_name, ci.last_name, ci.email, ci.company
             FROM orders o
             LEFT JOIN services s ON o.service_id = s.id
             LEFT JOIN customer_info ci ON o.id = ci.order_id
             WHERE o.order_id = ? AND o.status = 'quote_sent'",
            [$orderToken]
        );
    } elseif (!empty($orderId)) {
        $order = $db->fetch(
            "SELECT o.*, s.name as service_name, s.description as service_description,
                    ci.first_name, ci.last_name, ci.email, ci.company
             FROM orders o
             LEFT JOIN services s ON o.service_id = s.id
             LEFT JOIN customer_info ci ON o.id = ci.order_id
             WHERE o.id = ? AND o.status = 'quote_sent'",
            [$orderId]
        );
    }

    if (!$order) {
        $error = 'Angebot nicht gefunden oder bereits akzeptiert.';
    }
}

// Handle quote acceptance
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accept_quote']) && $order) {
    try {
        $result = acceptQuoteAndCreateInvoice($order['id']);

        if ($result['success']) {
            $success = 'Vielen Dank! Ihr Angebot wurde akzeptiert. Die Rechnung wurde erstellt und an Ihre E-Mail-Adresse versendet.';
            $order = null; // Clear order to hide accept button
        }
    } catch (Exception $e) {
        $error = 'Fehler beim Akzeptieren des Angebots: ' . $e->getMessage();
    }
}

$pageTitle = 'Angebot akzeptieren - Dohmeyer Systems';
$pageDescription = 'Akzeptieren Sie Ihr Angebot und erhalten Sie Ihre Rechnung.';

ob_start();
?>

<div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="mb-8">
        <h1 class="text-3xl font-bold text-gray-900">Angebot akzeptieren</h1>
        <p class="text-gray-600 mt-2">Prüfen Sie Ihr Angebot und akzeptieren Sie es, um fortzufahren.</p>
    </div>

    <?php if ($error): ?>
        <div class="mb-6 rounded-md bg-red-50 p-4">
            <div class="flex">
                <div class="flex-shrink-0">
                    <svg class="h-5 w-5 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="ml-3">
                    <p class="text-sm text-red-800"><?php echo htmlspecialchars($error); ?></p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="mb-6 rounded-md bg-green-50 p-4">
            <div class="flex">
                <div class="flex-shrink-0">
                    <svg class="h-5 w-5 text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="ml-3">
                    <p class="text-sm text-green-800"><?php echo htmlspecialchars($success); ?></p>
                </div>
            </div>
        </div>

        <div class="bg-white shadow rounded-lg p-6 text-center">
            <svg class="mx-auto h-12 w-12 text-green-400 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
            </svg>
            <h3 class="text-lg font-medium text-gray-900 mb-2">Angebot erfolgreich akzeptiert!</h3>
            <p class="text-gray-600 mb-4">Ihre Rechnung wurde erstellt und per E-Mail versendet.</p>
            <a href="/" class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-primary-600 hover:bg-primary-700">
                Zurück zur Startseite
            </a>
        </div>
    <?php elseif ($order): ?>
        <div class="bg-white shadow rounded-lg overflow-hidden">
            <div class="px-6 py-4 bg-gray-50 border-b border-gray-200">
                <h2 class="text-xl font-semibold text-gray-900">Ihr Angebot</h2>
            </div>

            <div class="px-6 py-6 space-y-6">
                <div>
                    <h3 class="text-sm font-medium text-gray-500">Projekttitel</h3>
                    <p class="mt-1 text-lg font-semibold text-gray-900"><?php echo htmlspecialchars($order['project_title']); ?></p>
                </div>

                <div>
                    <h3 class="text-sm font-medium text-gray-500">Service</h3>
                    <p class="mt-1 text-base text-gray-900"><?php echo htmlspecialchars($order['service_name']); ?></p>
                </div>

                <?php if ($order['service_description']): ?>
                    <div>
                        <h3 class="text-sm font-medium text-gray-500">Beschreibung</h3>
                        <p class="mt-1 text-base text-gray-900"><?php echo htmlspecialchars($order['service_description']); ?></p>
                    </div>
                <?php endif; ?>

                <div class="border-t border-gray-200 pt-6">
                    <div class="flex justify-between items-center">
                        <span class="text-lg font-medium text-gray-900">Angebotspreis</span>
                        <span class="text-3xl font-bold text-primary-600"><?php echo formatPrice($order['quoted_amount']); ?></span>
                    </div>
                    <p class="text-sm text-gray-500 mt-2">inkl. 19% MwSt.</p>
                </div>

                <div class="bg-blue-50 border border-blue-200 rounded-md p-4">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <svg class="h-5 w-5 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                        </div>
                        <div class="ml-3">
                            <h3 class="text-sm font-medium text-blue-800">Zahlungsbedingungen</h3>
                            <p class="mt-2 text-sm text-blue-700">
                                Nach Akzeptierung des Angebots erhalten Sie eine Rechnung mit einem Zahlungsziel von 14 Tagen.
                            </p>
                        </div>
                    </div>
                </div>

                <form method="POST" class="border-t border-gray-200 pt-6">
                    <div class="flex items-start mb-4">
                        <input type="checkbox" id="terms" name="terms" required
                               class="h-4 w-4 text-primary-600 focus:ring-primary-500 border-gray-300 rounded mt-1">
                        <label for="terms" class="ml-3 text-sm text-gray-700">
                            Ich akzeptiere das Angebot und bestätige die Auftragserteilung. Mir ist bewusst, dass nach Akzeptierung eine verbindliche Rechnung erstellt wird.
                        </label>
                    </div>

                    <div class="flex justify-end space-x-4">
                        <a href="/" class="px-6 py-3 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50">
                            Abbrechen
                        </a>
                        <button type="submit" name="accept_quote" value="1"
                                class="px-6 py-3 bg-primary-600 text-white rounded-md hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500">
                            Angebot akzeptieren
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';
?>
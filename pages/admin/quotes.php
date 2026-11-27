<?php
require_once __DIR__ . '/../../includes/functions.php';

// Check if user is admin
requireRole('admin');

$db = getDB();

// Handle quote approval and pricing
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $orderId = $_POST['order_id'] ?? null;
    $action = $_POST['action'];

    if ($orderId) {
        try {
            if ($action === 'approve_quote') {
                $quotedAmount = floatval($_POST['quoted_amount'] ?? 0);

                if ($quotedAmount <= 0) {
                    $error = 'Bitte geben Sie einen gültigen Preis ein.';
                } else {
                    // First, save the quoted amount (but NOT the status yet)
                    $db->execute(
                        "UPDATE orders SET quoted_amount = ?, updated_at = NOW() WHERE id = ?",
                        [$quotedAmount, $orderId]
                    );

                    // Get order details
                    $order = $db->fetch(
                        "SELECT o.*, s.name as service_name, s.description as service_description,
                                ci.first_name, ci.last_name, ci.email, ci.company, ci.street, ci.city, ci.zip, ci.country, ci.phone,
                                u.lexware_contact_id
                         FROM orders o
                         LEFT JOIN services s ON o.service_id = s.id
                         LEFT JOIN customer_info ci ON o.id = ci.order_id
                         LEFT JOIN users u ON o.user_id = u.id
                         WHERE o.id = ?",
                        [$orderId]
                    );

                    if ($order) {
                        // Create quotation in Lexware Office if configured
                        $lexwareQuotationId = null;
                        if (defined('LEXWARE_API_KEY') && !empty(LEXWARE_API_KEY)) {
                            try {
                                require_once __DIR__ . '/../../includes/LexwareService.php';
                                $lexwareService = new LexwareService();

                                $customerInfo = [
                                    'first_name' => $order['first_name'],
                                    'last_name' => $order['last_name'],
                                    'company' => $order['company'] ?? '',
                                    'street' => $order['street'] ?? '',
                                    'zip' => $order['zip'] ?? '',
                                    'city' => $order['city'] ?? '',
                                    'country' => $order['country'] ?? 'DE',
                                    'email' => $order['email'],
                                    'lexware_contact_id' => $order['lexware_contact_id'] ?? ''
                                ];

                                $lexwareResult = $lexwareService->createQuotationFromOrder($order, $customerInfo, $quotedAmount);

                                if ($lexwareResult['success'] && isset($lexwareResult['quotation_id'])) {
                                    $lexwareQuotationId = $lexwareResult['quotation_id'];
                                    error_log("Lexware quotation created: " . $lexwareQuotationId);

                                    // Try to fetch the document link from Lexware
                                    $quotedLink = '/api/lexware-quotation-pdf.php?id=' . urlencode($lexwareQuotationId);
                                    try {
                                        $docLinkResult = $lexwareService->getQuotationDocumentLink($lexwareQuotationId);
                                        if ($docLinkResult['success'] && !empty($docLinkResult['documentLink'])) {
                                            $quotedLink = $docLinkResult['documentLink'];
                                            error_log("Lexware quotation document link retrieved: " . $quotedLink);
                                        } else {
                                            error_log("Lexware quotation document link not available yet, using local API endpoint");
                                        }
                                    } catch (Exception $docEx) {
                                        error_log("Failed to get Lexware quotation document link: " . $docEx->getMessage());
                                    }
                                    error_log("Lexware quotation link stored: " . $quotedLink);
                                } else {
                                    error_log("Lexware quotation creation failed: " . ($lexwareResult['error'] ?? 'Unknown error'));
                                }
                            } catch (Exception $e) {
                                error_log("Lexware quotation creation error: " . $e->getMessage());
                            }
                        }

                        // Update order status to quote_sent (include Lexware quotation ID and document link if created)
                        $quotedLink = $quotedLink ?? null;
                        if ($lexwareQuotationId) {
                            $db->execute(
                                "UPDATE orders SET status = 'quote_sent', quote_sent_at = NOW(), lexware_quotation_id = ?, quoted_link = ?, updated_at = NOW() WHERE id = ?",
                                [$lexwareQuotationId, $quotedLink, $orderId]
                            );
                        } else {
                            $db->execute(
                                "UPDATE orders SET status = 'quote_sent', quote_sent_at = NOW(), updated_at = NOW() WHERE id = ?",
                                [$orderId]
                            );
                        }

                        // Send quote email to customer (with PDF attachment if available)
                        try {
                            require_once __DIR__ . '/../../includes/EmailService.php';
                            $emailService = new EmailService($db->getPDO());

                            $customerName = trim($order['first_name'] . ' ' . $order['last_name']);
                            $quoteDetails = [
                                'project_title' => $order['project_title'],
                                'description' => $order['project_description'] ?? '',
                                'amount' => $quotedAmount
                            ];

                            // Try to download PDF from Lexware if quotation was created
                            $pdfAttachment = null;
                            if ($lexwareQuotationId && isset($lexwareService)) {
                                try {
                                    $pdfResult = $lexwareService->getQuotationPdf($lexwareQuotationId);
                                    if ($pdfResult['success'] && !empty($pdfResult['content'])) {
                                        $pdfAttachment = [
                                            'content' => $pdfResult['content'],
                                            'filename' => $pdfResult['filename'] ?? 'Angebot.pdf',
                                            'type' => 'application/pdf'
                                        ];
                                        error_log("Lexware PDF downloaded successfully: " . ($pdfResult['filename'] ?? 'Angebot.pdf'));
                                    } else {
                                        error_log("Lexware PDF download failed: " . ($pdfResult['error'] ?? 'Unknown error'));
                                    }
                                } catch (Exception $pdfEx) {
                                    error_log("Lexware PDF download exception: " . $pdfEx->getMessage());
                                }
                            }

                            $emailService->sendQuoteEmail($order['user_id'], $order['email'], $customerName, $quoteDetails, $pdfAttachment);
                            $success = 'Angebot wurde erstellt und per E-Mail versendet!';
                            if ($lexwareQuotationId) {
                                $success .= ' (Lexware ID: ' . $lexwareQuotationId . ')';
                                if ($pdfAttachment) {
                                    $success .= ' - PDF angehängt';
                                }
                            }
                        } catch (Exception $e) {
                            error_log('Quote email failed: ' . $e->getMessage());
                            $success = 'Angebot wurde erstellt. E-Mail-Versand fehlgeschlagen.';
                        }
                    }
                }
            } elseif ($action === 'reject_quote') {
                $db->execute(
                    "UPDATE orders SET status = 'quote_rejected', updated_at = NOW() WHERE id = ?",
                    [$orderId]
                );
                $success = 'Anfrage wurde abgelehnt.';
            }
        } catch (Exception $e) {
            $error = 'Fehler: ' . $e->getMessage();
            error_log('Quote approval error: ' . $e->getMessage());
        }
    }
}

// Get all quote requests
$quoteRequests = $db->fetchAll(
    "SELECT o.*, s.name as service_name, s.category as service_category, s.description as service_description,
            ci.first_name, ci.last_name, ci.email, ci.company, ci.phone
     FROM orders o
     LEFT JOIN services s ON o.service_id = s.id
     LEFT JOIN customer_info ci ON o.id = ci.order_id
     WHERE o.status IN ('quote_requested', 'quote_sent', 'quote_rejected')
     ORDER BY o.created_at DESC"
);

$pageTitle = 'Angebotsanfragen - Admin - Dohmeyer Systems';
ob_start();
?>

<div class="container mx-auto px-4 py-8">
    <div class="mb-8">
        <h1 class="text-3xl font-bold text-gray-900">Angebotsanfragen verwalten</h1>
        <p class="text-gray-600 mt-2">Prüfen Sie Anfragen, legen Sie Preise fest und versenden Sie Angebote</p>
    </div>

    <?php if (isset($error)): ?>
        <div class="mb-6 rounded-md bg-red-50 p-4">
            <div class="text-sm text-red-800"><?php echo htmlspecialchars($error); ?></div>
        </div>
    <?php endif; ?>

    <?php if (isset($success)): ?>
        <div class="mb-6 rounded-md bg-green-50 p-4">
            <div class="text-sm text-green-800"><?php echo htmlspecialchars($success); ?></div>
        </div>
    <?php endif; ?>

    <div class="bg-white shadow-md rounded-lg overflow-hidden">
        <div class="px-4 py-5 sm:px-6 bg-gray-50">
            <h3 class="text-lg leading-6 font-medium text-gray-900">
                Angebotsanfragen (<?php echo count($quoteRequests); ?>)
            </h3>
        </div>

        <?php if (empty($quoteRequests)): ?>
            <div class="px-4 py-8 text-center text-gray-500">
                Keine Angebotsanfragen vorhanden
            </div>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Anfrage-ID</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Projekt</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Kunde</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Service</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Budget</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Datum</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($quoteRequests as $quote): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-mono">
                                    <?php echo htmlspecialchars($quote['order_id']); ?>
                                </td>
                                <td class="px-6 py-4 text-sm">
                                    <div class="font-medium text-gray-900"><?php echo htmlspecialchars($quote['project_title']); ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <div class="text-gray-900"><?php echo htmlspecialchars($quote['first_name'] . ' ' . $quote['last_name']); ?></div>
                                    <div class="text-gray-500"><?php echo htmlspecialchars($quote['email']); ?></div>
                                    <?php if ($quote['company']): ?>
                                        <div class="text-gray-500"><?php echo htmlspecialchars($quote['company']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <span class="px-2 py-1 inline-flex text-xs leading-5 font-semibold rounded-full bg-blue-100 text-blue-800">
                                        <?php echo htmlspecialchars($quote['service_name']); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                    <?php echo formatPrice($quote['total_amount']); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php
                                    $statusColors = [
                                        'quote_requested' => 'bg-yellow-100 text-yellow-800',
                                        'quote_sent' => 'bg-blue-100 text-blue-800',
                                        'quote_rejected' => 'bg-red-100 text-red-800'
                                    ];
                                    $statusLabels = [
                                        'quote_requested' => 'Neu',
                                        'quote_sent' => 'Gesendet',
                                        'quote_rejected' => 'Abgelehnt'
                                    ];
                                    $statusColor = $statusColors[$quote['status']] ?? 'bg-gray-100 text-gray-800';
                                    $statusLabel = $statusLabels[$quote['status']] ?? $quote['status'];
                                    ?>
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full <?php echo $statusColor; ?>">
                                        <?php echo htmlspecialchars($statusLabel); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <?php echo date('d.m.Y H:i', strtotime($quote['created_at'])); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <?php if ($quote['status'] === 'quote_requested'): ?>
                                        <button onclick="showQuoteModal(<?php echo htmlspecialchars(json_encode($quote)); ?>)"
                                                class="text-primary-600 hover:text-primary-900 mr-3">
                                            Angebot erstellen
                                        </button>
                                    <?php elseif ($quote['status'] === 'quote_sent'): ?>
                                        <span class="text-green-600">✓ Gesendet</span>
                                    <?php endif; ?>
                                    <a href="/admin/orders" class="text-gray-600 hover:text-gray-900">Details</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Quote Approval Modal -->
<div id="quoteModal" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white">
        <div class="mt-3">
            <h3 class="text-lg leading-6 font-medium text-gray-900 mb-4">Angebot erstellen</h3>

            <form method="POST" id="quoteForm">
                <input type="hidden" name="action" value="approve_quote">
                <input type="hidden" name="order_id" id="modal_order_id">

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Projekt</label>
                    <div class="text-sm text-gray-900" id="modal_project_title"></div>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kunde</label>
                    <div class="text-sm text-gray-900" id="modal_customer_name"></div>
                </div>

                <div class="mb-4" id="modal_project_description_container" style="display:none;">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Projektbeschreibung</label>
                    <div class="text-sm text-gray-600 bg-gray-50 p-3 rounded border border-gray-200" id="modal_project_description"></div>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Geschätztes Budget (vom Kunden)</label>
                    <div class="text-sm text-gray-900" id="modal_estimated_budget"></div>
                </div>

                <div class="mb-4">
                    <label for="quoted_amount" class="block text-sm font-medium text-gray-700 mb-1">Ihr Angebotspreis (EUR) *</label>
                    <input type="number" id="quoted_amount" name="quoted_amount" required min="0" step="0.01"
                           class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-primary-500 focus:border-primary-500">
                    <p class="mt-1 text-xs text-gray-500">Dies ist der Preis, der im Angebot an den Kunden gesendet wird.</p>
                </div>

                <div class="flex justify-end space-x-3 mt-6">
                    <button type="button" onclick="closeQuoteModal()"
                            class="px-4 py-2 bg-gray-300 text-gray-700 rounded-md hover:bg-gray-400">
                        Abbrechen
                    </button>
                    <button type="submit"
                            class="px-4 py-2 bg-primary-600 text-white rounded-md hover:bg-primary-700">
                        Angebot erstellen & versenden
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function showQuoteModal(quote) {
    document.getElementById('modal_order_id').value = quote.id;
    document.getElementById('modal_project_title').textContent = quote.project_title;
    document.getElementById('modal_customer_name').textContent = quote.first_name + ' ' + quote.last_name;

    // Show project description if available
    const descriptionContainer = document.getElementById('modal_project_description_container');
    const descriptionElement = document.getElementById('modal_project_description');
    if (quote.project_description && quote.project_description.trim() !== '') {
        descriptionElement.textContent = quote.project_description;
        descriptionContainer.style.display = 'block';
    } else {
        descriptionContainer.style.display = 'none';
    }

    document.getElementById('modal_estimated_budget').textContent = new Intl.NumberFormat('de-DE', {
        style: 'currency',
        currency: 'EUR'
    }).format(quote.total_amount);
    document.getElementById('quoted_amount').value = quote.total_amount;
    document.getElementById('quoteModal').classList.remove('hidden');
}

function closeQuoteModal() {
    document.getElementById('quoteModal').classList.add('hidden');
    document.getElementById('quoteForm').reset();
}

// Close modal on outside click
document.getElementById('quoteModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeQuoteModal();
    }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>
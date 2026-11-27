<?php
/**
 * Mollie Monitor API - Browser-basierte automatische Überwachung
 * Kann über AJAX jede Minute aufgerufen werden
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/mollie.php';
require_once __DIR__ . '/../includes/invoice_service.php';

try {
    // Prüfe ob Mollie API Key konfiguriert ist
    if (empty(MOLLIE_API_KEY)) {
        throw new Exception('Mollie API Key nicht konfiguriert');
    }

    $mollieService = new MollieService();
    $invoiceService = new InvoiceService();
    $db = getDB();
    
    // Hole alle offenen Bestellungen mit Mollie Payment ID
    $stmt = $db->prepare("
        SELECT * FROM orders 
        WHERE status IN ('pending_payment', 'pending') 
        AND mollie_payment_id IS NOT NULL 
        AND mollie_payment_id != ''
        AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
        ORDER BY created_at DESC
        LIMIT 10
    ");
    $stmt->execute();
    $pendingOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $results = [
        'success' => true,
        'timestamp' => date('Y-m-d H:i:s'),
        'checked_orders' => count($pendingOrders),
        'updates' => [],
        'newly_paid' => 0,
        'errors' => []
    ];
    
    foreach ($pendingOrders as $order) {
        $mollieId = $order['mollie_payment_id'];
        $orderId = $order['order_id'];
        
        try {
            // Bestimme ob Order oder Payment
            $isOrder = strpos($mollieId, 'ord_') === 0;
            
            if ($isOrder) {
                $mollieData = $mollieService->getOrder($mollieId);
            } else {
                $mollieData = $mollieService->getPayment($mollieId);
            }
            
            if (!$mollieData) {
                $results['errors'][] = "Order $orderId: Nicht bei Mollie gefunden";
                continue;
            }
            
            $mollieStatus = $mollieData['status'];
            $currentStatus = $order['status'];
            
            // Prüfe ob Status-Update erforderlich ist
            if ($mollieStatus === 'paid' || $mollieStatus === 'completed') {
                if ($currentStatus !== 'paid') {
                    // Update zu bezahlt
                    $stmt = $db->prepare("
                        UPDATE orders 
                        SET status = 'paid', payment_status = 'paid', updated_at = NOW() 
                        WHERE order_id = ?
                    ");
                    $stmt->execute([$orderId]);
                    
                    // Rechnung erstellen falls nicht vorhanden
                    $stmt = $db->prepare("SELECT id FROM invoices WHERE order_id = ?");
                    $stmt->execute([$order['id']]);
                    
                    $invoiceCreated = false;
                    if (!$stmt->fetch()) {
                        try {
                            // Verwende order_id (String) statt id (Integer) für InvoiceService
                            $invoiceService->createInvoiceForOrder($order['order_id']);
                            $invoiceCreated = true;
                        } catch (Exception $e) {
                            $results['errors'][] = "Order $orderId: Rechnung-Fehler - " . $e->getMessage();
                        }
                    }
                    
                    $results['updates'][] = [
                        'order_id' => $orderId,
                        'old_status' => $currentStatus,
                        'new_status' => 'paid',
                        'mollie_status' => $mollieStatus,
                        'invoice_created' => $invoiceCreated
                    ];
                    
                    $results['newly_paid']++;
                }
                
            } elseif (in_array($mollieStatus, ['failed', 'canceled', 'cancelled', 'expired'])) {
                if ($currentStatus !== 'cancelled') {
                    // Update zu storniert
                    $stmt = $db->prepare("
                        UPDATE orders 
                        SET status = 'cancelled', payment_status = ?, updated_at = NOW() 
                        WHERE order_id = ?
                    ");
                    $stmt->execute([$mollieStatus, $orderId]);
                    
                    $results['updates'][] = [
                        'order_id' => $orderId,
                        'old_status' => $currentStatus,
                        'new_status' => 'cancelled',
                        'mollie_status' => $mollieStatus,
                        'invoice_created' => false
                    ];
                }
                
            } elseif (in_array($mollieStatus, ['pending', 'open', 'authorized'])) {
                // Status-Update für ausstehende Zahlungen
                if ($order['payment_status'] !== $mollieStatus) {
                    $stmt = $db->prepare("
                        UPDATE orders 
                        SET payment_status = ?, updated_at = NOW() 
                        WHERE order_id = ?
                    ");
                    $stmt->execute([$mollieStatus, $orderId]);
                    
                    $results['updates'][] = [
                        'order_id' => $orderId,
                        'old_status' => $currentStatus,
                        'new_status' => $currentStatus,
                        'mollie_status' => $mollieStatus,
                        'invoice_created' => false
                    ];
                }
            }
            
        } catch (Exception $e) {
            $results['errors'][] = "Order $orderId: " . $e->getMessage();
            continue;
        }
    }
    
    echo json_encode($results, JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_PRETTY_PRINT);
}
?>
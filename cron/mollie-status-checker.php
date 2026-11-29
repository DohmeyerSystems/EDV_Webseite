<?php
/**
 * Mollie Status Checker - Läuft jede Minute
 * Überprüft automatisch offene Bestellungen bei Mollie
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/mollie.php';
require_once __DIR__ . '/../includes/invoice_service.php';

// Verhindere Browser-Zugriff
if (php_sapi_name() !== 'cli' && !isset($_GET['force_run'])) {
    http_response_code(403);
    die('Nur für Cron-Jobs verfügbar');
}

echo "[" . date('Y-m-d H:i:s') . "] Mollie Status Checker gestartet\n";

try {
    // Prüfe ob Mollie API Key konfiguriert ist
    if (empty(MOLLIE_API_KEY)) {
        echo "FEHLER: Mollie API Key nicht konfiguriert\n";
        exit(1);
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
    ");
    $stmt->execute();
    $pendingOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "Gefunden: " . count($pendingOrders) . " offene Bestellungen mit Mollie IDs\n";
    
    $updatedCount = 0;
    $paidCount = 0;
    
    foreach ($pendingOrders as $order) {
        $mollieId = $order['mollie_payment_id'];
        $orderId = $order['order_id'];
        
        echo "Prüfe Bestellung $orderId (Mollie ID: $mollieId)... ";
        
        try {
            // Bestimme ob Order oder Payment
            $isOrder = strpos($mollieId, 'ord_') === 0;
            
            if ($isOrder) {
                $mollieData = $mollieService->getOrder($mollieId);
            } else {
                $mollieData = $mollieService->getPayment($mollieId);
            }
            
            if (!$mollieData) {
                echo "NICHT GEFUNDEN bei Mollie\n";
                continue;
            }
            
            $mollieStatus = $mollieData['status'];
            $currentStatus = $order['status'];
            
            echo "Status: $mollieStatus ";
            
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
                    
                    if (!$stmt->fetch()) {
                        try {
                            $invoiceService->createInvoiceForOrder($order['id']);
                            echo "→ BEZAHLT + Rechnung erstellt";
                        } catch (Exception $e) {
                            echo "→ BEZAHLT (Rechnung-Fehler: " . $e->getMessage() . ")";
                        }
                    } else {
                        echo "→ BEZAHLT";
                    }
                    
                    $updatedCount++;
                    $paidCount++;
                } else {
                    echo "→ bereits bezahlt";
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
                    
                    echo "→ STORNIERT ($mollieStatus)";
                    $updatedCount++;
                } else {
                    echo "→ bereits storniert";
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
                    
                    echo "→ Status aktualisiert ($mollieStatus)";
                    $updatedCount++;
                } else {
                    echo "→ unverändert";
                }
            } else {
                echo "→ unbekannter Status: $mollieStatus";
            }
            
            echo "\n";
            
        } catch (Exception $e) {
            echo "FEHLER: " . $e->getMessage() . "\n";
            continue;
        }
        
        // Kurze Pause zwischen API-Calls
        usleep(200000); // 0.2 Sekunden
    }
    
    echo "\n=== ZUSAMMENFASSUNG ===\n";
    echo "Bestellungen geprüft: " . count($pendingOrders) . "\n";
    echo "Statusupdates: $updatedCount\n";
    echo "Neu bezahlt: $paidCount\n";
    echo "Fertig um " . date('Y-m-d H:i:s') . "\n";
    
} catch (Exception $e) {
    echo "KRITISCHER FEHLER: " . $e->getMessage() . "\n";
    error_log("Mollie Status Checker Fehler: " . $e->getMessage());
    exit(1);
}
?>
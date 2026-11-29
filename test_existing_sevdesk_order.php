<?php
// TEST: Lese ein bestehendes sevDesk Angebot aus
require_once __DIR__ . '/includes/sevdesk.php';

try {
    $sevdesk = new SevdeskService();
    
    // Hole alle Angebote (Orders mit orderType=AN)
    $orders = $sevdesk->makeRequest('Order?orderType=AN&limit=1', 'GET');
    
    if (isset($orders['objects'][0])) {
        $existingOrder = $orders['objects'][0];
        
        echo "=== STRUKTUR EINES BESTEHENDEN SEVDESK ANGEBOTS ===\n\n";
        echo json_encode($existingOrder, JSON_PRETTY_PRINT);
        
        echo "\n\n=== NUR DIE WICHTIGEN FELDER ===\n\n";
        $important = [
            'id' => $existingOrder['id'] ?? null,
            'objectName' => $existingOrder['objectName'] ?? null,
            'orderNumber' => $existingOrder['orderNumber'] ?? null,
            'contact' => $existingOrder['contact'] ?? null,
            'contactPerson' => $existingOrder['contactPerson'] ?? null,
            'orderDate' => $existingOrder['orderDate'] ?? null,
            'status' => $existingOrder['status'] ?? null,
            'header' => $existingOrder['header'] ?? null,
            'headText' => $existingOrder['headText'] ?? null,
            'footText' => $existingOrder['footText'] ?? null,
            'addressCountry' => $existingOrder['addressCountry'] ?? null,
            'taxRate' => $existingOrder['taxRate'] ?? null,
            'taxText' => $existingOrder['taxText'] ?? null,
            'taxType' => $existingOrder['taxType'] ?? null,
            'orderType' => $existingOrder['orderType'] ?? null,
            'currency' => $existingOrder['currency'] ?? null,
            'showNet' => $existingOrder['showNet'] ?? null,
            'sendType' => $existingOrder['sendType'] ?? null,
            'address' => $existingOrder['address'] ?? null
        ];
        
        echo json_encode($important, JSON_PRETTY_PRINT);
        
    } else {
        echo "Keine Angebote gefunden.\n";
    }
    
} catch (Exception $e) {
    echo "Fehler: " . $e->getMessage() . "\n";
}
?>
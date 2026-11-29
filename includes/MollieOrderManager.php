<?php

class MollieOrderManager {
    private $pdo;
    private $mollieApiKey;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
        $this->mollieApiKey = defined('MOLLIE_API_KEY') ? MOLLIE_API_KEY : '';
    }
    
    /**
     * Complete Mollie order when project is marked as completed
     */
    public function completeOrder($orderId) {
        try {
            // Get order details
            $stmt = $this->pdo->prepare("
                SELECT o.*, u.email, u.first_name, u.last_name, s.name as service_name 
                FROM orders o 
                LEFT JOIN users u ON o.user_id = u.id 
                LEFT JOIN services s ON o.service_id = s.id 
                WHERE o.id = ?
            ");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$order) {
                throw new Exception('Order not found');
            }
            
            // Update Mollie order status if mollie_order_id exists
            if ($order['mollie_order_id']) {
                $this->updateMollieOrderStatus($order['mollie_order_id'], 'completed');
            }
            
            // Update local order status
            $stmt = $this->pdo->prepare("
                UPDATE orders 
                SET status = 'completed', completed_at = CURRENT_TIMESTAMP 
                WHERE id = ?
            ");
            $stmt->execute([$orderId]);
            
            // Send completion email
            require_once 'EmailService.php';
            $emailService = new EmailService($this->pdo);
            $userName = $order['first_name'] ? $order['first_name'] . ' ' . $order['last_name'] : $order['email'];
            
            $projectDetails = [
                'order_id' => $order['id'],
                'service_name' => $order['service_name']
            ];
            
            $emailService->sendProjectCompletionEmail(
                $order['user_id'], 
                $order['email'], 
                $userName, 
                $projectDetails
            );
            
            return true;
            
        } catch (Exception $e) {
            error_log('Error completing order: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Ship Mollie order to mark it as completed
     */
    private function updateMollieOrderStatus($mollieOrderId, $status) {
        if (!$this->mollieApiKey) {
            throw new Exception('Mollie API key not configured');
        }
        
        // For Mollie orders, we need to ship them to mark as completed
        $url = "https://api.mollie.com/v2/orders/{$mollieOrderId}/shipments";
        
        $data = [
            'lines' => [],  // Ship all lines
            'tracking' => [
                'carrier' => 'Dohmeyer-Systems',
                'code' => 'COMPLETED-' . date('Ymd-His'),
                'url' => null
            ]
        ];
        
        $headers = [
            'Authorization: Bearer ' . $this->mollieApiKey,
            'Content-Type: application/json'
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode !== 201) {
            // Log the error but don't fail the whole process
            error_log('Failed to ship Mollie order: ' . $response);
            return false;
        }
        
        return json_decode($response, true);
    }
    
    /**
     * Get order status from Mollie
     */
    public function getMollieOrderStatus($mollieOrderId) {
        if (!$this->mollieApiKey) {
            return null;
        }
        
        $url = "https://api.mollie.com/v2/orders/{$mollieOrderId}";
        
        $headers = [
            'Authorization: Bearer ' . $this->mollieApiKey,
            'Content-Type: application/json'
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode === 200) {
            return json_decode($response, true);
        }
        
        return null;
    }
    
    /**
     * Sync all pending orders with Mollie
     */
    public function syncPendingOrders() {
        $stmt = $this->pdo->prepare("
            SELECT * FROM orders 
            WHERE mollie_order_id IS NOT NULL 
            AND status IN ('pending', 'processing') 
            ORDER BY created_at DESC
        ");
        $stmt->execute();
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $syncedCount = 0;
        
        foreach ($orders as $order) {
            $mollieStatus = $this->getMollieOrderStatus($order['mollie_order_id']);
            
            if ($mollieStatus && isset($mollieStatus['status'])) {
                $newStatus = $this->mapMollieStatusToLocal($mollieStatus['status']);
                
                if ($newStatus !== $order['status']) {
                    $stmt = $this->pdo->prepare("
                        UPDATE orders 
                        SET status = ?, updated_at = CURRENT_TIMESTAMP 
                        WHERE id = ?
                    ");
                    $stmt->execute([$newStatus, $order['id']]);
                    $syncedCount++;
                }
            }
        }
        
        return $syncedCount;
    }
    
    /**
     * Map Mollie status to local status
     */
    private function mapMollieStatusToLocal($mollieStatus) {
        $statusMap = [
            'created' => 'pending',
            'paid' => 'processing',
            'authorized' => 'processing',
            'canceled' => 'cancelled',
            'shipping' => 'processing',
            'completed' => 'completed',
            'expired' => 'cancelled'
        ];
        
        return $statusMap[$mollieStatus] ?? 'pending';
    }
}
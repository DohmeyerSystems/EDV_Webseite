<?php
require_once __DIR__ . '/../config/config.php';

class MollieService {
    private $apiKey;
    private $baseUrl = 'https://api.mollie.com/v2/';
    
    public function __construct() {
        $this->apiKey = MOLLIE_API_KEY;
        if (empty($this->apiKey)) {
            throw new Exception('Mollie API-Schlüssel ist nicht konfiguriert');
        }
    }
    
    private function makeRequest($endpoint, $method = 'GET', $data = null) {
        $url = $this->baseUrl . $endpoint;
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $this->apiKey,
            'Content-Type: application/json'
        ]);
        
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($data) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            }
        } elseif ($method === 'PATCH') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
            if ($data) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            }
        }
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode >= 400) {
            $error = json_decode($response, true);
            throw new Exception('Mollie API Error: ' . ($error['detail'] ?? 'Unknown error'));
        }
        
        return json_decode($response, true);
    }
    
    public function createCustomer($email, $name = null) {
        $customerData = [
            'email' => $email
        ];
        
        if ($name) {
            $customerData['name'] = $name;
        }
        
        try {
            $customer = $this->makeRequest('customers', 'POST', $customerData);
            return $customer;
        } catch (Exception $e) {
            error_log("Mollie customer creation failed for {$email}: " . $e->getMessage());
            return null;
        }
    }
    
    public function getCustomer($customerId) {
        try {
            return $this->makeRequest('customers/' . $customerId);
        } catch (Exception $e) {
            error_log("Mollie customer retrieval failed for {$customerId}: " . $e->getMessage());
            return null;
        }
    }
    
    public function createOrder($orderData, $mollieCustomerId = null) {
        // Calculate amounts for Kleinunternehmer-Regelung (0% VAT)
        $totalAmount = floatval($orderData['amount']);
        $vatRate = 0.0; // No VAT for small business
        $vatAmount = 0.0;
        
        $mollieOrderData = [
            'amount' => [
                'currency' => 'EUR',
                'value' => sprintf('%.2f', $totalAmount)
            ],
            'orderNumber' => $orderData['order_id'],
            'lines' => [
                [
                    'name' => $orderData['service_name'] ?? 'Service',
                    'quantity' => 1,
                    'unitPrice' => [
                        'currency' => 'EUR',
                        'value' => sprintf('%.2f', $totalAmount)
                    ],
                    'totalAmount' => [
                        'currency' => 'EUR',
                        'value' => sprintf('%.2f', $totalAmount)
                    ],
                    'vatRate' => '0.00', // Kleinunternehmer-Regelung
                    'vatAmount' => [
                        'currency' => 'EUR',
                        'value' => '0.00'
                    ],
                    'type' => 'digital'
                ]
            ],
            'billingAddress' => [
                'streetAndNumber' => ($orderData['street'] ?? ''),
                'city' => ($orderData['city'] ?? ''),
                'postalCode' => ($orderData['zip'] ?? ''),
                'country' => ($orderData['country'] ?? 'DE'),
                'givenName' => ($orderData['first_name'] ?? ''),
                'familyName' => ($orderData['last_name'] ?? ''),
                'email' => ($orderData['email'] ?? '')
            ],
            'locale' => 'de_DE',
            'redirectUrl' => SITE_URL . '/payment/success?order=' . $orderData['order_id'],
            'metadata' => [
                'order_id' => $orderData['order_id'],
                'service_type' => $orderData['service_category'] ?? 'development'
            ]
        ];
        
        // Only add webhook URL in production environment
        if (ENVIRONMENT === 'production' && !empty(MOLLIE_WEBHOOK_URL)) {
            $mollieOrderData['webhookUrl'] = MOLLIE_WEBHOOK_URL;
        }
        
        // Note: customerId is not supported for Orders API, only for Payments API
        
        return $this->makeRequest('orders', 'POST', $mollieOrderData);
    }
    
    public function getOrder($orderId) {
        return $this->makeRequest('orders/' . $orderId);
    }
    
    public function updateOrderStatus($mollieOrderId, $status) {
        // Get the order details first
        $order = $this->getOrder($mollieOrderId);
        
        try {
            switch ($status) {
                case 'completed':
                case 'delivered':
                    // Only ship if order is paid and not already shipped
                    if ($order['status'] === 'paid' && !isset($order['_links']['shipments'])) {
                        $shipmentData = [
                            'lines' => []
                        ];
                        
                        // Add all order lines to shipment
                        if (isset($order['lines']) && is_array($order['lines'])) {
                            foreach ($order['lines'] as $line) {
                                if ($line['status'] !== 'shipped') {
                                    $shipmentData['lines'][] = [
                                        'id' => $line['id'],
                                        'quantity' => $line['quantity']
                                    ];
                                }
                            }
                        }
                        
                        if (!empty($shipmentData['lines'])) {
                            return $this->makeRequest('orders/' . $mollieOrderId . '/shipments', 'POST', $shipmentData);
                        }
                    }
                    break;
                    
                case 'cancelled':
                    // Cancel order in Mollie if possible
                    if (in_array($order['status'], ['created', 'pending'])) {
                        return $this->makeRequest('orders/' . $mollieOrderId, 'DELETE');
                    }
                    break;
                    
                case 'paid':
                case 'in_progress':
                case 'pending':
                    // These statuses are managed by Mollie payments, not manually updatable
                    // Just log the status change
                    error_log("Status '{$status}' for Mollie order {$mollieOrderId} - no action required");
                    break;
            }
        } catch (Exception $e) {
            error_log("Mollie status update error for {$mollieOrderId}: " . $e->getMessage());
            throw $e;
        }
        
        return $order;
    }
    
    public function createPayment($amount, $description = null, $orderId = null, $customerInfo = [], $mollieCustomerId = null) {
        // Support array-based call: createPayment(['amount' => [...], 'description' => '...', ...])
        if (is_array($amount) && $description === null) {
            $paymentData = $amount;
            return $this->makeRequest('payments', 'POST', $paymentData);
        }

        // Legacy parameter-based call
        $paymentData = [
            'amount' => [
                'currency' => 'EUR',
                'value' => sprintf('%.2f', $amount)
            ],
            'description' => $description,
            'redirectUrl' => SITE_URL . '/payment/success?order=' . $orderId . '&payment_id={payment_id}',
            'metadata' => [
                'order_id' => $orderId
            ]
        ];

        // Only add webhook URL in production environment
        if (ENVIRONMENT === 'production' && !empty(MOLLIE_WEBHOOK_URL)) {
            $paymentData['webhookUrl'] = MOLLIE_WEBHOOK_URL;
        }

        // Add Mollie customer ID if available
        if ($mollieCustomerId) {
            $paymentData['customerId'] = $mollieCustomerId;
        }

        // Add customer info if provided
        if (!empty($customerInfo['email'])) {
            $paymentData['billingAddress'] = [
                'streetAndNumber' => $customerInfo['street'] ?? '',
                'city' => $customerInfo['city'] ?? '',
                'postalCode' => $customerInfo['zip'] ?? '',
                'country' => $customerInfo['country'] ?? 'DE'
            ];
        }

        return $this->makeRequest('payments', 'POST', $paymentData);
    }
    
    public function getPayment($paymentId) {
        return $this->makeRequest('payments/' . $paymentId);
    }
    
    public function getPaymentMethods() {
        return $this->makeRequest('methods');
    }
    
    public function handleWebhook($paymentId) {
        $payment = $this->getPayment($paymentId);
        
        if (!$payment) {
            throw new Exception('Payment not found');
        }
        
        $orderId = $payment['metadata']['order_id'] ?? null;
        if (!$orderId) {
            throw new Exception('Order ID not found in payment metadata');
        }
        
        $db = getDB();
        
        // Update order status based on payment status
        switch ($payment['status']) {
            case 'paid':
                $db->execute(
                    "UPDATE orders SET status = 'paid', payment_id = ?, updated_at = NOW() WHERE id = ?",
                    [$paymentId, $orderId]
                );
                
                // Create invoice
                $this->createInvoiceForOrder($orderId);
                break;
                
            case 'failed':
            case 'canceled':
            case 'expired':
                $db->execute(
                    "UPDATE orders SET status = 'cancelled', payment_id = ?, updated_at = NOW() WHERE id = ?",
                    [$paymentId, $orderId]
                );
                break;
                
            case 'pending':
            case 'open':
                $db->execute(
                    "UPDATE orders SET status = 'pending_payment', payment_id = ?, updated_at = NOW() WHERE id = ?",
                    [$paymentId, $orderId]
                );
                break;
        }
        
        return $payment;
    }
    
    private function createInvoiceForOrder($orderId) {
        $db = getDB();
        
        $order = $db->fetch(
            "SELECT o.*, s.name as service_name, s.category as service_category,
                    ci.first_name, ci.last_name, ci.email, ci.company, ci.street, ci.city, ci.zip, ci.country
             FROM orders o 
             LEFT JOIN services s ON o.service_id = s.id
             LEFT JOIN customer_info ci ON o.id = ci.order_id
             WHERE o.id = ?",
            [$orderId]
        );
        
        if (!$order) {
            throw new Exception('Order not found');
        }
        
        // Generate invoice number
        $invoiceNumber = 'INV-' . date('Y') . '-' . str_pad($db->fetchAll("SELECT COUNT(*) as count FROM invoices")[0]['count'] + 1, 4, '0', STR_PAD_LEFT);
        
        $db->execute(
            "INSERT INTO invoices (order_id, invoice_number, amount, status, created_at, updated_at)
             VALUES (?, ?, ?, 'paid', NOW(), NOW())",
            [$order['id'], $invoiceNumber, $order['total_amount']]
        );
        
        return $db->lastInsertId();
    }
    
    /**
     * Complete a Mollie order (mark as shipped/delivered)
     */
    public function completeOrder($orderId) {
        return $this->makeRequest('orders/' . $orderId, 'PATCH', [
            'status' => 'completed'
        ]);
    }
    
    /**
     * Update order shipping information
     */
    public function updateOrderShipping($orderId, $shippingData = []) {
        $data = [
            'orderLines' => []
        ];
        
        // Add shipping information if provided
        if (!empty($shippingData)) {
            $data['tracking'] = $shippingData;
        }
        
        return $this->makeRequest('orders/' . $orderId, 'PATCH', $data);
    }
}

?>
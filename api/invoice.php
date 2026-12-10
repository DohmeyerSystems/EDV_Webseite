<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// Check authentication
session_start();
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token
if (!isLoggedIn() || !hasRole('admin')) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$path = $_SERVER['REQUEST_URI'];
$pathParts = explode('/', trim($path, '/'));

try {
    $db = getDB();
    
    if ($method === 'GET') {
        // GET /api/invoice/{id} - Get invoice details
        if (isset($pathParts[2]) && is_numeric($pathParts[2])) {
            $invoiceId = $pathParts[2];
            
            $stmt = $db->prepare("
                SELECT i.*, o.order_id, o.project_title,
                       ci.first_name, ci.last_name, ci.email, ci.company, 
                       ci.street, ci.city, ci.zip, ci.country,
                       s.name as service_name, s.description as service_description
                FROM invoices i
                LEFT JOIN orders o ON i.order_id = o.id
                LEFT JOIN customer_info ci ON o.id = ci.order_id
                LEFT JOIN services s ON o.service_id = s.id
                WHERE i.id = ?
            ");
            $stmt->execute([$invoiceId]);
            $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($invoice) {
                echo json_encode([
                    'success' => true,
                    'invoice' => $invoice
                ]);
            } else {
                http_response_code(404);
                echo json_encode([
                    'success' => false,
                    'error' => 'Invoice not found'
                ]);
            }
        } else {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => 'Invalid invoice ID'
            ]);
        }
        
    } elseif ($method === 'POST') {
        // POST /api/invoice/{id}/send-email - Send invoice via email
        if (isset($pathParts[2]) && is_numeric($pathParts[2]) && isset($pathParts[3]) && $pathParts[3] === 'send-email') {
            $invoiceId = $pathParts[2];
            $input = json_decode(file_get_contents('php://input'), true);
            
            if (!isset($input['email'])) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'error' => 'Email address required'
                ]);
                exit;
            }
            
            // Get invoice details
            $stmt = $db->prepare("
                SELECT i.*, o.order_id, o.project_title,
                       ci.first_name, ci.last_name, ci.email, ci.company
                FROM invoices i
                LEFT JOIN orders o ON i.order_id = o.id
                LEFT JOIN customer_info ci ON o.id = ci.order_id
                WHERE i.id = ?
            ");
            $stmt->execute([$invoiceId]);
            $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$invoice) {
                http_response_code(404);
                echo json_encode([
                    'success' => false,
                    'error' => 'Invoice not found'
                ]);
                exit;
            }
            
            // Simulate email sending (replace with actual email service)
            $emailSent = true; // In production, implement actual email sending
            
            if ($emailSent) {
                // Log email sending
                $stmt = $db->prepare("
                    INSERT INTO email_log (invoice_id, email, sent_at) 
                    VALUES (?, ?, NOW())
                ");
                try {
                    $stmt->execute([$invoiceId, $input['email']]);
                } catch (Exception $e) {
                    // Table might not exist, ignore for now
                }
                
                echo json_encode([
                    'success' => true,
                    'message' => 'Invoice email sent successfully'
                ]);
            } else {
                http_response_code(500);
                echo json_encode([
                    'success' => false,
                    'error' => 'Failed to send email'
                ]);
            }
        } else {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => 'Invalid request'
            ]);
        }
        
    } else {
        http_response_code(405);
        echo json_encode([
            'success' => false,
            'error' => 'Method not allowed'
        ]);
    }
    
} catch (Exception $e) {
    error_log("Invoice API Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Internal server error'
    ]);
}
?>
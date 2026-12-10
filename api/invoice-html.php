<?php
session_start();

// Simple authentication check
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    exit('Unauthorized');
}

// Get invoice ID
$invoice_id = isset($_GET['invoice_id']) ? (int)$_GET['invoice_id'] : 0;

if (!$invoice_id) {
    http_response_code(400);
    exit('Invalid invoice ID');
}

// Database connection
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token

try {
    $db = getDB();
} catch(Exception $e) {
    http_response_code(500);
    exit('Database connection failed');
}

// Fetch invoice data
$stmt = $db->prepare("
    SELECT i.*, o.total_amount, o.order_id, o.project_title, o.user_id,
           ci.first_name, ci.last_name, ci.email, ci.company, 
           ci.street, ci.city, ci.zip, ci.country,
           s.name as service_name, s.description as service_description
    FROM invoices i
    LEFT JOIN orders o ON i.order_id = o.id
    LEFT JOIN customer_info ci ON o.id = ci.order_id
    LEFT JOIN services s ON o.service_id = s.id
    WHERE i.id = ?
");
$stmt->execute([$invoice_id]);
$invoice = $stmt->fetch(PDO::FETCH_ASSOC);

// Check user access - customers can only access their own invoices
$userRole = $_SESSION['role'] ?? 'customer';
if ($userRole !== 'admin' && $invoice['user_id'] != $_SESSION['user_id']) {
    http_response_code(403);
    exit('Access denied');
}

if (!$invoice) {
    http_response_code(404);
    exit('Invoice not found');
}

// Generate invoice number and date
$invoiceNumber = 'INV-' . str_pad($invoice['id'], 6, '0', STR_PAD_LEFT);
$date = date('d.m.Y', strtotime($invoice['created_at']));
$amount = $invoice['amount'] ?? $invoice['total_amount'];

// Function to clean text for HTML output
function cleanHTMLText($text) {
    return htmlspecialchars($text ?? '', ENT_QUOTES, 'UTF-8');
}

// Set content type for HTML
header('Content-Type: text/html; charset=UTF-8');
header('Content-Disposition: attachment; filename="Rechnung-' . $invoiceNumber . '.html"');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rechnung <?= $invoiceNumber ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: #333;
            background: #f8f9fa;
            padding: 40px 20px;
        }
        
        .invoice-container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .invoice-header {
            background: linear-gradient(135deg, #1a365d 0%, #2d5a87 100%);
            color: white;
            padding: 40px;
            text-align: center;
            position: relative;
        }
        
        .invoice-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #3182ce, #63b3ed);
        }
        
        .invoice-title {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 10px;
            letter-spacing: 2px;
        }
        
        .company-info {
            font-size: 1.1rem;
            opacity: 0.9;
        }
        
        .invoice-content {
            padding: 40px;
        }
        
        .section-title {
            color: #1a365d;
            font-size: 1.3rem;
            font-weight: 600;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e2e8f0;
        }
        
        .details-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 40px;
            padding: 25px;
            background: #f7fafc;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }
        
        .detail-item {
            display: flex;
            flex-direction: column;
        }
        
        .detail-label {
            font-weight: 600;
            color: #4a5568;
            font-size: 0.9rem;
            margin-bottom: 5px;
        }
        
        .detail-value {
            font-size: 1rem;
            color: #1a202c;
        }
        
        .status-paid {
            color: #38a169;
            font-weight: 700;
        }
        
        .contact-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 40px;
            margin-bottom: 40px;
        }
        
        .contact-box {
            padding: 25px;
            background: #f7fafc;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }
        
        .contact-title {
            color: #1a365d;
            font-weight: 600;
            font-size: 1.1rem;
            margin-bottom: 15px;
        }
        
        .contact-info {
            line-height: 1.8;
        }
        
        .contact-company {
            font-weight: 600;
            color: #1a202c;
            margin-bottom: 5px;
        }
        
        .service-section {
            margin-bottom: 40px;
        }
        
        .service-box {
            padding: 25px;
            background: #f7fafc;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }
        
        .service-title {
            font-weight: 600;
            font-size: 1.1rem;
            color: #1a202c;
            margin-bottom: 10px;
        }
        
        .service-description {
            color: #4a5568;
            line-height: 1.6;
        }
        
        .invoice-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }
        
        .invoice-table th {
            background: #1a365d;
            color: white;
            padding: 15px;
            text-align: left;
            font-weight: 600;
        }
        
        .invoice-table td {
            padding: 15px;
            border-bottom: 1px solid #e2e8f0;
            background: white;
        }
        
        .invoice-table tr:last-child td {
            border-bottom: none;
        }
        
        .totals-section {
            background: #f7fafc;
            padding: 25px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            margin-bottom: 40px;
        }
        
        .totals-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            padding: 5px 0;
        }
        
        .totals-row.final {
            border-top: 2px solid #1a365d;
            padding-top: 15px;
            margin-top: 15px;
            font-size: 1.2rem;
            font-weight: 700;
            color: #1a365d;
        }
        
        .footer-section {
            background: #f7fafc;
            padding: 30px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            text-align: center;
        }
        
        .footer-title {
            color: #1a365d;
            font-weight: 600;
            font-size: 1.1rem;
            margin-bottom: 15px;
        }
        
        .footer-text {
            color: #4a5568;
            line-height: 1.6;
            margin-bottom: 20px;
        }
        
        .thank-you {
            color: #1a365d;
            font-weight: 600;
            font-size: 1.1rem;
        }
        
        @media print {
            body {
                background: white;
                padding: 0;
            }
            
            .invoice-container {
                box-shadow: none;
                border-radius: 0;
            }
        }
        
        @media (max-width: 768px) {
            .contact-section {
                grid-template-columns: 1fr;
                gap: 20px;
            }
            
            .details-grid {
                grid-template-columns: 1fr;
            }
            
            .invoice-title {
                font-size: 2rem;
            }
            
            .invoice-content {
                padding: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="invoice-container">
        <div class="invoice-header">
            <h1 class="invoice-title">RECHNUNG</h1>
            <div class="company-info">
                <div style="font-weight: 600; font-size: 1.2rem;">DOHMEYER-SYSTEMS</div>
                <div>Professional Web Development & Plugins</div>
            </div>
        </div>
        
        <div class="invoice-content">
            <div class="section-title">Rechnungsdetails</div>
            <div class="details-grid">
                <div class="detail-item">
                    <div class="detail-label">Rechnungsnummer</div>
                    <div class="detail-value"><?= cleanHTMLText($invoiceNumber) ?></div>
                </div>
                <div class="detail-item">
                    <div class="detail-label">Datum</div>
                    <div class="detail-value"><?= $date ?></div>
                </div>
                <div class="detail-item">
                    <div class="detail-label">Bestellnummer</div>
                    <div class="detail-value"><?= cleanHTMLText($invoice['order_id']) ?></div>
                </div>
                <div class="detail-item">
                    <div class="detail-label">Status</div>
                    <div class="detail-value status-paid">BEZAHLT</div>
                </div>
            </div>
            
            <div class="section-title">Kontaktinformationen</div>
            <div class="contact-section">
                <div class="contact-box">
                    <div class="contact-title">VON</div>
                    <div class="contact-info">
                        <div class="contact-company">Dohmeyer-Systems</div>
                        <div>Musterstraße 123</div>
                        <div>12345 Musterstadt</div>
                        <div>Deutschland</div>
                        <div style="margin-top: 10px;">
                            <div>info@dohmeyer-systems.de</div>
                            <div>www.dohmeyer-systems.de</div>
                        </div>
                    </div>
                </div>
                
                <div class="contact-box">
                    <div class="contact-title">AN</div>
                    <div class="contact-info">
                        <?php if ($invoice['company']): ?>
                            <div class="contact-company"><?= cleanHTMLText($invoice['company']) ?></div>
                        <?php endif; ?>
                        <div><?= cleanHTMLText($invoice['first_name'] . ' ' . $invoice['last_name']) ?></div>
                        <?php if ($invoice['email']): ?>
                            <div><?= cleanHTMLText($invoice['email']) ?></div>
                        <?php endif; ?>
                        <?php if ($invoice['street']): ?>
                            <div style="margin-top: 10px;">
                                <div><?= cleanHTMLText($invoice['street']) ?></div>
                                <div><?= cleanHTMLText($invoice['zip'] . ' ' . $invoice['city']) ?></div>
                                <div><?= cleanHTMLText($invoice['country']) ?></div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <div class="section-title">Leistung</div>
            <div class="service-section">
                <div class="service-box">
                    <div class="service-title"><?= cleanHTMLText($invoice['project_title'] ?? 'Webentwicklung Service') ?></div>
                    <div class="service-description"><?= cleanHTMLText($invoice['service_description'] ?? 'Professionelle Entwicklungsleistung') ?></div>
                </div>
            </div>
            
            <div class="section-title">Kostenaufstellung</div>
            <table class="invoice-table">
                <thead>
                    <tr>
                        <th>POS</th>
                        <th>BESCHREIBUNG</th>
                        <th>MENGE</th>
                        <th>BETRAG</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>1</td>
                        <td><?= cleanHTMLText($invoice['project_title'] ?? 'Service') ?></td>
                        <td>1x</td>
                        <td><?= number_format($amount, 2, ',', '.') ?> EUR</td>
                    </tr>
                </tbody>
            </table>
            
            <div class="totals-section">
                <div class="totals-row">
                    <span>Nettobetrag:</span>
                    <span><?= number_format($amount, 2, ',', '.') ?> EUR</span>
                </div>
                <div class="totals-row">
                    <span>MwSt. 0% (Kleinunternehmer):</span>
                    <span>0,00 EUR</span>
                </div>
                <div class="totals-row final">
                    <span>GESAMT:</span>
                    <span><?= number_format($amount, 2, ',', '.') ?> EUR</span>
                </div>
            </div>
            
            <div class="footer-section">
                <div class="footer-title">Zahlungshinweise</div>
                <div class="footer-text">
                    Diese Rechnung wurde bereits vollständig bezahlt.<br>
                    Kleinunternehmer-Regelung: Gemäß §19 UStG wird keine Umsatzsteuer berechnet.
                </div>
                <div class="thank-you">
                    Vielen Dank für Ihr Vertrauen!<br>
                    Ihr Dohmeyer-Systems Team
                </div>
            </div>
        </div>
    </div>
</body>
</html>
<?php
session_start();

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token

// Check authentication - allow both admin and customers for their own invoices
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo 'Unauthorized - Please log in';
    exit;
}

// Get invoice ID from GET parameter
$invoiceId = $_GET['invoice_id'] ?? null;

if (!$invoiceId || !is_numeric($invoiceId)) {
    http_response_code(400);
    echo 'Invalid invoice ID';
    exit;
}

try {
    $db = getDB();
    
    // Get complete invoice data with user access check
    $stmt = $db->prepare("
        SELECT i.*, o.order_id, o.project_title, o.user_id,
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
    
    // Check if user has access to this invoice (either admin or owner)
    if (!$invoice) {
        http_response_code(404);
        echo 'Invoice not found';
        exit;
    }
    
    // Check user access - customers can only access their own invoices
    $userRole = $_SESSION['role'] ?? 'customer';
    if ($userRole !== 'admin' && $invoice['user_id'] != $_SESSION['user_id']) {
        http_response_code(403);
        echo 'Access denied';
        exit;
    }
    
    // Check if user wants PDF download or HTML view
    $download = $_GET['download'] ?? false;
    
    if ($download === 'pdf') {
        // Generate PDF using FPDF-like approach
        generateRealPDF($invoice);
    } else {
        // Set HTML headers for browser display
        header('Content-Type: text/html; charset=UTF-8');
        
        // Generate enhanced HTML invoice
        $html = generateEnhancedInvoiceHTML($invoice);
        echo $html;
    }
    
} catch (Exception $e) {
    error_log("PDF Generation Error: " . $e->getMessage());
    http_response_code(500);
    echo 'Error generating PDF';
}

function generateEnhancedInvoiceHTML($invoice) {
    $amount = $invoice['amount'] ?? 0;
    $date = date('d.m.Y', strtotime($invoice['created_at']));
    $invoiceNumber = htmlspecialchars($invoice['invoice_number']);
    
    return "
<!DOCTYPE html>
<html lang='de'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>Rechnung {$invoiceNumber} - Dohmeyer-Systems</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            line-height: 1.6; 
            color: #333; 
            background: #f8f9fa;
            padding: 20px;
        }
        .invoice-container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            box-shadow: 0 0 20px rgba(0,0,0,0.1);
            border-radius: 8px;
            overflow: hidden;
        }
        .invoice-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px 30px;
            text-align: center;
        }
        .invoice-header h1 {
            font-size: 2.5em;
            margin-bottom: 10px;
            font-weight: 300;
        }
        .invoice-header .company-name {
            font-size: 1.8em;
            font-weight: 600;
            margin-bottom: 5px;
        }
        .invoice-header .tagline {
            font-size: 1em;
            opacity: 0.9;
        }
        .invoice-body {
            padding: 40px 30px;
        }
        .invoice-info {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 40px;
            margin-bottom: 40px;
        }
        .company-details, .customer-details {
            background: #f8f9fa;
            padding: 25px;
            border-radius: 8px;
            border-left: 4px solid #667eea;
        }
        .company-details h3, .customer-details h3 {
            color: #667eea;
            margin-bottom: 15px;
            font-size: 1.2em;
        }
        .detail-row {
            margin-bottom: 8px;
            display: flex;
            align-items: center;
        }
        .detail-label {
            font-weight: 600;
            min-width: 120px;
            color: #555;
        }
        .invoice-meta {
            background: #e3f2fd;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 30px;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }
        .meta-item {
            text-align: center;
        }
        .meta-label {
            font-size: 0.9em;
            color: #666;
            margin-bottom: 5px;
        }
        .meta-value {
            font-size: 1.1em;
            font-weight: 600;
            color: #1976d2;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            border-radius: 8px;
            overflow: hidden;
        }
        .items-table th {
            background: #667eea;
            color: white;
            padding: 15px;
            text-align: left;
            font-weight: 600;
        }
        .items-table td {
            padding: 15px;
            border-bottom: 1px solid #eee;
        }
        .items-table tr:hover {
            background: #f8f9fa;
        }
        .total-section {
            background: #f8f9fa;
            padding: 25px;
            border-radius: 8px;
            margin-bottom: 30px;
        }
        .total-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px solid #eee;
        }
        .total-row:last-child {
            border-bottom: 3px solid #667eea;
            font-size: 1.3em;
            font-weight: 700;
            color: #667eea;
            margin-top: 10px;
            padding-top: 15px;
        }
        .footer-section {
            background: #f1f3f4;
            padding: 25px;
            border-radius: 8px;
            margin-top: 30px;
        }
        .footer-section h4 {
            color: #667eea;
            margin-bottom: 15px;
        }
        .footer-section p {
            margin-bottom: 10px;
            font-size: 0.95em;
        }
        .download-actions {
            text-align: center;
            margin: 30px 0;
        }
        .btn {
            display: inline-block;
            padding: 12px 25px;
            background: #667eea;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            margin: 0 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .btn:hover {
            background: #5a6fd8;
            transform: translateY(-2px);
        }
        .btn-secondary {
            background: #6c757d;
        }
        .btn-secondary:hover {
            background: #5a6268;
        }
        @media print {
            body { background: white; padding: 0; }
            .invoice-container { box-shadow: none; }
            .download-actions { display: none; }
        }
    </style>
</head>
<body>
    <div class='invoice-container'>
        <div class='invoice-header'>
            <h1>RECHNUNG</h1>
            <div class='company-name'>Dohmeyer-Systems</div>
            <div class='tagline'>Professional Web Development & Minecraft Plugins</div>
        </div>
        
        <div class='invoice-body'>
            <div class='download-actions'>
                <a href='javascript:window.print()' class='btn btn-secondary'>Drucken</a>
            </div>
            
            <div class='invoice-meta'>
                <div class='meta-item'>
                    <div class='meta-label'>Rechnungsnummer</div>
                    <div class='meta-value'>{$invoiceNumber}</div>
                </div>
                <div class='meta-item'>
                    <div class='meta-label'>Rechnungsdatum</div>
                    <div class='meta-value'>{$date}</div>
                </div>
                <div class='meta-item'>
                    <div class='meta-label'>Bestellnummer</div>
                    <div class='meta-value'>" . htmlspecialchars($invoice['order_id']) . "</div>
                </div>
                <div class='meta-item'>
                    <div class='meta-label'>Status</div>
                    <div class='meta-value'>Bezahlt</div>
                </div>
            </div>
            
            <div class='invoice-info'>
                <div class='company-details'>
                    <h3>Rechnungssteller</h3>
                    <div class='detail-row'>
                        <div class='detail-label'>Firma:</div>
                        <div>Dohmeyer-Systems</div>
                    </div>
                    <div class='detail-row'>
                        <div class='detail-label'>Adresse:</div>
                        <div>Musterstraße 123<br>12345 Musterstadt<br>Deutschland</div>
                    </div>
                    <div class='detail-row'>
                        <div class='detail-label'>E-Mail:</div>
                        <div>info@dohmeyer-systems.de</div>
                    </div>
                    <div class='detail-row'>
                        <div class='detail-label'>Website:</div>
                        <div>www.dohmeyer-systems.de</div>
                    </div>
                </div>
                
                <div class='customer-details'>
                    <h3>Rechnungsempfänger</h3>
                    " . ($invoice['company'] ? "<div class='detail-row'><div class='detail-label'>Firma:</div><div>" . htmlspecialchars($invoice['company']) . "</div></div>" : '') . "
                    <div class='detail-row'>
                        <div class='detail-label'>Name:</div>
                        <div>" . htmlspecialchars($invoice['first_name'] . ' ' . $invoice['last_name']) . "</div>
                    </div>
                    <div class='detail-row'>
                        <div class='detail-label'>E-Mail:</div>
                        <div>" . htmlspecialchars($invoice['email'] ?? 'N/A') . "</div>
                    </div>
                    " . ($invoice['street'] ? "<div class='detail-row'><div class='detail-label'>Adresse:</div><div>" . htmlspecialchars($invoice['street']) . "<br>" . htmlspecialchars($invoice['zip'] . ' ' . $invoice['city']) . "<br>" . htmlspecialchars($invoice['country']) . "</div></div>" : '') . "
                </div>
            </div>
            
            <table class='items-table'>
                <thead>
                    <tr>
                        <th>Pos.</th>
                        <th>Beschreibung</th>
                        <th>Menge</th>
                        <th>Einzelpreis</th>
                        <th>Gesamtpreis</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>1</td>
                        <td>
                            <strong>" . htmlspecialchars($invoice['project_title'] ?? 'Service') . "</strong><br>
                            <small style='color: #666;'>" . htmlspecialchars($invoice['service_description'] ?? 'Individuelle Entwicklungsleistung') . "</small>
                        </td>
                        <td>1</td>
                        <td>" . number_format($amount, 2, ',', '.') . " €</td>
                        <td>" . number_format($amount, 2, ',', '.') . " €</td>
                    </tr>
                </tbody>
            </table>
            
            <div class='total-section'>
                <div class='total-row'>
                    <span>Nettobetrag:</span>
                    <span>" . number_format($amount, 2, ',', '.') . " €</span>
                </div>
                <div class='total-row'>
                    <span>MwSt. (0% - Kleinunternehmer):</span>
                    <span>0,00 €</span>
                </div>
                <div class='total-row'>
                    <span>Gesamtbetrag:</span>
                    <span>" . number_format($amount, 2, ',', '.') . " €</span>
                </div>
            </div>
            
            <div class='footer-section'>
                <h4>Zahlungshinweise</h4>
                <p><strong>Status:</strong> Diese Rechnung wurde bereits vollständig bezahlt.</p>
                <p><strong>Kleinunternehmer-Regelung:</strong> Gemäß §19 UStG wird keine Umsatzsteuer berechnet.</p>
                
                <h4 style='margin-top: 20px;'>Vielen Dank!</h4>
                <p>Vielen Dank für Ihr Vertrauen in Dohmeyer-Systems. Bei Fragen stehen wir Ihnen gerne zur Verfügung.</p>
                <p><strong>Ihr Dohmeyer-Systems Team</strong></p>
            </div>
        </div>
    </div>
</body>
</html>";
}

function generatePrintableInvoiceHTML($invoice) {
    $amount = $invoice['amount'] ?? 0;
    $date = date('d.m.Y', strtotime($invoice['created_at']));
    $invoiceNumber = htmlspecialchars($invoice['invoice_number']);
    
    return "
<!DOCTYPE html>
<html lang='de'>
<head>
    <meta charset='UTF-8'>
    <title>Rechnung {$invoiceNumber}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: Arial, sans-serif; 
            line-height: 1.4; 
            color: #333; 
            padding: 20px;
            background: white;
        }
        .invoice-header {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 3px solid #667eea;
        }
        .invoice-header h1 {
            font-size: 2.2em;
            color: #667eea;
            margin-bottom: 10px;
        }
        .company-name {
            font-size: 1.5em;
            font-weight: bold;
            color: #333;
        }
        .invoice-info {
            display: table;
            width: 100%;
            margin-bottom: 30px;
        }
        .company-details, .customer-details {
            display: table-cell;
            width: 48%;
            vertical-align: top;
            padding: 15px;
            background: #f8f9fa;
            border: 1px solid #e9ecef;
        }
        .company-details {
            margin-right: 4%;
        }
        .invoice-meta {
            background: #e3f2fd;
            padding: 15px;
            margin-bottom: 25px;
            border-radius: 5px;
        }
        .meta-row {
            display: table;
            width: 100%;
            margin-bottom: 8px;
        }
        .meta-label, .meta-value {
            display: table-cell;
            padding: 3px 10px;
        }
        .meta-label {
            font-weight: bold;
            width: 40%;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 25px;
        }
        .items-table th, .items-table td {
            padding: 12px;
            text-align: left;
            border: 1px solid #ddd;
        }
        .items-table th {
            background: #667eea;
            color: white;
            font-weight: bold;
        }
        .total-section {
            text-align: right;
            margin-bottom: 30px;
        }
        .total-row {
            margin-bottom: 8px;
            padding: 5px 0;
        }
        .total-final {
            font-size: 1.2em;
            font-weight: bold;
            border-top: 2px solid #667eea;
            padding-top: 10px;
            color: #667eea;
        }
        .footer {
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
            font-size: 0.9em;
        }
    </style>
</head>
<body>
    <div class='invoice-header'>
        <h1>RECHNUNG</h1>
        <div class='company-name'>Dohmeyer-Systems</div>
        <div>Professional Web Development & Minecraft Plugins</div>
    </div>
    
    <div class='invoice-meta'>
        <div class='meta-row'>
            <div class='meta-label'>Rechnungsnummer:</div>
            <div class='meta-value'>{$invoiceNumber}</div>
        </div>
        <div class='meta-row'>
            <div class='meta-label'>Rechnungsdatum:</div>
            <div class='meta-value'>{$date}</div>
        </div>
        <div class='meta-row'>
            <div class='meta-label'>Bestellnummer:</div>
            <div class='meta-value'>" . htmlspecialchars($invoice['order_id']) . "</div>
        </div>
        <div class='meta-row'>
            <div class='meta-label'>Status:</div>
            <div class='meta-value'>Bezahlt</div>
        </div>
    </div>
    
    <div class='invoice-info'>
        <div class='company-details'>
            <h3>Rechnungssteller</h3><br>
            <strong>Dohmeyer-Systems</strong><br>
            Musterstraße 123<br>
            12345 Musterstadt<br>
            Deutschland<br><br>
            E-Mail: info@dohmeyer-systems.de<br>
            Web: www.dohmeyer-systems.de
        </div>
        
        <div class='customer-details'>
            <h3>Rechnungsempfänger</h3><br>
            " . ($invoice['company'] ? "<strong>" . htmlspecialchars($invoice['company']) . "</strong><br>" : '') . "
            " . htmlspecialchars($invoice['first_name'] . ' ' . $invoice['last_name']) . "<br>
            " . ($invoice['email'] ? htmlspecialchars($invoice['email']) . "<br>" : '') . "
            " . ($invoice['street'] ? htmlspecialchars($invoice['street']) . "<br>" . htmlspecialchars($invoice['zip'] . ' ' . $invoice['city']) . "<br>" . htmlspecialchars($invoice['country']) : '') . "
        </div>
    </div>
    
    <table class='items-table'>
        <thead>
            <tr>
                <th>Pos.</th>
                <th>Beschreibung</th>
                <th>Menge</th>
                <th>Einzelpreis</th>
                <th>Gesamtpreis</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>1</td>
                <td>
                    <strong>" . htmlspecialchars($invoice['project_title'] ?? 'Service') . "</strong><br>
                    " . htmlspecialchars($invoice['service_description'] ?? 'Individuelle Entwicklungsleistung') . "
                </td>
                <td>1</td>
                <td>" . number_format($amount, 2, ',', '.') . " €</td>
                <td>" . number_format($amount, 2, ',', '.') . " €</td>
            </tr>
        </tbody>
    </table>
    
    <div class='total-section'>
        <div class='total-row'>Nettobetrag: " . number_format($amount, 2, ',', '.') . " €</div>
        <div class='total-row'>MwSt. (0% - Kleinunternehmer): 0,00 €</div>
        <div class='total-row total-final'>Gesamtbetrag: " . number_format($amount, 2, ',', '.') . " €</div>
    </div>
    
    <div class='footer'>
        <h4>Zahlungshinweise</h4>
        <p><strong>Status:</strong> Diese Rechnung wurde bereits vollständig bezahlt.</p>
        <p><strong>Kleinunternehmer-Regelung:</strong> Gemäß §19 UStG wird keine Umsatzsteuer berechnet.</p><br>
        
        <p>Vielen Dank für Ihr Vertrauen in Dohmeyer-Systems!</p>
        <p><strong>Ihr Dohmeyer-Systems Team</strong></p>
    </div>
</body>
</html>";
}

function generateRealPDF($invoice) {
    $amount = $invoice['amount'] ?? 0;
    $date = date('d.m.Y', strtotime($invoice['created_at']));
    $invoiceNumber = $invoice['invoice_number'];
    
    // Set PDF headers
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="Rechnung_' . $invoiceNumber . '.pdf"');
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');
    
    // Create a simple PDF using basic PDF structure
    $pdf = createSimplePDF($invoice, $amount, $date, $invoiceNumber);
    echo $pdf;
}

function createSimplePDF($invoice, $amount, $date, $invoiceNumber) {
    // Helper function to clean text for PDF
    function cleanPDFText($text) {
        // Remove special characters and convert umlauts
        $text = str_replace(['ä', 'ö', 'ü', 'ß', 'Ä', 'Ö', 'Ü'], ['ae', 'oe', 'ue', 'ss', 'Ae', 'Oe', 'Ue'], $text);
        $text = preg_replace('/[^\x20-\x7E]/', '', $text); // Remove non-ASCII
        return addslashes($text);
    }
    
    // Basic PDF structure
    $pdf = "%PDF-1.4\n";
    
    // Define objects
    $catalog = "1 0 obj\n<<\n/Type /Catalog\n/Pages 2 0 R\n>>\nendobj\n\n";
    $pages = "2 0 obj\n<<\n/Type /Pages\n/Kids [3 0 R]\n/Count 1\n>>\nendobj\n\n";
    
    // Create ultra-modern, centered PDF design
    $content = "q\n"; // Save graphics state
    
    // Modern header with centered design
    $content .= "0.96 0.97 0.99 rg\n"; // Very subtle light background
    $content .= "80 730 452 50 re\nf\n"; // Centered header rectangle
    
    $content .= "0.1 0.2 0.4 RG\n"; // Deep blue accent
    $content .= "0.5 w\n"; // Thin elegant line
    $content .= "80 730 452 50 re\nS\n"; // Header border
    
    // Elegant accent lines
    $content .= "0.1 0.2 0.4 rg\n"; // Blue accent color
    $content .= "120 725 372 2 re\nf\n"; // Top accent line
    $content .= "120 783 372 2 re\nf\n"; // Bottom accent line
    
    // Modern subtle section dividers
    $content .= "0.92 0.92 0.92 rg\n"; // Very light gray
    $content .= "100 660 412 0.5 re\nf\n"; // Thin separator
    $content .= "100 420 412 0.5 re\nf\n"; // Another separator
    
    $content .= "BT\n";
    
    // Centered modern header typography
    $content .= "/F2 36 Tf\n";
    $content .= "0.1 0.2 0.4 rg\n"; // Deep blue
    $content .= "240 755 Td\n"; // Centered position
    $content .= "(RECHNUNG) Tj\n";
    
    // Centered company info
    $content .= "/F2 14 Tf\n";
    $content .= "0.3 0.3 0.3 rg\n"; // Dark gray
    $content .= "-65 -20 Td\n"; // Center adjustment
    $content .= "(DOHMEYER-SYSTEMS) Tj\n";
    
    $content .= "/F1 10 Tf\n";
    $content .= "0.5 0.5 0.5 rg\n"; // Medium gray
    $content .= "-45 -12 Td\n";
    $content .= "(Professional Web Development & Plugins) Tj\n";
    
    // Reset and center main content
    $content .= "0 0 0 rg\n"; // Black text
    $content .= "-130 -80 Td\n"; // Centered position: x=306-130=176, y=643
    
    // Centered invoice details section
    $content .= "/F2 12 Tf\n";
    $content .= "0.2 0.2 0.2 rg\n"; // Dark gray
    $content .= "-70 0 Td\n"; // Center adjustment
    $content .= "(RECHNUNGSDETAILS) Tj\n";
    
    $content .= "70 -25 Td\n"; // Reset position
    $content .= "/F1 9 Tf\n";
    $content .= "0 0 0 rg\n"; // Black text
    
    // Centered grid for invoice details
    $content .= "-100 0 Td\n"; // Move left for centering
    $content .= "(Rechnungsnummer:) Tj\n";
    $content .= "100 0 Td\n";
    $content .= "/F2 9 Tf\n";
    $content .= "(" . cleanPDFText($invoiceNumber) . ") Tj\n";
    $content .= "120 0 Td\n";
    $content .= "/F1 9 Tf\n";
    $content .= "(Datum:) Tj\n";
    $content .= "50 0 Td\n";
    $content .= "/F2 9 Tf\n";
    $content .= "(" . $date . ") Tj\n";
    $content .= "-270 -16 Td\n";
    
    $content .= "/F1 9 Tf\n";
    $content .= "(Bestellnummer:) Tj\n";
    $content .= "100 0 Td\n";
    $content .= "/F2 9 Tf\n";
    $content .= "(" . cleanPDFText($invoice['order_id']) . ") Tj\n";
    $content .= "120 0 Td\n";
    $content .= "/F1 9 Tf\n";
    $content .= "(Status:) Tj\n";
    $content .= "50 0 Td\n";
    $content .= "/F2 9 Tf\n";
    $content .= "0 0.6 0 rg\n"; // Green
    $content .= "(BEZAHLT) Tj\n";
    $content .= "0 0 0 rg\n"; // Reset to black
    $content .= "-270 -35 Td\n";
    
    // Centered contact section
    $content .= "/F2 12 Tf\n";
    $content .= "0.2 0.2 0.2 rg\n";
    $content .= "-70 0 Td\n";
    $content .= "(VON) Tj\n";
    $content .= "220 0 Td\n";
    $content .= "(AN) Tj\n";
    $content .= "-150 -20 Td\n";
    
    // Company info (left, centered)
    $content .= "/F2 10 Tf\n";
    $content .= "0 0 0 rg\n";
    $content .= "-70 0 Td\n";
    $content .= "(Dohmeyer-Systems) Tj\n";
    $content .= "/F1 8 Tf\n";
    $content .= "0 -12 Td\n";
    $content .= "(Musterstrasse 123) Tj\n";
    $content .= "0 -10 Td\n";
    $content .= "(12345 Musterstadt) Tj\n";
    $content .= "0 -10 Td\n";
    $content .= "(Deutschland) Tj\n";
    $content .= "0 -12 Td\n";
    $content .= "(info@dohmeyer-systems.de) Tj\n";
    $content .= "0 -10 Td\n";
    $content .= "(www.dohmeyer-systems.de) Tj\n";
    
    // Customer info (right column)
    $content .= "220 60 Td\n"; // Move to right column
    $content .= "/F2 10 Tf\n";
    
    if ($invoice['company']) {
        $content .= "(" . cleanPDFText($invoice['company']) . ") Tj\n";
        $content .= "/F1 8 Tf\n";
        $content .= "0 -12 Td\n";
    }
    
    $content .= "(" . cleanPDFText($invoice['first_name'] . ' ' . $invoice['last_name']) . ") Tj\n";
    $content .= "/F1 8 Tf\n";
    $content .= "0 -12 Td\n";
    
    if ($invoice['email']) {
        $content .= "(" . cleanPDFText($invoice['email']) . ") Tj\n";
        $content .= "0 -10 Td\n";
    }
    
    if ($invoice['street']) {
        $content .= "(" . cleanPDFText($invoice['street']) . ") Tj\n";
        $content .= "0 -10 Td\n";
        $content .= "(" . cleanPDFText($invoice['zip'] . ' ' . $invoice['city']) . ") Tj\n";
        $content .= "0 -10 Td\n";
        $content .= "(" . cleanPDFText($invoice['country']) . ") Tj\n";
    }
    
    // Reset position for service details
    $content .= "-150 -90 Td\n";
    
    // Centered service section
    $content .= "/F2 12 Tf\n";
    $content .= "0.2 0.2 0.2 rg\n";
    $content .= "-70 0 Td\n";
    $content .= "(LEISTUNG) Tj\n";
    $content .= "/F2 11 Tf\n";
    $content .= "0 0 0 rg\n";
    $content .= "70 -18 Td\n";
    $content .= "-70 0 Td\n";
    $content .= "(" . cleanPDFText($invoice['project_title'] ?? 'Webentwicklung Service') . ") Tj\n";
    $content .= "/F1 8 Tf\n";
    $content .= "0 -12 Td\n";
    $content .= "(" . cleanPDFText($invoice['service_description'] ?? 'Professionelle Entwicklungsleistung') . ") Tj\n";
    
    // Centered modern table
    $content .= "70 -40 Td\n";
    $content .= "/F2 12 Tf\n";
    $content .= "0.2 0.2 0.2 rg\n";
    $content .= "-70 0 Td\n";
    $content .= "(KOSTENAUFSTELLUNG) Tj\n";
    $content .= "70 -25 Td\n";
    
    // Centered table headers
    $content .= "/F2 9 Tf\n";
    $content .= "0 0 0 rg\n";
    $content .= "-160 0 Td\n";
    $content .= "(POS) Tj\n";
    $content .= "50 0 Td\n";
    $content .= "(BESCHREIBUNG) Tj\n";
    $content .= "200 0 Td\n";
    $content .= "(MENGE) Tj\n";
    $content .= "60 0 Td\n";
    $content .= "(BETRAG) Tj\n";
    $content .= "-310 -15 Td\n";
    
    // Elegant separator
    $content .= "/F1 8 Tf\n";
    $content .= "0.85 0.85 0.85 rg\n";
    $content .= "(________________________________________________________________) Tj\n";
    $content .= "0 0 0 rg\n";
    $content .= "0 -12 Td\n";
    
    // Centered service item
    $content .= "/F1 9 Tf\n";
    $content .= "(1) Tj\n";
    $content .= "50 0 Td\n";
    $serviceTitle = cleanPDFText(substr($invoice['project_title'] ?? 'Service', 0, 25));
    $content .= "(" . $serviceTitle . ") Tj\n";
    $content .= "200 0 Td\n";
    $content .= "(1x) Tj\n";
    $content .= "60 0 Td\n";
    $content .= "(" . number_format($amount, 2, ',', '.') . " EUR) Tj\n";
    $content .= "-310 -20 Td\n";
    
    // Centered totals
    $content .= "0.85 0.85 0.85 rg\n";
    $content .= "(________________________________________________________________) Tj\n";
    $content .= "0 0 0 rg\n";
    $content .= "0 -15 Td\n";
    
    // Right-aligned totals (centered in page)
    $content .= "200 0 Td\n";
    $content .= "/F1 9 Tf\n";
    $content .= "(Nettobetrag:) Tj\n";
    $content .= "110 0 Td\n";
    $content .= "(" . number_format($amount, 2, ',', '.') . " EUR) Tj\n";
    $content .= "-310 -12 Td\n";
    
    $content .= "200 0 Td\n";
    $content .= "(MwSt. 0%:) Tj\n";
    $content .= "110 0 Td\n";
    $content .= "(0,00 EUR) Tj\n";
    $content .= "-310 -18 Td\n";
    
    // Prominent centered total
    $content .= "200 0 Td\n";
    $content .= "/F2 14 Tf\n";
    $content .= "0.1 0.2 0.4 rg\n"; // Blue color for total
    $content .= "(GESAMT:) Tj\n";
    $content .= "110 0 Td\n";
    $content .= "(" . number_format($amount, 2, ',', '.') . " EUR) Tj\n";
    $content .= "0 0 0 rg\n"; // Reset color
    $content .= "-310 -40 Td\n";
    
    // Centered footer
    $content .= "/F2 11 Tf\n";
    $content .= "0.3 0.3 0.3 rg\n";
    $content .= "-50 0 Td\n";
    $content .= "(ZAHLUNGSHINWEISE) Tj\n";
    $content .= "/F1 8 Tf\n";
    $content .= "0 0 0 rg\n";
    $content .= "50 -15 Td\n";
    $content .= "-120 0 Td\n";
    $content .= "(Diese Rechnung wurde bereits vollstaendig bezahlt.) Tj\n";
    $content .= "0 -10 Td\n";
    $content .= "(Kleinunternehmer-Regelung: Gemaess §19 UStG wird keine Umsatzsteuer berechnet.) Tj\n";
    
    $content .= "120 -25 Td\n";
    $content .= "/F2 10 Tf\n";
    $content .= "0.4 0.4 0.4 rg\n";
    $content .= "-80 0 Td\n";
    $content .= "(Vielen Dank fuer Ihr Vertrauen!) Tj\n";
    $content .= "/F1 8 Tf\n";
    $content .= "0 -12 Td\n";
    $content .= "(Ihr Dohmeyer-Systems Team) Tj\n";
    
    $content .= "ET\n";
    $content .= "Q\n"; // Restore graphics state
    
    $contentObj = "4 0 obj\n<<\n/Length " . strlen($content) . "\n>>\nstream\n" . $content . "\nendstream\nendobj\n\n";
    
    // Font objects - Regular and Bold
    $fontRegular = "5 0 obj\n<<\n/Type /Font\n/Subtype /Type1\n/BaseFont /Helvetica\n>>\nendobj\n\n";
    $fontBold = "6 0 obj\n<<\n/Type /Font\n/Subtype /Type1\n/BaseFont /Helvetica-Bold\n>>\nendobj\n\n";
    
    // Page object with both fonts
    $page = "3 0 obj\n<<\n/Type /Page\n/Parent 2 0 R\n/MediaBox [0 0 612 792]\n/Contents 4 0 R\n/Resources <<\n/Font <<\n/F1 5 0 R\n/F2 6 0 R\n>>\n>>\n>>\nendobj\n\n";
    
    // Combine all objects
    $pdf .= $catalog . $pages . $page . $contentObj . $fontRegular . $fontBold;
    
    // Create xref table
    $xrefPos = strlen($pdf);
    $pdf .= "xref\n";
    $pdf .= "0 7\n";
    $pdf .= "0000000000 65535 f \n";
    $pdf .= sprintf("%010d 00000 n \n", strpos($pdf, "1 0 obj"));
    $pdf .= sprintf("%010d 00000 n \n", strpos($pdf, "2 0 obj"));
    $pdf .= sprintf("%010d 00000 n \n", strpos($pdf, "3 0 obj"));
    $pdf .= sprintf("%010d 00000 n \n", strpos($pdf, "4 0 obj"));
    $pdf .= sprintf("%010d 00000 n \n", strpos($pdf, "5 0 obj"));
    $pdf .= sprintf("%010d 00000 n \n", strpos($pdf, "6 0 obj"));
    
    // Trailer
    $pdf .= "trailer\n<<\n/Size 7\n/Root 1 0 R\n>>\n";
    $pdf .= "startxref\n" . $xrefPos . "\n%%EOF\n";
    
    return $pdf;
}
?>
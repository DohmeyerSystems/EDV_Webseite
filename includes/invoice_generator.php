<?php
class InvoiceGenerator {
    private $templatePath;
    
    public function __construct() {
        $this->templatePath = __DIR__ . '/../templates/invoice_template.html';
    }
    
    public function generateInvoiceHTML($invoiceId) {
        $db = getDB();
        
        // Get invoice with order and customer data
        $invoice = $db->fetch(
            "SELECT i.*, o.project_title, o.total_amount as order_amount,
                    s.name as service_name, s.category as service_category,
                    ci.first_name, ci.last_name, ci.email, ci.company,
                    ci.street, ci.city, ci.zip, ci.country, ci.phone
             FROM invoices i
             JOIN orders o ON i.order_id = o.id
             LEFT JOIN services s ON o.service_id = s.id
             LEFT JOIN customer_info ci ON o.id = ci.order_id
             WHERE i.id = ?",
            [$invoiceId]
        );
        
        if (!$invoice) {
            throw new Exception('Rechnung nicht gefunden');
        }
        
        // Load template
        $template = file_get_contents($this->templatePath);
        
        // Replace placeholders
        $replacements = [
            '{{INVOICE_NUMBER}}' => $invoice['invoice_number'],
            '{{INVOICE_DATE}}' => formatDate($invoice['created_at']),
            '{{DUE_DATE}}' => formatDate(date('Y-m-d', strtotime($invoice['created_at'] . ' +14 days'))),
            '{{COMPANY_NAME}}' => SITE_NAME,
            '{{COMPANY_EMAIL}}' => SITE_EMAIL,
            '{{COMPANY_WEBSITE}}' => SITE_URL,
            '{{CUSTOMER_NAME}}' => $invoice['first_name'] . ' ' . $invoice['last_name'],
            '{{CUSTOMER_COMPANY}}' => $invoice['company'] ?: '',
            '{{CUSTOMER_EMAIL}}' => $invoice['email'],
            '{{CUSTOMER_ADDRESS}}' => $invoice['street'] . '<br>' . $invoice['zip'] . ' ' . $invoice['city'] . '<br>' . $invoice['country'],
            '{{SERVICE_NAME}}' => $invoice['service_name'] ?: 'Dienstleistung',
            '{{SERVICE_DESCRIPTION}}' => $invoice['project_title'],
            '{{SERVICE_AMOUNT}}' => formatPrice($invoice['amount']),
            '{{TOTAL_NET}}' => formatPrice($invoice['amount'] / 1.19), // 19% VAT
            '{{VAT_AMOUNT}}' => formatPrice($invoice['amount'] - ($invoice['amount'] / 1.19)),
            '{{TOTAL_GROSS}}' => formatPrice($invoice['amount']),
            '{{STATUS}}' => $invoice['status'] === 'paid' ? 'Bezahlt' : 'Offen'
        ];
        
        foreach ($replacements as $placeholder => $value) {
            $template = str_replace($placeholder, $value, $template);
        }
        
        return $template;
    }
    
    public function generateInvoicePDF($invoiceId) {
        // This would require a PDF library like TCPDF or mPDF
        // For now, return HTML which can be printed to PDF
        return $this->generateInvoiceHTML($invoiceId);
    }
}
?>
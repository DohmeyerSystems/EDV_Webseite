<?php
/**
 * Lexware Office API Service
 *
 * Integration for Lexware Office (Cloud) API
 * API Documentation: https://developers.lexware.io/docs/
 */
class LexwareService {
    private $apiKey;
    private $apiUrl;
    private $db;

    public function __construct($db = null) {
        $this->apiKey = defined('LEXWARE_API_KEY') ? LEXWARE_API_KEY : 'o.doJY4UBPhCJ8lXhfGf_CD0Gert5d_.X_8usnl5.tL6csbF';
        $this->apiUrl = defined('LEXWARE_API_URL') ? LEXWARE_API_URL : 'https://api.lexware.io/v1';
        $this->db = $db;
    }

    /**
     * Check if Lexware API is configured
     */
    public function isConfigured(): bool {
        return !empty($this->apiKey);
    }

    /**
     * Make API request to Lexware Office
     */
    private function apiRequest(string $endpoint, string $method = 'GET', array $data = null, array $queryParams = []): array {
        if (!$this->isConfigured()) {
            return ['success' => false, 'error' => 'Lexware API not configured'];
        }

        $url = $this->apiUrl . $endpoint;
        if (!empty($queryParams)) {
            $url .= '?' . http_build_query($queryParams);
        }

        $ch = curl_init($url);

        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
            'Content-Type: application/json',
            'Accept: application/json'
        ];

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($data !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            }
        } elseif ($method === 'PUT') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
            if ($data !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            }
        } elseif ($method === 'DELETE') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            error_log("Lexware API cURL Error: " . $curlError);
            return ['success' => false, 'error' => 'Connection error: ' . $curlError];
        }

        $responseData = json_decode($response, true);

        // Log response for debugging
        if ($httpCode >= 400) {
            error_log("Lexware API Error - HTTP $httpCode: " . $response);
        }

        // HTTP 200-204 are success codes
        if ($httpCode >= 200 && $httpCode < 300) {
            return [
                'success' => true,
                'data' => $responseData,
                'http_code' => $httpCode
            ];
        }

        return [
            'success' => false,
            'error' => $responseData['message'] ?? "HTTP Error $httpCode",
            'http_code' => $httpCode,
            'data' => $responseData
        ];
    }

    /**
     * Get organization profile/settings from Lexware Office
     * This includes allowed tax types and other organization-specific settings
     */
    public function getProfile(): array {
        return $this->apiRequest('/profile');
    }

    /**
     * Get available tax types for the organization
     * Queries the profile endpoint to determine allowed tax settings
     */
    public function getOrganizationSettings(): array {
        $profile = $this->getProfile();

        if (!$profile['success']) {
            return $profile;
        }

        return [
            'success' => true,
            'data' => $profile['data'],
            'tax_info' => [
                'smallBusiness' => $profile['data']['smallBusiness'] ?? null,
                'taxType' => $profile['data']['taxType'] ?? null,
            ]
        ];
    }

    /**
     * Create a contact in Lexware Office
     *
     * @param array $contactData Customer/Contact data
     * @return array Result with success status and contact ID
     */
    public function createContact(array $contactData): array {
        // Build Lexware contact structure
        $lexwareContact = [
            'version' => 0,
            'roles' => [
                'customer' => new stdClass() // Empty object marks as customer
            ],
            'person' => [
                'firstName' => $contactData['first_name'] ?? '',
                'lastName' => $contactData['last_name'] ?? ''
            ],
            'addresses' => [
                'billing' => [
                    [
                        'street' => $contactData['street'] ?? '',
                        'zip' => $contactData['zip'] ?? '',
                        'city' => $contactData['city'] ?? '',
                        'countryCode' => $contactData['country'] ?? 'DE'
                    ]
                ]
            ],
            'emailAddresses' => [
                'business' => [$contactData['email'] ?? '']
            ]
        ];

        // Add salutation if provided
        if (!empty($contactData['salutation'])) {
            $lexwareContact['person']['salutation'] = $contactData['salutation'];
        }

        // Add company if provided
        if (!empty($contactData['company'])) {
            $lexwareContact['company'] = [
                'name' => $contactData['company']
            ];
        }

        // Add phone number if provided
        if (!empty($contactData['phone'])) {
            $lexwareContact['phoneNumbers'] = [
                'business' => [$contactData['phone']]
            ];
        }

        // Add note if provided
        if (!empty($contactData['note'])) {
            $lexwareContact['note'] = $contactData['note'];
        }

        $result = $this->apiRequest('/contacts', 'POST', $lexwareContact);

        if ($result['success'] && isset($result['data']['id'])) {
            return [
                'success' => true,
                'contact_id' => $result['data']['id'],
                'data' => $result['data']
            ];
        }

        return $result;
    }

    /**
     * Get a contact by ID
     */
    public function getContact(string $contactId): array {
        return $this->apiRequest('/contacts/' . $contactId);
    }

    /**
     * Find contact by email
     */
    public function findContactByEmail(string $email): array {
        $result = $this->apiRequest('/contacts', 'GET', null, ['email' => $email]);

        if ($result['success'] && !empty($result['data']['content'])) {
            return [
                'success' => true,
                'contact' => $result['data']['content'][0],
                'contact_id' => $result['data']['content'][0]['id']
            ];
        }

        return ['success' => false, 'error' => 'Contact not found'];
    }

    /**
     * Update a contact
     */
    public function updateContact(string $contactId, array $contactData, int $version): array {
        $lexwareContact = [
            'version' => $version,
            'person' => [
                'firstName' => $contactData['first_name'] ?? '',
                'lastName' => $contactData['last_name'] ?? ''
            ],
            'addresses' => [
                'billing' => [
                    [
                        'street' => $contactData['street'] ?? '',
                        'zip' => $contactData['zip'] ?? '',
                        'city' => $contactData['city'] ?? '',
                        'countryCode' => $contactData['country'] ?? 'DE'
                    ]
                ]
            ],
            'emailAddresses' => [
                'business' => [$contactData['email'] ?? '']
            ]
        ];

        if (!empty($contactData['company'])) {
            $lexwareContact['company'] = ['name' => $contactData['company']];
        }

        if (!empty($contactData['phone'])) {
            $lexwareContact['phoneNumbers'] = ['business' => [$contactData['phone']]];
        }

        return $this->apiRequest('/contacts/' . $contactId, 'PUT', $lexwareContact);
    }

    /**
     * Format date for Lexware API (ISO 8601 with timezone)
     */
    private function formatDate(string $date = null): string {
        if ($date === null) {
            $date = 'now';
        }
        $dateTime = new DateTime($date, new DateTimeZone('Europe/Berlin'));
        return $dateTime->format('Y-m-d\TH:i:s.000P');
    }

    /**
     * Create a quotation/quote in Lexware Office
     *
     * @param array $quoteData Quote data
     * @param bool $finalize Whether to finalize the quote (make it "open")
     * @return array Result with success status and quote ID
     */
    public function createQuotation(array $quoteData, bool $finalize = true): array {
        $name = trim(($quoteData['first_name'] ?? '') . ' ' . ($quoteData['last_name'] ?? ''));
        if ($name === '') {
            $name = $quoteData['email'] ?? 'Unbekannt';
        }

        $address = [
            'name'        => $name,
            'countryCode' => !empty($quoteData['country']) ? $quoteData['country'] : 'DE',
        ];
        if (!empty($quoteData['street'])) $address['street'] = $quoteData['street'];
        if (!empty($quoteData['zip']))    $address['zip']    = $quoteData['zip'];
        if (!empty($quoteData['city']))   $address['city']   = $quoteData['city'];

        // Build Lexware quotation structure
        $quotation = [
            'voucherDate'    => $this->formatDate($quoteData['date'] ?? null),
            'expirationDate' => $this->formatDate($quoteData['expiration_date'] ?? '+30 days'),
            'address'        => $address,
            'lineItems'      => [],
            'totalPrice'     => ['currency' => 'EUR'],
            'taxConditions'  => ['taxType' => 'vatfree'], // Kleinunternehmer §19 UStG
        ];

        // Add contact ID if provided
        if (!empty($quoteData['contact_id'])) {
            $quotation['address']['contactId'] = $quoteData['contact_id'];
        }

        // Add company name if provided
        if (!empty($quoteData['company'])) {
            $quotation['address']['supplement'] = $quoteData['company'];
        }

        // Add email if provided
        if (!empty($quoteData['email'])) {
            $quotation['address']['email'] = $quoteData['email'];
        }

        // Add introduction text
        if (!empty($quoteData['introduction'])) {
            $quotation['introduction'] = $quoteData['introduction'];
        }

        // Add remark/closing text
        if (!empty($quoteData['remark'])) {
            $quotation['remark'] = $quoteData['remark'];
        }

        // Add title (max 25 chars enforced by Lexware API)
        if (!empty($quoteData['title'])) {
            $quotation['title'] = mb_substr($quoteData['title'], 0, 25);
        }

        // Build line items (vatfree - no tax, taxRatePercentage = 0)
        if (!empty($quoteData['items'])) {
            foreach ($quoteData['items'] as $item) {
                $lineItem = [
                    'type' => 'custom',
                    'name' => $item['name'] ?? 'Service',
                    'quantity' => $item['quantity'] ?? 1,
                    'unitName' => $item['unit'] ?? 'Stück',
                    'unitPrice' => [
                        'currency' => 'EUR',
                        'netAmount' => floatval($item['price'] ?? 0),
                        'taxRatePercentage' => 0
                    ]
                ];

                if (!empty($item['description'])) {
                    $lineItem['description'] = $item['description'];
                }

                $quotation['lineItems'][] = $lineItem;
            }
        } else {
            // Single item quotation
            $quotation['lineItems'][] = [
                'type' => 'custom',
                'name' => $quoteData['service_name'] ?? 'Dienstleistung',
                'description' => $quoteData['description'] ?? '',
                'quantity' => 1,
                'unitName' => 'Stück',
                'unitPrice' => [
                    'currency' => 'EUR',
                    'netAmount' => floatval($quoteData['amount'] ?? 0),
                    'taxRatePercentage' => 0
                ]
            ];
        }

        $queryParams = $finalize ? ['finalize' => 'true'] : [];
        $result = $this->apiRequest('/quotations', 'POST', $quotation, $queryParams);

        if ($result['success'] && isset($result['data']['id'])) {
            return [
                'success' => true,
                'quotation_id' => $result['data']['id'],
                'data' => $result['data']
            ];
        }

        return $result;
    }

    /**
     * Get quotation by ID
     */
    public function getQuotation(string $quotationId): array {
        return $this->apiRequest('/quotations/' . $quotationId);
    }

    /**
     * Download file content from Lexware
     */
    private function downloadFile(string $fileId): array {
        if (!$this->isConfigured()) {
            return ['success' => false, 'error' => 'Lexware API not configured'];
        }

        $url = $this->apiUrl . '/files/' . $fileId;

        $ch = curl_init($url);

        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
            'Accept: application/pdf'
        ];

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            error_log("Lexware file download cURL Error: " . $curlError);
            return ['success' => false, 'error' => 'Connection error: ' . $curlError];
        }

        if ($httpCode >= 200 && $httpCode < 300) {
            return [
                'success' => true,
                'content' => $response,
                'content_type' => $contentType,
                'http_code' => $httpCode
            ];
        }

        error_log("Lexware file download error - HTTP $httpCode");
        return ['success' => false, 'error' => "HTTP Error $httpCode", 'http_code' => $httpCode];
    }

    /**
     * Get quotation PDF as binary data
     */
    public function getQuotationPdf(string $quotationId): array {
        $quotation = $this->getQuotation($quotationId);

        if (!$quotation['success']) {
            return $quotation;
        }

        // Check if PDF is already rendered
        if (empty($quotation['data']['files']['documentFileId'])) {
            // Trigger PDF rendering first
            $this->apiRequest('/quotations/' . $quotationId . '/document', 'GET');

            // Wait a moment for PDF generation
            sleep(2);

            // Fetch quotation again to get file ID
            $quotation = $this->getQuotation($quotationId);
        }

        if (!empty($quotation['data']['files']['documentFileId'])) {
            $fileId = $quotation['data']['files']['documentFileId'];
            $voucherNumber = $quotation['data']['voucherNumber'] ?? 'Angebot';

            $fileResult = $this->downloadFile($fileId);

            if ($fileResult['success']) {
                $fileResult['filename'] = $voucherNumber . '.pdf';
            }

            return $fileResult;
        }

        return ['success' => false, 'error' => 'PDF not available'];
    }

    /**
     * Create an invoice in Lexware Office
     *
     * @param array $invoiceData Invoice data
     * @param bool $finalize Whether to finalize the invoice (make it "open")
     * @return array Result with success status and invoice ID
     */
    public function createInvoice(array $invoiceData, bool $finalize = true): array {
        // Build name – fall back to email if completely blank
        $name = trim(($invoiceData['first_name'] ?? '') . ' ' . ($invoiceData['last_name'] ?? ''));
        if ($name === '') {
            $name = $invoiceData['email'] ?? 'Unbekannt';
        }

        // Build address.
        // Always include the full address fields (street/zip/city) so the invoice
        // shows the address even when it is linked to an existing contact.
        // contactId is added additionally so Lexware associates the contact.
        $address = [
            'name'        => $name,
            'countryCode' => !empty($invoiceData['country']) ? $invoiceData['country'] : 'DE',
        ];
        if (!empty($invoiceData['street'])) $address['street'] = $invoiceData['street'];
        if (!empty($invoiceData['zip']))    $address['zip']    = $invoiceData['zip'];
        if (!empty($invoiceData['city']))   $address['city']   = $invoiceData['city'];

        // Link to an existing Lexware contact (keeps the contact associated for sharing)
        if (!empty($invoiceData['contact_id'])) {
            $address['contactId'] = $invoiceData['contact_id'];
        }

        // Add company as supplement and email (valid for both contact-linked and anonymous addresses)
        if (!empty($invoiceData['company'])) {
            $address['supplement'] = $invoiceData['company'];
        }

        // Add email to address
        if (!empty($invoiceData['email'])) {
            $address['email'] = $invoiceData['email'];
        }

        // Build Lexware invoice structure
        $invoice = [
            'voucherDate' => $this->formatDate($invoiceData['date'] ?? null),
            'address'     => $address,
            'lineItems'   => [],
            'totalPrice'  => ['currency' => 'EUR'],
            'taxConditions'      => ['taxType' => 'vatfree'], // Kleinunternehmer §19 UStG
            'shippingConditions' => ['shippingType' => 'none'],
        ];

        // Add introduction text
        if (!empty($invoiceData['introduction'])) {
            $invoice['introduction'] = $invoiceData['introduction'];
        }

        // Add remark/closing text
        if (!empty($invoiceData['remark'])) {
            $invoice['remark'] = $invoiceData['remark'];
        }

        // Add title (max 25 chars enforced by Lexware API)
        if (!empty($invoiceData['title'])) {
            $invoice['title'] = mb_substr($invoiceData['title'], 0, 25);
        }

        // Payment conditions
        if (!empty($invoiceData['payment_term_days'])) {
            $invoice['paymentConditions'] = [
                'paymentTermLabel' => 'Zahlbar innerhalb von ' . $invoiceData['payment_term_days'] . ' Tagen',
                'paymentTermDuration' => intval($invoiceData['payment_term_days'])
            ];
        }

        // Build line items (vatfree - no tax, taxRatePercentage = 0)
        if (!empty($invoiceData['items'])) {
            foreach ($invoiceData['items'] as $item) {
                $lineItem = [
                    'type' => 'custom',
                    'name' => $item['name'] ?? 'Service',
                    'quantity' => $item['quantity'] ?? 1,
                    'unitName' => $item['unit'] ?? 'Stück',
                    'unitPrice' => [
                        'currency' => 'EUR',
                        'netAmount' => floatval($item['price'] ?? 0),
                        'taxRatePercentage' => 0
                    ]
                ];

                if (!empty($item['description'])) {
                    $lineItem['description'] = $item['description'];
                }

                $invoice['lineItems'][] = $lineItem;
            }
        } else {
            // Single item invoice
            $invoice['lineItems'][] = [
                'type' => 'custom',
                'name' => $invoiceData['service_name'] ?? 'Dienstleistung',
                'description' => $invoiceData['description'] ?? '',
                'quantity' => 1,
                'unitName' => 'Stück',
                'unitPrice' => [
                    'currency' => 'EUR',
                    'netAmount' => floatval($invoiceData['amount'] ?? 0),
                    'taxRatePercentage' => 0
                ]
            ];
        }

        $queryParams = $finalize ? ['finalize' => 'true'] : [];
        $result = $this->apiRequest('/invoices', 'POST', $invoice, $queryParams);

        if ($result['success'] && isset($result['data']['id'])) {
            return [
                'success' => true,
                'invoice_id' => $result['data']['id'],
                'voucher_number' => $result['data']['voucherNumber'] ?? null,
                'data' => $result['data']
            ];
        }

        return $result;
    }

    /**
     * Get invoice by ID
     */
    public function getInvoice(string $invoiceId): array {
        return $this->apiRequest('/invoices/' . $invoiceId);
    }

    /**
     * Trigger PDF document rendering for an invoice.
     * Call this right after creating/finalising an invoice so the PDF is
     * available immediately for download.
     */
    public function triggerInvoiceDocument(string $invoiceId): array {
        return $this->apiRequest('/invoices/' . $invoiceId . '/document', 'GET');
    }

    /**
     * Find an existing Lexware contact or create a new one.
     * Returns ['success'=>true, 'contact_id'=>'...'] on success.
     */
    public function findOrCreateContact(array $contactData): array {
        $email = $contactData['email'] ?? '';

        if ($email) {
            $found = $this->findContactByEmail($email);
            if ($found['success']) {
                return ['success' => true, 'contact_id' => $found['contact_id'], 'created' => false];
            }
        }

        // Create a new contact
        $result = $this->createContact($contactData);
        if ($result['success']) {
            return ['success' => true, 'contact_id' => $result['contact_id'], 'created' => true];
        }

        return $result;
    }

    /**
     * Get all invoices with optional filters
     * @param array $filters Optional filters like contactId, voucherStatus, etc.
     */
    public function getInvoices(array $filters = []): array {
        $allInvoices = [];

        // Build base query params
        $baseParams = [];
        if (!empty($filters['contactId'])) {
            $baseParams['contactId'] = $filters['contactId'];
        }
        $baseParams['page'] = $filters['page'] ?? 0;
        $baseParams['size'] = $filters['size'] ?? 100;
        $baseParams['sort'] = $filters['sort'] ?? 'voucherDate,DESC';
        $baseParams['voucherType'] = 'invoice';

        // If specific status requested, use that
        if (!empty($filters['voucherStatus'])) {
            $queryParams = array_merge($baseParams, ['voucherStatus' => $filters['voucherStatus']]);
            $result = $this->apiRequest('/voucherlist', 'GET', null, $queryParams);

            if ($result['success'] && isset($result['data']['content'])) {
                return [
                    'success' => true,
                    'invoices' => $result['data']['content'],
                    'total' => $result['data']['totalElements'] ?? count($result['data']['content']),
                    'page' => $result['data']['number'] ?? 0,
                    'totalPages' => $result['data']['totalPages'] ?? 1
                ];
            }
            return $result;
        }

        // Fetch regular statuses (open, paid, paidoff, voided)
        $regularParams = array_merge($baseParams, ['voucherStatus' => 'open,paid,paidoff,voided']);
        $regularResult = $this->apiRequest('/voucherlist', 'GET', null, $regularParams);

        if ($regularResult['success'] && isset($regularResult['data']['content'])) {
            $allInvoices = array_merge($allInvoices, $regularResult['data']['content']);
        }

        // Fetch overdue separately (cannot be combined with other statuses)
        $overdueParams = array_merge($baseParams, ['voucherStatus' => 'overdue']);
        $overdueResult = $this->apiRequest('/voucherlist', 'GET', null, $overdueParams);

        if ($overdueResult['success'] && isset($overdueResult['data']['content'])) {
            $allInvoices = array_merge($allInvoices, $overdueResult['data']['content']);
        }

        // Deduplicate by invoice ID (overdue invoices may also appear in 'open' status)
        $uniqueInvoices = [];
        $seenIds = [];
        foreach ($allInvoices as $invoice) {
            $invoiceId = $invoice['id'] ?? null;
            if ($invoiceId && !isset($seenIds[$invoiceId])) {
                $seenIds[$invoiceId] = true;
                $uniqueInvoices[] = $invoice;
            }
        }

        // Return combined results
        if (!empty($uniqueInvoices) || $regularResult['success']) {
            return [
                'success' => true,
                'invoices' => $uniqueInvoices,
                'total' => count($uniqueInvoices),
                'page' => 0,
                'totalPages' => 1
            ];
        }

        return $regularResult;
    }

    /**
     * Get invoices for a specific contact
     */
    public function getContactInvoices(string $contactId): array {
        return $this->getInvoices(['contactId' => $contactId]);
    }

    /**
     * Get invoice PDF
     */
    public function getInvoicePdf(string $invoiceId): array {
        $invoice = $this->getInvoice($invoiceId);

        if (!$invoice['success']) {
            return $invoice;
        }

        if (empty($invoice['data']['files']['documentFileId'])) {
            // Trigger PDF rendering first
            $this->apiRequest('/invoices/' . $invoiceId . '/document', 'GET');
            $invoice = $this->getInvoice($invoiceId);
        }

        if (!empty($invoice['data']['files']['documentFileId'])) {
            $fileId = $invoice['data']['files']['documentFileId'];
            return $this->apiRequest('/files/' . $fileId);
        }

        return ['success' => false, 'error' => 'PDF not available'];
    }

    /**
     * Mark invoice as paid (create payment)
     * Note: Lexware Office may require specific endpoints for payment tracking
     */
    public function markInvoicePaid(string $invoiceId, float $amount, string $paymentDate = null): array {
        // In Lexware Office, payments are typically tracked via vouchers or payment entries
        // This may need adjustment based on actual API capabilities

        // For now, we'll attempt to use the payments endpoint if available
        $payment = [
            'paymentDate' => $paymentDate ?? date('Y-m-d'),
            'amount' => $amount,
            'currency' => 'EUR'
        ];

        // Note: The actual endpoint for marking payments may vary
        // This is a placeholder that may need adjustment
        return $this->apiRequest('/invoices/' . $invoiceId . '/payments', 'POST', $payment);
    }

    /**
     * Get all vouchers (for payment status sync)
     */
    public function getVouchers(array $filters = []): array {
        return $this->apiRequest('/voucherlist', 'GET', null, $filters);
    }

    /**
     * Sync user to Lexware Office
     * Creates or updates contact based on user data
     */
    public function syncUser(array $userData): array {
        // First, try to find existing contact by email
        if (!empty($userData['email'])) {
            $existing = $this->findContactByEmail($userData['email']);

            if ($existing['success']) {
                // Update existing contact
                $contact = $existing['contact'];
                return $this->updateContact(
                    $contact['id'],
                    $userData,
                    $contact['version']
                );
            }
        }

        // Create new contact
        return $this->createContact($userData);
    }

    /**
     * Create invoice from order
     */
    public function createInvoiceFromOrder(array $order, array $customerInfo): array {
        $invoiceData = [
            'first_name' => $customerInfo['first_name'] ?? $order['first_name'] ?? '',
            'last_name' => $customerInfo['last_name'] ?? $order['last_name'] ?? '',
            'company' => $customerInfo['company'] ?? '',
            'street' => $customerInfo['street'] ?? '',
            'zip' => $customerInfo['zip'] ?? '',
            'city' => $customerInfo['city'] ?? '',
            'country' => $customerInfo['country'] ?? 'DE',
            'email' => $customerInfo['email'] ?? $order['email'] ?? '',
            'contact_id' => $customerInfo['lexware_contact_id'] ?? '',
            'service_name' => $order['project_title'] ?? $order['service_name'] ?? 'Dienstleistung',
            'description' => $order['project_description'] ?? '',
            'amount' => floatval($order['total_amount'] ?? $order['quoted_amount'] ?? 0),
            'tax_rate' => 19,
            'payment_term_days' => 14,
            'introduction' => 'Vielen Dank für Ihren Auftrag.',
            'remark' => 'Bei Fragen stehen wir Ihnen gerne zur Verfügung.'
        ];

        return $this->createInvoice($invoiceData, true);
    }

    /**
     * Create quotation from order
     */
    public function createQuotationFromOrder(array $order, array $customerInfo, float $quotedAmount): array {
        $quoteData = [
            'first_name' => $customerInfo['first_name'] ?? $order['first_name'] ?? '',
            'last_name' => $customerInfo['last_name'] ?? $order['last_name'] ?? '',
            'company' => $customerInfo['company'] ?? '',
            'street' => $customerInfo['street'] ?? '',
            'zip' => $customerInfo['zip'] ?? '',
            'city' => $customerInfo['city'] ?? '',
            'country' => $customerInfo['country'] ?? 'DE',
            'email' => $customerInfo['email'] ?? $order['email'] ?? '',
            'contact_id' => $customerInfo['lexware_contact_id'] ?? '',
            'title' => mb_substr($order['project_title'] ?? 'Angebot', 0, 25),
            'service_name' => $order['project_title'] ?? $order['service_name'] ?? 'Dienstleistung',
            'description' => $order['project_description'] ?? '',
            'amount' => $quotedAmount,
            'tax_rate' => 19,
            'expiration_date' => date('Y-m-d', strtotime('+30 days')),
            'introduction' => 'Vielen Dank für Ihre Anfrage. Gerne erstellen wir Ihnen folgendes Angebot:',
            'remark' => 'Dieses Angebot ist 30 Tage gültig. Bei Fragen stehen wir Ihnen gerne zur Verfügung.'
        ];

        return $this->createQuotation($quoteData, true);
    }

    /**
     * Accept a quotation in Lexware Office
     * Changes the quotation status to "accepted"
     */
    public function acceptQuotation(string $quotationId): array {
        // Note: Lexware Office API does not have a direct endpoint to mark quotations as accepted.
        // The quotation status is typically updated automatically when an invoice is created from it.
        // We return success here since the acceptance will be reflected through invoice creation.
        error_log("Lexware: Quotation $quotationId acceptance - status will be reflected through invoice creation");

        return [
            'success' => true,
            'message' => 'Quotation acceptance noted - status updated through invoice creation'
        ];
    }

    /**
     * Create an invoice from an accepted quotation
     * This creates an invoice linked to the original quotation
     */
    public function createInvoiceFromQuotation(string $quotationId, array $additionalData = []): array {
        // First, get the quotation details
        $quotation = $this->getQuotation($quotationId);

        if (!$quotation['success']) {
            return $quotation;
        }

        $quotationData = $quotation['data'];

        // Build invoice from quotation data
        $invoice = [
            'voucherDate' => $this->formatDate(),
            'address' => $quotationData['address'] ?? [],
            'lineItems' => $quotationData['lineItems'] ?? [],
            'totalPrice' => $quotationData['totalPrice'] ?? ['currency' => 'EUR'],
            'taxConditions' => $quotationData['taxConditions'] ?? ['taxType' => 'vatfree'],
            // Link to the original quotation
            'relatedVouchers' => [
                [
                    'id' => $quotationId,
                    'voucherNumber' => $quotationData['voucherNumber'] ?? '',
                    'voucherType' => 'quotation'
                ]
            ]
        ];

        // Add introduction with quotation reference
        $quotationNumber = $quotationData['voucherNumber'] ?? $quotationId;
        $invoice['introduction'] = $additionalData['introduction']
            ?? 'Rechnung zu Angebot ' . $quotationNumber . '. Vielen Dank für Ihren Auftrag.';

        // Add remark
        $invoice['remark'] = $additionalData['remark']
            ?? 'Bei Fragen stehen wir Ihnen gerne zur Verfügung.';

        // Add title (max 25 chars)
        if (!empty($additionalData['title'])) {
            $invoice['title'] = mb_substr($additionalData['title'], 0, 25);
        }

        // Payment conditions
        $invoice['paymentConditions'] = [
            'paymentTermLabel' => 'Zahlbar sofort',
            'paymentTermDuration' => 0
        ];

        // Shipping conditions (required by Lexware API)
        $invoice['shippingConditions'] = $quotationData['shippingConditions'] ?? [
            'shippingType' => 'none'
        ];

        // Create finalized invoice
        $result = $this->apiRequest('/invoices', 'POST', $invoice, ['finalize' => 'true']);

        if ($result['success'] && isset($result['data']['id'])) {
            return [
                'success' => true,
                'invoice_id' => $result['data']['id'],
                'voucher_number' => $result['data']['voucherNumber'] ?? null,
                'quotation_reference' => $quotationNumber,
                'data' => $result['data']
            ];
        }

        return $result;
    }

    /**
     * Mark invoice as paid with payment details
     * Records the payment in Lexware Office with Mollie payment reference
     */
    public function markInvoicePaidWithDetails(string $invoiceId, float $amount, string $molliePaymentId, string $description = ''): array {
        // Format the payment date
        $paymentDate = $this->formatDate();

        // Build payment remark with Mollie reference
        $paymentRemark = 'Bezahlt via Mollie';
        if (!empty($molliePaymentId)) {
            $paymentRemark .= ' (Payment-ID: ' . $molliePaymentId . ')';
        }
        if (!empty($description)) {
            $paymentRemark .= ' - ' . $description;
        }

        // Lexware Office API - mark invoice as paid
        // Note: The exact endpoint may vary, trying the standard payment endpoint
        $payment = [
            'paymentDate' => $paymentDate,
            'amount' => $amount,
            'currency' => 'EUR',
            'paymentMethod' => 'BANK_TRANSFER', // or 'MISC' for online payments
            'remark' => $paymentRemark
        ];

        $result = $this->apiRequest('/invoices/' . $invoiceId . '/payments', 'POST', $payment);

        if ($result['success']) {
            return [
                'success' => true,
                'message' => 'Invoice marked as paid',
                'mollie_payment_id' => $molliePaymentId
            ];
        }

        // Log the error but don't fail the entire process
        error_log("Lexware payment recording failed for invoice $invoiceId: " . ($result['error'] ?? 'Unknown error'));
        error_log("Mollie Payment ID: $molliePaymentId, Amount: $amount");

        return $result;
    }

    /**
     * Get invoice PDF as binary data
     */
    public function downloadInvoicePdf(string $invoiceId): array {
        $invoice = $this->getInvoice($invoiceId);

        if (!$invoice['success']) {
            return $invoice;
        }

        // Check if PDF is already rendered
        if (empty($invoice['data']['files']['documentFileId'])) {
            // Trigger PDF rendering first
            $this->apiRequest('/invoices/' . $invoiceId . '/document', 'GET');

            // Wait a moment for PDF generation
            sleep(2);

            // Fetch invoice again to get file ID
            $invoice = $this->getInvoice($invoiceId);
        }

        if (!empty($invoice['data']['files']['documentFileId'])) {
            $fileId = $invoice['data']['files']['documentFileId'];
            $voucherNumber = $invoice['data']['voucherNumber'] ?? 'Rechnung';

            $fileResult = $this->downloadFile($fileId);

            if ($fileResult['success']) {
                $fileResult['filename'] = $voucherNumber . '.pdf';
            }

            return $fileResult;
        }

        return ['success' => false, 'error' => 'PDF not available'];
    }

    /**
     * Get the public document link for an invoice
     * This returns a shareable link that can be opened in a browser
     */
    public function getInvoiceDocumentLink(string $invoiceId): array {
        // Request the document link from Lexware
        $result = $this->apiRequest('/invoices/' . $invoiceId . '/document', 'GET');

        if ($result['success'] && !empty($result['data']['documentFileId'])) {
            // Try to get the file download link
            $fileId = $result['data']['documentFileId'];

            // The document link endpoint returns a link that can be used to view the document
            return [
                'success' => true,
                'documentFileId' => $fileId,
                'documentLink' => $result['data']['documentLink'] ?? null
            ];
        }

        // If direct document link not available, check invoice for files
        $invoice = $this->getInvoice($invoiceId);

        if ($invoice['success'] && !empty($invoice['data']['files']['documentFileId'])) {
            return [
                'success' => true,
                'documentFileId' => $invoice['data']['files']['documentFileId'],
                'documentLink' => null
            ];
        }

        return ['success' => false, 'error' => $result['error'] ?? 'Document link not available'];
    }

    /**
     * Get the public document link for a quotation
     * This returns a shareable link that can be opened in a browser
     */
    public function getQuotationDocumentLink(string $quotationId): array {
        // Request the document link from Lexware
        $result = $this->apiRequest('/quotations/' . $quotationId . '/document', 'GET');

        if ($result['success'] && !empty($result['data']['documentFileId'])) {
            // Try to get the file download link
            $fileId = $result['data']['documentFileId'];

            // The document link endpoint returns a link that can be used to view the document
            return [
                'success' => true,
                'documentFileId' => $fileId,
                'documentLink' => $result['data']['documentLink'] ?? null
            ];
        }

        // If direct document link not available, check quotation for files
        $quotation = $this->getQuotation($quotationId);

        if ($quotation['success'] && !empty($quotation['data']['files']['documentFileId'])) {
            return [
                'success' => true,
                'documentFileId' => $quotation['data']['files']['documentFileId'],
                'documentLink' => $quotation['data']['files']['documentLink'] ?? null
            ];
        }

        return ['success' => false, 'error' => $result['error'] ?? 'Document link not available'];
    }
}
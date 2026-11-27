<?php
/**
 * Skrime API Service for Domain Operations
 * Documentation: https://skrime.eu/docs
 *
 * API Endpoints:
 * - GET  /domain/pricelist - Get domain price list
 * - POST /domain/check     - Check domain availability
 *
 * Authentication: Bearer Token in Authorization header
 */
class SkrimeService
{
    private $apiKey;
    private $apiUrl;
    private $cacheDir;
    private $cacheDuration = 900; // 15 minutes cache

    public function __construct()
    {
        $this->apiKey = SKRIME_API_KEY;
        $this->apiUrl = rtrim(SKRIME_API_URL, '/');
        $this->cacheDir = __DIR__ . '/../cache';

        // Create cache directory if it doesn't exist
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0755, true);
        }
    }

    /**
     * Get cached data if available and not expired
     */
    private function getFromCache($key)
    {
        $cacheFile = $this->cacheDir . '/' . md5($key) . '.cache';

        if (file_exists($cacheFile)) {
            $data = @file_get_contents($cacheFile);
            if ($data) {
                $cached = @unserialize($data);
                if ($cached && isset($cached['expires']) && $cached['expires'] > time()) {
                    return $cached['data'];
                }
            }
            // Cache expired, delete file
            @unlink($cacheFile);
        }

        return null;
    }

    /**
     * Save data to cache
     */
    private function saveToCache($key, $data)
    {
        $cacheFile = $this->cacheDir . '/' . md5($key) . '.cache';
        $cacheData = [
            'expires' => time() + $this->cacheDuration,
            'data' => $data
        ];
        @file_put_contents($cacheFile, serialize($cacheData));
    }

    /**
     * Make an API request to Skrime with JSON body (for GET requests with body)
     * Some Skrime endpoints use GET with JSON body
     */
    private function requestWithBody($endpoint, $method = 'GET', $data = null)
    {
        $url = $this->apiUrl . $endpoint;

        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
            'Content-Type: application/json',
            'Accept: application/json'
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);

        if ($data) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        error_log("Skrime API Request: $method $url - Data: " . json_encode($data));
        error_log("Skrime API Response: $httpCode - " . substr($response, 0, 500));

        if ($error) {
            error_log("Skrime API cURL Error: " . $error);
            return ['success' => false, 'error' => $error];
        }

        $decoded = json_decode($response, true);

        if (isset($decoded['state']) && $decoded['state'] === 'success') {
            return [
                'success' => true,
                'data' => $decoded['data'] ?? [],
                'response' => $decoded['response'] ?? '',
                'http_code' => $httpCode
            ];
        }

        if ($httpCode >= 400 || (isset($decoded['state']) && $decoded['state'] !== 'success')) {
            $errorMsg = $decoded['response'] ?? $decoded['message'] ?? $decoded['error'] ?? 'API Error';
            error_log("Skrime API Error: $httpCode - $errorMsg");
            return [
                'success' => false,
                'error' => $errorMsg,
                'http_code' => $httpCode
            ];
        }

        return [
            'success' => true,
            'data' => $decoded,
            'http_code' => $httpCode
        ];
    }

    /**
     * Make an API request to Skrime
     */
    private function request($endpoint, $method = 'GET', $data = null)
    {
        $url = $this->apiUrl . $endpoint;

        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
            'Content-Type: application/json',
            'Accept: application/json'
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($data) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            }
        } elseif ($method === 'PUT') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
            if ($data) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            }
        } elseif ($method === 'DELETE') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        // Log request for debugging
        error_log("Skrime API Request: $method $url - Data: " . json_encode($data));
        error_log("Skrime API Response: $httpCode - " . substr($response, 0, 500));

        if ($error) {
            error_log("Skrime API cURL Error: " . $error);
            return ['success' => false, 'error' => $error];
        }

        $decoded = json_decode($response, true);

        // Check if response indicates success
        if (isset($decoded['state']) && $decoded['state'] === 'success') {
            return [
                'success' => true,
                'data' => $decoded['data'] ?? [],
                'response' => $decoded['response'] ?? '',
                'http_code' => $httpCode
            ];
        }

        // Handle error response
        if ($httpCode >= 400 || (isset($decoded['state']) && $decoded['state'] !== 'success')) {
            $errorMsg = $decoded['response'] ?? $decoded['message'] ?? $decoded['error'] ?? 'API Error';
            error_log("Skrime API Error: $httpCode - $errorMsg");
            return [
                'success' => false,
                'error' => $errorMsg,
                'http_code' => $httpCode
            ];
        }

        return [
            'success' => true,
            'data' => $decoded,
            'http_code' => $httpCode
        ];
    }

    /**
     * Get domain price list from Skrime API
     * Endpoint: GET /domain/pricelist
     *
     * Response format:
     * {
     *   "response": "Successfully fetched pricelist",
     *   "state": "success",
     *   "data": [
     *     {
     *       "tld": "de",
     *       "create": "0.00",
     *       "renew": "0.00",
     *       "transfer": "0.00",
     *       "restore": "0.00",
     *       "offer": false,
     *       "offerTypes": []
     *     }
     *   ]
     * }
     */
    public function getDomainPrices()
    {
        // Check cache first
        $cacheKey = 'skrime_domain_prices';
        $cached = $this->getFromCache($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $result = $this->request('/domain/pricelist', 'GET');

        if (!$result['success']) {
            return $result;
        }

        // Transform data to consistent format
        $prices = [];
        foreach ($result['data'] as $item) {
            $tld = $item['tld'] ?? '';
            if (!str_starts_with($tld, '.')) {
                $tld = '.' . $tld;
            }

            $prices[] = [
                'tld' => $tld,
                'price_register' => floatval($item['create'] ?? 0),
                'price_renewal' => floatval($item['renew'] ?? 0),
                'price_transfer' => floatval($item['transfer'] ?? 0),
                'price_restore' => floatval($item['restore'] ?? 0),
                'offer' => $item['offer'] ?? false,
                'offerTypes' => $item['offerTypes'] ?? []
            ];
        }

        $response = [
            'success' => true,
            'prices' => $prices
        ];

        // Save to cache for 15 minutes
        $this->saveToCache($cacheKey, $response);

        return $response;
    }

    /**
     * Check domain availability
     * Endpoint: POST /domain/check
     *
     * Request: { "domain": "domain.tld" }
     *
     * Response format:
     * {
     *   "response": "Successfully fetched domain check",
     *   "state": "success",
     *   "data": {
     *     "domain": "domain.tld",
     *     "available": false,
     *     "premium": false
     *   }
     * }
     */
    public function checkDomainAvailability($domain)
    {
        // Sanitize domain name
        $domain = strtolower(trim($domain));

        if (empty($domain)) {
            return ['success' => false, 'error' => 'Invalid domain name'];
        }

        $result = $this->request('/domain/check', 'POST', [
            'domain' => $domain
        ]);

        if (!$result['success']) {
            return $result;
        }

        return [
            'success' => true,
            'domain' => $result['data']['domain'] ?? $domain,
            'available' => $result['data']['available'] ?? false,
            'premium' => $result['data']['premium'] ?? false
        ];
    }

    /**
     * Get prices for specific TLDs only
     * Filters the price list to only include specified TLDs
     */
    public function getPricesForTlds(array $tlds)
    {
        $result = $this->getDomainPrices();

        if (!$result['success']) {
            return $result;
        }

        // Normalize TLDs (ensure they start with .)
        $normalizedTlds = array_map(function($tld) {
            return str_starts_with($tld, '.') ? $tld : '.' . $tld;
        }, $tlds);

        $filteredPrices = array_filter($result['prices'], function($price) use ($normalizedTlds) {
            return in_array($price['tld'], $normalizedTlds);
        });

        return [
            'success' => true,
            'prices' => array_values($filteredPrices)
        ];
    }

    /**
     * Check if API key is configured
     */
    public function isConfigured()
    {
        return !empty($this->apiKey);
    }

    /**
     * Order a domain (register or transfer)
     * Endpoint: POST /domain/order
     *
     * Request format:
     * {
     *   "domain": "domain.tld",
     *   "authCode": "ABC123XYZ",  // Optional, for transfers only
     *   "contact": {
     *     "company": "Firma GmbH",  // Optional
     *     "firstname": "Max",
     *     "lastname": "Mustermann",
     *     "street": "Musterstrasse",
     *     "number": "1a",
     *     "postcode": "12345",
     *     "city": "Musterort",
     *     "state": "Musterstaat",
     *     "country": "DE",
     *     "email": "max@domain.tld",
     *     "phone": "+49.123456789"
     *   },
     *   "nameserver": ["nameserver01.eu", ...],  // Optional
     *   "tos": true,
     *   "cancellation": true
     * }
     *
     * Response format:
     * {
     *   "response": "Successfully ordered product",
     *   "state": "success",
     *   "data": {
     *     "id": "XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX",
     *     "type": "domain",
     *     "state": "active",
     *     "productInfo": { "domain": "domain.tld", "handle": "..." },
     *     "price": "0.00",
     *     "duration": "12",
     *     "expireAt": "2024-01-01 00:00:00",
     *     "days": "365",
     *     "autoRenew": false
     *   }
     * }
     */
    public function orderDomain($domain, $contact, $authCode = null, $nameservers = null)
    {
        // Sanitize domain name
        $domain = strtolower(trim($domain));

        if (empty($domain)) {
            return ['success' => false, 'error' => 'Invalid domain name'];
        }

        // Build request data
        $requestData = [
            'domain' => $domain,
            'contact' => [
                'firstname' => $contact['firstname'] ?? '',
                'lastname' => $contact['lastname'] ?? '',
                'street' => $contact['street'] ?? '',
                'number' => $contact['number'] ?? '',
                'postcode' => $contact['postcode'] ?? '',
                'city' => $contact['city'] ?? '',
                'state' => $contact['state'] ?? '',
                'country' => $contact['country'] ?? 'DE',
                'email' => $contact['email'] ?? '',
                'phone' => $contact['phone'] ?? ''
            ],
            'tos' => true,
            'cancellation' => true
        ];

        // Add company if provided
        if (!empty($contact['company'])) {
            $requestData['contact']['company'] = $contact['company'];
        }

        // Add auth code for transfers
        if (!empty($authCode)) {
            $requestData['authCode'] = $authCode;
        }

        // Add nameservers if provided, otherwise use Skrime defaults
        if (!empty($nameservers) && is_array($nameservers)) {
            $requestData['nameserver'] = $nameservers;
        } else {
            // Use Skrime's default nameservers
            $requestData['nameserver'] = [
                'nameserver01.eu',
                'nameserver02.eu',
                'nameserver03.eu',
                'nameserver04.eu',
                'nameserver05.eu',
                'nameserver06.eu'
            ];
        }

        $result = $this->request('/domain/order', 'POST', $requestData);

        if (!$result['success']) {
            return $result;
        }

        return [
            'success' => true,
            'order_id' => $result['data']['id'] ?? null,
            'domain' => $result['data']['productInfo']['domain'] ?? $domain,
            'state' => $result['data']['state'] ?? 'pending',
            'price' => floatval($result['data']['price'] ?? 0),
            'duration' => intval($result['data']['duration'] ?? 12),
            'expires_at' => $result['data']['expireAt'] ?? null,
            'auto_renew' => $result['data']['autoRenew'] ?? false,
            'response' => $result['response'] ?? 'Domain ordered successfully'
        ];
    }

    /**
     * Get default Skrime nameservers
     */
    public function getDefaultNameservers()
    {
        return [
            ['host' => 'nameserver01.eu', 'ipv4' => '135.125.183.171', 'ipv6' => '2001:41d0:701:1100::7fdd'],
            ['host' => 'nameserver02.eu', 'ipv4' => '51.75.23.130', 'ipv6' => '2001:41d0:304:200::604c'],
            ['host' => 'nameserver03.eu', 'ipv4' => '92.222.9.35', 'ipv6' => '2001:41d0:404:300::6d7'],
            ['host' => 'nameserver04.eu', 'ipv4' => '158.69.60.170', 'ipv6' => '2607:5300:201:3100::3115'],
            ['host' => 'nameserver05.eu', 'ipv4' => '146.59.92.48', 'ipv6' => '2001:41d0:601:1100::8c0'],
            ['host' => 'nameserver06.eu', 'ipv4' => '51.195.136.97', 'ipv6' => '2001:41d0:801:2000::5ba9']
        ];
    }

    // =========================================================================
    // Domain Management Methods
    // =========================================================================

    /**
     * Get domain details/info
     * Endpoint: POST /domain/info
     */
    public function getDomainInfo($domain)
    {
        $domain = strtolower(trim($domain));

        $result = $this->request('/domain/info', 'POST', [
            'domain' => $domain
        ]);

        if (!$result['success']) {
            return $result;
        }

        return [
            'success' => true,
            'data' => $result['data'] ?? []
        ];
    }

    /**
     * Get DNS records for a domain
     * Endpoint: GET /domain/dns with JSON body {"domain": "example.com"}
     *
     * Response data structure:
     * { "records": [{"name": "www", "type": "A", "data": "1.2.3.4"}, ...] }
     */
    public function getDnsRecords($domain)
    {
        $domain = strtolower(trim($domain));

        // Skrime API uses GET with JSON body
        $result = $this->requestWithBody('/domain/dns', 'GET', [
            'domain' => $domain
        ]);

        if (!$result['success']) {
            return $result;
        }

        // Normalize records - map 'data' to 'content' for consistency
        $records = $result['data']['records'] ?? $result['data'] ?? [];
        $normalizedRecords = [];

        if (is_array($records)) {
            foreach ($records as $index => $record) {
                $normalizedRecords[] = [
                    'id' => $record['id'] ?? $index,
                    'name' => $record['name'] ?? '',
                    'type' => $record['type'] ?? 'A',
                    'content' => $record['data'] ?? $record['content'] ?? '',
                    'ttl' => $record['ttl'] ?? 3600,
                    'priority' => $record['priority'] ?? null
                ];
            }
        }

        return [
            'success' => true,
            'records' => $normalizedRecords
        ];
    }

    /**
     * Update all DNS records for a domain
     * Endpoint: POST /domain/dns with JSON body {"domain": "example.com", "records": [...]}
     *
     * This replaces ALL records - not individual create/update/delete
     *
     * @param string $domain The domain name
     * @param array $records Array of records with: name, type, data
     */
    public function updateDnsRecords($domain, array $records)
    {
        $domain = strtolower(trim($domain));

        // Format records for Skrime API (uses 'data' not 'content')
        $formattedRecords = [];
        foreach ($records as $record) {
            $formattedRecords[] = [
                'name' => $record['name'] ?? '',
                'type' => strtoupper($record['type'] ?? 'A'),
                'data' => $record['data'] ?? $record['content'] ?? ''
            ];
        }

        $result = $this->request('/domain/dns', 'POST', [
            'domain' => $domain,
            'records' => $formattedRecords
        ]);

        if (!$result['success']) {
            return $result;
        }

        return [
            'success' => true,
            'message' => $result['response'] ?? 'DNS records updated'
        ];
    }

    /**
     * Add a single DNS record (fetches existing, adds new, saves all)
     */
    public function createDnsRecord($domain, $type, $name, $content, $ttl = 3600, $priority = null)
    {
        // Get existing records
        $existing = $this->getDnsRecords($domain);
        if (!$existing['success']) {
            return $existing;
        }

        // Add new record
        $records = $existing['records'] ?? [];
        $records[] = [
            'name' => $name,
            'type' => strtoupper($type),
            'data' => $content
        ];

        // Save all records
        return $this->updateDnsRecords($domain, $records);
    }

    /**
     * Update a single DNS record by index (fetches existing, modifies, saves all)
     */
    public function updateDnsRecord($domain, $recordIndex, $type, $name, $content, $ttl = 3600, $priority = null)
    {
        // Get existing records
        $existing = $this->getDnsRecords($domain);
        if (!$existing['success']) {
            return $existing;
        }

        $records = $existing['records'] ?? [];

        // Update the specific record
        if (isset($records[$recordIndex])) {
            $records[$recordIndex] = [
                'name' => $name,
                'type' => strtoupper($type),
                'data' => $content
            ];
        } else {
            return ['success' => false, 'error' => 'Record not found'];
        }

        // Save all records
        return $this->updateDnsRecords($domain, $records);
    }

    /**
     * Delete a single DNS record by index (fetches existing, removes, saves all)
     */
    public function deleteDnsRecord($domain, $recordIndex)
    {
        // Get existing records
        $existing = $this->getDnsRecords($domain);
        if (!$existing['success']) {
            return $existing;
        }

        $records = $existing['records'] ?? [];

        // Remove the specific record
        if (isset($records[$recordIndex])) {
            array_splice($records, $recordIndex, 1);
        } else {
            return ['success' => false, 'error' => 'Record not found'];
        }

        // Save all records
        return $this->updateDnsRecords($domain, $records);
    }

    /**
     * Get nameservers for a domain
     * Endpoint: GET /domain/nameserver with JSON body {"domain": "domain.tld"}
     *
     * Response: {"data": {"domain": "domain.tld", "nameserver": ["ns1.eu", ...]}}
     */
    public function getNameservers($domain)
    {
        $domain = strtolower(trim($domain));

        $result = $this->requestWithBody('/domain/nameserver', 'GET', [
            'domain' => $domain
        ]);

        if (!$result['success']) {
            return $result;
        }

        return [
            'success' => true,
            'nameservers' => $result['data']['nameserver'] ?? $result['data'] ?? []
        ];
    }

    /**
     * Update nameservers for a domain
     * Endpoint: POST /domain/nameserver
     *
     * Minimum 2 and maximum 6 nameservers required
     *
     * @param string $domain The domain name
     * @param array $nameservers Array of nameserver hostnames
     */
    public function updateNameservers($domain, array $nameservers)
    {
        $domain = strtolower(trim($domain));

        // Validate nameserver count
        if (count($nameservers) < 2) {
            return ['success' => false, 'error' => 'Mindestens 2 Nameserver erforderlich'];
        }
        if (count($nameservers) > 6) {
            return ['success' => false, 'error' => 'Maximal 6 Nameserver erlaubt'];
        }

        $result = $this->request('/domain/nameserver', 'POST', [
            'domain' => $domain,
            'nameserver' => array_values($nameservers)
        ]);

        if (!$result['success']) {
            return $result;
        }

        return [
            'success' => true,
            'message' => $result['response'] ?? 'Nameservers updated',
            'nameservers' => $result['data']['nameserver'] ?? []
        ];
    }

    /**
     * Get DNSSEC status for a domain
     * Endpoint: GET /domain/dnssec with JSON body {"domain": "domain.tld"}
     *
     * Response: {"data": {"domain": "domain.tld", "dnssec": {"flags": "257", "algorithm": "8", "publicKey": "..."}}}
     */
    public function getDnssec($domain)
    {
        $domain = strtolower(trim($domain));

        $result = $this->requestWithBody('/domain/dnssec', 'GET', [
            'domain' => $domain
        ]);

        if (!$result['success']) {
            return $result;
        }

        $dnssec = $result['data']['dnssec'] ?? null;

        return [
            'success' => true,
            'enabled' => !empty($dnssec),
            'dnssec' => $dnssec,
            'domain' => $result['data']['domain'] ?? $domain
        ];
    }

    /**
     * Enable/Update DNSSEC for a domain
     * Endpoint: POST /domain/dnssec
     *
     * Available flags: 256, 257
     * Available algorithms: 3, 5, 6, 7, 8, 10, 12, 13, 14, 15, 16, 17, 23
     *
     * @param string $domain The domain name
     * @param array $dnssec Optional DNSSEC settings: flags, algorithm, publicKey
     */
    public function enableDnssec($domain, $dnssec = null)
    {
        $domain = strtolower(trim($domain));

        $data = ['domain' => $domain];

        // If DNSSEC config is provided, use it; otherwise use defaults
        if ($dnssec && is_array($dnssec)) {
            $data['dnssec'] = [
                'flags' => $dnssec['flags'] ?? '257',
                'algorithm' => $dnssec['algorithm'] ?? '8',
                'publicKey' => $dnssec['publicKey'] ?? ''
            ];
        } else {
            // Default DNSSEC configuration
            $data['dnssec'] = [
                'flags' => '257',
                'algorithm' => '8',
                'publicKey' => ''
            ];
        }

        $result = $this->request('/domain/dnssec', 'POST', $data);

        if (!$result['success']) {
            return $result;
        }

        return [
            'success' => true,
            'message' => $result['response'] ?? 'DNSSEC enabled',
            'dnssec' => $result['data']['dnssec'] ?? null
        ];
    }

    /**
     * Disable DNSSEC for a domain
     * Endpoint: DELETE /domain/dnssec with JSON body {"domain": "domain.tld"}
     */
    public function disableDnssec($domain)
    {
        $domain = strtolower(trim($domain));

        $result = $this->requestWithBody('/domain/dnssec', 'DELETE', [
            'domain' => $domain
        ]);

        if (!$result['success']) {
            return $result;
        }

        return [
            'success' => true,
            'message' => $result['response'] ?? 'DNSSEC disabled'
        ];
    }

    /**
     * Get Auth-Code for a domain
     * Endpoint: GET /domain/authcode with JSON body {"domain": "domain.tld"}
     *
     * Response: {"data": {"domain": "domain.tld", "authcode": "ABC123XYZ"}}
     */
    public function getAuthCode($domain)
    {
        $domain = strtolower(trim($domain));

        $result = $this->requestWithBody('/domain/authcode', 'GET', [
            'domain' => $domain
        ]);

        if (!$result['success']) {
            return $result;
        }

        return [
            'success' => true,
            'auth_code' => $result['data']['authcode'] ?? $result['data']['authCode'] ?? null,
            'domain' => $result['data']['domain'] ?? $domain
        ];
    }

    /**
     * Get all domains from Skrime account
     * Endpoint: GET /domain/list
     */
    public function getDomainList()
    {
        $result = $this->request('/domain/list', 'GET');

        if (!$result['success']) {
            return $result;
        }

        return [
            'success' => true,
            'domains' => $result['data'] ?? []
        ];
    }
}
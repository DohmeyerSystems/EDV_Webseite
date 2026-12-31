<?php
/**
 * Client für die Domain-API von Skrime (https://skrime.eu/docs), Basis https://skrime.eu/api.
 *
 * Antworten von Skrime: {"response": "<Text>", "state": "success"|"error", "data": …}. Authentifizierung mit
 * Authorization: Bearer <SKRIME_API_KEY>. Preisliste und Verfügbarkeitsprüfung gehen auch ohne Schlüssel
 * (am 31.12.2026 geprüft); Bestellen, DNS, Nameserver und Auth-Code brauchen ihn.
 *
 * Geprüft gegen die echte API: GET /domain/pricelist, POST /domain/check. Die übrigen Endpunkte und Felder stammen
 * aus der Skrime-Doku, nach der die frühere Anbindung gebaut war (Doku hinter Cloudflare, hier nicht abrufbar);
 * vor dem ersten echten Auftrag mit scripts/skrime-check.php prüfen.
 *
 * Alle Methoden liefern ['success' => bool, …, 'error' => ?string, 'code' => ?string]; sie werfen nicht.
 */
class SkrimeService
{
    /** Nameserver von Skrime, wenn bei der Bestellung keine eigenen angegeben sind */
    public const DEFAULT_NAMESERVERS = ['nameserver01.eu', 'nameserver02.eu', 'nameserver03.eu', 'nameserver04.eu', 'nameserver05.eu', 'nameserver06.eu'];
    /** DNS-Eintragstypen, die der Kundenbereich anbietet */
    public const DNS_TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'CAA', 'NS'];

    private string $baseUrl;
    private string $apiKey;
    /** @var callable|null fn(string $method, string $url, array $headers, ?string $body): array{status:int, body:string} */
    private $transport;
    private ?string $cacheDir;

    public function __construct(?string $apiKey = null, ?string $baseUrl = null, ?callable $transport = null, ?string $cacheDir = null)
    {
        $this->apiKey    = $apiKey ?? (defined('SKRIME_API_KEY') ? SKRIME_API_KEY : '');
        $this->baseUrl   = rtrim($baseUrl ?? (defined('SKRIME_API_URL') ? SKRIME_API_URL : 'https://skrime.eu/api'), '/');
        $this->transport = $transport;
        $this->cacheDir  = $cacheDir ?? ($transport ? null : __DIR__ . '/../cache');
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    /** Domain klein, ohne Leerzeichen und Schema; IDN in Punycode, wenn intl da ist. Ungültig: '' */
    public static function normalizeDomain(string $domain): string
    {
        $domain = strtolower(trim($domain));
        $domain = preg_replace('#^https?://#', '', $domain);
        $domain = preg_replace('#^www\.#', '', $domain);
        $domain = rtrim(explode('/', $domain)[0], '.');
        if ($domain !== '' && preg_match('/[^\x20-\x7e]/', $domain) && function_exists('idn_to_ascii')) {
            $domain = (string) idn_to_ascii($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        }
        $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';
        return preg_match("/^$label(?:\\.$label)+$/", $domain) && strlen($domain) <= 253 ? $domain : '';
    }

    /** Endung einer Domain, wie Skrime sie in der Preisliste führt (de, co.uk): längste bekannte zuerst */
    public static function tldOf(string $domain, array $knownTlds = []): string
    {
        $parts = explode('.', $domain);
        for ($i = 1; $i < count($parts); $i++) {
            $candidate = implode('.', array_slice($parts, $i));
            if ($knownTlds === [] || in_array($candidate, $knownTlds, true)) {
                return $knownTlds === [] ? (string) end($parts) : $candidate;
            }
        }
        return (string) end($parts);
    }

    // ── Anfragen ──────────────────────────────────────────────────────────────

    /** Eine Anfrage; GET mit JSON-Körper ist bei Skrime üblich (z. B. /domain/dns) */
    public function request(string $method, string $path, ?array $body = null): array
    {
        $headers = ['Accept: application/json', 'Content-Type: application/json'];
        if ($this->apiKey !== '') {
            $headers[] = 'Authorization: Bearer ' . $this->apiKey;
        }
        $json = $body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        $raw = $this->transport
            ? ($this->transport)($method, $this->baseUrl . $path, $headers, $json)
            : $this->send($method, $this->baseUrl . $path, $headers, $json);
        if (isset($raw['error'])) {
            error_log("[Skrime] $method $path: " . $raw['error']);
            return ['success' => false, 'data' => null, 'error' => 'Skrime ist gerade nicht erreichbar.', 'code' => 'network'];
        }
        $status  = (int) $raw['status'];
        $decoded = json_decode((string) $raw['body'], true);
        if (is_array($decoded) && ($decoded['state'] ?? null) === 'success' && $status < 400) {
            return ['success' => true, 'data' => $decoded['data'] ?? null, 'message' => (string) ($decoded['response'] ?? ''), 'error' => null, 'code' => null];
        }
        $message = is_array($decoded) ? (string) ($decoded['response'] ?? $decoded['message'] ?? $decoded['error'] ?? '') : '';
        // Nur Status und Text von Skrime ins Protokoll, keine Kontaktdaten aus dem Körper
        error_log("[Skrime] $method $path → $status: " . mb_substr($message !== '' ? $message : (string) $raw['body'], 0, 300));
        $code = match (true) {
            $status === 401, $status === 403 => 'unauthorized',
            $status === 404                  => 'not_found',
            $status === 429                  => 'rate_limited',
            $status >= 500, $status === 0    => 'server',
            default                          => 'rejected',
        };
        return ['success' => false, 'data' => is_array($decoded) ? ($decoded['data'] ?? null) : null,
                'error' => $message !== '' ? $message : "Skrime antwortete mit HTTP $status", 'code' => $code, 'status' => $status];
    }

    private function send(string $method, string $url, array $headers, ?string $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 45,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $response = curl_exec($ch);
        $status   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);
        return $response === false ? ['error' => $error ?: 'Verbindung fehlgeschlagen'] : ['status' => $status, 'body' => (string) $response];
    }

    // ── Preise und Verfügbarkeit ──────────────────────────────────────────────

    /**
     * Einkaufspreise je Endung, 6 Stunden zwischengespeichert (JSON-Datei, kein unserialize).
     * Antwort: success, prices: [tld => [create, renew, transfer, restore, offer]] (Euro, wie Skrime sie nennt)
     */
    public function pricelist(): array
    {
        $cacheFile = $this->cacheDir ? $this->cacheDir . '/skrime-pricelist.json' : null;
        if ($cacheFile && is_file($cacheFile) && filemtime($cacheFile) > time() - 6 * 3600) {
            $cached = json_decode((string) file_get_contents($cacheFile), true);
            if (is_array($cached)) {
                return ['success' => true, 'prices' => $cached, 'error' => null, 'code' => null];
            }
        }
        $result = $this->request('GET', '/domain/pricelist');
        if (!$result['success'] || !is_array($result['data'])) {
            return ['success' => false, 'prices' => [], 'error' => $result['error'] ?? 'Keine Preisliste', 'code' => $result['code'] ?? 'server'];
        }
        $prices = [];
        foreach ($result['data'] as $item) {
            $tld = ltrim(strtolower((string) ($item['tld'] ?? '')), '.');
            if ($tld === '') continue;
            $prices[$tld] = [
                'create'   => (float) ($item['create'] ?? 0),
                'renew'    => (float) ($item['renew'] ?? 0),
                'transfer' => (float) ($item['transfer'] ?? 0),
                'restore'  => (float) ($item['restore'] ?? 0),
                'offer'    => !empty($item['offer']),
            ];
        }
        if ($cacheFile && (is_dir($this->cacheDir) || @mkdir($this->cacheDir, 0755, true))) {
            @file_put_contents($cacheFile, json_encode($prices), LOCK_EX);
        }
        return ['success' => true, 'prices' => $prices, 'error' => null, 'code' => null];
    }

    /** Verfügbarkeit: success, domain, available, premium */
    public function check(string $domain): array
    {
        $domain = self::normalizeDomain($domain);
        if ($domain === '') {
            return ['success' => false, 'error' => 'Ungültiger Domainname.', 'code' => 'invalid'];
        }
        $result = $this->request('POST', '/domain/check', ['domain' => $domain]);
        if (!$result['success']) {
            return $result;
        }
        return ['success' => true, 'domain' => (string) ($result['data']['domain'] ?? $domain),
                'available' => !empty($result['data']['available']), 'premium' => !empty($result['data']['premium']), 'error' => null, 'code' => null];
    }

    // ── Bestellen ─────────────────────────────────────────────────────────────

    /**
     * Domain registrieren oder mit Auth-Code umziehen (POST /domain/order).
     * $contact: company, firstname, lastname, street, number, postcode, city, state, country, email, phone (+49.5074…)
     * Antwort: success, order_id, state, expires_at, auto_renew, price (Einkauf), error, code
     */
    public function order(string $domain, array $contact, ?string $authCode = null, ?array $nameservers = null): array
    {
        $domain = self::normalizeDomain($domain);
        if ($domain === '') {
            return ['success' => false, 'error' => 'Ungültiger Domainname.', 'code' => 'invalid'];
        }
        $fields = ['firstname', 'lastname', 'street', 'number', 'postcode', 'city', 'state', 'country', 'email', 'phone'];
        $payload = [
            'domain'       => $domain,
            'contact'      => array_combine($fields, array_map(fn($f) => trim((string) ($contact[$f] ?? '')), $fields)),
            'nameserver'   => $nameservers ? array_values($nameservers) : self::DEFAULT_NAMESERVERS,
            'tos'          => true,
            'cancellation' => true,
        ];
        if (trim((string) ($contact['company'] ?? '')) !== '') {
            $payload['contact'] = ['company' => trim($contact['company'])] + $payload['contact'];
        }
        if ($authCode !== null && trim($authCode) !== '') {
            $payload['authCode'] = trim($authCode);
        }
        $result = $this->request('POST', '/domain/order', $payload);
        if (!$result['success']) {
            return $result;
        }
        $d = (array) $result['data'];
        return [
            'success'    => true,
            'order_id'   => isset($d['id']) ? (string) $d['id'] : null,
            'state'      => (string) ($d['state'] ?? 'pending'),
            'expires_at' => $d['expireAt'] ?? null,
            'auto_renew' => !empty($d['autoRenew']),
            'price'      => (float) ($d['price'] ?? 0),
            'error'      => null,
            'code'       => null,
        ];
    }

    // ── Verwaltung ────────────────────────────────────────────────────────────

    /** Angaben zur Domain bei Skrime (POST /domain/info): success, data */
    public function info(string $domain): array
    {
        return $this->request('POST', '/domain/info', ['domain' => self::normalizeDomain($domain)]);
    }

    /** DNS-Einträge (GET /domain/dns mit JSON-Körper): success, records: [{name, type, data}] */
    public function dnsRecords(string $domain): array
    {
        $result = $this->request('GET', '/domain/dns', ['domain' => self::normalizeDomain($domain)]);
        if (!$result['success']) {
            return $result + ['records' => []];
        }
        $records = [];
        foreach ((array) ($result['data']['records'] ?? $result['data'] ?? []) as $r) {
            if (!is_array($r)) continue;
            $records[] = ['name' => (string) ($r['name'] ?? ''), 'type' => strtoupper((string) ($r['type'] ?? 'A')), 'data' => (string) ($r['data'] ?? $r['content'] ?? '')];
        }
        return ['success' => true, 'records' => $records, 'error' => null, 'code' => null];
    }

    /** Alle DNS-Einträge ersetzen (POST /domain/dns); Skrime kennt nur das Ganze, keine einzelnen Einträge */
    public function setDnsRecords(string $domain, array $records): array
    {
        $clean = array_values(array_map(fn($r) => [
            'name' => (string) ($r['name'] ?? ''),
            'type' => strtoupper((string) ($r['type'] ?? 'A')),
            'data' => (string) ($r['data'] ?? ''),
        ], $records));
        return $this->request('POST', '/domain/dns', ['domain' => self::normalizeDomain($domain), 'records' => $clean]);
    }

    /** Nameserver (GET /domain/nameserver mit JSON-Körper): success, nameservers */
    public function nameservers(string $domain): array
    {
        $result = $this->request('GET', '/domain/nameserver', ['domain' => self::normalizeDomain($domain)]);
        if (!$result['success']) {
            return $result + ['nameservers' => []];
        }
        $list = $result['data']['nameserver'] ?? $result['data'] ?? [];
        return ['success' => true, 'nameservers' => array_values(array_filter(array_map('strval', (array) $list))), 'error' => null, 'code' => null];
    }

    /** Nameserver setzen (POST /domain/nameserver), 2 bis 6 */
    public function setNameservers(string $domain, array $nameservers): array
    {
        $nameservers = array_values(array_filter(array_map(fn($n) => strtolower(trim((string) $n)), $nameservers)));
        if (count($nameservers) < 2 || count($nameservers) > 6) {
            return ['success' => false, 'error' => 'Bitte 2 bis 6 Nameserver angeben.', 'code' => 'invalid'];
        }
        return $this->request('POST', '/domain/nameserver', ['domain' => self::normalizeDomain($domain), 'nameserver' => $nameservers]);
    }

    /** Auth-Code für den Umzug zu einem anderen Anbieter (GET /domain/authcode mit JSON-Körper) */
    public function authCode(string $domain): array
    {
        $result = $this->request('GET', '/domain/authcode', ['domain' => self::normalizeDomain($domain)]);
        if (!$result['success']) {
            return $result + ['auth_code' => null];
        }
        $code = $result['data']['authcode'] ?? $result['data']['authCode'] ?? (is_string($result['data']) ? $result['data'] : null);
        return ['success' => $code !== null && $code !== '', 'auth_code' => $code, 'error' => $code ? null : 'Skrime lieferte keinen Auth-Code.', 'code' => $code ? null : 'empty'];
    }

    /** Domains im Skrime-Konto (GET /domain/list) */
    public function domains(): array
    {
        $result = $this->request('GET', '/domain/list');
        return $result['success'] ? ['success' => true, 'domains' => (array) $result['data'], 'error' => null, 'code' => null] : $result + ['domains' => []];
    }
}

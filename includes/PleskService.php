<?php
class PleskService
{
    private string $host;
    private string $apiKey;

    public function __construct()
    {
        $this->host   = rtrim(defined('PLESK_HOST')    ? PLESK_HOST    : '', '/');
        $this->apiKey = defined('PLESK_API_KEY') ? PLESK_API_KEY : '';
    }

    /** Zertifikat prüfen, außer PLESK_VERIFY_TLS ist ausdrücklich aus (selbst signiertes Zertifikat) */
    private static function verifyTls(): bool
    {
        return !defined('PLESK_VERIFY_TLS') || PLESK_VERIFY_TLS;
    }

    public function isConfigured(): bool
    {
        return !empty($this->host) && !empty($this->apiKey);
    }

    private function request(string $endpoint, string $method = 'GET', ?array $body = null, int $timeout = 30): array
    {
        if (!$this->isConfigured()) {
            return ['success' => false, 'error' => 'Plesk nicht konfiguriert'];
        }

        $url = $this->host . '/api/v2' . $endpoint;
        $ch  = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => self::verifyTls(),
            CURLOPT_SSL_VERIFYHOST => self::verifyTls() ? 2 : 0,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-API-Key: ' . $this->apiKey,
            ],
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            return ['success' => false, 'error' => 'cURL: ' . $curlErr];
        }

        $decoded = json_decode($response, true);

        if ($httpCode >= 200 && $httpCode < 300) {
            return ['success' => true, 'data' => $decoded, 'code' => $httpCode];
        }

        $msg = $decoded['message'] ?? ($decoded['code'] ?? "HTTP $httpCode");
        error_log("[PleskService] $method $url → $httpCode | body: " . substr($response, 0, 500));
        return ['success' => false, 'error' => $msg, 'code' => $httpCode, 'data' => $decoded];
    }

    public function findClientByEmail(string $email): ?array
    {
        $result = $this->request('/clients');
        if ($result['success'] && is_array($result['data'])) {
            foreach ($result['data'] as $client) {
                if (isset($client['email']) && strtolower($client['email']) === strtolower($email)) {
                    return $client;
                }
            }
        }
        return null;
    }

    public function createClient(array $data): array
    {
        $username = $this->generateUsername($data['email'], $data['user_id'] ?? '');
        $password = $this->generatePassword();

        $body = [
            'name'     => $data['name'],
            'login'    => $username,
            'password' => $password,
            'email'    => $data['email'],
            'type'     => 'customer',
        ];

        if (!empty($data['company'])) {
            $body['company'] = $data['company'];
        }

        $result = $this->request('/clients', 'POST', $body);

        if ($result['success']) {
            return [
                'success'   => true,
                'client_id' => $result['data']['id'] ?? null,
                'username'  => $username,
                'password'  => $password,
                'existing'  => false,
            ];
        }

        return $result;
    }

    public function getOrCreateClient(array $data): array
    {
        $existing = $this->findClientByEmail($data['email']);
        if ($existing) {
            return [
                'success'   => true,
                'client_id' => $existing['id'],
                'username'  => $existing['username'] ?? $existing['login'] ?? null,
                'password'  => null,
                'existing'  => true,
            ];
        }
        return $this->createClient($data);
    }

    public function resetPassword(int|string $clientId): array
    {
        $newPassword = $this->generatePassword();
        // Try PUT with credentials wrapper
        $result = $this->request('/clients/' . $clientId, 'PUT', [
            'credentials' => ['password' => $newPassword],
        ]);
        if ($result['success']) {
            return ['success' => true, 'password' => $newPassword];
        }
        // Fallback: just return new password (caller saves to DB, customer uses login-link)
        return ['success' => true, 'password' => $newPassword, 'db_only' => true];
    }

    public function getLoginLink(int|string $clientId, ?string $login = null): array
    {
        // Direct login URL to Plesk panel login page
        $url = $this->host . '/login_up.php'
            . ($login ? '?login_name=' . urlencode($login) : '');
        return ['success' => true, 'url' => $url];
    }

    public function createSubscription(array $data): array
    {
        $body = [
            'name'             => $data['domain'],
            'service_plan'     => ['name' => $data['plan_name']],
            'hosting_type'     => 'virtual',
            'hosting_settings' => [
                'ftp_login'    => $data['ftp_login'],
                'ftp_password' => $data['ftp_password'],
            ],
        ];

        // Ohne client_id gehört das Abo dem Plesk-Admin (HostDesk-Instanzen: der Kunde bekommt keinen Plesk-Zugang)
        if (!empty($data['client_id'])) {
            $body['owner_client'] = ['id' => (int) $data['client_id']];
        }

        $result = $this->request('/domains', 'POST', $body);

        if ($result['success']) {
            return [
                'success'         => true,
                'subscription_id' => $result['data']['id'] ?? null,
            ];
        }

        return $result;
    }

    /** Domain bzw. Abo mit diesem Namen, falls es in Plesk schon existiert */
    public function findDomain(string $name): ?array
    {
        $result = $this->request('/domains?name=' . rawurlencode($name));
        if (!$result['success'] || !is_array($result['data'])) {
            return null;
        }
        $first = $result['data'][0] ?? $result['data'];
        return isset($first['id']) ? $first : null;
    }

    /** Erster MySQL/MariaDB-Server in Plesk: ['id' => …, 'host' => …, 'port' => …] */
    public function mysqlServer(): array
    {
        $result = $this->request('/dbservers');
        if (!$result['success']) {
            return $result;
        }
        foreach ((array) $result['data'] as $server) {
            if (in_array(strtolower((string) ($server['type'] ?? '')), ['mysql', 'mariadb'], true)) {
                return ['success' => true, 'id' => (int) $server['id'], 'host' => (string) ($server['host'] ?? 'localhost'),
                        'port' => (int) ($server['port'] ?? 3306)];
            }
        }
        return ['success' => false, 'error' => 'Kein MySQL-Server in Plesk gefunden'];
    }

    public function createDatabase(int $domainId, string $name, int $serverId): array
    {
        $result = $this->request('/databases', 'POST', [
            'name' => $name, 'type' => 'mysql', 'parent_domain' => ['id' => $domainId], 'server_id' => $serverId,
        ]);
        return $result['success'] ? ['success' => true, 'id' => (int) ($result['data']['id'] ?? 0)] : $result;
    }

    public function createDatabaseUser(int $databaseId, string $login, string $password): array
    {
        $result = $this->request('/dbusers', 'POST', ['login' => $login, 'password' => $password, 'database_id' => $databaseId]);
        return $result['success'] ? ['success' => true, 'id' => (int) ($result['data']['id'] ?? 0)] : $result;
    }

    /**
     * Plesk-Befehl über die REST-API (entspricht `plesk bin <command> <params…>`).
     * Plesk antwortet mit code (Exit-Code), stdout und stderr; erfolgreich nur bei code 0.
     */
    public function cli(string $command, array $params): array
    {
        $result = $this->request('/cli/' . rawurlencode($command) . '/call', 'POST', ['params' => array_values($params)], 300);
        if (!$result['success']) {
            return $result;
        }
        $code = (int) ($result['data']['code'] ?? 1);
        $out  = trim((string) ($result['data']['stdout'] ?? '') . "\n" . (string) ($result['data']['stderr'] ?? ''));
        return $code === 0 ? ['success' => true, 'output' => $out] : ['success' => false, 'error' => "Exit-Code $code: " . mb_substr($out, 0, 500)];
    }

    /** IPv4-Adresse des Plesk-Servers (für DNS-Hinweise und den Aufruf neuer Seiten vor der DNS-Umstellung) */
    public function serverIp(): ?string
    {
        if (defined('PLESK_SERVER_IP') && PLESK_SERVER_IP !== '') {
            return PLESK_SERVER_IP;
        }
        $host = parse_url($this->host, PHP_URL_HOST);
        if (!$host) {
            return null;
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $host;
        }
        $ip = gethostbyname($host);
        return $ip !== $host ? $ip : null;
    }

    /** Hostname des Plesk-Servers (FTP läuft auf derselben Maschine) */
    public function serverHost(): string
    {
        return (string) parse_url($this->host, PHP_URL_HOST);
    }

    public function getFtpUsers(int|string $domainId): array
    {
        return $this->request('/domains/' . $domainId . '/ftp-users');
    }

    public function deleteDomain(int|string $domainId): array
    {
        return $this->request('/domains/' . $domainId, 'DELETE');
    }

    public function generatePassword(): string
    {
        $lower   = 'abcdefghijklmnopqrstuvwxyz';
        $upper   = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $digits  = '0123456789';
        $special = '!@#$%&*';
        $all     = $lower . $upper . $digits . $special;

        $pwd  = $lower[random_int(0, strlen($lower) - 1)];
        $pwd .= $upper[random_int(0, strlen($upper) - 1)];
        $pwd .= $digits[random_int(0, strlen($digits) - 1)];
        $pwd .= $special[random_int(0, strlen($special) - 1)];

        for ($i = 4; $i < 16; $i++) {
            $pwd .= $all[random_int(0, strlen($all) - 1)];
        }

        return str_shuffle($pwd);
    }

    private function generateUsername(string $email, string $userId): string
    {
        $local  = preg_replace('/[^a-z0-9]/', '_', strtolower(explode('@', $email)[0]));
        $local  = substr($local, 0, 12);
        $suffix = substr(preg_replace('/[^a-z0-9]/i', '', $userId), -6);
        return $local . '_' . $suffix;
    }
}
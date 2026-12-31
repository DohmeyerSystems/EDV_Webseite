<?php
/**
 * Pterodactyl Panel API Service
 *
 * Handles all communication with Pterodactyl Panel for Discord Bot Hosting
 * Supports both Application API (admin) and Client API (user)
 */
require_once __DIR__ . '/secret-box.php';

/**
 * Custom exception for server suspended errors
 */
class ServerSuspendedException extends Exception
{
    public int $httpCode;

    public function __construct(string $message, int $httpCode = 409)
    {
        parent::__construct($message);
        $this->httpCode = $httpCode;
    }
}

class PterodactylService
{
    private $panelUrl;
    private $apiKey;
    private $clientApiKey;
    private $db;

    public function __construct($db = null)
    {
        $this->panelUrl = rtrim(PTERODACTYL_PANEL_URL, '/');
        $this->apiKey = PTERODACTYL_API_KEY;
        $this->clientApiKey = PTERODACTYL_CLIENT_API_KEY;
        $this->db = $db;
    }

    /**
     * Check if Pterodactyl is configured
     */
    public function isConfigured(): bool
    {
        return !empty($this->panelUrl) && !empty($this->apiKey);
    }

    // ==================== APPLICATION API (Admin) ====================

    /**
     * Make a request to the Application API
     */
    private function applicationRequest(string $method, string $endpoint, array $data = null): array
    {
        return $this->makeRequest($method, '/api/application' . $endpoint, $data, $this->apiKey);
    }

    /**
     * Make a request to the Client API
     */
    private function clientRequest(string $method, string $endpoint, array $data = null, string $apiKey = null): array
    {
        $key = $apiKey ?? $this->clientApiKey ?? $this->apiKey;
        return $this->makeRequest($method, '/api/client' . $endpoint, $data, $key);
    }

    /**
     * Core HTTP request method
     */
    private function makeRequest(string $method, string $endpoint, ?array $data, string $apiKey): array
    {
        $url = $this->panelUrl . $endpoint;

        $headers = [
            'Authorization: Bearer ' . $apiKey,
            'Accept: application/json',
            'Content-Type: application/json'
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        switch (strtoupper($method)) {
            case 'POST':
                curl_setopt($ch, CURLOPT_POST, true);
                if ($data) {
                    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                }
                break;
            case 'PATCH':
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
                if ($data) {
                    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                }
                break;
            case 'PUT':
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
                if ($data) {
                    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
                }
                break;
            case 'DELETE':
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
                break;
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new Exception('Pterodactyl API Error: ' . $error);
        }

        $decoded = json_decode($response, true);

        if ($httpCode >= 400) {
            $errorMsg = $decoded['errors'][0]['detail'] ?? 'Unknown API error';

            // Special handling for 409 - Server Suspended
            if ($httpCode === 409) {
                throw new ServerSuspendedException('SERVER_SUSPENDED: ' . $errorMsg, 409);
            }

            throw new Exception('Pterodactyl API Error (' . $httpCode . '): ' . $errorMsg);
        }

        return [
            'success' => true,
            'http_code' => $httpCode,
            'data' => $decoded
        ];
    }

    // ==================== USER MANAGEMENT ====================

    /**
     * Get a Pterodactyl user by email
     */
    public function getUserByEmail(string $email): ?array
    {
        $response = $this->applicationRequest('GET', '/users?filter[email]=' . urlencode($email));

        // Response structure: $response['data'] = {"data": [...], "meta": {...}}
        if ($response['success'] && isset($response['data']['data']) && count($response['data']['data']) > 0) {
            return $response['data']['data'][0]['attributes'] ?? null;
        }

        return null;
    }

    /**
     * Get or create a Pterodactyl user - finds existing user by email or creates new one
     */
    public function getOrCreateUser(string $userId, string $email, string $firstName, string $lastName): array
    {
        // First try to find existing user by email
        $existingUser = $this->getUserByEmail($email);

        if ($existingUser) {
            // Check if we have password stored in our database
            $localUser = null;
            if ($this->db) {
                $localUser = $this->db->prepare("
                    SELECT * FROM pterodactyl_users WHERE pterodactyl_user_id = ?
                ");
                $localUser->execute([$existingUser['id']]);
                $localUser = $localUser->fetch(PDO::FETCH_ASSOC);
            }

            // If no password stored, generate and update one
            if ($this->db && (!$localUser || empty($localUser['pterodactyl_password']))) {
                $newPassword = $this->generateSecurePassword();

                // Update password in Pterodactyl
                try {
                    $this->updateUserPassword($existingUser['id'], $newPassword);
                } catch (Exception $e) {
                    error_log("Failed to update Pterodactyl password: " . $e->getMessage());
                }

                // Store/update in database with new password
                $stmt = $this->db->prepare("
                    INSERT INTO pterodactyl_users (user_id, pterodactyl_user_id, pterodactyl_uuid, pterodactyl_username, pterodactyl_password)
                    VALUES (?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                    pterodactyl_user_id = VALUES(pterodactyl_user_id),
                    pterodactyl_uuid = VALUES(pterodactyl_uuid),
                    pterodactyl_username = VALUES(pterodactyl_username),
                    pterodactyl_password = VALUES(pterodactyl_password),
                    updated_at = NOW()
                ");
                $stmt->execute([
                    $userId,
                    $existingUser['id'],
                    $existingUser['uuid'],
                    $existingUser['username'],
                    secretSealFor($this->db, 'pterodactyl_users', 'pterodactyl_password', $newPassword)
                ]);

                $existingUser['password'] = $newPassword;
            } else {
                // User exists, just update mapping
                $stmt = $this->db->prepare("
                    INSERT INTO pterodactyl_users (user_id, pterodactyl_user_id, pterodactyl_uuid, pterodactyl_username)
                    VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                    pterodactyl_user_id = VALUES(pterodactyl_user_id),
                    pterodactyl_uuid = VALUES(pterodactyl_uuid),
                    pterodactyl_username = VALUES(pterodactyl_username),
                    updated_at = NOW()
                ");
                $stmt->execute([
                    $userId,
                    $existingUser['id'],
                    $existingUser['uuid'],
                    $existingUser['username']
                ]);

                // Add password from local database to returned data
                if ($localUser && !empty($localUser['pterodactyl_password'])) {
                    $existingUser['password'] = secretOpen($localUser['pterodactyl_password']);
                }
            }

            return $existingUser;
        }

        // User doesn't exist, create new one
        return $this->createUser($userId, $email, $firstName, $lastName);
    }

    /**
     * Update a Pterodactyl user's password
     */
    public function updateUserPassword(int $pterodactylUserId, string $newPassword): bool
    {
        $data = [
            'password' => $newPassword
        ];

        $response = $this->applicationRequest('PATCH', '/users/' . $pterodactylUserId, $data);
        return $response['success'];
    }

    /**
     * Create a Pterodactyl user for a Dohmeyer customer
     */
    public function createUser(string $userId, string $email, string $firstName, string $lastName): array
    {
        // Generate a unique username
        $username = 'ds_' . substr(md5($userId), 0, 8);

        // Generate a secure random password
        $password = $this->generateSecurePassword();

        $data = [
            'email' => $email,
            'username' => $username,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'password' => $password,
            'external_id' => $userId
        ];

        $response = $this->applicationRequest('POST', '/users', $data);

        if ($response['success'] && isset($response['data']['attributes'])) {
            $pterodactylUser = $response['data']['attributes'];

            // Add password to returned user data (not from API response)
            $pterodactylUser['password'] = $password;

            // Store mapping in database with password
            if ($this->db) {
                $stmt = $this->db->prepare("
                    INSERT INTO pterodactyl_users (user_id, pterodactyl_user_id, pterodactyl_uuid, pterodactyl_username, pterodactyl_password)
                    VALUES (?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                    pterodactyl_user_id = VALUES(pterodactyl_user_id),
                    pterodactyl_uuid = VALUES(pterodactyl_uuid),
                    pterodactyl_username = VALUES(pterodactyl_username),
                    pterodactyl_password = VALUES(pterodactyl_password),
                    updated_at = NOW()
                ");
                $stmt->execute([
                    $userId,
                    $pterodactylUser['id'],
                    $pterodactylUser['uuid'],
                    $pterodactylUser['username'],
                    // Kunde sieht es im Kundenbereich, daher verschlüsselt statt gehasht (includes/secret-box.php)
                    secretSealFor($this->db, 'pterodactyl_users', 'pterodactyl_password', $password)
                ]);
            }

            return $pterodactylUser;
        }

        throw new Exception('Failed to create Pterodactyl user');
    }

    /**
     * Generate a secure random password
     */
    private function generateSecurePassword(int $length = 16): string
    {
        $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*';
        $password = '';
        $maxIndex = strlen($characters) - 1;

        for ($i = 0; $i < $length; $i++) {
            $password .= $characters[random_int(0, $maxIndex)];
        }

        return $password;
    }

    /**
     * Get Pterodactyl user by Dohmeyer user ID
     */
    public function getPterodactylUser(string $userId): ?array
    {
        if (!$this->db) return null;

        $stmt = $this->db->prepare("
            SELECT * FROM pterodactyl_users WHERE user_id = ?
        ");
        $stmt->execute([$userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // ==================== SERVER MANAGEMENT ====================

    /**
     * Create a new bot server
     */
    public function createServer(array $params): array
    {
        // Required params: name, pterodactyl_user_id, egg_id
        // Optional: memory, swap, disk, io, cpu, allocation_id, node_id, environment

        $data = [
            'name' => $params['name'],
            'user' => $params['pterodactyl_user_id'],
            'egg' => $params['egg_id'],
            'environment' => $params['environment'] ?? [],
            'limits' => [
                'memory' => $params['memory'] ?? 512,
                'swap' => $params['swap'] ?? 0,
                'disk' => $params['disk'] ?? 5120,
                'io' => $params['io'] ?? 500,
                'cpu' => $params['cpu'] ?? 100
            ],
            'feature_limits' => [
                'databases' => $params['databases'] ?? 0,
                'allocations' => $params['allocations'] ?? 1,
                'backups' => $params['backups'] ?? 2
            ],
            'deploy' => [
                'locations' => [$params['location_id'] ?? PTERODACTYL_DEFAULT_LOCATION_ID],
                'dedicated_ip' => false,
                'port_range' => []
            ],
            'start_on_completion' => false,
            'oom_disabled' => false
        ];

        // Only add docker_image and startup if explicitly provided (otherwise egg defaults are used)
        if (!empty($params['docker_image'])) {
            $data['docker_image'] = $params['docker_image'];
        }
        if (!empty($params['startup'])) {
            $data['startup'] = $params['startup'];
        }

        // If allocation specified, add it
        if (!empty($params['allocation_id'])) {
            $data['allocation'] = ['default' => $params['allocation_id']];
        }

        $response = $this->applicationRequest('POST', '/servers', $data);

        if ($response['success'] && isset($response['data']['attributes'])) {
            return $response['data']['attributes'];
        }

        throw new Exception('Failed to create server');
    }

    /**
     * Get server details (Application API)
     */
    public function getServer(int $serverId): array
    {
        $response = $this->applicationRequest('GET', '/servers/' . $serverId);
        return $response['data']['attributes'] ?? [];
    }

    /**
     * Get server by external ID
     */
    public function getServerByExternalId(string $externalId): ?array
    {
        $response = $this->applicationRequest('GET', '/servers/external/' . $externalId);
        return $response['data']['attributes'] ?? null;
    }

    /**
     * Suspend a server
     */
    public function suspendServer(int $serverId): bool
    {
        $response = $this->applicationRequest('POST', '/servers/' . $serverId . '/suspend');
        return $response['success'];
    }

    /**
     * Unsuspend a server
     */
    public function unsuspendServer(int $serverId): bool
    {
        $response = $this->applicationRequest('POST', '/servers/' . $serverId . '/unsuspend');
        return $response['success'];
    }

    /**
     * Reinstall a server
     */
    public function reinstallServer(int $serverId): bool
    {
        $response = $this->applicationRequest('POST', '/servers/' . $serverId . '/reinstall');
        return $response['success'];
    }

    /**
     * Delete a server
     */
    public function deleteServer(int $serverId, bool $force = false): bool
    {
        $endpoint = '/servers/' . $serverId;
        if ($force) {
            $endpoint .= '/force';
        }
        $response = $this->applicationRequest('DELETE', $endpoint);
        return $response['success'];
    }

    /**
     * Update server build (resources)
     */
    public function updateServerBuild(int $serverId, array $limits): bool
    {
        $data = [
            'allocation' => $limits['allocation_id'],
            'memory' => $limits['memory'],
            'swap' => $limits['swap'] ?? 0,
            'io' => $limits['io'] ?? 500,
            'cpu' => $limits['cpu'],
            'disk' => $limits['disk'],
            'threads' => null,
            'feature_limits' => [
                'databases' => $limits['databases'] ?? 0,
                'allocations' => $limits['allocations'] ?? 1,
                'backups' => $limits['backups'] ?? 2
            ]
        ];

        $response = $this->applicationRequest('PATCH', '/servers/' . $serverId . '/build', $data);
        return $response['success'];
    }

    // ==================== CLIENT API (User Actions) ====================

    /**
     * Get server resources/status (Client API)
     */
    public function getServerResources(string $serverIdentifier): array
    {
        $response = $this->clientRequest('GET', '/servers/' . $serverIdentifier . '/resources');
        return $response['data']['attributes'] ?? [];
    }

    /**
     * Send power action (start, stop, restart, kill)
     */
    public function sendPowerAction(string $serverIdentifier, string $action): bool
    {
        $validActions = ['start', 'stop', 'restart', 'kill'];
        if (!in_array($action, $validActions)) {
            throw new Exception('Invalid power action: ' . $action);
        }

        $response = $this->clientRequest('POST', '/servers/' . $serverIdentifier . '/power', [
            'signal' => $action
        ]);
        return $response['success'];
    }

    /**
     * Send command to server console
     */
    public function sendCommand(string $serverIdentifier, string $command): bool
    {
        $response = $this->clientRequest('POST', '/servers/' . $serverIdentifier . '/command', [
            'command' => $command
        ]);
        return $response['success'];
    }

    /**
     * Get WebSocket credentials for console
     */
    public function getWebsocketCredentials(string $serverIdentifier): array
    {
        $response = $this->clientRequest('GET', '/servers/' . $serverIdentifier . '/websocket');
        return $response['data'] ?? [];
    }

    // ==================== FILE MANAGEMENT ====================

    /**
     * List files in directory
     */
    public function listFiles(string $serverIdentifier, string $directory = '/'): array
    {
        $response = $this->clientRequest('GET', '/servers/' . $serverIdentifier . '/files/list?directory=' . urlencode($directory));
        return $response['data'] ?? [];
    }

    /**
     * Get file contents
     */
    public function getFileContents(string $serverIdentifier, string $file): string
    {
        $response = $this->clientRequest('GET', '/servers/' . $serverIdentifier . '/files/contents?file=' . urlencode($file));
        return $response['data'] ?? '';
    }

    /**
     * Write file contents
     */
    public function writeFile(string $serverIdentifier, string $file, string $content): bool
    {
        $url = $this->panelUrl . '/api/client/servers/' . $serverIdentifier . '/files/write?file=' . urlencode($file);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . ($this->clientApiKey ?? $this->apiKey),
            'Accept: application/json',
            'Content-Type: text/plain'
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $content);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $httpCode >= 200 && $httpCode < 300;
    }

    /**
     * Delete files
     */
    public function deleteFiles(string $serverIdentifier, string $directory, array $files): bool
    {
        $response = $this->clientRequest('POST', '/servers/' . $serverIdentifier . '/files/delete', [
            'root' => $directory,
            'files' => $files
        ]);
        return $response['success'];
    }

    /**
     * Create directory
     */
    public function createDirectory(string $serverIdentifier, string $directory, string $name): bool
    {
        $response = $this->clientRequest('POST', '/servers/' . $serverIdentifier . '/files/create-folder', [
            'root' => $directory,
            'name' => $name
        ]);
        return $response['success'];
    }

    /**
     * Get download URL for file
     */
    public function getDownloadUrl(string $serverIdentifier, string $file): string
    {
        $response = $this->clientRequest('GET', '/servers/' . $serverIdentifier . '/files/download?file=' . urlencode($file));
        return $response['data']['attributes']['url'] ?? '';
    }

    /**
     * Get upload URL
     */
    public function getUploadUrl(string $serverIdentifier): string
    {
        $response = $this->clientRequest('GET', '/servers/' . $serverIdentifier . '/files/upload');
        return $response['data']['attributes']['url'] ?? '';
    }

    // ==================== BACKUP MANAGEMENT ====================

    /**
     * List backups
     */
    public function listBackups(string $serverIdentifier): array
    {
        $response = $this->clientRequest('GET', '/servers/' . $serverIdentifier . '/backups');
        return $response['data'] ?? [];
    }

    /**
     * Create backup
     */
    public function createBackup(string $serverIdentifier, string $name = null, array $ignored = []): array
    {
        $data = [];
        if ($name) $data['name'] = $name;
        if (!empty($ignored)) $data['ignored'] = implode("\n", $ignored);

        $response = $this->clientRequest('POST', '/servers/' . $serverIdentifier . '/backups', $data);
        return $response['data']['attributes'] ?? [];
    }

    /**
     * Backup-UUID aus einer Kundenanfrage: nur eine UUID. Sonst ließe sich der Pfad der Client-API (ein Schlüssel für
     * alle Server) mit ../ auf fremde Server lenken.
     */
    public static function isBackupUuid(string $uuid): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid) === 1;
    }

    private function backupPath(string $serverIdentifier, string $backupUuid): string
    {
        if (!self::isBackupUuid($backupUuid)) {
            throw new InvalidArgumentException('Ungültige Backup-ID');
        }
        return '/servers/' . rawurlencode($serverIdentifier) . '/backups/' . $backupUuid;
    }

    /**
     * Get backup download URL
     */
    public function getBackupDownloadUrl(string $serverIdentifier, string $backupUuid): string
    {
        $response = $this->clientRequest('GET', $this->backupPath($serverIdentifier, $backupUuid) . '/download');
        return $response['data']['attributes']['url'] ?? '';
    }

    /**
     * Restore backup
     */
    public function restoreBackup(string $serverIdentifier, string $backupUuid, bool $truncate = false): bool
    {
        $response = $this->clientRequest('POST', $this->backupPath($serverIdentifier, $backupUuid) . '/restore', [
            'truncate' => $truncate
        ]);
        return $response['success'];
    }

    /**
     * Delete backup
     */
    public function deleteBackup(string $serverIdentifier, string $backupUuid): bool
    {
        $response = $this->clientRequest('DELETE', $this->backupPath($serverIdentifier, $backupUuid));
        return $response['success'];
    }

    // ==================== NODES & ALLOCATIONS ====================

    /**
     * Get all nodes
     */
    public function getNodes(): array
    {
        $response = $this->applicationRequest('GET', '/nodes');
        return $response['data'] ?? [];
    }

    /**
     * Get node allocations
     */
    public function getNodeAllocations(int $nodeId): array
    {
        $response = $this->applicationRequest('GET', '/nodes/' . $nodeId . '/allocations');
        return $response['data'] ?? [];
    }

    /**
     * Get available allocation for a node
     */
    public function getAvailableAllocation(int $nodeId): ?int
    {
        $allocations = $this->getNodeAllocations($nodeId);

        foreach ($allocations as $allocation) {
            if (!$allocation['attributes']['assigned']) {
                return $allocation['attributes']['id'];
            }
        }

        return null;
    }

    // ==================== EGGS ====================

    /**
     * Get all eggs from a nest
     */
    public function getEggs(int $nestId = null): array
    {
        $nestId = $nestId ?? PTERODACTYL_DEFAULT_NEST_ID;
        $response = $this->applicationRequest('GET', '/nests/' . $nestId . '/eggs?include=variables');
        return $response['data'] ?? [];
    }

    /**
     * Get specific egg with all variables
     */
    public function getEgg(int $nestId, int $eggId): array
    {
        $response = $this->applicationRequest('GET', '/nests/' . $nestId . '/eggs/' . $eggId . '?include=variables');

        // Return attributes with relationships included
        $egg = $response['data']['attributes'] ?? [];
        if (isset($response['data']['attributes']['relationships'])) {
            $egg['relationships'] = $response['data']['attributes']['relationships'];
        }
        return $egg;
    }

    // ==================== HELPER METHODS ====================

    /**
     * Get egg configuration for a language
     */
    public function getEggForLanguage(string $language): array
    {
        // These would be configured in the database or config
        // For now, return sensible defaults
        $eggs = [
            'nodejs' => [
                'egg_id' => 15, // Node.js Generic
                'docker_image' => 'ghcr.io/pterodactyl/yolks:nodejs_18',
                'startup' => 'npm install && node {{JS_FILE}}'
            ],
            'python' => [
                'egg_id' => 17, // Python Generic
                'docker_image' => 'ghcr.io/pterodactyl/yolks:python_3.11',
                'startup' => 'pip install -r requirements.txt && python {{PY_FILE}}'
            ],
            'java' => [
                'egg_id' => 16, // Java Generic
                'docker_image' => 'ghcr.io/pterodactyl/yolks:java_17',
                'startup' => 'java -Xms128M -Xmx{{SERVER_MEMORY}}M -jar {{JAR_FILE}}'
            ]
        ];

        return $eggs[$language] ?? $eggs['nodejs'];
    }

    /**
     * Format bytes to human readable
     */
    public static function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, $precision) . ' ' . $units[$i];
    }

    /**
     * Get status color class
     */
    public static function getStatusColor(string $status): string
    {
        return match ($status) {
            'running' => 'text-green-600 bg-green-100',
            'starting' => 'text-yellow-600 bg-yellow-100',
            'stopping' => 'text-orange-600 bg-orange-100',
            'offline', 'stopped' => 'text-gray-600 bg-gray-100',
            'suspended' => 'text-red-600 bg-red-100',
            default => 'text-gray-600 bg-gray-100'
        };
    }
}
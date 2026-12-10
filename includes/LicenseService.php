<?php
/**
 * LicenseService – core business logic for the Dohmeyer license system.
 *
 * License-key format:  DH-XXXX-XXXX-XXXX-XXXX  (16 uppercase alphanumeric chars)
 * Offline-token format: base64url(json) . "." . base64url(RSA-SHA256-signature)
 *                       Token TTL = 7 days (clients must re-validate online after that)
 */
require_once __DIR__ . '/LicenseCrypto.php';

class LicenseService
{
    // charset for key generation: uppercase letters + digits, no confusables
    private const CHARSET     = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    private const KEY_GROUPS  = 4;
    private const GROUP_LEN   = 4;
    private const TOKEN_TTL   = 7 * 24 * 3600; // seconds

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->ensureTables();
    }

    // ── Auto-create tables (idempotent) ───────────────────────────────────────
    private function ensureTables(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS `license_products` (
            `id`              INT AUTO_INCREMENT PRIMARY KEY,
            `name`            VARCHAR(255) NOT NULL,
            `slug`            VARCHAR(100) NOT NULL UNIQUE,
            `description`     TEXT NULL,
            `type`            ENUM('web','minecraft_plugin','software') NOT NULL DEFAULT 'web',
            `service_id`      INT NULL,
            `price_lifetime`  DECIMAL(10,2) NULL,
            `price_monthly`   DECIMAL(10,2) NULL,
            `price_yearly`    DECIMAL(10,2) NULL,
            `active`          TINYINT(1) NOT NULL DEFAULT 1,
            `created_at`      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_service_id` (`service_id`),
            INDEX `idx_slug`       (`slug`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS `licenses` (
            `id`                INT AUTO_INCREMENT PRIMARY KEY,
            `license_key`       VARCHAR(25)  NOT NULL,
            `product_id`        INT          NOT NULL,
            `user_id`           VARCHAR(255) NULL,
            `order_id`          INT          NULL,
            `type`              ENUM('lifetime','subscription','per_domain') NOT NULL,
            `status`            ENUM('active','suspended','expired','pending') NOT NULL DEFAULT 'pending',
            `domain`            VARCHAR(255) NULL,
            `allowed_ips`       TEXT         NULL,
            `max_activations`   INT          NOT NULL DEFAULT 1,
            `activation_count`  INT          NOT NULL DEFAULT 0,
            `expires_at`        TIMESTAMP    NULL,
            `last_verified_at`  TIMESTAMP    NULL,
            `offline_token`     TEXT         NULL,
            `notes`             TEXT         NULL,
            `created_at`        TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
            `updated_at`        TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_user_id`    (`user_id`),
            INDEX `idx_product_id` (`product_id`),
            INDEX `idx_status`     (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Ensure the UNIQUE constraint on license_key exists (idempotent)
        try {
            $this->pdo->exec("ALTER TABLE `licenses` ADD UNIQUE KEY `uq_license_key` (`license_key`)");
        } catch (\PDOException $e) {
            // Constraint already exists – ignore duplicate key error (1061)
        }

        // Ensure user_id is VARCHAR(255) to match users.id type (idempotent)
        try {
            $this->pdo->exec("ALTER TABLE `licenses` MODIFY COLUMN `user_id` VARCHAR(255) NULL");
        } catch (\PDOException $e) {
            // Ignore if already correct type
        }

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS `license_activations` (
            `id`          INT AUTO_INCREMENT PRIMARY KEY,
            `license_id`  INT          NOT NULL,
            `ip_address`  VARCHAR(45)  NULL,
            `domain`      VARCHAR(255) NULL,
            `client_info` VARCHAR(255) NULL,
            `action`      ENUM('validate','activate','deny','offline_hit') NOT NULL DEFAULT 'validate',
            `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_license_id` (`license_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    // ── Generate a unique license key ─────────────────────────────────────────
    public function generateKey(): string
    {
        do {
            $groups = [];
            for ($g = 0; $g < self::KEY_GROUPS; $g++) {
                $part = '';
                for ($c = 0; $c < self::GROUP_LEN; $c++) {
                    $part .= self::CHARSET[random_int(0, strlen(self::CHARSET) - 1)];
                }
                $groups[] = $part;
            }
            $key = 'DH-' . implode('-', $groups);

            $stmt = $this->pdo->prepare("SELECT id FROM licenses WHERE license_key = ?");
            $stmt->execute([$key]);
        } while ($stmt->fetch()); // retry on (extremely unlikely) collision

        return $key;
    }

    // ── Create a new license ──────────────────────────────────────────────────
    public function createLicense(array $data): array
    {
        $required = ['product_id', 'type'];
        foreach ($required as $f) {
            if (empty($data[$f])) {
                return ['success' => false, 'error' => "Field '$f' is required"];
            }
        }

        $product = $this->getProduct((int)$data['product_id']);
        if (!$product) {
            return ['success' => false, 'error' => 'License product not found'];
        }

        $key = $this->generateKey();

        // Parse expiry
        $expiresAt = null;
        if ($data['type'] === 'subscription') {
            $months    = (int)($data['subscription_months'] ?? 12);
            $expiresAt = date('Y-m-d H:i:s', strtotime("+$months months"));
        }

        $stmt = $this->pdo->prepare("INSERT INTO licenses
            (license_key, product_id, user_id, order_id, type, status, domain, allowed_ips,
             max_activations, expires_at, notes)
            VALUES (?, ?, ?, ?, ?, 'active', ?, ?, ?, ?, ?)");

        $stmt->execute([
            $key,
            (int)$data['product_id'],
            !empty($data['user_id'])  ? (string)$data['user_id'] : null,
            !empty($data['order_id']) ? (int)$data['order_id']   : null,
            $data['type'],
            !empty($data['domain'])   ? trim($data['domain'])   : null,
            isset($data['allowed_ips']) ? json_encode($data['allowed_ips']) : null,
            (int)($data['max_activations'] ?? 1),
            $expiresAt,
            !empty($data['notes'])    ? $data['notes']         : null,
        ]);

        $licenseId = (int)$this->pdo->lastInsertId();

        // Pre-generate offline token
        $license = $this->getLicenseById($licenseId);
        $offlineToken = $this->buildOfflineToken($license, $product);
        $this->pdo->prepare("UPDATE licenses SET offline_token = ? WHERE id = ?")
                  ->execute([$offlineToken, $licenseId]);

        return ['success' => true, 'license_key' => $key, 'license_id' => $licenseId];
    }

    // ── Online validation (called by clients) ─────────────────────────────────
    public function validateOnline(string $key, string $productSlug, ?string $domain, ?string $ip): array
    {
        $stmt = $this->pdo->prepare("
            SELECT l.*, lp.slug, lp.name AS product_name, lp.type AS product_type
            FROM licenses l
            JOIN license_products lp ON l.product_id = lp.id
            WHERE l.license_key = ?
        ");
        $stmt->execute([$key]);
        $license = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$license) {
            $this->log(null, $ip, $domain, 'deny');
            return ['valid' => false, 'message' => 'Ungültiger Lizenzschlüssel'];
        }

        if ($license['slug'] !== $productSlug) {
            $this->log($license['id'], $ip, $domain, 'deny');
            return ['valid' => false, 'message' => 'Lizenz gilt nicht für dieses Produkt'];
        }

        if ($license['status'] !== 'active') {
            $this->log($license['id'], $ip, $domain, 'deny');
            return ['valid' => false, 'message' => 'Lizenz ist ' . $license['status']];
        }

        // Subscription expiry check
        if ($license['expires_at'] && strtotime($license['expires_at']) < time()) {
            $this->pdo->prepare("UPDATE licenses SET status='expired' WHERE id=?")->execute([$license['id']]);
            $this->log($license['id'], $ip, $domain, 'deny');
            return ['valid' => false, 'message' => 'Lizenz ist abgelaufen'];
        }

        // Binding required – license is unusable until the customer sets at least a domain or IP
        $hasBinding = !empty($license['domain'])
            || (!empty($license['allowed_ips']) && !empty(json_decode($license['allowed_ips'], true)));
        if (!$hasBinding) {
            $this->log($license['id'], $ip, $domain, 'deny');
            return [
                'valid'   => false,
                'message' => 'Lizenz noch nicht aktiviert – bitte tragen Sie zuerst Ihre Domain oder IP-Adresse im Kundenbereich ein',
            ];
        }

        // Domain binding check – enforced for ALL license types when a domain is set
        if ($license['domain']) {
            $allowedDomain = strtolower(trim($license['domain'], '/ '));
            $requestDomain = strtolower(trim($domain ?? '', '/ '));
            if (!$requestDomain) {
                $this->log($license['id'], $ip, $domain, 'deny');
                return ['valid' => false, 'message' => 'Domain erforderlich – diese Lizenz ist domain-gebunden'];
            }
            if ($allowedDomain !== $requestDomain
                && 'www.' . $allowedDomain !== $requestDomain
                && $allowedDomain !== 'www.' . $requestDomain) {
                $this->log($license['id'], $ip, $domain, 'deny');
                return ['valid' => false, 'message' => 'Domain nicht lizenziert: ' . $domain];
            }
        }

        // IP whitelist check – if IPs are configured the request IP must be present and whitelisted
        if ($license['allowed_ips']) {
            $allowedIps = json_decode($license['allowed_ips'], true) ?? [];
            if (!empty($allowedIps)) {
                if (!$ip) {
                    $this->log($license['id'], $ip, $domain, 'deny');
                    return ['valid' => false, 'message' => 'IP-Adresse erforderlich – diese Lizenz ist IP-gebunden'];
                }
                if (!in_array($ip, $allowedIps)) {
                    $this->log($license['id'], $ip, $domain, 'deny');
                    return ['valid' => false, 'message' => 'IP nicht lizenziert: ' . $ip];
                }
            }
        }

        // Update verification timestamp
        $this->pdo->prepare("UPDATE licenses SET last_verified_at = NOW() WHERE id = ?")
                  ->execute([$license['id']]);
        $this->log($license['id'], $ip, $domain, 'validate');

        // Refresh offline token
        $product      = $this->getProduct((int)$license['product_id']);
        $offlineToken = $this->buildOfflineToken($license, $product);
        $this->pdo->prepare("UPDATE licenses SET offline_token = ? WHERE id = ?")
                  ->execute([$offlineToken, $license['id']]);

        return [
            'valid'         => true,
            'type'          => $license['type'],
            'product'       => $license['product_name'],
            'expires_at'    => $license['expires_at'],
            'offline_token' => $offlineToken,
            'message'       => 'Lizenz gültig',
        ];
    }

    // ── Build / refresh an RSA-signed offline token ───────────────────────────
    private function buildOfflineToken(array $license, array $product): string
    {
        // Offline gilt der Token höchstens bis zum Ablauf der Lizenz: nach Ablauf gesperrt, auch ohne Internet
        $validUntil = time() + self::TOKEN_TTL;
        if (!empty($license['expires_at'])) {
            $validUntil = min($validUntil, strtotime($license['expires_at']));
        }
        $payload = [
            'license_key' => $license['license_key'],
            'product_id'  => (int)$license['product_id'],
            'product'     => $product['slug'],
            'type'        => $license['type'],
            'status'      => $license['status'],
            'domain'      => $license['domain'],
            'expires_at'  => $license['expires_at'],
            'issued_at'   => time(),
            'valid_until' => $validUntil,
        ];
        return LicenseCrypto::sign($payload);
    }

    // ── Verify an offline token (used by PHP client) ──────────────────────────
    public function verifyOfflineToken(string $token, string $productSlug): array
    {
        $payload = LicenseCrypto::verify($token);

        if (!$payload) {
            return ['valid' => false, 'message' => 'Ungültige Token-Signatur'];
        }

        if (($payload['valid_until'] ?? 0) < time()) {
            return ['valid' => false, 'message' => 'Offline-Token abgelaufen – Internet-Check erforderlich'];
        }

        if (($payload['product'] ?? '') !== $productSlug) {
            return ['valid' => false, 'message' => 'Token gilt nicht für dieses Produkt'];
        }

        if (($payload['status'] ?? '') !== 'active') {
            return ['valid' => false, 'message' => 'Lizenz ist ' . ($payload['status'] ?? 'ungültig')];
        }

        return ['valid' => true, 'type' => $payload['type'], 'expires_at' => $payload['expires_at']];
    }

    // ── Admin: list all licenses ──────────────────────────────────────────────
    public function adminList(array $filters = []): array
    {
        $where  = ['1=1'];
        $params = [];

        if (!empty($filters['status'])) {
            $where[]  = 'l.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['product_id'])) {
            $where[]  = 'l.product_id = ?';
            $params[] = (int)$filters['product_id'];
        }
        if (!empty($filters['q'])) {
            $like     = '%' . $filters['q'] . '%';
            $where[]  = '(l.license_key LIKE ? OR l.domain LIKE ?)';
            $params   = array_merge($params, [$like, $like]);
        }

        // Explicit column list avoids l.* vs JOIN column name collisions.
        // User info is fetched via subquery so no LEFT JOIN fan-out is possible.
        $sql = "SELECT
                    l.id,
                    l.license_key,
                    l.product_id,
                    l.user_id,
                    l.order_id,
                    l.type,
                    l.status,
                    l.domain,
                    l.allowed_ips,
                    l.max_activations,
                    l.activation_count,
                    l.expires_at,
                    l.last_verified_at,
                    l.offline_token,
                    l.notes,
                    l.created_at,
                    l.updated_at,
                    lp.name                                   AS product_name,
                    lp.type                                   AS product_type,
                    (SELECT u.email      FROM users u WHERE u.id = l.user_id LIMIT 1) AS user_email,
                    (SELECT CONCAT_WS(' ', u.first_name, u.last_name)
                            FROM users u WHERE u.id = l.user_id LIMIT 1)              AS user_name
                FROM licenses l
                JOIN license_products lp ON lp.id = l.product_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY l.created_at DESC";

        // Search by user email requires a separate filter applied in PHP
        if (!empty($filters['q'])) {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $q    = strtolower($filters['q']);
            return array_values(array_filter($rows, function ($r) use ($q) {
                return str_contains(strtolower($r['license_key'] ?? ''), $q)
                    || str_contains(strtolower($r['domain']      ?? ''), $q)
                    || str_contains(strtolower($r['user_email']  ?? ''), $q)
                    || str_contains(strtolower($r['user_name']   ?? ''), $q);
            }));
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Customer: list own licenses ───────────────────────────────────────────
    public function myLicenses(string $userId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT l.*, lp.name AS product_name, lp.type AS product_type, lp.slug AS product_slug
            FROM licenses l
            JOIN license_products lp ON l.product_id = lp.id
            WHERE l.user_id = ?
            ORDER BY l.created_at DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Get license by id ─────────────────────────────────────────────────────
    public function getLicenseById(int $id): ?array
    {
        // product_slug: die Bindungs-Route erkennt daran HostDesk (Änderung nur per Ticket)
        $stmt = $this->pdo->prepare("SELECT l.*, lp.slug AS product_slug FROM licenses l LEFT JOIN license_products lp ON lp.id = l.product_id WHERE l.id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // ── Admin: update license ─────────────────────────────────────────────────
    public function updateLicense(int $id, array $data): array
    {
        $allowed = ['status', 'domain', 'allowed_ips', 'expires_at', 'notes', 'max_activations', 'type'];
        $sets    = [];
        $params  = [];

        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $sets[]  = "`$field` = ?";
                $params[] = $field === 'allowed_ips' && is_array($data[$field])
                    ? json_encode($data[$field])
                    : ($data[$field] ?: null);
            }
        }

        if (empty($sets)) {
            return ['success' => false, 'error' => 'No fields to update'];
        }

        $params[] = $id;
        $this->pdo->prepare("UPDATE licenses SET " . implode(', ', $sets) . " WHERE id = ?")->execute($params);

        // Refresh offline token if status changed to active
        if (isset($data['status']) && $data['status'] === 'active') {
            $license = $this->getLicenseById($id);
            $product = $this->getProduct((int)$license['product_id']);
            if ($license && $product) {
                $token = $this->buildOfflineToken($license, $product);
                $this->pdo->prepare("UPDATE licenses SET offline_token = ? WHERE id = ?")->execute([$token, $id]);
            }
        }

        // Wipe offline token when license is suspended or expired so the
        // client can no longer fall back to offline validation
        if (isset($data['status']) && in_array($data['status'], ['suspended', 'expired'])) {
            $this->pdo->prepare("UPDATE licenses SET offline_token = NULL WHERE id = ?")->execute([$id]);
        }
		
		
        return ['success' => true];
    }

    // ── Delete license ────────────────────────────────────────────────────────
    public function deleteLicense(int $id): void
    {
        $this->pdo->prepare("DELETE FROM license_activations WHERE license_id = ?")->execute([$id]);
        $this->pdo->prepare("DELETE FROM licenses WHERE id = ?")->execute([$id]);
    }

    // ── License products CRUD ─────────────────────────────────────────────────
    public function getProducts(): array
    {
        return $this->pdo->query("SELECT * FROM license_products ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getProduct(int $id): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM license_products WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function getProductByServiceId(int $serviceId): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM license_products WHERE service_id = ? AND active = 1 LIMIT 1");
        $stmt->execute([$serviceId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function createProduct(array $data): int
    {
        $stmt = $this->pdo->prepare("INSERT INTO license_products
            (name, slug, description, type, service_id, price_lifetime, price_monthly, price_yearly)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $data['name'],
            $data['slug'],
            $data['description']  ?? null,
            $data['type']         ?? 'web',
            $data['service_id']   ?? null,
            $data['price_lifetime'] ?? null,
            $data['price_monthly']  ?? null,
            $data['price_yearly']   ?? null,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function updateProduct(int $id, array $data): void
    {
        $this->pdo->prepare("UPDATE license_products SET
            name=?, slug=?, description=?, type=?, service_id=?,
            price_lifetime=?, price_monthly=?, price_yearly=?, active=?
            WHERE id=?")->execute([
            $data['name'],
            $data['slug'],
            $data['description']   ?? null,
            $data['type']          ?? 'web',
            $data['service_id']    ?? null,
            $data['price_lifetime'] ?? null,
            $data['price_monthly']  ?? null,
            $data['price_yearly']   ?? null,
            isset($data['active']) ? (int)(bool)$data['active'] : 1,
            $id,
        ]);
    }

    // ── Stats for admin dashboard ─────────────────────────────────────────────
    public function stats(): array
    {
        $row = $this->pdo->query("
            SELECT
                COUNT(*) AS total,
                SUM(status='active')    AS active,
                SUM(status='suspended') AS suspended,
                SUM(status='expired')   AS expired,
                SUM(status='pending')   AS pending
            FROM licenses
        ")->fetch(PDO::FETCH_ASSOC);

        return $row ?: ['total'=>0,'active'=>0,'suspended'=>0,'expired'=>0,'pending'=>0];
    }

    // ── Activation log helper ─────────────────────────────────────────────────
    private function log(?int $licenseId, ?string $ip, ?string $domain, string $action, string $clientInfo = ''): void
    {
        $this->pdo->prepare("INSERT INTO license_activations (license_id, ip_address, domain, client_info, action)
            VALUES (?, ?, ?, ?, ?)")
            ->execute([$licenseId, $ip, $domain, $clientInfo ?: null, $action]);
    }

    // ── Public log (for router) ───────────────────────────────────────────────
    public function logActivation(?int $licenseId, ?string $ip, ?string $domain, string $action, string $clientInfo = ''): void
    {
        $this->log($licenseId, $ip, $domain, $action, $clientInfo);
    }
}
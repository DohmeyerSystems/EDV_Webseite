<?php
require_once __DIR__ . '/secret-box.php';

/**
 * TOTP-Schlüssel liegen verschlüsselt in two_factor_auth.secret (secretSeal, sobald DATA_ENCRYPTION_KEY gesetzt ist),
 * Ersatzcodes als bcrypt-Hashes. Alte Klartextwerte gelten weiter.
 */
class TwoFactorAuth {
    protected $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    /**
     * Generate a new secret for TOTP
     */
    public function generateSecret($length = 16) {
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = '';
        for ($i = 0; $i < $length; $i++) {
            $secret .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $secret;
    }
    
    /**
     * Get or create 2FA record for user
     */
    public function getUserTwoFactor($userId) {
        $stmt = $this->pdo->prepare("SELECT * FROM two_factor_auth WHERE user_id = ?");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $row['secret'] = secretOpen($row['secret'] ?? '');
        }
        return $row;
    }

    /** Platz für verschlüsselte Schlüssel und gehashte Ersatzcodes (ältere Tabellen hatten kurze Spalten) */
    protected function ensureColumns(): bool {
        static $ok = null;
        if ($ok !== null) return $ok;
        try {
            $this->pdo->exec("ALTER TABLE two_factor_auth MODIFY secret VARCHAR(255) NOT NULL, MODIFY backup_codes TEXT NULL");
            return $ok = true;
        } catch (\Throwable $e) {
            error_log('2FA-Spalten: ' . $e->getMessage());
            return $ok = false;
        }
    }

    /** Ersatzcodes zum Speichern (JSON mit Hashes) */
    protected function storedBackupCodes(array $codes): string {
        return json_encode(array_map('backupCodeHash', $codes));
    }
    
    /**
     * Setup 2FA for user
     */
    public function setupTwoFactor($userId) {
        $secret = $this->generateSecret();
        $backupCodes = $this->generateBackupCodes();
        $stored = $this->ensureColumns() ? secretSeal($secret) : $secret;
        
        $stmt = $this->pdo->prepare("
            INSERT INTO two_factor_auth (user_id, secret, backup_codes, is_enabled) 
            VALUES (?, ?, ?, false)
            ON DUPLICATE KEY UPDATE 
                secret = VALUES(secret), 
                backup_codes = VALUES(backup_codes),
                updated_at = CURRENT_TIMESTAMP
        ");
        
        $stmt->execute([$userId, $stored, $this->ensureColumns() ? $this->storedBackupCodes($backupCodes) : json_encode($backupCodes)]);
        
        return [
            'secret' => $secret,
            'backup_codes' => $backupCodes
        ];
    }
    
    /**
     * Enable 2FA for user
     */
    public function enableTwoFactor($userId) {
        $stmt = $this->pdo->prepare("
            UPDATE two_factor_auth 
            SET is_enabled = true, updated_at = CURRENT_TIMESTAMP 
            WHERE user_id = ?
        ");
        return $stmt->execute([$userId]);
    }
    
    /**
     * Disable 2FA for user
     */
    public function disableTwoFactor($userId) {
        $stmt = $this->pdo->prepare("
            UPDATE two_factor_auth 
            SET is_enabled = false, updated_at = CURRENT_TIMESTAMP 
            WHERE user_id = ?
        ");
        return $stmt->execute([$userId]);
    }
    
    /**
     * Generate backup codes
     */
    private function generateBackupCodes($count = 8) {
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $codes[] = strtoupper(bin2hex(random_bytes(4)));
        }
        return $codes;
    }
    
    /**
     * Verify TOTP code
     */
    public function verifyCode($secret, $code, $window = 1) {
        $currentTime = floor(time() / 30);
        
        for ($i = -$window; $i <= $window; $i++) {
            $testTime = $currentTime + $i;
            if ($this->generateTOTP($secret, $testTime) === $code) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Verify backup code
     */
    public function verifyBackupCode($userId, $code) {
        $twoFactor = $this->getUserTwoFactor($userId);
        if (!$twoFactor) return false;
        
        $backupCodes = json_decode($twoFactor['backup_codes'] ?? '', true);
        // Hash oder strikter Vergleich (sonst träfe "123456" einen Code wie "00123456" als Zahl)
        $code = strtoupper(trim((string) $code));
        $hit = null;
        foreach (is_array($backupCodes) ? $backupCodes : [] as $i => $stored) {
            if (is_string($stored) && backupCodeMatches($code, $stored)) { $hit = $i; break; }
        }
        if ($hit !== null) {
            // Benutzten Code entfernen
            unset($backupCodes[$hit]);
            
            $stmt = $this->pdo->prepare("
                UPDATE two_factor_auth 
                SET backup_codes = ?, updated_at = CURRENT_TIMESTAMP 
                WHERE user_id = ?
            ");
            $stmt->execute([json_encode(array_values($backupCodes)), $userId]);
            
            return true;
        }
        
        return false;
    }
    
    /**
     * Generate TOTP code
     */
    private function generateTOTP($secret, $time) {
        $key = $this->base32Decode($secret);
        $time = pack('N*', 0) . pack('N*', $time);
        $hash = hash_hmac('sha1', $time, $key, true);
        $offset = ord($hash[19]) & 0xf;
        $code = (
            ((ord($hash[$offset+0]) & 0x7f) << 24) |
            ((ord($hash[$offset+1]) & 0xff) << 16) |
            ((ord($hash[$offset+2]) & 0xff) << 8) |
            (ord($hash[$offset+3]) & 0xff)
        ) % 1000000;
        return str_pad($code, 6, '0', STR_PAD_LEFT);
    }
    
    /**
     * Base32 decode
     */
    private function base32Decode($secret) {
        $base32chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $base32charsArray = str_split($base32chars);
        $base32charsFlipped = array_flip($base32charsArray);
        
        $paddingCharCount = substr_count($secret, '=');
        $allowedValues = array(6, 4, 3, 1, 0);
        if (!in_array($paddingCharCount, $allowedValues)) return false;
        for ($i = 0; $i < 4; $i++) {
            if ($paddingCharCount == $allowedValues[$i] &&
                substr($secret, -($allowedValues[$i])) != str_repeat('=', $allowedValues[$i])) return false;
        }
        $secret = str_replace('=', '', $secret);
        $secret = str_split($secret);
        $binaryString = '';
        for ($i = 0; $i < count($secret); $i = $i + 8) {
            $x = '';
            if (!in_array($secret[$i], $base32charsArray)) return false;
            for ($j = 0; $j < 8; $j++) {
                $x .= str_pad(base_convert(@$base32charsFlipped[@$secret[$i + $j]], 10, 2), 5, '0', STR_PAD_LEFT);
            }
            $eightBits = str_split($x, 8);
            for ($z = 0; $z < count($eightBits); $z++) {
                $binaryString .= (($y = chr(base_convert($eightBits[$z], 2, 10))) || ord($y) == 48) ? $y : '';
            }
        }
        return $binaryString;
    }
    
}
<?php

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
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    /**
     * Setup 2FA for user
     */
    public function setupTwoFactor($userId) {
        $secret = $this->generateSecret();
        $backupCodes = $this->generateBackupCodes();
        
        $stmt = $this->pdo->prepare("
            INSERT INTO two_factor_auth (user_id, secret, backup_codes, is_enabled) 
            VALUES (?, ?, ?, false)
            ON DUPLICATE KEY UPDATE 
                secret = VALUES(secret), 
                backup_codes = VALUES(backup_codes),
                updated_at = CURRENT_TIMESTAMP
        ");
        
        $stmt->execute([$userId, $secret, json_encode($backupCodes)]);
        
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
        
        $backupCodes = json_decode($twoFactor['backup_codes'], true);
        if (in_array(strtoupper($code), $backupCodes)) {
            // Remove used backup code
            $backupCodes = array_diff($backupCodes, [strtoupper($code)]);
            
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
    
    /**
     * Get QR code URL for Google Authenticator
     */
    public function getQRCodeUrl($secret, $email, $issuer = 'Dohmeyer-Systems') {
        $otpauth = "otpauth://totp/" . urlencode($issuer . ':' . $email) . 
                   "?secret=" . $secret . 
                   "&issuer=" . urlencode($issuer) . 
                   "&algorithm=SHA1&digits=6&period=30";
        
        return "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode($otpauth);
    }
}
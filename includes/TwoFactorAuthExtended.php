<?php

require_once 'TwoFactorAuth.php';

class TwoFactorAuthExtended extends TwoFactorAuth {
    
    public function __construct($pdo) {
        parent::__construct($pdo);
    }
    
    /**
     * Create alias for verifyCode
     */
    public function verifyTOTP($secret, $code, $window = 1) {
        return $this->verifyCode($secret, $code, $window);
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
    public function generateBackupCodes($count = 8) {
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $codes[] = strtoupper(bin2hex(random_bytes(4)));
        }
        return $codes;
    }
    
    /**
     * Regenerate backup codes
     */
    public function regenerateBackupCodes($userId) {
        $backupCodes = $this->generateBackupCodes();
        
        $stmt = $this->pdo->prepare("
            UPDATE two_factor_auth 
            SET backup_codes = ?, updated_at = CURRENT_TIMESTAMP 
            WHERE user_id = ?
        ");
        
        $stmt->execute([$this->ensureColumns() ? $this->storedBackupCodes($backupCodes) : json_encode($backupCodes), $userId]);
        return $backupCodes;
    }
    
    /**
     * Admin: Force enable/disable 2FA for user
     */
    public function adminToggleTwoFactor($userId, $enabled) {
        if ($enabled) {
            // If enabling, create new setup if doesn't exist
            $existing = $this->getUserTwoFactor($userId);
            if (!$existing) {
                $this->setupTwoFactor($userId);
            }
            
            $stmt = $this->pdo->prepare("
                UPDATE two_factor_auth 
                SET is_enabled = true, updated_at = CURRENT_TIMESTAMP 
                WHERE user_id = ?
            ");
        } else {
            $stmt = $this->pdo->prepare("
                UPDATE two_factor_auth 
                SET is_enabled = false, updated_at = CURRENT_TIMESTAMP 
                WHERE user_id = ?
            ");
        }
        
        return $stmt->execute([$userId]);
    }
    
    /**
     * Get all users with their 2FA status
     */
    public function getAllUsersWithTwoFactorStatus() {
        $stmt = $this->pdo->prepare("
            SELECT u.id, u.username, u.email, u.first_name, u.last_name,
                   tfa.is_enabled, tfa.created_at as tfa_created_at
            FROM users u
            LEFT JOIN two_factor_auth tfa ON u.id = tfa.user_id
            ORDER BY u.username ASC
        ");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>
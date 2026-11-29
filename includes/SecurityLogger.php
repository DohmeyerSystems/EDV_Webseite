<?php

class SecurityLogger {
    private $db;
    
    public function __construct($database) {
        $this->db = $database;
    }
    
    public function log($userId, $action, $details = []) {
        try {
            // Get client information
            $ipAddress = $this->getClientIP();
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
            
            // Add browser info to details
            $details['browser'] = $this->getBrowserInfo($userAgent);
            $details['user_agent'] = $userAgent;
            
            // Insert log entry
            $stmt = $this->db->prepare("
                INSERT INTO security_logs (user_id, action, ip_address, user_agent, details, created_at) 
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->execute([
                $userId,
                $action,
                $ipAddress,
                $userAgent,
                json_encode($details)
            ]);
            
            return true;
        } catch (Exception $e) {
            error_log('Security logging error: ' . $e->getMessage());
            return false;
        }
    }
    
    private function getClientIP() {
        $ipKeys = ['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'];
        
        foreach ($ipKeys as $key) {
            if (array_key_exists($key, $_SERVER) === true) {
                $ip = $_SERVER[$key];
                if (strpos($ip, ',') !== false) {
                    $ip = explode(',', $ip)[0];
                }
                $ip = trim($ip);
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }
        
        return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    }
    
    private function getBrowserInfo($userAgent) {
        if (strpos($userAgent, 'Chrome') !== false) {
            return 'Google Chrome';
        } elseif (strpos($userAgent, 'Firefox') !== false) {
            return 'Mozilla Firefox';
        } elseif (strpos($userAgent, 'Safari') !== false && strpos($userAgent, 'Chrome') === false) {
            return 'Safari';
        } elseif (strpos($userAgent, 'Edge') !== false) {
            return 'Microsoft Edge';
        } elseif (strpos($userAgent, 'Opera') !== false) {
            return 'Opera';
        } else {
            return 'Unbekannter Browser';
        }
    }
    
    public function logLogin($userId, $success = true) {
        $action = $success ? 'login' : 'failed_login';
        $details = [
            'description' => $success ? 'Erfolgreiche Anmeldung' : 'Fehlgeschlagene Anmeldung',
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        return $this->log($userId, $action, $details);
    }
    
    public function logLogout($userId) {
        $details = [
            'description' => 'Benutzer hat sich abgemeldet',
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        return $this->log($userId, 'logout', $details);
    }
    
    public function logPasswordChange($userId) {
        $details = [
            'description' => 'Passwort wurde geändert',
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        return $this->log($userId, 'password_change', $details);
    }
    
    public function log2FAChange($userId, $enabled) {
        $action = $enabled ? '2fa_enabled' : '2fa_disabled';
        $details = [
            'description' => $enabled ? '2FA wurde aktiviert' : '2FA wurde deaktiviert',
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        return $this->log($userId, $action, $details);
    }
    
    public function logProfileUpdate($userId) {
        $details = [
            'description' => 'Profildaten wurden aktualisiert',
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        return $this->log($userId, 'profile_update', $details);
    }
    
    public function logOrderPlaced($userId, $orderId) {
        $details = [
            'description' => 'Neue Bestellung aufgegeben',
            'order_id' => $orderId,
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        return $this->log($userId, 'order_placed', $details);
    }
    
    public function logSuspiciousActivity($userId, $reason) {
        $details = [
            'description' => 'Verdächtige Aktivität erkannt: ' . $reason,
            'timestamp' => date('Y-m-d H:i:s'),
            'reason' => $reason
        ];
        
        return $this->log($userId, 'suspicious_activity', $details);
    }
}
?>
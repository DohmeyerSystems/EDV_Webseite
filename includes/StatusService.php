<?php
/**
 * StatusService - Handles all status page related operations
 * Including health checks, incidents, maintenance, and notifications
 */

class StatusService {
    private $db;

    // Status labels in German
    public const STATUS_LABELS = [
        'operational' => 'Betriebsbereit',
        'degraded' => 'Eingeschränkt',
        'partial_outage' => 'Teilausfall',
        'major_outage' => 'Schwerer Ausfall',
        'maintenance' => 'Wartung'
    ];

    public const STATUS_COLORS = [
        'operational' => 'green',
        'degraded' => 'yellow',
        'partial_outage' => 'orange',
        'major_outage' => 'red',
        'maintenance' => 'blue'
    ];

    public const INCIDENT_STATUS_LABELS = [
        'investigating' => 'Wird untersucht',
        'identified' => 'Identifiziert',
        'monitoring' => 'Wird überwacht',
        'resolved' => 'Behoben'
    ];

    public const IMPACT_LABELS = [
        'none' => 'Keine',
        'minor' => 'Gering',
        'major' => 'Erheblich',
        'critical' => 'Kritisch'
    ];

    public const MAINTENANCE_STATUS_LABELS = [
        'scheduled' => 'Geplant',
        'in_progress' => 'In Bearbeitung',
        'completed' => 'Abgeschlossen',
        'cancelled' => 'Abgebrochen'
    ];

    public function __construct($db = null) {
        $this->db = $db ?? getDB();
    }

    // =========================================
    // SERVICE METHODS
    // =========================================

    public function getAllServices($activeOnly = true, $publicOnly = true) {
        $sql = "SELECT * FROM status_services WHERE 1=1";
        $params = [];

        if ($activeOnly) {
            $sql .= " AND is_active = 1";
        }
        if ($publicOnly) {
            $sql .= " AND is_public = 1";
        }

        $sql .= " ORDER BY display_order ASC, name ASC";

        return $this->db->fetchAll($sql, $params);
    }

    public function getService($id) {
        return $this->db->fetch("SELECT * FROM status_services WHERE id = ?", [$id]);
    }

    public function getServiceBySlug($slug) {
        return $this->db->fetch("SELECT * FROM status_services WHERE slug = ?", [$slug]);
    }

    public function createService($data) {
        $slug = $this->createSlug($data['name']);

        $stmt = $this->db->prepare("
            INSERT INTO status_services
            (name, slug, description, category, check_type, check_url, check_interval, timeout, expected_status_code, is_public, is_active, display_order)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $data['name'],
            $slug,
            $data['description'] ?? null,
            $data['category'] ?? 'core',
            $data['check_type'] ?? 'manual',
            $data['check_url'] ?? null,
            $data['check_interval'] ?? 60,
            $data['timeout'] ?? 30,
            $data['expected_status_code'] ?? 200,
            isset($data['is_public']) ? 1 : 0,
            isset($data['is_active']) ? 1 : 0,
            $data['display_order'] ?? 0
        ]);

        return $this->db->lastInsertId();
    }

    public function updateService($id, $data) {
        $sets = [];
        $params = [];

        $allowedFields = ['name', 'description', 'category', 'check_type', 'check_url',
                          'check_interval', 'timeout', 'expected_status_code', 'current_status',
                          'is_public', 'is_active', 'display_order'];

        foreach ($allowedFields as $field) {
            if (isset($data[$field])) {
                $sets[] = "$field = ?";
                $params[] = $data[$field];
            }
        }

        if (empty($sets)) return false;

        $params[] = $id;
        $sql = "UPDATE status_services SET " . implode(', ', $sets) . ", updated_at = NOW() WHERE id = ?";

        return $this->db->execute($sql, $params);
    }

    public function deleteService($id) {
        return $this->db->execute("DELETE FROM status_services WHERE id = ?", [$id]);
    }

    public function updateServiceStatus($serviceId, $status, $responseTime = null) {
        $oldService = $this->getService($serviceId);
        $statusChanged = $oldService && $oldService['current_status'] !== $status;

        $sql = "UPDATE status_services SET
                current_status = ?,
                response_time_ms = ?,
                last_check_at = NOW()";

        if ($statusChanged) {
            $sql .= ", last_status_change_at = NOW()";
        }

        $sql .= " WHERE id = ?";

        $this->db->execute($sql, [$status, $responseTime, $serviceId]);

        // Send notification on any status change
        if ($statusChanged) {
            $this->sendServiceStatusNotification($serviceId, $oldService['current_status'], $status);
        }

        return $statusChanged;
    }

    // =========================================
    // HEALTH CHECK METHODS
    // =========================================

    public function performHealthCheck($serviceId) {
        $service = $this->getService($serviceId);
        if (!$service || $service['check_type'] === 'manual') {
            return null;
        }

        $startTime = microtime(true);
        $status = 'operational';
        $statusCode = null;
        $errorMessage = null;

        try {
            switch ($service['check_type']) {
                case 'http':
                    $result = $this->performHttpCheck($service);
                    $status = $result['status'];
                    $statusCode = $result['status_code'];
                    $errorMessage = $result['error'];
                    break;

                case 'ping':
                    $result = $this->performPingCheck($service);
                    $status = $result['status'];
                    $errorMessage = $result['error'];
                    break;

                case 'tcp':
                    $result = $this->performTcpCheck($service);
                    $status = $result['status'];
                    $errorMessage = $result['error'];
                    break;
            }
        } catch (Exception $e) {
            $status = 'major_outage';
            $errorMessage = $e->getMessage();
        }

        $responseTime = round((microtime(true) - $startTime) * 1000);

        // Log the check
        $this->logCheck($serviceId, $status, $responseTime, $statusCode, $errorMessage);

        // Update service status
        $this->updateServiceStatus($serviceId, $status, $responseTime);

        return [
            'status' => $status,
            'response_time' => $responseTime,
            'status_code' => $statusCode,
            'error' => $errorMessage
        ];
    }

    private function performHttpCheck($service) {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $service['check_url'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $service['timeout'] ?? 30,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT => 'DohmeyerSystems-StatusChecker/1.0'
        ]);

        $response = curl_exec($ch);
        $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        $status = 'operational';
        $errorMessage = null;

        if ($error) {
            $status = 'major_outage';
            $errorMessage = $error;
        } elseif ($statusCode === 0) {
            $status = 'major_outage';
            $errorMessage = 'Connection failed';
        } elseif ($statusCode >= 500) {
            $status = 'major_outage';
            $errorMessage = "Server error: HTTP $statusCode";
        } elseif ($statusCode >= 400) {
            $status = 'partial_outage';
            $errorMessage = "Client error: HTTP $statusCode";
        } elseif ($statusCode !== ($service['expected_status_code'] ?? 200)) {
            $status = 'degraded';
            $errorMessage = "Unexpected status: HTTP $statusCode";
        }

        return [
            'status' => $status,
            'status_code' => $statusCode,
            'error' => $errorMessage
        ];
    }

    private function performPingCheck($service) {
        $host = parse_url($service['check_url'], PHP_URL_HOST) ?? $service['check_url'];
        $timeout = $service['timeout'] ?? 30;

        exec("ping -c 1 -W $timeout " . escapeshellarg($host) . " 2>&1", $output, $returnCode);

        if ($returnCode === 0) {
            return ['status' => 'operational', 'error' => null];
        }

        return ['status' => 'major_outage', 'error' => 'Ping failed'];
    }

    private function performTcpCheck($service) {
        $parsed = parse_url($service['check_url']);
        $host = $parsed['host'] ?? $service['check_url'];
        $port = $parsed['port'] ?? 80;
        $timeout = $service['timeout'] ?? 30;

        $socket = @fsockopen($host, $port, $errno, $errstr, $timeout);

        if ($socket) {
            fclose($socket);
            return ['status' => 'operational', 'error' => null];
        }

        return ['status' => 'major_outage', 'error' => "$errstr ($errno)"];
    }

    public function logCheck($serviceId, $status, $responseTime, $statusCode = null, $error = null) {
        $this->db->execute("
            INSERT INTO status_checks (service_id, status, response_time_ms, status_code, error_message, checked_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ", [$serviceId, $status, $responseTime, $statusCode, $error]);
    }

    public function runAllHealthChecks() {
        $services = $this->getAllServices(true, false);
        $results = [];

        foreach ($services as $service) {
            if ($service['check_type'] !== 'manual') {
                $results[$service['id']] = $this->performHealthCheck($service['id']);
            }
        }

        // Update daily uptime
        $this->updateDailyUptime();

        return $results;
    }

    // =========================================
    // UPTIME METHODS
    // =========================================

    public function getUptimeHistory($serviceId, $days = 90) {
        return $this->db->fetchAll("
            SELECT date, uptime_percentage, worst_status, avg_response_time_ms
            FROM status_daily_uptime
            WHERE service_id = ? AND date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
            ORDER BY date ASC
        ", [$serviceId, $days]);
    }

    public function updateDailyUptime() {
        $services = $this->getAllServices(true, false);
        $today = date('Y-m-d');

        foreach ($services as $service) {
            // Get today's checks
            $stats = $this->db->fetch("
                SELECT
                    COUNT(*) as total_checks,
                    SUM(CASE WHEN status = 'operational' THEN 1 ELSE 0 END) as successful_checks,
                    AVG(response_time_ms) as avg_response_time,
                    MAX(CASE
                        WHEN status = 'major_outage' THEN 4
                        WHEN status = 'partial_outage' THEN 3
                        WHEN status = 'degraded' THEN 2
                        ELSE 1
                    END) as worst_status_num
                FROM status_checks
                WHERE service_id = ? AND DATE(checked_at) = ?
            ", [$service['id'], $today]);

            if ($stats && $stats['total_checks'] > 0) {
                $uptimePercent = ($stats['successful_checks'] / $stats['total_checks']) * 100;
                $worstStatus = ['operational', 'degraded', 'partial_outage', 'major_outage'][$stats['worst_status_num'] - 1] ?? 'operational';

                $this->db->execute("
                    INSERT INTO status_daily_uptime (service_id, date, uptime_percentage, total_checks, successful_checks, avg_response_time_ms, worst_status)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        uptime_percentage = VALUES(uptime_percentage),
                        total_checks = VALUES(total_checks),
                        successful_checks = VALUES(successful_checks),
                        avg_response_time_ms = VALUES(avg_response_time_ms),
                        worst_status = VALUES(worst_status)
                ", [$service['id'], $today, $uptimePercent, $stats['total_checks'], $stats['successful_checks'], $stats['avg_response_time'], $worstStatus]);
            }
        }
    }

    public function calculateOverallUptime($days = 90) {
        $result = $this->db->fetch("
            SELECT AVG(uptime_percentage) as overall_uptime
            FROM status_daily_uptime
            WHERE date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
        ", [$days]);

        return $result && $result['overall_uptime'] !== null ? round($result['overall_uptime'], 2) : 100;
    }

    // =========================================
    // INCIDENT METHODS
    // =========================================

    public function getAllIncidents($includeResolved = false, $limit = 50) {
        $sql = "SELECT i.*,
                       GROUP_CONCAT(DISTINCT s.name) as affected_services
                FROM status_incidents i
                LEFT JOIN status_incident_services sis ON i.id = sis.incident_id
                LEFT JOIN status_services s ON sis.service_id = s.id
                WHERE i.is_public = 1";

        if (!$includeResolved) {
            $sql .= " AND i.status != 'resolved'";
        }

        $sql .= " GROUP BY i.id ORDER BY i.started_at DESC LIMIT ?";

        return $this->db->fetchAll($sql, [$limit]);
    }

    public function getActiveIncidents() {
        return $this->getAllIncidents(false);
    }

    public function getIncident($id) {
        return $this->db->fetch("SELECT * FROM status_incidents WHERE id = ?", [$id]);
    }

    public function getIncidentBySlug($slug) {
        return $this->db->fetch("SELECT * FROM status_incidents WHERE slug = ?", [$slug]);
    }

    public function getIncidentServices($incidentId) {
        return $this->db->fetchAll("
            SELECT s.*, sis.service_status
            FROM status_incident_services sis
            JOIN status_services s ON sis.service_id = s.id
            WHERE sis.incident_id = ?
        ", [$incidentId]);
    }

    public function getIncidentUpdates($incidentId) {
        return $this->db->fetchAll("
            SELECT * FROM status_incident_updates
            WHERE incident_id = ?
            ORDER BY created_at DESC
        ", [$incidentId]);
    }

    public function createIncident($data, $serviceIds = [], $userId = null) {
        $slug = $this->createSlug($data['title']);

        $this->db->beginTransaction();

        try {
            $stmt = $this->db->prepare("
                INSERT INTO status_incidents (title, slug, status, impact, message, started_at, created_by, is_public, notify_subscribers)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $data['title'],
                $slug,
                $data['status'] ?? 'investigating',
                $data['impact'] ?? 'minor',
                $data['message'],
                $data['started_at'] ?? date('Y-m-d H:i:s'),
                $userId,
                isset($data['is_public']) ? 1 : 1,
                isset($data['notify_subscribers']) ? 1 : 1
            ]);

            $incidentId = $this->db->lastInsertId();

            // Add affected services
            foreach ($serviceIds as $serviceId) {
                $this->db->execute("
                    INSERT INTO status_incident_services (incident_id, service_id, service_status)
                    VALUES (?, ?, ?)
                ", [$incidentId, $serviceId, $data['service_status'] ?? 'degraded']);

                // Update service status
                $this->updateServiceStatus($serviceId, $data['service_status'] ?? 'degraded');
            }

            $this->db->commit();

            // Send notifications
            if ($data['notify_subscribers'] ?? true) {
                $this->sendIncidentNotification($incidentId, 'created');
            }

            return $incidentId;

        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function updateIncident($id, $data, $userId = null) {
        $incident = $this->getIncident($id);
        if (!$incident) return false;

        $statusChanged = isset($data['status']) && $data['status'] !== $incident['status'];

        $sets = [];
        $params = [];

        $allowedFields = ['title', 'status', 'impact', 'message', 'is_public'];

        foreach ($allowedFields as $field) {
            if (isset($data[$field])) {
                $sets[] = "$field = ?";
                $params[] = $data[$field];
            }
        }

        if (isset($data['status']) && $data['status'] === 'resolved') {
            $sets[] = "resolved_at = NOW()";
        }

        if (!empty($sets)) {
            $params[] = $id;
            $sql = "UPDATE status_incidents SET " . implode(', ', $sets) . ", updated_at = NOW() WHERE id = ?";
            $this->db->execute($sql, $params);
        }

        // Add update entry
        if ($statusChanged && !empty($data['update_message'])) {
            $this->addIncidentUpdate($id, $data['status'], $data['update_message'], $userId);
        }

        // If resolved, update all affected services back to operational
        if (isset($data['status']) && $data['status'] === 'resolved') {
            $services = $this->getIncidentServices($id);
            foreach ($services as $service) {
                $this->updateServiceStatus($service['id'], 'operational');
            }
            // Send resolved notification
            $this->sendIncidentNotification($id, 'resolved');
        }

        return true;
    }

    public function addIncidentUpdate($incidentId, $status, $message, $userId = null, $notify = true) {
        $this->db->execute("
            INSERT INTO status_incident_updates (incident_id, status, message, created_by, notify_subscribers)
            VALUES (?, ?, ?, ?, ?)
        ", [$incidentId, $status, $message, $userId, $notify ? 1 : 0]);

        // Update incident status
        $this->db->execute("UPDATE status_incidents SET status = ?, updated_at = NOW() WHERE id = ?", [$status, $incidentId]);

        if ($notify) {
            $this->sendIncidentNotification($incidentId, 'updated');
        }

        return $this->db->lastInsertId();
    }

    public function deleteIncident($id) {
        return $this->db->execute("DELETE FROM status_incidents WHERE id = ?", [$id]);
    }

    // =========================================
    // MAINTENANCE METHODS
    // =========================================

    public function getAllMaintenance($includeCompleted = false, $limit = 50) {
        $sql = "SELECT m.*,
                       GROUP_CONCAT(DISTINCT s.name) as affected_services
                FROM status_maintenance m
                LEFT JOIN status_maintenance_services ms ON m.id = ms.maintenance_id
                LEFT JOIN status_services s ON ms.service_id = s.id
                WHERE m.is_public = 1";

        if (!$includeCompleted) {
            $sql .= " AND m.status NOT IN ('completed', 'cancelled')";
        }

        $sql .= " GROUP BY m.id ORDER BY m.scheduled_start DESC LIMIT ?";

        return $this->db->fetchAll($sql, [$limit]);
    }

    public function getUpcomingMaintenance() {
        return $this->db->fetchAll("
            SELECT m.*, GROUP_CONCAT(DISTINCT s.name) as affected_services
            FROM status_maintenance m
            LEFT JOIN status_maintenance_services ms ON m.id = ms.maintenance_id
            LEFT JOIN status_services s ON ms.service_id = s.id
            WHERE m.is_public = 1
            AND m.status = 'scheduled'
            AND m.scheduled_start > NOW()
            GROUP BY m.id
            ORDER BY m.scheduled_start ASC
        ");
    }

    public function getActiveMaintenance() {
        return $this->db->fetchAll("
            SELECT m.*, GROUP_CONCAT(DISTINCT s.name) as affected_services
            FROM status_maintenance m
            LEFT JOIN status_maintenance_services ms ON m.id = ms.maintenance_id
            LEFT JOIN status_services s ON ms.service_id = s.id
            WHERE m.is_public = 1
            AND m.status = 'in_progress'
            GROUP BY m.id
            ORDER BY m.scheduled_start ASC
        ");
    }

    public function getMaintenance($id) {
        return $this->db->fetch("SELECT * FROM status_maintenance WHERE id = ?", [$id]);
    }

    public function getMaintenanceServices($maintenanceId) {
        return $this->db->fetchAll("
            SELECT s.*
            FROM status_maintenance_services ms
            JOIN status_services s ON ms.service_id = s.id
            WHERE ms.maintenance_id = ?
        ", [$maintenanceId]);
    }

    public function createMaintenance($data, $serviceIds = [], $userId = null) {
        $slug = $this->createSlug($data['title']);

        $this->db->beginTransaction();

        try {
            $stmt = $this->db->prepare("
                INSERT INTO status_maintenance (title, slug, description, status, scheduled_start, scheduled_end, created_by, is_public, notify_subscribers, auto_update_status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $data['title'],
                $slug,
                $data['description'],
                $data['status'] ?? 'scheduled',
                $data['scheduled_start'],
                $data['scheduled_end'],
                $userId,
                isset($data['is_public']) ? 1 : 1,
                isset($data['notify_subscribers']) ? 1 : 1,
                isset($data['auto_update_status']) ? 1 : 1
            ]);

            $maintenanceId = $this->db->lastInsertId();

            // Add affected services
            foreach ($serviceIds as $serviceId) {
                $this->db->execute("
                    INSERT INTO status_maintenance_services (maintenance_id, service_id)
                    VALUES (?, ?)
                ", [$maintenanceId, $serviceId]);
            }

            $this->db->commit();

            // Send notifications
            if ($data['notify_subscribers'] ?? true) {
                $this->sendMaintenanceNotification($maintenanceId, 'scheduled');
            }

            return $maintenanceId;

        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function updateMaintenance($id, $data, $userId = null) {
        $maintenance = $this->getMaintenance($id);
        if (!$maintenance) return false;

        $sets = [];
        $params = [];

        $allowedFields = ['title', 'description', 'status', 'scheduled_start', 'scheduled_end', 'is_public'];

        foreach ($allowedFields as $field) {
            if (isset($data[$field])) {
                $sets[] = "$field = ?";
                $params[] = $data[$field];
            }
        }

        if (isset($data['status'])) {
            if ($data['status'] === 'in_progress' && !$maintenance['actual_start']) {
                $sets[] = "actual_start = NOW()";
            }
            if (in_array($data['status'], ['completed', 'cancelled']) && !$maintenance['actual_end']) {
                $sets[] = "actual_end = NOW()";
            }
        }

        if (!empty($sets)) {
            $params[] = $id;
            $sql = "UPDATE status_maintenance SET " . implode(', ', $sets) . ", updated_at = NOW() WHERE id = ?";
            $this->db->execute($sql, $params);
        }

        // Update service status based on maintenance status
        if (isset($data['status']) && ($maintenance['auto_update_status'] ?? true)) {
            $services = $this->getMaintenanceServices($id);
            foreach ($services as $service) {
                if ($data['status'] === 'in_progress') {
                    $this->updateServiceStatus($service['id'], 'maintenance');
                } elseif (in_array($data['status'], ['completed', 'cancelled'])) {
                    $this->updateServiceStatus($service['id'], 'operational');
                }
            }
        }

        // Send notification on status change
        if (isset($data['status']) && $data['status'] !== $maintenance['status']) {
            $this->sendMaintenanceNotification($id, $data['status']);
        }

        return true;
    }

    public function deleteMaintenance($id) {
        return $this->db->execute("DELETE FROM status_maintenance WHERE id = ?", [$id]);
    }

    // =========================================
    // NOTIFICATION METHODS
    // =========================================

    public function sendServiceStatusNotification($serviceId, $oldStatus, $newStatus) {
        $service = $this->getService($serviceId);
        if (!$service) return;

        $statusEmojis = [
            'operational' => '🟢',
            'degraded' => '🟡',
            'partial_outage' => '🟠',
            'major_outage' => '🔴',
            'maintenance' => '🔵'
        ];

        $oldEmoji = $statusEmojis[$oldStatus] ?? '⚪';
        $newEmoji = $statusEmojis[$newStatus] ?? '⚪';

        $message = "**⚡ Status Änderung**\n\n";
        $message .= "**{$service['name']}**\n";
        $message .= "{$oldEmoji} " . self::STATUS_LABELS[$oldStatus] . " → {$newEmoji} " . self::STATUS_LABELS[$newStatus];

        $this->sendDiscordNotification($message, $newStatus, true);
    }

    public function sendIncidentNotification($incidentId, $type = 'created') {
        $incident = $this->getIncident($incidentId);
        if (!$incident) return;

        $typeEmojis = [
            'created' => '🚨',
            'updated' => '📝',
            'resolved' => '✅'
        ];
        $emoji = $typeEmojis[$type] ?? '📢';

        $titles = [
            'created' => 'Neuer Vorfall',
            'updated' => 'Vorfall aktualisiert',
            'resolved' => 'Vorfall behoben'
        ];
        $title = $titles[$type] ?? 'Vorfall Update';

        $impactEmojis = [
            'none' => '⚪',
            'minor' => '🟡',
            'major' => '🟠',
            'critical' => '🔴'
        ];
        $impactEmoji = $impactEmojis[$incident['impact']] ?? '⚪';

        $message = "**{$emoji} {$title}**\n\n";
        $message .= "**{$incident['title']}**\n";
        $message .= "{$impactEmoji} Auswirkung: " . self::IMPACT_LABELS[$incident['impact']] . "\n";
        $message .= "📊 Status: " . self::INCIDENT_STATUS_LABELS[$incident['status']] . "\n\n";
        $message .= $incident['message'];

        $overallStatus = $this->getOverallStatus();
        $this->sendDiscordNotification($message, $overallStatus, true);
        $this->sendEmailToSubscribers($title, $message, 'incident');
    }

    public function sendMaintenanceNotification($maintenanceId, $type = 'scheduled') {
        $maintenance = $this->getMaintenance($maintenanceId);
        if (!$maintenance) return;

        $typeEmojis = [
            'scheduled' => '📅',
            'in_progress' => '🔧',
            'completed' => '✅',
            'cancelled' => '❌'
        ];
        $emoji = $typeEmojis[$type] ?? '🔧';

        $titles = [
            'scheduled' => 'Geplante Wartung',
            'in_progress' => 'Wartung gestartet',
            'completed' => 'Wartung abgeschlossen',
            'cancelled' => 'Wartung abgebrochen'
        ];
        $title = $titles[$type] ?? 'Wartungsupdate';

        $message = "**{$emoji} {$title}**\n\n";
        $message .= "**{$maintenance['title']}**\n";
        $message .= "🕐 " . date('d.m.Y H:i', strtotime($maintenance['scheduled_start']));
        $message .= " - " . date('d.m.Y H:i', strtotime($maintenance['scheduled_end'])) . "\n\n";
        $message .= $maintenance['description'];

        $overallStatus = $type === 'completed' ? $this->getOverallStatus() : 'maintenance';
        $this->sendDiscordNotification($message, $overallStatus, true);
        $this->sendEmailToSubscribers($title, $message, 'maintenance');
    }

    private function sendDiscordNotification($message, $status = 'operational', $includeServiceList = true) {
        $settings = $this->getSettings();

        if (!($settings['discord_notifications_enabled'] ?? false)) {
            return;
        }

        $webhookUrl = $settings['discord_webhook_url'] ?? '';
        if (empty($webhookUrl)) {
            return;
        }

        $colors = [
            'operational' => 0x22c55e,
            'degraded' => 0xeab308,
            'partial_outage' => 0xf97316,
            'major_outage' => 0xef4444,
            'maintenance' => 0x3b82f6
        ];

        // Animated/pulsing style emojis - using standard colored circles
        // For truly animated emojis, custom Discord server emojis would be needed
        $statusEmojis = [
            'operational' => '🟢',
            'degraded' => '🟡',
            'partial_outage' => '🟠',
            'major_outage' => '🔴',
            'maintenance' => '🔵'
        ];

        $statusUrl = $settings['status_page_url'] ?? 'https://dohmeyer-systems.de/status';
        $statusDomain = parse_url($statusUrl, PHP_URL_HOST) ?? 'dohmeyer-systems.de';

        // Build description with all services grouped by category (like the screenshot)
        $descriptionLines = [];

        if ($includeServiceList) {
            $services = $this->getAllServices(true, true);
            $servicesByCategory = [];

            foreach ($services as $service) {
                $categoryName = $service['category_name'] ?? $service['category'] ?? 'Sonstige';
                if (!isset($servicesByCategory[$categoryName])) {
                    $servicesByCategory[$categoryName] = [];
                }
                $servicesByCategory[$categoryName][] = $service;
            }

            // Fallback category labels if category_name is not set
            $categoryLabels = [
                'core' => 'Kernsysteme',
                'infrastructure' => 'Infrastruktur',
                'integrations' => 'Integrationen',
                'other' => 'Sonstige'
            ];

            foreach ($servicesByCategory as $category => $categoryServices) {
                // Category header (use stored name or fallback)
                $categoryLabel = $categoryLabels[$category] ?? $category;
                $descriptionLines[] = "**{$categoryLabel}**";

                // Services under this category
                foreach ($categoryServices as $service) {
                    $emoji = $statusEmojis[$service['current_status']] ?? '⚪';
                    $descriptionLines[] = "{$emoji} {$service['name']}";
                }

                // Empty line between categories
                $descriptionLines[] = "";
            }
        }

        // Add message at the top if provided
        $fullDescription = !empty($message) ? $message . "\n\n" : "";
        $fullDescription .= implode("\n", $descriptionLines);

        // German formatted timestamp "heute um 14:42 Uhr"
        setlocale(LC_TIME, 'de_DE.UTF-8', 'de_DE', 'deu_deu');
        $footerText = $statusDomain . ' • heute um ' . date('H:i') . ' Uhr';

        $payload = [
            'embeds' => [[
                'title' => "Dienste von {$statusDomain}",
                'url' => $statusUrl,
                'description' => trim($fullDescription),
                'color' => $colors[$status] ?? 0x22c55e,
                'footer' => [
                    'text' => $footerText
                ]
            ]],
            'components' => [[
                'type' => 1,
                'components' => [[
                    'type' => 2,
                    'style' => 5,
                    'label' => 'Homepage',
                    'url' => $statusUrl
                ]]
            ]]
        ];

        $ch = curl_init($webhookUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10
        ]);
        curl_exec($ch);
        curl_close($ch);
    }

    /**
     * Send a full status overview to Discord (clean format like screenshot)
     */
    public function sendDiscordStatusOverview() {
        $settings = $this->getSettings();

        if (!($settings['discord_notifications_enabled'] ?? false)) {
            return false;
        }

        $webhookUrl = $settings['discord_webhook_url'] ?? '';
        if (empty($webhookUrl)) {
            return false;
        }

        $overallStatus = $this->getOverallStatus();

        // Send without message for clean display like the screenshot
        $this->sendDiscordNotification('', $overallStatus, true);
        return true;
    }

    private function sendEmailToSubscribers($subject, $message, $type) {
        $settings = $this->getSettings();

        if (!($settings['email_notifications_enabled'] ?? true)) {
            return;
        }

        $field = $type === 'maintenance' ? 'notify_maintenance' : 'notify_incidents';

        $subscribers = $this->db->fetchAll("
            SELECT email FROM status_subscribers
            WHERE is_verified = 1 AND $field = 1
        ");

        foreach ($subscribers as $subscriber) {
            // Queue email or send directly
            // For now, we'll just log it
            $this->db->execute("
                INSERT INTO status_notifications (type, reference_type, reference_id, recipient, subject, message, status)
                VALUES ('email', ?, 0, ?, ?, ?, 'pending')
            ", [$type, $subscriber['email'], $subject, $message]);
        }
    }

    // =========================================
    // SUBSCRIBER METHODS
    // =========================================

    public function subscribe($email) {
        $existing = $this->db->fetch("SELECT * FROM status_subscribers WHERE email = ?", [$email]);

        if ($existing) {
            if ($existing['is_verified']) {
                return ['success' => false, 'error' => 'already_subscribed'];
            }
            // Resend verification
            return $this->resendVerification($existing['id']);
        }

        $verificationToken = bin2hex(random_bytes(32));
        $unsubscribeToken = bin2hex(random_bytes(32));

        $this->db->execute("
            INSERT INTO status_subscribers (email, verification_token, unsubscribe_token)
            VALUES (?, ?, ?)
        ", [$email, $verificationToken, $unsubscribeToken]);

        // Send verification email
        $this->sendVerificationEmail($email, $verificationToken);

        return ['success' => true, 'message' => 'verification_sent'];
    }

    public function verifySubscription($token) {
        $subscriber = $this->db->fetch("SELECT * FROM status_subscribers WHERE verification_token = ?", [$token]);

        if (!$subscriber) {
            return false;
        }

        $this->db->execute("
            UPDATE status_subscribers
            SET is_verified = 1, verified_at = NOW(), verification_token = NULL
            WHERE id = ?
        ", [$subscriber['id']]);

        return true;
    }

    public function unsubscribe($token) {
        return $this->db->execute("DELETE FROM status_subscribers WHERE unsubscribe_token = ?", [$token]);
    }

    private function sendVerificationEmail($email, $token) {
        // Implement actual email sending here
        $verifyUrl = "https://status.dohmeyer-systems.de/verify?token=$token";
        // Use EmailService to send
    }

    private function resendVerification($subscriberId) {
        $newToken = bin2hex(random_bytes(32));
        $this->db->execute("UPDATE status_subscribers SET verification_token = ? WHERE id = ?", [$newToken, $subscriberId]);

        $subscriber = $this->db->fetch("SELECT email FROM status_subscribers WHERE id = ?", [$subscriberId]);
        $this->sendVerificationEmail($subscriber['email'], $newToken);

        return ['success' => true, 'message' => 'verification_resent'];
    }

    // =========================================
    // SETTINGS METHODS
    // =========================================

    public function getSettings() {
        $settings = [];
        $rows = $this->db->fetchAll("SELECT setting_key, setting_value FROM status_settings");

        foreach ($rows as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }

        return $settings;
    }

    public function getSetting($key, $default = null) {
        $result = $this->db->fetch("SELECT setting_value FROM status_settings WHERE setting_key = ?", [$key]);
        return $result ? $result['setting_value'] : $default;
    }

    public function updateSetting($key, $value) {
        return $this->db->execute("
            INSERT INTO status_settings (setting_key, setting_value)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ", [$key, $value]);
    }

    // =========================================
    // UTILITY METHODS
    // =========================================

    public function getOverallStatus() {
        $services = $this->getAllServices(true, true);

        $statuses = array_column($services, 'current_status');

        if (in_array('major_outage', $statuses)) return 'major_outage';
        if (in_array('partial_outage', $statuses)) return 'partial_outage';
        if (in_array('maintenance', $statuses)) return 'maintenance';
        if (in_array('degraded', $statuses)) return 'degraded';

        return 'operational';
    }

    public function getStatusSummary() {
        $services = $this->getAllServices(true, true);
        $activeIncidents = $this->getActiveIncidents();
        $activeMaintenance = $this->getActiveMaintenance();
        $upcomingMaintenance = $this->getUpcomingMaintenance();

        return [
            'overall_status' => $this->getOverallStatus(),
            'services' => $services,
            'active_incidents' => $activeIncidents,
            'active_maintenance' => $activeMaintenance,
            'upcoming_maintenance' => $upcomingMaintenance,
            'overall_uptime' => $this->calculateOverallUptime()
        ];
    }

    private function createSlug($text) {
        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/[äÄ]/', 'ae', $text);
        $text = preg_replace('/[öÖ]/', 'oe', $text);
        $text = preg_replace('/[üÜ]/', 'ue', $text);
        $text = preg_replace('/ß/', 'ss', $text);
        $text = preg_replace('/[^a-z0-9\-]/', '-', $text);
        $text = preg_replace('/-+/', '-', $text);
        $text = trim($text, '-');
        return $text . '-' . substr(md5(time()), 0, 6);
    }
}
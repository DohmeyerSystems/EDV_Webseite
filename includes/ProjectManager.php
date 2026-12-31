<?php

class ProjectManager {
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    /** Admin: jeder Auftrag. Projektmanager: nur zugewiesene (project_manager_assignments). */
    public function canAccessOrder($orderId, string $userId, string $role): bool {
        if ($role === 'admin') return true;
        if ($role !== 'project_manager' || (int) $orderId <= 0) return false;
        $stmt = $this->pdo->prepare("SELECT 1 FROM project_manager_assignments WHERE order_id = ? AND project_manager_id = ? LIMIT 1");
        $stmt->execute([(int) $orderId, $userId]);
        return (bool) $stmt->fetchColumn();
    }

    /** Auftrag eines Meilensteins (0, wenn es ihn nicht gibt) */
    public function milestoneOrderId($milestoneId): int {
        $stmt = $this->pdo->prepare("SELECT order_id FROM project_milestones WHERE id = ?");
        $stmt->execute([(int) $milestoneId]);
        return (int) $stmt->fetchColumn();
    }
    
    /**
     * Create project milestones for an order
     */
    public function createProjectMilestones($orderId, $milestones) {
        // DEBUG: Log entry point
        error_log("=== createProjectMilestones START ===");
        error_log("OrderID: " . $orderId);
        error_log("Milestones count: " . count($milestones));
        error_log("Milestones data: " . json_encode($milestones));

        try {
            error_log("DEBUG: Starting database transaction");
            $this->pdo->beginTransaction();

            // Delete existing milestones
            error_log("DEBUG: Deleting existing milestones for order " . $orderId);
            $stmt = $this->pdo->prepare("DELETE FROM project_milestones WHERE order_id = ?");
            $stmt->execute([$orderId]);
            $deletedCount = $stmt->rowCount();
            error_log("DEBUG: Deleted " . $deletedCount . " existing milestones");

            // Insert new milestones
            error_log("DEBUG: Preparing INSERT statement");
            $stmt = $this->pdo->prepare("
                INSERT INTO project_milestones (order_id, title, description, estimated_completion, status, order_position)
                VALUES (?, ?, ?, ?, 'pending', ?)
            ");

            $insertedCount = 0;
            foreach ($milestones as $index => $milestone) {
                error_log("DEBUG: Inserting milestone " . ($index + 1) . ": " . $milestone['title']);
                $stmt->execute([
                    $orderId,
                    $milestone['title'],
                    $milestone['description'],
                    $milestone['estimated_completion'],
                    $index + 1
                ]);
                $insertedCount++;
                error_log("DEBUG: Successfully inserted milestone " . ($index + 1));
            }

            error_log("DEBUG: Committing transaction - inserted " . $insertedCount . " milestones");
            $this->pdo->commit();
            error_log("DEBUG: Transaction committed successfully!");
            error_log("=== createProjectMilestones END (SUCCESS) ===");
            return true;

        } catch (Exception $e) {
            error_log("DEBUG: Exception caught! Rolling back transaction");
            error_log("DEBUG: Exception message: " . $e->getMessage());
            error_log("DEBUG: Exception trace: " . $e->getTraceAsString());
            $this->pdo->rollBack();
            error_log('Error creating milestones: ' . $e->getMessage());
            error_log("=== createProjectMilestones END (ERROR) ===");
            return false;
        }
    }
    
    /**
     * Get project milestones for an order
     */
    public function getProjectMilestones($orderId) {
        $stmt = $this->pdo->prepare("
            SELECT * FROM project_milestones 
            WHERE order_id = ? 
            ORDER BY order_position ASC
        ");
        $stmt->execute([$orderId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Update milestone status
     */
    public function updateMilestoneStatus($milestoneId, $status, $notes = null) {
        $completedAt = ($status === 'completed') ? date('Y-m-d H:i:s') : null;

        $stmt = $this->pdo->prepare("
            UPDATE project_milestones
            SET status = ?, notes = ?, completed_at = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");

        return $stmt->execute([$status, $notes, $completedAt, $milestoneId]);
    }

    /**
     * Add a single milestone to a project
     */
    public function addSingleMilestone($orderId, $title, $description, $estimatedCompletion) {
        try {
            // Get the highest order_position
            $stmt = $this->pdo->prepare("SELECT MAX(order_position) as max_pos FROM project_milestones WHERE order_id = ?");
            $stmt->execute([$orderId]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $nextPosition = ($result['max_pos'] ?? 0) + 1;

            // Insert new milestone
            $stmt = $this->pdo->prepare("
                INSERT INTO project_milestones (order_id, title, description, estimated_completion, status, order_position)
                VALUES (?, ?, ?, ?, 'pending', ?)
            ");
            $stmt->execute([$orderId, $title, $description, $estimatedCompletion, $nextPosition]);

            return $this->pdo->lastInsertId();
        } catch (Exception $e) {
            error_log('Error adding milestone: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Update a milestone
     */
    public function updateMilestone($milestoneId, $title, $description, $estimatedCompletion) {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE project_milestones
                SET title = ?, description = ?, estimated_completion = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");
            $stmt->execute([$title, $description, $estimatedCompletion, $milestoneId]);
            return true;
        } catch (Exception $e) {
            error_log('Error updating milestone: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Delete a milestone
     */
    public function deleteMilestone($milestoneId) {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM project_milestones WHERE id = ?");
            $stmt->execute([$milestoneId]);
            return true;
        } catch (Exception $e) {
            error_log('Error deleting milestone: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get project progress percentage
     */
    public function getProjectProgress($orderId) {
        $stmt = $this->pdo->prepare("
            SELECT 
                COUNT(*) as total_milestones,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_milestones
            FROM project_milestones 
            WHERE order_id = ?
        ");
        $stmt->execute([$orderId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result['total_milestones'] == 0) {
            return 0;
        }
        
        return round(($result['completed_milestones'] / $result['total_milestones']) * 100, 1);
    }
    
    /**
     * Add project update/log entry
     */
    public function addProjectUpdate($orderId, $title, $description, $userId = null) {
        $stmt = $this->pdo->prepare("
            INSERT INTO project_updates (order_id, title, description, user_id, created_at) 
            VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)
        ");
        
        return $stmt->execute([$orderId, $title, $description, $userId]);
    }
    
    /**
     * Get project updates for an order
     */
    public function getProjectUpdates($orderId) {
        $stmt = $this->pdo->prepare("
            SELECT pu.*, u.first_name, u.last_name
            FROM project_updates pu
            LEFT JOIN users u ON pu.user_id = u.id
            WHERE pu.order_id = ?
            ORDER BY pu.created_at DESC
        ");
        $stmt->execute([$orderId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Get default milestones for service type
     */
    public function getDefaultMilestones($serviceType) {
        error_log("DEBUG getDefaultMilestones: Requested service_type = '" . $serviceType . "'");

        $defaultMilestones = [
            'web_development' => [
                [
                    'title' => 'Anforderungsanalyse',
                    'description' => 'Detaillierte Analyse der Projektanforderungen und Erstellung des Lastenhefts',
                    'estimated_days' => 3
                ],
                [
                    'title' => 'Design & Konzept',
                    'description' => 'Erstellung des visuellen Designs und der technischen Architektur',
                    'estimated_days' => 7
                ],
                [
                    'title' => 'Frontend Entwicklung',
                    'description' => 'Umsetzung der Benutzeroberfläche und responsiven Designs',
                    'estimated_days' => 10
                ],
                [
                    'title' => 'Backend Entwicklung',
                    'description' => 'Implementierung der serverseitigen Logik und Datenbankintegration',
                    'estimated_days' => 14
                ],
                [
                    'title' => 'Testing & QA',
                    'description' => 'Umfassende Tests und Qualitätssicherung der Anwendung',
                    'estimated_days' => 5
                ],
                [
                    'title' => 'Deployment & Go-Live',
                    'description' => 'Live-Schaltung der Anwendung und finale Abnahme',
                    'estimated_days' => 2
                ]
            ],
            'minecraft_plugin' => [
                [
                    'title' => 'Plugin Konzept',
                    'description' => 'Detaillierte Planung der Plugin-Funktionalitäten und API-Nutzung',
                    'estimated_days' => 2
                ],
                [
                    'title' => 'Core Entwicklung',
                    'description' => 'Implementierung der Haupt-Funktionalitäten des Plugins',
                    'estimated_days' => 7
                ],
                [
                    'title' => 'Commands & Events',
                    'description' => 'Erstellung von Befehlen und Event-Handlern',
                    'estimated_days' => 5
                ],
                [
                    'title' => 'Configuration & Permissions',
                    'description' => 'Konfigurationssystem und Berechtigungsmanagement',
                    'estimated_days' => 3
                ],
                [
                    'title' => 'Testing & Debugging',
                    'description' => 'Umfassende Tests auf verschiedenen Server-Versionen',
                    'estimated_days' => 4
                ],
                [
                    'title' => 'Dokumentation & Release',
                    'description' => 'Erstellung der Dokumentation und finaler Release',
                    'estimated_days' => 2
                ]
            ],
            'consulting_support' => [
                [
                    'title' => 'Beratungsgespräch & Anforderungsaufnahme',
                    'description' => 'Initiales Gespräch zur Erfassung der Anforderungen und Ziele',
                    'estimated_days' => 1
                ],
                [
                    'title' => 'Analyse & Konzeptentwicklung',
                    'description' => 'Detaillierte Analyse und Erstellung eines maßgeschneiderten Konzepts',
                    'estimated_days' => 3
                ],
                [
                    'title' => 'Umsetzung & Implementation',
                    'description' => 'Praktische Umsetzung der entwickelten Lösung',
                    'estimated_days' => 5
                ],
                [
                    'title' => 'Testing & Optimierung',
                    'description' => 'Tests und Feintuning der implementierten Lösung',
                    'estimated_days' => 2
                ],
                [
                    'title' => 'Dokumentation & Schulung',
                    'description' => 'Erstellung der Dokumentation und Schulung des Teams',
                    'estimated_days' => 2
                ],
                [
                    'title' => 'Abnahme & Support',
                    'description' => 'Finale Abnahme und Einrichtung des laufenden Supports',
                    'estimated_days' => 1
                ]
            ],
            'technical_service' => [
                [
                    'title' => 'Diagnose & Analyse',
                    'description' => 'Gründliche Diagnose des Problems bzw. Analyse der Anforderungen',
                    'estimated_days' => 1
                ],
                [
                    'title' => 'Kostenvoranschlag & Planung',
                    'description' => 'Erstellung eines detaillierten Kostenvoranschlags und Arbeitsplans',
                    'estimated_days' => 1
                ],
                [
                    'title' => 'Materialbeschaffung',
                    'description' => 'Beschaffung aller benötigten Komponenten und Materialien',
                    'estimated_days' => 3
                ],
                [
                    'title' => 'Durchführung der Arbeiten',
                    'description' => 'Ausführung der technischen Arbeiten (Zusammenbau, Reparatur, Datenwiederherstellung oder Backup-Einrichtung)',
                    'estimated_days' => 2
                ],
                [
                    'title' => 'Testing & Qualitätskontrolle',
                    'description' => 'Umfassende Tests und Qualitätsprüfung der durchgeführten Arbeiten',
                    'estimated_days' => 1
                ],
                [
                    'title' => 'Übergabe & Dokumentation',
                    'description' => 'Übergabe an den Kunden mit Dokumentation und Einweisung',
                    'estimated_days' => 1
                ]
            ]
        ];

        error_log("DEBUG getDefaultMilestones: Available service types = " . implode(', ', array_keys($defaultMilestones)));
        $result = $defaultMilestones[$serviceType] ?? [];
        error_log("DEBUG getDefaultMilestones: Returning " . count($result) . " milestones");

        return $result;
    }
    
    /**
     * Auto-create milestones for new orders
     */
    public function autoCreateMilestones($orderId, $serviceType) {
        error_log("=== autoCreateMilestones START ===");
        error_log("DEBUG: OrderID: " . $orderId);
        error_log("DEBUG: ServiceType (original): " . $serviceType);

        // Normalize service type to match array keys
        // Convert "Minecraft Plugin" -> "minecraft_plugin"
        // Convert "Web Development" -> "web_development"
        // Convert "Consulting & Support" -> "consulting_support"
        $normalizedServiceType = trim($serviceType);
        $normalizedServiceType = str_replace('&', '', $normalizedServiceType); // Remove &
        $normalizedServiceType = preg_replace('/\s+/', '_', $normalizedServiceType); // Multiple spaces to single underscore
        $normalizedServiceType = strtolower($normalizedServiceType);
        $normalizedServiceType = preg_replace('/_+/', '_', $normalizedServiceType); // Multiple underscores to single
        $normalizedServiceType = trim($normalizedServiceType, '_'); // Remove leading/trailing underscores
        error_log("DEBUG: ServiceType (normalized): " . $normalizedServiceType);

        $defaultMilestones = $this->getDefaultMilestones($normalizedServiceType);
        error_log("DEBUG: getDefaultMilestones returned " . count($defaultMilestones) . " default milestones");

        if (empty($defaultMilestones)) {
            error_log("DEBUG: No default milestones found for service type: " . $normalizedServiceType);
            error_log("=== autoCreateMilestones END (NO MILESTONES) ===");
            return false;
        }

        $milestones = [];
        $currentDate = new DateTime();
        error_log("DEBUG: Starting date: " . $currentDate->format('Y-m-d'));

        foreach ($defaultMilestones as $index => $milestone) {
            $estimatedCompletion = clone $currentDate;
            $estimatedCompletion->add(new DateInterval('P' . $milestone['estimated_days'] . 'D'));

            $milestones[] = [
                'title' => $milestone['title'],
                'description' => $milestone['description'],
                'estimated_completion' => $estimatedCompletion->format('Y-m-d')
            ];

            error_log("DEBUG: Milestone " . ($index + 1) . " prepared: " . $milestone['title'] . " (due: " . $estimatedCompletion->format('Y-m-d') . ")");

            // Add estimated days for next milestone
            $currentDate->add(new DateInterval('P' . $milestone['estimated_days'] . 'D'));
        }

        error_log("DEBUG: Total milestones prepared: " . count($milestones));
        error_log("DEBUG: Calling createProjectMilestones...");
        $result = $this->createProjectMilestones($orderId, $milestones);
        error_log("DEBUG: createProjectMilestones returned: " . ($result ? 'true' : 'false'));
        error_log("=== autoCreateMilestones END ===");

        return $result;
    }

    // ===================================================
    // PROJECT MANAGER ASSIGNMENT METHODS
    // ===================================================

    /**
     * Assign a project manager to an order
     */
    public function assignProjectManager($orderId, $projectManagerId, $assignedBy = null, $notes = null) {
        try {
            // Check if already assigned
            $stmt = $this->pdo->prepare("
                SELECT id FROM project_manager_assignments WHERE order_id = ?
            ");
            $stmt->execute([$orderId]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                // Update existing assignment
                $stmt = $this->pdo->prepare("
                    UPDATE project_manager_assignments
                    SET project_manager_id = ?, assigned_by = ?, notes = ?, assigned_at = CURRENT_TIMESTAMP
                    WHERE order_id = ?
                ");
                return $stmt->execute([$projectManagerId, $assignedBy, $notes, $orderId]);
            } else {
                // Create new assignment
                $stmt = $this->pdo->prepare("
                    INSERT INTO project_manager_assignments (order_id, project_manager_id, assigned_by, notes, assigned_at)
                    VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)
                ");
                return $stmt->execute([$orderId, $projectManagerId, $assignedBy, $notes]);
            }
        } catch (Exception $e) {
            error_log('Error assigning PM: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get assigned project manager for an order
     */
    public function getAssignedProjectManager($orderId) {
        $stmt = $this->pdo->prepare("
            SELECT pma.*, u.email, u.first_name, u.last_name
            FROM project_manager_assignments pma
            JOIN users u ON pma.project_manager_id = u.id
            WHERE pma.order_id = ?
        ");
        $stmt->execute([$orderId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Get all orders assigned to a project manager
     */
    public function getProjectManagerOrders($projectManagerId, $status = null) {
        $sql = "
            SELECT o.*, s.name as service_name, s.category,
                   u.first_name as customer_first_name, u.last_name as customer_last_name,
                   pma.assigned_at
            FROM project_manager_assignments pma
            JOIN orders o ON pma.order_id = o.id
            LEFT JOIN services s ON o.service_id = s.id
            LEFT JOIN users u ON o.user_id = u.id
            WHERE pma.project_manager_id = ?
        ";

        $params = [$projectManagerId];

        if ($status) {
            $sql .= " AND o.status = ?";
            $params[] = $status;
        }

        $sql .= " ORDER BY pma.assigned_at DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get all available project managers
     */
    public function getAvailableProjectManagers() {
        $stmt = $this->pdo->prepare("
            SELECT u.id, u.email, u.first_name, u.last_name, u.role,
                   COUNT(pma.id) as active_projects
            FROM users u
            LEFT JOIN project_manager_assignments pma ON u.id = pma.project_manager_id
            WHERE u.role IN ('project_manager', 'admin')
            GROUP BY u.id
            ORDER BY active_projects ASC, u.first_name ASC
        ");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ===================================================
    // PROJECT MESSAGES / CHAT SYSTEM
    // ===================================================

    /**
     * Send a message in project chat
     */
    public function sendMessage($orderId, $senderId, $message, $attachments = []) {
        try {
            $this->pdo->beginTransaction();

            // Insert message
            $stmt = $this->pdo->prepare("
                INSERT INTO project_messages (order_id, sender_id, message, created_at)
                VALUES (?, ?, ?, CURRENT_TIMESTAMP)
            ");
            $stmt->execute([$orderId, $senderId, $message]);
            $messageId = $this->pdo->lastInsertId();

            // Insert attachments if any
            if (!empty($attachments)) {
                $stmt = $this->pdo->prepare("
                    INSERT INTO message_attachments (message_id, filename, original_filename, file_path, file_size, mime_type)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");

                foreach ($attachments as $attachment) {
                    $stmt->execute([
                        $messageId,
                        $attachment['filename'],
                        $attachment['original_filename'],
                        $attachment['file_path'],
                        $attachment['file_size'],
                        $attachment['mime_type']
                    ]);
                }
            }

            // Update unread counts for other users
            $this->updateUnreadCounts($orderId, $senderId);

            $this->pdo->commit();
            return $messageId;

        } catch (Exception $e) {
            $this->pdo->rollBack();
            error_log('Error sending message: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get messages for an order
     */
    public function getMessages($orderId, $limit = 100, $offset = 0) {
        $stmt = $this->pdo->prepare("
            SELECT pm.*,
                   u.first_name, u.last_name, u.email, u.role,
                   GROUP_CONCAT(
                       CONCAT_WS('|', ma.id, ma.original_filename, ma.file_size, ma.mime_type)
                       SEPARATOR ':::'
                   ) as attachments_data
            FROM project_messages pm
            JOIN users u ON pm.sender_id = u.id
            LEFT JOIN message_attachments ma ON pm.id = ma.message_id
            WHERE pm.order_id = ?
            GROUP BY pm.id
            ORDER BY pm.created_at ASC
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$orderId, $limit, $offset]);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Parse attachments
        foreach ($messages as &$message) {
            $message['attachments'] = [];
            if (!empty($message['attachments_data'])) {
                $attachmentsRaw = explode(':::', $message['attachments_data']);
                foreach ($attachmentsRaw as $attachmentStr) {
                    if (!empty($attachmentStr)) {
                        list($id, $filename, $size, $mime) = explode('|', $attachmentStr);
                        $message['attachments'][] = [
                            'id' => $id,
                            'filename' => $filename,
                            'file_size' => $size,
                            'mime_type' => $mime
                        ];
                    }
                }
            }
            unset($message['attachments_data']);
        }

        return $messages;
    }

    /**
     * Get unread message count for a user
     */
    public function getUnreadCount($orderId, $userId) {
        $stmt = $this->pdo->prepare("
            SELECT unread_count
            FROM message_read_status
            WHERE order_id = ? AND user_id = ?
        ");
        $stmt->execute([$orderId, $userId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ? (int)$result['unread_count'] : 0;
    }

    /**
     * Mark messages as read
     */
    public function markMessagesAsRead($orderId, $userId) {
        try {
            // Get last message ID
            $stmt = $this->pdo->prepare("
                SELECT MAX(id) as last_message_id
                FROM project_messages
                WHERE order_id = ?
            ");
            $stmt->execute([$orderId]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $lastMessageId = $result['last_message_id'];

            if (!$lastMessageId) {
                return true;
            }

            // Update or insert read status
            $stmt = $this->pdo->prepare("
                INSERT INTO message_read_status (order_id, user_id, last_read_message_id, last_read_at, unread_count)
                VALUES (?, ?, ?, CURRENT_TIMESTAMP, 0)
                ON DUPLICATE KEY UPDATE
                    last_read_message_id = ?,
                    last_read_at = CURRENT_TIMESTAMP,
                    unread_count = 0
            ");
            return $stmt->execute([$orderId, $userId, $lastMessageId, $lastMessageId]);

        } catch (Exception $e) {
            error_log('Error marking messages as read: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Update unread counts after new message
     */
    private function updateUnreadCounts($orderId, $senderId) {
        // Get all participants (customer + PM)
        $stmt = $this->pdo->prepare("
            SELECT DISTINCT user_id
            FROM (
                SELECT user_id FROM orders WHERE id = ?
                UNION
                SELECT project_manager_id as user_id FROM project_manager_assignments WHERE order_id = ?
            ) as participants
            WHERE user_id != ?
        ");
        $stmt->execute([$orderId, $orderId, $senderId]);
        $participants = $stmt->fetchAll(PDO::FETCH_COLUMN);

        // Increment unread count for each participant
        $stmt = $this->pdo->prepare("
            INSERT INTO message_read_status (order_id, user_id, unread_count)
            VALUES (?, ?, 1)
            ON DUPLICATE KEY UPDATE unread_count = unread_count + 1
        ");

        foreach ($participants as $userId) {
            $stmt->execute([$orderId, $userId]);
        }
    }

    // ===================================================
    // PROJECT FILES & DOWNLOAD SYSTEM
    // ===================================================

    /**
     * Upload project file with versioning
     */
    public function uploadProjectFile($orderId, $fileData, $uploadedBy, $category = 'deliverable') {
        try {
            $this->pdo->beginTransaction();

            // Check if file with same name exists
            $stmt = $this->pdo->prepare("
                SELECT id, version FROM project_files
                WHERE order_id = ? AND original_filename = ? AND category = ?
                ORDER BY created_at DESC LIMIT 1
            ");
            $stmt->execute([$orderId, $fileData['original_filename'], $category]);
            $existingFile = $stmt->fetch(PDO::FETCH_ASSOC);

            $version = '1.0';
            $fileId = null;

            if ($existingFile) {
                // Increment version
                $currentVersion = $existingFile['version'];
                $versionParts = explode('.', $currentVersion);
                $versionParts[1] = (int)$versionParts[1] + 1;
                $version = implode('.', $versionParts);
                $fileId = $existingFile['id'];

                // Update existing file record
                $stmt = $this->pdo->prepare("
                    UPDATE project_files
                    SET filename = ?, file_path = ?, file_size = ?, mime_type = ?,
                        version = ?, uploaded_by = ?, created_at = CURRENT_TIMESTAMP
                    WHERE id = ?
                ");
                $stmt->execute([
                    $fileData['filename'],
                    $fileData['file_path'],
                    $fileData['file_size'],
                    $fileData['mime_type'],
                    $version,
                    $uploadedBy,
                    $fileId
                ]);
            } else {
                // Insert new file
                $stmt = $this->pdo->prepare("
                    INSERT INTO project_files
                    (order_id, filename, original_filename, file_path, file_size, mime_type,
                     version, category, description, uploaded_by, is_public, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, CURRENT_TIMESTAMP)
                ");
                $stmt->execute([
                    $orderId,
                    $fileData['filename'],
                    $fileData['original_filename'],
                    $fileData['file_path'],
                    $fileData['file_size'],
                    $fileData['mime_type'],
                    $version,
                    $category,
                    $fileData['description'] ?? null,
                    $uploadedBy
                ]);
                $fileId = $this->pdo->lastInsertId();
            }

            // Save version history
            $stmt = $this->pdo->prepare("
                UPDATE project_file_versions SET is_latest = 0 WHERE file_id = ?
            ");
            $stmt->execute([$fileId]);

            $stmt = $this->pdo->prepare("
                INSERT INTO project_file_versions
                (file_id, version, filename, file_path, file_size, mime_type, uploaded_by, changelog, is_latest)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
            ");
            $stmt->execute([
                $fileId,
                $version,
                $fileData['filename'],
                $fileData['file_path'],
                $fileData['file_size'],
                $fileData['mime_type'],
                $uploadedBy,
                $fileData['changelog'] ?? null
            ]);

            $this->pdo->commit();
            return $fileId;

        } catch (Exception $e) {
            $this->pdo->rollBack();
            error_log('Error uploading file: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get all files for an order
     */
    public function getProjectFiles($orderId, $category = null) {
        $sql = "
            SELECT pf.*,
                   u.first_name as uploader_first_name, u.last_name as uploader_last_name,
                   (SELECT COUNT(*) FROM project_file_versions WHERE file_id = pf.id) as version_count
            FROM project_files pf
            LEFT JOIN users u ON pf.uploaded_by = u.id
            WHERE pf.order_id = ?
        ";

        $params = [$orderId];

        if ($category) {
            $sql .= " AND pf.category = ?";
            $params[] = $category;
        }

        $sql .= " ORDER BY pf.created_at DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get file versions
     */
    public function getFileVersions($fileId) {
        $stmt = $this->pdo->prepare("
            SELECT pfv.*, u.first_name, u.last_name
            FROM project_file_versions pfv
            LEFT JOIN users u ON pfv.uploaded_by = u.id
            WHERE pfv.file_id = ?
            ORDER BY pfv.created_at DESC
        ");
        $stmt->execute([$fileId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get file by ID
     */
    public function getFile($fileId) {
        $stmt = $this->pdo->prepare("
            SELECT pf.*, o.user_id as order_user_id
            FROM project_files pf
            JOIN orders o ON pf.order_id = o.id
            WHERE pf.id = ?
        ");
        $stmt->execute([$fileId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Delete file
     */
    public function deleteFile($fileId) {
        try {
            // Get file info
            $file = $this->getFile($fileId);
            if (!$file) {
                return false;
            }

            // Delete physical file
            if (file_exists($file['file_path'])) {
                unlink($file['file_path']);
            }

            // Delete from database (cascade will handle versions)
            $stmt = $this->pdo->prepare("DELETE FROM project_files WHERE id = ?");
            return $stmt->execute([$fileId]);

        } catch (Exception $e) {
            error_log('Error deleting file: ' . $e->getMessage());
            return false;
        }
    }

    // ===================================================
    // EMAIL NOTIFICATIONS
    // ===================================================

    /**
     * Queue email notification
     */
    public function queueEmailNotification($recipientEmail, $recipientName, $subject, $body, $type, $orderId = null) {
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO email_notifications
                (recipient_email, recipient_name, subject, body, type, related_order_id, status, scheduled_at)
                VALUES (?, ?, ?, ?, ?, ?, 'pending', CURRENT_TIMESTAMP)
            ");
            return $stmt->execute([$recipientEmail, $recipientName, $subject, $body, $type, $orderId]);
        } catch (Exception $e) {
            error_log('Error queueing email: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get pending email notifications
     */
    public function getPendingEmails($limit = 50) {
        $stmt = $this->pdo->prepare("
            SELECT * FROM email_notifications
            WHERE status = 'pending' AND attempts < 3
            ORDER BY scheduled_at ASC
            LIMIT ?
        ");
        $stmt->execute([$limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Mark email as sent
     */
    public function markEmailAsSent($emailId) {
        $stmt = $this->pdo->prepare("
            UPDATE email_notifications
            SET status = 'sent', sent_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        return $stmt->execute([$emailId]);
    }

    /**
     * Mark email as failed
     */
    public function markEmailAsFailed($emailId, $errorMessage) {
        $stmt = $this->pdo->prepare("
            UPDATE email_notifications
            SET status = 'failed', error_message = ?, attempts = attempts + 1
            WHERE id = ?
        ");
        return $stmt->execute([$errorMessage, $emailId]);
    }
}
?>
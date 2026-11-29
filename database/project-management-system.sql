-- Project Management System Migration
-- Adds: Project Manager role, Messages, File Versions, PM Assignments
-- Created: 2026-01-26

-- ===================================================
-- 1. Update Users table to add project_manager role
-- ===================================================

ALTER TABLE `users`
MODIFY COLUMN `role` VARCHAR(50) DEFAULT 'user'
COMMENT 'Roles: user, admin, project_manager';

-- ===================================================
-- 2. Project Manager Assignments
-- ===================================================

CREATE TABLE IF NOT EXISTS `project_manager_assignments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT NOT NULL,
    `project_manager_id` VARCHAR(255) NOT NULL,
    `assigned_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `assigned_by` VARCHAR(255) NULL COMMENT 'Admin who assigned the PM',
    `notes` TEXT NULL COMMENT 'Assignment notes',
    FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`project_manager_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`assigned_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    UNIQUE KEY `unique_order_pm` (`order_id`),
    INDEX `idx_project_manager` (`project_manager_id`),
    INDEX `idx_assigned_at` (`assigned_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Assigns project managers to customer orders';

-- ===================================================
-- 3. Project Messages / Chat System
-- ===================================================

CREATE TABLE IF NOT EXISTS `project_messages` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT NOT NULL,
    `sender_id` VARCHAR(255) NOT NULL,
    `message` TEXT NOT NULL,
    `is_read` TINYINT(1) DEFAULT 0,
    `read_at` TIMESTAMP NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`sender_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `idx_order_id` (`order_id`),
    INDEX `idx_sender_id` (`sender_id`),
    INDEX `idx_created_at` (`created_at`),
    INDEX `idx_is_read` (`is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Chat messages between customers and project managers';

-- ===================================================
-- 4. Message Attachments
-- ===================================================

CREATE TABLE IF NOT EXISTS `message_attachments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `message_id` INT NOT NULL,
    `filename` VARCHAR(255) NOT NULL,
    `original_filename` VARCHAR(255) NOT NULL,
    `file_path` VARCHAR(500) NOT NULL,
    `file_size` INT NOT NULL COMMENT 'Size in bytes',
    `mime_type` VARCHAR(100) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`message_id`) REFERENCES `project_messages`(`id`) ON DELETE CASCADE,
    INDEX `idx_message_id` (`message_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='File attachments for project messages';

-- ===================================================
-- 5. Project File Versions
-- ===================================================

CREATE TABLE IF NOT EXISTS `project_file_versions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `file_id` INT NOT NULL COMMENT 'References project_files.id',
    `version` VARCHAR(50) NOT NULL COMMENT 'Version number: 1.0, 1.1, 2.0, etc.',
    `filename` VARCHAR(255) NOT NULL,
    `file_path` VARCHAR(500) NOT NULL,
    `file_size` INT NOT NULL,
    `mime_type` VARCHAR(100) NOT NULL,
    `uploaded_by` VARCHAR(255) NOT NULL,
    `changelog` TEXT NULL COMMENT 'Changes in this version',
    `is_latest` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`file_id`) REFERENCES `project_files`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`uploaded_by`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `idx_file_id` (`file_id`),
    INDEX `idx_version` (`version`),
    INDEX `idx_is_latest` (`is_latest`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Version history for project files';

-- ===================================================
-- 6. Update project_files table
-- ===================================================

ALTER TABLE `project_files`
ADD COLUMN IF NOT EXISTS `version` VARCHAR(50) DEFAULT '1.0' COMMENT 'Current version',
ADD COLUMN IF NOT EXISTS `description` TEXT NULL COMMENT 'File description',
ADD COLUMN IF NOT EXISTS `category` VARCHAR(100) NULL COMMENT 'deliverable, source_code, documentation, asset, feedback',
ADD INDEX IF NOT EXISTS `idx_category` (`category`),
ADD INDEX IF NOT EXISTS `idx_uploaded_by` (`uploaded_by`);

-- ===================================================
-- 7. Update project_updates table for better compatibility
-- ===================================================

ALTER TABLE `project_updates`
MODIFY COLUMN `user_id` VARCHAR(255) NULL;

-- ===================================================
-- 8. Message Read Status Tracking
-- ===================================================

CREATE TABLE IF NOT EXISTS `message_read_status` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT NOT NULL,
    `user_id` VARCHAR(255) NOT NULL,
    `last_read_message_id` INT NULL,
    `last_read_at` TIMESTAMP NULL,
    `unread_count` INT DEFAULT 0,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`last_read_message_id`) REFERENCES `project_messages`(`id`) ON DELETE SET NULL,
    UNIQUE KEY `unique_order_user` (`order_id`, `user_id`),
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_unread_count` (`unread_count`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Tracks read status for each user in project chats';

-- ===================================================
-- 9. Email Notifications Queue
-- ===================================================

CREATE TABLE IF NOT EXISTS `email_notifications` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `recipient_email` VARCHAR(255) NOT NULL,
    `recipient_name` VARCHAR(255) NULL,
    `subject` VARCHAR(500) NOT NULL,
    `body` TEXT NOT NULL,
    `type` VARCHAR(100) NOT NULL COMMENT 'new_message, milestone_completed, file_uploaded, etc.',
    `related_order_id` INT NULL,
    `status` ENUM('pending', 'sent', 'failed') DEFAULT 'pending',
    `error_message` TEXT NULL,
    `attempts` INT DEFAULT 0,
    `scheduled_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `sent_at` TIMESTAMP NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`related_order_id`) REFERENCES `orders`(`id`) ON DELETE SET NULL,
    INDEX `idx_status` (`status`),
    INDEX `idx_scheduled_at` (`scheduled_at`),
    INDEX `idx_type` (`type`),
    INDEX `idx_recipient` (`recipient_email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Queue for email notifications';

-- ===================================================
-- 10. Insert default project manager (for testing)
-- ===================================================

INSERT INTO `users` (`id`, `email`, `hashed_password`, `first_name`, `last_name`, `role`, `created_at`)
VALUES
    ('pm-001', 'pm@dohmeyer-systems.de', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Project', 'Manager', 'project_manager', NOW())
ON DUPLICATE KEY UPDATE
    `role` = 'project_manager';

-- ===================================================
-- 11. Indexes for Performance
-- ===================================================

-- Additional indexes for orders table
ALTER TABLE `orders`
ADD INDEX IF NOT EXISTS `idx_order_status_user` (`user_id`, `status`);

-- ===================================================
-- MIGRATION COMPLETE
-- ===================================================

-- Summary:
-- ✓ Added project_manager role
-- ✓ Created project_manager_assignments table
-- ✓ Created project_messages table (bidirectional chat)
-- ✓ Created message_attachments table
-- ✓ Created project_file_versions table
-- ✓ Enhanced project_files with categories and versions
-- ✓ Created message_read_status tracking
-- ✓ Created email_notifications queue
-- ✓ Added default project manager user
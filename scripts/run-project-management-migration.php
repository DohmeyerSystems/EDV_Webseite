<?php
/**
 * Project Management System Migration Runner
 * Run this script to set up all new tables and features
 *
 * Usage: php scripts/run-project-management-migration.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Nur über die Kommandozeile.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

echo "🚀 Starting Project Management System Migration...\n\n";

try {
    $db = Database::getInstance();
    $pdo = $db->getConnection();

    // Read the SQL file
    $sqlFile = __DIR__ . '/../database/project-management-system.sql';

    if (!file_exists($sqlFile)) {
        throw new Exception("Migration file not found: {$sqlFile}");
    }

    $sql = file_get_contents($sqlFile);

    // Split into individual statements
    $statements = array_filter(
        array_map('trim', explode(';', $sql)),
        function($stmt) {
            // Remove comments and empty statements
            $stmt = preg_replace('/^--.*$/m', '', $stmt);
            $stmt = trim($stmt);
            return !empty($stmt) && !preg_match('/^(\/\*|\*|COMMENT)/', $stmt);
        }
    );

    echo "📋 Found " . count($statements) . " SQL statements to execute\n\n";

    $executed = 0;
    $failed = 0;

    foreach ($statements as $index => $statement) {
        // Skip comment blocks
        if (empty(trim($statement))) {
            continue;
        }

        try {
            // Extract table/operation info for better logging
            if (preg_match('/CREATE TABLE\s+(?:IF NOT EXISTS\s+)?`?(\w+)`?/i', $statement, $matches)) {
                $info = "Creating table: {$matches[1]}";
            } elseif (preg_match('/ALTER TABLE\s+`?(\w+)`?/i', $statement, $matches)) {
                $info = "Altering table: {$matches[1]}";
            } elseif (preg_match('/INSERT INTO\s+`?(\w+)`?/i', $statement, $matches)) {
                $info = "Inserting data into: {$matches[1]}";
            } else {
                $info = "Executing statement #" . ($index + 1);
            }

            echo "⏳ {$info}... ";

            $pdo->exec($statement);
            echo "✅ Done\n";
            $executed++;

        } catch (PDOException $e) {
            // Check if it's a harmless error (table already exists, etc.)
            if (strpos($e->getMessage(), 'already exists') !== false ||
                strpos($e->getMessage(), 'Duplicate') !== false ||
                strpos($e->getMessage(), 'duplicate') !== false) {
                echo "⚠️  Already exists (skipped)\n";
            } else {
                echo "❌ Failed: " . $e->getMessage() . "\n";
                $failed++;
            }
        }
    }

    echo "\n";
    echo "═══════════════════════════════════════════\n";
    echo "✅ Migration Complete!\n";
    echo "═══════════════════════════════════════════\n";
    echo "Executed: {$executed} statements\n";
    echo "Failed: {$failed} statements\n";
    echo "\n";

    // Verify tables
    echo "🔍 Verifying new tables...\n\n";

    $tables = [
        'project_manager_assignments',
        'project_messages',
        'message_attachments',
        'project_file_versions',
        'message_read_status',
        'email_notifications'
    ];

    foreach ($tables as $table) {
        $stmt = $pdo->query("SHOW TABLES LIKE '{$table}'");
        if ($stmt->rowCount() > 0) {
            echo "✅ Table '{$table}' exists\n";
        } else {
            echo "❌ Table '{$table}' NOT FOUND!\n";
        }
    }

    echo "\n";
    echo "🎉 All done! The project management system is ready to use.\n";
    echo "\n";
    echo "Next steps:\n";
    echo "1. Assign project managers to existing orders\n";
    echo "2. Test the messaging system\n";
    echo "3. Upload project files with versioning\n";
    echo "\n";

} catch (Exception $e) {
    echo "\n";
    echo "═══════════════════════════════════════════\n";
    echo "❌ Migration Failed!\n";
    echo "═══════════════════════════════════════════\n";
    echo "Error: " . $e->getMessage() . "\n";
    echo "\n";
    exit(1);
}
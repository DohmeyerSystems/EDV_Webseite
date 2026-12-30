<?php
/**
 * Backfill Projects Script
 * Creates projects and milestones for all existing paid orders
 *
 * Usage: php scripts/backfill-projects.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Nur über die Kommandozeile.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/ProjectManager.php';

echo "🚀 Starting Project Backfill Script...\n\n";

try {
    $db = Database::getInstance();
    $projectManager = new ProjectManager($db->getConnection());

    // Get all paid orders without milestones in relevant categories
    $stmt = $db->getConnection()->prepare("
        SELECT o.id, o.order_id, o.user_id, o.created_at,
               s.name as service_name, s.category,
               u.first_name, u.last_name, u.email
        FROM orders o
        JOIN services s ON o.service_id = s.id
        LEFT JOIN users u ON o.user_id = u.id
        WHERE o.status IN ('paid', 'processing', 'completed')
        AND s.category IN ('Web Development', 'Minecraft Plugin', 'Consulting & Support')
        ORDER BY o.created_at ASC
    ");
    $stmt->execute();
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($orders)) {
        echo "ℹ️  Keine bezahlten Bestellungen gefunden.\n";
        exit(0);
    }

    echo "📊 Gefunden: " . count($orders) . " bezahlte Bestellungen\n";
    echo "═══════════════════════════════════════════\n\n";

    $created = 0;
    $skipped = 0;
    $failed = 0;

    foreach ($orders as $order) {
        echo "Prüfe Order #{$order['id']} ({$order['service_name']})...\n";

        // Check if milestones already exist
        $existingMilestones = $projectManager->getProjectMilestones($order['id']);

        if (!empty($existingMilestones)) {
            echo "  ⏭️  Übersprungen (Meilensteine existieren bereits: " . count($existingMilestones) . ")\n\n";
            $skipped++;
            continue;
        }

        // Create milestones
        $result = $projectManager->autoCreateMilestones($order['id'], $order['category']);

        if ($result) {
            echo "  ✅ Meilensteine erstellt!\n";

            // Add initial project update
            $projectManager->addProjectUpdate(
                $order['id'],
                'Projekt nachträglich initialisiert',
                'Die Projektstruktur wurde für Ihre Bestellung eingerichtet. Sie können nun den Fortschritt verfolgen und mit Ihrem Projekt-Manager kommunizieren.',
                null // System-generated update
            );

            echo "  ✅ Initiales Update hinzugefügt\n";

            // Show created milestones
            $milestones = $projectManager->getProjectMilestones($order['id']);
            echo "  📋 Erstellt: " . count($milestones) . " Meilensteine\n";
            foreach ($milestones as $i => $milestone) {
                echo "      " . ($i + 1) . ". {$milestone['title']}\n";
            }

            $created++;
            echo "  ✓ Fertig\n\n";
        } else {
            echo "  ❌ Fehler beim Erstellen der Meilensteine\n\n";
            $failed++;
        }
    }

    echo "═══════════════════════════════════════════\n";
    echo "🎉 Backfill abgeschlossen!\n";
    echo "═══════════════════════════════════════════\n";
    echo "Erstellt:      {$created}\n";
    echo "Übersprungen:  {$skipped}\n";
    echo "Fehlgeschlagen: {$failed}\n";
    echo "Gesamt:        " . count($orders) . "\n";
    echo "\n";

    if ($created > 0) {
        echo "✅ Erfolgreich {$created} Projekt(e) nachträglich erstellt!\n";
    }

    if ($failed > 0) {
        echo "⚠️  {$failed} Projekt(e) konnten nicht erstellt werden. Bitte Logs prüfen.\n";
    }

} catch (Exception $e) {
    echo "\n";
    echo "═══════════════════════════════════════════\n";
    echo "❌ Fehler beim Backfill!\n";
    echo "═══════════════════════════════════════════\n";
    echo "Error: " . $e->getMessage() . "\n";
    echo "\n";
    exit(1);
}
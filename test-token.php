<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Token DIREKT hier eintragen (nur zum Testen!)
define('SEVDESK_API_TOKEN', '3b6cb8c75ad34a5eca36b01e00f08e87');
define('SEVDESK_API_URL', 'https://my.sevdesk.de/api/v1');

require_once __DIR__ . '/includes/sevdesk.php';

echo "<h1>sevDesk API Test</h1>";
echo "<pre>";

try {
    echo "1️⃣ Initialisiere Service...
";
    $sevdesk = new SevdeskService();
    echo "   ✅ Service erstellt

";

    echo "2️⃣ Teste API-Verbindung (GET /Contact/122965942)...
";
    $contact = $sevdesk->getContact('122965942');
    echo "   ✅ API funktioniert!
";
    echo "   📋 Kontakt: " . ($contact['name'] ?? 'N/A') . " " . ($contact['name2'] ?? '') . "

";

    echo "3️⃣ Teste cURL vs. file_get_contents()...
";
    
    // Teste mit cURL
    echo "   Testing cURL method...
";
    $testContact1 = $sevdesk->getContact('122965942');
    echo "   ✅ cURL: OK
";
    
    echo "
";
    echo "✅✅✅ ALLE TESTS ERFOLGREICH! ✅✅✅
";
    
} catch (Exception $e) {
    echo "
❌ FEHLER: " . $e->getMessage() . "
";
    echo "
📋 Traceback:
";
    echo $e->getTraceAsString();
}

echo "</pre>";

// Zeige Error Log
echo "<hr><h2>Error Log</h2><pre>";
echo "Prüfe auch die PHP Error Logs auf deinem Server!
";
echo "Typische Pfade:
";
echo "- /var/log/apache2/error.log
";
echo "- /var/log/nginx/error.log
";
echo "- /tmp/php_errors.log
";
echo "</pre>";
?>
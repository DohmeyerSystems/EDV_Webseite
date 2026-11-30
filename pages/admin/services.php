<?php
requireAuth();
requireRole('admin');

$pageTitle = 'Service-Verwaltung - Dohmeyer Systems';
$pageDescription = 'Verwaltung aller angebotenen Services und Dienstleistungen';

require_once __DIR__ . '/../../includes/service-catalog.php';
$db = getDB();

// Spalten aus scripts/run-services-migration.php vorhanden?
try {
    $db->fetch("SELECT is_active, price_model, sort_order FROM services LIMIT 1");
    $hasCatalogColumns = true;
} catch (Exception $e) {
    $hasCatalogColumns = false;
}

/** Features: im Formular eine pro Zeile, in der Datenbank als JSON-Liste (so liest sie die Services-Seite) */
$featuresToJson = fn(string $text): string => json_encode(
    array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $text)), 'strlen')), JSON_UNESCAPED_UNICODE);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $priceModel = in_array($_POST['price_model'] ?? '', SERVICE_PRICE_MODELS, true) ? $_POST['price_model'] : 'project';
    $fields = [
        'name'        => trim((string) ($_POST['name'] ?? '')),
        'category'    => (string) ($_POST['category'] ?? ''),
        'description' => trim((string) ($_POST['description'] ?? '')),
        'base_price'  => max(0, (float) str_replace(',', '.', (string) ($_POST['price'] ?? 0))),
        'features'    => $featuresToJson((string) ($_POST['features'] ?? '')),
    ];
    if ($hasCatalogColumns) {
        $fields['price_model'] = $priceModel;
        $fields['sort_order']  = (int) ($_POST['sort_order'] ?? 100);
        $fields['is_active']   = !empty($_POST['is_active']) ? 1 : 0;
    }
    switch ($_POST['action']) {
        case 'create':
            $db->execute("INSERT INTO services (" . implode(', ', array_keys($fields)) . ", created_at, updated_at)
                          VALUES (" . implode(', ', array_fill(0, count($fields), '?')) . ", NOW(), NOW())", array_values($fields));
            $success = 'Service erstellt.';
            break;

        case 'update':
            $db->execute("UPDATE services SET " . implode(', ', array_map(fn($k) => "$k = ?", array_keys($fields))) . ", updated_at = NOW()
                          WHERE id = ?", [...array_values($fields), (int) $_POST['service_id']]);
            $success = 'Service gespeichert.';
            break;

        case 'toggle':
            if ($hasCatalogColumns) {
                $db->execute("UPDATE services SET is_active = 1 - is_active, updated_at = NOW() WHERE id = ?", [(int) $_POST['service_id']]);
                $success = 'Sichtbarkeit geändert.';
            }
            break;

        case 'delete':
            // Nur ohne Bestellungen und Abos: sonst verlören diese ihren Service; dafür gibt es Ausblenden
            $id   = (int) $_POST['service_id'];
            $used = (int) $db->fetch("SELECT COUNT(*) AS n FROM orders WHERE service_id = ?", [$id])['n'];
            try {
                $used += (int) $db->fetch("SELECT COUNT(*) AS n FROM service_subscriptions WHERE service_id = ?", [$id])['n'];
            } catch (Exception $e) {
                // Tabelle noch nicht angelegt
            }
            if ($used > 0) {
                $error = "Der Service hat $used Bestellung(en) oder Abo(s) und wird deshalb nicht gelöscht. Bitte ausblenden.";
            } else {
                $db->execute("DELETE FROM services WHERE id = ?", [$id]);
                $success = 'Service gelöscht.';
            }
            break;
    }
}

ob_start();
?>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <!-- Breadcrumb Navigation -->
    <nav class="mb-6">
        <ol class="flex items-center space-x-2 text-sm text-gray-600">
            <li><a href="/admin" class="hover:text-blue-600">Admin Dashboard</a></li>
            <li><span class="text-gray-400">/</span></li>
            <li class="text-gray-900">Service-Verwaltung</li>
        </ol>
    </nav>

    <div class="mb-8 flex justify-between items-center">
        <div>
            <h1 class="text-3xl font-bold text-gray-900">Service-Verwaltung</h1>
            <p class="text-gray-600">Verwaltung aller angebotenen Services und Dienstleistungen</p>
        </div>
        <button onclick="openCreateModal()" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition-colors">
            Neuer Service
        </button>
    </div>
    
    <?php if (isset($success)): ?>
        <div class="mb-6 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded">
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>
    <?php if (isset($error)): ?>
        <div class="mb-6 bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if (!$hasCatalogColumns): ?>
        <div class="mb-6 bg-amber-50 border border-amber-300 text-amber-800 px-4 py-3 rounded">
            Preismodell, Reihenfolge und Ausblenden brauchen die Migration: <code>php scripts/run-services-migration.php</code>,
            danach den Katalog mit <code>php scripts/services-katalog.php --dry-run</code> prüfen und ohne <code>--dry-run</code> einspielen.
        </div>
    <?php endif; ?>
    
    <!-- Service Statistics -->
    <div class="grid grid-cols-1 md:grid-cols-5 gap-6 mb-8">
        <?php
        $totalServices = $db->fetch("SELECT COUNT(*) as count FROM services")['count'];
        $activeServices = $hasCatalogColumns ? $db->fetch("SELECT COUNT(*) as count FROM services WHERE is_active = 1")['count'] : $totalServices;
        $webServices = $db->fetch("SELECT COUNT(*) as count FROM services WHERE category = 'Web Development'")['count'];
        $minecraftServices = $db->fetch("SELECT COUNT(*) as count FROM services WHERE category = 'Minecraft Plugin'")['count'];
        $technicalServices = $db->fetch("SELECT COUNT(*) as count FROM services WHERE category = 'Consulting & Support'")['count'];
        ?>
        
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="p-2 bg-blue-100 rounded-lg">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Gesamt Services</h3>
                    <p class="text-2xl font-semibold text-gray-900"><?= $totalServices ?></p>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="p-2 bg-green-100 rounded-lg">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Aktive Services</h3>
                    <p class="text-2xl font-semibold text-gray-900"><?= $activeServices ?></p>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="p-2 bg-purple-100 rounded-lg">
                    <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9v-9m0-9v9"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Web Development</h3>
                    <p class="text-2xl font-semibold text-gray-900"><?= $webServices ?></p>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="p-2 bg-yellow-100 rounded-lg">
                    <svg class="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Minecraft Plugins</h3>
                    <p class="text-2xl font-semibold text-gray-900"><?= $minecraftServices ?></p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="p-2 bg-green-100 rounded-lg">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Beratung &amp; Audits</h3>
                    <p class="text-2xl font-semibold text-gray-900"><?= $technicalServices ?></p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Services List -->
    <div class="bg-white shadow rounded-lg">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-lg font-semibold text-gray-900">Alle Services</h2>
        </div>
        
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Service</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Kategorie</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Preis</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Erstellt</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Aktionen</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php
                    $services = $hasCatalogColumns
                        ? $db->fetchAll("SELECT * FROM services ORDER BY is_active DESC, sort_order, name")
                        : $db->fetchAll("SELECT * FROM services ORDER BY created_at DESC");
                    
                    if (empty($services)): ?>
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-gray-500">
                                <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
                                </svg>
                                <p class="mt-2">Noch keine Services erstellt</p>
                                <button onclick="openCreateModal()" class="mt-2 text-blue-600 hover:text-blue-900">
                                    Ersten Service erstellen
                                </button>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($services as $service):
                            $active = !$hasCatalogColumns || !empty($service['is_active']);
                            $price  = servicePriceParts($service);
                            // Für das Formular: Features als Zeilen statt JSON (ältere Einträge haben schon Zeilen)
                            $featureList = json_decode((string) $service['features'], true);
                            $service['features_text'] = is_array($featureList) ? implode("\n", $featureList) : (string) $service['features'];
                        ?>
                            <tr class="hover:bg-gray-50<?= $active ? '' : ' opacity-60' ?>">
                                <td class="px-6 py-4">
                                    <div class="text-sm font-medium text-gray-900"><?= htmlspecialchars($service['name']) ?></div>
                                    <div class="text-sm text-gray-500"><?= htmlspecialchars(substr($service['description'], 0, 100)) ?>...</div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php
                                    $categoryColors = [
                                        'Web Development' => 'bg-purple-100 text-purple-800',
                                        'Minecraft Plugin' => 'bg-yellow-100 text-yellow-800',
                                        'Consulting & Support' => 'bg-blue-100 text-blue-800',
                                        'Technical Service' => 'bg-green-100 text-green-800',
                                    ];
                                    $categoryColor = $categoryColors[$service['category']] ?? 'bg-gray-100 text-gray-800';
                                    ?>
                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= $categoryColor ?>">
                                        <?= htmlspecialchars(serviceCategoryLabel($service['category'])) ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                    <?= htmlspecialchars($price['prefix']) ?> <?= $price['amount'] ?> <?= htmlspecialchars($price['suffix']) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?= $active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' ?>">
                                        <?= $active ? 'Aktiv' : 'Ausgeblendet' ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <?= date('d.m.Y', strtotime($service['created_at'])) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <button onclick="editService(<?= htmlspecialchars(json_encode($service)) ?>)" 
                                            class="text-blue-600 hover:text-blue-900 mr-3">
                                        Bearbeiten
                                    </button>
                                    <?php if ($hasCatalogColumns): ?>
                                        <form method="POST" class="inline">
                                            <input type="hidden" name="action" value="toggle">
                                            <input type="hidden" name="service_id" value="<?= (int) $service['id'] ?>">
                                            <button type="submit" class="text-gray-600 hover:text-gray-900 mr-3"><?= $active ? 'Ausblenden' : 'Einblenden' ?></button>
                                        </form>
                                    <?php endif; ?>
                                    <button onclick="deleteService(<?= (int) $service['id'] ?>, <?= htmlspecialchars(json_encode($service['name']), ENT_QUOTES) ?>)"
                                            class="text-red-600 hover:text-red-900">
                                        Löschen
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
// Service-Abos (Monats-Pakete): wer hat was gebucht, Stand und nächste Abbuchung
try {
    $serviceAbos = $db->fetchAll("SELECT s.*, u.email, u.first_name, u.last_name FROM service_subscriptions s
                                  LEFT JOIN users u ON u.id = s.user_id WHERE s.status <> 'pending'
                                  ORDER BY s.status = 'cancelled', s.created_at DESC LIMIT 200");
} catch (Exception $e) {
    $serviceAbos = null;
}
?>
<?php if ($serviceAbos !== null): ?>
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-10">
    <div class="bg-white shadow rounded-lg">
        <div class="px-6 py-4 border-b border-gray-200 flex justify-between items-center">
            <h2 class="text-lg font-semibold text-gray-900">Service-Abos (<?= count($serviceAbos) ?>)</h2>
            <span class="text-xs text-gray-500">Kündigung und Zahlungsmethode verwaltet der Kunde im Stripe-Kundenportal</span>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500 uppercase">
                    <tr><th class="px-6 py-3">Kunde</th><th class="px-6 py-3">Paket</th><th class="px-6 py-3">Preis</th><th class="px-6 py-3">Stand</th>
                        <th class="px-6 py-3">Nächste Abbuchung</th><th class="px-6 py-3">Hinweis des Kunden</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php if (!$serviceAbos): ?>
                        <tr><td colspan="6" class="px-6 py-6 text-center text-gray-500">Noch keine Service-Abos</td></tr>
                    <?php endif; ?>
                    <?php foreach ($serviceAbos as $abo):
                        $state = $abo['status'] === 'cancelled' ? 'Beendet' : (!empty($abo['cancel_at_period_end']) ? 'Gekündigt zum Periodenende'
                               : ($abo['status'] === 'past_due' ? 'Zahlung offen' : 'Aktiv'));
                    ?>
                        <tr>
                            <td class="px-6 py-3"><?= htmlspecialchars(trim($abo['first_name'] . ' ' . $abo['last_name'])) ?><br><span class="text-gray-500"><?= htmlspecialchars((string) $abo['email']) ?></span></td>
                            <td class="px-6 py-3"><?= htmlspecialchars($abo['service_name']) ?></td>
                            <td class="px-6 py-3 whitespace-nowrap"><?= number_format((float) $abo['monthly_price'], 2, ',', '.') ?> € / Monat</td>
                            <td class="px-6 py-3"><?= $state ?></td>
                            <td class="px-6 py-3 whitespace-nowrap"><?= $abo['status'] === 'cancelled' || !empty($abo['cancel_at_period_end']) ? '–' : ($abo['next_billing_date'] ? date('d.m.Y', strtotime($abo['next_billing_date'])) : '–') ?></td>
                            <td class="px-6 py-3 max-w-xs"><?= nl2br(htmlspecialchars((string) $abo['customer_note'])) ?: '–' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Create/Edit Service Modal -->
<div id="serviceModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden items-center justify-center z-50">
    <div class="bg-white rounded-lg shadow-xl max-w-2xl w-full mx-4 max-h-screen overflow-y-auto">
        <form method="POST" id="serviceForm">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900" id="modalTitle">Neuer Service</h3>
            </div>
            
            <div class="p-6 space-y-6">
                <input type="hidden" name="action" id="formAction" value="create">
                <input type="hidden" name="service_id" id="serviceId">
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Service Name</label>
                    <input type="text" name="name" id="serviceName" required 
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Kategorie</label>
                    <select name="category" id="serviceCategory" required
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                        <option value="">Kategorie wählen</option>
                        <?php foreach (SERVICE_CATEGORIES + ['Technical Service' => 'Technik-Service (alt)'] as $key => $label): ?>
                            <option value="<?= htmlspecialchars($key) ?>"><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Beschreibung</label>
                    <textarea name="description" id="serviceDescription" rows="4" required
                              class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500"></textarea>
                </div>
                
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Preis (EUR)</label>
                        <input type="number" name="price" id="servicePrice" step="0.01" min="0" required
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    <?php if ($hasCatalogColumns): ?>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Preismodell</label>
                        <select name="price_model" id="servicePriceModel" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                            <option value="project">ab-Preis (Anfrage → Angebot)</option>
                            <option value="fixed">Festpreis-Paket (Anfrage)</option>
                            <option value="hourly">je Stunde (Anfrage)</option>
                            <option value="monthly">Monats-Abo (direkt buchbar, Stripe)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Reihenfolge</label>
                        <input type="number" name="sort_order" id="serviceSortOrder" value="100" step="1"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                    <div class="flex items-end">
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="is_active" id="serviceActive" value="1" checked> Im Katalog anzeigen
                        </label>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Features (eine pro Zeile)</label>
                    <textarea name="features" id="serviceFeatures" rows="6"
                              placeholder="Feature 1&#10;Feature 2&#10;Feature 3"
                              class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500"></textarea>
                </div>
            </div>
            
            <div class="px-6 py-4 border-t border-gray-200 flex justify-end space-x-3">
                <button type="button" onclick="closeModal()" 
                        class="px-4 py-2 text-gray-700 bg-gray-200 rounded-lg hover:bg-gray-300">
                    Abbrechen
                </button>
                <button type="submit" 
                        class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                    Speichern
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openCreateModal() {
    document.getElementById('modalTitle').textContent = 'Neuer Service';
    document.getElementById('formAction').value = 'create';
    document.getElementById('serviceForm').reset();
    document.getElementById('serviceModal').classList.remove('hidden');
    document.getElementById('serviceModal').classList.add('flex');
}

function editService(service) {
    document.getElementById('modalTitle').textContent = 'Service bearbeiten';
    document.getElementById('formAction').value = 'update';
    document.getElementById('serviceId').value = service.id;
    document.getElementById('serviceName').value = service.name;
    document.getElementById('serviceCategory').value = service.category;
    document.getElementById('serviceDescription').value = service.description;
    document.getElementById('servicePrice').value = service.base_price;
    document.getElementById('serviceFeatures').value = service.features_text;
    const model = document.getElementById('servicePriceModel');
    if (model) {
        model.value = service.price_model || 'project';
        document.getElementById('serviceSortOrder').value = service.sort_order ?? 100;
        document.getElementById('serviceActive').checked = String(service.is_active) !== '0';
    }
    
    document.getElementById('serviceModal').classList.remove('hidden');
    document.getElementById('serviceModal').classList.add('flex');
}

function deleteService(id, name) {
    if (confirm(`Service "${name}" wirklich löschen? Mit Bestellungen geht das nicht; dann bitte ausblenden.`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="service_id" value="${id}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function closeModal() {
    document.getElementById('serviceModal').classList.add('hidden');
    document.getElementById('serviceModal').classList.remove('flex');
}

// Close modal when clicking outside
document.getElementById('serviceModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeModal();
    }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>
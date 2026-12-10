<?php
requireAuth();
requireRole('admin');

$db  = getDB();
$pdo = $db->getConnection();

require_once __DIR__ . '/../../includes/LicenseService.php';
$svc      = new LicenseService($pdo);
$products = $svc->getProducts();

require_once __DIR__ . '/../../includes/LicenseCrypto.php';
$publicKey = LicenseCrypto::getPublicKeyPem();

$pageTitle = 'Lizenz-Produkte – Admin';
?>
<?php ob_start(); // Inhalt für admin-layout.php unten; fehlte, ohne lief ob_get_clean() ins Leere und die Seite lag hinter der Seitenleiste ?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 min-h-screen">

<?php if (file_exists(__DIR__ . '/../components/admin-nav.php')) require_once __DIR__ . '/../components/admin-nav.php'; ?>

<div class="max-w-5xl mx-auto px-4 py-8">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">📦 Lizenz-Produkte</h1>
            <p class="text-gray-500 text-sm mt-1">Produkte verwalten und öffentlichen RSA-Schlüssel einsehen</p>
        </div>
        <div class="flex gap-3">
            <a href="/admin/licenses" class="border border-gray-300 bg-white text-gray-700 px-4 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">← Zurück zu Lizenzen</a>
            <button onclick="document.getElementById('createModal').classList.remove('hidden')"
                    class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-blue-700">
                + Produkt erstellen
            </button>
        </div>
    </div>

    <!-- Public Key Info -->
    <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 mb-6">
        <h3 class="font-semibold text-blue-900 mb-2">🔐 Öffentlicher RSA-Schlüssel (Server)</h3>
        <p class="text-blue-700 text-sm mb-3">Diesen Schlüssel in PHP-Clients und Minecraft-Plugins hinterlegen, um Offline-Tokens zu verifizieren.</p>
        <textarea readonly rows="6" class="w-full bg-white border border-blue-300 rounded-lg px-3 py-2 text-xs font-mono text-gray-700 resize-none"><?= htmlspecialchars($publicKey) ?></textarea>
        <button onclick="navigator.clipboard.writeText(document.querySelector('textarea').value);this.textContent='✅ Kopiert!';setTimeout(()=>this.textContent='Kopieren',2000)"
                class="mt-2 text-xs bg-blue-600 text-white px-3 py-1.5 rounded-lg hover:bg-blue-700">Kopieren</button>
    </div>

    <!-- Products table -->
    <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Name</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Slug</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Typ</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Service-ID</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Preis</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Aktiv</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Aktionen</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php if (empty($products)): ?>
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">Noch keine Produkte – erstelle dein erstes oben rechts.</td></tr>
                    <?php else: foreach ($products as $p): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-medium"><?= htmlspecialchars($p['name']) ?></td>
                        <td class="px-4 py-3"><code class="bg-gray-100 px-2 py-0.5 rounded text-xs"><?= htmlspecialchars($p['slug']) ?></code></td>
                        <td class="px-4 py-3"><?= ['web'=>'🌐 Web','minecraft_plugin'=>'🎮 Minecraft','software'=>'💻 Software'][$p['type']] ?? $p['type'] ?></td>
                        <td class="px-4 py-3 text-gray-500"><?= $p['service_id'] ?? '—' ?></td>
                        <td class="px-4 py-3 text-xs text-gray-600">
                            <?php if ($p['price_lifetime']) echo '♾️ €' . number_format($p['price_lifetime'],2,',','.'); ?>
                            <?php if ($p['price_monthly'])  echo ' | 🔄 €' . number_format($p['price_monthly'],2,',','.')  . '/Mo'; ?>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-xs <?= $p['active'] ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' ?>">
                                <?= $p['active'] ? 'Ja' : 'Nein' ?>
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <button onclick='openEditProduct(<?= htmlspecialchars(json_encode($p)) ?>)'
                                    class="text-xs px-2 py-1 rounded border border-blue-300 text-blue-600 hover:bg-blue-50">Bearbeiten</button>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Create Product Modal -->
<div id="createModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-lg">
        <div class="flex items-center justify-between p-6 border-b">
            <h2 class="text-lg font-bold">Neues Produkt erstellen</h2>
            <button onclick="document.getElementById('createModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
        </div>
        <form id="createProductForm" class="p-6 space-y-4">
            <div class="grid grid-cols-2 gap-4">
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Name *</label>
                    <input name="name" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Mein Plugin">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Slug * <span class="text-gray-400">(eindeutig)</span></label>
                    <input name="slug" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="mein-plugin">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Typ *</label>
                    <select name="type" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="web">🌐 Web</option>
                        <option value="minecraft_plugin">🎮 Minecraft Plugin</option>
                        <option value="software">💻 Software</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Service-ID (Auto-Lizenz)</label>
                    <input name="service_id" type="number" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="optional">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Preis lebenslang (€)</label>
                    <input name="price_lifetime" type="number" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Preis/Monat (€)</label>
                    <input name="price_monthly" type="number" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Preis/Jahr (€)</label>
                    <input name="price_yearly" type="number" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Beschreibung</label>
                    <textarea name="description" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
                </div>
            </div>
            <div id="createProductError" class="hidden text-red-600 text-sm"></div>
            <div class="flex gap-3 pt-2">
                <button type="submit" class="bg-blue-600 text-white px-5 py-2 rounded-lg text-sm font-medium hover:bg-blue-700 flex-1">Erstellen</button>
                <button type="button" onclick="document.getElementById('createModal').classList.add('hidden')"
                        class="border border-gray-300 text-gray-700 px-5 py-2 rounded-lg text-sm font-medium">Abbrechen</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Product Modal -->
<div id="editProductModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-lg">
        <div class="flex items-center justify-between p-6 border-b">
            <h2 class="text-lg font-bold">Produkt bearbeiten</h2>
            <button onclick="document.getElementById('editProductModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
        </div>
        <form id="editProductForm" class="p-6 space-y-4">
            <input type="hidden" name="id" id="epId">
            <div class="grid grid-cols-2 gap-4">
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Name</label>
                    <input name="name" id="epName" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Slug</label>
                    <input name="slug" id="epSlug" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Typ</label>
                    <select name="type" id="epType" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="web">🌐 Web</option>
                        <option value="minecraft_plugin">🎮 Minecraft Plugin</option>
                        <option value="software">💻 Software</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Service-ID</label>
                    <input name="service_id" id="epServiceId" type="number" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Preis lebenslang (€)</label>
                    <input name="price_lifetime" id="epPriceL" type="number" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Preis/Monat (€)</label>
                    <input name="price_monthly" id="epPriceM" type="number" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Preis/Jahr (€)</label>
                    <input name="price_yearly" id="epPriceY" type="number" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Aktiv</label>
                    <select name="active" id="epActive" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                        <option value="1">Ja</option>
                        <option value="0">Nein</option>
                    </select>
                </div>
                <div class="col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Beschreibung</label>
                    <textarea name="description" id="epDesc" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
                </div>
            </div>
            <div class="flex gap-3 pt-2">
                <button type="submit" class="bg-blue-600 text-white px-5 py-2 rounded-lg text-sm font-medium hover:bg-blue-700 flex-1">Speichern</button>
                <button type="button" onclick="document.getElementById('editProductModal').classList.add('hidden')"
                        class="border border-gray-300 text-gray-700 px-5 py-2 rounded-lg text-sm font-medium">Abbrechen</button>
            </div>
        </form>
    </div>
</div>

<script>
function openEditProduct(p) {
    document.getElementById('epId').value        = p.id;
    document.getElementById('epName').value      = p.name;
    document.getElementById('epSlug').value      = p.slug;
    document.getElementById('epType').value      = p.type;
    document.getElementById('epServiceId').value = p.service_id ?? '';
    document.getElementById('epPriceL').value    = p.price_lifetime ?? '';
    document.getElementById('epPriceM').value    = p.price_monthly  ?? '';
    document.getElementById('epPriceY').value    = p.price_yearly   ?? '';
    document.getElementById('epDesc').value      = p.description    ?? '';
    document.getElementById('epActive').value    = p.active;
    document.getElementById('editProductModal').classList.remove('hidden');
}

document.getElementById('createProductForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const data = Object.fromEntries(new FormData(this).entries());
    const r    = await fetch('/api/admin/license-products', {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)});
    const json = await r.json();
    if (json.success) location.reload();
    else { const el = document.getElementById('createProductError'); el.textContent = json.error ?? 'Fehler'; el.classList.remove('hidden'); }
});

document.getElementById('editProductForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const fd = new FormData(this);
    const id = fd.get('id');
    const data = Object.fromEntries(fd.entries());
    delete data.id;
    const r = await fetch('/api/admin/license-products/' + id, {method:'PUT',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)});
    const json = await r.json();
    if (json.success) location.reload();
});
</script>
	
<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>
</body>
</html>
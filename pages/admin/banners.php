<?php
requireAuth();
requireRole('admin');

$db  = getDB();
$pdo = $db->getConnection();

$svc     = new BannerService($pdo);
$banners = $svc->getAll();

$pageTitle = 'Ankündigungs-Banner – Admin';

$typeLabels = [
    'info'    => ['label' => 'Info',    'bg' => 'bg-blue-100',   'text' => 'text-blue-700',   'icon' => '💬'],
    'warning' => ['label' => 'Warnung', 'bg' => 'bg-yellow-100', 'text' => 'text-yellow-700', 'icon' => '⚠️'],
    'alert'   => ['label' => 'Alert',   'bg' => 'bg-red-100',    'text' => 'text-red-700',    'icon' => '🚨'],
    'success' => ['label' => 'Erfolg',  'bg' => 'bg-green-100',  'text' => 'text-green-700',  'icon' => '✅'],
];
$showOnLabels = [
    'all'       => 'Überall',
    'public'    => 'Öffentlich',
    'dashboard' => 'Kundendashboard',
    'admin'     => 'Admin',
];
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

<div class="max-w-5xl mx-auto px-4 py-8">

    <!-- Header -->
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">📢 Ankündigungs-Banner</h1>
            <p class="text-gray-500 text-sm mt-1">Erstelle und verwalte seitenweite Benachrichtigungen für Kunden</p>
        </div>
        <button onclick="document.getElementById('createModal').classList.remove('hidden')"
                class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-blue-700">
            + Neuer Banner
        </button>
    </div>

    <!-- Live preview of how banners look -->
    <div class="mb-6 bg-white rounded-xl border border-gray-200 p-4">
        <p class="text-xs font-medium text-gray-500 uppercase tracking-wide mb-3">Vorschau der Banner-Typen</p>
        <div class="space-y-2 rounded-lg overflow-hidden border border-gray-100">
            <div class="bg-blue-50 text-blue-800 border-b border-blue-200 px-4 py-2.5 flex items-center gap-2 text-sm">
                <span>💬</span><span>Info-Banner – allgemeine Informationen für Kunden</span>
            </div>
            <div class="bg-yellow-50 text-yellow-800 border-b border-yellow-200 px-4 py-2.5 flex items-center gap-2 text-sm">
                <span>⚠️</span><span>Warnungs-Banner – wichtige Hinweise, geplante Wartungsarbeiten</span>
            </div>
            <div class="bg-red-50 text-red-800 border-b border-red-200 px-4 py-2.5 flex items-center gap-2 text-sm">
                <span>🚨</span><span>Alert-Banner – kritische Störungen oder dringende Meldungen</span>
            </div>
            <div class="bg-green-50 text-green-800 px-4 py-2.5 flex items-center gap-2 text-sm">
                <span>✅</span><span>Erfolgs-Banner – positive Mitteilungen, abgeschlossene Updates</span>
            </div>
        </div>
    </div>

    <!-- Banner list -->
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="px-4 py-3 text-left font-medium text-gray-600">Typ</th>
                    <th class="px-4 py-3 text-left font-medium text-gray-600">Nachricht</th>
                    <th class="px-4 py-3 text-left font-medium text-gray-600">Sichtbar für</th>
                    <th class="px-4 py-3 text-left font-medium text-gray-600">Ablauf</th>
                    <th class="px-4 py-3 text-left font-medium text-gray-600">Status</th>
                    <th class="px-4 py-3 text-left font-medium text-gray-600">Aktionen</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php if (empty($banners)): ?>
                <tr>
                    <td colspan="6" class="px-4 py-10 text-center text-gray-400">
                        Noch keine Banner erstellt. Klicke auf „+ Neuer Banner" um zu beginnen.
                    </td>
                </tr>
                <?php else: foreach ($banners as $b):
                    $t = $typeLabels[$b['type']] ?? $typeLabels['info'];
                ?>
                <tr class="hover:bg-gray-50 <?= !$b['is_active'] ? 'opacity-50' : '' ?>">
                    <td class="px-4 py-3">
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium <?= $t['bg'] ?> <?= $t['text'] ?>">
                            <?= $t['icon'] ?> <?= $t['label'] ?>
                        </span>
                    </td>
                    <td class="px-4 py-3 max-w-xs">
                        <p class="truncate text-gray-800" title="<?= htmlspecialchars($b['message']) ?>">
                            <?= htmlspecialchars($b['message']) ?>
                        </p>
                        <?php if (!$b['dismissible']): ?>
                            <span class="text-xs text-gray-400">Nicht schließbar</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 text-gray-600">
                        <?= $showOnLabels[$b['show_on']] ?? $b['show_on'] ?>
                    </td>
                    <td class="px-4 py-3 text-xs text-gray-500">
                        <?php if ($b['expires_at']): ?>
                            <?php if (strtotime($b['expires_at']) < time()): ?>
                                <span class="text-red-500">Abgelaufen <?= date('d.m.Y', strtotime($b['expires_at'])) ?></span>
                            <?php else: ?>
                                <?= date('d.m.Y H:i', strtotime($b['expires_at'])) ?>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="text-green-600">Kein Ablauf</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3">
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium <?= $b['is_active'] ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' ?>">
                            <?= $b['is_active'] ? 'Aktiv' : 'Inaktiv' ?>
                        </span>
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex gap-2">
                            <button onclick='openEditModal(<?= json_encode($b) ?>)'
                                    class="text-xs px-2 py-1 rounded border border-blue-300 text-blue-600 hover:bg-blue-50">
                                Bearbeiten
                            </button>
                            <button onclick="toggleBanner(<?= $b['id'] ?>, this)"
                                    class="text-xs px-2 py-1 rounded border <?= $b['is_active'] ? 'border-orange-300 text-orange-600 hover:bg-orange-50' : 'border-green-300 text-green-600 hover:bg-green-50' ?>">
                                <?= $b['is_active'] ? 'Deaktivieren' : 'Aktivieren' ?>
                            </button>
                            <button onclick="deleteBanner(<?= $b['id'] ?>)"
                                    class="text-xs px-2 py-1 rounded border border-red-300 text-red-600 hover:bg-red-50">
                                Löschen
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Create Modal -->
<div id="createModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-lg">
        <div class="flex items-center justify-between p-6 border-b">
            <h2 class="text-lg font-bold">Neuer Banner</h2>
            <button onclick="document.getElementById('createModal').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
        </div>
        <form id="createForm" class="p-6 space-y-4">
            <?= bannerFormFields() ?>
            <div id="createError" class="hidden text-red-600 text-sm"></div>
            <div class="flex gap-3 pt-2">
                <button type="submit" class="bg-blue-600 text-white px-5 py-2 rounded-lg text-sm font-medium hover:bg-blue-700 flex-1">Erstellen</button>
                <button type="button" onclick="document.getElementById('createModal').classList.add('hidden')"
                        class="border border-gray-300 text-gray-700 px-5 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">Abbrechen</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Modal -->
<div id="editModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-lg">
        <div class="flex items-center justify-between p-6 border-b">
            <h2 class="text-lg font-bold">Banner bearbeiten</h2>
            <button onclick="document.getElementById('editModal').classList.add('hidden')"
                    class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
        </div>
        <form id="editForm" class="p-6 space-y-4">
            <input type="hidden" name="id" id="editId">
            <?= bannerFormFields('edit') ?>
            <div id="editError" class="hidden text-red-600 text-sm"></div>
            <div class="flex gap-3 pt-2">
                <button type="submit" class="bg-blue-600 text-white px-5 py-2 rounded-lg text-sm font-medium hover:bg-blue-700 flex-1">Speichern</button>
                <button type="button" onclick="document.getElementById('editModal').classList.add('hidden')"
                        class="border border-gray-300 text-gray-700 px-5 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">Abbrechen</button>
            </div>
        </form>
    </div>
</div>

<?php
function bannerFormFields(string $prefix = 'create'): string {
    $p = $prefix;
    return <<<HTML
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Typ *</label>
        <select name="type" id="{$p}Type" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            <option value="info">💬 Info</option>
            <option value="warning">⚠️ Warnung</option>
            <option value="alert">🚨 Alert</option>
            <option value="success">✅ Erfolg</option>
        </select>
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Nachricht *</label>
        <textarea name="message" id="{$p}Message" rows="3" required
                  placeholder="Geplante Wartungsarbeiten am 25.03. von 02:00–04:00 Uhr."
                  class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Sichtbar für</label>
        <select name="show_on" id="{$p}ShowOn" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            <option value="all">Überall (öffentlich + Dashboard + Admin)</option>
            <option value="public">Nur öffentliche Seiten</option>
            <option value="dashboard">Nur Kundendashboard</option>
            <option value="admin">Nur Admin-Bereich</option>
        </select>
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Ablaufdatum (optional)</label>
        <input name="expires_at" id="{$p}ExpiresAt" type="datetime-local"
               class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        <p class="text-xs text-gray-400 mt-1">Leer lassen = kein automatisches Ablaufen</p>
    </div>
    <div class="flex items-center gap-6">
        <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
            <input type="checkbox" name="dismissible" id="{$p}Dismissible" value="1" checked
                   class="rounded border-gray-300 text-blue-600">
            Schließbar (×-Button)
        </label>
        <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
            <input type="checkbox" name="is_active" id="{$p}IsActive" value="1" checked
                   class="rounded border-gray-300 text-blue-600">
            Sofort aktiv
        </label>
    </div>
HTML;
}
?>

<script>
function openEditModal(b) {
    document.getElementById('editId').value           = b.id;
    document.getElementById('editType').value         = b.type;
    document.getElementById('editMessage').value      = b.message;
    document.getElementById('editShowOn').value       = b.show_on;
    document.getElementById('editDismissible').checked = b.dismissible == 1;
    document.getElementById('editIsActive').checked   = b.is_active == 1;
    document.getElementById('editExpiresAt').value    = b.expires_at
        ? b.expires_at.substring(0, 16) : '';
    document.getElementById('editError').classList.add('hidden');
    document.getElementById('editModal').classList.remove('hidden');
}

function formToJson(form) {
    const fd   = new FormData(form);
    const data = Object.fromEntries(fd.entries());
    // Convert checkboxes: present means checked (value "1"), absent means unchecked (0)
    ['dismissible','is_active'].forEach(k => { data[k] = fd.has(k) ? 1 : 0; });
    if (!data.expires_at) delete data.expires_at;
    return data;
}

// Create form
document.getElementById('createForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const btn  = this.querySelector('button[type="submit"]');
    btn.disabled = true; btn.textContent = 'Erstelle…';
    const err  = document.getElementById('createError');
    err.classList.add('hidden');

    try {
        const r    = await fetch('/api/admin/banners', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(formToJson(this)),
        });
        const json = await r.json();
        if (json.success) {
            location.reload();
        } else {
            err.textContent = json.error ?? 'Fehler beim Erstellen';
            err.classList.remove('hidden');
            btn.disabled = false; btn.textContent = 'Erstellen';
        }
    } catch(ex) {
        err.textContent = 'Netzwerkfehler: ' + ex.message;
        err.classList.remove('hidden');
        btn.disabled = false; btn.textContent = 'Erstellen';
    }
});

// Edit form
document.getElementById('editForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const id   = document.getElementById('editId').value;
    const btn  = this.querySelector('button[type="submit"]');
    btn.disabled = true; btn.textContent = 'Speichere…';
    const err  = document.getElementById('editError');
    err.classList.add('hidden');

    try {
        const data = formToJson(this);
        delete data.id;
        const r    = await fetch('/api/admin/banners/' + id, {
            method: 'PUT',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(data),
        });
        const json = await r.json();
        if (json.success) {
            location.reload();
        } else {
            err.textContent = json.error ?? 'Fehler beim Speichern';
            err.classList.remove('hidden');
            btn.disabled = false; btn.textContent = 'Speichern';
        }
    } catch(ex) {
        err.textContent = 'Netzwerkfehler: ' + ex.message;
        err.classList.remove('hidden');
        btn.disabled = false; btn.textContent = 'Speichern';
    }
});

async function toggleBanner(id, btn) {
    btn.disabled = true;
    const r    = await fetch('/api/admin/banners/' + id + '/toggle', { method: 'POST' });
    const json = await r.json();
    if (json.success) location.reload();
    else { alert('Fehler beim Umschalten'); btn.disabled = false; }
}

async function deleteBanner(id) {
    if (!confirm('Banner wirklich löschen?')) return;
    const r    = await fetch('/api/admin/banners/' + id, { method: 'DELETE' });
    const json = await r.json();
    if (json.success) location.reload();
    else alert('Fehler beim Löschen');
}
</script>
	
<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>
</body>
</html>
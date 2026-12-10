<?php
/**
 * Versionen der Lizenzprodukte: hochladen, zurückziehen, wieder veröffentlichen.
 * Kunden laden die neueste veröffentlichte Version im Kundenbereich herunter, die Software bekommt sie über
 * POST /api/licenses/update-check. Beides nur mit gültiger Lizenz (includes/license-subscriptions.php).
 */
requireAuth();
requireRole('admin');
require_once __DIR__ . '/../../includes/license-subscriptions.php';

$db = getDB();
licenseService();   // legt license_products an, falls nötig
$message = '';
$error   = '';

try {
    $products = $db->fetchAll("SELECT * FROM license_products WHERE type = 'software' ORDER BY name");
    $releases = $db->fetchAll("SELECT r.*, p.name AS product_name FROM license_releases r JOIN license_products p ON p.id = r.product_id ORDER BY r.created_at DESC");
    $tableMissing = false;
} catch (Throwable $e) {
    $products = [];
    $releases = [];
    $tableMissing = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$tableMissing) {
    $action = $_POST['action'] ?? '';
    if ($action === 'upload') {
        $product = $db->fetch("SELECT * FROM license_products WHERE id = ?", [(int) ($_POST['product_id'] ?? 0)]);
        $result  = $product ? licenseStoreRelease($product, (string) ($_POST['version'] ?? ''), (string) ($_POST['changelog'] ?? ''), $_FILES['file'] ?? [])
                            : ['success' => false, 'error' => 'Produkt nicht gefunden'];
        if ($result['success']) {
            header('Location: /admin/licenses/releases?saved=1');
            exit;
        }
        $error = $result['error'];
    } elseif ($action === 'toggle') {
        $db->execute("UPDATE license_releases SET published = 1 - published WHERE id = ?", [(int) ($_POST['id'] ?? 0)]);
        header('Location: /admin/licenses/releases');
        exit;
    }
}
if (isset($_GET['saved'])) {
    $message = 'Version gespeichert und veröffentlicht.';
}
$maxUpload = ini_get('upload_max_filesize');

$pageTitle = 'Versionen – Admin';
ob_start();
?>
<div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <h1 class="text-2xl font-bold text-gray-900 mb-1">Versionen</h1>
    <p class="text-sm text-gray-500 mb-6">Downloads für Software-Lizenzen. Ausgeliefert wird nur mit gültiger Lizenz; die neueste veröffentlichte Version gilt als aktuell.</p>

    <?php if ($tableMissing): ?>
        <div class="bg-amber-50 border border-amber-200 text-amber-800 rounded-lg p-4">
            Die Tabelle <code>license_releases</code> fehlt. Bitte <code>php scripts/run-license-subscription-migration.php</code> ausführen.
        </div>
    <?php else: ?>
        <?php if ($message): ?><div class="bg-green-50 border border-green-200 text-green-800 rounded-lg p-3 mb-4 text-sm"><?= htmlspecialchars($message) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="bg-red-50 border border-red-200 text-red-800 rounded-lg p-3 mb-4 text-sm" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <form method="POST" enctype="multipart/form-data" class="bg-white rounded-lg shadow p-5 mb-8 grid gap-4 md:grid-cols-2">
            <input type="hidden" name="action" value="upload">
            <label class="text-sm">Produkt
                <select name="product_id" required class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2">
                    <?php foreach ($products as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= (int) ($_POST['product_id'] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>><?= htmlspecialchars($p['name']) ?> (<?= htmlspecialchars($p['slug']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="text-sm">Version
                <input name="version" required placeholder="1.0.0" value="<?= htmlspecialchars($_POST['version'] ?? '') ?>" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2 font-mono">
            </label>
            <label class="text-sm md:col-span-2">Änderungen <span class="text-gray-400">(sehen Kunden und die Update-Prüfung)</span>
                <textarea name="changelog" rows="4" class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2"><?= htmlspecialchars($_POST['changelog'] ?? '') ?></textarea>
            </label>
            <label class="text-sm md:col-span-2">Datei (.zip oder .tar.gz, höchstens <?= htmlspecialchars($maxUpload) ?>)
                <input type="file" name="file" required accept=".zip,.gz,.tgz" class="mt-1 block w-full text-sm">
            </label>
            <div class="md:col-span-2"><button class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-blue-700">Hochladen und veröffentlichen</button></div>
        </form>

        <div class="bg-white rounded-lg shadow overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b"><tr>
                    <th class="px-4 py-3 text-left">Produkt</th><th class="px-4 py-3 text-left">Version</th><th class="px-4 py-3 text-left">Datei</th>
                    <th class="px-4 py-3 text-left">Hochgeladen</th><th class="px-4 py-3 text-left">Status</th><th class="px-4 py-3"></th>
                </tr></thead>
                <tbody class="divide-y">
                    <?php if (!$releases): ?>
                        <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">Noch keine Versionen.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($releases as $r): ?>
                        <tr>
                            <td class="px-4 py-3"><?= htmlspecialchars($r['product_name']) ?></td>
                            <td class="px-4 py-3 font-mono"><?= htmlspecialchars($r['version']) ?></td>
                            <td class="px-4 py-3 text-xs"><?= htmlspecialchars($r['file_name']) ?> · <?= licenseFormatSize((int) $r['file_size']) ?><br>
                                <code class="text-gray-400" title="SHA-256"><?= htmlspecialchars(substr($r['sha256'], 0, 16)) ?>…</code></td>
                            <td class="px-4 py-3"><?= date('d.m.Y H:i', strtotime($r['created_at'])) ?></td>
                            <td class="px-4 py-3"><?= $r['published'] ? '<span class="text-green-700">veröffentlicht</span>' : '<span class="text-gray-500">zurückgezogen</span>' ?></td>
                            <td class="px-4 py-3 text-right">
                                <form method="POST"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                    <button class="text-blue-700 hover:underline"><?= $r['published'] ? 'Zurückziehen' : 'Veröffentlichen' ?></button></form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';

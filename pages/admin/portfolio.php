<?php
$pageTitle = 'Portfolio-Verwaltung - Admin';
$pageDescription = 'Verwalte Showcase-Projekte für Portfolio';

require_once __DIR__ . '/../../includes/project-showcases.php';
// Spalten für Fallstudien-Inhalte bei Bedarf anlegen
ensureProjectShowcaseColumns(getDB()->getConnection());

$showcaseKeys = [
    'stats'    => ['value', 'label'],
    'services' => ['icon', 'title', 'text'],
    'gallery'  => ['src', 'alt'],
];

// Projekt hinzufügen/bearbeiten
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $db = getDB();

    if ($_POST['action'] === 'create' || $_POST['action'] === 'update') {
        $title = trim($_POST['title']);
        $slug = !empty($_POST['slug']) ? trim($_POST['slug']) : strtolower(str_replace([' ', 'ä', 'ö', 'ü', 'ß'], ['-', 'ae', 'oe', 'ue', 'ss'], $title));
        $description = trim($_POST['description']);
        $category = trim($_POST['category']);
        $status = $_POST['status'];
        $client = !empty($_POST['client']) ? trim($_POST['client']) : null;
        $year = intval($_POST['year']);
        $duration = !empty($_POST['duration']) ? trim($_POST['duration']) : null;
        $technologies = !empty($_POST['technologies']) ? trim($_POST['technologies']) : null;
        $featured_image = !empty($_POST['featured_image']) ? trim($_POST['featured_image']) : null;
        $project_url = !empty($_POST['project_url']) ? trim($_POST['project_url']) : null;
        $github_url = !empty($_POST['github_url']) ? trim($_POST['github_url']) : null;
        $demo_url = !empty($_POST['demo_url']) ? trim($_POST['demo_url']) : null;
        $is_featured = isset($_POST['is_featured']) ? 1 : 0;
        $is_public = isset($_POST['is_public']) ? 1 : 0;
        $sort_order = intval($_POST['sort_order'] ?? 0);
        $tagline    = trim($_POST['tagline'] ?? '') ?: null;
        $role_label = trim($_POST['role_label'] ?? '') ?: null;
        $stats      = showcaseLinesToJson($_POST['stats'] ?? '', $showcaseKeys['stats']);
        $services   = showcaseLinesToJson($_POST['services'] ?? '', $showcaseKeys['services']);
        $gallery    = showcaseLinesToJson($_POST['gallery'] ?? '', $showcaseKeys['gallery']);
        $content    = trim($_POST['content'] ?? '') ?: null;

        if ($_POST['action'] === 'create') {
            $stmt = $db->prepare("
                INSERT INTO projects (title, slug, description, category, status, client, year, duration,
                                    technologies, featured_image, project_url, github_url, demo_url,
                                    is_featured, is_public, sort_order,
                                    tagline, role_label, stats, services, gallery, content)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$title, $slug, $description, $category, $status, $client, $year, $duration,
                          $technologies, $featured_image, $project_url, $github_url, $demo_url,
                          $is_featured, $is_public, $sort_order,
                          $tagline, $role_label, $stats, $services, $gallery, $content]);
            $message = "Projekt erfolgreich erstellt!";
            $messageType = "success";
        } else {
            $id = intval($_POST['id']);
            $stmt = $db->prepare("
                UPDATE projects
                SET title = ?, slug = ?, description = ?, category = ?, status = ?, client = ?,
                    year = ?, duration = ?, technologies = ?, featured_image = ?, project_url = ?,
                    github_url = ?, demo_url = ?, is_featured = ?, is_public = ?, sort_order = ?,
                    tagline = ?, role_label = ?, stats = ?, services = ?, gallery = ?, content = ?
                WHERE id = ?
            ");
            $stmt->execute([$title, $slug, $description, $category, $status, $client, $year, $duration,
                          $technologies, $featured_image, $project_url, $github_url, $demo_url,
                          $is_featured, $is_public, $sort_order,
                          $tagline, $role_label, $stats, $services, $gallery, $content, $id]);
            $message = "Projekt erfolgreich aktualisiert!";
            $messageType = "success";
        }
    } elseif ($_POST['action'] === 'delete') {
        $id = intval($_POST['id']);
        $stmt = $db->prepare("DELETE FROM projects WHERE id = ?");
        $stmt->execute([$id]);
        $message = "Projekt erfolgreich gelöscht!";
        $messageType = "success";
    }
}

// Projekte laden
$db = getDB();
$projects = $db->fetchAll("SELECT * FROM projects ORDER BY sort_order ASC, created_at DESC");

// Bearbeitungs-Daten laden
$editProject = null;
if (isset($_GET['edit'])) {
    $editId = intval($_GET['edit']);
    $editProject = $db->fetch("SELECT * FROM projects WHERE id = ?", [$editId]);
}

ob_start();
?>

<div class="min-h-screen bg-gray-100">

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-900">Portfolio-Verwaltung</h1>
            <p class="text-gray-600 mt-2">Verwalte deine Showcase-Projekte für die öffentliche Portfolio-Seite</p>
        </div>

        <?php if (isset($message)): ?>
            <div class="mb-6 p-4 rounded-lg <?php echo $messageType === 'success' ? 'bg-green-50 text-green-800 border border-green-200' : 'bg-red-50 text-red-800 border border-red-200'; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- Formular -->
        <div class="bg-white rounded-lg shadow-md p-6 mb-8">
            <h2 class="text-xl font-bold text-gray-900 mb-6">
                <?php echo $editProject ? 'Projekt bearbeiten' : 'Neues Projekt hinzufügen'; ?>
            </h2>

            <form method="POST" class="space-y-6">
                <input type="hidden" name="action" value="<?php echo $editProject ? 'update' : 'create'; ?>">
                <?php if ($editProject): ?>
                    <input type="hidden" name="id" value="<?php echo $editProject['id']; ?>">
                <?php endif; ?>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Titel -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Projekt-Titel *</label>
                        <input type="text" name="title" required
                               value="<?php echo htmlspecialchars($editProject['title'] ?? ''); ?>"
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500">
                    </div>

                    <!-- Slug -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">URL-Slug (leer = auto)</label>
                        <input type="text" name="slug"
                               value="<?php echo htmlspecialchars($editProject['slug'] ?? ''); ?>"
                               placeholder="z.B. mein-tolles-projekt"
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                        <p class="text-xs text-gray-500 mt-1">URL: /projekt/ihr-slug</p>
                    </div>

                    <!-- Kategorie -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Kategorie *</label>
                        <?php
                            $catSuggestions = array_unique(array_merge(
                                ['Webentwicklung', 'Minecraft Plugin', 'API Development', 'Consulting', 'Custom Development', 'Hosting & Infrastruktur', 'E-Commerce & FiveM'],
                                array_column($db->fetchAll("SELECT DISTINCT category FROM projects WHERE category IS NOT NULL"), 'category')
                            ));
                        ?>
                        <input type="text" name="category" required list="category-suggestions"
                               value="<?php echo htmlspecialchars($editProject['category'] ?? ''); ?>"
                               placeholder="z.B. Hosting & Infrastruktur"
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                        <datalist id="category-suggestions">
                            <?php foreach ($catSuggestions as $c): ?><option value="<?php echo htmlspecialchars($c); ?>"><?php endforeach; ?>
                        </datalist>
                    </div>

                    <!-- Status -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Status *</label>
                        <select name="status" required class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                            <option value="in_progress" <?php echo ($editProject['status'] ?? '') === 'in_progress' ? 'selected' : ''; ?>>In Entwicklung</option>
                            <option value="completed" <?php echo ($editProject['status'] ?? 'completed') === 'completed' ? 'selected' : ''; ?>>Abgeschlossen</option>
                            <option value="live" <?php echo ($editProject['status'] ?? '') === 'live' ? 'selected' : ''; ?>>Live</option>
                            <option value="archived" <?php echo ($editProject['status'] ?? '') === 'archived' ? 'selected' : ''; ?>>Archiviert</option>
                        </select>
                    </div>

                    <!-- Client -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Kunde/Client</label>
                        <input type="text" name="client"
                               value="<?php echo htmlspecialchars($editProject['client'] ?? ''); ?>"
                               placeholder="z.B. Firma XY GmbH"
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                    </div>

                    <!-- Jahr -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Jahr *</label>
                        <input type="number" name="year" required min="2020" max="2030"
                               value="<?php echo $editProject['year'] ?? date('Y'); ?>"
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                    </div>

                    <!-- Dauer -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Projektdauer</label>
                        <input type="text" name="duration"
                               value="<?php echo htmlspecialchars($editProject['duration'] ?? ''); ?>"
                               placeholder="z.B. 3 Monate, 2 Wochen"
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                    </div>

                    <!-- Sort Order -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Sortierung</label>
                        <input type="number" name="sort_order"
                               value="<?php echo $editProject['sort_order'] ?? 0; ?>"
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                        <p class="text-xs text-gray-500 mt-1">Kleinere Zahlen = höhere Priorität</p>
                    </div>
                </div>

                <!-- Beschreibung -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Beschreibung *</label>
                    <textarea name="description" required rows="4"
                              placeholder="Detaillierte Projektbeschreibung..."
                              class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500"><?php echo htmlspecialchars($editProject['description'] ?? ''); ?></textarea>
                </div>

                <!-- Technologien -->
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Technologien</label>
                    <input type="text" name="technologies"
                           value="<?php echo htmlspecialchars($editProject['technologies'] ?? ''); ?>"
                           placeholder="z.B. PHP, MySQL, React, Tailwind CSS"
                           class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                    <p class="text-xs text-gray-500 mt-1">Komma-getrennt</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Bild URL -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Bild-URL</label>
                        <input type="text" name="featured_image"
                               value="<?php echo htmlspecialchars($editProject['featured_image'] ?? ''); ?>"
                               placeholder="/assets/img/projects/... oder https://..."
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                    </div>

                    <!-- Projekt URL -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Projekt-URL</label>
                        <input type="url" name="project_url"
                               value="<?php echo htmlspecialchars($editProject['project_url'] ?? ''); ?>"
                               placeholder="https://..."
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                    </div>

                    <!-- GitHub URL -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">GitHub-URL</label>
                        <input type="url" name="github_url"
                               value="<?php echo htmlspecialchars($editProject['github_url'] ?? ''); ?>"
                               placeholder="https://github.com/..."
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                    </div>

                    <!-- Demo URL -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Demo-URL</label>
                        <input type="url" name="demo_url"
                               value="<?php echo htmlspecialchars($editProject['demo_url'] ?? ''); ?>"
                               placeholder="https://..."
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                    </div>
                </div>

                <!-- Fallstudie (Detailseite) -->
                <fieldset class="border border-gray-200 rounded-xl p-5 space-y-5">
                    <legend class="px-2 text-sm font-semibold text-gray-900">Fallstudie (Projekt-Detailseite)</legend>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label for="tagline" class="block text-sm font-medium text-gray-700 mb-2">Kernaussage</label>
                            <input type="text" id="tagline" name="tagline" maxlength="255"
                                   value="<?php echo htmlspecialchars($editProject['tagline'] ?? ''); ?>"
                                   placeholder="z.B. Hosting, das mitwächst – von der Infrastruktur bis zum Kundenkonto."
                                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                        </div>
                        <div>
                            <label for="role_label" class="block text-sm font-medium text-gray-700 mb-2">Unsere Rolle</label>
                            <input type="text" id="role_label" name="role_label" maxlength="255"
                                   value="<?php echo htmlspecialchars($editProject['role_label'] ?? ''); ?>"
                                   placeholder="z.B. Eigenes Projekt · komplette Umsetzung"
                                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500">
                        </div>
                    </div>
                    <div>
                        <label for="content" class="block text-sm font-medium text-gray-700 mb-2">Ausführlicher Projekttext</label>
                        <textarea id="content" name="content" rows="8" placeholder="## Ausgangslage&#10;Text …&#10;&#10;## Umsetzung&#10;- Punkt eins&#10;- Punkt zwei"
                                  class="w-full px-4 py-2 border border-gray-300 rounded-lg font-mono text-sm focus:ring-2 focus:ring-primary-500"><?php echo htmlspecialchars($editProject['content'] ?? ''); ?></textarea>
                        <p class="text-xs text-gray-500 mt-1">Erscheint auf der Detailseite unter „Über das Projekt“. Erlaubt: <code>## Überschrift</code>, <code>**fett**</code>, <code>*kursiv*</code>, Listen mit <code>-</code>. Die Beschreibung oben bleibt der kurze Teaser (ca. 2–3 Sätze).</p>
                    </div>
                    <div>
                        <label for="stats" class="block text-sm font-medium text-gray-700 mb-2">Kennzahlen</label>
                        <textarea id="stats" name="stats" rows="4" placeholder="99,9 % | Uptime-SLA"
                                  class="w-full px-4 py-2 border border-gray-300 rounded-lg font-mono text-sm focus:ring-2 focus:ring-primary-500"><?php echo htmlspecialchars(showcaseJsonToLines($editProject['stats'] ?? null, $showcaseKeys['stats'])); ?></textarea>
                        <p class="text-xs text-gray-500 mt-1">Je Zeile: <code>Wert | Beschriftung</code> – am besten 4 Zeilen</p>
                    </div>
                    <div>
                        <label for="services" class="block text-sm font-medium text-gray-700 mb-2">Leistungen</label>
                        <textarea id="services" name="services" rows="4" placeholder="fa-server | Infrastruktur | KVM-Knoten auf Proxmox mit NVMe-Speicher …"
                                  class="w-full px-4 py-2 border border-gray-300 rounded-lg font-mono text-sm focus:ring-2 focus:ring-primary-500"><?php echo htmlspecialchars(showcaseJsonToLines($editProject['services'] ?? null, $showcaseKeys['services'])); ?></textarea>
                        <p class="text-xs text-gray-500 mt-1">Je Zeile: <code>Font-Awesome-Icon | Titel | Text</code> (Icons z.B. fa-server, fa-store, fa-code)</p>
                    </div>
                    <div>
                        <label for="gallery" class="block text-sm font-medium text-gray-700 mb-2">Galerie (Screenshots)</label>
                        <textarea id="gallery" name="gallery" rows="3" placeholder="/assets/img/projects/beispiel-start.webp | Startseite"
                                  class="w-full px-4 py-2 border border-gray-300 rounded-lg font-mono text-sm focus:ring-2 focus:ring-primary-500"><?php echo htmlspecialchars(showcaseJsonToLines($editProject['gallery'] ?? null, $showcaseKeys['gallery'])); ?></textarea>
                        <p class="text-xs text-gray-500 mt-1">Je Zeile: <code>Bild-URL | Beschreibung</code></p>
                    </div>
                </fieldset>

                <!-- Checkboxes -->
                <div class="flex items-center space-x-6">
                    <label class="flex items-center">
                        <input type="checkbox" name="is_featured" value="1"
                               <?php echo ($editProject['is_featured'] ?? 0) ? 'checked' : ''; ?>
                               class="w-4 h-4 text-primary-600 border-gray-300 rounded focus:ring-primary-500">
                        <span class="ml-2 text-sm text-gray-700">⭐ Featured (Homepage-Slider)</span>
                    </label>

                    <label class="flex items-center">
                        <input type="checkbox" name="is_public" value="1"
                               <?php echo ($editProject['is_public'] ?? 1) ? 'checked' : ''; ?>
                               class="w-4 h-4 text-primary-600 border-gray-300 rounded focus:ring-primary-500">
                        <span class="ml-2 text-sm text-gray-700">🌐 Öffentlich sichtbar</span>
                    </label>
                </div>

                <!-- Buttons -->
                <div class="flex items-center space-x-4 pt-4 border-t border-gray-200">
                    <button type="submit" class="px-6 py-3 bg-primary-600 text-white font-semibold rounded-lg hover:bg-primary-700 transition shadow-md hover:shadow-lg">
                        <?php echo $editProject ? '💾 Aktualisieren' : '➕ Projekt erstellen'; ?>
                    </button>
                    <?php if ($editProject): ?>
                        <a href="/admin/portfolio" class="px-6 py-3 bg-gray-200 text-gray-700 font-semibold rounded-lg hover:bg-gray-300 transition">
                            ✖ Abbrechen
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Projektliste -->
        <div class="bg-white rounded-lg shadow-md overflow-hidden">
            <div class="px-6 py-4 bg-gradient-to-r from-primary-600 to-primary-700 border-b border-primary-800">
                <h2 class="text-xl font-bold text-white">Alle Portfolio-Projekte (<?php echo count($projects); ?>)</h2>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Projekt</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Kategorie</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Jahr</th>
                            <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Featured</th>
                            <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Sichtbar</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($projects as $project): ?>
                            <tr class="hover:bg-gray-50 transition">
                                <td class="px-6 py-4">
                                    <div class="flex items-center">
                                        <?php if ($project['featured_image']): ?>
                                            <img src="<?php echo htmlspecialchars($project['featured_image']); ?>"
                                                 class="w-16 h-16 rounded-lg object-cover mr-4 shadow-sm"
                                                 onerror="this.src='data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'64\' height=\'64\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'%23ccc\' stroke-width=\'2\'%3E%3Crect x=\'3\' y=\'3\' width=\'18\' height=\'18\' rx=\'2\'/%3E%3Ccircle cx=\'8.5\' cy=\'8.5\' r=\'1.5\'/%3E%3Cpath d=\'m21 15-5-5L5 21\'/%3E%3C/svg%3E'">
                                        <?php else: ?>
                                            <div class="w-16 h-16 rounded-lg bg-gradient-to-br from-gray-200 to-gray-300 mr-4 flex items-center justify-center">
                                                <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                                </svg>
                                            </div>
                                        <?php endif; ?>
                                        <div>
                                            <div class="text-sm font-medium text-gray-900">
                                                <?php echo htmlspecialchars($project['title']); ?>
                                            </div>
                                            <div class="text-xs text-gray-500 flex items-center mt-1">
                                                <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path>
                                                </svg>
                                                /projekt/<?php echo htmlspecialchars($project['slug']); ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                        <?php echo htmlspecialchars($project['category']); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold
                                        <?php
                                        echo match($project['status']) {
                                            'live' => 'bg-green-100 text-green-800',
                                            'completed' => 'bg-blue-100 text-blue-800',
                                            'in_progress' => 'bg-yellow-100 text-yellow-800',
                                            'archived' => 'bg-gray-100 text-gray-800',
                                            default => 'bg-gray-100 text-gray-800'
                                        };
                                        ?>">
                                        <?php
                                        echo match($project['status']) {
                                            'live' => '🟢 Live',
                                            'completed' => '✓ Fertig',
                                            'in_progress' => '⏳ In Arbeit',
                                            'archived' => '📦 Archiviert',
                                            default => $project['status']
                                        };
                                        ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-sm font-medium text-gray-900">
                                    <?php echo $project['year']; ?>
                                </td>
                                <td class="px-6 py-4 text-center text-lg">
                                    <?php if ($project['is_featured']): ?>
                                        <span class="text-yellow-500" title="Featured auf Homepage">⭐</span>
                                    <?php else: ?>
                                        <span class="text-gray-300">☆</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 text-center text-lg">
                                    <?php if ($project['is_public']): ?>
                                        <span class="text-green-600" title="Öffentlich sichtbar">✓</span>
                                    <?php else: ?>
                                        <span class="text-red-600" title="Nicht öffentlich">✗</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 text-right text-sm font-medium space-x-3">
                                    <a href="/projekt/<?php echo $project['slug']; ?>" target="_blank"
                                       class="text-blue-600 hover:text-blue-900 transition">👁 Ansehen</a>
                                    <a href="?edit=<?php echo $project['id']; ?>"
                                       class="text-primary-600 hover:text-primary-900 transition">✏️ Bearbeiten</a>
                                    <form method="POST" class="inline" onsubmit="return confirm('Projekt \'<?php echo htmlspecialchars(addslashes($project['title'])); ?>\' wirklich löschen?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?php echo $project['id']; ?>">
                                        <button type="submit" class="text-red-600 hover:text-red-900 transition">🗑 Löschen</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                        <?php if (empty($projects)): ?>
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center">
                                    <div class="text-gray-400 mb-3">
                                        <svg class="mx-auto h-12 w-12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                        </svg>
                                    </div>
                                    <p class="text-gray-500 text-lg font-medium">Noch keine Projekte vorhanden</p>
                                    <p class="text-gray-400 text-sm mt-1">Erstelle dein erstes Portfolio-Projekt mit dem Formular oben!</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>
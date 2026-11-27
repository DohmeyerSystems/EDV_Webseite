<?php
requireAuth();
requireRole('admin');

$pageTitle = 'Jobs-Verwaltung - Dohmeyer Systems';
$pageDescription = 'Verwaltung aller Stellenanzeigen';

$db = getDB();

// Employment type labels
$employmentLabels = [
    'full_time' => 'Vollzeit',
    'part_time' => 'Teilzeit',
    'freelance' => 'Freelance',
    'internship' => 'Praktikum',
    'mini_job' => 'Minijob'
];

$salaryTypeLabels = [
    'hourly' => 'Pro Stunde',
    'monthly' => 'Pro Monat',
    'yearly' => 'Pro Jahr',
    'project' => 'Pro Projekt'
];

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        try {
            switch ($_POST['action']) {
                case 'create':
                    $title = trim($_POST['title']);
                    $slug = createSlug($title);

                    // Ensure unique slug
                    $existingSlug = $db->fetch("SELECT id FROM jobs WHERE slug = ?", [$slug]);
                    if ($existingSlug) {
                        $slug .= '-' . time();
                    }

                    $stmt = $db->prepare("
                        INSERT INTO jobs (title, slug, department, location, employment_type, description, requirements, benefits, salary_min, salary_max, salary_type, application_email, application_url, is_active, is_featured, published_at, expires_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $title,
                        $slug,
                        $_POST['department'] ?: null,
                        $_POST['location'] ?: 'Remote',
                        $_POST['employment_type'],
                        $_POST['description'],
                        $_POST['requirements'] ?: null,
                        $_POST['benefits'] ?: null,
                        $_POST['salary_min'] ?: null,
                        $_POST['salary_max'] ?: null,
                        $_POST['salary_type'],
                        $_POST['application_email'] ?: null,
                        $_POST['application_url'] ?: null,
                        isset($_POST['is_active']) ? 1 : 0,
                        isset($_POST['is_featured']) ? 1 : 0,
                        $_POST['published_at'] ?: date('Y-m-d H:i:s'),
                        $_POST['expires_at'] ?: null
                    ]);
                    $success = "Stellenanzeige erfolgreich erstellt!";
                    break;

                case 'update':
                    $title = trim($_POST['title']);
                    $slug = createSlug($title);

                    // Ensure unique slug (except for current job)
                    $existingSlug = $db->fetch("SELECT id FROM jobs WHERE slug = ? AND id != ?", [$slug, $_POST['job_id']]);
                    if ($existingSlug) {
                        $slug .= '-' . time();
                    }

                    $stmt = $db->prepare("
                        UPDATE jobs SET
                            title = ?, slug = ?, department = ?, location = ?, employment_type = ?,
                            description = ?, requirements = ?, benefits = ?,
                            salary_min = ?, salary_max = ?, salary_type = ?,
                            application_email = ?, application_url = ?,
                            is_active = ?, is_featured = ?,
                            published_at = ?, expires_at = ?,
                            updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        $title,
                        $slug,
                        $_POST['department'] ?: null,
                        $_POST['location'] ?: 'Remote',
                        $_POST['employment_type'],
                        $_POST['description'],
                        $_POST['requirements'] ?: null,
                        $_POST['benefits'] ?: null,
                        $_POST['salary_min'] ?: null,
                        $_POST['salary_max'] ?: null,
                        $_POST['salary_type'],
                        $_POST['application_email'] ?: null,
                        $_POST['application_url'] ?: null,
                        isset($_POST['is_active']) ? 1 : 0,
                        isset($_POST['is_featured']) ? 1 : 0,
                        $_POST['published_at'] ?: null,
                        $_POST['expires_at'] ?: null,
                        $_POST['job_id']
                    ]);
                    $success = "Stellenanzeige erfolgreich aktualisiert!";
                    break;

                case 'delete':
                    $stmt = $db->prepare("DELETE FROM jobs WHERE id = ?");
                    $stmt->execute([$_POST['job_id']]);
                    $success = "Stellenanzeige erfolgreich gelöscht!";
                    break;

                case 'toggle_active':
                    $stmt = $db->prepare("UPDATE jobs SET is_active = NOT is_active, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$_POST['job_id']]);
                    $success = "Status erfolgreich geändert!";
                    break;

                case 'toggle_featured':
                    $stmt = $db->prepare("UPDATE jobs SET is_featured = NOT is_featured, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$_POST['job_id']]);
                    $success = "Featured-Status erfolgreich geändert!";
                    break;
            }
        } catch (Exception $e) {
            $error = "Fehler: " . $e->getMessage();
        }
    }
}

// Helper function to create slug
function createSlug($text) {
    $text = mb_strtolower($text, 'UTF-8');
    $text = preg_replace('/[äÄ]/', 'ae', $text);
    $text = preg_replace('/[öÖ]/', 'oe', $text);
    $text = preg_replace('/[üÜ]/', 'ue', $text);
    $text = preg_replace('/ß/', 'ss', $text);
    $text = preg_replace('/[^a-z0-9\-]/', '-', $text);
    $text = preg_replace('/-+/', '-', $text);
    $text = trim($text, '-');
    return $text;
}

// Get all jobs
$jobs = $db->fetchAll("SELECT * FROM jobs ORDER BY created_at DESC");

// Get stats
$totalJobs = count($jobs);
$activeJobs = count(array_filter($jobs, fn($j) => $j['is_active']));
$featuredJobs = count(array_filter($jobs, fn($j) => $j['is_featured']));
$totalViews = array_sum(array_column($jobs, 'views_count'));

ob_start();
?>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <!-- Breadcrumb Navigation -->
    <nav class="mb-6">
        <ol class="flex items-center space-x-2 text-sm text-gray-600">
            <li><a href="/admin" class="hover:text-blue-600">Admin Dashboard</a></li>
            <li><span class="text-gray-400">/</span></li>
            <li class="text-gray-900">Jobs-Verwaltung</li>
        </ol>
    </nav>

    <div class="mb-8 flex justify-between items-center">
        <div>
            <h1 class="text-3xl font-bold text-gray-900">Jobs-Verwaltung</h1>
            <p class="text-gray-600">Erstellen und verwalten Sie Ihre Stellenanzeigen</p>
        </div>
        <button onclick="openCreateModal()" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition-colors flex items-center gap-2">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
            </svg>
            Neue Stelle
        </button>
    </div>

    <?php if (isset($success)): ?>
        <div class="mb-6 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded">
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <?php if (isset($error)): ?>
        <div class="mb-6 bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <!-- Statistics -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="p-2 bg-blue-100 rounded-lg">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Gesamt Jobs</h3>
                    <p class="text-2xl font-semibold text-gray-900"><?= $totalJobs ?></p>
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
                    <h3 class="text-sm font-medium text-gray-500">Aktive Jobs</h3>
                    <p class="text-2xl font-semibold text-gray-900"><?= $activeJobs ?></p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="p-2 bg-yellow-100 rounded-lg">
                    <svg class="w-6 h-6 text-yellow-600" fill="currentColor" viewBox="0 0 20 20">
                        <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Featured</h3>
                    <p class="text-2xl font-semibold text-gray-900"><?= $featuredJobs ?></p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow p-6">
            <div class="flex items-center">
                <div class="p-2 bg-purple-100 rounded-lg">
                    <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                    </svg>
                </div>
                <div class="ml-4">
                    <h3 class="text-sm font-medium text-gray-500">Aufrufe gesamt</h3>
                    <p class="text-2xl font-semibold text-gray-900"><?= number_format($totalViews) ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- Jobs Table -->
    <div class="bg-white shadow rounded-lg">
        <div class="px-6 py-4 border-b border-gray-200">
            <h2 class="text-lg font-semibold text-gray-900">Alle Stellenanzeigen</h2>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Stelle</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Abteilung</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Typ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Aufrufe</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Erstellt</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Aktionen</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    <?php if (empty($jobs)): ?>
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center text-gray-500">
                                <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                </svg>
                                <p class="mt-2">Noch keine Stellenanzeigen erstellt</p>
                                <button onclick="openCreateModal()" class="mt-2 text-blue-600 hover:text-blue-900">
                                    Erste Stelle erstellen
                                </button>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($jobs as $job): ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-6 py-4">
                                    <div class="flex items-center">
                                        <?php if ($job['is_featured']): ?>
                                            <svg class="w-5 h-5 text-yellow-500 mr-2" fill="currentColor" viewBox="0 0 20 20">
                                                <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"></path>
                                            </svg>
                                        <?php endif; ?>
                                        <div>
                                            <div class="text-sm font-medium text-gray-900"><?= htmlspecialchars($job['title']) ?></div>
                                            <div class="text-sm text-gray-500"><?= htmlspecialchars($job['location']) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <?= htmlspecialchars($job['department'] ?? '-') ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-purple-100 text-purple-800">
                                        <?= $employmentLabels[$job['employment_type']] ?? $job['employment_type'] ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php if ($job['is_active']): ?>
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">
                                            Aktiv
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-800">
                                            Inaktiv
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <?= number_format($job['views_count']) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <?= date('d.m.Y', strtotime($job['created_at'])) ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-2">
                                    <a href="/jobs/<?= htmlspecialchars($job['slug']) ?>" target="_blank" class="text-gray-600 hover:text-gray-900" title="Ansehen">
                                        <svg class="w-5 h-5 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path>
                                        </svg>
                                    </a>
                                    <button onclick="editJob(<?= htmlspecialchars(json_encode($job)) ?>)" class="text-blue-600 hover:text-blue-900" title="Bearbeiten">
                                        <svg class="w-5 h-5 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                        </svg>
                                    </button>
                                    <form method="POST" class="inline">
                                        <input type="hidden" name="action" value="toggle_active">
                                        <input type="hidden" name="job_id" value="<?= $job['id'] ?>">
                                        <button type="submit" class="<?= $job['is_active'] ? 'text-orange-600 hover:text-orange-900' : 'text-green-600 hover:text-green-900' ?>" title="<?= $job['is_active'] ? 'Deaktivieren' : 'Aktivieren' ?>">
                                            <?php if ($job['is_active']): ?>
                                                <svg class="w-5 h-5 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"></path>
                                                </svg>
                                            <?php else: ?>
                                                <svg class="w-5 h-5 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                </svg>
                                            <?php endif; ?>
                                        </button>
                                    </form>
                                    <button onclick="deleteJob(<?= $job['id'] ?>, '<?= htmlspecialchars(addslashes($job['title'])) ?>')" class="text-red-600 hover:text-red-900" title="Löschen">
                                        <svg class="w-5 h-5 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                        </svg>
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

<!-- Create/Edit Job Modal -->
<div id="jobModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden items-center justify-center z-50 overflow-y-auto">
    <div class="bg-white rounded-lg shadow-xl max-w-4xl w-full mx-4 my-8 max-h-[90vh] overflow-y-auto">
        <form method="POST" id="jobForm">
            <div class="px-6 py-4 border-b border-gray-200 sticky top-0 bg-white z-10">
                <div class="flex justify-between items-center">
                    <h3 class="text-lg font-semibold text-gray-900" id="modalTitle">Neue Stellenanzeige</h3>
                    <button type="button" onclick="closeModal()" class="text-gray-400 hover:text-gray-600">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>
            </div>

            <div class="p-6 space-y-6">
                <input type="hidden" name="action" id="formAction" value="create">
                <input type="hidden" name="job_id" id="jobId">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Title -->
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Stellentitel *</label>
                        <input type="text" name="title" id="jobTitle" required
                               placeholder="z.B. PHP Entwickler (m/w/d)"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <!-- Department -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Abteilung</label>
                        <input type="text" name="department" id="jobDepartment"
                               placeholder="z.B. Development, Marketing"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <!-- Location -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Standort</label>
                        <input type="text" name="location" id="jobLocation" value="Remote"
                               placeholder="z.B. Remote, Berlin, Hybrid"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <!-- Employment Type -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Beschäftigungsart *</label>
                        <select name="employment_type" id="jobEmploymentType" required
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                            <?php foreach ($employmentLabels as $value => $label): ?>
                                <option value="<?= $value ?>"><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Salary Type -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Gehaltstyp</label>
                        <select name="salary_type" id="jobSalaryType"
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                            <?php foreach ($salaryTypeLabels as $value => $label): ?>
                                <option value="<?= $value ?>"><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Salary Min -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Gehalt von (EUR)</label>
                        <input type="number" name="salary_min" id="jobSalaryMin" step="0.01" min="0"
                               placeholder="z.B. 3000"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <!-- Salary Max -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Gehalt bis (EUR)</label>
                        <input type="number" name="salary_max" id="jobSalaryMax" step="0.01" min="0"
                               placeholder="z.B. 5000"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <!-- Description -->
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Stellenbeschreibung *</label>
                        <textarea name="description" id="jobDescription" rows="5" required
                                  placeholder="Beschreiben Sie die Stelle und die Aufgaben..."
                                  class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500"></textarea>
                    </div>

                    <!-- Requirements -->
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Anforderungen</label>
                        <textarea name="requirements" id="jobRequirements" rows="4"
                                  placeholder="- Mindestens 3 Jahre Erfahrung&#10;- PHP, MySQL, JavaScript&#10;- Teamfähigkeit"
                                  class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500"></textarea>
                    </div>

                    <!-- Benefits -->
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Was wir bieten</label>
                        <textarea name="benefits" id="jobBenefits" rows="4"
                                  placeholder="- Flexible Arbeitszeiten&#10;- Remote-Arbeit möglich&#10;- Weiterbildungsmöglichkeiten"
                                  class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500"></textarea>
                    </div>

                    <!-- Application Email -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Bewerbungs-E-Mail</label>
                        <input type="email" name="application_email" id="jobApplicationEmail"
                               placeholder="bewerbung@example.com"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <!-- Application URL -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Bewerbungs-URL</label>
                        <input type="url" name="application_url" id="jobApplicationUrl"
                               placeholder="https://..."
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <!-- Published At -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Veröffentlichung</label>
                        <input type="datetime-local" name="published_at" id="jobPublishedAt"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <!-- Expires At -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Ablaufdatum</label>
                        <input type="datetime-local" name="expires_at" id="jobExpiresAt"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <!-- Checkboxes -->
                    <div class="md:col-span-2 flex gap-6">
                        <label class="flex items-center">
                            <input type="checkbox" name="is_active" id="jobIsActive" checked
                                   class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            <span class="ml-2 text-sm text-gray-700">Aktiv (sichtbar auf der Website)</span>
                        </label>

                        <label class="flex items-center">
                            <input type="checkbox" name="is_featured" id="jobIsFeatured"
                                   class="rounded border-gray-300 text-yellow-600 focus:ring-yellow-500">
                            <span class="ml-2 text-sm text-gray-700">Featured (hervorgehoben)</span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="px-6 py-4 border-t border-gray-200 flex justify-end space-x-3 sticky bottom-0 bg-white">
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
    document.getElementById('modalTitle').textContent = 'Neue Stellenanzeige';
    document.getElementById('formAction').value = 'create';
    document.getElementById('jobForm').reset();
    document.getElementById('jobIsActive').checked = true;
    document.getElementById('jobModal').classList.remove('hidden');
    document.getElementById('jobModal').classList.add('flex');
}

function editJob(job) {
    document.getElementById('modalTitle').textContent = 'Stellenanzeige bearbeiten';
    document.getElementById('formAction').value = 'update';
    document.getElementById('jobId').value = job.id;
    document.getElementById('jobTitle').value = job.title;
    document.getElementById('jobDepartment').value = job.department || '';
    document.getElementById('jobLocation').value = job.location || 'Remote';
    document.getElementById('jobEmploymentType').value = job.employment_type;
    document.getElementById('jobSalaryType').value = job.salary_type || 'monthly';
    document.getElementById('jobSalaryMin').value = job.salary_min || '';
    document.getElementById('jobSalaryMax').value = job.salary_max || '';
    document.getElementById('jobDescription').value = job.description;
    document.getElementById('jobRequirements').value = job.requirements || '';
    document.getElementById('jobBenefits').value = job.benefits || '';
    document.getElementById('jobApplicationEmail').value = job.application_email || '';
    document.getElementById('jobApplicationUrl').value = job.application_url || '';
    document.getElementById('jobIsActive').checked = job.is_active == 1;
    document.getElementById('jobIsFeatured').checked = job.is_featured == 1;

    // Format dates for datetime-local input
    if (job.published_at) {
        document.getElementById('jobPublishedAt').value = job.published_at.replace(' ', 'T').slice(0, 16);
    }
    if (job.expires_at) {
        document.getElementById('jobExpiresAt').value = job.expires_at.replace(' ', 'T').slice(0, 16);
    }

    document.getElementById('jobModal').classList.remove('hidden');
    document.getElementById('jobModal').classList.add('flex');
}

function deleteJob(id, title) {
    if (confirm(`Stellenanzeige "${title}" wirklich löschen?`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="job_id" value="${id}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function closeModal() {
    document.getElementById('jobModal').classList.add('hidden');
    document.getElementById('jobModal').classList.remove('flex');
}

// Close modal when clicking outside
document.getElementById('jobModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeModal();
    }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>
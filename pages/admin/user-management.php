<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';

if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

// Check admin role from database
$db = getDB();
$stmt = $db->prepare("SELECT role FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$userRole = $stmt->fetchColumn();

if ($userRole !== 'admin') {
    header('Location: /dashboard');
    exit;
}

$pageTitle = 'Benutzerverwaltung - Admin Panel';
$pageDescription = 'Verwaltung aller Benutzerkonten und deren Berechtigungen.';

$db = getDB();
$message = '';
$error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'update_role':
            $userId = (int)$_POST['user_id'];
            $newRole = $_POST['role'];
            
            if (in_array($newRole, ['user', 'admin', 'project_manager'])) {
                try {
                    $stmt = $db->prepare("UPDATE users SET role = ? WHERE id = ?");
                    $stmt->execute([$newRole, $userId]);
                    $message = 'Benutzerrolle erfolgreich aktualisiert.';
                    
                    // Log security event
                    require_once __DIR__ . '/../../includes/SecurityLogger.php';
                    $logger = new SecurityLogger($db->getPDO());
                    $logger->log($_SESSION['user_id'], 'user_role_changed', [
                        'target_user_id' => $userId,
                        'new_role' => $newRole,
                        'description' => 'Admin änderte Benutzerrolle'
                    ]);
                } catch (Exception $e) {
                    $error = 'Fehler beim Aktualisieren der Rolle: ' . $e->getMessage();
                }
            } else {
                $error = 'Ungültige Rolle.';
            }
            break;
            
        case 'toggle_status':
            // Status functionality not available - would require adding status column to database
            $error = 'Status-Funktion ist nicht verfügbar.';
            break;
            
        case 'reset_password':
            $userId = (int)$_POST['user_id'];
            $newPassword = bin2hex(random_bytes(8)); // Generate random 16-character password
            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
            
            try {
                $stmt = $db->prepare("UPDATE users SET hashed_password = ? WHERE id = ?");
                $stmt->execute([$hashedPassword, $userId]);
                
                // Get user email
                $stmt = $db->prepare("SELECT email, first_name FROM users WHERE id = ?");
                $stmt->execute([$userId]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($user) {
                    // Send new password via email
                    require_once __DIR__ . '/../../includes/EmailService.php';
                    $emailService = new EmailService($db->getPDO());
                    
                    // Create a simple password reset email
                    $subject = 'Ihr Passwort wurde zurückgesetzt - Dohmeyer Systems';
                    $body = "Hallo " . $user['first_name'] . ",\n\n";
                    $body .= "Ihr Passwort wurde vom Administrator zurückgesetzt.\n\n";
                    $body .= "Ihr neues Passwort ist: " . $newPassword . "\n\n";
                    $body .= "Bitte loggen Sie sich ein und ändern Sie Ihr Passwort umgehend.\n\n";
                    $body .= "Mit freundlichen Grüßen\nIhr Dohmeyer Systems Team";
                    
                    $emailService->sendEmail($user['email'], $subject, $body);
                    
                    $message = 'Passwort wurde zurückgesetzt und per E-Mail an den Benutzer gesendet.';
                    
                    // Log security event
                    require_once __DIR__ . '/../../includes/SecurityLogger.php';
                    $logger = new SecurityLogger($db->getPDO());
                    $logger->log($_SESSION['user_id'], 'password_reset_by_admin', [
                        'target_user_id' => $userId,
                        'description' => 'Admin setzte Benutzerpasswort zurück'
                    ]);
                }
            } catch (Exception $e) {
                $error = 'Fehler beim Zurücksetzen des Passworts: ' . $e->getMessage();
            }
            break;
    }
}

// Search and filter
$search = $_GET['search'] ?? '';
$roleFilter = $_GET['role'] ?? '';
$statusFilter = $_GET['status'] ?? '';

// Build query
$whereConditions = [];
$params = [];

if (!empty($search)) {
    $whereConditions[] = "(first_name LIKE ? OR last_name LIKE ? OR email LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($roleFilter)) {
    $whereConditions[] = "role = ?";
    $params[] = $roleFilter;
}

// Status filter not available - column doesn't exist

$whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

// Get users with pagination
$page = (int)($_GET['page'] ?? 1);
$perPage = 20;
$offset = ($page - 1) * $perPage;

$countQuery = "SELECT COUNT(*) FROM users $whereClause";
$stmt = $db->prepare($countQuery);
$stmt->execute($params);
$totalUsers = $stmt->fetchColumn();
$totalPages = ceil($totalUsers / $perPage);

$query = "
    SELECT id, first_name, last_name, email, role, email_verified, created_at
    FROM users 
    $whereClause 
    ORDER BY created_at DESC 
    LIMIT $perPage OFFSET $offset
";

$stmt = $db->prepare($query);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

ob_start();
?>

<div class="min-h-screen bg-gray-50 py-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <!-- Header -->
        <div class="mb-8">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-3xl font-bold text-gray-900">Benutzerverwaltung</h1>
                    <p class="text-gray-600 mt-2">Verwaltung aller Benutzerkonten und deren Berechtigungen</p>
                </div>
                <div class="text-sm text-gray-500">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                        <i class="fas fa-users mr-1"></i>
                        <?php echo number_format($totalUsers); ?> Benutzer
                    </span>
                </div>
            </div>
        </div>

        <!-- Back to Admin -->
        <div class="mb-6">
            <a href="/admin" class="text-primary-600 hover:text-primary-700 flex items-center">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                Zurück zum Admin Panel
            </a>
        </div>

        <!-- Success/Error Messages -->
        <?php if ($message): ?>
            <div class="mb-6 rounded-md bg-green-50 p-4">
                <div class="text-sm text-green-800"><?php echo htmlspecialchars($message); ?></div>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="mb-6 rounded-md bg-red-50 p-4">
                <div class="text-sm text-red-800"><?php echo htmlspecialchars($error); ?></div>
            </div>
        <?php endif; ?>

        <!-- Search and Filters -->
        <div class="bg-white shadow rounded-lg p-6 mb-6">
            <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label for="search" class="block text-sm font-medium text-gray-700 mb-2">Suchen</label>
                    <input type="text" 
                           id="search" 
                           name="search" 
                           value="<?php echo htmlspecialchars($search); ?>"
                           placeholder="Name oder E-Mail..."
                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500">
                </div>
                
                <div>
                    <label for="role" class="block text-sm font-medium text-gray-700 mb-2">Rolle</label>
                    <select id="role" 
                            name="role"
                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500">
                        <option value="">Alle Rollen</option>
                        <option value="user" <?php echo $roleFilter === 'user' ? 'selected' : ''; ?>>Benutzer</option>
                        <option value="admin" <?php echo $roleFilter === 'admin' ? 'selected' : ''; ?>>Administrator</option>
                    </select>
                </div>
                
                <div>
                    <label for="status" class="block text-sm font-medium text-gray-700 mb-2">Status</label>
                    <select id="status" 
                            name="status"
                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-primary-500 focus:border-primary-500">
                        <option value="">Alle Status</option>
                        <option value="active" <?php echo $statusFilter === 'active' ? 'selected' : ''; ?>>Aktiv</option>
                        <option value="inactive" <?php echo $statusFilter === 'inactive' ? 'selected' : ''; ?>>Inaktiv</option>
                    </select>
                </div>
                
                <div class="flex items-end">
                    <button type="submit" 
                            class="w-full bg-primary-600 text-white py-2 px-4 rounded-md hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500">
                        <i class="fas fa-search mr-2"></i>
                        Filtern
                    </button>
                </div>
            </form>
        </div>

        <!-- Users Table -->
        <div class="bg-white shadow rounded-lg overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                Benutzer
                            </th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                Rolle
                            </th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                E-Mail bestätigt
                            </th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                Registriert
                            </th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                Aktionen
                            </th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (empty($users)): ?>
                            <tr>
                                <td colspan="5" class="px-6 py-12 text-center text-gray-500">
                                    <i class="fas fa-users text-3xl mb-3"></i>
                                    <p>Keine Benutzer gefunden.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($users as $user): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center">
                                            <div class="flex-shrink-0 h-10 w-10">
                                                <div class="h-10 w-10 rounded-full bg-gray-200 flex items-center justify-center">
                                                    <i class="fas fa-user text-gray-600"></i>
                                                </div>
                                            </div>
                                            <div class="ml-4">
                                                <div class="text-sm font-medium text-gray-900">
                                                    <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>
                                                </div>
                                                <div class="text-sm text-gray-500">
                                                    <?php echo htmlspecialchars($user['email']); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                            <?php echo $user['role'] === 'admin' ? 'bg-purple-100 text-purple-800' : 'bg-gray-100 text-gray-800'; ?>">
                                            <i class="fas <?php echo $user['role'] === 'admin' ? 'fa-crown' : 'fa-user'; ?> mr-1"></i>
                                            <?php echo $user['role'] === 'admin' ? 'Administrator' : 'Benutzer'; ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <?php if ($user['email_verified']): ?>
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                                <i class="fas fa-check mr-1"></i>
                                                Bestätigt
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">
                                                <i class="fas fa-clock mr-1"></i>
                                                Ausstehend
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        <?php echo date('d.m.Y', strtotime($user['created_at'])); ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                        <div class="flex items-center justify-end space-x-2">
                                            <!-- Role Change -->
                                            <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                                <form method="POST" class="inline">
                                                    <input type="hidden" name="action" value="update_role">
                                                    <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                    <select name="role" 
                                                            onchange="this.form.submit()"
                                                            class="text-xs border border-gray-300 rounded px-2 py-1">
                                                        <option value="user" <?php echo $user['role'] === 'user' ? 'selected' : ''; ?>>Benutzer</option>
                                                        <option value="admin" <?php echo $user['role'] === 'admin' ? 'selected' : ''; ?>>Admin</option>
                                                    </select>
                                                </form>
                                                

                                                
                                                <!-- Reset Password -->
                                                <form method="POST" class="inline">
                                                    <input type="hidden" name="action" value="reset_password">
                                                    <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                    <button type="submit" 
                                                            class="text-xs px-2 py-1 rounded bg-orange-100 text-orange-800 hover:bg-orange-200"
                                                            onclick="return confirm('Passwort wirklich zurücksetzen?')">
                                                        <i class="fas fa-key"></i>
                                                        Passwort zurücksetzen
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-xs text-gray-500">Eigenes Konto</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <div class="bg-white px-4 py-3 flex items-center justify-between border-t border-gray-200">
                    <div class="flex-1 flex justify-between sm:hidden">
                        <?php if ($page > 1): ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>" 
                               class="relative inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                                Vorherige
                            </a>
                        <?php endif; ?>
                        <?php if ($page < $totalPages): ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>" 
                               class="ml-3 relative inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50">
                                Nächste
                            </a>
                        <?php endif; ?>
                    </div>
                    <div class="hidden sm:flex-1 sm:flex sm:items-center sm:justify-between">
                        <div>
                            <p class="text-sm text-gray-700">
                                Zeige <span class="font-medium"><?php echo $offset + 1; ?></span> bis 
                                <span class="font-medium"><?php echo min($offset + $perPage, $totalUsers); ?></span> von 
                                <span class="font-medium"><?php echo $totalUsers; ?></span> Benutzern
                            </p>
                        </div>
                        <div>
                            <nav class="relative z-0 inline-flex rounded-md shadow-sm -space-x-px">
                                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>" 
                                       class="relative inline-flex items-center px-4 py-2 border text-sm font-medium
                                              <?php echo $i === $page ? 'z-10 bg-primary-50 border-primary-500 text-primary-600' : 'bg-white border-gray-300 text-gray-500 hover:bg-gray-50'; ?>">
                                        <?php echo $i; ?>
                                    </a>
                                <?php endfor; ?>
                            </nav>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>

<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/TwoFactorAuthExtended.php';
require_once __DIR__ . '/../../includes/admin-users.php';

if (!isLoggedIn() || $_SESSION['user_role'] !== 'admin') {
    header('Location: /login');
    exit;
}

$pageTitle = 'Benutzerverwaltung - Admin';
$pageDescription = 'Verwalten Sie Benutzerkonten und 2FA-Einstellungen.';

$db = getDB();
$twoFactorAuth = new TwoFactorAuthExtended($db->getConnection());

$message = '';
$error = '';

// Konto von Hand anlegen (normales Formular, keine Mail): Ergebnis einmal über die Sitzung anzeigen, damit
// Neuladen das Formular nicht erneut abschickt und das erzeugte Passwort nicht in der Adresse steht
$createForm = ['first_name' => '', 'last_name' => '', 'email' => '', 'role' => 'user', 'customer_type' => '', 'company' => '', 'vat_id' => '',
               'street' => '', 'zip' => '', 'city' => '', 'country' => 'DE', 'haben' => '1'];
$createError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_user') {
    $result = adminCreateUser($_POST, (string) $_SESSION['user_id']);
    if ($result['ok']) {
        $_SESSION['admin_user_created'] = ['email' => $result['email'], 'password' => $result['password'], 'haben' => $result['haben']];
        header('Location: /admin/users');
        exit;
    }
    $createError = $result['error'];
    $createForm = array_map('strval', array_intersect_key($_POST, $createForm)) + $createForm;
    $createForm['haben'] = empty($_POST['haben']) ? '' : '1';
}
$created = $_SESSION['admin_user_created'] ?? null;
unset($_SESSION['admin_user_created']);
if ($created) {
    header('Cache-Control: no-store'); // erzeugtes Passwort nicht im Browser-Cache
}

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== 'create_user') {
    header('Content-Type: application/json');
    
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'toggle_2fa':
            $userId = $_POST['user_id'] ?? 0;
            $enabled = $_POST['enabled'] === 'true';
            
            try {
                $result = $twoFactorAuth->adminToggleTwoFactor($userId, $enabled);
                if ($result) {
                    securityLog('log', (string) $userId, $enabled ? '2fa_enabled' : '2fa_disabled', ['by_admin' => $_SESSION['user_id']]);
                }
                echo json_encode(['success' => $result]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;
            
        case 'reset_2fa':
            $userId = $_POST['user_id'] ?? 0;
            
            try {
                // Disable 2FA and remove secret
                $db->execute("DELETE FROM two_factor_auth WHERE user_id = ?", [$userId]);
                securityLog('log', (string) $userId, 'admin_2fa_reset', ['by_admin' => $_SESSION['user_id']]);
                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;
            
        case 'impersonate':
            $targetId = trim($_POST['user_id'] ?? '');
            if ($targetId === '') {
                echo json_encode(['success' => false, 'error' => 'Ungültige Benutzer-ID']);
                exit;
            }
            $target = $db->fetch("SELECT id, email, first_name, last_name, role, hashed_password FROM users WHERE id = ?", [$targetId]);
            if (!$target) {
                echo json_encode(['success' => false, 'error' => 'Benutzer nicht gefunden']);
                exit;
            }
            if ($target['role'] === 'admin') {
                echo json_encode(['success' => false, 'error' => 'Admins können nicht imitiert werden.']);
                exit;
            }
            // Im Protokoll des Kunden sichtbar (Kundenbereich → Sicherheitsprotokoll) und im eigenen
            securityLog('log', (string) $target['id'], 'admin_impersonation', ['by_admin' => $_SESSION['user_id']]);
            securityLog('log', (string) $_SESSION['user_id'], 'admin_impersonation_start', ['target_user' => $target['id']]);
            // Store original admin session
            $_SESSION['admin_impersonating'] = [
                'user_id'    => $_SESSION['user_id'],
                'user_email' => $_SESSION['user_email'],
                'user_role'  => $_SESSION['user_role'],
                'user_name'  => $_SESSION['user_name'],
                'auth_fp'    => $_SESSION['auth_fp'] ?? null,
            ];
            // Switch session to target user
            $_SESSION['user_id']    = $target['id'];
            $_SESSION['user_email'] = $target['email'];
            $_SESSION['user_role']  = $target['role'];
            $_SESSION['user_name']  = trim($target['first_name'] . ' ' . $target['last_name']);
            $_SESSION['auth_fp']    = authFingerprint((string) $target['hashed_password']);
            echo json_encode(['success' => true, 'redirect' => '/dashboard']);
            exit;

        case 'stop_impersonate':
            if (!empty($_SESSION['admin_impersonating'])) {
                $admin = $_SESSION['admin_impersonating'];
                securityLog('log', (string) $admin['user_id'], 'admin_impersonation_end', ['target_user' => $_SESSION['user_id']]);
                $_SESSION['user_id']    = $admin['user_id'];
                $_SESSION['user_email'] = $admin['user_email'];
                $_SESSION['user_role']  = $admin['user_role'];
                $_SESSION['user_name']  = $admin['user_name'];
                $_SESSION['auth_fp']    = $admin['auth_fp'] ?? null;
                if ($_SESSION['auth_fp'] === null) unset($_SESSION['auth_fp']);
                unset($_SESSION['admin_impersonating']);
            }
            echo json_encode(['success' => true, 'redirect' => '/admin/users']);
            exit;

        case 'update_role':
            $userId = (string) ($_POST['user_id'] ?? '');
            $role = (string) ($_POST['role'] ?? '');
            if (!in_array($role, ['user', 'project_manager', 'admin'], true)) {
                echo json_encode(['success' => false, 'error' => 'Unbekannte Rolle.']);
                exit;
            }
            if ($userId === (string) $_SESSION['user_id'] && $role !== 'admin') {
                echo json_encode(['success' => false, 'error' => 'Die eigene Admin-Rolle lässt sich hier nicht entfernen.']);
                exit;
            }

            try {
                $old = $db->fetch("SELECT role FROM users WHERE id = ?", [$userId]);
                if (!$old) {
                    echo json_encode(['success' => false, 'error' => 'Benutzer nicht gefunden.']);
                    exit;
                }
                $db->execute("UPDATE users SET role = ? WHERE id = ?", [$role, $userId]);
                securityLog('log', $userId, 'role_change', ['from' => $old['role'], 'to' => $role, 'by_admin' => $_SESSION['user_id']]);
                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                error_log('update_role: ' . $e->getMessage());
                echo json_encode(['success' => false, 'error' => 'Die Rolle konnte nicht gespeichert werden.']);
            }
            exit;
    }
}

// Kundenart: Filter über ?art=private|business|none
$hasCustomerType = customerTypeEnsureColumns();
$typeFilter = in_array($_GET['art'] ?? '', ['private', 'business', 'none'], true) ? $_GET['art'] : '';
$typeWhere = '';
if ($hasCustomerType && $typeFilter !== '') {
    $typeWhere = $typeFilter === 'none' ? "WHERE u.role = 'user' AND u.customer_type IS NULL" : "WHERE u.customer_type = " . $db->getConnection()->quote($typeFilter);
}
$hasHabenColumn = (bool) $db->fetch("SELECT 1 AS x FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'haben_contact_id'");

// Get all users with their 2FA status
$users = $db->fetchAll("
    SELECT u.id, u.email, u.first_name, u.last_name, u.role, u.created_at,
           " . ($hasCustomerType ? "u.customer_type, b.company, b.vat_id," : "NULL AS customer_type, NULL AS company, NULL AS vat_id,") . "
           " . ($hasHabenColumn ? "u.haben_contact_id," : "NULL AS haben_contact_id,") . "
           tfa.is_enabled as tfa_enabled, tfa.created_at as tfa_created_at,
           (SELECT COUNT(*) FROM orders WHERE user_id = u.id) as order_count
    FROM users u
    LEFT JOIN two_factor_auth tfa ON u.id = tfa.user_id
    " . ($hasCustomerType ? "LEFT JOIN user_billing_addresses b ON b.user_id = u.id" : "") . "
    $typeWhere
    ORDER BY u.created_at DESC
");

ob_start();
?>

<div class="max-w-7xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-3xl font-bold text-gray-900">Benutzerverwaltung</h1>
        <div class="text-sm text-gray-500">
            Gesamt: <?= count($users) ?> Benutzer
        </div>
    </div>

    <?php if ($message): ?>
        <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-md">
            <div class="flex">
                <div class="flex-shrink-0">
                    <i class="fas fa-check-circle text-green-400"></i>
                </div>
                <div class="ml-3">
                    <p class="text-sm font-medium text-green-800"><?= htmlspecialchars($message) ?></p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-md">
            <div class="flex">
                <div class="flex-shrink-0">
                    <i class="fas fa-exclamation-circle text-red-400"></i>
                </div>
                <div class="ml-3">
                    <p class="text-sm font-medium text-red-800"><?= htmlspecialchars($error) ?></p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($created): ?>
        <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-md" role="status">
            <p class="text-sm font-medium text-green-800">
                Konto für <?= htmlspecialchars($created['email']) ?> angelegt. Es ging keine Mail hinaus.
            </p>
            <?php if (($created['haben'] ?? null) === 'created'): ?>
                <p class="mt-1 text-sm text-green-800">Der Kontakt in Haben ist angelegt.</p>
            <?php elseif (($created['haben'] ?? null) !== null): ?>
                <p class="mt-1 text-sm text-amber-800">Den Kontakt in Haben konnte ich nicht anlegen<?= $created['haben'] === 'off' ? ' (Haben ist nicht eingerichtet)' : ' (Haben nicht erreichbar, Einzelheiten im Fehlerprotokoll)' ?>. Er entsteht mit dem ersten Angebot oder der ersten Rechnung.</p>
            <?php endif; ?>
            <?php if (!empty($created['password'])): ?>
                <p class="mt-2 text-sm text-green-800">Erzeugtes Passwort, wird nur jetzt angezeigt:</p>
                <div class="mt-1 flex items-center gap-2">
                    <input id="createdPassword" type="text" readonly value="<?= htmlspecialchars($created['password']) ?>"
                           class="font-mono text-sm px-3 py-2 border border-green-300 rounded-md bg-white w-64" aria-label="Erzeugtes Passwort">
                    <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('createdPassword').value).then(() => { this.textContent = 'Kopiert'; })"
                            class="px-3 py-2 text-sm font-medium text-green-800 border border-green-300 rounded-md hover:bg-green-100">Kopieren</button>
                </div>
            <?php else: ?>
                <p class="mt-1 text-sm text-green-800">Mit dem eingegebenen Passwort kann sich die Person sofort anmelden.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <details class="mb-6 bg-white shadow rounded-lg"<?= $createError !== '' ? ' open' : '' ?>>
        <summary class="p-4 cursor-pointer text-lg font-medium text-gray-900 select-none">
            <i class="fas fa-user-plus mr-2 text-gray-500" aria-hidden="true"></i>Benutzer anlegen
        </summary>
        <form method="POST" action="/admin/users" class="p-4 pt-0 grid gap-4 sm:grid-cols-2" autocomplete="off" id="createUserForm">
            <input type="hidden" name="action" value="create_user">
            <p class="sm:col-span-2 text-sm text-gray-600">
                Das Konto ist sofort aktiv und bestätigt. Es wird <strong>keine E-Mail</strong> verschickt; geben Sie die Zugangsdaten selbst weiter.
            </p>
            <?php if ($createError !== ''): ?>
                <p class="sm:col-span-2 text-sm text-red-700 bg-red-50 border border-red-200 rounded-md p-3" role="alert"><?= htmlspecialchars($createError) ?></p>
            <?php endif; ?>
            <label class="block text-sm font-medium text-gray-700">Vorname
                <input name="first_name" required maxlength="100" value="<?= htmlspecialchars($createForm['first_name']) ?>"
                       class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md">
            </label>
            <label class="block text-sm font-medium text-gray-700">Nachname
                <input name="last_name" required maxlength="100" value="<?= htmlspecialchars($createForm['last_name']) ?>"
                       class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md">
            </label>
            <label class="block text-sm font-medium text-gray-700">E-Mail-Adresse
                <input name="email" type="email" required maxlength="255" value="<?= htmlspecialchars($createForm['email']) ?>"
                       class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md">
            </label>
            <label class="block text-sm font-medium text-gray-700">Rolle
                <select name="role" data-create-role class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md">
                    <?php foreach (['user' => 'Benutzer (Kunde)', 'project_manager' => 'Projektmanager', 'admin' => 'Administrator'] as $value => $label): ?>
                        <option value="<?= $value ?>"<?= $createForm['role'] === $value ? ' selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <fieldset class="sm:col-span-2">
                <legend class="text-sm font-medium text-gray-700">Kundenart <span class="font-normal text-gray-500" data-type-optional<?= $createForm['role'] === 'user' ? ' hidden' : '' ?>>(optional bei dieser Rolle)</span></legend>
                <div class="mt-1 flex flex-wrap gap-6">
                    <?php foreach (CUSTOMER_TYPES as $value => $label): ?>
                        <label class="inline-flex items-center gap-2 text-sm text-gray-800 min-h-[36px]">
                            <input type="radio" name="customer_type" value="<?= $value ?>" data-create-type<?= $createForm['customer_type'] === $value ? ' checked' : '' ?><?= $createForm['role'] === 'user' ? ' required' : '' ?>>
                            <?= $label ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <div class="sm:col-span-2" data-create-business<?= $createForm['customer_type'] === 'business' ? '' : ' hidden' ?>><div class="grid gap-4 sm:grid-cols-2 rounded-md bg-gray-50 p-4">
                <label class="block text-sm font-medium text-gray-700">Firma mit Rechtsform
                    <input name="company" maxlength="255" autocomplete="off" placeholder="Muster GmbH" value="<?= htmlspecialchars($createForm['company']) ?>"
                           class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md"<?= $createForm['customer_type'] === 'business' ? ' required' : '' ?> data-create-company>
                </label>
                <label class="block text-sm font-medium text-gray-700">USt-IdNr. <span class="font-normal text-gray-500">(falls vorhanden)</span>
                    <input name="vat_id" maxlength="20" autocomplete="off" placeholder="DE123456789" spellcheck="false" value="<?= htmlspecialchars($createForm['vat_id']) ?>"
                           class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md font-mono">
                </label>
            </div></div>

            <fieldset class="sm:col-span-2 grid gap-4 sm:grid-cols-6">
                <legend class="text-sm font-medium text-gray-700 mb-1">Rechnungsanschrift <span class="font-normal text-gray-500">(optional; ohne sie kann Haben keine Rechnung festschreiben)</span></legend>
                <label class="block text-sm font-medium text-gray-700 sm:col-span-6">Straße und Hausnummer
                    <input name="street" maxlength="255" autocomplete="off" value="<?= htmlspecialchars($createForm['street']) ?>"
                           class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md">
                </label>
                <label class="block text-sm font-medium text-gray-700 sm:col-span-2">PLZ
                    <input name="zip" maxlength="10" inputmode="numeric" autocomplete="off" value="<?= htmlspecialchars($createForm['zip']) ?>"
                           class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md">
                </label>
                <label class="block text-sm font-medium text-gray-700 sm:col-span-2">Ort
                    <input name="city" maxlength="100" autocomplete="off" value="<?= htmlspecialchars($createForm['city']) ?>"
                           class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md">
                </label>
                <label class="block text-sm font-medium text-gray-700 sm:col-span-2">Land
                    <select name="country" class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md">
                        <?php foreach (ADMIN_CREATE_COUNTRIES as $code => $label): ?>
                            <option value="<?= $code ?>"<?= $createForm['country'] === $code ? ' selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </fieldset>

            <label class="block text-sm font-medium text-gray-700 sm:col-span-2">Passwort <span class="font-normal text-gray-500">(leer lassen = zufällig erzeugen, mindestens <?= PASSWORD_MIN_LENGTH ?> Zeichen)</span>
                <input name="password" type="text" minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password" spellcheck="false"
                       class="mt-1 block w-full sm:w-1/2 px-3 py-2 border border-gray-300 rounded-md font-mono">
            </label>
            <label class="sm:col-span-2 inline-flex items-start gap-2 text-sm text-gray-800">
                <input type="checkbox" name="haben" value="1" class="mt-0.5"<?= $createForm['haben'] === '1' ? ' checked' : '' ?><?= habenConfigured() ? '' : ' disabled' ?>>
                <span>Kontakt in Haben gleich anlegen
                    <span class="block text-gray-500"><?= habenConfigured()
                        ? 'Sonst entsteht er mit dem ersten Angebot oder der ersten Rechnung. Kontakte lassen sich in Haben nur archivieren, nicht löschen.'
                        : 'Haben ist nicht eingerichtet (HABEN_API_URL, HABEN_API_TOKEN).' ?></span>
                </span>
            </label>
            <div class="sm:col-span-2">
                <button type="submit" class="px-4 py-2 bg-orange-600 text-white text-sm font-medium rounded-md hover:bg-orange-700">Konto anlegen</button>
            </div>
        </form>
        <script>
        (function () {
            var form = document.getElementById('createUserForm');
            var role = form.querySelector('[data-create-role]');
            var types = form.querySelectorAll('[data-create-type]');
            var business = form.querySelector('[data-create-business]');
            var company = form.querySelector('[data-create-company]');
            var optional = form.querySelector('[data-type-optional]');
            function sync() {
                var isCustomer = role.value === 'user';
                types.forEach(function (r) { r.required = isCustomer; });
                optional.hidden = isCustomer;
                var checked = form.querySelector('[data-create-type]:checked');
                var isBusiness = !!checked && checked.value === 'business';
                business.hidden = !isBusiness;
                company.required = isBusiness;
            }
            role.addEventListener('change', sync);
            types.forEach(function (r) { r.addEventListener('change', sync); });
        })();
        </script>
    </details>

    <!-- Users Table -->
    <div class="bg-white shadow rounded-lg overflow-hidden">
        <div class="p-4 border-b border-gray-200 flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-medium text-gray-900">Benutzerkonten</h2>
            <?php if ($hasCustomerType): ?>
            <nav class="flex flex-wrap gap-1 text-sm" aria-label="Nach Kundenart filtern">
                <?php foreach (['' => 'Alle', 'private' => 'Privat', 'business' => 'Unternehmen', 'none' => 'Kunden ohne Angabe'] as $value => $label): ?>
                    <a href="/admin/users<?= $value !== '' ? '?art=' . $value : '' ?>"<?= $typeFilter === $value ? ' aria-current="page"' : '' ?>
                       class="px-3 py-1.5 rounded-md border <?= $typeFilter === $value ? 'bg-gray-900 text-white border-gray-900' : 'border-gray-300 text-gray-700 hover:bg-gray-50' ?>"><?= $label ?></a>
                <?php endforeach; ?>
            </nav>
            <?php endif; ?>
        </div>
        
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
                            Kundenart
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            2FA Status
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Bestellungen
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
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center">
                                    <div class="flex-shrink-0 h-10 w-10">
                                        <div class="h-10 w-10 rounded-full bg-gray-300 flex items-center justify-center">
                                            <span class="text-sm font-medium text-gray-700">
                                                <?= strtoupper(substr($user['first_name'] ?: $user['email'], 0, 1)) ?>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="ml-4">
                                        <div class="text-sm font-medium text-gray-900">
                                            <?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?>
                                        </div>
                                        <div class="text-sm text-gray-500">
                                            <?= htmlspecialchars($user['email']) ?>
                                        </div>
                                        <div class="text-xs text-gray-400">
                                            ID: <?= htmlspecialchars($user['id']) ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <select onchange="updateUserRole(<?= jsAttr((string) $user['id']) ?>, this.value, this)" data-original="<?= htmlspecialchars($user['role']) ?>"
                                        class="text-sm border border-gray-300 rounded-md px-2 py-1 <?php
                                            if ($user['role'] === 'admin') {
                                                echo 'bg-red-50 text-red-800';
                                            } elseif ($user['role'] === 'project_manager') {
                                                echo 'bg-green-50 text-green-800';
                                            } else {
                                                echo 'bg-gray-50 text-gray-800';
                                            }
                                        ?>">
                                    <option value="user" <?= $user['role'] === 'user' ? 'selected' : '' ?>>Benutzer</option>
                                    <option value="project_manager" <?= $user['role'] === 'project_manager' ? 'selected' : '' ?>>Projekt-Manager</option>
                                    <option value="admin" <?= $user['role'] === 'admin' ? 'selected' : '' ?>>Administrator</option>
                                </select>
                            </td>
                            <td class="px-6 py-4 text-sm">
                                <?php if ($user['customer_type'] === 'business'): ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">Unternehmen</span>
                                    <?php if (!empty($user['company'])): ?><div class="mt-1 text-gray-700"><?= htmlspecialchars($user['company']) ?></div><?php endif; ?>
                                    <?php if (!empty($user['vat_id'])): ?><div class="text-xs text-gray-500 font-mono"><?= htmlspecialchars($user['vat_id']) ?></div><?php endif; ?>
                                <?php elseif ($user['customer_type'] === 'private'): ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">Privat</span>
                                <?php else: ?>
                                    <span class="text-gray-400"><?= $user['role'] === 'user' ? 'keine Angabe' : '–' ?></span>
                                <?php endif; ?>
                                <?php if (!empty($user['haben_contact_id'])): ?>
                                    <div class="mt-1 text-xs text-gray-500"><i class="fas fa-book mr-1" aria-hidden="true"></i>in Haben</div>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center space-x-2">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium 
                                        <?= $user['tfa_enabled'] ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                                        <?= $user['tfa_enabled'] ? 'Aktiviert' : 'Deaktiviert' ?>
                                    </span>
                                    
                                    <div class="flex space-x-1">
                                        <?php if ($user['tfa_enabled']): ?>
                                            <button onclick="toggle2FA('<?= $user['id'] ?>', false)"
                                                    class="text-xs bg-red-100 text-red-600 px-2 py-1 rounded hover:bg-red-200"
                                                    title="2FA deaktivieren">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        <?php else: ?>
                                            <button onclick="toggle2FA('<?= $user['id'] ?>', true)"
                                                    class="text-xs bg-green-100 text-green-600 px-2 py-1 rounded hover:bg-green-200"
                                                    title="2FA aktivieren">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        <?php endif; ?>

                                        <button onclick="reset2FA('<?= $user['id'] ?>')"
                                                class="text-xs bg-yellow-100 text-yellow-600 px-2 py-1 rounded hover:bg-yellow-200"
                                                title="2FA zurücksetzen">
                                            <i class="fas fa-redo"></i>
                                        </button>
                                    </div>
                                </div>
                                
                                <?php if ($user['tfa_created_at']): ?>
                                    <div class="text-xs text-gray-500 mt-1">
                                        Eingerichtet: <?= date('d.m.Y', strtotime($user['tfa_created_at'])) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800">
                                    <?= $user['order_count'] ?> Bestellungen
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                <?= date('d.m.Y H:i', strtotime($user['created_at'])) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                <div class="flex items-center justify-end space-x-2">
                                    <a href="/admin/orders?user_id=<?= $user['id'] ?>"
                                       class="text-blue-600 hover:text-blue-900 text-xs">
                                        Bestellungen
                                    </a>
                                    <?php if ($user['role'] !== 'admin'): ?>
                                    <button onclick="impersonateUser(<?= jsAttr((string) $user['id']) ?>, <?= jsAttr(trim($user['first_name'].' '.$user['last_name'])) ?>)"
                                            class="text-xs bg-orange-100 text-orange-700 px-2 py-1 rounded hover:bg-orange-200"
                                            title="Als dieser Benutzer anmelden">
                                        <i class="fas fa-user-secret mr-1"></i>Anmelden
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="mt-8 grid grid-cols-1 md:grid-cols-5 gap-6">
        <?php
        $totalUsers = count($users);
        $adminUsers = count(array_filter($users, function($u) { return $u['role'] === 'admin'; }));
        $pmUsers = count(array_filter($users, function($u) { return $u['role'] === 'project_manager'; }));
        $tfa2Enabled = count(array_filter($users, function($u) { return $u['tfa_enabled']; }));
        $activeUsers = count(array_filter($users, function($u) { return $u['order_count'] > 0; }));
        ?>

        <div class="bg-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="flex-shrink-0">
                    <i class="fas fa-users text-2xl text-blue-600"></i>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-500">Gesamt Benutzer</p>
                    <p class="text-2xl font-bold text-gray-900"><?= $totalUsers ?></p>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="flex-shrink-0">
                    <i class="fas fa-user-shield text-2xl text-red-600"></i>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-500">Administratoren</p>
                    <p class="text-2xl font-bold text-gray-900"><?= $adminUsers ?></p>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="flex-shrink-0">
                    <i class="fas fa-user-tie text-2xl text-green-600"></i>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-500">Projekt-Manager</p>
                    <p class="text-2xl font-bold text-gray-900"><?= $pmUsers ?></p>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="flex-shrink-0">
                    <i class="fas fa-shield-alt text-2xl text-purple-600"></i>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-500">2FA Aktiviert</p>
                    <p class="text-2xl font-bold text-gray-900"><?= $tfa2Enabled ?></p>
                    <p class="text-xs text-gray-500"><?= $totalUsers > 0 ? round(($tfa2Enabled / $totalUsers) * 100, 1) : 0 ?>%</p>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="flex-shrink-0">
                    <i class="fas fa-shopping-cart text-2xl text-orange-600"></i>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-500">Aktive Kunden</p>
                    <p class="text-2xl font-bold text-gray-900"><?= $activeUsers ?></p>
                    <p class="text-xs text-gray-500"><?= $totalUsers > 0 ? round(($activeUsers / $totalUsers) * 100, 1) : 0 ?>%</p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
async function toggle2FA(userId, enabled) {
    const action = enabled ? 'aktivieren' : 'deaktivieren';
    const confirmed = await customModal.confirm(
        `2FA für diesen Benutzer wirklich ${action}?`,
        '2FA-Status ändern',
        { confirmText: action.charAt(0).toUpperCase() + action.slice(1), cancelText: 'Abbrechen' }
    );

    if (!confirmed) {
        return;
    }

    const formData = new FormData();
    formData.append('action', 'toggle_2fa');
    formData.append('user_id', userId);
    formData.append('enabled', enabled);

    fetch('/admin/users', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            customModal.success('2FA-Status erfolgreich geändert!').then(() => {
                location.reload();
            });
        } else {
            customModal.error('Fehler beim Ändern des 2FA-Status: ' + (data.error || 'Unbekannter Fehler'));
        }
    })
    .catch(error => {
        console.error('Error:', error);
        customModal.error('Fehler beim Ändern des 2FA-Status');
    });
}

async function reset2FA(userId) {
    const confirmed = await customModal.confirm(
        '2FA-Einstellungen für diesen Benutzer wirklich zurücksetzen? Der Benutzer muss 2FA erneut einrichten.',
        '2FA zurücksetzen',
        { confirmText: 'Zurücksetzen', cancelText: 'Abbrechen' }
    );

    if (!confirmed) {
        return;
    }

    const formData = new FormData();
    formData.append('action', 'reset_2fa');
    formData.append('user_id', userId);

    fetch('/admin/users', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            customModal.success('2FA erfolgreich zurückgesetzt!').then(() => {
                location.reload();
            });
        } else {
            customModal.error('Fehler beim Zurücksetzen der 2FA: ' + (data.error || 'Unbekannter Fehler'));
        }
    })
    .catch(error => {
        console.error('Error:', error);
        customModal.error('Fehler beim Zurücksetzen der 2FA');
    });
}

async function updateUserRole(userId, role, selectElement) {
    const roleNames = {
        'user': 'Benutzer',
        'project_manager': 'Projekt-Manager',
        'admin': 'Administrator'
    };

    const originalValue = selectElement.dataset.original;

    const confirmed = await customModal.confirm(
        `Benutzerrolle wirklich zu "${roleNames[role] || role}" ändern?`,
        'Rolle ändern',
        { confirmText: 'Ändern', cancelText: 'Abbrechen' }
    );

    if (!confirmed) {
        selectElement.value = originalValue;
        return;
    }

    const formData = new FormData();
    formData.append('action', 'update_role');
    formData.append('user_id', userId);
    formData.append('role', role);

    fetch('/admin/users', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            customModal.success('Benutzerrolle erfolgreich geändert!').then(() => {
                location.reload();
            });
        } else {
            customModal.error('Fehler beim Ändern der Benutzerrolle: ' + (data.error || 'Unbekannter Fehler')).then(() => {
                location.reload();
            });
        }
    })
    .catch(error => {
        console.error('Error:', error);
        customModal.error('Fehler beim Ändern der Benutzerrolle').then(() => {
            location.reload();
        });
    });
}

async function impersonateUser(userId, userName) {
    const confirmed = await customModal.confirm(
        `Wirklich als "${userName}" anmelden? Du wirst zum Kunden-Dashboard weitergeleitet. Über den orangenen Banner kannst du zurück zum Admin wechseln.`,
        'Als Kunde anmelden',
        { confirmText: 'Anmelden', cancelText: 'Abbrechen' }
    );
    if (!confirmed) return;

    const formData = new FormData();
    formData.append('action', 'impersonate');
    formData.append('user_id', userId);

    fetch('/admin/users', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                window.location.href = data.redirect || '/dashboard';
            } else {
                customModal.error('Fehler: ' + (data.error || 'Unbekannt'));
            }
        })
        .catch(() => customModal.error('Netzwerkfehler'));
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>

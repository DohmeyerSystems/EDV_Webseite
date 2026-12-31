<?php
/**
 * Stop admin impersonation and restore the original admin session.
 * This endpoint is intentionally NOT behind the admin role guard,
 * because the session is temporarily set to the impersonated user's role.
 */
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
csrf_protect(); // includes/csrf.php: schreibende Anfragen nur mit gültigem Token

header('Content-Type: application/json');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Nicht angemeldet']);
    exit;
}

if (empty($_SESSION['admin_impersonating'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Kein aktiver Impersonation-Modus']);
    exit;
}

$admin = $_SESSION['admin_impersonating'];
securityLog('log', (string) $admin['user_id'], 'admin_impersonation_end', ['target_user' => $_SESSION['user_id']]);

// Restore admin session
$_SESSION['user_id']    = $admin['user_id'];
$_SESSION['user_email'] = $admin['user_email'];
$_SESSION['user_role']  = $admin['user_role'];
$_SESSION['user_name']  = $admin['user_name'];
$_SESSION['auth_fp']    = $admin['auth_fp'] ?? null;
if ($_SESSION['auth_fp'] === null) unset($_SESSION['auth_fp']);
unset($_SESSION['admin_impersonating']);

echo json_encode(['success' => true, 'redirect' => '/admin/users']);
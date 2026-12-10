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

// Restore admin session
$_SESSION['user_id']    = $admin['user_id'];
$_SESSION['user_email'] = $admin['user_email'];
$_SESSION['user_role']  = $admin['user_role'];
$_SESSION['user_name']  = $admin['user_name'];
unset($_SESSION['admin_impersonating']);

echo json_encode(['success' => true, 'redirect' => '/admin/users']);
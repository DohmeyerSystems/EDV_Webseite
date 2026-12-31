<?php
/**
 * Konten von Hand anlegen (Admin → Benutzer → „Benutzer anlegen“).
 *
 * Anders als register() geht keine Mail hinaus: Das Konto ist sofort bestätigt (email_verified = 1), das
 * Passwort gibt der Admin selbst weiter. Ohne eingegebenes Passwort entsteht ein zufälliges, das die Seite
 * einmal anzeigt; die Person kann es später im Profil oder über „Passwort vergessen“ ändern.
 * Anfragen, die ohne Anmeldung mit derselben Adresse gestellt wurden, ordnet die erste Anmeldung zu
 * (claimGuestOrders in authSessionStart).
 */

const ADMIN_CREATE_ROLES = ['user', 'project_manager', 'admin'];

/** Zufälliges Passwort ohne leicht verwechselbare Zeichen (0/O, 1/l/I), 16 Zeichen ≈ 90 Bit */
function adminGeneratePassword(int $length = 16): string
{
    $alphabet = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $max = strlen($alphabet) - 1;
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, $max)];
    }
    return $out;
}

/**
 * Legt ein Konto an, ohne Mail. $input: first_name, last_name, email, role, password (leer = erzeugen).
 * Rückgabe: ['ok' => true, 'id', 'email', 'password' (nur wenn erzeugt)] oder ['ok' => false, 'error'].
 */
function adminCreateUser(array $input, string $adminId): array
{
    $first = trim((string) ($input['first_name'] ?? ''));
    $last  = trim((string) ($input['last_name'] ?? ''));
    $email = trim((string) ($input['email'] ?? ''));
    $role  = (string) ($input['role'] ?? 'user');
    $password = (string) ($input['password'] ?? '');

    if ($first === '' || $last === '') {
        return ['ok' => false, 'error' => 'Bitte Vor- und Nachnamen eintragen.'];
    }
    if (mb_strlen($first) > 100 || mb_strlen($last) > 100) {
        return ['ok' => false, 'error' => 'Vor- und Nachname dürfen je höchstens 100 Zeichen haben.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
        return ['ok' => false, 'error' => 'Bitte eine gültige E-Mail-Adresse eintragen.'];
    }
    if (!in_array($role, ADMIN_CREATE_ROLES, true)) {
        return ['ok' => false, 'error' => 'Unbekannte Rolle.'];
    }
    $generated = $password === '';
    if ($generated) {
        $password = adminGeneratePassword();
    } elseif (mb_strlen($password) < PASSWORD_MIN_LENGTH) {
        return ['ok' => false, 'error' => 'Das Passwort braucht mindestens ' . PASSWORD_MIN_LENGTH . ' Zeichen, oder lassen Sie das Feld leer.'];
    }

    $db = getDB();
    try {
        if ($db->fetch("SELECT id FROM users WHERE LOWER(email) = LOWER(?)", [$email])) {
            return ['ok' => false, 'error' => 'Zu dieser E-Mail-Adresse gibt es schon ein Konto.'];
        }
        $userId = uniqid('USER_');
        $db->execute(
            "INSERT INTO users (id, email, hashed_password, first_name, last_name, role, email_verified, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 1, NOW(), NOW())",
            [$userId, $email, password_hash($password, PASSWORD_DEFAULT), $first, $last, $role]
        );
    } catch (Throwable $e) {
        error_log('adminCreateUser: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Das Konto konnte nicht angelegt werden.'];
    }

    securityLog('log', $userId, 'account_created_by_admin', ['by_admin' => $adminId, 'role' => $role]);
    securityLog('log', $adminId, 'admin_created_account', ['target_user' => $userId, 'role' => $role]);

    return ['ok' => true, 'id' => $userId, 'email' => $email, 'password' => $generated ? $password : null];
}

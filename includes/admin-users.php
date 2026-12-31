<?php
/**
 * Konten von Hand anlegen (Admin → Benutzer → „Benutzer anlegen“).
 *
 * Anders als register() geht keine Mail hinaus: Das Konto ist sofort bestätigt (email_verified = 1), das
 * Passwort gibt der Admin selbst weiter. Ohne eingegebenes Passwort entsteht ein zufälliges, das die Seite
 * einmal anzeigt; die Person kann es später im Profil oder über „Passwort vergessen“ ändern.
 * Anfragen, die ohne Anmeldung mit derselben Adresse gestellt wurden, ordnet die erste Anmeldung zu
 * (claimGuestOrders in authSessionStart).
 *
 * Kundenart (Pflicht bei der Rolle „Kunde“), Firma, USt-IdNr. und Anschrift sind wie in includes/customer-type.php.
 * Mit haben = 1 entsteht der Kontakt in Haben sofort und nicht erst mit dem ersten Beleg. Klappt das nicht
 * (Haben nicht eingerichtet oder nicht erreichbar), bleibt das Konto trotzdem bestehen: Der Kontakt entsteht dann
 * wie bisher mit dem ersten Beleg.
 */

require_once __DIR__ . '/customer-type.php';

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

/** Länder der Rechnungsanschrift wie bei der Registrierung */
const ADMIN_CREATE_COUNTRIES = ['DE' => 'Deutschland', 'AT' => 'Österreich', 'CH' => 'Schweiz', 'LU' => 'Luxemburg', 'NL' => 'Niederlande', 'BE' => 'Belgien'];

/**
 * Legt ein Konto an, ohne Mail. $input: first_name, last_name, email, role, password (leer = erzeugen),
 * customer_type, company, vat_id, street, zip, city, country, haben (1 = Kontakt in Haben gleich anlegen).
 * Rückgabe: ['ok' => true, 'id', 'email', 'password' (nur wenn erzeugt), 'haben' (created|failed|off|null)]
 * oder ['ok' => false, 'error'].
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
    // Nur Kunden müssen Privatperson oder Unternehmen sein; Projektleiter und Admins dürfen ohne bleiben
    $customer = customerTypeInput($input, $role === 'user');
    if ($customer['errors']) {
        return ['ok' => false, 'error' => reset($customer['errors'])];
    }
    $address = [
        'street'  => mb_substr(trim((string) ($input['street'] ?? '')), 0, 255),
        'zip'     => mb_substr(trim((string) ($input['zip'] ?? '')), 0, 10),
        'city'    => mb_substr(trim((string) ($input['city'] ?? '')), 0, 100),
        'country' => (string) ($input['country'] ?? 'DE'),
    ];
    if (!isset(ADMIN_CREATE_COUNTRIES[$address['country']])) {
        return ['ok' => false, 'error' => 'Unbekanntes Land.'];
    }
    $partial = array_filter([$address['street'], $address['zip'], $address['city']], fn($v) => $v !== '');
    if ($partial && count($partial) < 3) {
        return ['ok' => false, 'error' => 'Bitte die Anschrift vollständig (Straße, PLZ, Ort) oder gar nicht eintragen.'];
    }
    $generated = $password === '';
    if ($generated) {
        $password = adminGeneratePassword();
    } elseif (mb_strlen($password) < PASSWORD_MIN_LENGTH) {
        return ['ok' => false, 'error' => 'Das Passwort braucht mindestens ' . PASSWORD_MIN_LENGTH . ' Zeichen, oder lassen Sie das Feld leer.'];
    }

    $db = getDB();
    // ALTER TABLE beendet eine Transaktion: die Spalten vorher anlegen
    if (!customerTypeEnsureColumns() && $customer['type'] !== null) {
        return ['ok' => false, 'error' => 'Die Kundenart lässt sich nicht speichern (Datenbankspalten fehlen, siehe Fehlerprotokoll).'];
    }
    $pdo = $db->getConnection();
    try {
        if ($db->fetch("SELECT id FROM users WHERE LOWER(email) = LOWER(?)", [$email])) {
            return ['ok' => false, 'error' => 'Zu dieser E-Mail-Adresse gibt es schon ein Konto.'];
        }
        $userId = uniqid('USER_');
        $pdo->beginTransaction();
        $db->execute(
            "INSERT INTO users (id, email, hashed_password, first_name, last_name, role, email_verified, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 1, NOW(), NOW())",
            [$userId, $email, password_hash($password, PASSWORD_DEFAULT), $first, $last, $role]
        );
        if ($customer['type'] !== null || $partial) {
            $db->execute(
                "INSERT INTO user_billing_addresses (user_id, street, zip, city, country, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, NOW(), NOW())",
                [$userId, $address['street'], $address['zip'], $address['city'], $address['country']]
            );
        }
        if ($customer['type'] !== null) {
            customerTypeSave($userId, $customer['type'], $customer['company'], $customer['vat_id']);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('adminCreateUser: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Das Konto konnte nicht angelegt werden.'];
    }

    $details = ['role' => $role, 'customer_type' => $customer['type']];
    securityLog('log', $userId, 'account_created_by_admin', ['by_admin' => $adminId] + $details);
    securityLog('log', $adminId, 'admin_created_account', ['target_user' => $userId] + $details);

    $haben = null;
    if (!empty($input['haben'])) {
        $haben = 'failed';
        try {
            if (!habenConfigured()) {
                $haben = 'off';
            } elseif (habenEnsureUserContact($userId) !== null) {
                $haben = 'created';
            }
        } catch (Throwable $e) {
            error_log('adminCreateUser: Haben-Kontakt fehlgeschlagen: ' . $e->getMessage());
        }
    }

    return ['ok' => true, 'id' => $userId, 'email' => $email, 'password' => $generated ? $password : null, 'haben' => $haben];
}

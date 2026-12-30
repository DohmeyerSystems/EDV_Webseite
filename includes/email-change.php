<?php
/**
 * E-Mail-Adresse eines Kontos ändern. Die neue Adresse gilt erst, wenn der Link aus der Mail an sie geöffnet wurde:
 * An der Adresse hängen Gast-Anfragen (claimGuestOrders), manuelle Rechnungen, HostDesk-Abos und Verträge. Ohne
 * Bestätigung könnte jemand eine fremde Adresse eintragen und deren Daten sehen.
 *
 * Gespeichert wird nur der SHA-256 des Tokens; ein Konto hat höchstens einen offenen Wechsel.
 */

const EMAIL_CHANGE_TTL_HOURS = 24;

function emailChangeEnsureTable($db): void
{
    static $done = false;
    if ($done) return;
    $db->execute("CREATE TABLE IF NOT EXISTS email_changes (
        user_id VARCHAR(64) NOT NULL PRIMARY KEY,
        new_email VARCHAR(255) NOT NULL,
        token_hash CHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_email_changes_token (token_hash)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

/** Gehört die Adresse schon einem anderen Konto? */
function emailTakenByOther($db, string $email, $userId): bool
{
    return (bool) $db->fetch("SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id <> ? LIMIT 1", [$email, (string) $userId]);
}

/**
 * Wechsel anlegen (ersetzt einen offenen). Gibt den Token für den Link zurück. Passwort und Eindeutigkeit prüft der Aufrufer
 * mit emailChangeCheck.
 */
function emailChangeCreate($db, $userId, string $newEmail): string
{
    emailChangeEnsureTable($db);
    $token = bin2hex(random_bytes(32));
    $db->execute("REPLACE INTO email_changes (user_id, new_email, token_hash, expires_at, created_at)
                  VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL " . EMAIL_CHANGE_TTL_HOURS . " HOUR), NOW())",
        [(string) $userId, $newEmail, hash('sha256', $token)]);
    return $token;
}

/** Offener Wechsel eines Kontos (für den Hinweis im Profil) oder null */
function emailChangePending($db, $userId): ?array
{
    try {
        emailChangeEnsureTable($db);
        return $db->fetch("SELECT new_email, expires_at FROM email_changes WHERE user_id = ? AND expires_at > NOW()", [(string) $userId]) ?: null;
    } catch (Throwable $e) {
        error_log('E-Mail-Wechsel: ' . $e->getMessage());
        return null;
    }
}

/**
 * Darf das Konto auf $newEmail wechseln? null = ja, sonst ein Fehlerschlüssel:
 * 'password' (falsches Passwort), 'taken' (andere Konten), 'same' (keine Änderung).
 */
function emailChangeCheck($db, array $user, string $newEmail, string $password): ?string
{
    if (strcasecmp(trim((string) $user['email']), $newEmail) === 0) return 'same';
    $hash = $db->fetch("SELECT hashed_password FROM users WHERE id = ?", [(string) $user['id']])['hashed_password'] ?? '';
    if ($password === '' || !$hash || !password_verify($password, $hash)) return 'password';
    if (emailTakenByOther($db, $newEmail, $user['id'])) return 'taken';
    return null;
}

/**
 * Link aus der Mail einlösen. ['ok' => true, 'user_id', 'old_email', 'new_email'] oder ['ok' => false, 'error' => 'invalid'|'taken'].
 */
function emailChangeConfirm($db, string $token): array
{
    if (!preg_match('/^[0-9a-f]{64}$/', $token)) return ['ok' => false, 'error' => 'invalid'];
    emailChangeEnsureTable($db);
    // Ohne JOIN: die Tabelle ist neu, users kann eine andere Kollation haben
    $row = $db->fetch("SELECT user_id, new_email FROM email_changes WHERE token_hash = ? AND expires_at > NOW()", [hash('sha256', $token)]);
    $old = $row ? $db->fetch("SELECT email FROM users WHERE id = ?", [$row['user_id']]) : null;
    if (!$row || !$old) return ['ok' => false, 'error' => 'invalid'];
    $row['old_email'] = $old['email'];
    if (emailTakenByOther($db, $row['new_email'], $row['user_id'])) {
        $db->execute("DELETE FROM email_changes WHERE user_id = ?", [$row['user_id']]);
        return ['ok' => false, 'error' => 'taken'];
    }
    $db->execute("UPDATE users SET email = ?, email_verified = 1 WHERE id = ?", [$row['new_email'], $row['user_id']]);
    $db->execute("DELETE FROM email_changes WHERE user_id = ?", [$row['user_id']]);
    return ['ok' => true, 'user_id' => $row['user_id'], 'old_email' => $row['old_email'], 'new_email' => $row['new_email']];
}

/** Mails zum Wechsel: Link an die neue Adresse, Hinweis an die alte (falls jemand anderes den Wechsel angestoßen hat) */
function emailChangeSendMails($db, array $user, string $newEmail, string $token): bool
{
    require_once __DIR__ . '/EmailService.php';
    $mail = new EmailService($db->getPDO());
    $name = htmlspecialchars(trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: 'Kundin oder Kunde');
    $link = SITE_URL . '/email-bestaetigen?token=' . $token;
    $box  = '<div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 24px; color: #1f2937;">';
    $end  = '<p style="color: #666; font-size: 14px; margin-top: 32px;">Mit freundlichen Grüßen<br>Phil Dohmeyer · Dohmeyer Systems</p></div>';

    $confirm = $box . '<p>Hallo ' . $name . ',</p>'
        . '<p>Sie möchten die E-Mail-Adresse Ihres Kundenkontos bei Dohmeyer Systems auf diese Adresse ändern. Bitte bestätigen Sie das mit dem Link:</p>'
        . '<p><a href="' . htmlspecialchars($link) . '" style="display:inline-block;background:#0f1f3d;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;">E-Mail-Adresse bestätigen</a></p>'
        . '<p style="font-size:14px;color:#666">Der Link gilt ' . EMAIL_CHANGE_TTL_HOURS . ' Stunden. Haben Sie das nicht veranlasst, ignorieren Sie diese Mail; dann bleibt alles, wie es ist.</p>'
        . $end;
    $ok = $mail->sendCustomerEmail($user['id'], $newEmail, 'Neue E-Mail-Adresse bestätigen', $confirm, 'email_change');

    $notice = $box . '<p>Hallo ' . $name . ',</p>'
        . '<p>Für Ihr Kundenkonto wurde ein Wechsel der E-Mail-Adresse auf <strong>' . htmlspecialchars($newEmail) . '</strong> angefordert. '
        . 'Er gilt erst, wenn der Link an die neue Adresse bestätigt wird.</p>'
        . '<p>Waren Sie das nicht, ändern Sie bitte Ihr Passwort und schreiben Sie mir an ' . htmlspecialchars(SITE_EMAIL) . '.</p>'
        . $end;
    $mail->sendCustomerEmail($user['id'], (string) $user['email'], 'Änderung Ihrer E-Mail-Adresse angefordert', $notice, 'email_change_notice');
    return (bool) $ok;
}

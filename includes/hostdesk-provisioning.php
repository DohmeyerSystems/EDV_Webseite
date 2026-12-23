<?php
/**
 * HostDesk nach der Freigabe: Meldungen an mich (Mail an ADMIN_EMAIL, Discord) und Mails an den Kunden.
 *
 * Ablauf: Anfrage → Freigabe im Admin (Zahlungslink) → Zahlung über Stripe (Lizenz, Rechnung, Bestätigung, Meldung an mich)
 * → die Instanz wird auf Plesk angelegt (includes/hostdesk-instance.php; DNS-Anleitung, dann Zugangs-Mail) oder, wenn das
 * nicht geht, stelle ich sie von Hand bereit und trage Adresse und Installationscode unter Admin → Lizenzen → HostDesk ein.
 * Kündigung und Abo-Ende melden sich ebenfalls bei mir, weil die Instanz dann abgeschaltet werden muss.
 *
 * Die Mail-Vorlagen sind reine Funktionen (Betreff und HTML), damit sie sich ohne Versand prüfen lassen.
 */
require_once __DIR__ . '/products.php';   // hostdeskPackage()

/** So viele Stunden nach der Zahlung bekommt der Kunde Adresse und Installationscode (steht auf der Seite und in den Mails) */
const HOSTDESK_PROVISION_HOURS = 24;

// ── Meldungen an mich ─────────────────────────────────────────────────────────

/**
 * Mail an ADMIN_EMAIL und, wenn eingerichtet, eine Discord-Meldung.
 * $rows: Bezeichnung => Wert (Klartext); $hint: was zu tun ist; $replyTo: [E-Mail, Name] für „Antworten“.
 */
function hostdeskNotifyAdmin(string $subject, string $title, array $rows, string $hint, ?array $replyTo = null): void
{
    $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $to = defined('ADMIN_EMAIL') ? ADMIN_EMAIL : SITE_EMAIL;
    try {
        $mail = hostdeskMailer();
        $mail->addAddress($to);
        if ($replyTo) {
            $mail->addReplyTo($replyTo[0], $replyTo[1] ?? '');
        }
        $mail->Subject = $subject;
        $body = '';
        foreach ($rows as $label => $value) {
            $body .= '<tr><td style="vertical-align:top;"><strong>' . $h($label) . ':</strong></td><td>' . nl2br($h($value)) . '</td></tr>';
        }
        $mail->Body = '<h2 style="font-family:sans-serif;">' . $h($title) . '</h2>'
            . '<table cellpadding="8" style="border-collapse:collapse;font-family:sans-serif;font-size:14px;">' . $body . '</table>'
            . '<p style="font-family:sans-serif;font-size:14px;">' . $h($hint) . '</p>'
            . '<p style="font-family:sans-serif;font-size:13px;"><a href="' . $h(SITE_URL . '/admin/licenses?tab=hostdesk') . '">Admin → Lizenzen → HostDesk</a></p>';
        $mail->AltBody = $title . "\n\n" . implode("\n", array_map(fn($k, $v) => "$k: $v", array_keys($rows), $rows)) . "\n\n" . $hint;
        $mail->send();
    } catch (\Exception $e) {
        error_log('[HostDesk] Meldung per Mail fehlgeschlagen (' . $title . '): ' . $e->getMessage());
    }

    try {
        require_once __DIR__ . '/DiscordService.php';
        $discord = new DiscordService();
        if (!$discord->isConfigured()) {
            return;
        }
        $fields = [];
        foreach ($rows as $label => $value) {
            $fields[] = ['name' => (string) $label, 'value' => mb_substr((string) $value, 0, 1000) ?: '–', 'inline' => mb_strlen((string) $value) < 40];
        }
        $discord->sendMessage('', [[
            'title' => $title, 'description' => mb_substr($hint, 0, 1000), 'color' => 0xC9A227, 'fields' => $fields,
            'url' => SITE_URL . '/admin/licenses?tab=hostdesk', 'footer' => ['text' => 'HostDesk · Dohmeyer Systems'], 'timestamp' => date('c'),
        ]]);
    } catch (\Throwable $e) {
        error_log('[HostDesk] Discord-Meldung fehlgeschlagen (' . $title . '): ' . $e->getMessage());
    }
}

/**
 * Erste Zahlung eingegangen. $manualReason: null, wenn die Instanz automatisch angelegt wird (includes/hostdesk-instance.php),
 * sonst der Grund, warum ich sie von Hand bereitstellen muss.
 */
function hostdeskNotifyPaid(array $sub, ?string $licenseKey, ?string $statusKey, $userId, ?string $manualReason = 'Automatik nicht genutzt.'): void
{
    $package = hostdeskPackage($sub['package'] ?? null);
    $rows = ['Paket' => $package['label'], 'Domain' => $sub['domain'], 'Kunde' => trim($sub['name'] . ($sub['company'] ? ' (' . $sub['company'] . ')' : '')),
             'E-Mail' => $sub['email'], 'Lizenzschlüssel' => $licenseKey ?: 'nicht angelegt, bitte prüfen', 'Abo' => '#' . $sub['id']];
    if ($manualReason === null) {
        $subject = 'HostDesk bezahlt, Instanz wird angelegt: ' . $sub['domain'];
        $title   = 'HostDesk bezahlt: Instanz wird automatisch angelegt';
        $hint    = 'Die Instanz wird jetzt auf Plesk angelegt. Danach bekommt der Kunde die DNS-Anleitung bzw. die Zugangsdaten. '
                 . 'Sie bekommen eine Meldung, wenn sie bereit ist oder ein Schritt scheitert.';
    } else {
        $subject = 'HostDesk bezahlt, bitte bereitstellen: ' . $sub['domain'];
        $title   = 'HostDesk bezahlt: Instanz bereitstellen';
        $rows['Automatik'] = $manualReason;
        $hint    = 'Bitte die Instanz bereitstellen und Adresse und Installationscode beim Abo eintragen. Der Kunde erwartet die Zugangsdaten innerhalb von '
                 . HOSTDESK_PROVISION_HOURS . ' Stunden.';
    }
    if ($package['key'] === 'bundle') {
        $rows['Statusseite'] = $statusKey ?: 'Lizenz nicht angelegt, bitte prüfen';
        if (!$userId) {
            $hint .= ' Der Kunde hat kein Kundenkonto: Die Lizenz der Statusseite kann er erst im Kundenbereich binden, wenn ich sie seinem Konto zuordne.';
        }
    }
    hostdeskNotifyAdmin($subject, $title, $rows, $hint, [$sub['email'], $sub['name']]);
}

/** Kündigung zum Periodenende vorgemerkt ($cancelled = true) oder zurückgenommen */
function hostdeskNotifyCancellation(array $sub, bool $cancelled, ?int $periodEnd): void
{
    $end = $periodEnd ? date('d.m.Y', $periodEnd) : ($sub['current_period_end'] ? date('d.m.Y', strtotime($sub['current_period_end'])) : 'Ende der Laufzeit');
    $rows = ['Domain' => $sub['domain'], 'Kunde' => $sub['name'], 'E-Mail' => $sub['email'], 'Instanz' => $sub['instance_url'] ?: 'noch nicht bereitgestellt',
             'Abo' => '#' . $sub['id']];
    if ($cancelled) {
        hostdeskNotifyAdmin('HostDesk gekündigt zum ' . $end . ': ' . $sub['domain'], 'HostDesk gekündigt zum ' . $end, $rows,
            'Die Instanz läuft bis dahin weiter. Wenn das Abo endet, kommt eine zweite Meldung.');
    } else {
        hostdeskNotifyAdmin('HostDesk-Kündigung zurückgenommen: ' . $sub['domain'], 'HostDesk-Kündigung zurückgenommen', $rows,
            'Das Abo läuft weiter, die Instanz bleibt.');
    }
}

/** Das Abo ist beendet (Kündigung oder erfolglose Abbuchungen): Instanz abschalten */
function hostdeskNotifyEnded(array $sub): void
{
    $rows = ['Domain' => $sub['domain'], 'Kunde' => $sub['name'], 'E-Mail' => $sub['email'], 'Instanz' => $sub['instance_url'] ?: 'nicht bereitgestellt',
             'Lizenz' => $sub['license_key'] ?: '–', 'Abo' => '#' . $sub['id']];
    if (!empty($sub['plesk_domain_id'])) {
        $rows['Plesk-Abo'] = '#' . $sub['plesk_domain_id'] . ' (automatisch angelegt)';
    }
    hostdeskNotifyAdmin('HostDesk beendet, Instanz abschalten: ' . $sub['domain'], 'HostDesk beendet: Instanz abschalten', $rows,
        'Die Lizenz läuft zum Ende der bezahlten Zeit aus. Bitte die Instanz danach abschalten und die Daten nach Ihren Fristen löschen.');
}

// ── Mails an den Kunden ───────────────────────────────────────────────────────

/** Mail über EmailService (protokolliert in email_notifications) */
function hostdeskSendCustomerMail(array $sub, array $message, string $type): bool
{
    require_once __DIR__ . '/EmailService.php';
    $service = new EmailService(getDB()->getConnection());
    return $service->sendCustomerEmail($sub['user_id'] ?? null, $sub['email'], $message['subject'], $message['html'], $type);
}

/** Freigabe: Link zum Einrichten des Monatsabos */
function hostdeskPaymentLinkMail(array $sub, ?string $checkoutUrl): array
{
    $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $package = hostdeskPackage($sub['package'] ?? null);
    $price = hostdeskEuro($package['price']);
    $action = $checkoutUrl
        ? hostdeskMailButton($checkoutUrl, 'Abo einrichten: ' . $price . ' im Monat')
          . '<p style="font-size:14px;color:#666;">Bezahlt wird über Stripe. Der Link bleibt gültig, Sie können ihn auch später öffnen.</p>'
        : '<p><strong>Den Zahlungslink konnte ich gerade nicht erstellen.</strong> Ich schicke ihn Ihnen in Kürze.</p>';
    $html = '<p>Hallo ' . $h($sub['name']) . ',</p>'
        . '<p>danke für Ihre Anfrage. Ich habe sie geprüft und freigegeben: <strong>' . $h($package['label']) . '</strong> für '
        . '<strong>' . $h($sub['domain']) . '</strong>, ' . $price . ' im Monat, ' . $h(priceTaxNote(true)) . '.</p>'
        . $action
        . '<p style="margin-top:24px;"><strong>Wie es weitergeht</strong></p>'
        . '<ol style="padding-left:20px;">'
        . '<li>Nach der Zahlung bekommen Sie eine Bestätigung mit Rechnungsnummer und Lizenzschlüssel.</li>'
        . '<li>Ich stelle Ihre HostDesk-Instanz bereit und schicke Ihnen innerhalb von ' . HOSTDESK_PROVISION_HOURS . ' Stunden Adresse und Installationscode.</li>'
        . '<li>Sie richten HostDesk im Browser ein: Firma, Admin-Konto, fertig.</li>'
        . '</ol>'
        . '<p>Das Abo ist monatlich kündbar: über <a href="' . SITE_URL . '/kuendigen">„Verträge hier kündigen“</a> oder per E-Mail an ' . $h(SITE_EMAIL) . '.</p>'
        . '<p>Es gelten die <a href="' . SITE_URL . '/agb">AGB</a>; was der Betrieb Ihrer Instanz umfasst, steht unter <a href="' . SITE_URL . '/hostdesk#betrieb">So betreibe ich Ihre Instanz</a>. '
        . 'Da Sie in HostDesk Daten Ihrer Kunden speichern, schicke ich Ihnen einen Vertrag zur Auftragsverarbeitung; bitte schicken Sie ihn unterschrieben zurück, bevor Sie echte Kundendaten eintragen.</p>';
    return ['subject' => 'Ihre HostDesk-Anfrage ist freigegeben: Abo einrichten', 'html' => hostdeskMailLayout($html)];
}

/** Zahlung eingegangen: erste Zahlung (mit Lizenzschlüssel und Hinweis auf die Bereitstellung) oder Verlängerung */
function hostdeskPaidMail(array $sub, bool $isFirst, ?string $licenseKey, ?string $statusKey, float $amount, string $nextBilling,
                          ?string $invoiceNumber, $userId): array
{
    $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $package = hostdeskPackage($sub['package'] ?? null);
    $rows = ['Paket' => $package['label'] . ' (monatlich)', 'Domain' => $sub['domain'], 'Betrag' => hostdeskEuro($amount) . ' bezahlt',
             'Nächste Abbuchung' => date('d.m.Y', strtotime($nextBilling))];
    if ($invoiceNumber) {
        $rows['Rechnungsnummer'] = $invoiceNumber;
    }
    $table = '<table cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:14px;margin:20px 0;">';
    foreach ($rows as $label => $value) {
        $table .= '<tr><td style="padding:8px 0;color:#666;width:170px;border-top:1px solid #e5e7eb;">' . $h($label) . '</td>'
                . '<td style="padding:8px 0;border-top:1px solid #e5e7eb;">' . $h($value) . '</td></tr>';
    }
    $table .= '</table>';
    $invoices = $userId
        ? '<p>Die Rechnung finden Sie im Kundenbereich: <a href="' . $h(SITE_URL . '/dashboard/invoices') . '">' . $h(SITE_URL . '/dashboard/invoices') . '</a></p>'
        : '';

    if (!$isFirst) {
        $html = '<p>Hallo ' . $h($sub['name']) . ',</p>'
            . '<p>Ihre monatliche Zahlung für HostDesk ist eingegangen, vielen Dank. Ihre Lizenz läuft weiter.</p>'
            . $table . $invoices;
        return ['subject' => 'Zahlung erhalten: HostDesk für ' . $sub['domain'], 'html' => hostdeskMailLayout($html)];
    }

    $next = '<div style="background:#f4f1ea;border-radius:8px;padding:16px 20px;margin:20px 0;">'
        . '<p style="margin:0 0 6px;"><strong>Wie es weitergeht</strong></p>'
        . '<p style="margin:0;">Ich stelle jetzt Ihre HostDesk-Instanz unter ' . $h($sub['domain']) . ' bereit. Zeigt die Domain noch nicht auf '
        . 'meinen Server, bekommen Sie vorher eine kurze Anleitung für den DNS-Eintrag. Danach, spätestens innerhalb von '
        . HOSTDESK_PROVISION_HOURS . ' Stunden nach der Umstellung, kommt eine E-Mail mit der Adresse Ihres Panels und dem Installationscode.</p></div>';
    $keys = $licenseKey
        ? '<p style="margin-bottom:4px;">Ihr Lizenzschlüssel für Ihre Unterlagen:</p>' . hostdeskMailCode($licenseKey)
        : '';
    if ($statusKey) {
        $keys .= '<p style="margin-bottom:4px;">Lizenzschlüssel Ihrer Statusseite:</p>' . hostdeskMailCode($statusKey)
            . '<p>Die Statusseite läuft auf Ihrem eigenen Webspace. Die Software laden Sie im Kundenbereich unter „Lizenzen“ herunter, dort tragen Sie auch '
            . 'die Domain ein, unter der sie läuft.'
            . ($userId ? '' : ' Dafür brauchen Sie ein Kundenkonto: Legen Sie es mit dieser E-Mail-Adresse an (' . $h(SITE_URL . '/register')
                . '), ich ordne Ihnen die Lizenz dann zu.')
            . '</p>';
    }
    $html = '<p>Hallo ' . $h($sub['name']) . ',</p>'
        . '<p>Ihre Zahlung für <strong>' . $h($package['label']) . '</strong> ist eingegangen, vielen Dank.</p>'
        . $next . $keys . $table . $invoices;
    return ['subject' => 'Zahlung erhalten: ' . $package['label'] . ' für ' . $sub['domain'], 'html' => hostdeskMailLayout($html)];
}

/**
 * Instanz bereitgestellt: Adresse, Installationscode und die ersten Schritte.
 * $sub['db'] (automatische Bereitstellung): host, name, user, password der Datenbank, die der Assistent abfragt.
 */
function hostdeskAccessMail(array $sub): array
{
    $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $note = trim((string) ($sub['provision_note'] ?? ''));
    $db = $sub['db'] ?? null;
    $dbBlock = '';
    if ($db && !empty($db['name'])) {
        $dbBlock = '<p style="margin-bottom:4px;">Datenbank (fragt der Assistent ab, Typ MySQL):</p>'
            . hostdeskMailTable(['Server' => $db['host'] ?: 'localhost', 'Datenbankname' => $db['name'], 'Benutzer' => $db['user'],
                                 'Passwort' => $db['password'] ?: 'bitte bei mir erfragen']);
    }
    $html = '<p>Hallo ' . $h($sub['name']) . ',</p>'
        . '<p>Ihre HostDesk-Instanz ist eingerichtet. Hier sind Ihre Zugangsdaten:</p>'
        . '<p style="margin-bottom:4px;">Adresse Ihres Panels:</p>'
        . '<p style="margin-top:0;font-size:16px;"><a href="' . $h($sub['instance_url']) . '">' . $h($sub['instance_url']) . '</a></p>'
        . '<p style="margin-bottom:4px;">Installationscode:</p>' . hostdeskMailCode($sub['install_code'])
        . $dbBlock
        . ($note !== '' ? '<div style="background:#f4f1ea;border-radius:8px;padding:16px 20px;margin:20px 0;">' . nl2br($h($note)) . '</div>' : '')
        . '<p style="margin-top:24px;"><strong>So geht es weiter</strong></p>'
        . '<ol style="padding-left:20px;">'
        . '<li>Öffnen Sie die Adresse. Der Einrichtungsassistent fragt nach dem Installationscode.</li>'
        . ($dbBlock !== '' ? '<li>Tragen Sie die Datenbank von oben ein und lassen Sie „Aufträge über den Cronjob abarbeiten“ angehakt; den Cronjob richte ich ein.</li>' : '')
        . '<li>Legen Sie Ihre Firma und Ihr Admin-Konto an.</li>'
        . '<li>Verbinden Sie im Adminbereich Proxmox, Plesk und Ihre Zahlungsanbieter. Die Proxmox-Prüfung zeigt, ob alles stimmt.</li>'
        . '</ol>'
        . '<p>Bei der Anbindung helfe ich gern. Schreiben Sie mir an <a href="mailto:' . $h(SITE_EMAIL) . '">' . $h(SITE_EMAIL) . '</a>.</p>'
        . '<p style="font-size:14px;color:#666;">Bitte bewahren Sie Installationscode' . ($dbBlock !== '' ? ' und Datenbank-Passwort' : '')
        . ' sicher auf und geben Sie sie nicht weiter.</p>';
    return ['subject' => 'Ihr HostDesk ist bereit: ' . (parse_url($sub['instance_url'], PHP_URL_HOST) ?: $sub['domain']), 'html' => hostdeskMailLayout($html)];
}

/** Automatische Bereitstellung: die Domain zeigt noch nicht auf den Plesk-Server */
function hostdeskDnsMail(array $sub, string $ip): array
{
    $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $domain = $sub['domain'];
    $labels = explode('.', $domain);
    $name = count($labels) > 2 ? implode('.', array_slice($labels, 0, -2)) : '@';
    $html = '<p>Hallo ' . $h($sub['name']) . ',</p>'
        . '<p>Ihre HostDesk-Instanz für <strong>' . $h($domain) . '</strong> ist vorbereitet. Damit die Adresse auf Ihr Panel zeigt, '
        . 'tragen Sie bitte bei Ihrem Domain-Anbieter diesen DNS-Eintrag ein:</p>'
        . hostdeskMailTable(['Typ' => 'A', 'Name' => $name . ' (bei manchen Anbietern: ' . $domain . ')', 'Wert' => $ip])
        . '<p>Gibt es für ' . $h($domain) . ' schon einen A- oder AAAA-Eintrag, ersetzen bzw. löschen Sie ihn.'
        . ($name === '@' ? ' Steht unter dieser Adresse heute Ihre Website, nehmen Sie besser eine Subdomain wie panel.' . $h($domain)
            . ' und schreiben Sie mir kurz.' : '')
        . '</p>'
        . '<p>Sobald der Eintrag wirkt (meist nach wenigen Minuten, selten bis zu 24 Stunden), richte ich das SSL-Zertifikat ein, und Sie bekommen '
        . 'die Zugangsdaten automatisch per E-Mail. Sie müssen sonst nichts tun.</p>'
        . '<p>Fragen? Schreiben Sie mir an <a href="mailto:' . $h(SITE_EMAIL) . '">' . $h(SITE_EMAIL) . '</a>.</p>';
    return ['subject' => 'Bitte DNS-Eintrag setzen: ' . $domain, 'html' => hostdeskMailLayout($html)];
}

// ── Bereitstellung im Admin ───────────────────────────────────────────────────

/**
 * Eingaben aus dem Formular „Zugang eintragen“ prüfen.
 * @return array{0: array<string,string>, 1: array{instance_url: string, install_code: string, provision_note: string}} Fehler je Feld, bereinigte Werte
 */
function hostdeskValidateAccess(array $post): array
{
    $url  = trim((string) ($post['instance_url'] ?? ''));
    $code = trim((string) ($post['install_code'] ?? ''));
    $note = trim((string) ($post['provision_note'] ?? ''));
    if ($url !== '' && !preg_match('~^https?://~i', $url)) {
        $url = 'https://' . $url;
    }
    $errors = [];
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true) || !parse_url($url, PHP_URL_HOST)) {
        $errors['instance_url'] = 'Bitte die vollständige Adresse der Instanz eintragen, zum Beispiel https://panel.firma.de.';
    }
    if ($code === '') {
        $errors['install_code'] = 'Bitte den Installationscode eintragen.';
    } elseif (mb_strlen($code) > 255) {
        $errors['install_code'] = 'Der Installationscode darf höchstens 255 Zeichen lang sein.';
    }
    if (mb_strlen($note) > 2000) {
        $errors['provision_note'] = 'Der Hinweis darf höchstens 2000 Zeichen lang sein.';
    }
    return [$errors, ['instance_url' => rtrim($url, '/'), 'install_code' => $code, 'provision_note' => $note]];
}

// ── Bausteine ─────────────────────────────────────────────────────────────────

function hostdeskEuro(float $amount): string
{
    return number_format($amount, 2, ',', '.') . ' €';
}

/** Rahmen wie die übrigen Kundenmails aus includes/EmailService.php */
function hostdeskMailLayout(string $inner): string
{
    return '<div style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">'
        . $inner
        . '<p style="color: #666; font-size: 14px; margin-top: 32px;">Mit freundlichen Grüßen<br>Phil Dohmeyer · Dohmeyer Systems</p>'
        . '</div>';
}

/** Zweispaltige Tabelle wie in der Zahlungsbestätigung */
function hostdeskMailTable(array $rows): string
{
    $html = '<table cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:14px;margin:8px 0 20px;">';
    foreach ($rows as $label => $value) {
        $html .= '<tr><td style="padding:8px 0;color:#666;width:170px;border-top:1px solid #e5e7eb;">' . htmlspecialchars((string) $label, ENT_QUOTES, 'UTF-8') . '</td>'
               . '<td style="padding:8px 0;border-top:1px solid #e5e7eb;font-family:monospace;word-break:break-all;">'
               . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '</td></tr>';
    }
    return $html . '</table>';
}

function hostdeskMailCode(string $value): string
{
    return '<p style="font-family: monospace; font-size: 18px; letter-spacing: .08em; padding: 12px 16px; background: #f4f1ea; border-radius: 8px; '
        . 'text-align: center; margin-top: 0; word-break: break-all;">' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</p>';
}

function hostdeskMailButton(string $url, string $label): string
{
    return '<p style="text-align:center;margin:28px 0;"><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;'
        . 'background:#2563eb;color:#ffffff;text-decoration:none;padding:12px 28px;border-radius:8px;font-weight:700;">'
        . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a></p>';
}

/** PHPMailer mit den SMTP-Daten aus config/config.php (für Meldungen mit Reply-To) */
function hostdeskMailer(): \PHPMailer\PHPMailer\PHPMailer
{
    require_once __DIR__ . '/PHPMailer/Exception.php';
    require_once __DIR__ . '/PHPMailer/PHPMailer.php';
    require_once __DIR__ . '/PHPMailer/SMTP.php';
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USERNAME;
    $mail->Password   = SMTP_PASSWORD;
    $mail->SMTPSecure = ['ssl' => \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS, 'tls' => \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS][SMTP_ENCRYPTION] ?? '';
    $mail->Port       = SMTP_PORT;
    $mail->CharSet    = 'UTF-8';
    $mail->setFrom(SMTP_USERNAME, SITE_NAME);
    $mail->isHTML(true);
    return $mail;
}

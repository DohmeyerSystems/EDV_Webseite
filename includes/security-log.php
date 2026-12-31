<?php
/**
 * Sicherheitsprotokoll im Kundenbereich: Einträge laden und als Listenzeile ausgeben.
 * Geschrieben wird über securityLog() in functions.php.
 */

/** Einträge (mit IP-Adressen) bleiben so lange; cron/security-log-cleanup.php löscht ältere täglich */
const SECURITY_LOG_RETENTION_DAYS = 90;

/** Die neuesten Einträge des Kontos; ohne Tabelle oder bei einem Fehler eine leere Liste */
function securityLogEntries($db, string $userId, int $limit = 50): array {
    try {
        // Auch ohne laufenden Cronjob nichts zeigen, was älter als die Frist ist
        return $db->fetchAll(
            "SELECT action, ip_address, details, created_at FROM security_logs
             WHERE user_id = ? AND created_at >= NOW() - INTERVAL " . SECURITY_LOG_RETENTION_DAYS . " DAY
             ORDER BY created_at DESC LIMIT " . max(1, $limit),
            [$userId]
        );
    } catch (\Throwable $e) {
        error_log('Sicherheitsprotokoll laden: ' . $e->getMessage());
        return [];
    }
}

/** Löscht alle Einträge, die älter als die Frist sind; gibt die Anzahl zurück */
function securityLogPrune($db): int {
    $stmt = $db->getPDO()->prepare("DELETE FROM security_logs WHERE created_at < NOW() - INTERVAL " . SECURITY_LOG_RETENTION_DAYS . " DAY");
    $stmt->execute();
    return $stmt->rowCount();
}

/** Beschriftung und Icon je Ereignis; $warn hebt Einträge hervor, die der Kunde prüfen sollte */
function securityLogAction(string $action): array {
    $map = [
        'login'               => ['Anmeldung', 'fa-right-to-bracket', false],
        'logout'              => ['Abmeldung', 'fa-right-from-bracket', false],
        'failed_login'        => ['Anmeldung fehlgeschlagen', 'fa-triangle-exclamation', true],
        'password_change'     => ['Passwort geändert', 'fa-key', false],
        '2fa_enabled'         => ['Zwei-Faktor-Anmeldung eingeschaltet', 'fa-shield-halved', false],
        '2fa_disabled'        => ['Zwei-Faktor-Anmeldung ausgeschaltet', 'fa-shield-halved', true],
        'profile_update'      => ['Kontaktdaten geändert', 'fa-user-pen', false],
        'order_placed'        => ['Anfrage gesendet', 'fa-paper-plane', false],
        'suspicious_activity' => ['Ungewöhnliche Aktivität', 'fa-circle-exclamation', true],
        'email_changed'       => ['E-Mail-Adresse geändert', 'fa-envelope', true],
        'admin_impersonation' => ['Support hat sich in Ihrem Konto angemeldet', 'fa-user-shield', true],
        'admin_impersonation_start' => ['Als Kunde angemeldet', 'fa-user-shield', false],
        'admin_impersonation_end'   => ['Kundenansicht beendet', 'fa-user-shield', false],
        'admin_2fa_reset'     => ['Zwei-Faktor-Anmeldung vom Support zurückgesetzt', 'fa-shield-halved', true],
        'role_change'         => ['Rolle geändert', 'fa-user-gear', true],
        'sessions_revoked'    => ['Andere Sitzungen abgemeldet', 'fa-right-from-bracket', false],
        'account_created_by_admin' => ['Konto vom Support angelegt', 'fa-user-plus', false],
        'admin_created_account'    => ['Konto für jemand anderen angelegt', 'fa-user-plus', false],
    ];
    [$label, $icon, $warn] = $map[$action] ?? ['Ereignis', 'fa-circle-info', false];
    return ['label' => $label, 'icon' => $icon, 'warn' => $warn];
}

/** Eine Zeile der Liste: Ereignis, Zeit, Browser und IP-Adresse */
function securityLogRow(array $entry, bool $withHint = false): string {
    $a = securityLogAction((string) $entry['action']);
    $details = json_decode((string) ($entry['details'] ?? ''), true) ?: [];
    $time = strtotime((string) $entry['created_at']);
    $meta = array_filter([
        $time ? date('d.m.Y, H:i', $time) . ' Uhr' : null,
        $details['browser'] ?? null,
        !empty($entry['ip_address']) ? 'IP ' . $entry['ip_address'] : null,
    ]);
    $tone = $a['warn'] ? 'var(--ds-danger)' : 'var(--ds-navy-800)';
    $bg = $a['warn'] ? 'var(--ds-danger-bg)' : 'var(--ds-navy-tint)';

    $html = '<li class="flex items-start gap-3 py-3" style="border-color:var(--ds-border)">'
        . '<span class="w-9 h-9 shrink-0 rounded-full grid place-items-center" style="background:' . $bg . ';color:' . $tone . '" aria-hidden="true"><i class="fas ' . $a['icon'] . ' text-sm"></i></span>'
        . '<div class="min-w-0">'
        . '<p class="font-semibold text-[15px]"' . ($a['warn'] ? ' style="color:var(--ds-danger)"' : '') . '>' . htmlspecialchars($a['label']) . '</p>'
        . '<p class="text-[13px] tabular-nums mt-0.5" style="color:var(--ds-muted)">' . htmlspecialchars(implode(' · ', $meta)) . '</p>';
    if ($withHint && $a['warn']) {
        $html .= '<p class="text-[13px] mt-1" style="color:var(--ds-muted)">Waren Sie das nicht? <a href="/dashboard/profile" class="underline" style="color:var(--ds-ink)">Ändern Sie Ihr Passwort</a>.</p>';
    }
    return $html . '</div></li>';
}

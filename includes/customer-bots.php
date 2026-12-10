<?php
/**
 * Discord-Bots im Kundenbereich: Sperre bei offener Zahlung, Status und Sprache, gemeinsam für Liste und Verwaltung
 */

/**
 * Tage, seit die Zahlung offen ist; ab einem Tag sperrt auch api/discord-bot-action.php
 */
function botDaysOverdue(?string $nextBillingDate): int
{
    if (!$nextBillingDate) {
        return 0;
    }
    $days = (int) floor((time() - strtotime($nextBillingDate)) / 86400);
    return max(0, $days);
}

/** Live-Status aus Pterodactyl → [Text, ds-status-Modifier]; dieselbe Tabelle nutzt das Skript der Liste */
function botStatusMap(): array
{
    return [
        'running'   => ['Online', 'ds-status--ok'],
        'starting'  => ['Startet …', 'ds-status--open'],
        'stopping'  => ['Stoppt …', 'ds-status--open'],
        'offline'   => ['Gestoppt', 'ds-status--muted'],
        'suspended' => ['Gesperrt', 'ds-status--danger'],
        'error'     => ['Nicht erreichbar', 'ds-status--warn'],
        'unknown'   => ['Status unbekannt', 'ds-status--muted'],
    ];
}

function botLanguage(?string $language): string
{
    return ['nodejs' => 'Node.js', 'python' => 'Python', 'java' => 'Java'][$language ?? ''] ?? (string) $language;
}

/** Adresse des Panels, leer wenn keins eingerichtet ist (dann zeigt die Seite keine Panel-Links) */
function botPanelUrl(?string $identifier = null): string
{
    $base = rtrim((string) (defined('PTERODACTYL_PANEL_URL') ? PTERODACTYL_PANEL_URL : ''), '/');
    if ($base === '') {
        return '';
    }
    return $identifier ? $base . '/server/' . rawurlencode($identifier) : $base;
}

/** Größe in MB lesbar: ab 1024 MB in GB */
function botSize(int $mb): string
{
    return $mb >= 1024 ? str_replace('.', ',', (string) round($mb / 1024, 1)) . ' GB' : $mb . ' MB';
}

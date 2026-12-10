<?php
/**
 * Domains im Kundenbereich: Status und Kurzzeile, gemeinsam für Liste und Verwaltung
 */

/** Tage, ab denen eine aktive Domain als „läuft bald ab“ gilt */
const DOMAIN_EXPIRY_WARN_DAYS = 30;

/** @return array{0: string, 1: string} Text und ds-status-Modifier */
function domainStatus(array $domain): array
{
    $status = $domain['status'] ?? '';
    if ($status === 'active' && !empty($domain['expires_at'])) {
        $days = (int) floor((strtotime($domain['expires_at']) - time()) / 86400);
        if ($days < 0) {
            return ['Abgelaufen', 'ds-status--danger'];
        }
        if ($days <= DOMAIN_EXPIRY_WARN_DAYS) {
            return ['Läuft am ' . formatDate($domain['expires_at']) . ' ab', 'ds-status--warn'];
        }
    }
    return [
        'pending'          => ['Wird registriert', 'ds-status--open'],
        'processing'       => ['Wird registriert', 'ds-status--open'],
        'transfer_pending' => ['Umzug läuft', 'ds-status--open'],
        'active'           => ['Aktiv', 'ds-status--ok'],
        'expired'          => ['Abgelaufen', 'ds-status--danger'],
        'cancelled'        => ['Storniert', 'ds-status--muted'],
    ][$status] ?? [ucfirst($status), 'ds-status--muted'];
}

/** Kurzzeile unter dem Domainnamen: Art, Laufzeit bzw. Ablaufdatum */
function domainMeta(array $domain): string
{
    $parts = [[
        'register' => 'Registrierung',
        'transfer' => 'Umzug zu mir',
        'renewal'  => 'Verlängerung',
    ][$domain['order_type'] ?? ''] ?? 'Domain'];
    if (!empty($domain['expires_at']) && in_array($domain['status'] ?? '', ['active', 'expired'], true)) {
        $parts[] = 'läuft bis ' . formatDate($domain['expires_at']);
    } elseif (!empty($domain['created_at'])) {
        $parts[] = 'bestellt am ' . formatDate($domain['created_at']);
    }
    return implode(' · ', $parts);
}

<?php
/**
 * Darstellung der Ankündigungs-Banner (Tabelle site_banners), an einer Stelle für die Layouts
 * (pages/components/site-banners.php) und die Vorschau im Admin (pages/admin/banners.php).
 *
 * Info ist eine dunkle Leiste in Marineblau Nacht über der Navigation, mit Champagner-Icon. Warnung, Fehler
 * und Erfolg nutzen die hellen Status-Flächen aus DESIGN.md (Fläche, Linie, Text), damit sie auffallen.
 * Die Farben stehen als --ds-*-Variablen mit Ersatzwert, weil Admin- und PM-Layout ds-theme.css nicht laden.
 */

/** Typ → Font-Awesome-Icon und Name für Screenreader */
const SITE_BANNER_TYPES = [
    'info'    => ['icon' => 'fa-circle-info',          'label' => 'Hinweis'],
    'warning' => ['icon' => 'fa-triangle-exclamation', 'label' => 'Warnung'],
    'alert'   => ['icon' => 'fa-circle-exclamation',   'label' => 'Wichtig'],
    'success' => ['icon' => 'fa-circle-check',         'label' => 'Erledigt'],
];

/** CSS der Banner, einmal je Seite */
function siteBannerStyles(): string
{
    static $done = false;
    if ($done) {
        return '';
    }
    $done = true;
    return <<<'CSS'
<style>
.site-banner { background: var(--ds-navy-950, #060D18); color: var(--ds-nav-text, #DCE3EE); border-bottom: 1px solid var(--ds-line-dark, rgba(255, 255, 255, .10));
    font-size: 14px; line-height: 1.45; font-weight: 500; }
.site-banner__inner { max-width: 1240px; margin: 0 auto; padding-left: clamp(16px, 4vw, 40px); padding-right: clamp(16px, 4vw, 40px);
    display: flex; align-items: flex-start; gap: 12px; padding-top: 12px; padding-bottom: 12px; }
.site-banner__icon { flex-shrink: 0; width: 16px; text-align: center; line-height: inherit; margin-top: 1px; color: var(--ds-gold, #D6B370); }
.site-banner__msg { flex: 1; min-width: 0; margin: 0; }
.site-banner__close { flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center;
    width: 44px; height: 44px; margin: -12px -12px -12px 0; border-radius: 8px; color: var(--ds-muted-dark, #A8B3C5);
    background: transparent; border: 0; cursor: pointer; transition: color 150ms ease, background-color 150ms ease; }
.site-banner__close:focus-visible { outline: 2px solid var(--ds-gold, #D6B370); outline-offset: -4px; }
@media (hover: hover) and (pointer: fine) {
    .site-banner__close:hover { color: #fff; background: var(--ds-line-dark, rgba(255, 255, 255, .10)); }
}
.site-banner--warning { background: var(--ds-warn-bg, #FFF1E6); color: var(--ds-warn, #9A3412); border-bottom-color: var(--ds-warn-border, #FED7AA); }
.site-banner--alert   { background: var(--ds-danger-bg, #FEF2F2); color: var(--ds-danger-ink, #991B1B); border-bottom-color: var(--ds-danger-border, #FECACA); }
.site-banner--success { background: var(--ds-success-bg, #E7F8EE); color: var(--ds-success, #15803D); border-bottom-color: var(--ds-success-border, #BBF7D0); }
.site-banner--warning .site-banner__icon,
.site-banner--alert .site-banner__icon,
.site-banner--success .site-banner__icon,
.site-banner--warning .site-banner__close,
.site-banner--alert .site-banner__close,
.site-banner--success .site-banner__close { color: inherit; }
.site-banner--warning .site-banner__close:focus-visible,
.site-banner--alert .site-banner__close:focus-visible,
.site-banner--success .site-banner__close:focus-visible { outline-color: currentColor; }
@media (hover: hover) and (pointer: fine) {
    .site-banner--warning .site-banner__close:hover,
    .site-banner--alert .site-banner__close:hover,
    .site-banner--success .site-banner__close:hover { color: inherit; background: rgba(14, 26, 43, .08); }
}
@media (max-width: 639px) {
    .site-banner { font-size: 13px; }
    .site-banner__inner { gap: 10px; padding-top: 10px; padding-bottom: 10px; }
}
.site-banner.is-closing { overflow: hidden; transition: max-height 200ms var(--ease-out, cubic-bezier(0.23, 1, 0.32, 1)), opacity 150ms ease; }
@media (prefers-reduced-motion: reduce) { .site-banner.is-closing { transition: opacity 150ms ease; } }
</style>
CSS;
}

/** Ein Banner; $b braucht type, message, dismissible und (wenn schließbar) id */
function renderSiteBanner(array $b): string
{
    $type = isset(SITE_BANNER_TYPES[$b['type'] ?? '']) ? $b['type'] : 'info';
    $meta = SITE_BANNER_TYPES[$type];
    $id = (int) ($b['id'] ?? 0);
    $close = '';
    if (!empty($b['dismissible']) && $id > 0) {
        $close = '<button type="button" class="site-banner__close" onclick="dismissBanner(' . $id . ')" aria-label="Hinweis schließen">'
            . '<i class="fa-solid fa-xmark" aria-hidden="true"></i></button>';
    }
    return '<section' . ($id > 0 ? ' id="site-banner-' . $id . '"' : '') . ' class="site-banner site-banner--' . $type . '"'
        . ' aria-label="' . $meta['label'] . '">'
        . '<div class="site-banner__inner">'
        . '<i class="fa-solid ' . $meta['icon'] . ' site-banner__icon" aria-hidden="true"></i>'
        . '<p class="site-banner__msg">' . nl2br(htmlspecialchars((string) $b['message'])) . '</p>'
        . $close
        . '</div></section>';
}

<?php
/**
 * Dohmeyer Systems – wiederverwendbare Bausteine im Design "Navy & Gold".
 * Styles: assets/css/ds-theme.css. Alle Texte werden als HTML ausgegeben
 * (aus Übersetzungsdateien oder fest im Code) – keine Nutzereingaben übergeben.
 */

if (!function_exists('ds_buttons')) {

/**
 * Buttons: [['label' => ..., 'href' => ..., 'variant' => 'gold|ghost-dark|light|navy', 'icon' => 'fa-arrow-right']]
 */
function ds_buttons(array $buttons, string $extraClass = ''): string
{
    if (!$buttons) return '';
    $html = '<div class="flex flex-wrap gap-3 ' . $extraClass . '">';
    foreach ($buttons as $b) {
        $variant = $b['variant'] ?? 'gold';
        $icon    = !empty($b['icon']) ? ' <i class="fas ' . $b['icon'] . ' text-sm" aria-hidden="true"></i>' : '';
        $lead    = !empty($b['lead_icon']) ? '<i class="' . $b['lead_icon'] . '" aria-hidden="true"></i> ' : '';
        $attrs   = $b['attrs'] ?? '';
        $html   .= '<a href="' . htmlspecialchars($b['href']) . '" class="ds-btn ds-btn--' . $variant . '" ' . $attrs . '>' . $lead . $b['label'] . $icon . '</a>';
    }
    return $html . '</div>';
}

/**
 * Hero für Unterseiten.
 * $o: eyebrow, title (HTML), text, buttons, after (HTML unter den Buttons), chips (['icon' => 'fab fa-node-js', 'label' => 'Node.js']),
 *     aside (HTML), center (bool)
 */
function ds_hero(array $o): string
{
    $center = !empty($o['center']) && empty($o['aside']);
    $chips = '';
    if (!empty($o['chips'])) {
        $chips = '<ul class="flex flex-wrap gap-2 mt-2' . ($center ? ' justify-center' : '') . '">';
        foreach ($o['chips'] as $c) {
            $icon = !empty($c['icon']) ? '<i class="' . $c['icon'] . '" aria-hidden="true" style="color:var(--ds-gold-light)"></i>' : '';
            $chips .= '<li class="ds-chip" style="font-size:13px;color:var(--ds-nav-text)">' . $icon . $c['label'] . '</li>';
        }
        $chips .= '</ul>';
    }

    $text = '<div class="flex flex-col gap-5 min-w-0' . ($center ? ' items-center text-center mx-auto max-w-3xl' : '') . '">'
        // Kein Label über der Überschrift (eyebrow): Die Überschrift trägt selbst; der Parameter bleibt für ältere Aufrufe
        . '<h1 class="font-display font-extrabold leading-[1.06] tracking-tight" style="font-size:clamp(34px,4.6vw,58px);">' . $o['title'] . '</h1>'
        . (!empty($o['text']) ? '<p class="text-lg leading-relaxed max-w-2xl" style="color:var(--ds-line-light);">' . $o['text'] . '</p>' : '')
        . ds_buttons($o['buttons'] ?? [], 'mt-1' . ($center ? ' justify-center' : ''))
        . ($o['after'] ?? '')
        . $chips
        . '</div>';

    $inner = !empty($o['aside'])
        ? '<div class="grid lg:grid-cols-[1.1fr_1fr] gap-12 items-center">' . $text . '<div class="min-w-0" aria-hidden="true">' . $o['aside'] . '</div></div>'
        : $text;

    return '<section class="ds-waves text-white" style="background:var(--ds-navy-800);"><div class="ds-container py-16 md:py-20">' . $inner . '</div></section>';
}

/** Abschnitts-Überschrift; $eyebrow wird nicht mehr ausgegeben (kein Label über Überschriften), bleibt für ältere Aufrufe */
function ds_section_head(string $eyebrow, string $title, string $text = '', bool $center = false, bool $dark = false): string
{
    $cls = $center ? 'items-center text-center mx-auto' : '';
    return '<div class="flex flex-col gap-2.5 mb-10 max-w-2xl ' . $cls . '">'
        . '<h2 class="font-display font-extrabold text-3xl md:text-[40px] leading-tight' . ($dark ? ' text-white' : '') . '">' . $title . '</h2>'
        . ($text ? '<p class="text-base leading-relaxed" style="color:' . ($dark ? 'var(--ds-line-light)' : 'var(--ds-muted)') . '">' . $text . '</p>' : '')
        . '</div>';
}

/** Feature-Raster: [['icon' => 'fa-power-off', 'title' => ..., 'text' => ...]] */
function ds_feature_grid(array $items, int $min = 300): string
{
    $html = '<div class="grid gap-5" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,' . $min . 'px),1fr));">';
    foreach ($items as $i => $it) {
        $iconCls = str_starts_with($it['icon'], 'fa') && !str_contains($it['icon'], ' ') ? 'fas ' . $it['icon'] : $it['icon'];
        $html .= '<div class="ds-card p-7 flex flex-col gap-3" data-reveal data-reveal-delay="' . (min($i, 5) * 0.05) . '">'
            . '<span class="w-11 h-11 rounded-lg grid place-items-center" style="background:var(--ds-gold-tint);color:var(--ds-gold-dark)"><i class="' . $iconCls . ' text-lg" aria-hidden="true"></i></span>'
            . '<h3 class="font-display text-lg font-bold mt-1">' . $it['title'] . '</h3>'
            . '<p class="text-[15px] leading-relaxed" style="color:var(--ds-muted)">' . $it['text'] . '</p>'
            . (!empty($it['tag']) ? '<span class="self-start text-xs font-semibold px-2 py-1 rounded-md" style="background:var(--ds-info-bg);color:var(--ds-ink-soft)">' . $it['tag'] . '</span>' : '')
            . '</div>';
    }
    return $html . '</div>';
}

/** Kennzahlen-Band: [['value' => '50+', 'label' => ...]] – Werte stehen serverseitig im HTML */
function ds_stats(array $items): string
{
    $html = '<section aria-label="Kennzahlen" class="ds-waves text-white" style="background:var(--ds-navy-800);"><div class="ds-container py-10 grid gap-7" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr));">';
    foreach ($items as $it) {
        $html .= '<div class="flex items-center gap-4"><strong class="font-display font-extrabold text-3xl xl:text-4xl whitespace-nowrap" style="color:var(--ds-gold-light)">' . $it['value'] . '</strong>'
            . '<span class="text-sm leading-snug" style="color:var(--ds-line-light)">' . $it['label'] . '</span></div>';
    }
    return $html . '</div></section>';
}

/** Schluss-Band einer Produktseite */
function ds_cta_band(string $title, string $text, array $buttons): string
{
    return '<section class="py-14 md:py-16"><div class="ds-container"><div class="rounded-[20px] p-8 md:p-12 flex flex-col lg:flex-row lg:items-center justify-between gap-6" style="background:#FFFFFF;border:1px solid var(--ds-border);">'
        . '<div class="flex flex-col gap-2 max-w-2xl"><h2 class="font-display font-extrabold text-2xl md:text-3xl">' . $title . '</h2>'
        . '<p class="text-base leading-relaxed" style="color:var(--ds-muted)">' . $text . '</p></div>'
        . ds_buttons($buttons)
        . '</div></div></section>';
}

/** Ablauf-Schritte: [['title' => ..., 'text' => ...]] */
function ds_steps(array $steps): string
{
    $html = '<ol class="grid gap-5" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,230px),1fr));">';
    $n = count($steps);
    foreach ($steps as $i => $s) {
        $border = $i === $n - 1 ? 'var(--ds-gold-dark)' : 'var(--ds-navy-800)';   // Gold auf Hell nur dunkel (Kontrast)
        $html .= '<li class="flex flex-col gap-2.5 pt-5" style="border-top:2px solid ' . $border . '">'
            . '<span class="text-sm font-semibold tabular-nums" style="color:var(--ds-gold-dark)">' . sprintf('%02d', $i + 1) . '</span>'
            . '<strong class="font-display text-lg">' . $s['title'] . '</strong>'
            . '<span class="text-[15px] leading-relaxed" style="color:var(--ds-muted)">' . $s['text'] . '</span></li>';
    }
    return $html . '</ol>';
}

/** Code-/Terminal-Fenster als Hero-Visual */
function ds_code_window(string $filename, string $codeHtml): string
{
    return '<div class="rounded-[14px] overflow-hidden" style="background:var(--ds-navy-900);border:1px solid rgba(255,255,255,.10);box-shadow:0 30px 80px rgba(0,0,0,.45);">'
        . '<div class="flex items-center gap-2 px-4 py-3" style="border-bottom:1px solid rgba(255,255,255,.08);">'
        . str_repeat('<span class="w-2.5 h-2.5 rounded-full" style="background:var(--ds-ink-soft)"></span>', 3)
        . '<span class="ml-3 font-mono text-xs" style="color:var(--ds-muted-dark)">' . htmlspecialchars($filename) . '</span></div>'
        . '<pre class="m-0 px-6 pt-5 pb-7 font-mono text-[13px] md:text-sm leading-7 overflow-x-auto" style="color:var(--ds-nav-text)">' . $codeHtml . '</pre></div>';
}

}
if (!function_exists('ds_faq')) {
/** FAQ als <details>-Liste (ohne JavaScript bedienbar): [['q' => ..., 'a' => ...]] */
function ds_faq(array $items): string
{
    $html = '<div class="flex flex-col gap-3 max-w-3xl mx-auto">';
    foreach ($items as $it) {
        $html .= '<details class="ds-faq ds-card group">'
            . '<summary class="flex justify-between items-center gap-4 cursor-pointer list-none px-6 py-5 font-semibold text-[16px]">'
            . '<span>' . $it['q'] . '</span><i class="fas fa-chevron-down text-xs transition-transform group-open:rotate-180" aria-hidden="true" style="color:var(--ds-gold-dark)"></i></summary>'
            . '<div class="px-6 pb-5 -mt-1 text-[15px] leading-relaxed" style="color:var(--ds-muted)">' . $it['a'] . '</div></details>';
    }
    return $html . '</div>';
}

/**
 * Preis-Karte. $o: name, desc, price (float), price_text (statt „30,00 €“ z. B. „30 €“), unit, featured (bool), badge, specs ([[value,label]]),
 * features ([string]), cta (['label','href']), note
 */
function ds_price_card(array $o): string
{
    $f = !empty($o['featured']);
    $style = $f ? 'background:var(--ds-navy-800);border-color:var(--ds-navy-800);color:#fff;' : '';
    $muted = $f ? 'var(--ds-line-light)' : 'var(--ds-muted)';
    $html = '<div class="ds-card relative flex flex-col gap-5 p-7" style="' . $style . '" data-reveal>';
    if (!empty($o['badge'])) {
        $html .= '<span class="absolute -top-3 left-7 text-[11px] font-bold tracking-[.1em] uppercase px-2.5 py-1 rounded-md" style="background:var(--ds-gold);color:var(--ds-ink)">' . $o['badge'] . '</span>';
    }
    $html .= '<div><h3 class="font-display text-xl font-bold">' . htmlspecialchars($o['name']) . '</h3>'
        . (!empty($o['desc']) ? '<p class="text-sm mt-1" style="color:' . $muted . '">' . htmlspecialchars($o['desc']) . '</p>' : '') . '</div>';
    $priceText = $o['price_text'] ?? number_format((float) $o['price'], 2, ',', '.') . ' €';
    $html .= '<div><strong class="font-display font-extrabold text-[40px] leading-none">' . $priceText . '</strong>'
        . '<span class="text-sm ml-1" style="color:' . $muted . '">' . ($o['unit'] ?? '') . '</span></div>';
    if (!empty($o['specs'])) {
        $html .= '<div class="grid gap-2 rounded-lg p-3" style="grid-template-columns:repeat(' . count($o['specs']) . ',minmax(0,1fr));background:' . ($f ? 'rgba(255,255,255,.06)' : 'var(--ds-bg)') . '">';
        foreach ($o['specs'] as [$v, $l]) {
            $html .= '<div class="text-center"><div class="font-display font-bold text-lg">' . $v . '</div><div class="text-[11px] uppercase tracking-wide" style="color:' . $muted . '">' . $l . '</div></div>';
        }
        $html .= '</div>';
    }
    if (!empty($o['extra'])) $html .= $o['extra'];
    if (!empty($o['features'])) {
        $html .= '<ul class="flex flex-col gap-2.5 text-[15px]">';
        foreach ($o['features'] as $feat) {
            $html .= '<li class="flex gap-3 items-start"><i class="fas fa-check text-xs mt-1.5" style="color:' . ($f ? 'var(--ds-gold-light)' : 'var(--ds-ink)') . '" aria-hidden="true"></i><span>' . $feat . '</span></li>';
        }
        $html .= '</ul>';
    }
    if (!empty($o['cta'])) {
        $html .= '<a href="' . htmlspecialchars($o['cta']['href']) . '" class="ds-btn ' . ($f ? 'ds-btn--gold' : 'ds-btn--navy') . ' w-full mt-auto">' . $o['cta']['label'] . '</a>';
    }
    if (!empty($o['note'])) $html .= '<p class="text-xs text-center" style="color:' . $muted . '">' . $o['note'] . '</p>';
    return $html . '</div>';
}
}

if (!function_exists('ds_auth_open')) {
/** Zweispaltiger Rahmen für Login/Registrierung: links Marke & Nutzen, rechts Formular. $eyebrow wird nicht ausgegeben (Keine-Dachzeilen-Regel) */
function ds_auth_open(string $eyebrow = '', string $title = 'Alles an einem Ort.'): string
{
    $points = [
        ['fa-diagram-project', 'Bestellungen &amp; Projektstatus', 'Fortschritt, Nachrichten und Dateien zu Ihren Projekten.'],
        ['fa-file-invoice', 'Rechnungen &amp; Zahlungen', 'Alle Rechnungen als PDF, Zahlung per Stripe.'],
        ['fa-server', 'Bots, Webspaces &amp; Domains', 'Starten, verwalten und upgraden – selbst, jederzeit.'],
        ['fa-shield-halved', 'Sicher angemeldet', 'Zwei-Faktor-Anmeldung und Sicherheitsprotokoll.'],
    ];
    $list = '';
    foreach ($points as [$i, $t, $d]) {
        $list .= '<li class="flex gap-4"><span class="w-10 h-10 rounded-lg grid place-items-center flex-shrink-0" style="background:rgba(214,179,112,.14);color:var(--ds-gold-light)"><i class="fas ' . $i . '" aria-hidden="true"></i></span>'
            . '<span><strong class="block text-white text-[15px]">' . $t . '</strong><span class="text-sm" style="color:var(--ds-muted-dark)">' . $d . '</span></span></li>';
    }
    return '<section class="ds-auth grid lg:grid-cols-2" style="min-height:calc(100vh - 72px)">'
        . '<aside class="ds-waves hidden lg:flex flex-col justify-center" style="background:var(--ds-navy-800)"><div class="px-12 xl:px-20 py-16 max-w-xl">'
        . '<p class="font-display font-extrabold text-white text-4xl xl:text-5xl leading-tight mb-10">'
        . preg_replace('~(?<=\p{L})([,.!?])~u', '<span class="ds-punct">$1</span>', $title) . '</p>'
        . '<ul class="flex flex-col gap-6">' . $list . '</ul></div></aside>'
        . '<div class="flex items-center justify-center px-4 py-12 md:px-10">';
}

function ds_auth_close(): string
{
    return '</div></section>';
}
}

if (!function_exists('ds_tight_punctuation')) {
/**
 * Display-Überschriften (h1 bis h3 mit font-display): Komma, Punkt, Ausrufe- und Fragezeichen nach einem Buchstaben
 * rücken an das Wort. Plus Jakarta Sans gibt diesen Zeichen links viel Raum, bei enger Laufweite wirkt das wie ein
 * Leerzeichen („Software ,“). Nur Textknoten, Tags und Entities bleiben unberührt.
 */
function ds_tight_punctuation(string $html): string
{
    return preg_replace_callback('~<(h[123])\b([^>]*\bfont-display\b[^>]*)>(.*?)</\1>~su', function ($m) {
        $parts = preg_split('~(<[^>]+>)~', $m[3], -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) $parts[$i] = preg_replace('~(?<=\p{L})([,.!?])~u', '<span class="ds-punct">$1</span>', $part);
        }
        return '<' . $m[1] . $m[2] . '>' . implode('', $parts) . '</' . $m[1] . '>';
    }, $html) ?? $html;
}
}

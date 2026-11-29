<?php
/**
 * Fallstudien-Inhalte für Projekte (Referenzen).
 *
 * Gespeichert in der Tabelle `projects`:
 *   tagline      VARCHAR(255)  Kernaussage unter dem Projektnamen
 *   role_label   VARCHAR(255)  Rolle von Dohmeyer Systems im Projekt
 *   stats        TEXT (JSON)   [{"value": "...", "label": "..."}]
 *   services     TEXT (JSON)   [{"icon": "fa-server", "title": "...", "text": "..."}]
 *   gallery      TEXT (JSON)   [{"src": "/assets/...", "alt": "..."}]
 *   content      LONGTEXT      ausführlicher Projekttext (einfaches Markdown)
 *
 * Gepflegt im Admin unter „Portfolio“ (je Zeile ein Eintrag, Felder mit | getrennt).
 */

/** Fehlende Spalten anlegen (MySQL und MariaDB). Wird vom Admin-Portfolio aufgerufen. */
function ensureProjectShowcaseColumns(PDO $pdo): void
{
    $existing = $pdo->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'projects'")
                    ->fetchAll(PDO::FETCH_COLUMN);
    $wanted = [
        'tagline'    => "ADD COLUMN `tagline` VARCHAR(255) NULL",
        'role_label' => "ADD COLUMN `role_label` VARCHAR(255) NULL",
        'stats'      => "ADD COLUMN `stats` TEXT NULL",
        'services'   => "ADD COLUMN `services` TEXT NULL",
        'gallery'    => "ADD COLUMN `gallery` TEXT NULL",
        'content'    => "ADD COLUMN `content` LONGTEXT NULL",
    ];
    foreach ($wanted as $col => $ddl) {
        if (!in_array($col, $existing, true)) {
            $pdo->exec("ALTER TABLE `projects` $ddl");
        }
    }
}

/** Fallstudien-Daten eines Projekts; null, wenn nichts gepflegt ist. */
function getProjectShowcase(array $project): ?array
{
    $json = function ($v) {
        $d = is_string($v) && $v !== '' ? json_decode($v, true) : null;
        return is_array($d) ? $d : [];
    };
    $sc = [
        'tagline'  => trim((string) ($project['tagline'] ?? '')),
        'role'     => trim((string) ($project['role_label'] ?? '')),
        'stats'    => $json($project['stats'] ?? null),
        'services' => $json($project['services'] ?? null),
        'gallery'  => $json($project['gallery'] ?? null),
    ];
    $hasContent = $sc['tagline'] !== '' || $sc['role'] !== '' || $sc['stats'] || $sc['services'] || $sc['gallery'];
    return $hasContent ? $sc : null;
}

/** Textarea („a | b | c“ je Zeile) → JSON für die Datenbank. */
function showcaseLinesToJson(?string $text, array $keys): ?string
{
    $rows = [];
    foreach (preg_split('/\R/', (string) $text) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        $parts = array_map('trim', explode('|', $line, count($keys)));
        $row = [];
        foreach ($keys as $i => $k) {
            $row[$k] = $parts[$i] ?? '';
        }
        $rows[] = $row;
    }
    return $rows ? json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
}

/** JSON aus der Datenbank → Textarea-Inhalt. */
function showcaseJsonToLines(?string $json, array $keys): string
{
    $rows = $json ? json_decode($json, true) : [];
    if (!is_array($rows)) return '';
    return implode("\n", array_map(fn($r) => implode(' | ', array_map(fn($k) => $r[$k] ?? '', $keys)), $rows));
}

/**
 * Einfaches, sicheres Markdown für Projekttexte:
 * # / ## / ### Überschriften, **fett**, *kursiv*, Listen mit - oder *, Absätze.
 * Alles wird zuerst escaped – HTML aus der Datenbank wird nie ausgeführt.
 */
function ds_markdown_light(?string $text): string
{
    $text = str_replace(["\r\n", "\r"], "\n", trim((string) $text));
    if ($text === '') return '';
    $inline = function (string $t): string {
        $t = htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
        $t = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $t);
        $t = preg_replace('/(?<![\*\w])\*(?!\s)(.+?)(?<!\s)\*(?![\*\w])/u', '<em>$1</em>', $t);
        return $t;
    };
    $html = ''; $list = []; $para = [];
    $flushPara = function () use (&$para, &$html, $inline) {
        if ($para) { $html .= '<p>' . $inline(implode(' ', $para)) . '</p>'; $para = []; }
    };
    $flushList = function () use (&$list, &$html, $inline) {
        if ($list) { $html .= '<ul>' . implode('', array_map(fn($i) => '<li>' . $inline($i) . '</li>', $list)) . '</ul>'; $list = []; }
    };
    foreach (explode("\n", $text) as $line) {
        $l = trim($line);
        if ($l === '' || preg_match('/^(-{3,}|\*{3,})$/', $l)) { $flushPara(); $flushList(); continue; }
        if (preg_match('/^(#{1,4})\s+(.+)$/u', $l, $m)) {
            $flushPara(); $flushList();
            $lvl = min(4, strlen($m[1]) + 1);
            $html .= "<h{$lvl}>" . $inline(trim($m[2], " #")) . "</h{$lvl}>";
            continue;
        }
        if (preg_match('/^[-*•]\s+(.+)$/u', $l, $m)) { $flushPara(); $list[] = $m[1]; continue; }
        $flushList(); $para[] = $l;
    }
    $flushPara(); $flushList();
    return $html;
}

/** Markdown-Zeichen entfernen und auf $max Zeichen kürzen (für Karten/Meta). */
function ds_plain_excerpt(?string $text, int $max = 260): string
{
    $t = preg_replace('/^#{1,6}\s+/m', '', (string) $text);
    $t = preg_replace('/^\s*[-*•]\s+/m', '', $t);
    $t = str_replace(['**', '__', '`'], '', $t);
    $t = preg_replace('/\s+/u', ' ', trim($t));
    if (mb_strlen($t) <= $max) return $t;
    $cut = mb_substr($t, 0, $max);
    $sp = mb_strrpos($cut, ' ');
    return rtrim(mb_substr($cut, 0, $sp ?: $max), ' ,.;:–-') . ' …';
}

/** Bild für Karte/Hero: Titelbild, sonst erstes Galeriebild, sonst null. */
function ds_project_image(array $project, ?array $sc): ?string
{
    if (!empty($project['featured_image'])) return $project['featured_image'];
    foreach (($sc['gallery'] ?? []) as $g) {
        if (!empty($g['src'])) return $g['src'];
    }
    return null;
}

/** Anzeigename eines Projekts: Kunde/Marke, außer bei Platzhaltern wie „Inhouse-Projekt“. */
function ds_project_name(array $project): string
{
    $client = trim((string) ($project['client'] ?? ''));
    if ($client === '' || preg_match('/^(inhouse|intern|eigen)/iu', $client)) {
        return (string) $project['title'];
    }
    return $client;
}

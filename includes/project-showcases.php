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

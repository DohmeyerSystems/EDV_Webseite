<?php
/**
 * Hochgeladene Dateien sicher ablegen. Gespeichert wird nur unter einem zufälligen Namen mit einer Endung aus einer
 * Allowlist: Weder der Originalname noch der MIME-Typ (setzt der Browser, also der Angreifer) entscheiden, ob eine Datei
 * als .php oder .phar auf dem Server landet. Ausgeliefert wird nur über api/download-*.php mit Rechteprüfung.
 */

/** Projektdateien (Kunden, Projektmanager, Admin) */
const UPLOAD_PROJECT_EXTENSIONS = [
    'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'txt', 'csv', 'md', 'json', 'xml',
    'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'psd', 'ai', 'eps', 'fig', 'sketch', 'xd',
    'zip', 'rar', '7z', 'tar', 'gz', 'tgz',
    'mp4', 'mov', 'webm', 'mp3', 'wav',
    'ttf', 'otf', 'woff', 'woff2',
];

/** Anhänge an Projekt-Nachrichten */
const UPLOAD_MESSAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'zip', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'csv'];

/** Endung des Originalnamens, wenn sie erlaubt ist (klein geschrieben), sonst null */
function uploadExtension(string $originalName, array $allowed): ?string
{
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    return $ext !== '' && in_array($ext, $allowed, true) ? $ext : null;
}

/** Zufälliger Dateiname (128 Bit), nicht aus Zeit oder Originalname ableitbar */
function uploadStoredName(string $prefix, string $extension): string
{
    return $prefix . '_' . bin2hex(random_bytes(16)) . '.' . $extension;
}

/** MIME-Typ aus dem Inhalt, nicht aus der Anfrage */
/** Höchstens so viele Anhänge je Ticket bzw. Antwort (weitere werden ignoriert) */
const TICKET_MAX_ATTACHMENTS = 5;

function uploadDetectedMime(string $path): string
{
    $mime = function_exists('mime_content_type') ? @mime_content_type($path) : false;
    return is_string($mime) && $mime !== '' ? $mime : 'application/octet-stream';
}

/** Upload-Ordner anlegen und für Besucher sperren (zusätzlich zur Regel in der Wurzel-.htaccess) */
function uploadProtectDir(string $dir): void
{
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    if (!is_file(rtrim($dir, '/') . '/.htaccess')) {
        @file_put_contents(rtrim($dir, '/') . '/.htaccess', "Require all denied\n");
    }
}

/** Content-Disposition für einen Download mit Originalnamen (Anführungszeichen und Steuerzeichen entfernt, UTF-8 nach RFC 6266) */
function uploadContentDisposition(string $originalName): string
{
    $name = preg_replace('/[\x00-\x1f\x7f"\\\\\/]+/u', '_', $originalName) ?: 'datei';
    $ascii = preg_replace('/[^\x20-\x7e]/', '_', $name);
    return 'Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name);
}

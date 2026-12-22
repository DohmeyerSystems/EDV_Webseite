<?php
/**
 * Fehler auf Admin-Seiten sichtbar machen statt einer leeren 500-Seite.
 * Nur nach requireRole('admin') aufrufen: Die Meldung nennt Datei und Zeile.
 * Ins PHP-Fehlerprotokoll geht der Fehler weiterhin.
 */
function adminShowErrors(): void
{
    $render = function (string $message, string $file, int $line): void {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=UTF-8');
        }
        $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $root = dirname(__DIR__) . '/';
        echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><title>Fehler – Admin</title></head>'
            . '<body style="font-family:system-ui,sans-serif;max-width:760px;margin:48px auto;padding:0 16px;color:#111">'
            . '<h1 style="font-size:20px">Diese Admin-Seite ist abgebrochen</h1>'
            . '<p>Die Meldung sehen nur Admins. Sie steht auch im PHP-Fehlerprotokoll.</p>'
            . '<pre style="white-space:pre-wrap;background:#fef2f2;border:1px solid #fecaca;padding:12px;border-radius:8px">'
            . $h($message) . "\n\n" . $h(str_replace($root, '', $file)) . ':' . $line . '</pre>'
            . '<p><a href="/admin">Zurück zum Admin</a></p></body></html>';
    };

    set_exception_handler(function (Throwable $e) use ($render): void {
        error_log('Admin ' . ($_SERVER['REQUEST_URI'] ?? '') . ': ' . $e);
        $render(get_class($e) . ': ' . $e->getMessage(), $e->getFile(), $e->getLine());
    });
    // Fatale Fehler (fehlende Datei, Speicher, Zeitlimit) kommen nicht beim Exception-Handler an
    register_shutdown_function(function () use ($render): void {
        $err = error_get_last();
        if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            $render($err['message'], $err['file'], (int) $err['line']);
        }
    });
}

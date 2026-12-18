<?php
/**
 * HostDesk-Instanzen auf Plesk anlegen (includes/hostdesk-instance.php). Jede Minute:
 *   * * * * * php /pfad/zum/projekt/cron/hostdesk-provision.php
 * Läuft ein Durchgang noch (großes Paket, langsames FTP), beendet sich der nächste sofort.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
chdir(__DIR__ . '/..');
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/hostdesk-instance.php';

$lock = hostdeskInstanceLock();
if (!$lock) {
    exit(0);
}
foreach (hostdeskRunInstances() as $line) {
    echo date('Y-m-d H:i:s') . ' ' . $line . "\n";
}
flock($lock, LOCK_UN);

<?php
require_once __DIR__ . '/../../includes/security-log.php';

if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$pageTitle = 'Sicherheitsprotokoll - Kundenbereich';
$pageDescription = 'Anmeldungen und Änderungen an Ihrem Konto.';

$logs = securityLogEntries(getDB(), $_SESSION['user_id'], 50);

ob_start();
?>

<header class="mb-6">
    <h1 class="font-display font-extrabold text-3xl">Sicherheitsprotokoll</h1>
    <p class="text-[15px] mt-1" style="color:var(--ds-muted)">Anmeldungen und Änderungen an Passwort, Kontaktdaten und Zwei-Faktor-Anmeldung<?= count($logs) >= 50 ? ', die neuesten 50' : '' ?>. Jeder Eintrag wird nach <?= SECURITY_LOG_RETENTION_DAYS ?> Tagen gelöscht.</p>
</header>

<section class="ds-card px-6 sm:px-7 py-3 max-w-3xl" aria-label="Ereignisse">
    <?php if (!$logs): ?>
    <p class="text-[15px] py-3" style="color:var(--ds-muted)">Noch keine Einträge. Ab Ihrer nächsten Anmeldung erscheinen sie hier.</p>
    <?php else: ?>
    <ul class="divide-y">
        <?php foreach ($logs as $entry): ?>
        <?= securityLogRow($entry, true) ?>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</section>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

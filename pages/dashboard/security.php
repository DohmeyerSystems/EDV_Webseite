<?php
require_once __DIR__ . '/../../includes/TwoFactorAuthExtended.php';
require_once __DIR__ . '/../../includes/security-log.php';

if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$pageTitle = 'Sicherheit - Kundenbereich';
$pageDescription = 'Zwei-Faktor-Anmeldung und die letzten Ereignisse an Ihrem Konto.';

$db = getDB();
$twoFactorAuth = new TwoFactorAuthExtended($db->getConnection());
$userId = $_SESSION['user_id'];

$message = '';
$error = '';
// Ersatzcodes zeigt die Seite genau einmal: direkt nach dem Einschalten oder Neuerzeugen
$freshCodes = null;

$twoFactorData = $twoFactorAuth->getUserTwoFactor($userId);
$is2FAEnabled = $twoFactorData && $twoFactorData['is_enabled'];

/** Passwort des angemeldeten Kontos prüfen */
$passwordOk = function (string $password) use ($db, $userId): bool {
    $user = $db->fetch("SELECT hashed_password FROM users WHERE id = ?", [$userId]);
    return $user && password_verify($password, $user['hashed_password']);
};
/** Eingegebener Code ohne Leerzeichen, so wie die App ihn in Dreiergruppen zeigt */
$postedCode = fn(): string => preg_replace('/\s+/', '', (string) ($_POST['code'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        switch ($action) {
            case 'setup_2fa':
                // Ein eingeschaltetes Verfahren nicht überschreiben, sonst passt die App nicht mehr
                if (!$is2FAEnabled) {
                    $_SESSION['2fa_setup'] = $twoFactorAuth->setupTwoFactor($userId);
                }
                break;

            case 'cancel_2fa_setup':
                unset($_SESSION['2fa_setup']);
                break;

            case 'verify_2fa':
                $setup = $_SESSION['2fa_setup'] ?? null;
                if (!$setup) {
                    $error = 'Die Einrichtung ist abgelaufen. Bitte starten Sie sie noch einmal.';
                } elseif (!$twoFactorAuth->verifyTOTP($setup['secret'], $postedCode())) {
                    $error = 'Der Code passt nicht. Nehmen Sie den aktuellen Code aus der App; er wechselt alle 30 Sekunden.';
                } else {
                    $twoFactorAuth->enableTwoFactor($userId);
                    unset($_SESSION['2fa_setup']);
                    securityLog('log2FAChange', $userId, true);
                    $freshCodes = $setup['backup_codes'];
                    $message = 'Die Zwei-Faktor-Anmeldung ist eingeschaltet.';
                }
                break;

            case 'disable_2fa':
                if (!$is2FAEnabled) {
                    break;
                }
                if (!$passwordOk($_POST['password'] ?? '')) {
                    $error = 'Das Passwort stimmt nicht.';
                } elseif (!$twoFactorAuth->verifyTOTP($twoFactorData['secret'], $postedCode())) {
                    $error = 'Der Code aus der App passt nicht.';
                } else {
                    $twoFactorAuth->disableTwoFactor($userId);
                    securityLog('log2FAChange', $userId, false);
                    $message = 'Die Zwei-Faktor-Anmeldung ist ausgeschaltet.';
                }
                break;

            case 'regenerate_backup_codes':
                if (!$is2FAEnabled) {
                    break;
                }
                if (!$passwordOk($_POST['password'] ?? '')) {
                    $error = 'Das Passwort stimmt nicht.';
                } else {
                    $freshCodes = $twoFactorAuth->regenerateBackupCodes($userId);
                    $message = 'Neue Ersatzcodes sind erzeugt. Die alten gelten nicht mehr.';
                }
                break;
        }
    } catch (\Throwable $e) {
        error_log('Sicherheit (' . $action . '): ' . $e->getMessage());
        $error = 'Das hat nicht geklappt. Bitte versuchen Sie es noch einmal.';
    }

    $twoFactorData = $twoFactorAuth->getUserTwoFactor($userId);
    $is2FAEnabled = $twoFactorData && $twoFactorData['is_enabled'];
}

$setup = $is2FAEnabled ? null : ($_SESSION['2fa_setup'] ?? null);
$codesLeft = $is2FAEnabled ? count(json_decode($twoFactorData['backup_codes'] ?? '[]', true) ?: []) : 0;

$otpauth = '';
if ($setup) {
    $issuer = 'Dohmeyer Systems';
    $account = $_SESSION['user_email'] ?? (string) $userId;
    $otpauth = 'otpauth://totp/' . rawurlencode($issuer . ':' . $account)
        . '?secret=' . $setup['secret'] . '&issuer=' . rawurlencode($issuer);
}

$recentLogs = securityLogEntries($db, $userId, 3);

ob_start();
?>

<header class="mb-6">
    <h1 class="font-display font-extrabold text-3xl">Sicherheit</h1>
    <p class="text-[15px] mt-1" style="color:var(--ds-muted)">Die Zwei-Faktor-Anmeldung und die letzten Ereignisse an Ihrem Konto.</p>
</header>

<?php if ($message): ?>
<div class="ds-alert ds-alert--success mb-5" role="status"><i class="fas fa-circle-check mt-0.5" aria-hidden="true"></i><span><?= htmlspecialchars($message) ?></span></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="ds-alert ds-alert--error mb-5" role="alert"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span><?= htmlspecialchars($error) ?></span></div>
<?php endif; ?>

<div class="flex flex-col gap-6 max-w-3xl">
    <section class="ds-card p-6 sm:p-7" aria-labelledby="h-2fa">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
            <h2 id="h-2fa" class="font-display font-bold text-[21px]">Zwei-Faktor-Anmeldung</h2>
            <span class="ds-status <?= $is2FAEnabled ? 'ds-status--ok' : 'ds-status--muted' ?>"><?= $is2FAEnabled ? 'Aktiv' : 'Aus' ?></span>
        </div>

        <?php if ($freshCodes): ?>
        <div class="mt-5 rounded-xl border p-5" style="background:var(--ds-note-bg);border-color:var(--ds-note-border);color:var(--ds-note-ink)">
            <h3 class="font-semibold text-base">Ihre Ersatzcodes</h3>
            <p class="text-[15px] mt-1">Wenn Ihr Handy nicht zur Hand ist, melden Sie sich mit einem dieser Codes an. Jeder gilt einmal. Ich zeige sie nur jetzt; speichern Sie sie in Ihrem Passwort-Manager oder drucken Sie sie aus.</p>
            <ul id="backup-codes" class="grid grid-cols-2 sm:grid-cols-4 gap-2 mt-4 font-mono text-[15px] tabular-nums" aria-label="Ersatzcodes">
                <?php foreach ($freshCodes as $code): ?>
                <li class="rounded-lg border bg-white px-3 py-2 text-center" style="border-color:var(--ds-note-border);color:var(--ds-ink)"><?= htmlspecialchars($code) ?></li>
                <?php endforeach; ?>
            </ul>
            <button type="button" class="ds-btn ds-btn--light ds-btn--sm mt-4" data-copy-codes>Codes kopieren</button>
            <span class="text-[13px] ml-2" data-copy-status role="status"></span>
        </div>
        <?php endif; ?>

        <?php if (!$is2FAEnabled && !$setup): ?>
        <p class="text-[15px] mt-2" style="color:var(--ds-muted)">Beim Anmelden fragt die Seite dann zusätzlich nach einem Code aus einer Authenticator-App. So bleibt Ihr Konto sicher, auch wenn jemand Ihr Passwort kennt.</p>
        <form method="POST" class="mt-5">
            <input type="hidden" name="action" value="setup_2fa">
            <button type="submit" class="ds-btn ds-btn--navy">Einrichten</button>
        </form>
        <?php endif; ?>

        <?php if ($setup): ?>
        <ol class="mt-5 flex flex-col gap-6">
            <li>
                <h3 class="font-semibold text-base">1. App bereitlegen</h3>
                <p class="text-[15px] mt-1" style="color:var(--ds-muted)">Eine Authenticator-App auf Ihrem Handy, zum Beispiel Google Authenticator, Microsoft Authenticator oder 2FAS.</p>
            </li>
            <li>
                <h3 class="font-semibold text-base">2. QR-Code scannen</h3>
                <div class="flex flex-col sm:flex-row gap-5 mt-3 items-start">
                    <div id="totp-qr" class="w-44 h-44 shrink-0 rounded-lg border bg-white p-2" style="border-color:var(--ds-border)" data-otpauth="<?= htmlspecialchars($otpauth) ?>"></div>
                    <div class="text-[15px]" style="color:var(--ds-muted)">
                        <p>Scannen geht nicht? Geben Sie den Schlüssel in der App von Hand ein:</p>
                        <p class="font-mono text-base mt-2 break-all select-all" style="color:var(--ds-ink)"><?= htmlspecialchars(trim(chunk_split($setup['secret'], 4, ' '))) ?></p>
                    </div>
                </div>
            </li>
            <li>
                <h3 class="font-semibold text-base" id="h-verify">3. Code eingeben</h3>
                <form method="POST" class="flex flex-col sm:flex-row gap-3 mt-3 sm:items-end" aria-labelledby="h-verify">
                    <input type="hidden" name="action" value="verify_2fa">
                    <div class="sm:w-48">
                        <label for="verify-code" class="ds-label">Code aus der App</label>
                        <input type="text" id="verify-code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required class="font-mono tracking-widest">
                    </div>
                    <button type="submit" class="ds-btn ds-btn--navy">Einschalten</button>
                </form>
            </li>
        </ol>
        <form method="POST" class="mt-5">
            <input type="hidden" name="action" value="cancel_2fa_setup">
            <button type="submit" class="ds-btn ds-btn--light ds-btn--sm">Abbrechen</button>
        </form>
        <?php endif; ?>

        <?php if ($is2FAEnabled): ?>
        <p class="text-[15px] mt-2" style="color:var(--ds-muted)">Beim Anmelden fragt die Seite zusätzlich nach einem Code aus Ihrer Authenticator-App.</p>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-10 gap-y-8 mt-6 pt-6 border-t" style="border-color:var(--ds-border)">
            <form method="POST" class="flex flex-col gap-4" aria-labelledby="h-codes">
                <input type="hidden" name="action" value="regenerate_backup_codes">
                <div>
                    <h3 id="h-codes" class="font-semibold text-base">Ersatzcodes</h3>
                    <p class="text-[15px] mt-1" style="color:var(--ds-muted)">
                        <?= $codesLeft === 1 ? 'Sie haben noch 1 Ersatzcode.' : 'Sie haben noch ' . $codesLeft . ' Ersatzcodes.' ?>
                        Neue Codes ersetzen alle alten.
                    </p>
                </div>
                <div>
                    <label for="codes-password" class="ds-label">Ihr Passwort</label>
                    <input type="password" id="codes-password" name="password" autocomplete="current-password" required>
                </div>
                <div><button type="submit" class="ds-btn ds-btn--light">Neue Ersatzcodes erzeugen</button></div>
            </form>

            <form method="POST" class="flex flex-col gap-4 md:pl-10 md:border-l" style="border-color:var(--ds-border)" aria-labelledby="h-disable">
                <input type="hidden" name="action" value="disable_2fa">
                <div>
                    <h3 id="h-disable" class="font-semibold text-base">Ausschalten</h3>
                    <p class="text-[15px] mt-1" style="color:var(--ds-muted)">Danach reicht wieder das Passwort allein.</p>
                </div>
                <div>
                    <label for="disable-password" class="ds-label">Ihr Passwort</label>
                    <input type="password" id="disable-password" name="password" autocomplete="current-password" required>
                </div>
                <div>
                    <label for="disable-code" class="ds-label">Code aus der App</label>
                    <input type="text" id="disable-code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required class="font-mono tracking-widest">
                </div>
                <div><button type="submit" class="ds-btn ds-btn--danger">Zwei-Faktor-Anmeldung ausschalten</button></div>
            </form>
        </div>
        <?php endif; ?>
    </section>

    <section class="ds-card p-6 sm:p-7" aria-labelledby="h-log">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="h-log" class="font-display font-bold text-[21px]">Letzte Ereignisse</h2>
            <?php if ($recentLogs): ?><a href="/dashboard/security-log" class="ds-btn ds-btn--light ds-btn--sm">Ganzes Protokoll</a><?php endif; ?>
        </div>
        <?php if (!$recentLogs): ?>
        <p class="text-[15px] mt-2" style="color:var(--ds-muted)">Noch keine Einträge. Hier erscheinen Anmeldungen und Änderungen an Passwort und Zwei-Faktor-Anmeldung.</p>
        <?php else: ?>
        <ul class="mt-3 divide-y" style="border-color:var(--ds-border)">
            <?php foreach ($recentLogs as $entry): ?>
            <?= securityLogRow($entry) ?>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>
</div>

<?php if ($setup || $freshCodes): ?>
<script src="/assets/js/vendor/qrcode-generator-1.4.4.js"></script>
<script>
(function () {
    // QR-Code im Browser erzeugen: der geheime Schlüssel verlässt die Seite nicht
    var box = document.getElementById('totp-qr');
    if (box && window.qrcode) {
        qrcode.stringToBytes = qrcode.stringToBytesFuncs['UTF-8'];
        var qr = qrcode(0, 'M');
        qr.addData(box.getAttribute('data-otpauth'));
        qr.make();
        box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true, title: 'QR-Code für die Authenticator-App' });
    }

    var copy = document.querySelector('[data-copy-codes]');
    if (copy && navigator.clipboard) {
        copy.addEventListener('click', function () {
            var codes = Array.prototype.map.call(document.querySelectorAll('#backup-codes li'), function (li) { return li.textContent.trim(); });
            navigator.clipboard.writeText(codes.join('\n')).then(function () {
                document.querySelector('[data-copy-status]').textContent = 'Kopiert.';
            });
        });
    } else if (copy) {
        copy.hidden = true;
    }
})();
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

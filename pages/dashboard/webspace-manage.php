<?php
/**
 * Webspace verwalten: Plesk- und FTP-Zugang, Passwort neu setzen, Paket, Kündigung
 */
if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$db     = getDB();
$userId = $_SESSION['user_id'];
$subId  = (int) ($_GET['id'] ?? 0);

$sub = $subId ? $db->fetch("SELECT * FROM webspace_subscriptions WHERE id = ? AND user_id = ?", [$subId, $userId]) : null;
if (!$sub) {
    header('Location: /dashboard/webspaces');
    exit;
}

require_once __DIR__ . '/../../includes/customer-webspaces.php';
require_once __DIR__ . '/../../includes/PleskService.php';
$plesk     = new PleskService();
$pleskHost = defined('PLESK_HOST') ? rtrim((string) PLESK_HOST, '/') : '';
$selfUrl   = '/dashboard/webspaces/manage?id=' . $subId;
$isRunning = in_array($sub['status'], ['active', 'suspended'], true);
$canCancel = $isRunning && empty($sub['cancelled_at']);
$canRenew  = $isRunning && !empty($sub['cancelled_at']);
$paidUntil = webspacePaidUntil($sub);
// Gesperrt heißt: Die bezahlte Zeit ist vorbei, die Kündigung greift also gleich
$cancelNow = $sub['status'] === 'suspended' || !$paidUntil || $paidUntil < date('Y-m-d');

$flash   = '';
$flashOk = false;
if (($_GET['error'] ?? '') === 'stripe') {
    $flash = 'Die Kündigung hat nicht geklappt, es wurde nichts geändert. Bitte versuchen Sie es noch einmal oder schreiben Sie mir ein Ticket.';
} elseif (isset($_GET['cancelled'])) {
    $flash   = 'Gekündigt. Der Webspace läuft bis zum ' . formatDate((string) $paidUntil) . ', danach lösche ich ihn.';
    $flashOk = true;
} elseif (isset($_GET['renewed'])) {
    $flash   = 'Die Kündigung ist zurückgenommen. Ihr Webspace läuft weiter.';
    $flashOk = true;
} elseif (isset($_GET['reset'])) {
    $flash   = 'Das Plesk-Passwort ist neu gesetzt. Das alte gilt nicht mehr.';
    $flashOk = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'reset_password' && $sub['plesk_client_id'] && $plesk->isConfigured()) {
        $result = $plesk->resetPassword($sub['plesk_client_id']);
        // db_only: Plesk hat das Passwort nicht übernommen; gespeichert würde es den Kunden aussperren
        if (!empty($result['success']) && empty($result['db_only'])) {
            $db->execute("UPDATE webspace_subscriptions SET plesk_password = ?, updated_at = NOW() WHERE id = ?", [$result['password'], $subId]);
            header('Location: ' . $selfUrl . '&reset=1');   // Neu laden schickt das Formular nicht ein zweites Mal
            exit;
        }
        error_log('[Webspace] Passwort zurücksetzen fehlgeschlagen: ' . ($result['error'] ?? (!empty($result['db_only']) ? 'Plesk hat abgelehnt' : 'unbekannt')));
        $flash = 'Das Passwort ließ sich gerade nicht neu setzen. Bitte versuchen Sie es in ein paar Minuten noch einmal.';
    }

    if ($action === 'cancel' && $canCancel) {
        // Mit Stripe-Abo: zum Periodenende (Stripe beendet es dann, der Webhook löscht den Webspace),
        // gesperrt: sofort, weil die bezahlte Zeit schon vorbei ist
        if (!empty($sub['stripe_subscription_id'])) {
            $stripeResult = $cancelNow
                ? stripe()->cancelSubscription($sub['stripe_subscription_id'])
                : stripe()->updateSubscription($sub['stripe_subscription_id'], ['cancel_at_period_end' => true]);
            if (!$stripeResult['success'] && ($stripeResult['code'] ?? '') !== 'resource_missing') {
                error_log('[Webspace] Stripe-Kündigung fehlgeschlagen: ' . $stripeResult['error']);
                header('Location: ' . $selfUrl . '&error=stripe');
                exit;
            }
        }
        $db->execute("UPDATE webspace_subscriptions SET cancelled_at = NOW() WHERE id = ? AND user_id = ?", [$subId, $userId]);
        if ($cancelNow) {
            webspaceEnd($db->fetch("SELECT * FROM webspace_subscriptions WHERE id = ?", [$subId]));
            header('Location: /dashboard/webspaces?cancelled=1');
            exit;
        }
        header('Location: ' . $selfUrl . '&cancelled=1');
        exit;
    }

    if ($action === 'renew' && $canRenew) {
        if (!empty($sub['stripe_subscription_id'])) {
            $stripeResult = stripe()->updateSubscription($sub['stripe_subscription_id'], ['cancel_at_period_end' => false]);
            if (!$stripeResult['success']) {
                error_log('[Webspace] Kündigung zurücknehmen fehlgeschlagen: ' . $stripeResult['error']);
                $flash = 'Das ließ sich gerade nicht ändern. Bitte versuchen Sie es in ein paar Minuten noch einmal.';
            }
        }
        if ($flash === '' || $flashOk) {
            $db->execute("UPDATE webspace_subscriptions SET cancelled_at = NULL WHERE id = ? AND user_id = ?", [$subId, $userId]);
            header('Location: ' . $selfUrl . '&renewed=1');
            exit;
        }
    }
}

// Direkt anmelden: öffnet sich in einem neuen Tab und schickt die Zugangsdaten per POST an Plesk
if (($_GET['action'] ?? '') === 'login' && $pleskHost !== '') {
    if (!empty($sub['plesk_username']) && !empty($sub['plesk_password'])) {
        header('Cache-Control: no-store');
        ?><!DOCTYPE html>
<html lang="de">
<head><meta charset="utf-8"><title>Weiter zu Plesk …</title><meta name="robots" content="noindex"></head>
<body>
<form id="pf" method="POST" action="<?= htmlspecialchars($pleskHost . '/login_up.php') ?>">
    <input type="hidden" name="login_name" value="<?= htmlspecialchars($sub['plesk_username']) ?>">
    <input type="hidden" name="passwd" value="<?= htmlspecialchars($sub['plesk_password']) ?>">
    <noscript><button type="submit">Weiter zu Plesk</button></noscript>
</form>
<script>document.getElementById('pf').submit();</script>
</body>
</html><?php
        exit;
    }
    $flash = 'Für diesen Webspace ist noch kein Plesk-Passwort hinterlegt. Setzen Sie es unten neu, dann klappt die Anmeldung.';
}

[$statusText, $statusTone] = webspaceStatus($sub);
$ready    = webspaceIsReady($sub);
$ftpLogin = $sub['plesk_ftp_login'] ?: $sub['plesk_username'];
$ftpPwd   = $sub['plesk_ftp_password'] ?: $sub['plesk_password'];

/** Eine Zeile Zugangsdaten: Wert als schreibgeschütztes Feld, Passwörter verdeckt, Knopf zum Kopieren */
$credential = function (string $id, string $label, ?string $value, bool $secret = false): string {
    if ($value === null || $value === '') {
        return '';
    }
    $v = htmlspecialchars($value);
    $l = htmlspecialchars($label);
    return '<div><label for="' . $id . '" class="ds-label">' . $l . '</label><div class="flex items-center gap-1">'
        . '<input type="' . ($secret ? 'password' : 'text') . '" id="' . $id . '" value="' . $v . '" readonly class="font-mono min-w-0" spellcheck="false">'
        . ($secret ? '<button type="button" class="ds-icon-btn shrink-0" data-reveal="' . $id . '" aria-pressed="false" aria-label="' . $l . ' anzeigen"><i class="fas fa-eye" aria-hidden="true"></i></button>' : '')
        . '<button type="button" class="ds-icon-btn shrink-0" data-copy="' . $id . '" aria-label="' . $l . ' kopieren"><i class="fas fa-copy" aria-hidden="true"></i></button>'
        . '</div></div>';
};

$pageTitle = $sub['domain'] . ' - Webspaces';
$pageDescription = 'Zugangsdaten und Paket für ' . $sub['domain'];
ob_start();
?>

<header class="mb-6 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
    <div class="min-w-0">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
            <h1 class="font-display font-extrabold text-3xl break-all"><?= htmlspecialchars($sub['domain']) ?></h1>
            <span class="ds-status <?= $statusTone ?>"><?= htmlspecialchars($statusText) ?></span>
        </div>
        <p class="text-[15px] mt-1" style="color:var(--ds-muted)">
            <a href="/dashboard/webspaces" class="underline" style="color:var(--ds-ink)">Webspaces</a> · <?= htmlspecialchars(webspaceMeta($sub)) ?>
        </p>
    </div>
    <?php if ($ready && $pleskHost !== '' && $sub['plesk_password']): ?>
    <a href="<?= htmlspecialchars($selfUrl) ?>&amp;action=login" target="_blank" rel="noopener" class="ds-btn ds-btn--navy ds-btn--sm self-start sm:self-auto">In Plesk anmelden <i class="fas fa-arrow-up-right-from-square text-xs" aria-hidden="true"></i></a>
    <?php endif; ?>
</header>

<?php if ($flash): ?>
<div class="ds-alert <?= $flashOk ? 'ds-alert--success' : 'ds-alert--error' ?> mb-5 max-w-3xl" role="<?= $flashOk ? 'status' : 'alert' ?>"><i class="fas <?= $flashOk ? 'fa-circle-check' : 'fa-circle-exclamation' ?> mt-0.5" aria-hidden="true"></i><span><?= htmlspecialchars($flash) ?></span></div>
<?php endif; ?>

<div class="flex flex-col gap-6 max-w-3xl">
    <?php if ($canRenew): ?>
    <div class="ds-alert ds-alert--info flex-wrap" role="status"><i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i><span class="flex-1 min-w-[12rem]">Gekündigt. Der Webspace läuft bis zum <?= htmlspecialchars(formatDate((string) $paidUntil)) ?>, danach lösche ich ihn mit allen Dateien, Postfächern und Datenbanken.</span>
        <form method="POST" class="shrink-0"><input type="hidden" name="action" value="renew"><button type="submit" class="ds-btn ds-btn--light ds-btn--sm">Kündigung zurücknehmen</button></form>
    </div>
    <?php endif; ?>
    <?php if ($sub['status'] === 'suspended'): ?>
    <div class="ds-alert ds-alert--error" role="status"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span>Der Webspace ist gesperrt, meist weil eine Abbuchung nicht geklappt hat. Schauen Sie unter <a href="/dashboard/invoices" class="font-semibold underline">Rechnungen</a> nach oder schreiben Sie mir ein <a href="/ticket" class="font-semibold underline">Ticket</a>.</span></div>
    <?php elseif ($sub['status'] === 'active' && !$ready && !$canRenew): ?>
    <div class="ds-alert ds-alert--info" role="status"><i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i><span>Ich richte Ihren Webspace gerade ein. Sobald er bereit ist, stehen hier Ihre Zugangsdaten für Plesk und FTP.</span></div>
    <?php endif; ?>

    <?php if ($sub['plesk_username']): ?>
    <section class="ds-card p-6 sm:p-7" aria-labelledby="plesk-title">
        <h2 id="plesk-title" class="font-display font-bold text-[21px]">Plesk</h2>
        <p class="text-[15px] mt-1 mb-5" style="color:var(--ds-muted)">Damit verwalten Sie Website, E-Mail-Postfächer und Datenbanken<?= $pleskHost !== '' ? ' unter <a href="' . htmlspecialchars($pleskHost) . '" target="_blank" rel="noopener" class="underline break-all" style="color:var(--ds-ink)">' . htmlspecialchars(preg_replace('~^https?://~', '', $pleskHost)) . '</a>' : '' ?>.</p>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $credential('plesk-user', 'Benutzername', $sub['plesk_username']) ?>
            <?= $credential('plesk-pass', 'Passwort', $sub['plesk_password'], true) ?>
        </div>
        <?php if ($sub['plesk_client_id'] && $plesk->isConfigured()): ?>
        <button type="button" class="ds-btn ds-btn--light ds-btn--sm mt-5" data-dialog="resetDialog">Passwort neu setzen</button>
        <?php endif; ?>
    </section>

    <section class="ds-card p-6 sm:p-7" aria-labelledby="ftp-title">
        <h2 id="ftp-title" class="font-display font-bold text-[21px]">FTP</h2>
        <p class="text-[15px] mt-1 mb-5" style="color:var(--ds-muted)">Für Programme wie FileZilla: Server <span class="font-mono break-all" style="color:var(--ds-ink)"><?= htmlspecialchars($sub['domain']) ?></span>, Port <span class="font-mono" style="color:var(--ds-ink)">21</span>.</p>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $credential('ftp-user', 'FTP-Benutzer', $ftpLogin) ?>
            <?= $credential('ftp-pass', 'FTP-Passwort', $ftpPwd, true) ?>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($features = webspaceFeatures((string) $sub['package'])): ?>
    <section class="ds-card p-6 sm:p-7" aria-labelledby="pkg-title">
        <h2 id="pkg-title" class="font-display font-bold text-[21px]">Paket <?= htmlspecialchars($sub['package_name']) ?></h2>
        <dl class="mt-4 grid grid-cols-2 sm:grid-cols-3 gap-x-6 gap-y-3 text-[15px]">
            <?php foreach ($features as $label => $value): ?>
            <div><dt class="text-[13px]" style="color:var(--ds-muted)"><?= $label ?></dt><dd class="font-semibold tabular-nums"><?= htmlspecialchars($value) ?></dd></div>
            <?php endforeach; ?>
        </dl>
    </section>
    <?php endif; ?>

    <?php if ($canCancel): ?>
    <section class="ds-card p-6 sm:p-7" aria-labelledby="cancel-title">
        <h2 id="cancel-title" class="font-display font-bold text-[21px]">Kündigen</h2>
        <p class="text-[15px] mt-1 mb-5" style="color:var(--ds-muted)"><?php if ($cancelNow): ?>Die Kündigung gilt sofort: Die Abbuchung endet, und ich lösche den Webspace mit allen Dateien, Postfächern und Datenbanken. Sichern Sie vorher, was Sie behalten möchten.<?php else: ?>Der Webspace läuft bis zum Ende des bezahlten Monats am <?= htmlspecialchars(formatDate((string) $paidUntil)) ?>, es kommt keine weitere Abbuchung. Danach lösche ich ihn mit allen Dateien, Postfächern und Datenbanken. Bis dahin können Sie die Kündigung zurücknehmen.<?php endif; ?></p>
        <button type="button" class="ds-btn ds-btn--danger ds-btn--sm" data-dialog="cancelDialog">Webspace kündigen</button>
    </section>
    <?php endif; ?>
</div>

<?php if ($sub['plesk_client_id'] && $plesk->isConfigured()): ?>
<dialog id="resetDialog" class="ds-dialog" aria-labelledby="resetTitle">
    <div class="ds-dialog__head">
        <h2 id="resetTitle" class="font-display font-bold text-xl">Plesk-Passwort neu setzen?</h2>
        <form method="dialog"><button class="ds-dialog__close" aria-label="Schließen"><i class="fas fa-xmark" aria-hidden="true"></i></button></form>
    </div>
    <p class="text-[15px]" style="color:var(--ds-muted)">Das alte Passwort gilt danach nicht mehr. Das neue steht anschließend hier.</p>
    <form method="POST" class="flex flex-wrap gap-3 mt-6">
        <input type="hidden" name="action" value="reset_password">
        <button type="submit" class="ds-btn ds-btn--navy">Neu setzen</button>
        <button type="button" class="ds-btn ds-btn--light" data-close>Abbrechen</button>
    </form>
</dialog>
<?php endif; ?>

<?php if ($canCancel): ?>
<dialog id="cancelDialog" class="ds-dialog" aria-labelledby="cancelTitle">
    <div class="ds-dialog__head">
        <h2 id="cancelTitle" class="font-display font-bold text-xl">Webspace kündigen?</h2>
        <form method="dialog"><button class="ds-dialog__close" aria-label="Schließen"><i class="fas fa-xmark" aria-hidden="true"></i></button></form>
    </div>
    <?php if ($cancelNow): ?>
    <p class="text-[15px]" style="color:var(--ds-muted)">Ich lösche <strong class="break-all" style="color:var(--ds-ink)"><?= htmlspecialchars($sub['domain']) ?></strong> sofort mit allen Dateien, Postfächern und Datenbanken. Das lässt sich nicht rückgängig machen.</p>
    <?php else: ?>
    <p class="text-[15px]" style="color:var(--ds-muted)"><strong class="break-all" style="color:var(--ds-ink)"><?= htmlspecialchars($sub['domain']) ?></strong> läuft bis zum <?= htmlspecialchars(formatDate((string) $paidUntil)) ?>. Danach lösche ich ihn mit allen Dateien, Postfächern und Datenbanken; sichern Sie bis dahin, was Sie behalten möchten.</p>
    <?php endif; ?>
    <form method="POST" class="flex flex-col gap-5 mt-5">
        <input type="hidden" name="action" value="cancel">
        <?php if ($cancelNow): ?>
        <label class="flex gap-2.5 items-start text-sm">
            <input type="checkbox" required class="mt-1" data-confirm-delete>
            <span>Ich habe gesichert, was ich behalten möchte.</span>
        </label>
        <?php endif; ?>
        <div class="flex flex-wrap gap-3">
            <button type="submit" class="ds-btn ds-btn--danger"<?= $cancelNow ? ' disabled' : '' ?>><?= $cancelNow ? 'Endgültig kündigen' : 'Kündigen' ?></button>
            <button type="button" class="ds-btn ds-btn--light" data-close>Abbrechen</button>
        </div>
    </form>
</dialog>
<?php endif; ?>

<script>
(function () {
    document.querySelectorAll('[data-dialog]').forEach(function (b) {
        b.addEventListener('click', function () { document.getElementById(b.dataset.dialog).showModal(); });
    });
    document.querySelectorAll('dialog [data-close]').forEach(function (b) {
        b.addEventListener('click', function () { b.closest('dialog').close(); });
    });
    var confirmBox = document.querySelector('[data-confirm-delete]');
    if (confirmBox) confirmBox.addEventListener('change', function () {
        confirmBox.form.querySelector('[type="submit"]').disabled = !confirmBox.checked;
    });

    document.querySelectorAll('[data-reveal]').forEach(function (b) {
        b.addEventListener('click', function () {
            var input = document.getElementById(b.dataset.reveal), show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            b.setAttribute('aria-pressed', show ? 'true' : 'false');
            b.querySelector('i').className = 'fas ' + (show ? 'fa-eye-slash' : 'fa-eye');
        });
    });
    document.querySelectorAll('[data-copy]').forEach(function (b) {
        b.addEventListener('click', function () {
            navigator.clipboard.writeText(document.getElementById(b.dataset.copy).value).then(function () {
                var icon = b.querySelector('i'), label = b.getAttribute('aria-label');
                icon.className = 'fas fa-check';
                b.setAttribute('aria-label', 'Kopiert');
                setTimeout(function () { icon.className = 'fas fa-copy'; b.setAttribute('aria-label', label); }, 1500);
            });
        });
    });
})();
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

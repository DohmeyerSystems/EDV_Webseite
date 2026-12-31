<?php
/**
 * Kündigungsbutton nach § 312k BGB: „Verträge hier kündigen“ führt ohne Anmeldung auf diese Bestätigungsseite.
 * Sie fragt Art der Kündigung (mit Grund bei außerordentlicher), Angaben zur Person, den Vertrag und den Zeitpunkt ab
 * und endet mit der Schaltfläche „jetzt kündigen“. Danach zeigt sie die Erklärung mit Datum und Uhrzeit des Eingangs
 * zum Speichern (Drucken/PDF, Textdatei); die Eingangsbestätigung geht sofort per E-Mail raus (includes/contracts.php).
 * Schutz ohne Anmeldung: verstecktes Feld, Cloudflare Turnstile, Grenzen je Sitzung, IP (als HMAC) und Empfängeradresse.
 * Wer an der Prüfung scheitert, bekommt immer den Weg per E-Mail genannt, damit das Kündigen nie ganz versperrt ist.
 */
require_once __DIR__ . '/../includes/contracts.php';

$pageTitle = 'Verträge hier kündigen – Dohmeyer Systems';
$pageDescription = 'Kündigen Sie einen Vertrag mit Dohmeyer Systems, auch ohne Kundenkonto. Sie bekommen sofort eine Eingangsbestätigung per E-Mail.';

$user      = isLoggedIn() ? getCurrentUser() : null;
$userId    = $user ? (string) $user['id'] : null;
$contracts = $user ? array_values(array_filter(contractsForUser($userId, (string) $user['email']), fn($c) => $c['cancellable'])) : [];
$date      = fn($d) => $d ? date('d.m.Y', strtotime((string) $d)) : '–';
$euro      = fn($v) => number_format((float) $v, 2, ',', '.') . ' €';

// Bestätigung: nur in der Sitzung, die die Erklärung abgegeben hat (oder für das Konto, dem sie gehört)
$record = null;
if (isset($_GET['bestaetigt'])) {
    $ref = (string) $_GET['bestaetigt'];
    $allowed = in_array($ref, $_SESSION['cancellation_refs'] ?? [], true);
    try {
        contractCancellationsEnsureTable();
        $row = getDB()->fetch("SELECT * FROM contract_cancellations WHERE reference = ?", [$ref]);
    } catch (Throwable $e) {
        $row = null;
    }
    if ($row && ($allowed || ($userId && $row['user_id'] === $userId))) {
        $record = $row;
        if ($row['contract_key'] && $row['status'] !== 'auto') {
            [$kind, $id] = explode(':', $row['contract_key']) + [1 => 0];
            $table = ['service' => 'service_subscriptions', 'license' => 'license_subscriptions', 'hostdesk' => 'hostdesk_subscriptions',
                      'webspace' => 'webspace_subscriptions', 'discord_bot' => 'discord_bot_subscriptions'][$kind] ?? null;
            if ($table) {
                try {
                    $sub = getDB()->fetch("SELECT current_period_end, next_billing_date FROM $table WHERE id = ?", [(int) $id]);
                    $record['earliest'] = $sub['current_period_end'] ?? $sub['next_billing_date'] ?? null;
                } catch (Throwable $e) {
                }
            }
        }
        if (isset($_GET['download'])) {
            $text = "Kündigung bei Dohmeyer Systems\r\n\r\n";
            foreach (contractCancellationFields($record) as $k => $v) {
                $text .= $k . ':' . str_repeat(' ', max(1, 19 - mb_strlen($k))) . str_replace("\n", "\r\n" . str_repeat(' ', 20), (string) $v) . "\r\n";
            }
            $text .= "\r\n" . contractCancellationEndText($record) . "\r\n\r\nDohmeyer Systems, Inh. Phil Dohmeyer, Im Grützeberg 2, 31535 Neustadt am Rübenberge, " . SITE_EMAIL . "\r\n";
            header('Content-Type: text/plain; charset=utf-8');
            header('Content-Disposition: attachment; filename="Kuendigung-' . preg_replace('/[^A-Za-z0-9-]/', '', $record['reference']) . '.txt"');
            echo $text;
            exit;
        }
    }
}

$errors = [];
$form = [
    'name'            => $user ? trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) : '',
    'email'           => $user['email'] ?? '',
    'customer_number' => '',
    'contract'        => (string) ($_GET['vertrag'] ?? ''),
    'contract_text'   => '',
    'kind'            => 'ordentlich',
    'reason'          => '',
    'timing'          => 'next',
    'requested_date'  => '',
];
if (!$contracts) {
    $form['contract'] = '';
} elseif ($form['contract'] === '' || !in_array($form['contract'], array_column($contracts, 'key'), true)) {
    $form['contract'] = count($contracts) === 1 ? $contracts[0]['key'] : '';
}

$turnstileOn = !$userId && defined('TURNSTILE_SITE_KEY') && TURNSTILE_SITE_KEY !== '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$record) {
    $form = array_merge($form, array_intersect_key($_POST, $form));
    // Ausgefülltes Feld, das Menschen nicht sehen: Bot. Er bekommt dieselbe Antwort wie ein Fehler, nur ohne Hinweis.
    $isBot = trim((string) ($_POST['website'] ?? '')) !== '';
    $recent = array_filter($_SESSION['cancellation_times'] ?? [], fn($t) => $t > time() - 3600);
    if ($isBot) {
        $errors['form'] = 'Die Kündigung ließ sich nicht absenden. Bitte laden Sie die Seite neu und versuchen Sie es noch einmal.';
    } elseif (count($recent) >= 10) {
        $errors['form'] = 'Sie haben in der letzten Stunde schon viele Kündigungen abgeschickt. Bitte schreiben Sie mir für weitere an ' . SITE_EMAIL . '.';
    } elseif (!$userId && $turnstileOn && !verifyTurnstile((string) ($_POST['cf-turnstile-response'] ?? ''), $_SERVER['REMOTE_ADDR'] ?? '')) {
        // Angemeldete haben die Prüfung schon beim Login bestanden; Gäste bestätigen hier, dass sie ein Mensch sind
        $errors['form'] = 'Die Sicherheitsprüfung hat nicht geklappt. Bitte bestätigen Sie sie unten noch einmal und senden Sie erneut ab. '
            . 'Lädt sie nicht (etwa wegen eines Werbeblockers), kündigen Sie einfach per E-Mail an ' . SITE_EMAIL . '.';
    } else {
        [$data, $errors] = contractCancellationValidate($_POST, $contracts);
        if (!$errors) {
            try {
                $remember = function (string $ref) use ($recent): void {
                    $_SESSION['cancellation_refs'] = array_slice(array_merge($_SESSION['cancellation_refs'] ?? [], [$ref]), -20);
                    $_SESSION['cancellation_times'] = array_merge($recent, [time()]);
                    header('Location: /kuendigen?bestaetigt=' . rawurlencode($ref));
                    exit;
                };
                // Doppelt abgeschickt: dieselbe Erklärung zeigen statt einer zweiten Kündigung und zweiten Mail
                if ($dup = contractCancellationRecentDuplicate($data, $userId)) $remember($dup);
                $ipHash = $userId ? null : contractCancellationIpHash($_SERVER['REMOTE_ADDR'] ?? '');
                $limit = $userId ? null : contractCancellationGuestLimit($data['email'], $ipHash);
                if ($limit) {
                    $errors['form'] = $limit;
                } else {
                    $remember(contractCancellationSubmit($data, $userId, $ipHash)['reference']);
                }
            } catch (Throwable $e) {
                error_log('[Kündigung] Speichern fehlgeschlagen: ' . $e->getMessage());
                $errors['form'] = 'Die Kündigung ließ sich gerade nicht speichern. Bitte versuchen Sie es noch einmal oder kündigen Sie per E-Mail an ' . SITE_EMAIL . '.';
            }
        }
    }
}

$fieldError = function (string $name) use ($errors): string {
    if (empty($errors[$name])) return '';
    return '<p id="' . $name . '-error" class="ds-field-error"><i class="fas fa-circle-exclamation text-xs" aria-hidden="true"></i><span>'
        . htmlspecialchars($errors[$name]) . '</span></p>';
};
$invalid = fn(string $name) => !empty($errors[$name]) ? ' aria-invalid="true" aria-describedby="' . $name . '-error"' : '';
$v = fn(string $name) => htmlspecialchars((string) ($form[$name] ?? ''));

ob_start();
?>
<section class="py-12 md:py-16">
    <div class="ds-container" style="max-width:760px">

<?php if ($record):
    $fields = contractCancellationFields($record); ?>
        <style>@media print { #top-fixed, footer, #cookie-banner { display: none !important; } #main-content { padding-top: 0 !important; } }</style>
        <header class="mb-6">
            <p class="text-sm font-semibold mb-2 flex items-center gap-2" style="color:var(--ds-success)"><i class="fas fa-circle-check" aria-hidden="true"></i> Kündigung eingegangen</p>
            <h1 class="font-display text-3xl md:text-[40px] font-extrabold leading-tight mb-3">Ihre Kündigung ist bei mir angekommen</h1>
            <p class="text-[15px] leading-relaxed" style="color:var(--ds-muted)">
                Eine Bestätigung mit diesem Inhalt ist an <strong style="color:var(--ds-ink)"><?= htmlspecialchars($record['email']) ?></strong> unterwegs.
                Speichern Sie diese Seite zusätzlich als Nachweis.
            </p>
        </header>

        <div class="ds-card p-6 md:p-8 mb-6" id="erklaerung">
            <h2 class="font-display text-xl font-bold mb-4">Ihre Kündigungserklärung</h2>
            <dl class="grid sm:grid-cols-[11rem_minmax(0,1fr)] gap-x-6 gap-y-2 text-[15px]">
                <?php foreach ($fields as $k => $val): ?>
                    <dt class="font-semibold" style="color:var(--ds-muted)"><?= htmlspecialchars($k) ?></dt>
                    <dd class="break-words mb-2 sm:mb-0"><?= nl2br(htmlspecialchars((string) $val)) ?></dd>
                <?php endforeach; ?>
            </dl>
            <div class="ds-alert ds-alert--info mt-6" role="status">
                <i class="fas fa-calendar-check mt-0.5" aria-hidden="true"></i>
                <span><?= htmlspecialchars(contractCancellationEndText($record)) ?></span>
            </div>
            <p class="text-sm mt-4" style="color:var(--ds-muted)">Empfänger: Dohmeyer Systems, Inh. Phil Dohmeyer, Im Grützeberg 2, 31535 Neustadt am Rübenberge</p>
        </div>

        <div class="flex flex-wrap gap-3 print:hidden">
            <button type="button" class="ds-btn ds-btn--navy" onclick="window.print()"><i class="fas fa-print text-sm" aria-hidden="true"></i> Drucken oder als PDF speichern</button>
            <a class="ds-btn ds-btn--light" href="/kuendigen?bestaetigt=<?= rawurlencode($record['reference']) ?>&amp;download=1"><i class="fas fa-download text-sm" aria-hidden="true"></i> Als Textdatei herunterladen</a>
            <?php if ($userId): ?><a class="ds-btn ds-btn--light" href="/dashboard/vertraege">Zu meinen Verträgen</a><?php endif; ?>
        </div>

<?php else: ?>
        <header class="mb-8">
            <h1 class="font-display text-3xl md:text-[40px] font-extrabold leading-tight mb-3">Verträge hier kündigen</h1>
            <p class="text-[15px] leading-relaxed" style="color:var(--ds-muted)">
                Hier kündigen Sie einen laufenden Vertrag, auch ohne Kundenkonto. Nach dem Absenden sehen Sie Ihre Erklärung mit Datum und Uhrzeit
                und bekommen sofort eine Bestätigung per E-Mail.
            </p>
        </header>

        <?php if (!empty($errors['form'])): ?>
            <div class="ds-alert ds-alert--error mb-6" role="alert"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span><?= htmlspecialchars($errors['form']) ?></span></div>
        <?php elseif ($errors): ?>
            <div class="ds-alert ds-alert--error mb-6" role="alert" tabindex="-1" data-error-summary><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span>Bitte prüfen Sie die markierten Angaben.</span></div>
        <?php endif; ?>

        <form method="POST" action="/kuendigen" class="ds-form flex flex-col gap-8" novalidate>
            <!-- Für Menschen unsichtbar; wer es ausfüllt, ist ein Bot -->
            <div class="absolute -left-[9999px]" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

            <fieldset class="flex flex-col gap-3">
                <legend class="font-display text-xl font-bold mb-3">1. Welchen Vertrag kündigen Sie?</legend>
                <?php if ($contracts): ?>
                    <?php foreach ($contracts as $c): $id = 'c-' . str_replace(':', '-', $c['key']); ?>
                        <label class="ds-choice" for="<?= $id ?>">
                            <input type="radio" id="<?= $id ?>" name="contract" value="<?= htmlspecialchars($c['key']) ?>" <?= $form['contract'] === $c['key'] ? 'checked' : '' ?>>
                            <span class="flex-1 min-w-0">
                                <span class="block font-semibold"><?= htmlspecialchars($c['title']) ?></span>
                                <span class="block text-sm" style="color:var(--ds-muted)">
                                    <?= htmlspecialchars(contractKindLabel($c['kind'])) ?><?= $c['detail'] ? ' · ' . htmlspecialchars($c['detail']) : '' ?>
                                    <?= $c['price'] !== null ? ' · ' . $euro($c['price']) . (($c['period'] ?? 'month') === 'year' ? ' im Jahr' : ' im Monat') : '' ?>
                                    <?= $c['paid_until'] ? ' · bezahlt bis ' . $date($c['paid_until']) : '' ?>
                                </span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                    <label class="ds-choice" for="c-other">
                        <input type="radio" id="c-other" name="contract" value="other" <?= $form['contract'] === 'other' ? 'checked' : '' ?>>
                        <span class="block font-semibold">Ein anderer Vertrag</span>
                    </label>
                    <?= $fieldError('contract') ?>
                <?php else: ?>
                    <?php if (!$user): ?>
                        <p class="text-[15px]" style="color:var(--ds-muted)">
                            Mit Kundenkonto? <a href="/login?redirect=<?= rawurlencode('/kuendigen') ?>" class="underline underline-offset-2 font-semibold" style="color:var(--ds-navy-600)">Melden Sie sich an</a>,
                            dann wählen Sie den Vertrag aus der Liste. Es geht aber auch ohne.
                        </p>
                    <?php endif; ?>
                    <input type="hidden" name="contract" value="other">
                <?php endif; ?>
                <div data-contract-text <?= $contracts && $form['contract'] !== 'other' ? 'hidden' : '' ?>>
                    <label for="contract_text" class="ds-label">Vertrag</label>
                    <p class="ds-hint" id="contract_text-hint">Zum Beispiel Paket und Domain, Server- oder Bot-Name, Vertrags- oder Rechnungsnummer.</p>
                    <input type="text" id="contract_text" name="contract_text" maxlength="400" value="<?= $v('contract_text') ?>"<?= $invalid('contract_text') ?: ' aria-describedby="contract_text-hint"' ?>>
                    <?= $fieldError('contract_text') ?>
                </div>
            </fieldset>

            <fieldset class="flex flex-col gap-3">
                <legend class="font-display text-xl font-bold mb-3">2. Art der Kündigung</legend>
                <label class="ds-choice" for="kind-ordentlich">
                    <input type="radio" id="kind-ordentlich" name="kind" value="ordentlich" <?= $form['kind'] !== 'ausserordentlich' ? 'checked' : '' ?>>
                    <span><span class="block font-semibold">Ordentliche Kündigung</span>
                    <span class="block text-sm" style="color:var(--ds-muted)">Zum Ende der Laufzeit, bei Monatsverträgen zum Ende des bezahlten Monats.</span></span>
                </label>
                <label class="ds-choice" for="kind-ausserordentlich">
                    <input type="radio" id="kind-ausserordentlich" name="kind" value="ausserordentlich" <?= $form['kind'] === 'ausserordentlich' ? 'checked' : '' ?>>
                    <span><span class="block font-semibold">Außerordentliche Kündigung</span>
                    <span class="block text-sm" style="color:var(--ds-muted)">Fristlos aus wichtigem Grund.</span></span>
                </label>
                <div data-reason <?= $form['kind'] === 'ausserordentlich' ? '' : 'hidden' ?>>
                    <label for="reason" class="ds-label">Wichtiger Grund</label>
                    <textarea id="reason" name="reason" rows="4" maxlength="4000"<?= $invalid('reason') ?>><?= $v('reason') ?></textarea>
                    <?= $fieldError('reason') ?>
                </div>
            </fieldset>

            <fieldset class="flex flex-col gap-3">
                <legend class="font-display text-xl font-bold mb-3">3. Zu wann?</legend>
                <label class="ds-choice" for="timing-next">
                    <input type="radio" id="timing-next" name="timing" value="next" <?= $form['timing'] !== 'date' ? 'checked' : '' ?>>
                    <span class="block font-semibold">Zum nächstmöglichen Zeitpunkt</span>
                </label>
                <label class="ds-choice" for="timing-date">
                    <input type="radio" id="timing-date" name="timing" value="date" <?= $form['timing'] === 'date' ? 'checked' : '' ?>>
                    <span class="block font-semibold">Zu einem bestimmten Datum</span>
                </label>
                <div data-date <?= $form['timing'] === 'date' ? '' : 'hidden' ?>>
                    <label for="requested_date" class="ds-label">Datum</label>
                    <input type="date" id="requested_date" name="requested_date" min="<?= date('Y-m-d') ?>" value="<?= $v('requested_date') ?>" class="max-w-xs"<?= $invalid('requested_date') ?>>
                    <?= $fieldError('requested_date') ?>
                </div>
            </fieldset>

            <fieldset class="flex flex-col gap-4">
                <legend class="font-display text-xl font-bold mb-3">4. Ihre Angaben</legend>
                <div>
                    <label for="name" class="ds-label">Name</label>
                    <input type="text" id="name" name="name" autocomplete="name" maxlength="200" required value="<?= $v('name') ?>"<?= $invalid('name') ?>>
                    <?= $fieldError('name') ?>
                </div>
                <div>
                    <label for="email" class="ds-label">E-Mail-Adresse</label>
                    <p class="ds-hint" id="email-hint">An diese Adresse geht die Bestätigung. Am besten die, unter der Sie den Vertrag abgeschlossen haben.</p>
                    <input type="email" id="email" name="email" autocomplete="email" maxlength="255" required value="<?= $v('email') ?>"<?= $invalid('email') ?: ' aria-describedby="email-hint"' ?>>
                    <?= $fieldError('email') ?>
                </div>
                <div>
                    <label for="customer_number" class="ds-label">Kunden- oder Vertragsnummer <span class="font-normal" style="color:var(--ds-muted)">(optional)</span></label>
                    <input type="text" id="customer_number" name="customer_number" maxlength="100" value="<?= $v('customer_number') ?>"<?= $invalid('customer_number') ?>>
                    <?= $fieldError('customer_number') ?>
                </div>
            </fieldset>

            <div class="border-t pt-6" style="border-color:var(--ds-border)">
                <?php if ($turnstileOn): ?>
                <div class="mb-5">
                    <div class="cf-turnstile" data-sitekey="<?= htmlspecialchars(TURNSTILE_SITE_KEY) ?>" data-theme="light" data-language="de"
                         data-callback="kTsOk" data-error-callback="kTsFail" data-expired-callback="kTsFail" data-timeout-callback="kTsFail"></div>
                    <p id="turnstile-error" class="ds-hint mt-2" hidden>
                        Die Sicherheitsprüfung lädt nicht, oft wegen eines Werbeblockers. Laden Sie die Seite neu oder kündigen Sie per E-Mail an
                        <a href="mailto:<?= SITE_EMAIL ?>" class="underline underline-offset-2"><?= SITE_EMAIL ?></a>; das ist genauso wirksam.
                    </p>
                </div>
                <?php endif; ?>
                <button type="submit" class="ds-btn ds-btn--navy w-full sm:w-auto text-base">jetzt kündigen</button>
                <p class="text-sm mt-3" style="color:var(--ds-muted)">
                    Mit dem Klick ist Ihre Kündigung abgegeben. Fragen dazu beantworte ich unter <a href="mailto:<?= SITE_EMAIL ?>" class="underline underline-offset-2"><?= SITE_EMAIL ?></a>.
                </p>
            </div>
        </form>
<?php endif; ?>
    </div>
</section>

<?php if (!$record): ?>
<script>
(() => {
    const form = document.querySelector('form.ds-form');
    if (!form) return;
    const toggle = (name, value, selector) => {
        const box = form.querySelector(selector);
        if (!box) return;
        const sync = () => {
            const checked = form.querySelector('input[name="' + name + '"]:checked');
            box.hidden = !checked || checked.value !== value;
        };
        form.querySelectorAll('input[name="' + name + '"]').forEach(r => r.addEventListener('change', sync));
        sync();
    };
    if (form.querySelector('input[type="radio"][name="contract"]')) toggle('contract', 'other', '[data-contract-text]');
    toggle('kind', 'ausserordentlich', '[data-reason]');
    toggle('timing', 'date', '[data-date]');
    const tsError = document.getElementById('turnstile-error');
    if (tsError) {
        window.kTsOk = () => { tsError.hidden = true; };
        window.kTsFail = () => { tsError.hidden = false; };
        setTimeout(() => { if (typeof turnstile === 'undefined') tsError.hidden = false; }, 6000);
    }
    const summary = document.querySelector('[data-error-summary]');
    const firstInvalid = form.querySelector('[aria-invalid="true"]');
    if (firstInvalid) firstInvalid.focus(); else if (summary) summary.focus();
})();
</script>
<?php endif; ?>
<?php
$content = ob_get_clean();
if ($turnstileOn && !$record) {
    $extraHead = '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>';
}
$hideFooterCta = true;   // beim Kündigen keine Werbung für neue Projekte
include __DIR__ . '/../templates/layout.php';

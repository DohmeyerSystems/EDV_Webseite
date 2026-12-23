<?php
/**
 * Monats-Paket aus dem Service-Katalog direkt buchen (price_model = monthly): lokales Abo anlegen, dann Stripe
 * Checkout im Modus subscription. Bezahlt, bereitgestellt und verlängert wird über den Webhook
 * (includes/subscriptions.php, Typ service). Gekündigt wird im Kundenbereich unter „Abos“ (Stripe-Kundenportal).
 */
require_once __DIR__ . '/../includes/service-catalog.php';
require_once __DIR__ . '/../includes/subscriptions.php';
require_once __DIR__ . '/../includes/maintenance-terms.php';

$service = isset($_GET['service']) ? getService((int) $_GET['service']) : null;
if (!$service || !serviceIsMonthly($service) || (isset($service['is_active']) && !$service['is_active'])) {
    header('Location: /services');
    exit;
}
$target = '/service-abo?service=' . (int) $service['id'];
// Wartungspakete: Wartungsbedingungen (Teil A und B) werden Vertragsbestandteil
$isMaintenance = maintenanceTermsApply($service);
$termsMissing = $isMaintenance ? 'Bitte stimmen Sie den AGB und den Wartungsbedingungen zu.' : 'Bitte stimmen Sie den AGB zu.';
// Abgemeldet sieht man das Paket mit Preis und Bedingungen; gebucht wird nach Anmeldung oder Registrierung
$loggedIn = isLoggedIn();
$db      = getDB();
$userId  = $_SESSION['user_id'] ?? null;
$error   = '';
$fieldErrors = [];   // Häkchen, die fehlen: eigener Feldfehler statt Browser-Blase
$billing = $loggedIn ? $db->fetch("SELECT * FROM user_billing_addresses WHERE user_id = ?", [$userId]) : null;
// Ohne Anschrift kann Haben die Rechnung nicht festschreiben
$hasAddress = $billing && trim((string) $billing['street']) !== '' && trim((string) $billing['zip']) !== '' && trim((string) $billing['city']) !== '';
$running = $loggedIn ? $db->fetch("SELECT id, status FROM service_subscriptions WHERE user_id = ? AND service_id = ? AND status IN ('active', 'past_due')
                       ORDER BY id DESC LIMIT 1", [$userId, $service['id']]) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$loggedIn) {
    header('Location: /login?redirect=' . urlencode($target));
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$running) {
    $note = trim((string) ($_POST['note'] ?? ''));
    if (!$hasAddress) {
        $error = 'Bitte hinterlegen Sie zuerst Ihre Rechnungsanschrift im Profil.';
    } elseif (empty($_POST['accept_terms']) || empty($_POST['accept_start'])) {
        if (empty($_POST['accept_terms'])) $fieldErrors['accept_terms'] = $termsMissing;
        if (empty($_POST['accept_start'])) $fieldErrors['accept_start'] = 'Ohne diese Bestätigung kann ich erst nach 14 Tagen anfangen. Bitte bestätigen Sie den früheren Beginn.';
    } elseif (mb_strlen($note) > 1000) {
        $error = 'Der Hinweis ist zu lang (höchstens 1.000 Zeichen).';
    } elseif (!stripeConfigured()) {
        $error = 'Die Zahlung ist gerade nicht verfügbar. Bitte versuchen Sie es später erneut.';
    } else {
        // Eine offene, nie bezahlte Buchung desselben Services wiederverwenden statt eine zweite anzulegen
        $pending = $db->fetch("SELECT id FROM service_subscriptions WHERE user_id = ? AND service_id = ? AND status = 'pending'
                               AND stripe_subscription_id IS NULL ORDER BY id DESC LIMIT 1", [$userId, $service['id']]);
        if ($pending) {
            $localId = (int) $pending['id'];
            $db->execute("UPDATE service_subscriptions SET service_name = ?, monthly_price = ?, customer_note = ?, consent_at = NOW() WHERE id = ?",
                [$service['name'], $service['base_price'], $note, $localId]);
        } else {
            $db->execute("INSERT INTO service_subscriptions (user_id, service_id, service_name, monthly_price, customer_note, status, consent_at, created_at)
                          VALUES (?, ?, ?, ?, ?, 'pending', NOW(), NOW())", [$userId, $service['id'], $service['name'], $service['base_price'], $note]);
            $localId = (int) $db->lastInsertId();
        }
        $checkout = subscriptionStartCheckout('service', $localId);
        if ($checkout['success']) {
            header('Location: ' . $checkout['url']);
            exit;
        }
        error_log('[Service-Abo] Checkout fehlgeschlagen: ' . ($checkout['error'] ?? ''));
        $error = 'Die Zahlung konnte nicht gestartet werden. Bitte versuchen Sie es erneut.';
    }
}

$features = json_decode((string) $service['features'], true) ?: [];
$price    = servicePriceParts($service);
$pageTitle = $service['name'] . ' buchen – Dohmeyer Systems';
$pageDescription = $service['description'];
$hideFooterCta = true;

ob_start();
?>

<section class="py-12 md:py-16">
    <div class="ds-container" style="max-width:960px">
        <a href="/services" class="inline-flex items-center gap-2 text-sm font-semibold mb-6" style="color:var(--ds-navy-600)"><i class="fas fa-arrow-left text-xs" aria-hidden="true"></i> Alle Leistungen</a>

        <div class="grid gap-6 md:grid-cols-[1fr_1.1fr] [&>*]:min-w-0">
            <article class="ds-card p-7 flex flex-col gap-4" aria-labelledby="svc-title">
                <h1 id="svc-title" class="font-display text-3xl font-extrabold"><?= htmlspecialchars($service['name']) ?></h1>
                <p class="text-[15px] leading-relaxed" style="color:var(--ds-muted)"><?= htmlspecialchars($service['description']) ?></p>
                <?php if ($features): ?>
                    <ul class="grid gap-2 text-sm">
                        <?php foreach ($features as $f): ?>
                            <li class="flex gap-2.5 items-start"><i class="fas fa-check text-xs mt-1 ds-check" aria-hidden="true"></i><span><?= htmlspecialchars($f) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <div class="mt-auto pt-4" style="border-top:1px solid var(--ds-border)">
                    <strong class="font-display text-[32px] leading-none"><?= $price['amount'] ?></strong>
                    <span class="text-sm" style="color:var(--ds-muted)"><?= htmlspecialchars($price['suffix']) ?></span>
                    <p class="text-xs mt-1" style="color:var(--ds-muted)">Monatlich im Voraus, monatlich kündbar. <?= htmlspecialchars(priceTaxNote(false)) ?></p>
                    <?php if ($isMaintenance): ?>
                        <p class="text-xs mt-2" style="color:var(--ds-muted)">Was genau enthalten ist, mit Reaktionszeiten und Sicherungen: <a href="/wartungsbedingungen#<?= str_starts_with($service['slug'], 'minecraft') ? 'b3' : 'b1' ?>" class="underline underline-offset-2">Wartungsbedingungen</a>.</p>
                    <?php endif; ?>
                </div>
            </article>

            <div class="ds-card p-7">
                <?php if (!$loggedIn): ?>
                    <h2 class="font-display text-xl font-bold mb-2">Abo buchen</h2>
                    <p class="text-[15px] mb-4" style="color:var(--ds-muted)">Zum Buchen brauchen Sie ein Kundenkonto. Dort verwalten und kündigen Sie das Abo später auch. Nach dem Anlegen geht es direkt hier weiter.</p>
                    <div class="text-sm leading-relaxed flex flex-col gap-1 mb-5" style="color:var(--ds-muted)">
                        <p><strong style="color:var(--ds-ink)">Erste Abbuchung bei der Buchung: <?= $price['amount'] ?></strong>, danach jeden Monat im Voraus.</p>
                        <p>Kündbar jederzeit zum Ende des laufenden Monats, im Kundenbereich. Bezahlung über Stripe (Karte, SEPA-Lastschrift u. a.).</p>
                    </div>
                    <div class="flex flex-col sm:flex-row gap-3">
                        <a href="/register?redirect=<?= rawurlencode($target) ?>" class="ds-btn ds-btn--gold justify-center">Konto anlegen und buchen <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i></a>
                        <a href="/login?redirect=<?= rawurlencode($target) ?>" class="ds-btn ds-btn--light justify-center">Ich habe schon ein Konto</a>
                    </div>
                <?php elseif ($running): ?>
                    <h2 class="font-display text-xl font-bold mb-2">Schon gebucht</h2>
                    <p class="text-[15px] mb-5" style="color:var(--ds-muted)">Sie haben dieses Paket bereits als Abo. Verwalten und kündigen können Sie es im Kundenbereich.</p>
                    <a href="/dashboard/abos" class="ds-btn ds-btn--navy">Zu meinen Abos</a>
                <?php else: ?>
                    <h2 class="font-display text-xl font-bold mb-4">Abo buchen</h2>
                    <?php if ($error): ?>
                        <div class="ds-alert ds-alert--error mb-4" role="alert"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span><?= htmlspecialchars($error) ?></span></div>
                    <?php endif; ?>
                    <?php if (!$hasAddress): ?>
                        <div class="ds-alert ds-alert--info mb-4"><i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i>
                            <span>Für die Rechnung brauche ich Ihre Anschrift. <a href="/dashboard/profile?return=<?= rawurlencode($target) ?>#rechnungsanschrift" class="font-semibold underline">Anschrift ergänzen</a>, danach kommen Sie hierher zurück.</span>
                        </div>
                    <?php endif; ?>
                    <form method="POST" class="ds-form flex flex-col gap-4" novalidate data-consent-form>
                        <div>
                            <label for="note" class="block text-sm font-semibold mb-1.5">Was soll ich vor dem Start wissen? <span class="font-normal" style="color:var(--ds-muted)">(optional)</span></label>
                            <textarea id="note" name="note" rows="4" maxlength="1000"
                                      placeholder="z. B. Adresse der Website oder des Servers, Ansprechpartner, besondere Wünsche"><?= htmlspecialchars($_POST['note'] ?? '') ?></textarea>
                        </div>
                        <div class="text-sm leading-relaxed flex flex-col gap-1 rounded-lg px-4 py-3" style="color:var(--ds-muted);background:var(--ds-info-bg)">
                            <p><strong style="color:var(--ds-ink)">Erste Abbuchung heute: <?= $price['amount'] ?></strong>, danach jeden Monat im Voraus.</p>
                            <p>Kündbar jederzeit zum Ende des laufenden Monats, im Kundenbereich. Bezahlung über Stripe (Karte, SEPA-Lastschrift u. a.).</p>
                        </div>
                        <?php foreach ([
                            'accept_terms' => 'Ich akzeptiere die <a href="/agb" target="_blank" class="underline">AGB</a>'
                                . ($isMaintenance ? ' und die <a href="/wartungsbedingungen" target="_blank" class="underline">Wartungsbedingungen</a>' : '')
                                . ' und habe die <a href="/datenschutz" target="_blank" class="underline">Datenschutzerklärung</a> gelesen.',
                            'accept_start' => 'Ich verlange ausdrücklich, dass Dohmeyer Systems vor Ende der <a href="/widerruf" target="_blank" class="underline">Widerrufsfrist</a> mit der Leistung beginnt.
                                Mir ist bekannt, dass ich bei einem Widerruf für die bis dahin erbrachten Leistungen anteilig Wertersatz leiste.',
                        ] as $name => $text): $err = $fieldErrors[$name] ?? ''; ?>
                            <div>
                                <label class="flex gap-2.5 items-start text-sm">
                                    <input type="checkbox" name="<?= $name ?>" value="1" required class="mt-1" aria-describedby="<?= $name ?>-error"
                                           <?= $err ? 'aria-invalid="true"' : '' ?> <?= !empty($_POST[$name]) ? 'checked' : '' ?>>
                                    <span><?= $text ?></span>
                                </label>
                                <p id="<?= $name ?>-error" class="ds-field-error ml-[30px]" <?= $err ? '' : 'hidden' ?>><i class="fas fa-circle-exclamation text-xs" aria-hidden="true"></i><span><?= htmlspecialchars($err ?: ($name === 'accept_terms' ? $termsMissing : 'Ohne diese Bestätigung kann ich erst nach 14 Tagen anfangen. Bitte bestätigen Sie den früheren Beginn.')) ?></span></p>
                            </div>
                        <?php endforeach; ?>
                        <button type="submit" class="ds-btn ds-btn--gold justify-center" <?= $hasAddress ? '' : 'disabled' ?>>
                            Zahlungspflichtig buchen – weiter zu Stripe <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<script>
// Fehlende Häkchen: Fehler unter dem Häkchen zeigen und dorthin springen, statt der Browser-Blase
document.querySelectorAll('[data-consent-form]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
        var first = null;
        form.querySelectorAll('input[type="checkbox"][required]').forEach(function (box) {
            var msg = document.getElementById(box.getAttribute('aria-describedby'));
            var missing = !box.checked;
            msg.hidden = !missing;
            if (missing) { box.setAttribute('aria-invalid', 'true'); first = first || box; } else { box.removeAttribute('aria-invalid'); }
        });
        if (first) { e.preventDefault(); first.focus(); }
    });
    form.querySelectorAll('input[type="checkbox"][required]').forEach(function (box) {
        box.addEventListener('change', function () {
            if (box.checked) { document.getElementById(box.getAttribute('aria-describedby')).hidden = true; box.removeAttribute('aria-invalid'); }
        });
    });
});
</script>

<?php
$content = ob_get_clean();
$navCta = 'ghost';   // eigene verbindliche Aktion: Zahlungspflichtig buchen
include 'templates/layout.php';

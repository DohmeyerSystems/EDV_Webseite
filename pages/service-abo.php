<?php
/**
 * Monats-Paket aus dem Service-Katalog direkt buchen (price_model = monthly): lokales Abo anlegen, dann Stripe
 * Checkout im Modus subscription. Bezahlt, bereitgestellt und verlängert wird über den Webhook
 * (includes/subscriptions.php, Typ service). Gekündigt wird im Kundenbereich unter „Abos“ (Stripe-Kundenportal).
 */
require_once __DIR__ . '/../includes/service-catalog.php';
require_once __DIR__ . '/../includes/subscriptions.php';

$service = isset($_GET['service']) ? getService((int) $_GET['service']) : null;
if (!$service || !serviceIsMonthly($service) || (isset($service['is_active']) && !$service['is_active'])) {
    header('Location: /services');
    exit;
}
$target = '/service-abo?service=' . (int) $service['id'];
if (!isLoggedIn()) {
    header('Location: /login?redirect=' . urlencode($target));
    exit;
}

$db      = getDB();
$userId  = $_SESSION['user_id'];
$error   = '';
$billing = $db->fetch("SELECT * FROM user_billing_addresses WHERE user_id = ?", [$userId]);
// Ohne Anschrift kann Haben die Rechnung nicht festschreiben
$hasAddress = $billing && trim((string) $billing['street']) !== '' && trim((string) $billing['zip']) !== '' && trim((string) $billing['city']) !== '';
$running = $db->fetch("SELECT id, status FROM service_subscriptions WHERE user_id = ? AND service_id = ? AND status IN ('active', 'past_due')
                       ORDER BY id DESC LIMIT 1", [$userId, $service['id']]);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$running) {
    $note = trim((string) ($_POST['note'] ?? ''));
    if (!$hasAddress) {
        $error = 'Bitte hinterlege zuerst deine Rechnungsanschrift im Profil.';
    } elseif (empty($_POST['accept_terms']) || empty($_POST['accept_start'])) {
        $error = 'Bitte bestätige AGB und Datenschutz sowie den Beginn vor Ablauf der Widerrufsfrist.';
    } elseif (mb_strlen($note) > 1000) {
        $error = 'Der Hinweis ist zu lang (höchstens 1.000 Zeichen).';
    } elseif (!stripeConfigured()) {
        $error = 'Die Zahlung ist gerade nicht verfügbar. Bitte versuche es später erneut.';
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
        $error = 'Die Zahlung konnte nicht gestartet werden. Bitte versuche es erneut.';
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
        <a href="/services" class="inline-flex items-center gap-2 text-sm font-semibold mb-6" style="color:#1F3A66"><i class="fas fa-arrow-left text-xs" aria-hidden="true"></i> Alle Services</a>

        <div class="grid gap-6 md:grid-cols-[1fr_1.1fr]">
            <article class="ds-card p-7 flex flex-col gap-4" aria-labelledby="svc-title">
                <span class="text-xs font-bold tracking-[.1em] uppercase" style="color:#8A6A2C"><?= htmlspecialchars(serviceCategoryLabel($service['category'])) ?></span>
                <h1 id="svc-title" class="font-display text-3xl font-extrabold"><?= htmlspecialchars($service['name']) ?></h1>
                <p class="text-[15px] leading-relaxed" style="color:#556274"><?= htmlspecialchars($service['description']) ?></p>
                <?php if ($features): ?>
                    <ul class="grid gap-2 text-sm">
                        <?php foreach ($features as $f): ?>
                            <li class="flex gap-2.5 items-start"><i class="fas fa-check text-xs mt-1" style="color:#15803D" aria-hidden="true"></i><span><?= htmlspecialchars($f) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <div class="mt-auto pt-4" style="border-top:1px solid #E1E6EE">
                    <strong class="font-display text-[32px] leading-none"><?= $price['amount'] ?></strong>
                    <span class="text-sm" style="color:#556274"><?= htmlspecialchars($price['suffix']) ?></span>
                    <p class="text-xs mt-1" style="color:#556274">Monatlich im Voraus, monatlich kündbar. <?= (defined('HABEN_TAX_RATE') && HABEN_TAX_RATE > 0) ? 'Preis ' . (HABEN_PRICE_MODE === 'brutto' ? 'inkl.' : 'zzgl.') . ' USt.' : 'Gemäß § 19 UStG wird keine Umsatzsteuer berechnet.' ?></p>
                </div>
            </article>

            <div class="ds-card p-7">
                <?php if ($running): ?>
                    <h2 class="font-display text-xl font-bold mb-2">Schon gebucht</h2>
                    <p class="text-[15px] mb-5" style="color:#556274">Du hast dieses Paket bereits als Abo. Verwalten und kündigen kannst du es im Kundenbereich.</p>
                    <a href="/dashboard/abos" class="ds-btn ds-btn--navy">Zu meinen Abos</a>
                <?php else: ?>
                    <h2 class="font-display text-xl font-bold mb-4">Abo buchen</h2>
                    <?php if ($error): ?>
                        <div class="mb-4 rounded-lg p-3 text-sm" role="alert" style="background:#FEF2F2;color:#991B1B;border:1px solid #FECACA"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>
                    <?php if (!$hasAddress): ?>
                        <div class="mb-4 rounded-lg p-3 text-sm" style="background:#FBF7EE;color:#6B5222;border:1px solid #EBDDBF">
                            Für die Rechnung brauchen wir deine Anschrift. <a href="/dashboard/profile" class="font-semibold underline">Im Profil hinterlegen</a>
                        </div>
                    <?php endif; ?>
                    <form method="POST" class="flex flex-col gap-4">
                        <div>
                            <label for="note" class="block text-sm font-semibold mb-1.5">Hinweis für uns <span class="font-normal" style="color:#556274">(optional)</span></label>
                            <textarea id="note" name="note" rows="4" maxlength="1000" class="w-full rounded-lg border px-3 py-2 text-[15px]" style="border-color:#C9D2E0"
                                      placeholder="z. B. Adresse der Website oder des Servers, Ansprechpartner, besondere Wünsche"><?= htmlspecialchars($_POST['note'] ?? '') ?></textarea>
                        </div>
                        <label class="flex gap-2.5 items-start text-sm">
                            <input type="checkbox" name="accept_terms" value="1" required class="mt-1" <?= !empty($_POST['accept_terms']) ? 'checked' : '' ?>>
                            <span>Ich akzeptiere die <a href="/agb" target="_blank" class="underline">AGB</a> und habe die <a href="/datenschutz" target="_blank" class="underline">Datenschutzerklärung</a> gelesen.</span>
                        </label>
                        <label class="flex gap-2.5 items-start text-sm">
                            <input type="checkbox" name="accept_start" value="1" required class="mt-1" <?= !empty($_POST['accept_start']) ? 'checked' : '' ?>>
                            <span>Ich verlange ausdrücklich, dass Dohmeyer Systems vor Ende der <a href="/widerruf" target="_blank" class="underline">Widerrufsfrist</a> mit der Leistung beginnt.
                                Mir ist bekannt, dass ich bei einem Widerruf für die bis dahin erbrachten Leistungen anteilig Wertersatz leiste.</span>
                        </label>
                        <button type="submit" class="ds-btn ds-btn--navy justify-center" <?= $hasAddress ? '' : 'disabled' ?>>
                            Zahlungspflichtig buchen – weiter zu Stripe <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
                        </button>
                        <p class="text-xs" style="color:#556274">Bezahlung über Stripe (Karte, SEPA-Lastschrift u. a.). Die erste Abbuchung erfolgt sofort, danach monatlich.
                            Kündigen kannst du jederzeit zum Ende des laufenden Monats im Kundenbereich.</p>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php
$content = ob_get_clean();
include 'templates/layout.php';

<?php
/**
 * Software-Lizenz im Monatsabo bestellen (zuerst die Statusseite). index.php setzt $licenseProductSlug.
 * Name, Beschreibung und Monatspreis kommen aus license_products (/admin/licenses/products); ohne Preis ist das
 * Produkt nicht buchbar. Bestellt wird wie beim Service-Abo: lokales Abo, dann Stripe Checkout (Typ license),
 * die Lizenz entsteht mit der ersten Zahlung (includes/license-subscriptions.php).
 * Gibt es pages/license-products/{slug}.php, liefert sie den Verkaufsteil (Hero, Bilder, Fragen) um den Bestellbereich.
 */
require_once __DIR__ . '/../includes/subscriptions.php';

$product = licenseProductBySlug($licenseProductSlug ?? '');
if (!$product || empty($product['active'])) {
    header('Location: /services');
    exit;
}
$target    = '/' . licenseProductPath($product['slug']);
$orderable = licenseProductOrderable($product);
$loggedIn  = isLoggedIn();
$db        = getDB();
$userId    = $_SESSION['user_id'] ?? null;
$error     = '';
$fieldErrors = [];
$billing    = $loggedIn ? $db->fetch("SELECT * FROM user_billing_addresses WHERE user_id = ?", [$userId]) : null;
$hasAddress = $billing && trim((string) $billing['street']) !== '' && trim((string) $billing['zip']) !== '' && trim((string) $billing['city']) !== '';
try {
    $running = $loggedIn ? $db->fetch("SELECT id FROM license_subscriptions WHERE user_id = ? AND product_id = ? AND status IN ('active', 'past_due')
                                      ORDER BY id DESC LIMIT 1", [$userId, $product['id']]) : null;
} catch (Throwable $e) {
    $running = null;
    $orderable = false;   // Migration noch nicht gelaufen
}
$price     = number_format((float) $product['price_monthly'], 2, ',', '.') . "\u{00A0}€";   // Betrag und € bleiben zusammen
$consentTexts = [
    'accept_terms' => 'Ich akzeptiere die <a href="/agb" target="_blank" class="underline">AGB</a> und habe die <a href="/datenschutz" target="_blank" class="underline">Datenschutzerklärung</a> gelesen.',
    'accept_start' => 'Ich verlange ausdrücklich, dass Dohmeyer Systems vor Ende der <a href="/widerruf" target="_blank" class="underline">Widerrufsfrist</a> mit der Bereitstellung
                       (Lizenzschlüssel und Download) beginnt. Mir ist bekannt, dass ich damit mein Widerrufsrecht verliere.',
];
$consentErrors = [
    'accept_terms' => 'Bitte stimmen Sie den AGB zu.',
    'accept_start' => 'Ohne diese Bestätigung kann ich Schlüssel und Download erst nach 14 Tagen freigeben. Bitte bestätigen Sie den früheren Beginn.',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$loggedIn) {
    header('Location: /login?redirect=' . urlencode($target));
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$running && $orderable) {
    if (!$hasAddress) {
        $error = 'Bitte hinterlegen Sie zuerst Ihre Rechnungsanschrift im Profil.';
    } elseif (empty($_POST['accept_terms']) || empty($_POST['accept_start'])) {
        foreach ($consentErrors as $name => $msg) {
            if (empty($_POST[$name])) $fieldErrors[$name] = $msg;
        }
    } elseif (!stripeConfigured()) {
        $error = 'Die Zahlung ist gerade nicht verfügbar. Bitte versuchen Sie es später erneut.';
    } else {
        // Eine frühere Lizenz dieses Produkts ohne laufendes Abo bekommt das neue Abo: Schlüssel und Bindung bleiben
        $previous = $db->fetch("SELECT l.id FROM licenses l WHERE l.user_id = ? AND l.product_id = ? AND l.status <> 'suspended'
                                AND NOT EXISTS (SELECT 1 FROM license_subscriptions s WHERE s.license_id = l.id AND s.status IN ('active', 'past_due'))
                                ORDER BY l.id DESC LIMIT 1", [$userId, $product['id']]);
        // Eine offene, nie bezahlte Bestellung wiederverwenden statt eine zweite anzulegen
        $pending = $db->fetch("SELECT id FROM license_subscriptions WHERE user_id = ? AND product_id = ? AND status = 'pending'
                               AND stripe_subscription_id IS NULL ORDER BY id DESC LIMIT 1", [$userId, $product['id']]);
        if ($pending) {
            $localId = (int) $pending['id'];
            $db->execute("UPDATE license_subscriptions SET monthly_price = ?, license_id = ?, consent_at = NOW() WHERE id = ?",
                [$product['price_monthly'], $previous['id'] ?? null, $localId]);
        } else {
            $db->execute("INSERT INTO license_subscriptions (user_id, product_id, license_id, monthly_price, status, consent_at, created_at)
                          VALUES (?, ?, ?, ?, 'pending', NOW(), NOW())", [$userId, $product['id'], $previous['id'] ?? null, $product['price_monthly']]);
            $localId = (int) $db->lastInsertId();
        }
        $checkout = subscriptionStartCheckout('license', $localId);
        if ($checkout['success']) {
            header('Location: ' . $checkout['url']);
            exit;
        }
        error_log('[Lizenz-Abo] Checkout fehlgeschlagen: ' . ($checkout['error'] ?? ''));
        $error = 'Die Zahlung konnte nicht gestartet werden. Bitte versuchen Sie es erneut.';
    }
}

$terms = [
    ['fa-calendar-check', 'Monatlich, monatlich kündbar', 'Sie zahlen jeden Monat im Voraus und kündigen im Kundenbereich zum Ende des bezahlten Monats.'],
    ['fa-link', 'An Ihre Domain oder Ihren Server gebunden', 'Domain oder IP-Adresse tragen Sie selbst im Kundenbereich ein. Bei einem Umzug ändern Sie die Bindung dort, bis zu '
        . LICENSE_BINDING_CHANGES_PER_30_DAYS . '-mal in 30 Tagen.'],
    ['fa-download', 'Download und Updates inklusive', 'Solange die Lizenz läuft, laden Sie jede neue Version im Kundenbereich herunter; die Software prüft selbst auf Updates.'],
    ['fa-lock', 'Nach Ablauf gesperrt', 'Endet das Abo, sperrt die Software zum Ende der bezahlten Zeit. Scheitert eine Abbuchung, haben Sie '
        . LICENSE_GRACE_DAYS . ' Tage Zeit, bevor sie sperrt.'],
];
$salesFile = __DIR__ . '/license-products/' . basename((string) $product['slug']) . '.php';
$sales = is_file($salesFile) ? require $salesFile : null;

$pageTitle = $sales['title'] ?? $product['name'] . ' – Lizenz bestellen – Dohmeyer Systems';
$pageDescription = $sales['description'] ?? ($product['description'] ?: $product['name'] . ' als Lizenz im Monatsabo.');
$hideFooterCta = true;

ob_start();
echo $sales['top'] ?? '';
?>

<section id="bestellen" class="py-12 md:py-16 scroll-mt-20">
    <div class="ds-container" style="max-width:960px">
        <?php if ($sales): ?>
            <h2 class="font-display font-extrabold text-3xl md:text-[40px] leading-tight mb-8">Preis und Bestellung</h2>
        <?php else: ?>
            <a href="/services" class="inline-flex items-center gap-2 text-sm font-semibold mb-6" style="color:var(--ds-navy-600)"><i class="fas fa-arrow-left text-xs" aria-hidden="true"></i> Alle Leistungen</a>
        <?php endif; ?>

        <?php if (($_GET['payment'] ?? '') === 'cancelled'): ?>
            <div class="ds-alert ds-alert--info mb-6" role="status"><i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i>
                <span>Die Zahlung wurde abgebrochen. Es wurde nichts berechnet; Sie können jederzeit neu bestellen.</span></div>
        <?php endif; ?>

        <div class="grid gap-6 md:grid-cols-[1fr_1.1fr] [&>*]:min-w-0">
            <article class="ds-card p-7 flex flex-col gap-5" aria-labelledby="lic-title">
                <div>
                    <?php $titleTag = $sales ? 'h3' : 'h1'; // mit Verkaufsteil trägt der Hero die Seitenüberschrift ?>
                    <<?= $titleTag ?> id="lic-title" class="font-display text-3xl font-extrabold"><?= ds_tight_punctuation(htmlspecialchars($product['name'])) ?></<?= $titleTag ?>>
                    <?php if (!empty($product['description'])): ?>
                        <p class="text-[15px] leading-relaxed mt-2" style="color:var(--ds-muted)"><?= htmlspecialchars($product['description']) ?></p>
                    <?php endif; ?>
                </div>
                <ul class="grid gap-4">
                    <?php foreach ($terms as [$icon, $title, $text]): ?>
                        <li class="flex gap-3 items-start">
                            <span class="w-9 h-9 rounded-lg grid place-items-center flex-shrink-0" style="background:var(--ds-navy-tint);color:var(--ds-navy-700)"><i class="fas <?= $icon ?> text-sm" aria-hidden="true"></i></span>
                            <span><strong class="block text-[15px]"><?= $title ?></strong><span class="text-sm" style="color:var(--ds-muted)"><?= htmlspecialchars($text) ?></span></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($orderable): ?>
                    <div class="mt-auto pt-4" style="border-top:1px solid var(--ds-border)">
                        <strong class="font-display text-[32px] leading-none"><?= $price ?></strong>
                        <span class="text-sm" style="color:var(--ds-muted)">pro Monat und Lizenz</span>
                        <p class="text-xs mt-1" style="color:var(--ds-muted)">Monatlich im Voraus, monatlich kündbar. <?= htmlspecialchars(priceTaxNote(false)) ?></p>
                    </div>
                <?php endif; ?>
            </article>

            <div class="ds-card p-7">
                <?php $h = $sales ? 'h3' : 'h2'; ?>
                <?php if (!$orderable): ?>
                    <<?= $h ?> class="font-display text-xl font-bold mb-2">Noch nicht bestellbar</<?= $h ?>>
                    <p class="text-[15px] mb-5" style="color:var(--ds-muted)">Ich bereite den Verkauf gerade vor. Wenn Sie Bescheid bekommen möchten, sobald es losgeht, schreiben Sie mir kurz.</p>
                    <a href="mailto:<?= htmlspecialchars(SITE_EMAIL) ?>?subject=<?= rawurlencode('Bescheid geben: ' . $product['name']) ?>" class="ds-btn ds-btn--navy">Nachricht schreiben</a>
                <?php elseif (!$loggedIn): ?>
                    <<?= $h ?> class="font-display text-xl font-bold mb-2">Lizenz bestellen</<?= $h ?>>
                    <p class="text-[15px] mb-4" style="color:var(--ds-muted)">Zum Bestellen brauchen Sie ein Kundenkonto. Dort finden Sie später Lizenzschlüssel, Bindung und Download. Nach dem Anlegen geht es direkt hier weiter.</p>
                    <div class="text-sm leading-relaxed flex flex-col gap-1 mb-5" style="color:var(--ds-muted)">
                        <p><strong style="color:var(--ds-ink)">Erste Abbuchung bei der Bestellung: <?= $price ?></strong>, danach jeden Monat im Voraus.</p>
                        <p>Kündbar jederzeit zum Ende des bezahlten Monats, im Kundenbereich. Bezahlung über Stripe (Karte, SEPA-Lastschrift u. a.).</p>
                    </div>
                    <div class="flex flex-col sm:flex-row sm:flex-wrap gap-3">
                        <a href="/register?redirect=<?= rawurlencode($target) ?>" class="ds-btn ds-btn--gold justify-center">Konto anlegen und bestellen <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i></a>
                        <a href="/login?redirect=<?= rawurlencode($target) ?>" class="ds-btn ds-btn--light justify-center">Ich habe schon ein Konto</a>
                    </div>
                <?php elseif ($running): ?>
                    <<?= $h ?> class="font-display text-xl font-bold mb-2">Schon bestellt</<?= $h ?>>
                    <p class="text-[15px] mb-5" style="color:var(--ds-muted)">Sie haben bereits eine laufende Lizenz. Schlüssel, Bindung, Download und Kündigung finden Sie im Kundenbereich. Für eine zweite Lizenz schreiben Sie mir bitte.</p>
                    <a href="/dashboard/licenses" class="ds-btn ds-btn--navy">Zu meinen Lizenzen</a>
                <?php else: ?>
                    <<?= $h ?> class="font-display text-xl font-bold mb-4">Lizenz bestellen</<?= $h ?>>
                    <?php if ($error): ?>
                        <div class="ds-alert ds-alert--error mb-4" role="alert"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span><?= htmlspecialchars($error) ?></span></div>
                    <?php endif; ?>
                    <?php if (!$hasAddress): ?>
                        <div class="ds-alert ds-alert--info mb-4"><i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i>
                            <span>Für die Rechnung brauche ich Ihre Anschrift. <a href="/dashboard/profile?return=<?= rawurlencode($target) ?>#rechnungsanschrift" class="font-semibold underline">Anschrift ergänzen</a>, danach kommen Sie hierher zurück.</span>
                        </div>
                    <?php endif; ?>
                    <form method="POST" class="ds-form flex flex-col gap-4" novalidate data-consent-form>
                        <div class="text-sm leading-relaxed flex flex-col gap-1 rounded-lg px-4 py-3" style="color:var(--ds-muted);background:var(--ds-info-bg)">
                            <p><strong style="color:var(--ds-ink)">Erste Abbuchung heute: <?= $price ?></strong>, danach jeden Monat im Voraus.</p>
                            <p>Nach der Zahlung finden Sie Lizenzschlüssel und Download im Kundenbereich; dort tragen Sie auch Ihre Domain oder IP-Adresse ein.</p>
                            <p>Kündbar jederzeit zum Ende des bezahlten Monats. Bezahlung über Stripe (Karte, SEPA-Lastschrift u. a.).</p>
                        </div>
                        <?php foreach ($consentTexts as $name => $text): $err = $fieldErrors[$name] ?? ''; ?>
                            <div>
                                <label class="flex gap-2.5 items-start text-sm">
                                    <input type="checkbox" name="<?= $name ?>" value="1" required class="mt-1" aria-describedby="<?= $name ?>-error"
                                           <?= $err ? 'aria-invalid="true"' : '' ?> <?= !empty($_POST[$name]) ? 'checked' : '' ?>>
                                    <span><?= $text ?></span>
                                </label>
                                <p id="<?= $name ?>-error" class="ds-field-error ml-[30px]" <?= $err ? '' : 'hidden' ?>><i class="fas fa-circle-exclamation text-xs" aria-hidden="true"></i><span><?= htmlspecialchars($err ?: $consentErrors[$name]) ?></span></p>
                            </div>
                        <?php endforeach; ?>
                        <button type="submit" class="ds-btn ds-btn--gold justify-center" <?= $hasAddress ? '' : 'disabled' ?>>
                            Zahlungspflichtig bestellen – weiter zu Stripe <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?= $sales['bottom'] ?? '' ?>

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
$navCta = $orderable ? 'ghost' : 'auto';   // eigene verbindliche Aktion: Zahlungspflichtig bestellen
include 'templates/layout.php';

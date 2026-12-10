<?php
/**
 * Projektanfrage: unverbindlich, Pflicht sind nur Leistung, Titel, Name und E-Mail. Budget und Rechnungsanschrift sind
 * optional; die Anschrift braucht es erst für die Rechnung, wenn ein Angebot angenommen wird (dann aus dem Profil,
 * siehe acceptQuoteAndCreateInvoice). Aus der Anfrage wird im Admin das Angebot mit Positionen (/admin/quotes).
 */
$hideFooterCta = true; // Redesign: kein Kontakt-Band auf Formularseiten
require_once __DIR__ . '/../includes/service-catalog.php';

// Monats-Pakete werden direkt als Abo gebucht (/service-abo), nicht angefragt
$services = array_values(array_filter(getServices(), fn($s) => !serviceIsMonthly($s)));
$serviceIds = array_map('intval', array_column($services, 'id'));
$selectedService = null;

if (isset($_GET['service'])) {
    $selectedService = getService($_GET['service']);
    if ($selectedService && serviceIsMonthly($selectedService)) {
        header('Location: ' . serviceOrderUrl($selectedService));
        exit;
    }
    // Ausgeblendete Services (alte Links) nicht vorauswählen
    if ($selectedService && !in_array((int) $selectedService['id'], $serviceIds, true)) {
        $selectedService = null;
    }
}

// Angemeldet: Kontaktdaten und Anschrift aus dem Konto vorbelegen
$userBillingAddress = null;
$currentUser = null;
if (isset($_SESSION['user_id'])) {
    try {
        $db = getDB();
        $currentUser = $db->fetch("SELECT * FROM users WHERE id = ?", [$_SESSION['user_id']]) ?: null;
        $userBillingAddress = $db->fetch("SELECT * FROM user_billing_addresses WHERE user_id = ?", [$_SESSION['user_id']]) ?: null;
    } catch (Exception $e) {
        error_log('Error loading user data: ' . $e->getMessage());
    }
}

$error = '';
$fieldErrors = [];   // Feld-ID => Meldung
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // „Etwas anderes“: keine Leistung, ich schlage sie nach der Anfrage vor
    $serviceOther       = ($_POST['serviceId'] ?? '') === 'other';
    $serviceId          = $serviceOther ? 0 : (int) ($_POST['serviceId'] ?? 0);
    $projectTitle       = sanitizeInput($_POST['projectTitle'] ?? '');
    $projectDescription = sanitizeInput($_POST['projectDescription'] ?? '');
    $budget             = (int) ($_POST['budget'] ?? 0);
    $budget             = isset(ORDER_BUDGETS[$budget]) ? $budget : 0;

    $customerInfo = [
        'firstName' => sanitizeInput($_POST['firstName'] ?? ''),
        'lastName'  => sanitizeInput($_POST['lastName'] ?? ''),
        'email'     => sanitizeInput($_POST['email'] ?? ''),
        'company'   => sanitizeInput($_POST['company'] ?? ''),
        'street'    => sanitizeInput($_POST['street'] ?? ''),
        'city'      => sanitizeInput($_POST['city'] ?? ''),
        'zip'       => sanitizeInput($_POST['zip'] ?? ''),
        'country'   => sanitizeInput($_POST['country'] ?? 'DE'),
        'phone'     => sanitizeInput($_POST['phone'] ?? ''),
    ];

    if (!$serviceOther && !in_array($serviceId, $serviceIds, true)) {
        $fieldErrors['service-' . ($serviceIds[0] ?? 0)] = t('order.error_service');
    }
    foreach (['projectTitle' => $projectTitle, 'projectDescription' => $projectDescription, 'firstName' => $customerInfo['firstName'], 'lastName' => $customerInfo['lastName'],
              'email' => $customerInfo['email']] as $field => $value) {
        if (trim($value) === '') {
            $fieldErrors[$field] = t('order.error_required');
        }
    }
    if (empty($fieldErrors['email']) && !validateEmail($customerInfo['email'])) {
        $fieldErrors['email'] = t('order.error_invalid_email');
    }

    if (!$fieldErrors && !verifyTurnstile($_POST['cf-turnstile-response'] ?? '', $_SERVER['REMOTE_ADDR'] ?? '')) {
        $error = t('order.error_captcha');
    }

    if (!$fieldErrors && !$error) {
        try {
            createQuoteRequest($serviceOther ? null : $serviceId, $projectTitle, $projectDescription, $budget, $customerInfo);
            $success = true;
        } catch (Exception $e) {
            error_log('Quote request failed: ' . $e->getMessage());
            $error = t('order.error_create_quote');
        }
    }
    $selectedService = $serviceOther ? null : ($selectedService && (int) $selectedService['id'] === $serviceId ? $selectedService : (getService($serviceId) ?: null));
}

/** Wert für ein Feld: nach einem Fehler die Eingabe, sonst die Vorbelegung */
$val = fn(string $field, $fallback = '') => htmlspecialchars((string) ($_POST[$field] ?? $fallback));
/** aria-Attribute und Meldung eines Felds mit Fehler */
$invalid = fn(string $id) => isset($fieldErrors[$id]) ? ' aria-invalid="true" aria-describedby="' . $id . '-error"' : '';
$fieldError = fn(string $id) => isset($fieldErrors[$id])
    ? '<p id="' . $id . '-error" class="ds-field-error"><i class="fas fa-circle-exclamation" aria-hidden="true"></i> ' . htmlspecialchars($fieldErrors[$id]) . '</p>'
    : '';

$hasAddress = trim((string) ($_POST['street'] ?? ($userBillingAddress['street'] ?? ''))) !== '';
$selectedOther = ($_POST['serviceId'] ?? '') === 'other';
$selectedId = $selectedOther ? 0 : (int) ($_POST['serviceId'] ?? ($selectedService['id'] ?? 0));
$selectedServiceRow = null;
foreach ($services as $s) {
    if ((int) $s['id'] === $selectedId) $selectedServiceRow = $s;
}
// Gruppen in der Reihenfolge des Katalogs
$groups = [];
foreach ($services as $s) {
    $groups[$s['category']][] = $s;
}

$pageTitle = t('order.page_title');
$pageDescription = t('order.page_description');

$extraHead = defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)
    ? '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>'
    : '';

ob_start();
?>

<?php echo ds_hero([
    'title' => t('order.hero_title_1') . ' <span class="text-gold-300">' . t('order.hero_title_2') . '</span>',
    'text'  => t('order.hero_subtitle'),
]); ?>

<div class="ds-container py-12 md:py-16" style="max-width:860px">

<?php if ($success): ?>
    <section class="ds-card p-8 md:p-10 text-center" role="status" aria-labelledby="order-success-title">
        <span class="w-14 h-14 rounded-full grid place-items-center mx-auto mb-5" style="background:var(--ds-success-bg);color:var(--ds-success)"><i class="fas fa-check text-xl" aria-hidden="true"></i></span>
        <h2 id="order-success-title" class="font-display text-2xl font-bold mb-3"><?php echo t('order.success_title'); ?></h2>
        <p class="text-[16px] leading-relaxed mx-auto mb-7" style="color:var(--ds-muted);max-width:52ch"><?php echo t($currentUser ? 'order.success_quote' : 'order.success_quote_guest'); ?></p>
        <div class="flex flex-wrap justify-center gap-3">
            <?php if ($currentUser): ?>
                <a href="/dashboard/orders" class="ds-btn ds-btn--navy"><?php echo t('order.success_dashboard'); ?></a>
            <?php else: ?>
                <a href="/register" class="ds-btn ds-btn--navy"><?php echo t('order.success_register'); ?></a>
            <?php endif; ?>
            <a href="/" class="ds-btn ds-btn--light"><?php echo t('order.success_home'); ?></a>
        </div>
    </section>
<?php else: ?>

    <?php if ($fieldErrors || $error): ?>
        <div class="ds-alert ds-alert--error mb-6" role="alert" tabindex="-1" id="order-errors">
            <i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i>
            <div>
                <?php if ($error): ?>
                    <p class="font-semibold"><?php echo htmlspecialchars($error); ?></p>
                <?php endif; ?>
                <?php if ($fieldErrors): ?>
                    <p class="font-semibold"><?php echo t('order.error_summary'); ?></p>
                    <ul class="mt-1 list-disc pl-5">
                        <?php foreach ($fieldErrors as $id => $msg):
                            $label = ['projectTitle' => t('order.project_name'), 'projectDescription' => t('order.project_description'), 'firstName' => t('order.first_name'), 'lastName' => t('order.last_name'),
                                      'email' => t('order.email')][$id] ?? t('order.service_title'); ?>
                            <li><a href="#<?php echo $id; ?>" class="underline underline-offset-2"><?php echo htmlspecialchars($label); ?></a>: <?php echo htmlspecialchars($msg); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <form method="POST" class="ds-form flex flex-col gap-6" novalidate>

        <!-- Leistung -->
        <section class="ds-card p-6 md:p-8" aria-labelledby="order-service-title">
            <h2 id="order-service-title" class="font-display text-xl font-bold"><?php echo t('order.service_title'); ?></h2>
            <p class="ds-hint mt-1"><?php echo t('order.service_subtitle'); ?></p>
            <details class="ds-picker mt-4" <?php echo ($selectedServiceRow || $selectedOther) && !isset($fieldErrors['service-' . ($serviceIds[0] ?? 0)]) ? '' : 'open'; ?>>
                <summary class="ds-picker__summary">
                    <?php if ($selectedServiceRow): $p = servicePriceParts($selectedServiceRow); ?>
                        <span class="min-w-0">
                            <span class="block text-xs" style="color:var(--ds-muted)"><?php echo t('order.service_selected'); ?></span>
                            <strong class="block text-[16px]" data-picker-name><?php echo htmlspecialchars($selectedServiceRow['name']); ?></strong>
                            <span class="block text-sm" style="color:var(--ds-muted)" data-picker-price><?php echo htmlspecialchars(trim($p['prefix'] . ' ' . $p['amount'] . ' ' . $p['suffix'])); ?></span>
                        </span>
                        <span class="ds-picker__change"><?php echo t('order.service_change'); ?> <i class="fas fa-chevron-down text-xs" aria-hidden="true"></i></span>
                    <?php elseif ($selectedOther): ?>
                        <span class="min-w-0">
                            <span class="block text-xs" style="color:var(--ds-muted)"><?php echo t('order.service_selected'); ?></span>
                            <strong class="block text-[16px]" data-picker-name><?php echo t('order.service_other'); ?></strong>
                            <span class="block text-sm" style="color:var(--ds-muted)" data-picker-price><?php echo t('order.service_other_price'); ?></span>
                        </span>
                        <span class="ds-picker__change"><?php echo t('order.service_change'); ?> <i class="fas fa-chevron-down text-xs" aria-hidden="true"></i></span>
                    <?php else: ?>
                        <span class="text-[15px] font-semibold"><?php echo t('order.service_none'); ?></span>
                        <span class="ds-picker__change"><?php echo t('order.service_list'); ?> <i class="fas fa-chevron-down text-xs" aria-hidden="true"></i></span>
                    <?php endif; ?>
                </summary>
                <div class="flex flex-col gap-5 pt-4">
                    <?php foreach ($groups as $category => $items): ?>
                        <fieldset>
                            <legend class="text-sm font-semibold mb-2"><?php echo htmlspecialchars(serviceCategoryLabel($category)); ?></legend>
                            <div class="grid gap-2.5 sm:grid-cols-2">
                                <?php foreach ($items as $service): $p = servicePriceParts($service); $sid = 'service-' . (int) $service['id']; ?>
                                    <label class="ds-choice" for="<?php echo $sid; ?>">
                                        <input type="radio" id="<?php echo $sid; ?>" name="serviceId" value="<?php echo (int) $service['id']; ?>" required
                                               data-name="<?php echo htmlspecialchars($service['name']); ?>"
                                               data-category="<?php echo htmlspecialchars($category); ?>"
                                               data-price="<?php echo htmlspecialchars(trim($p['prefix'] . ' ' . $p['amount'] . ' ' . $p['suffix'])); ?>"
                                               <?php echo $selectedId === (int) $service['id'] ? 'checked' : ''; ?><?php echo $invalid($sid); ?>>
                                        <span class="min-w-0">
                                            <span class="block font-semibold text-[15px] leading-snug"><?php echo htmlspecialchars($service['name']); ?></span>
                                            <span class="block text-sm mt-0.5" style="color:var(--ds-muted)"><?php echo htmlspecialchars(trim($p['prefix'] . ' ' . $p['amount'] . ' ' . $p['suffix'])); ?></span>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>
                    <label class="ds-choice" for="service-other">
                        <input type="radio" id="service-other" name="serviceId" value="other" required
                               data-name="<?php echo htmlspecialchars(t('order.service_other')); ?>"
                               data-price="<?php echo htmlspecialchars(t('order.service_other_price')); ?>"
                               <?php echo $selectedOther ? 'checked' : ''; ?>>
                        <span class="min-w-0">
                            <span class="block font-semibold text-[15px] leading-snug"><?php echo t('order.service_other'); ?></span>
                            <span class="block text-sm mt-0.5" style="color:var(--ds-muted)"><?php echo t('order.service_other_hint'); ?></span>
                        </span>
                    </label>
                    <?php echo $fieldError('service-' . ($serviceIds[0] ?? 0)); ?>
                </div>
            </details>
            <p class="ds-hint mt-3"><?php echo sprintf(t('order.price_note'), htmlspecialchars(priceTaxNote(true))); ?></p>
        </section>

        <!-- Vorhaben -->
        <section class="ds-card p-6 md:p-8 flex flex-col gap-5" aria-labelledby="order-project-title">
            <h2 id="order-project-title" class="font-display text-xl font-bold"><?php echo t('order.project_title'); ?></h2>
            <div>
                <label for="projectTitle" class="ds-label"><?php echo t('order.project_name'); ?> <span aria-hidden="true">*</span></label>
                <input type="text" id="projectTitle" name="projectTitle" required maxlength="200" autocomplete="off"
                       placeholder="<?php echo t('order.project_name_placeholder'); ?>"
                       value="<?php echo $val('projectTitle'); ?>"<?php echo $invalid('projectTitle'); ?>>
                <?php echo $fieldError('projectTitle'); ?>
            </div>
            <div>
                <?php
                $selectedCategory = $selectedServiceRow['category'] ?? '';
                $descHints = [
                    ''                     => t('order.project_description_hint'),
                    'Web Development'      => t('order.description_hint_web'),
                    'Minecraft Plugin'     => t('order.description_hint_minecraft'),
                    'Consulting & Support' => t('order.description_hint_consulting'),
                ];
                ?>
                <label for="projectDescription" class="ds-label"><?php echo t('order.project_description'); ?> <span aria-hidden="true">*</span></label>
                <p id="projectDescription-hint" class="ds-hint" data-hints="<?php echo htmlspecialchars(json_encode($descHints, JSON_UNESCAPED_UNICODE)); ?>"><?php echo htmlspecialchars($descHints[$selectedCategory] ?? $descHints['']); ?></p>
                <textarea id="projectDescription" name="projectDescription" rows="6" required
                          aria-describedby="projectDescription-hint<?php echo isset($fieldErrors['projectDescription']) ? ' projectDescription-error' : ''; ?>"
                          <?php echo isset($fieldErrors['projectDescription']) ? 'aria-invalid="true"' : ''; ?>><?php echo $val('projectDescription'); ?></textarea>
                <?php echo $fieldError('projectDescription'); ?>
            </div>
            <div>
                <label for="budget" class="ds-label"><?php echo t('order.project_budget'); ?></label>
                <p id="budget-hint" class="ds-hint"><?php echo t('order.budget_info'); ?></p>
                <select id="budget" name="budget" aria-describedby="budget-hint">
                    <option value="0"><?php echo t('order.budget_unknown'); ?></option>
                    <?php foreach (ORDER_BUDGETS as $value => $label): ?>
                        <option value="<?php echo $value; ?>" <?php echo (int) ($_POST['budget'] ?? 0) === $value ? 'selected' : ''; ?>><?php echo $label; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </section>

        <!-- Kontakt -->
        <section class="ds-card p-6 md:p-8" aria-labelledby="order-contact-title">
            <h2 id="order-contact-title" class="font-display text-xl font-bold mb-5"><?php echo t('order.contact_title'); ?></h2>
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="firstName" class="ds-label"><?php echo t('order.first_name'); ?> <span aria-hidden="true">*</span></label>
                    <input type="text" id="firstName" name="firstName" required autocomplete="given-name"
                           value="<?php echo $val('firstName', $currentUser['first_name'] ?? ''); ?>"<?php echo $invalid('firstName'); ?>>
                    <?php echo $fieldError('firstName'); ?>
                </div>
                <div>
                    <label for="lastName" class="ds-label"><?php echo t('order.last_name'); ?> <span aria-hidden="true">*</span></label>
                    <input type="text" id="lastName" name="lastName" required autocomplete="family-name"
                           value="<?php echo $val('lastName', $currentUser['last_name'] ?? ''); ?>"<?php echo $invalid('lastName'); ?>>
                    <?php echo $fieldError('lastName'); ?>
                </div>
                <div class="sm:col-span-2">
                    <label for="email" class="ds-label"><?php echo t('order.email'); ?> <span aria-hidden="true">*</span></label>
                    <input type="email" id="email" name="email" required autocomplete="email" inputmode="email"
                           value="<?php echo $val('email', $currentUser['email'] ?? ''); ?>"<?php echo $invalid('email'); ?>>
                    <?php echo $fieldError('email'); ?>
                </div>
                <div>
                    <label for="company" class="ds-label"><?php echo t('order.company'); ?></label>
                    <input type="text" id="company" name="company" autocomplete="organization" value="<?php echo $val('company', $userBillingAddress['company'] ?? ''); ?>">
                </div>
                <div>
                    <label for="phone" class="ds-label"><?php echo t('order.phone'); ?></label>
                    <input type="tel" id="phone" name="phone" autocomplete="tel" value="<?php echo $val('phone'); ?>">
                </div>
            </div>

            <details class="ds-disclosure mt-6" <?php echo $hasAddress ? 'open' : ''; ?>>
                <summary><?php echo t('order.billing_title'); ?> <i class="fas fa-chevron-down text-xs" aria-hidden="true"></i></summary>
                <p class="ds-hint mt-2"><?php echo $userBillingAddress ? t('order.billing_loaded') . ' ' : ''; ?><?php echo t('order.billing_subtitle'); ?></p>
                <div class="grid gap-5 sm:grid-cols-[1fr_2fr] mt-4">
                    <div class="sm:col-span-2">
                        <label for="street" class="ds-label"><?php echo t('order.street'); ?></label>
                        <input type="text" id="street" name="street" autocomplete="street-address" value="<?php echo $val('street', $userBillingAddress['street'] ?? ''); ?>">
                    </div>
                    <div>
                        <label for="zip" class="ds-label"><?php echo t('order.zip'); ?></label>
                        <input type="text" id="zip" name="zip" autocomplete="postal-code" inputmode="numeric" value="<?php echo $val('zip', $userBillingAddress['zip'] ?? ''); ?>">
                    </div>
                    <div>
                        <label for="city" class="ds-label"><?php echo t('order.city'); ?></label>
                        <input type="text" id="city" name="city" autocomplete="address-level2" value="<?php echo $val('city', $userBillingAddress['city'] ?? ''); ?>">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="country" class="ds-label"><?php echo t('order.country'); ?></label>
                        <?php $selectedCountry = $_POST['country'] ?? ($userBillingAddress['country'] ?? 'DE'); ?>
                        <select id="country" name="country" autocomplete="country">
                            <?php foreach (['DE', 'AT', 'CH', 'LU', 'NL', 'BE'] as $code): ?>
                                <option value="<?php echo $code; ?>" <?php echo $selectedCountry === $code ? 'selected' : ''; ?>><?php echo t('order.country_' . strtolower($code)); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </details>
        </section>

        <!-- Absenden -->
        <div class="flex flex-col gap-4">
            <?php if (defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)): ?>
                <div class="flex flex-col items-start gap-2">
                    <div class="cf-turnstile"
                         data-sitekey="<?php echo htmlspecialchars(TURNSTILE_SITE_KEY); ?>"
                         data-theme="light" data-size="normal" data-appearance="always" data-execution="render"
                         data-callback="onTurnstileSuccess" data-error-callback="onTurnstileError" data-expired-callback="onTurnstileExpired"></div>
                    <p id="turnstile-error" class="ds-alert ds-alert--error hidden" role="alert">
                        <i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span><?php echo t('order.error_captcha_load'); ?></span>
                    </p>
                </div>
            <?php endif; ?>
            <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-4">
                <a href="/services" class="inline-flex items-center gap-2 text-sm font-semibold py-2" style="color:var(--ds-navy-600)">
                    <i class="fas fa-arrow-left text-xs" aria-hidden="true"></i> <?php echo t('order.back_to_services'); ?>
                </a>
                <button type="submit" class="ds-btn ds-btn--gold">
                    <?php echo t('order.submit_order'); ?> <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
                </button>
            </div>
            <p class="text-sm sm:text-right" style="color:var(--ds-muted)">
                <?php echo t('order.submit_note'); ?>
                <?php echo sprintf(t('order.privacy_note'), '<a href="/datenschutz" class="underline underline-offset-2" style="color:var(--ds-navy-700)">' . t('order.privacy_link') . '</a>'); ?>
            </p>
        </div>
    </form>
<?php endif; ?>
</div>

<script>
// Gewählte Leistung in der Zusammenfassung zeigen, die Fragen zur Beschreibung anpassen
// und nach einem Klick die Liste schließen und zum Titel springen. Mit den Pfeiltasten
// bleibt die Liste offen, sonst wäre der Fokus beim Durchblättern weg.
var pickedByPointer = false;
document.querySelectorAll('.ds-picker').forEach(function (picker) {
    picker.addEventListener('pointerdown', function () { pickedByPointer = true; });
    picker.addEventListener('keydown', function () { pickedByPointer = false; });
});
var descHint = document.getElementById('projectDescription-hint');
var descHints = descHint ? JSON.parse(descHint.dataset.hints) : {};
document.querySelectorAll('.ds-picker input[name="serviceId"]').forEach(function (radio) {
    radio.addEventListener('change', function () {
        if (descHint) descHint.textContent = descHints[radio.dataset.category || ''] || descHints[''];
        if (pickedByPointer) {
            radio.closest('.ds-picker').open = false;
            document.getElementById('projectTitle').focus({ preventScroll: true });
            document.getElementById('order-project-title').scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        var picker = radio.closest('.ds-picker');
        var summary = picker.querySelector('.ds-picker__summary');
        summary.innerHTML = '<span class="min-w-0"><span class="block text-xs" style="color:var(--ds-muted)"></span>'
            + '<strong class="block text-[16px]"></strong><span class="block text-sm" style="color:var(--ds-muted)"></span></span>'
            + '<span class="ds-picker__change"></span>';
        var parts = summary.querySelectorAll('span.block, strong');
        parts[0].textContent = <?php echo json_encode(t('order.service_selected')); ?>;
        parts[1].textContent = radio.dataset.name;
        parts[2].textContent = radio.dataset.price;
        summary.querySelector('.ds-picker__change').innerHTML = <?php echo json_encode(htmlspecialchars(t('order.service_change')) . ' <i class="fas fa-chevron-down text-xs" aria-hidden="true"></i>'); ?>;
    });
});
// Nach einem Fehler: Fehlerliste vorlesen lassen und in den Blick holen
var orderErrors = document.getElementById('order-errors');
if (orderErrors) orderErrors.focus();
</script>

<?php if (defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)): ?>
<script>
function onTurnstileSuccess() { document.getElementById('turnstile-error').classList.add('hidden'); }
function onTurnstileError(code) { document.getElementById('turnstile-error').classList.remove('hidden'); console.error('[Turnstile] Error:', code); }
function onTurnstileExpired() { document.getElementById('turnstile-error').classList.remove('hidden'); }
setTimeout(function () {
    if (typeof turnstile === 'undefined') document.getElementById('turnstile-error').classList.remove('hidden');
}, 5000);
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
include 'templates/layout.php';

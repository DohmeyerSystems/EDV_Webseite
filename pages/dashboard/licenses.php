<?php
requireAuth();

$db  = getDB();
$pdo = $db->getConnection();

require_once __DIR__ . '/../../includes/subscriptions.php';   // Lizenz-Abos: kündigen, zurücknehmen (includes/license-subscriptions.php)
$svc      = licenseService();

// Abo einer Lizenz kündigen (zum Ende der bezahlten Periode) oder die Kündigung zurücknehmen
$actionError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['cancel_license', 'renew_license'], true)) {
    $sub = $db->fetch("SELECT * FROM license_subscriptions WHERE id = ? AND user_id = ? AND status IN ('active', 'past_due')",
        [(int) ($_POST['subscription_id'] ?? 0), $_SESSION['user_id']]);
    if ($sub) {
        $cancel = $_POST['action'] === 'cancel_license';
        $result = $cancel ? licenseSubscriptionCancel($sub) : licenseSubscriptionRenew($sub);
        if ($result['success']) {
            header('Location: /dashboard/licenses?' . ($cancel ? 'cancelled' : 'renewed') . '=1#lic-' . (int) $sub['license_id']);
            exit;
        }
        $actionError = $result['error'];
    }
}
$licenses = $svc->myLicenses((string)$_SESSION['user_id']);
$statuspage = licenseProductBySlug('statuspage');

$currentUser      = getCurrentUser();
$currentUserName  = trim(($currentUser['first_name'] ?? '') . ' ' . ($currentUser['last_name'] ?? ''));
$currentUserEmail = $currentUser['email'] ?? '';

$typeLabels = [
    'lifetime'     => ['fa-infinity', 'Lebenslang'],
    'subscription' => ['fa-rotate', 'Abonnement'],
    'per_domain'   => ['fa-globe', 'Pro Domain'],
];
$statusMeta = [
    'active'    => ['Aktiv',      'background:var(--ds-success-bg);color:var(--ds-success)', 'fa-circle-check'],
    'suspended' => ['Gesperrt',   'background:var(--ds-warn-bg);color:var(--ds-warn)', 'fa-ban'],
    'expired'   => ['Abgelaufen', 'background:var(--ds-danger-bg);color:var(--ds-danger)', 'fa-circle-xmark'],
    'pending'   => ['Ausstehend', 'background:var(--ds-surface-muted);color:var(--ds-muted)', 'fa-hourglass-half'],
];
$prodTypeIcons = ['web' => 'fa-globe', 'minecraft_plugin' => 'fa-cube', 'software' => 'fa-laptop-code'];

$pageTitle = 'Meine Lizenzen – Dohmeyer Systems';

ob_start();
?>

<!-- Kopf -->
<div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 mb-6">
    <div>
        <h1 class="font-display font-extrabold text-3xl">Lizenzen</h1>
        <p class="text-[15px] mt-1" style="color:var(--ds-muted)">Ihre Lizenzschlüssel, deren Bindung an Domain und IP und die Laufzeit.</p>
    </div>
    <?php if (!empty($licenses)): ?>
        <span class="text-sm font-semibold px-3 py-1.5 rounded-full self-start sm:self-auto" style="background:var(--ds-navy-tint);color:var(--ds-navy-700)">
            <?= count($licenses) ?> <?= count($licenses) === 1 ? 'Lizenz' : 'Lizenzen' ?>
        </span>
    <?php endif; ?>
</div>

<?php if (($_GET['payment'] ?? '') === 'success'): ?>
    <div class="ds-alert ds-alert--success mb-5" role="status"><i class="fas fa-circle-check mt-0.5" aria-hidden="true"></i>
        <span>Danke für Ihre Bestellung. Sobald die Zahlung bestätigt ist, erscheint die Lizenz hier, meist nach wenigen Sekunden. Laden Sie die Seite dann neu.</span></div>
<?php elseif (isset($_GET['cancelled'])): ?>
    <div class="ds-alert ds-alert--info mb-5" role="status"><i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i>
        <span>Gekündigt. Die Lizenz läuft bis zum Ende des bezahlten Monats, es kommt keine weitere Abbuchung. Bis dahin können Sie die Kündigung zurücknehmen.</span></div>
<?php elseif (isset($_GET['renewed'])): ?>
    <div class="ds-alert ds-alert--success mb-5" role="status"><i class="fas fa-circle-check mt-0.5" aria-hidden="true"></i>
        <span>Kündigung zurückgenommen. Das Abo läuft weiter wie bisher.</span></div>
<?php endif; ?>
<?php if ($actionError): ?>
    <div class="ds-alert ds-alert--error mb-5" role="alert"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span><?= htmlspecialchars($actionError) ?></span></div>
<?php endif; ?>

<?php if (empty($licenses)): ?>
    <div class="ds-card p-10 md:p-14 text-center">
        <span class="w-14 h-14 rounded-xl grid place-items-center mx-auto mb-4" style="background:var(--ds-gold-tint);color:var(--ds-gold-dark)"><i class="fas fa-key text-xl" aria-hidden="true"></i></span>
        <h2 class="font-display text-xl font-bold mb-2">Noch keine Lizenzen</h2>
        <p class="text-[15px] mb-6" style="color:var(--ds-muted)">Sobald Sie eine Software oder ein Plugin mit Lizenz erwerben, erscheint der Schlüssel hier.</p>
        <?php if (licenseProductOrderable($statuspage)): ?>
            <a href="/statusseite" class="ds-btn ds-btn--navy"><?= htmlspecialchars($statuspage['name']) ?> ansehen</a>
            <p class="text-sm mt-4"><a href="/hostdesk" class="font-semibold underline" style="color:var(--ds-navy-600)">HostDesk ansehen</a></p>
        <?php else: ?>
            <a href="/hostdesk" class="ds-btn ds-btn--navy">HostDesk ansehen</a>
        <?php endif; ?>
    </div>
<?php else: ?>

<div class="flex flex-col gap-5">
    <?php foreach ($licenses as $lic):
        $allowedIps = json_decode($lic['allowed_ips'] ?? 'null', true) ?? [];
        // Abgelaufen zählt auch, wenn validate den Status noch nicht umgestellt hat
        if ($lic['status'] === 'active' && $lic['expires_at'] && strtotime($lic['expires_at']) < time()) {
            $lic['status'] = 'expired';
        }
        $canEdit    = !in_array($lic['status'], ['suspended', 'expired'], true);
        $licSub     = licenseSubscriptionForLicense((int) $lic['id']);
        $subRunning = $licSub && in_array($licSub['status'], ['active', 'past_due'], true);
        $release    = licenseLatestRelease((int) $lic['product_id']);
        $changesLeft = licenseBindingChangesLeft((int) $lic['id']);
        $isHostdesk = $lic['product_slug'] === 'hostdesk';
        [$stLabel, $stStyle, $stIcon] = $statusMeta[$lic['status']] ?? [ucfirst($lic['status']), 'background:var(--ds-surface-muted);color:var(--ds-muted)', 'fa-circle'];
        [$tyIcon, $tyLabel] = $typeLabels[$lic['type']] ?? ['fa-key', $lic['type']];
        $expired = $lic['expires_at'] && strtotime($lic['expires_at']) < time();
        $daysLeft = $lic['expires_at'] ? (int) floor((strtotime($lic['expires_at']) - time()) / 86400) : null;
        $hasBinding = !empty($lic['domain']) || !empty($allowedIps);
        $domainJs = htmlspecialchars(json_encode($lic['domain'] ?? ''), ENT_QUOTES);
    ?>
    <article id="lic-<?= (int) $lic['id'] ?>" class="ds-card overflow-hidden scroll-mt-24" aria-labelledby="lic-title-<?= (int) $lic['id'] ?>">

        <!-- Kopfzeile -->
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 md:px-6 py-4" style="background:var(--ds-navy-800)">
            <div class="flex items-center gap-3 min-w-0">
                <span class="w-10 h-10 rounded-lg grid place-items-center flex-shrink-0" style="background:rgba(214,179,112,.14);color:var(--ds-gold-light)">
                    <i class="fas <?= $prodTypeIcons[$lic['product_type']] ?? 'fa-key' ?>" aria-hidden="true"></i>
                </span>
                <div class="min-w-0">
                    <h2 id="lic-title-<?= (int) $lic['id'] ?>" class="font-display font-bold text-lg text-white truncate"><?= htmlspecialchars($lic['product_name']) ?></h2>
                    <p class="text-xs" style="color:var(--ds-muted-dark)"><i class="fas <?= $tyIcon ?> mr-1" aria-hidden="true"></i><?= htmlspecialchars($tyLabel) ?></p>
                </div>
            </div>
            <span class="inline-flex items-center gap-1.5 text-xs font-bold px-2.5 py-1 rounded-full" style="<?= $stStyle ?>">
                <i class="fas <?= $stIcon ?>" aria-hidden="true"></i><?= $stLabel ?>
            </span>
        </div>

        <div class="p-5 md:p-6 flex flex-col gap-6">

            <!-- Lizenzschlüssel -->
            <div>
                <p class="text-xs font-bold uppercase tracking-[.1em] mb-2" style="color:var(--ds-muted)">Lizenzschlüssel</p>
                <div class="flex flex-col sm:flex-row gap-2">
                    <code id="key-<?= (int) $lic['id'] ?>" class="flex-1 font-mono text-base md:text-lg tracking-[.12em] px-4 py-3 rounded-lg select-all break-all" style="background:var(--ds-bg);border:1px solid var(--ds-border);color:var(--ds-ink)">
                        <?= htmlspecialchars($lic['license_key']) ?>
                    </code>
                    <button type="button" class="ds-btn ds-btn--navy ds-btn--sm js-copy" data-copy="<?= htmlspecialchars($lic['license_key']) ?>">
                        <i class="fas fa-copy text-xs" aria-hidden="true"></i> <span>Kopieren</span>
                    </button>
                </div>
            </div>

            <!-- Details -->
            <dl class="grid gap-x-6 gap-y-4" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[.08em]" style="color:var(--ds-muted)">Domain</dt>
                    <dd class="font-semibold text-[15px] mt-1 break-all" id="domain-display-<?= (int) $lic['id'] ?>"><?= $lic['domain'] ? htmlspecialchars($lic['domain']) : '<span style="color:var(--ds-muted)">nicht gesetzt</span>' ?></dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[.08em]" style="color:var(--ds-muted)">Erlaubte IPs</dt>
                    <dd class="font-mono text-sm mt-1 break-all" id="ips-display-<?= (int) $lic['id'] ?>"><?= !empty($allowedIps) ? htmlspecialchars(implode(', ', $allowedIps)) : '<span class="font-sans" style="color:var(--ds-muted)">keine Einschränkung</span>' ?></dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[.08em]" style="color:var(--ds-muted)">Gültig bis</dt>
                    <dd class="font-semibold text-[15px] mt-1" style="<?= $expired ? 'color:var(--ds-danger)' : '' ?>">
                        <?php if ($lic['expires_at']): ?>
                            <?= date('d.m.Y', strtotime($lic['expires_at'])) ?>
                            <?php if (!$expired && $daysLeft !== null && $daysLeft <= 30): ?>
                                <span class="block text-xs font-semibold" style="color:var(--ds-gold-dark)">noch <?= $daysLeft ?> <?= $daysLeft === 1 ? 'Tag' : 'Tage' ?></span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span style="color:var(--ds-success)">unbegrenzt</span>
                        <?php endif; ?>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[.08em]" style="color:var(--ds-muted)">Erstellt am</dt>
                    <dd class="font-semibold text-[15px] mt-1"><?= date('d.m.Y', strtotime($lic['created_at'])) ?></dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[.08em]" style="color:var(--ds-muted)">Zuletzt geprüft</dt>
                    <dd class="font-semibold text-[15px] mt-1"><?= $lic['last_verified_at'] ? date('d.m.Y, H:i', strtotime($lic['last_verified_at'])) . ' Uhr' : '<span style="color:var(--ds-muted)">noch nie</span>' ?></dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-[.08em]" style="color:var(--ds-muted)">Produkt-Kennung</dt>
                    <dd class="mt-1"><code class="font-mono text-sm px-2 py-0.5 rounded" style="background:var(--ds-info-bg);color:var(--ds-ink-soft)"><?= htmlspecialchars($lic['product_slug']) ?></code></dd>
                </div>
            </dl>

            <?php if ($release): ?>
            <!-- Download der neuesten Version, nur mit gültiger Lizenz -->
            <div class="pt-5" style="border-top:1px solid var(--ds-surface-muted)">
                <p class="text-xs font-bold uppercase tracking-[.1em] mb-2" style="color:var(--ds-muted)">Download</p>
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <p class="text-[15px]"><strong>Version <?= htmlspecialchars($release['version']) ?></strong>
                        <span style="color:var(--ds-muted)">vom <?= date('d.m.Y', strtotime($release['created_at'])) ?> · <?= licenseFormatSize((int) $release['file_size']) ?></span></p>
                    <?php if ($lic['status'] === 'active'): ?>
                        <a href="/api/licenses/<?= (int) $lic['id'] ?>/download" class="ds-btn ds-btn--navy ds-btn--sm self-start sm:self-auto" download>
                            <i class="fas fa-download text-xs" aria-hidden="true"></i> Herunterladen</a>
                    <?php else: ?>
                        <span class="text-sm" style="color:var(--ds-muted)">Downloads und Updates gibt es nur mit gültiger Lizenz.</span>
                    <?php endif; ?>
                </div>
                <?php if (!empty($release['changelog'])): ?>
                    <details class="mt-2 text-sm">
                        <summary class="cursor-pointer font-semibold inline-flex items-center min-h-[44px]" style="color:var(--ds-navy-600)">Was ist neu in <?= htmlspecialchars($release['version']) ?></summary>
                        <div class="whitespace-pre-line leading-relaxed pb-1" style="color:var(--ds-ink-soft)"><?= htmlspecialchars($release['changelog']) ?></div>
                    </details>
                <?php endif; ?>
                <p class="text-xs mt-1 break-all" style="color:var(--ds-muted)">SHA-256: <code class="font-mono"><?= htmlspecialchars($release['sha256']) ?></code></p>
            </div>
            <?php endif; ?>

            <?php if ($licSub): ?>
            <!-- Abo hinter der Lizenz -->
            <div class="rounded-lg px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3" style="background:var(--ds-bg);border:1px solid var(--ds-border)">
                <p class="text-sm">
                    <strong>Abo: <?= number_format((float) $licSub['monthly_price'], 2, ',', '.') ?> € / Monat</strong>
                    <span style="color:var(--ds-muted)">·
                    <?php if (!$subRunning): ?>beendet am <?= date('d.m.Y', strtotime($licSub['cancelled_at'] ?? $licSub['updated_at'] ?? 'now')) ?>
                    <?php elseif ($licSub['cancel_at_period_end']): ?>gekündigt, läuft bis <?= $licSub['current_period_end'] ? date('d.m.Y', strtotime($licSub['current_period_end'])) : '–' ?>
                    <?php elseif ($licSub['status'] === 'past_due'): ?>Abbuchung offen, Stripe versucht es erneut
                    <?php else: ?>nächste Abbuchung am <?= $licSub['next_billing_date'] ? date('d.m.Y', strtotime($licSub['next_billing_date'])) : '–' ?><?php endif; ?></span>
                </p>
                <?php if ($subRunning && $licSub['cancel_at_period_end']): ?>
                    <form method="POST" class="self-start sm:self-auto">
                        <input type="hidden" name="action" value="renew_license">
                        <input type="hidden" name="subscription_id" value="<?= (int) $licSub['id'] ?>">
                        <button type="submit" class="ds-btn ds-btn--light ds-btn--sm">Kündigung zurücknehmen</button>
                    </form>
                <?php elseif ($subRunning): ?>
                    <button type="button" class="ds-btn ds-btn--light ds-btn--sm self-start sm:self-auto js-cancel-license" data-sub="<?= (int) $licSub['id'] ?>"
                            data-product="<?= htmlspecialchars($lic['product_name']) ?>" data-until="<?= $licSub['current_period_end'] ? date('d.m.Y', strtotime($licSub['current_period_end'])) : '' ?>">Abo kündigen</button>
                <?php elseif ($lic['status'] === 'expired' && ($product = licenseProductBySlug($lic['product_slug'])) && licenseProductOrderable($product)): ?>
                    <a href="/<?= licenseProductPath($lic['product_slug']) ?>" class="ds-btn ds-btn--navy ds-btn--sm self-start sm:self-auto">Neu bestellen</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Hinweise -->
            <?php if ($lic['status'] === 'suspended'): ?>
                <div class="rounded-lg px-4 py-3 text-sm flex items-start gap-3" role="alert" style="background:var(--ds-warn-bg);border:1px solid var(--ds-warn-border);color:var(--ds-warn)">
                    <i class="fas fa-ban mt-0.5" aria-hidden="true"></i><span>Diese Lizenz wurde gesperrt. Bitte wenden Sie sich an den <a href="/ticket" class="underline font-semibold">Support</a>.</span>
                </div>
            <?php elseif ($lic['status'] === 'expired'): ?>
                <div class="rounded-lg px-4 py-3 text-sm flex items-start gap-3" role="alert" style="background:var(--ds-danger-bg);border:1px solid var(--ds-danger-border);color:var(--ds-danger-ink)">
                    <i class="fas fa-circle-xmark mt-0.5" aria-hidden="true"></i><span>Diese Lizenz ist abgelaufen; die Software ist gesperrt. <?php if ($licSub): ?>Mit einer neuen Bestellung behalten Sie Schlüssel und Bindung.<?php else: ?>Bitte erneuern Sie Ihr Abonnement. <a href="/dashboard/invoices" class="underline font-semibold">Zu den Rechnungen</a><?php endif; ?></span>
                </div>
            <?php elseif ($canEdit && !$hasBinding && !$isHostdesk): ?>
                <div class="rounded-lg px-4 py-3 text-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3" style="background:var(--ds-note-bg);border:1px solid var(--ds-note-border);color:var(--ds-note-ink)">
                    <span><i class="fas fa-triangle-exclamation mr-2" aria-hidden="true"></i><strong>Noch nicht aktiviert:</strong> Tragen Sie Ihre Domain oder IP-Adresse ein, damit die Lizenz funktioniert.</span>
                    <button type="button" class="ds-btn ds-btn--navy ds-btn--sm js-binding" data-id="<?= (int) $lic['id'] ?>" data-domain="<?= htmlspecialchars($lic['domain'] ?? '') ?>" data-ips="<?= htmlspecialchars(json_encode($allowedIps)) ?>" data-left="<?= $hasBinding ? $changesLeft : '' ?>">Jetzt eintragen</button>
                </div>
            <?php endif; ?>

            <!-- Aktionen -->
            <div class="flex flex-wrap gap-2 pt-4" style="border-top:1px solid var(--ds-surface-muted)">
                <?php if ($isHostdesk && $canEdit): ?>
                    <button type="button" class="ds-btn ds-btn--light ds-btn--sm js-hd-change" data-id="<?= (int) $lic['id'] ?>" data-domain="<?= htmlspecialchars($lic['domain'] ?? '') ?>">
                        <i class="fas fa-pen-to-square text-xs" aria-hidden="true"></i> Domain/IP-Änderung beantragen
                    </button>
                <?php elseif ($canEdit): ?>
                    <button type="button" class="ds-btn ds-btn--light ds-btn--sm js-binding" data-id="<?= (int) $lic['id'] ?>" data-domain="<?= htmlspecialchars($lic['domain'] ?? '') ?>" data-ips="<?= htmlspecialchars(json_encode($allowedIps)) ?>" data-left="<?= $hasBinding ? $changesLeft : '' ?>">
                        <i class="fas fa-globe text-xs" aria-hidden="true"></i> Domain / IP bearbeiten
                    </button>
                <?php endif; ?>
                <?php if ($lic['status'] === 'active' && !empty($lic['offline_token'])): ?>
                    <button type="button" class="ds-btn ds-btn--light ds-btn--sm js-offline" data-token="<?= htmlspecialchars($lic['offline_token']) ?>">
                        <i class="fas fa-plug-circle-xmark text-xs" aria-hidden="true"></i> Offline-Token anzeigen
                    </button>
                <?php endif; ?>
                <?php if ($isHostdesk): ?>
                    <span class="text-xs self-center ml-auto" style="color:var(--ds-muted)"><i class="fas fa-circle-info mr-1" aria-hidden="true"></i>Domain/IP-Änderungen bei HostDesk erfolgen aus Sicherheitsgründen per Antrag.</span>
                <?php endif; ?>
            </div>
        </div>
    </article>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="mt-6 rounded-xl px-5 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white" style="border:1px solid var(--ds-border)">
    <p class="text-[15px]"><strong>Fragen zur Lizenz?</strong> <span style="color:var(--ds-muted)">Ich helfe Ihnen per Support-Ticket weiter.</span></p>
    <a href="/ticket" class="ds-btn ds-btn--navy ds-btn--sm"><i class="fas fa-headset text-xs" aria-hidden="true"></i> Ticket öffnen</a>
</div>

<!-- Modal: Domain/IP-Bindung -->
<div id="bindingModal" class="hidden fixed inset-0 z-[10000] flex items-center justify-center p-4" style="background:rgba(6,13,24,.6)" role="dialog" aria-modal="true" aria-labelledby="bindingTitle">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg">
        <div class="flex items-center justify-between px-6 py-5" style="border-bottom:1px solid var(--ds-border)">
            <h2 id="bindingTitle" class="font-display text-lg font-bold">Domain &amp; IP-Bindung</h2>
            <button type="button" class="js-close w-10 h-10 rounded-lg grid place-items-center" aria-label="Schließen" style="color:var(--ds-muted)"><i class="fas fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="p-6 flex flex-col gap-5">
            <p class="text-sm" style="color:var(--ds-muted)">Die Lizenzprüfung schlägt fehl, wenn die Anfrage von einer anderen Domain oder IP kommt. Tragen Sie mindestens eins von beiden ein.</p>
            <div>
                <label class="block text-sm font-semibold mb-1.5" for="bindDomain">Domain</label>
                <input id="bindDomain" type="text" placeholder="example.com" class="w-full px-3 py-2">
                <p class="text-xs mt-1" style="color:var(--ds-muted)">Ohne http:// – z. B. <code>meinshop.de</code></p>
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1.5" for="bindIps">Erlaubte IP-Adressen</label>
                <textarea id="bindIps" rows="3" placeholder="1.2.3.4&#10;5.6.7.8" class="w-full px-3 py-2 font-mono resize-none"></textarea>
                <p class="text-xs mt-1" style="color:var(--ds-muted)">Eine IP pro Zeile. Leer lassen = keine Einschränkung.</p>
            </div>
            <p id="bindingLimit" class="hidden text-sm" style="color:var(--ds-muted)"></p>
            <div id="bindingError" class="hidden rounded-lg px-3 py-2 text-sm" role="alert" style="background:var(--ds-danger-bg);border:1px solid var(--ds-danger-border);color:var(--ds-danger-ink)"></div>
            <div class="flex gap-3">
                <button type="button" id="bindingSaveBtn" class="ds-btn ds-btn--navy flex-1">Speichern</button>
                <button type="button" class="ds-btn ds-btn--light js-close">Abbrechen</button>
            </div>
        </div>
    </div>
</div>

<!-- Abo einer Lizenz kündigen -->
<dialog id="licCancelDialog" class="ds-dialog" aria-labelledby="licCancelTitle">
    <div class="ds-dialog__head">
        <h2 id="licCancelTitle" class="font-display font-bold text-xl">Abo kündigen?</h2>
        <form method="dialog"><button class="ds-dialog__close" aria-label="Schließen"><i class="fas fa-xmark" aria-hidden="true"></i></button></form>
    </div>
    <p class="text-[15px]" style="color:var(--ds-muted)" id="licCancelText"></p>
    <form method="POST" class="flex flex-wrap gap-3 mt-6">
        <input type="hidden" name="action" value="cancel_license">
        <input type="hidden" name="subscription_id" id="licCancelSub" value="">
        <button type="submit" class="ds-btn ds-btn--danger">Kündigen</button>
        <button type="button" class="ds-btn ds-btn--light" data-close>Abbrechen</button>
    </form>
</dialog>

<!-- Modal: Offline-Token -->
<div id="offlineModal" class="hidden fixed inset-0 z-[10000] flex items-center justify-center p-4" style="background:rgba(6,13,24,.6)" role="dialog" aria-modal="true" aria-labelledby="offlineTitle">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg">
        <div class="flex items-center justify-between px-6 py-5" style="border-bottom:1px solid var(--ds-border)">
            <h2 id="offlineTitle" class="font-display text-lg font-bold">Offline-Validierungstoken</h2>
            <button type="button" class="js-close w-10 h-10 rounded-lg grid place-items-center" aria-label="Schließen" style="color:var(--ds-muted)"><i class="fas fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="p-6">
            <p class="text-sm mb-3" style="color:var(--ds-muted)">Damit kann Ihr Produkt die Lizenz bis zu <strong>7 Tage</strong> offline prüfen. Der Token wird bei jeder Online-Prüfung erneuert.</p>
            <label for="offlineTokenText" class="sr-only">Offline-Token</label>
            <textarea id="offlineTokenText" readonly rows="5" class="w-full px-3 py-2 font-mono text-xs resize-none break-all" style="background:var(--ds-bg)"></textarea>
            <div class="flex gap-3 mt-4">
                <button type="button" id="offlineCopyBtn" class="ds-btn ds-btn--navy flex-1"><i class="fas fa-copy text-xs" aria-hidden="true"></i> <span>Token kopieren</span></button>
                <button type="button" class="ds-btn ds-btn--light js-close">Schließen</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: HostDesk-Änderungsantrag -->
<div id="hdChangeModal" class="hidden fixed inset-0 z-[10000] flex items-center justify-center p-4" style="background:rgba(6,13,24,.6)" role="dialog" aria-modal="true" aria-labelledby="hdTitle">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
        <div class="flex items-start justify-between px-6 py-5" style="border-bottom:1px solid var(--ds-border)">
            <div>
                <h2 id="hdTitle" class="font-display text-lg font-bold">Domain/IP-Änderung beantragen</h2>
                <p class="text-xs mt-0.5" style="color:var(--ds-muted)">Wird nach Prüfung durch den Support übernommen.</p>
            </div>
            <button type="button" class="js-close w-10 h-10 rounded-lg grid place-items-center" aria-label="Schließen" style="color:var(--ds-muted)"><i class="fas fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="p-6 flex flex-col gap-4">
            <div>
                <label class="block text-sm font-semibold mb-1.5" for="hdChangeCurrent">Aktuelle Domain</label>
                <input id="hdChangeCurrent" type="text" readonly class="w-full px-3 py-2" style="background:var(--ds-bg);color:var(--ds-muted)">
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1.5" for="hdChangeNewDomain">Neue Domain <span class="font-normal" style="color:var(--ds-muted)">(optional)</span></label>
                <input id="hdChangeNewDomain" type="text" placeholder="neuedomain.de" class="w-full px-3 py-2">
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1.5" for="hdChangeNewIps">Neue IP-Adresse(n) <span class="font-normal" style="color:var(--ds-muted)">(optional, eine pro Zeile)</span></label>
                <textarea id="hdChangeNewIps" rows="2" placeholder="1.2.3.4" class="w-full px-3 py-2 font-mono resize-none"></textarea>
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1.5" for="hdChangeReason">Begründung <span style="color:var(--ds-danger)">*</span></label>
                <textarea id="hdChangeReason" rows="3" placeholder="z. B. Serverwechsel, neue Infrastruktur …" class="w-full px-3 py-2 resize-none"></textarea>
            </div>
            <div id="hdChangeError" class="hidden rounded-lg px-3 py-2 text-sm" role="alert" style="background:var(--ds-danger-bg);border:1px solid var(--ds-danger-border);color:var(--ds-danger-ink)"></div>
            <div id="hdChangeSuccess" class="hidden rounded-lg px-3 py-2 text-sm" role="status" style="background:var(--ds-success-bg);border:1px solid var(--ds-success-border);color:var(--ds-success)"></div>
            <div class="flex gap-3">
                <button type="button" id="hdChangeSendBtn" class="ds-btn ds-btn--navy flex-1">Antrag einreichen</button>
                <button type="button" class="ds-btn ds-btn--light js-close">Abbrechen</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const $ = (id) => document.getElementById(id);
    let bindingId = null, hdId = null, lastFocus = null;

    function openModal(id, focusId) {
        lastFocus = document.activeElement;
        $(id).classList.remove('hidden');
        (focusId ? $(focusId) : $(id).querySelector('button'))?.focus();
    }
    function closeModal(el) {
        el.classList.add('hidden');
        lastFocus?.focus();
    }
    document.querySelectorAll('[role="dialog"]').forEach((m) => {
        m.addEventListener('click', (e) => { if (e.target === m || e.target.closest('.js-close')) closeModal(m); });
    });
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        document.querySelectorAll('[role="dialog"]:not(.hidden)').forEach(closeModal);
    });

    function flash(btn, text) {
        const label = btn.querySelector('span') || btn;
        const orig = label.textContent;
        label.textContent = text;
        setTimeout(() => { label.textContent = orig; }, 2000);
    }

    // Abo kündigen: Bestätigung mit dem Datum, bis zu dem die Lizenz läuft
    document.querySelectorAll('.js-cancel-license').forEach((btn) => btn.addEventListener('click', () => {
        $('licCancelSub').value = btn.dataset.sub;
        $('licCancelText').textContent = btn.dataset.product + ' läuft bis ' + (btn.dataset.until ? 'zum ' + btn.dataset.until : 'zum Ende des bezahlten Monats')
            + ', es kommt keine weitere Abbuchung. Danach sperrt die Software, Downloads und Updates enden. Bis dahin können Sie die Kündigung zurücknehmen.';
        $('licCancelDialog').showModal();
    }));
    document.querySelectorAll('dialog [data-close]').forEach((b) => b.addEventListener('click', () => b.closest('dialog').close()));

    // Kopieren
    document.querySelectorAll('.js-copy').forEach((btn) => btn.addEventListener('click', () => {
        navigator.clipboard.writeText(btn.dataset.copy).then(() => flash(btn, 'Kopiert'));
    }));

    // Offline-Token
    document.querySelectorAll('.js-offline').forEach((btn) => btn.addEventListener('click', () => {
        $('offlineTokenText').value = btn.dataset.token;
        openModal('offlineModal', 'offlineCopyBtn');
    }));
    $('offlineCopyBtn').addEventListener('click', () => {
        navigator.clipboard.writeText($('offlineTokenText').value).then(() => flash($('offlineCopyBtn'), 'Kopiert'));
    });

    // Domain/IP-Bindung
    document.querySelectorAll('.js-binding').forEach((btn) => btn.addEventListener('click', () => {
        bindingId = btn.dataset.id;
        let ips = [];
        try { ips = JSON.parse(btn.dataset.ips || '[]') || []; } catch (e) {}
        $('bindDomain').value = btn.dataset.domain || '';
        $('bindIps').value = ips.join('\n');
        $('bindingError').classList.add('hidden');
        // Grenze für Wechsel; das erste Eintragen zählt nicht
        const left = btn.dataset.left;
        $('bindingLimit').classList.toggle('hidden', left === '');
        $('bindingLimit').textContent = left === '0'
            ? 'Sie haben die Bindung in den letzten 30 Tagen schon <?= LICENSE_BINDING_CHANGES_PER_30_DAYS ?>-mal geändert. Eilt es, schreiben Sie mir ein Ticket.'
            : 'Sie können die Bindung noch ' + left + '-mal in 30 Tagen ändern.';
        openModal('bindingModal', 'bindDomain');
    }));
    $('bindingSaveBtn').addEventListener('click', async () => {
        const btn = $('bindingSaveBtn'), err = $('bindingError');
        const domain = $('bindDomain').value.trim();
        const ips = $('bindIps').value.split(/[\n,]+/).map((s) => s.trim()).filter(Boolean);
        err.classList.add('hidden');
        btn.disabled = true; btn.textContent = 'Speichern …';
        try {
            const res = await fetch(`/api/licenses/${encodeURIComponent(bindingId)}/binding`, {
                method: 'PUT', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ domain, allowed_ips: ips }),
            });
            const data = await res.json();
            if (!res.ok) { err.textContent = data.error || 'Fehler beim Speichern.'; err.classList.remove('hidden'); return; }
            // Neu laden: der Aktivierungs-Hinweis und die verbleibenden Wechsel ändern sich mit
            location.hash = 'lic-' + bindingId;
            location.reload();
        } catch (e) {
            err.textContent = 'Keine Verbindung. Bitte versuchen Sie es erneut.'; err.classList.remove('hidden');
        } finally {
            btn.disabled = false; btn.textContent = 'Speichern';
        }
    });

    // HostDesk-Änderungsantrag
    document.querySelectorAll('.js-hd-change').forEach((btn) => btn.addEventListener('click', () => {
        hdId = btn.dataset.id;
        $('hdChangeCurrent').value = btn.dataset.domain || '(keine)';
        ['hdChangeNewDomain', 'hdChangeNewIps', 'hdChangeReason'].forEach((id) => { $(id).value = ''; });
        $('hdChangeError').classList.add('hidden'); $('hdChangeSuccess').classList.add('hidden');
        $('hdChangeSendBtn').disabled = false; $('hdChangeSendBtn').textContent = 'Antrag einreichen';
        openModal('hdChangeModal', 'hdChangeNewDomain');
    }));
    $('hdChangeSendBtn').addEventListener('click', async () => {
        const reason = $('hdChangeReason').value.trim(), newDomain = $('hdChangeNewDomain').value.trim(), newIps = $('hdChangeNewIps').value.trim();
        const err = $('hdChangeError'), ok = $('hdChangeSuccess'), btn = $('hdChangeSendBtn');
        err.classList.add('hidden'); ok.classList.add('hidden');
        if (!reason) { err.textContent = 'Bitte geben Sie eine Begründung an.'; err.classList.remove('hidden'); return; }
        if (!newDomain && !newIps) { err.textContent = 'Bitte geben Sie mindestens eine neue Domain oder IP-Adresse an.'; err.classList.remove('hidden'); return; }
        btn.disabled = true; btn.textContent = 'Wird eingereicht …';
        const lines = [];
        if (newDomain) lines.push('**Neue Domain:** ' + newDomain);
        if (newIps) lines.push('**Neue IPs:** ' + newIps.replace(/\n/g, ', '));
        lines.push('**Begründung:** ' + reason);
        lines.push('**Lizenz-ID:** ' + hdId);
        try {
            const res = await fetch('/api/tickets', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    name: <?= json_encode($currentUserName) ?>, email: <?= json_encode($currentUserEmail) ?>,
                    subject: 'HostDesk Lizenz – Domain/IP Änderungsantrag', message: lines.join('\n'), priority: 'normal',
                }),
            });
            const data = await res.json();
            if (data.success || data.ticket_hash) {
                ok.textContent = 'Antrag eingereicht. Ticket-Nr.: ' + (data.ticket_hash || '–') + '. Ich melde mich per E-Mail.';
                ok.classList.remove('hidden'); btn.textContent = 'Eingereicht';
            } else { throw new Error(data.error || 'Unbekannter Fehler'); }
        } catch (e) {
            err.textContent = 'Fehler beim Einreichen: ' + e.message; err.classList.remove('hidden');
            btn.disabled = false; btn.textContent = 'Antrag einreichen';
        }
    });
})();
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

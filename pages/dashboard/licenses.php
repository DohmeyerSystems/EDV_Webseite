<?php
requireAuth();

$db  = getDB();
$pdo = $db->getConnection();

require_once __DIR__ . '/../../includes/LicenseService.php';
$svc      = new LicenseService($pdo);
$licenses = $svc->myLicenses((string)$_SESSION['user_id']);

$currentUser     = getCurrentUser();
$currentUserName  = trim(($currentUser['first_name'] ?? '') . ' ' . ($currentUser['last_name'] ?? ''));
$currentUserEmail = $currentUser['email'] ?? '';

$typeLabels = [
    'lifetime'     => '♾️ Lebenslang',
    'subscription' => '🔄 Abonnement',
    'per_domain'   => '🌐 Pro-Domain',
];
$statusColors = [
    'active'    => 'bg-green-100 text-green-700',
    'suspended' => 'bg-orange-100 text-orange-700',
    'expired'   => 'bg-red-100 text-red-700',
    'pending'   => 'bg-gray-100 text-gray-600',
];
$statusLabels = [
    'active'    => '✅ Aktiv',
    'suspended' => '⛔ Gesperrt',
    'expired'   => '❌ Abgelaufen',
    'pending'   => '⏳ Ausstehend',
];
$prodTypeIcons = ['web' => '🌐', 'minecraft_plugin' => '🎮', 'software' => '💻'];

$pageTitle = 'Meine Lizenzen';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?> – Dohmeyer Systems</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 min-h-screen">

<?php if (file_exists(__DIR__ . '/../components/dashboard-nav.php')) require_once __DIR__ . '/../components/dashboard-nav.php'; ?>

<div class="max-w-4xl mx-auto px-4 py-8">

    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900">🔑 Meine Lizenzen</h1>
        <p class="text-gray-500 text-sm mt-1">Alle deine erworbenen Lizenzschlüssel</p>
    </div>

    <?php if (empty($licenses)): ?>
    <div class="bg-white border border-gray-200 rounded-xl p-12 text-center">
        <div class="text-5xl mb-4">🔑</div>
        <h3 class="text-lg font-semibold text-gray-700 mb-2">Noch keine Lizenzen</h3>
        <p class="text-gray-500 text-sm mb-6">Du hast noch keine Lizenzen erworben. Schaue dir unsere Produkte an!</p>
        <a href="/services" class="bg-blue-600 text-white px-6 py-2.5 rounded-lg text-sm font-medium hover:bg-blue-700 inline-block">Produkte ansehen</a>
    </div>
    <?php else: ?>

    <div class="space-y-4">
        <?php foreach ($licenses as $lic):
            $allowedIps = json_decode($lic['allowed_ips'] ?? 'null', true) ?? [];
            $canEdit    = !in_array($lic['status'], ['suspended', 'expired']);
        ?>
        <div class="bg-white border border-gray-200 rounded-xl p-6 hover:border-blue-300 transition-colors">
            <div class="flex items-start justify-between gap-4 flex-wrap">
                <div class="flex-1 min-w-0">
                    <!-- Product + type badge -->
                    <div class="flex items-center gap-2 mb-2 flex-wrap">
                        <span class="font-bold text-gray-900">
                            <?= ($prodTypeIcons[$lic['product_type']] ?? '') ?> <?= htmlspecialchars($lic['product_name']) ?>
                        </span>
                        <span class="bg-blue-100 text-blue-700 text-xs px-2 py-0.5 rounded-full">
                            <?= $typeLabels[$lic['type']] ?? $lic['type'] ?>
                        </span>
                        <span class="<?= $statusColors[$lic['status']] ?? 'bg-gray-100 text-gray-600' ?> text-xs px-2 py-0.5 rounded-full">
                            <?= $statusLabels[$lic['status']] ?? $lic['status'] ?>
                        </span>
                    </div>

                    <!-- License key -->
                    <div class="flex items-center gap-2 mb-3">
                        <code id="key-<?= $lic['id'] ?>" class="bg-gray-50 border border-gray-200 px-3 py-1.5 rounded-lg text-sm font-mono tracking-widest text-gray-800">
                            <?= htmlspecialchars($lic['license_key']) ?>
                        </code>
                        <button onclick="copyKey('<?= htmlspecialchars($lic['license_key']) ?>', this)"
                                class="text-xs text-blue-600 hover:text-blue-800 border border-blue-200 px-2 py-1 rounded hover:bg-blue-50 transition-colors">
                            Kopieren
                        </button>
                    </div>

                    <!-- Details grid -->
                    <div class="grid grid-cols-2 md:grid-cols-3 gap-3 text-sm">
                        <div>
                            <p class="text-gray-400 text-xs">Domain</p>
                            <p class="font-medium" id="domain-display-<?= $lic['id'] ?>">
                                <?= $lic['domain'] ? htmlspecialchars($lic['domain']) : '<span class="text-gray-400 italic">–</span>' ?>
                            </p>
                        </div>
                        <div>
                            <p class="text-gray-400 text-xs">Erlaubte IPs</p>
                            <p class="font-medium text-xs" id="ips-display-<?= $lic['id'] ?>">
                                <?= !empty($allowedIps) ? htmlspecialchars(implode(', ', $allowedIps)) : '<span class="text-gray-400 italic">–</span>' ?>
                            </p>
                        </div>
                        <div>
                            <p class="text-gray-400 text-xs">Gültig bis</p>
                            <p class="font-medium <?= $lic['expires_at'] && strtotime($lic['expires_at']) < time() ? 'text-red-600' : '' ?>">
                                <?= $lic['expires_at']
                                    ? date('d.m.Y', strtotime($lic['expires_at']))
                                    : '<span class="text-green-600">Lebenslang</span>' ?>
                            </p>
                        </div>
                        <div>
                            <p class="text-gray-400 text-xs">Erstellt am</p>
                            <p class="font-medium"><?= date('d.m.Y', strtotime($lic['created_at'])) ?></p>
                        </div>
                        <?php if ($lic['last_verified_at']): ?>
                        <div>
                            <p class="text-gray-400 text-xs">Zuletzt geprüft</p>
                            <p class="font-medium"><?= date('d.m.Y H:i', strtotime($lic['last_verified_at'])) ?></p>
                        </div>
                        <?php endif; ?>
                        <div>
                            <p class="text-gray-400 text-xs">Produkt-Slug</p>
                            <code class="text-xs bg-gray-100 px-1.5 py-0.5 rounded"><?= htmlspecialchars($lic['product_slug']) ?></code>
                        </div>
                    </div>
                </div>

                <!-- Actions -->
                <div class="flex flex-col gap-2 shrink-0">
                    <?php if ($lic['product_slug'] === 'hostdesk'): ?>
                    <button onclick="openHdChangeRequest(<?= $lic['id'] ?>, <?= htmlspecialchars(json_encode($lic['domain'] ?? ''), ENT_QUOTES) ?>)"
                            class="text-xs border border-amber-300 text-amber-700 px-3 py-1.5 rounded-lg hover:bg-amber-50 transition-colors">
                        📋 Änderung beantragen
                    </button>
                    <?php elseif ($canEdit): ?>
                    <button onclick="openBindingModal(<?= $lic['id'] ?>, <?= htmlspecialchars(json_encode($lic['domain'] ?? ''), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($allowedIps), ENT_QUOTES) ?>)"
                            class="text-xs border border-blue-300 text-blue-600 px-3 py-1.5 rounded-lg hover:bg-blue-50 transition-colors">
                        🌐 Domain / IP
                    </button>
                    <?php endif; ?>
                    <?php if ($lic['status'] === 'active' && $lic['offline_token']): ?>
                    <button onclick="showOfflineToken('<?= $lic['id'] ?>', `<?= addslashes($lic['offline_token']) ?>`)"
                            class="text-xs border border-gray-300 text-gray-600 px-3 py-1.5 rounded-lg hover:bg-gray-50">
                        Offline-Token
                    </button>
                    <?php endif; ?>
                </div>
            </div>

            <?php
            $hasBinding = !empty($lic['domain']) || !empty($allowedIps);
            if ($lic['status'] === 'suspended'): ?>
            <div class="mt-3 bg-orange-50 border border-orange-200 rounded-lg px-3 py-2 text-xs text-orange-700">
                Diese Lizenz wurde gesperrt. Bitte kontaktiere den Support.
            </div>
            <?php elseif ($lic['status'] === 'expired'): ?>
            <div class="mt-3 bg-red-50 border border-red-200 rounded-lg px-3 py-2 text-xs text-red-700">
                Diese Lizenz ist abgelaufen. Bitte erneuere dein Abonnement.
                <a href="/services" class="underline font-medium ml-1">Verlängern</a>
            </div>
            <?php elseif ($canEdit && !$hasBinding): ?>
            <?php if ($lic['product_slug'] === 'hostdesk'): ?>
            <div class="mt-3 bg-sky-50 border border-sky-200 rounded-lg px-3 py-2 text-xs text-sky-800 flex items-center justify-between gap-3">
                <span>ℹ️ Domain/IP-Änderungen bei HostDesk-Lizenzen sind nur per Antrag möglich.</span>
                <button onclick="openHdChangeRequest(<?= $lic['id'] ?>, <?= htmlspecialchars(json_encode($lic['domain'] ?? ''), ENT_QUOTES) ?>)"
                        class="shrink-0 bg-sky-500 hover:bg-sky-600 text-white font-semibold px-3 py-1 rounded-lg transition-colors">
                    Antrag stellen
                </button>
            </div>
            <?php else: ?>
            <div class="mt-3 bg-yellow-50 border border-yellow-300 rounded-lg px-3 py-2 text-xs text-yellow-800 flex items-center justify-between gap-3">
                <span>⚠️ <strong>Lizenz noch nicht aktiviert</strong> – trage deine Domain oder IP-Adresse ein, damit die Lizenz funktioniert.</span>
                <button onclick="openBindingModal(<?= $lic['id'] ?>, <?= htmlspecialchars(json_encode($lic['domain'] ?? ''), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($allowedIps), ENT_QUOTES) ?>)"
                        class="shrink-0 bg-yellow-400 hover:bg-yellow-500 text-yellow-900 font-semibold px-3 py-1 rounded-lg transition-colors">
                    Jetzt eintragen
                </button>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="mt-6 bg-blue-50 border border-blue-200 rounded-xl p-4 text-sm text-blue-700">
        <strong>Fragen zur Lizenz?</strong> Öffne ein
        <a href="/ticket" class="underline font-medium">Support-Ticket</a> und wir helfen dir weiter.
    </div>
</div>

<!-- Domain/IP binding modal -->
<div id="bindingModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-lg">
        <div class="flex items-center justify-between p-6 border-b">
            <h2 class="text-lg font-bold">🌐 Domain &amp; IP-Bindung</h2>
            <button onclick="closeBindingModal()" class="text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
        </div>
        <div class="p-6 space-y-5">
            <p class="text-sm text-gray-500">
                Trage hier deine Domain und/oder IP-Adressen ein, unter denen diese Lizenz verwendet wird.
                Die Lizenzprüfung schlägt fehl, wenn die Anfrage von einer anderen Domain oder IP kommt.
            </p>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="bindDomain">Domain</label>
                <input id="bindDomain" type="text" placeholder="example.com"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                <p class="text-xs text-gray-400 mt-1">Ohne http:// – z.B. <code>meineshop.de</code></p>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1" for="bindIps">Erlaubte IP-Adressen</label>
                <textarea id="bindIps" rows="3" placeholder="1.2.3.4&#10;5.6.7.8"
                          class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-400 resize-none"></textarea>
                <p class="text-xs text-gray-400 mt-1">Eine IP pro Zeile. Leer lassen = keine Einschränkung.</p>
            </div>

            <div id="bindingError" class="hidden bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg px-3 py-2"></div>

            <div class="flex gap-3 pt-1">
                <button id="bindingSaveBtn" onclick="saveBinding()"
                        class="bg-blue-600 text-white px-5 py-2 rounded-lg text-sm font-medium hover:bg-blue-700 flex-1 disabled:opacity-60">
                    Speichern
                </button>
                <button onclick="closeBindingModal()"
                        class="border border-gray-300 text-gray-700 px-5 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">
                    Abbrechen
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Offline Token Modal -->
<div id="offlineModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-lg">
        <div class="flex items-center justify-between p-6 border-b">
            <h2 class="text-lg font-bold">Offline-Validierungstoken</h2>
            <button onclick="document.getElementById('offlineModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
        </div>
        <div class="p-6">
            <p class="text-sm text-gray-600 mb-3">
                Dieser Token ermöglicht deinem Produkt eine Offline-Validierung für bis zu <strong>7 Tage</strong>.
                Er wird automatisch bei jeder Online-Prüfung erneuert.
            </p>
            <textarea id="offlineTokenText" readonly rows="5"
                      class="w-full bg-gray-50 border border-gray-200 rounded-lg px-3 py-2 text-xs font-mono text-gray-700 resize-none break-all"></textarea>
            <div class="flex gap-3 mt-4">
                <button onclick="copyOfflineToken()"
                        class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-blue-700 flex-1">
                    Token kopieren
                </button>
                <button onclick="document.getElementById('offlineModal').classList.add('hidden')"
                        class="border border-gray-300 text-gray-700 px-4 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">
                    Schließen
                </button>
            </div>
        </div>
    </div>
</div>

<!-- HostDesk Domain/IP Change Request Modal -->
<div id="hdChangeModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-lg">
        <div class="flex items-center justify-between p-6 border-b">
            <div>
                <h2 class="text-lg font-bold">📋 Domain / IP – Änderungsantrag</h2>
                <p class="text-xs text-gray-500 mt-0.5">Änderungen werden nach Prüfung durch den Support angewendet.</p>
            </div>
            <button onclick="document.getElementById('hdChangeModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-2xl">&times;</button>
        </div>
        <div class="p-6 space-y-4">
            <div class="bg-amber-50 border border-amber-200 rounded-lg px-4 py-3 text-sm text-amber-800">
                ⚠️ Domain- und IP-Änderungen bei HostDesk-Lizenzen sind aus Sicherheitsgründen nur auf Antrag möglich. Bitte gib deine gewünschte Änderung und eine Begründung an.
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Aktuelle Domain</label>
                <input id="hdChangeCurrent" type="text" readonly
                       class="w-full border border-gray-200 bg-gray-50 rounded-lg px-3 py-2 text-sm text-gray-500 cursor-not-allowed">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Neue Domain <span class="text-gray-400 font-normal">(optional)</span></label>
                <input id="hdChangeNewDomain" type="text" placeholder="neuedomain.de"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-amber-400">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Neue IP-Adresse(n) <span class="text-gray-400 font-normal">(optional, eine pro Zeile)</span></label>
                <textarea id="hdChangeNewIps" rows="2" placeholder="1.2.3.4"
                          class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-amber-400 resize-none"></textarea>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Begründung <span class="text-red-500">*</span></label>
                <textarea id="hdChangeReason" rows="3" placeholder="z.B. Serverwechsel, neue Infrastruktur, …"
                          class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-amber-400 resize-none"></textarea>
            </div>
            <div id="hdChangeError" class="hidden bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg px-3 py-2"></div>
            <div id="hdChangeSuccess" class="hidden bg-green-50 border border-green-200 text-green-700 text-sm rounded-lg px-3 py-2"></div>
            <div class="flex gap-3 pt-1">
                <button id="hdChangeSendBtn" onclick="submitHdChangeRequest()"
                        class="flex-1 bg-amber-500 text-white px-5 py-2 rounded-lg text-sm font-medium hover:bg-amber-600 disabled:opacity-60">
                    Antrag einreichen
                </button>
                <button onclick="document.getElementById('hdChangeModal').classList.add('hidden')"
                        class="border border-gray-300 text-gray-700 px-5 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">
                    Abbrechen
                </button>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';
?>	
	
<script>
let _bindingLicenseId = null;

function openBindingModal(id, domain, ips) {
    _bindingLicenseId = id;
    document.getElementById('bindDomain').value = domain || '';
    document.getElementById('bindIps').value    = Array.isArray(ips) ? ips.join('\n') : '';
    document.getElementById('bindingError').classList.add('hidden');
    document.getElementById('bindingModal').classList.remove('hidden');
    document.getElementById('bindDomain').focus();
}

function closeBindingModal() {
    document.getElementById('bindingModal').classList.add('hidden');
    _bindingLicenseId = null;
}

async function saveBinding() {
    const btn    = document.getElementById('bindingSaveBtn');
    const errBox = document.getElementById('bindingError');
    const domain = document.getElementById('bindDomain').value.trim();
    const ipsRaw = document.getElementById('bindIps').value;
    const ips    = ipsRaw.split(/[\n,]+/).map(s => s.trim()).filter(Boolean);

    errBox.classList.add('hidden');
    btn.disabled = true;
    btn.textContent = 'Speichern…';

    try {
        const res = await fetch(`/api/licenses/${_bindingLicenseId}/binding`, {
            method: 'PUT',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ domain, allowed_ips: ips }),
        });
        const data = await res.json();

        if (!res.ok) {
            errBox.textContent = data.error || 'Fehler beim Speichern.';
            errBox.classList.remove('hidden');
            return;
        }

        // Update displayed values in the card
        const domainEl = document.getElementById(`domain-display-${_bindingLicenseId}`);
        const ipsEl    = document.getElementById(`ips-display-${_bindingLicenseId}`);
        if (domainEl) domainEl.innerHTML = domain || '<span class="text-gray-400 italic">–</span>';
        if (ipsEl)    ipsEl.innerHTML    = ips.length ? ips.join(', ') : '<span class="text-gray-400 italic">–</span>';

        closeBindingModal();
    } catch {
        errBox.textContent = 'Netzwerkfehler. Bitte versuche es erneut.';
        errBox.classList.remove('hidden');
    } finally {
        btn.disabled = false;
        btn.textContent = 'Speichern';
    }
}

function copyKey(key, btn) {
    navigator.clipboard.writeText(key).then(() => {
        const orig = btn.textContent;
        btn.textContent = '✅ Kopiert!';
        setTimeout(() => btn.textContent = orig, 2000);
    });
}

function showOfflineToken(id, token) {
    document.getElementById('offlineTokenText').value = token;
    document.getElementById('offlineModal').classList.remove('hidden');
}

let _hdChangeLicenseId = null;

function openHdChangeRequest(licId, currentDomain) {
    _hdChangeLicenseId = licId;
    document.getElementById('hdChangeCurrent').value  = currentDomain || '(keine)';
    document.getElementById('hdChangeNewDomain').value = '';
    document.getElementById('hdChangeNewIps').value    = '';
    document.getElementById('hdChangeReason').value    = '';
    document.getElementById('hdChangeError').classList.add('hidden');
    document.getElementById('hdChangeSuccess').classList.add('hidden');
    document.getElementById('hdChangeSendBtn').disabled = false;
    document.getElementById('hdChangeModal').classList.remove('hidden');
}

async function submitHdChangeRequest() {
    const reason    = document.getElementById('hdChangeReason').value.trim();
    const newDomain = document.getElementById('hdChangeNewDomain').value.trim();
    const newIps    = document.getElementById('hdChangeNewIps').value.trim();
    const errEl     = document.getElementById('hdChangeError');
    const sucEl     = document.getElementById('hdChangeSuccess');
    const btn       = document.getElementById('hdChangeSendBtn');

    errEl.classList.add('hidden');
    sucEl.classList.add('hidden');

    if (!reason) {
        errEl.textContent = 'Bitte gib eine Begründung an.';
        errEl.classList.remove('hidden');
        return;
    }
    if (!newDomain && !newIps) {
        errEl.textContent = 'Bitte gib mindestens eine neue Domain oder IP-Adresse an.';
        errEl.classList.remove('hidden');
        return;
    }

    btn.disabled = true;
    btn.textContent = 'Wird eingereicht…';

    const lines = [];
    if (newDomain) lines.push('**Neue Domain:** ' + newDomain);
    if (newIps)    lines.push('**Neue IPs:** ' + newIps.replace(/\n/g, ', '));
    lines.push('**Begründung:** ' + reason);
    lines.push('**Lizenz-ID:** ' + _hdChangeLicenseId);

    const _userName  = <?= json_encode($currentUserName) ?>;
    const _userEmail = <?= json_encode($currentUserEmail) ?>;

    try {
        const res = await fetch('/api/tickets', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                name:     _userName,
                email:    _userEmail,
                subject:  'HostDesk Lizenz – Domain/IP Änderungsantrag',
                message:  lines.join('\n'),
                priority: 'normal',
            }),
        });
        const data = await res.json();
        if (data.success || data.ticket_hash) {
            sucEl.textContent = 'Antrag eingereicht! Ticket-Nr.: ' + (data.ticket_hash || '–') + '. Wir melden uns per E-Mail.';
            sucEl.classList.remove('hidden');
            btn.textContent = 'Eingereicht ✓';
        } else {
            throw new Error(data.error || 'Unbekannter Fehler');
        }
    } catch (err) {
        errEl.textContent = 'Fehler beim Einreichen: ' + err.message;
        errEl.classList.remove('hidden');
        btn.disabled = false;
        btn.textContent = 'Antrag einreichen';
    }
}

function copyOfflineToken() {
    const ta = document.getElementById('offlineTokenText');
    navigator.clipboard.writeText(ta.value).then(() => alert('✅ Token kopiert!'));
}

// Close modals on backdrop click
['bindingModal','offlineModal'].forEach(id => {
    document.getElementById(id).addEventListener('click', function(e) {
        if (e.target === this) this.classList.add('hidden');
    });
});
</script>
</body>
</html>
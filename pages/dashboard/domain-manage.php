<?php
/**
 * Domain verwalten: DNS-Einträge, Nameserver, DNSSEC und Auth-Code über /api/domain-manage.php
 */
if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$db = getDB();
$orderId = intval($_GET['id'] ?? 0);
$domainOrder = $orderId ? $db->fetch("
    SELECT do.*, COALESCE(do.tld, dt.tld) AS tld
    FROM domain_orders do
    LEFT JOIN domain_tlds dt ON do.tld_id = dt.id
    WHERE do.id = ? AND (do.user_id = ? OR ? = 1)
", [$orderId, $_SESSION['user_id'], isAdmin() ? 1 : 0]) : null;

if (!$domainOrder) {
    header('Location: /dashboard/domains');
    exit;
}

require_once __DIR__ . '/../../includes/customer-domains.php';
$fullDomain = $domainOrder['domain_name'] . $domainOrder['tld'];
$isActive = $domainOrder['status'] === 'active';
[$statusText, $statusTone] = domainStatus($domainOrder);

$pageTitle = $fullDomain . ' - Domains';
$pageDescription = 'DNS, Nameserver und DNSSEC für ' . $fullDomain;

// Schnell einrichten: je Dienst die Felder; welche Einträge entstehen, baut das Skript unten
$easyServices = [
    'website'   => ['Website verknüpfen', 'A-Einträge für die Domain und www', 'fa-globe', [['ip', 'IP-Adresse des Webservers', 'text', '', 'z. B. 203.0.113.10']]],
    'email'     => ['E-Mail-Server', 'MX-Eintrag für eingehende Mails', 'fa-envelope', [['server', 'Mailserver', 'text', '', 'z. B. mail.example.com'], ['priority', 'Priorität', 'number', '10', '']]],
    'subdomain' => ['Subdomain weiterleiten', 'CNAME auf eine andere Adresse', 'fa-link', [['name', 'Subdomain', 'text', '', 'z. B. shop'], ['target', 'Ziel', 'text', '', 'z. B. example.com']]],
    'minecraft' => ['Minecraft-Server', 'SRV- und A-Eintrag', 'fa-cube', [['ip', 'IP-Adresse des Servers', 'text', '', 'z. B. 203.0.113.10'], ['port', 'Port', 'number', '25565', '']]],
    'fivem'     => ['FiveM-Server', 'SRV- und A-Eintrag', 'fa-car', [['ip', 'IP-Adresse des Servers', 'text', '', 'z. B. 203.0.113.10'], ['port', 'Port', 'number', '30120', '']]],
    'teamspeak' => ['TeamSpeak-Server', 'SRV- und A-Eintrag', 'fa-headset', [['ip', 'IP-Adresse des Servers', 'text', '', 'z. B. 203.0.113.10'], ['port', 'Port', 'number', '9987', '']]],
];

ob_start();
?>

<header class="mb-6">
    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
        <h1 class="font-display font-extrabold text-3xl break-all"><?= htmlspecialchars($fullDomain) ?></h1>
        <span class="ds-status <?= $statusTone ?>"><?= htmlspecialchars($statusText) ?></span>
    </div>
    <p class="text-[15px] mt-1" style="color:var(--ds-muted)">
        <a href="/dashboard/domains" class="underline" style="color:var(--ds-ink)">Domains</a> · <?= htmlspecialchars(domainMeta($domainOrder)) ?>
    </p>
</header>

<?php if (!$isActive): ?>
<div class="ds-alert ds-alert--info max-w-3xl"><i class="fas fa-circle-info mt-0.5" aria-hidden="true"></i><span>Die Domain ist noch nicht aktiv. DNS, Nameserver und Auth-Code lassen sich ändern, sobald die Registrierung abgeschlossen ist.</span></div>
<?php else: ?>

<div id="dm-status" class="ds-alert mb-5" role="status" hidden><i class="fas mt-0.5" aria-hidden="true"></i><span></span></div>

<section class="ds-card min-w-0" aria-label="Domain verwalten">
    <div class="px-6 sm:px-7 pt-2">
        <div class="ds-tabs" role="tablist" aria-label="Bereiche">
            <?php foreach (['dns' => 'DNS-Einträge', 'nameservers' => 'Nameserver', 'dnssec' => 'DNSSEC', 'authcode' => 'Auth-Code'] as $key => $label): ?>
            <button type="button" class="ds-tab" role="tab" id="tab-<?= $key ?>" aria-controls="content-<?= $key ?>" aria-selected="<?= $key === 'dns' ? 'true' : 'false' ?>" data-tab="<?= $key ?>"><?= $label ?></button>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="p-6 sm:p-7">
        <div id="content-dns" role="tabpanel" aria-labelledby="tab-dns">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <p class="text-[15px]" style="color:var(--ds-muted)">Wohin Ihre Domain zeigt: Website, Mail und Dienste.</p>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="ds-btn ds-btn--light ds-btn--sm" data-open-easy>Schnell einrichten</button>
                    <button type="button" class="ds-btn ds-btn--navy ds-btn--sm" data-open-dns>Eintrag hinzufügen</button>
                </div>
            </div>
            <p id="dns-loading" class="text-[15px] py-4" style="color:var(--ds-muted)"><i class="fas fa-spinner fa-spin mr-2" aria-hidden="true"></i>DNS-Einträge werden geladen …</p>
            <div id="dns-error" class="ds-alert ds-alert--error" hidden><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span id="dns-error-text"></span></div>
            <p id="dns-empty" class="text-[15px] py-4" style="color:var(--ds-muted)" hidden>Noch keine Einträge. Mit „Schnell einrichten“ verknüpfen Sie die Domain in einem Schritt mit Ihrer Website oder Ihrem Mailserver.</p>
            <div id="dns-table" hidden>
                <div class="ds-dns-row ds-dns-row--head" aria-hidden="true"><span>Typ</span><span>Name</span><span>Inhalt</span><span>TTL</span><span>Prio</span><span></span></div>
                <ul id="dns-records" aria-label="DNS-Einträge"></ul>
            </div>
        </div>

        <div id="content-nameservers" role="tabpanel" aria-labelledby="tab-nameservers" hidden>
            <p class="text-[15px] mb-4" style="color:var(--ds-muted)">Zwei bis sechs Nameserver. Eine Änderung braucht bis zu 48 Stunden, bis sie überall gilt.</p>
            <p id="ns-loading" class="text-[15px] py-4" style="color:var(--ds-muted)"><i class="fas fa-spinner fa-spin mr-2" aria-hidden="true"></i>Nameserver werden geladen …</p>
            <div id="ns-content" hidden>
                <div id="ns-list" class="flex flex-col gap-3 max-w-xl"></div>
                <div class="flex flex-wrap gap-3 mt-5">
                    <button type="button" class="ds-btn ds-btn--navy" data-ns-save>Nameserver speichern</button>
                    <button type="button" class="ds-btn ds-btn--light" data-ns-add>Nameserver hinzufügen</button>
                    <button type="button" class="ds-btn ds-btn--light" data-ns-reset>Meine Standard-Nameserver</button>
                </div>
            </div>
        </div>

        <div id="content-dnssec" role="tabpanel" aria-labelledby="tab-dnssec" hidden>
            <p class="text-[15px] mb-4 max-w-2xl" style="color:var(--ds-muted)">DNSSEC signiert Ihre DNS-Antworten, damit niemand Besucher auf eine gefälschte Adresse umleiten kann.</p>
            <p id="dnssec-loading" class="text-[15px] py-4" style="color:var(--ds-muted)"><i class="fas fa-spinner fa-spin mr-2" aria-hidden="true"></i>Status wird geladen …</p>
            <div id="dnssec-content" hidden>
                <div class="flex flex-wrap items-center gap-3">
                    <span id="dnssec-chip" class="ds-status"></span>
                    <button type="button" id="dnssec-toggle" class="ds-btn ds-btn--sm"></button>
                </div>
                <dl id="dnssec-details" class="mt-5 grid grid-cols-[auto_minmax(0,1fr)] gap-x-6 gap-y-2 text-[15px]" hidden></dl>
            </div>
        </div>

        <div id="content-authcode" role="tabpanel" aria-labelledby="tab-authcode" hidden>
            <p class="text-[15px] max-w-2xl" style="color:var(--ds-muted)">Mit dem Auth-Code ziehen Sie die Domain zu einem anderen Anbieter um. Geben Sie ihn nur dem neuen Anbieter.</p>
            <button type="button" id="authcode-btn" class="ds-btn ds-btn--light mt-5">Auth-Code anzeigen</button>
            <div id="authcode-display" class="mt-5 max-w-xl" hidden>
                <label for="authcode-value" class="ds-label">Auth-Code</label>
                <div class="flex gap-3">
                    <input type="text" id="authcode-value" readonly class="font-mono">
                    <button type="button" class="ds-btn ds-btn--light shrink-0" data-copy-authcode>Kopieren</button>
                </div>
            </div>
        </div>
    </div>
</section>

<dialog id="dnsModal" class="ds-dialog" aria-labelledby="dnsModalTitle">
    <div class="ds-dialog__head">
        <h2 id="dnsModalTitle" class="font-display font-bold text-xl">Eintrag hinzufügen</h2>
        <form method="dialog"><button class="ds-dialog__close" aria-label="Schließen"><i class="fas fa-xmark" aria-hidden="true"></i></button></form>
    </div>
    <form id="dnsForm" class="flex flex-col gap-4">
        <input type="hidden" id="dns-record-id">
        <div>
            <label for="dns-type" class="ds-label">Typ</label>
            <select id="dns-type" required>
                <option value="A">A – IPv4-Adresse</option>
                <option value="AAAA">AAAA – IPv6-Adresse</option>
                <option value="CNAME">CNAME – Alias</option>
                <option value="MX">MX – Mailserver</option>
                <option value="TXT">TXT – Text</option>
                <option value="NS">NS – Nameserver</option>
                <option value="SRV">SRV – Dienst</option>
                <option value="CAA">CAA – Zertifizierungsstelle</option>
            </select>
        </div>
        <div>
            <label for="dns-name" class="ds-label">Name</label>
            <p id="dns-name-hint" class="ds-hint">Leer oder @ für <?= htmlspecialchars($fullDomain) ?> selbst.</p>
            <div class="ds-input-suffix">
                <input type="text" id="dns-name" placeholder="@" aria-describedby="dns-name-hint">
                <span>.<?= htmlspecialchars($fullDomain) ?></span>
            </div>
        </div>
        <div>
            <label for="dns-content" class="ds-label">Inhalt</label>
            <input type="text" id="dns-content" required placeholder="z. B. 203.0.113.10">
        </div>
        <div id="dns-priority-field" hidden>
            <label for="dns-priority" class="ds-label">Priorität</label>
            <input type="number" id="dns-priority" value="10" min="0" max="65535">
        </div>
        <div>
            <label for="dns-ttl" class="ds-label">Gültigkeit im Zwischenspeicher (TTL)</label>
            <select id="dns-ttl">
                <option value="300">5 Minuten</option>
                <option value="600">10 Minuten</option>
                <option value="1800">30 Minuten</option>
                <option value="3600" selected>1 Stunde</option>
                <option value="14400">4 Stunden</option>
                <option value="86400">1 Tag</option>
            </select>
        </div>
        <div id="dns-form-error" class="ds-alert ds-alert--error" role="alert" hidden><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span></span></div>
        <div><button type="submit" class="ds-btn ds-btn--navy">Eintrag speichern</button></div>
    </form>
</dialog>

<dialog id="easyDnsModal" class="ds-dialog" aria-labelledby="easyDnsTitle">
    <div class="ds-dialog__head">
        <div>
            <h2 id="easyDnsTitle" class="font-display font-bold text-xl">Schnell einrichten</h2>
            <p class="text-[15px] mt-1" style="color:var(--ds-muted)">Die nötigen Einträge entstehen in einem Schritt.</p>
        </div>
        <form method="dialog"><button class="ds-dialog__close" aria-label="Schließen"><i class="fas fa-xmark" aria-hidden="true"></i></button></form>
    </div>
    <div id="easyDnsServices" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <?php foreach ($easyServices as $key => [$title, $desc, $icon]): ?>
        <button type="button" class="ds-choice-btn" data-easy="<?= $key ?>">
            <span class="w-10 h-10 shrink-0 rounded-lg grid place-items-center" style="background:var(--ds-navy-tint);color:var(--ds-navy-800)" aria-hidden="true"><i class="fas <?= $icon ?>"></i></span>
            <span class="min-w-0"><span class="block font-semibold text-[15px]"><?= $title ?></span><span class="block text-[13px]" style="color:var(--ds-muted)"><?= $desc ?></span></span>
        </button>
        <?php endforeach; ?>
    </div>
    <?php foreach ($easyServices as $key => [$title, $desc, $icon, $fields]): ?>
    <form class="flex flex-col gap-4" data-easy-form="<?= $key ?>" hidden>
        <button type="button" class="self-start text-[15px] underline" style="color:var(--ds-ink)" data-easy-back>Zurück zur Auswahl</button>
        <h3 class="font-semibold text-base"><?= $title ?> <span class="font-normal" style="color:var(--ds-muted)">· <?= $desc ?></span></h3>
        <?php foreach ($fields as [$name, $label, $type, $value, $placeholder]): ?>
        <div>
            <label for="easy-<?= $key ?>-<?= $name ?>" class="ds-label"><?= $label ?></label>
            <?php if ($key === 'subdomain' && $name === 'name'): ?>
            <div class="ds-input-suffix"><input type="text" id="easy-<?= $key ?>-<?= $name ?>" name="<?= $name ?>" placeholder="<?= $placeholder ?>" required><span>.<?= htmlspecialchars($fullDomain) ?></span></div>
            <?php else: ?>
            <input type="<?= $type ?>" id="easy-<?= $key ?>-<?= $name ?>" name="<?= $name ?>" value="<?= $value ?>" placeholder="<?= $placeholder ?>"<?= $type === 'number' ? ' min="0" max="65535"' : ' required' ?>>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <div class="ds-alert ds-alert--error" role="alert" data-easy-error hidden><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span></span></div>
        <div><button type="submit" class="ds-btn ds-btn--navy">Einträge anlegen</button></div>
    </form>
    <?php endforeach; ?>
</dialog>

<script>
(function () {
    var orderId = <?= (int) $orderId ?>;
    var fullDomain = <?= json_encode($fullDomain) ?>;
    var defaultNameservers = ['nameserver01.eu', 'nameserver02.eu', 'nameserver03.eu', 'nameserver04.eu', 'nameserver05.eu', 'nameserver06.eu'];
    var $ = function (id) { return document.getElementById(id); };
    var show = function (el, on) { el.hidden = !on; };
    // Alles, was von der Registrar-API kommt, nur als Text einsetzen
    var esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };

    function apiCall(action, data) {
        return fetch('/api/domain-manage.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(Object.assign({ action: action, order_id: orderId }, data || {}))
        }).then(function (r) { return r.json(); });
    }
    function notify(message, ok) {
        var box = $('dm-status');
        box.className = 'ds-alert mb-5 ' + (ok ? 'ds-alert--success' : 'ds-alert--error');
        box.querySelector('i').className = 'fas mt-0.5 ' + (ok ? 'fa-circle-check' : 'fa-circle-exclamation');
        box.querySelector('span').textContent = message;
        box.hidden = false;
        box.scrollIntoView({ block: 'nearest' });
    }
    var failed = function (result) { return (result && result.error) || 'Das hat nicht geklappt. Bitte versuchen Sie es noch einmal.'; };

    // Reiter: Auswahl steht im Anker (#nameservers), damit Neuladen und Zurück funktionieren
    var loaders = { dns: loadDnsRecords, nameservers: loadNameservers, dnssec: loadDnssec };
    function showTab(tab, push) {
        if (!$('tab-' + tab)) tab = 'dns';
        document.querySelectorAll('[role="tab"]').forEach(function (b) {
            var on = b.dataset.tab === tab;
            b.setAttribute('aria-selected', on ? 'true' : 'false');
            show($('content-' + b.dataset.tab), on);
        });
        if (push) {
            history.replaceState(null, '', tab === 'dns' ? location.pathname + location.search : '#' + tab);
            $('dm-status').hidden = true;   // Meldung gehört zum Reiter, in dem sie entstand
        }
        if (loaders[tab]) loaders[tab]();
    }
    document.querySelectorAll('[role="tab"]').forEach(function (b) {
        b.addEventListener('click', function () { showTab(b.dataset.tab, true); });
    });

    // DNS-Einträge
    var records = [];
    function loadDnsRecords() {
        show($('dns-loading'), true); show($('dns-table'), false); show($('dns-empty'), false); show($('dns-error'), false);
        apiCall('get_dns').then(function (result) {
            show($('dns-loading'), false);
            if (!result.success) {
                var text = result.error || '';
                $('dns-error-text').textContent = /not found/i.test(text)
                    ? 'Für diese Domain lassen sich die DNS-Einträge hier nicht verwalten. Schreiben Sie mir ein Ticket, dann trage ich sie ein.'
                    : failed(result);
                show($('dns-error'), true);
                return;
            }
            records = result.records || [];
            if (!records.length) { show($('dns-empty'), true); return; }
            $('dns-records').innerHTML = records.map(function (r, i) {
                var label = esc(r.type + ' ' + (r.name || '@'));
                return '<li class="ds-dns-row">'
                    + '<span class="ds-dns-row__type"><span class="ds-status">' + esc(r.type) + '</span></span>'
                    + '<span class="ds-dns-row__name font-mono">' + esc(r.name || '@') + '</span>'
                    + '<span class="ds-dns-row__content font-mono">' + esc(r.content) + '</span>'
                    + '<span class="ds-dns-row__ttl tabular-nums"><span class="sm:hidden">TTL </span>' + esc(r.ttl) + '</span>'
                    + '<span class="ds-dns-row__prio tabular-nums">' + (r.priority ? '<span class="sm:hidden">Prio </span>' + esc(r.priority) : '<span class="hidden sm:inline">–</span>') + '</span>'
                    + '<span class="ds-dns-row__actions">'
                    + '<button type="button" class="ds-icon-btn" data-edit="' + i + '" aria-label="Eintrag ' + label + ' bearbeiten"><i class="fas fa-pen" aria-hidden="true"></i></button>'
                    + '<button type="button" class="ds-icon-btn ds-icon-btn--danger" data-delete="' + i + '" aria-label="Eintrag ' + label + ' löschen"><i class="fas fa-trash" aria-hidden="true"></i></button>'
                    + '</span></li>';
            }).join('');
            show($('dns-table'), true);
        }).catch(function () {
            show($('dns-loading'), false);
            $('dns-error-text').textContent = failed();
            show($('dns-error'), true);
        });
    }
    $('dns-records').addEventListener('click', function (e) {
        var edit = e.target.closest('[data-edit]'), del = e.target.closest('[data-delete]');
        if (edit) openDnsModal(records[edit.dataset.edit]);
        if (del) deleteDnsRecord(records[del.dataset.delete]);
    });

    function updateDnsFields() { show($('dns-priority-field'), ['MX', 'SRV'].indexOf($('dns-type').value) !== -1); }
    $('dns-type').addEventListener('change', updateDnsFields);
    function openDnsModal(record) {
        $('dnsModalTitle').textContent = record ? 'Eintrag bearbeiten' : 'Eintrag hinzufügen';
        $('dns-record-id').value = (record && record.id) || '';
        $('dns-type').value = (record && record.type) || 'A';
        $('dns-name').value = (record && record.name) || '';
        $('dns-content').value = (record && record.content) || '';
        $('dns-ttl').value = (record && record.ttl) || '3600';
        $('dns-priority').value = (record && record.priority) || '10';
        show($('dns-form-error'), false);
        updateDnsFields();
        $('dnsModal').showModal();
    }
    document.querySelector('[data-open-dns]').addEventListener('click', function () { openDnsModal(null); });
    $('dnsForm').addEventListener('submit', function (e) {
        e.preventDefault();
        var id = $('dns-record-id').value;
        var type = $('dns-type').value;
        var data = { type: type, name: $('dns-name').value.trim(), content: $('dns-content').value.trim(), ttl: parseInt($('dns-ttl').value, 10) };
        if (type === 'MX' || type === 'SRV') data.priority = parseInt($('dns-priority').value, 10) || 0;
        if (id) data.record_id = id;
        var button = this.querySelector('[type="submit"]');
        button.disabled = true;
        apiCall(id ? 'update_dns' : 'create_dns', data).then(function (result) {
            button.disabled = false;
            if (!result.success) throw result;
            $('dnsModal').close();
            notify('Der Eintrag ist gespeichert. Bis er überall gilt, kann es bis zur eingestellten TTL dauern.', true);
            loadDnsRecords();
        }).catch(function (result) {
            button.disabled = false;
            $('dns-form-error').querySelector('span').textContent = failed(result);
            show($('dns-form-error'), true);
        });
    });
    function deleteDnsRecord(record) {
        customModal.confirm('Diesen Eintrag löschen? Dienste, die ihn brauchen, sind danach nicht mehr erreichbar.', 'Eintrag löschen', { confirmText: 'Löschen', cancelText: 'Abbrechen' })
            .then(function (ok) {
                if (!ok) return;
                return apiCall('delete_dns', { record_id: record.id }).then(function (result) {
                    if (!result.success) return notify(failed(result), false);
                    notify('Der Eintrag ist gelöscht.', true);
                    loadDnsRecords();
                });
            }).catch(function () { notify(failed(), false); });
    }

    // Nameserver
    var nameservers = [];
    function loadNameservers() {
        show($('ns-loading'), true); show($('ns-content'), false);
        apiCall('get_nameservers').then(function (result) {
            nameservers = (result.nameservers && result.nameservers.length) ? result.nameservers : defaultNameservers.slice();
            renderNameservers();
            show($('ns-loading'), false); show($('ns-content'), true);
        }).catch(function () { show($('ns-loading'), false); notify(failed(), false); });
    }
    function renderNameservers() {
        $('ns-list').innerHTML = nameservers.map(function (ns, i) {
            return '<div class="flex items-end gap-2"><div class="flex-1"><label class="ds-label" for="ns-' + i + '">Nameserver ' + (i + 1) + '</label>'
                + '<input type="text" id="ns-' + i + '" data-ns="' + i + '" value="' + esc(ns) + '" autocomplete="off" spellcheck="false"></div>'
                + (nameservers.length > 2 ? '<button type="button" class="ds-icon-btn ds-icon-btn--danger mb-0.5" data-ns-remove="' + i + '" aria-label="Nameserver ' + (i + 1) + ' entfernen"><i class="fas fa-xmark" aria-hidden="true"></i></button>' : '')
                + '</div>';
        }).join('');
        document.querySelector('[data-ns-add]').hidden = nameservers.length >= 6;
    }
    $('ns-list').addEventListener('input', function (e) { if (e.target.dataset.ns) nameservers[e.target.dataset.ns] = e.target.value; });
    $('ns-list').addEventListener('click', function (e) {
        var b = e.target.closest('[data-ns-remove]');
        if (b) { nameservers.splice(+b.dataset.nsRemove, 1); renderNameservers(); }
    });
    document.querySelector('[data-ns-add]').addEventListener('click', function () {
        nameservers.push(''); renderNameservers(); $('ns-' + (nameservers.length - 1)).focus();
    });
    document.querySelector('[data-ns-reset]').addEventListener('click', function () { nameservers = defaultNameservers.slice(); renderNameservers(); });
    document.querySelector('[data-ns-save]').addEventListener('click', function () {
        var list = nameservers.map(function (n) { return n.trim(); }).filter(Boolean);
        if (list.length < 2) return notify('Bitte geben Sie mindestens zwei Nameserver an.', false);
        apiCall('update_nameservers', { nameservers: list }).then(function (result) {
            notify(result.success ? 'Die Nameserver sind gespeichert. Bis die Änderung überall gilt, kann es bis zu 48 Stunden dauern.' : failed(result), !!result.success);
        }).catch(function () { notify(failed(), false); });
    });

    // DNSSEC
    function loadDnssec() {
        show($('dnssec-loading'), true); show($('dnssec-content'), false);
        apiCall('get_dnssec').then(function (result) {
            var on = !!result.enabled, d = result.dnssec;
            $('dnssec-chip').className = 'ds-status ' + (on ? 'ds-status--ok' : 'ds-status--muted');
            $('dnssec-chip').textContent = on ? 'Aktiv' : 'Aus';
            var toggle = $('dnssec-toggle');
            toggle.className = 'ds-btn ds-btn--sm ' + (on ? 'ds-btn--danger' : 'ds-btn--navy');
            toggle.textContent = on ? 'DNSSEC ausschalten' : 'DNSSEC einschalten';
            toggle.dataset.on = on ? '1' : '';
            $('dnssec-details').innerHTML = on && d
                ? '<dt style="color:var(--ds-muted)">Flags</dt><dd class="font-mono">' + esc(d.flags || '–') + '</dd>'
                  + '<dt style="color:var(--ds-muted)">Algorithmus</dt><dd class="font-mono">' + esc(d.algorithm || '–') + '</dd>'
                  + '<dt style="color:var(--ds-muted)">Öffentlicher Schlüssel</dt><dd class="font-mono text-[13px] break-all">' + esc(d.publicKey || '–') + '</dd>'
                : '';
            show($('dnssec-details'), !!(on && d));
            show($('dnssec-loading'), false); show($('dnssec-content'), true);
        }).catch(function () { show($('dnssec-loading'), false); notify(failed(), false); });
    }
    $('dnssec-toggle').addEventListener('click', function () {
        var on = !!this.dataset.on;
        customModal.confirm(on ? 'DNSSEC ausschalten? Die Signatur fällt weg, Ihre Domain bleibt erreichbar.' : 'DNSSEC für diese Domain einschalten?',
            on ? 'DNSSEC ausschalten' : 'DNSSEC einschalten', { confirmText: on ? 'Ausschalten' : 'Einschalten', cancelText: 'Abbrechen' })
            .then(function (ok) {
                if (!ok) return;
                return apiCall(on ? 'disable_dnssec' : 'enable_dnssec').then(function (result) {
                    notify(result.success ? (on ? 'DNSSEC ist ausgeschaltet.' : 'DNSSEC ist eingeschaltet.') : failed(result), !!result.success);
                    loadDnssec();
                });
            }).catch(function () { notify(failed(), false); });
    });

    // Auth-Code
    $('authcode-btn').addEventListener('click', function () {
        var btn = this;
        btn.disabled = true;
        apiCall('get_authcode').then(function (result) {
            if (!result.success || !result.auth_code) throw result;
            $('authcode-value').value = result.auth_code;
            show($('authcode-display'), true);
            btn.hidden = true;
        }).catch(function (result) { btn.disabled = false; notify(failed(result), false); });
    });
    document.querySelector('[data-copy-authcode]').addEventListener('click', function () {
        var b = this;
        navigator.clipboard.writeText($('authcode-value').value).then(function () { b.textContent = 'Kopiert'; });
    });

    // Schnell einrichten
    function easyView(key) {
        show($('easyDnsServices'), !key);
        document.querySelectorAll('[data-easy-form]').forEach(function (f) { show(f, f.dataset.easyForm === key); });
        var first = key && document.querySelector('[data-easy-form="' + key + '"] input');
        if (first) first.focus();
    }
    document.querySelector('[data-open-easy]').addEventListener('click', function () { easyView(null); $('easyDnsModal').showModal(); });
    document.querySelectorAll('[data-easy]').forEach(function (b) { b.addEventListener('click', function () { easyView(b.dataset.easy); }); });
    document.querySelectorAll('[data-easy-back]').forEach(function (b) { b.addEventListener('click', function () { easyView(null); }); });

    var dot = function (host) { return host.slice(-1) === '.' ? host : host + '.'; };
    // SRV zeigt auf einen Hostnamen, nie auf eine IP (RFC 2782): auf die Domain selbst, deren A-Eintrag gleich mit entsteht
    var srv = function (service, v, port) {
        return [{ type: 'SRV', name: service, content: '0 5 ' + (parseInt(v.port, 10) || port) + ' ' + dot(fullDomain), ttl: 3600, priority: 0 },
                { type: 'A', name: '', content: v.ip, ttl: 3600 }];
    };
    var builders = {
        website: function (v) { return [{ type: 'A', name: '', content: v.ip, ttl: 3600 }, { type: 'A', name: 'www', content: v.ip, ttl: 3600 }]; },
        email: function (v) { return [{ type: 'MX', name: '', content: dot(v.server), ttl: 3600, priority: parseInt(v.priority, 10) || 10 }]; },
        subdomain: function (v) { return [{ type: 'CNAME', name: v.name, content: dot(v.target), ttl: 3600 }]; },
        minecraft: function (v) { return srv('_minecraft._tcp', v, 25565); },
        fivem: function (v) { return srv('_cfx._udp', v, 30120); },
        teamspeak: function (v) { return srv('_ts3._udp', v, 9987); }
    };
    document.querySelectorAll('[data-easy-form]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var values = {};
            new FormData(form).forEach(function (val, key) { values[key] = String(val).trim(); });
            var list = builders[form.dataset.easyForm](values), errors = [], done = 0;
            var button = form.querySelector('[type="submit"]'), box = form.querySelector('[data-easy-error]');
            button.disabled = true; box.hidden = true;
            list.reduce(function (p, record) {
                return p.then(function () {
                    return apiCall('create_dns', record).then(function (r) { r.success ? done++ : errors.push(failed(r)); }, function () { errors.push(failed()); });
                });
            }, Promise.resolve()).then(function () {
                button.disabled = false;
                if (!errors.length) {
                    $('easyDnsModal').close();
                    notify(done === 1 ? 'Der Eintrag ist angelegt.' : done + ' Einträge sind angelegt.', true);
                    return loadDnsRecords();
                }
                box.querySelector('span').textContent = (done ? done + ' von ' + list.length + ' Einträgen angelegt. ' : '') + errors.join(' ');
                box.hidden = false;
                if (done) loadDnsRecords();
            });
        });
    });

    showTab(location.hash.slice(1) || 'dns', false);
})();
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

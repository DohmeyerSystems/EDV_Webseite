<?php
/**
 * Eine Domain verwalten: DNS-Einträge (Skrime ersetzt immer alle), Nameserver, Auth-Code für den Umzug, Kündigung
 * zum Ende des bezahlten Jahres. Nur registrierte Domains des Kunden.
 */
require_once __DIR__ . '/../../includes/domains.php';

$userId = (string) $_SESSION['user_id'];
$row = domainForUser($userId, (int) ($_GET['id'] ?? 0));
if (!$row || !in_array($row['status'], ['active', 'past_due'], true) || empty($row['skrime_order_id'])) {
    header('Location: /dashboard/domains');
    exit;
}
$skrime = domainSkrime();
$notice = null;
$dnsErrors = [];
$authCode = null;
$postedRecords = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_protect();
    $action = $_POST['action'] ?? '';
    if ($action === 'dns') {
        $rows = [];
        foreach ((array) ($_POST['records'] ?? []) as $r) {
            $rows[] = ['name' => (string) ($r['name'] ?? ''), 'type' => (string) ($r['type'] ?? ''), 'data' => (string) ($r['data'] ?? '')];
        }
        $check = domainValidateDnsRecords($rows);
        $dnsErrors = $check['errors'];
        $postedRecords = $rows;
        if (!$dnsErrors) {
            $res = $skrime->setDnsRecords($row['domain'], $check['records']);
            $notice = $res['success'] ? ['success', 'Die DNS-Einträge sind gespeichert. Bis sie überall wirken, kann es einige Stunden dauern.']
                                      : ['error', 'Skrime hat die Einträge nicht übernommen: ' . $res['error']];
            if ($res['success']) {
                $postedRecords = null;
                securityLog('log', $userId, 'domain_dns_changed', json_encode(['id' => (int) $row['id'], 'records' => count($check['records'])]));
            }
        } else {
            $notice = ['error', 'Bitte prüfen Sie die markierten DNS-Einträge.'];
        }
    } elseif ($action === 'nameservers') {
        $res = $skrime->setNameservers($row['domain'], array_slice((array) ($_POST['ns'] ?? []), 0, 6));
        $notice = $res['success'] ? ['success', 'Die Nameserver sind geändert.'] : ['error', $res['error']];
        if ($res['success']) securityLog('log', $userId, 'domain_ns_changed', json_encode(['id' => (int) $row['id']]));
    } elseif ($action === 'authcode') {
        $res = $skrime->authCode($row['domain']);
        if ($res['success']) {
            $authCode = $res['auth_code'];
            securityLog('log', $userId, 'domain_authcode_shown', json_encode(['id' => (int) $row['id']]));
        } else {
            $notice = ['error', 'Der Auth-Code ließ sich gerade nicht abrufen. Bitte versuchen Sie es später noch einmal oder schreiben Sie mir.'];
        }
    } elseif ($action === 'cancel' && empty($row['cancel_at_period_end'])) {
        $res = domainCancel($row);
        if ($res['success']) {
            $end = $res['end'] ? date('d.m.Y', strtotime($res['end'])) : 'zum Ende des bezahlten Jahres';
            domainMailCustomer($row, 'Kündigung von ' . $row['domain'] . ' bestätigt',
                '<p>Ihre Domain <strong>' . htmlspecialchars($row['domain']) . '</strong> ist gekündigt und läuft am ' . htmlspecialchars($end) . ' aus. Es wird nichts mehr abgebucht.</p>'
                . '<p>Möchten Sie die Domain behalten, holen Sie sich vorher im Kundenbereich den Auth-Code und ziehen sie zu einem anderen Anbieter um.</p>',
                'Zu meinen Domains', SITE_URL . '/dashboard/domains', 'domain_cancelled');
            securityLog('log', $userId, 'domain_cancelled', json_encode(['id' => (int) $row['id']]));
            $notice = ['success', 'Die Domain ist zum ' . $end . ' gekündigt. Eine Bestätigung kommt per Mail.'];
        } else {
            $notice = ['error', 'Die Kündigung ließ sich gerade nicht übermitteln. Bitte versuchen Sie es gleich noch einmal oder nutzen Sie den Kündigungsbutton unten auf der Seite.'];
        }
    }
    $row = domainForUser($userId, (int) $row['id']);
}

$dns = $skrime->dnsRecords($row['domain']);
$ns  = $skrime->nameservers($row['domain']);
$records = $postedRecords ?? $dns['records'];
$records[] = ['name' => '', 'type' => 'A', 'data' => ''];   // freie Zeile für einen neuen Eintrag
$nameservers = array_pad($ns['nameservers'], 6, '');
$date = fn($d) => $d ? date('d.m.Y', strtotime((string) $d)) : '–';

$pageTitle = $row['domain'] . ' - Domains';
ob_start();
?>

<header class="mb-6">
    <a href="/dashboard/domains" class="text-sm" style="color:var(--ds-muted)"><i class="fas fa-arrow-left text-xs" aria-hidden="true"></i> Domains</a>
    <h1 class="font-display font-extrabold text-3xl mt-2 break-all"><?= htmlspecialchars($row['domain']) ?></h1>
    <p class="text-[15px] mt-1" style="color:var(--ds-muted)">
        <?= !empty($row['cancel_at_period_end']) ? 'Gekündigt zum ' . $date($row['current_period_end']) : 'Nächste Abbuchung am ' . $date($row['next_billing_date']) . ', ' . formatPrice((float) $row['yearly_price']) ?>
    </p>
</header>

<?php if ($notice): [$kind, $text] = $notice; ?>
<div class="ds-alert ds-alert--<?= $kind ?> mb-5" role="<?= $kind === 'error' ? 'alert' : 'status' ?>"><i class="fas <?= $kind === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check' ?> mt-0.5" aria-hidden="true"></i><span><?= htmlspecialchars($text) ?></span></div>
<?php endif; ?>

<div class="flex flex-col gap-5 max-w-4xl">
<section class="ds-card p-6 sm:p-7" aria-labelledby="dns-title">
    <h2 id="dns-title" class="font-display font-bold text-[21px]">DNS-Einträge</h2>
    <p class="text-sm mt-1 mb-4" style="color:var(--ds-muted)">Name leer oder @ für die Domain selbst, sonst die Subdomain (z. B. www). MX mit Priorität: „10 mail.example.de“. Gilt nur, solange die Nameserver von Skrime eingetragen sind. Zum Löschen den Wert leeren.</p>
    <?php if (!$dns['success']): ?>
    <div class="ds-alert ds-alert--error mb-4" role="alert"><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span>Die Einträge ließen sich gerade nicht laden. Speichern Sie erst, wenn sie wieder angezeigt werden, sonst ersetzen Sie alle bestehenden.</span></div>
    <?php else: ?>
    <form method="POST">
        <input type="hidden" name="action" value="dns">
        <div class="overflow-x-auto">
        <table class="w-full text-[15px]">
            <thead><tr class="text-left text-sm" style="color:var(--ds-muted)"><th scope="col" class="pb-2 pr-2 font-semibold">Name</th><th scope="col" class="pb-2 pr-2 font-semibold">Typ</th><th scope="col" class="pb-2 font-semibold">Wert</th></tr></thead>
            <tbody>
            <?php foreach ($records as $i => $r): $err = $dnsErrors[$i + 1] ?? null; ?>
            <tr>
                <td class="pr-2 py-1 align-top w-[28%]"><input type="text" name="records[<?= $i ?>][name]" value="<?= htmlspecialchars($r['name'] === '' && $r['data'] !== '' ? '@' : $r['name']) ?>" aria-label="Name, Zeile <?= $i + 1 ?>" placeholder="@" autocapitalize="none" spellcheck="false"<?= $err ? ' aria-invalid="true" aria-describedby="dns-err-' . $i . '"' : '' ?>></td>
                <td class="pr-2 py-1 align-top w-[16%]"><select name="records[<?= $i ?>][type]" aria-label="Typ, Zeile <?= $i + 1 ?>">
                    <?php foreach (SkrimeService::DNS_TYPES as $t): ?><option<?= $t === strtoupper($r['type']) ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
                </select></td>
                <td class="py-1 align-top"><input type="text" name="records[<?= $i ?>][data]" value="<?= htmlspecialchars($r['data']) ?>" aria-label="Wert, Zeile <?= $i + 1 ?>" autocapitalize="none" spellcheck="false" class="font-mono text-sm">
                    <?php if ($err): ?><p id="dns-err-<?= $i ?>" class="ds-field-error"><i class="fas fa-circle-exclamation text-xs" aria-hidden="true"></i><span><?= htmlspecialchars($err) ?></span></p><?php endif; ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php if (isset($dnsErrors[0])): ?><p class="ds-field-error"><span><?= htmlspecialchars($dnsErrors[0]) ?></span></p><?php endif; ?>
        <p class="ds-hint mt-2">Für weitere Einträge speichern Sie; danach steht wieder eine freie Zeile bereit.</p>
        <button type="submit" class="ds-btn ds-btn--navy ds-btn--sm mt-3">DNS speichern</button>
    </form>
    <?php endif; ?>
</section>

<section class="ds-card p-6 sm:p-7" aria-labelledby="ns-title">
    <h2 id="ns-title" class="font-display font-bold text-[21px]">Nameserver</h2>
    <p class="text-sm mt-1 mb-4" style="color:var(--ds-muted)">Nur ändern, wenn ein anderer Dienst die DNS-Einträge verwalten soll, z. B. Ihr Webspace-Anbieter. Mindestens zwei. Zurück zu Skrime: <?= htmlspecialchars(implode(', ', array_slice(SkrimeService::DEFAULT_NAMESERVERS, 0, 2))) ?> …</p>
    <form method="POST" class="grid gap-2 sm:grid-cols-2">
        <input type="hidden" name="action" value="nameservers">
        <?php foreach ($nameservers as $i => $n): ?>
        <input type="text" name="ns[]" value="<?= htmlspecialchars($n) ?>" aria-label="Nameserver <?= $i + 1 ?>" placeholder="ns<?= $i + 1 ?>.example.com" autocapitalize="none" spellcheck="false">
        <?php endforeach; ?>
        <div class="sm:col-span-2"><button type="submit" class="ds-btn ds-btn--light ds-btn--sm mt-2">Nameserver speichern</button></div>
    </form>
</section>

<section class="ds-card p-6 sm:p-7" aria-labelledby="auth-title">
    <h2 id="auth-title" class="font-display font-bold text-[21px]">Umzug zu einem anderen Anbieter</h2>
    <p class="text-sm mt-1 mb-4" style="color:var(--ds-muted)">Mit dem Auth-Code zieht Ihr neuer Anbieter die Domain um. Kündigen Sie danach hier, damit nichts weiter abgebucht wird.</p>
    <?php if ($authCode): ?>
    <p class="font-mono text-lg px-4 py-3 rounded-lg break-all" style="background:var(--ds-surface-alt)"><?= htmlspecialchars($authCode) ?></p>
    <?php else: ?>
    <form method="POST"><input type="hidden" name="action" value="authcode"><button type="submit" class="ds-btn ds-btn--light ds-btn--sm">Auth-Code anzeigen</button></form>
    <?php endif; ?>
</section>

<section class="ds-card p-6 sm:p-7" aria-labelledby="cancel-title">
    <h2 id="cancel-title" class="font-display font-bold text-[21px]">Kündigen</h2>
    <?php if (!empty($row['cancel_at_period_end'])): ?>
    <p class="text-sm mt-1" style="color:var(--ds-muted)">Gekündigt zum <?= $date($row['current_period_end']) ?>. Danach läuft die Domain aus.</p>
    <?php else: ?>
    <p class="text-sm mt-1 mb-4" style="color:var(--ds-muted)">Zum Ende des bezahlten Jahres (<?= $date($row['current_period_end']) ?>). Danach läuft die Domain aus und kann von anderen registriert werden.</p>
    <form method="POST" onsubmit="return confirm('<?= htmlspecialchars($row['domain'], ENT_QUOTES) ?> wirklich zum Ende des Jahres kündigen?')">
        <input type="hidden" name="action" value="cancel"><button type="submit" class="ds-btn ds-btn--light ds-btn--sm">Domain kündigen</button>
    </form>
    <?php endif; ?>
</section>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

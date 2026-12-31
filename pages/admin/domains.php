<?php
/**
 * Domains im Admin: Bestellungen freigeben oder ablehnen, fehlgeschlagene Registrierungen wiederholen, Preise je
 * Endung pflegen. Ablauf in includes/domains.php.
 */
requireAuth();
requireRole('admin');
require_once __DIR__ . '/../../includes/domains.php';

$pageTitle = 'Domains - Dohmeyer Systems';
$adminId = (string) $_SESSION['user_id'];
$tab = ($_GET['tab'] ?? '') === 'preise' ? 'preise' : 'bestellungen';
$flash = null;
$flashError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_protect();
    $id = (int) ($_POST['id'] ?? 0);
    switch ($_POST['action'] ?? '') {
        case 'approve':
            $res = domainApprove($id, $adminId);
            $res['success'] ? $flash = 'Freigegeben, der Kunde ist per Mail informiert.' . ($res['warning'] ? ' Hinweis: ' . $res['warning'] : '') : $flashError = $res['error'];
            break;
        case 'reject':
            $res = domainReject($id, $adminId, (string) ($_POST['reason'] ?? ''));
            $res['success'] ? $flash = 'Abgelehnt, der Kunde ist per Mail informiert.' : $flashError = $res['error'];
            break;
        case 'retry':
            $msg = domainRegister($id);
            securityLog('log', $adminId, 'domain_register_retry', json_encode(['id' => $id]));
            $row = getDB()->fetch("SELECT status, last_error FROM domain_subscriptions WHERE id = ?", [$id]);
            ($row['status'] ?? '') === 'active' ? $flash = $msg : $flashError = $msg;
            break;
        case 'autorenew':
            $done = getDB()->execute("UPDATE domain_subscriptions SET skrime_auto_renew = 1 WHERE id = ? AND status IN ('active','past_due')", [$id]);
            securityLog('log', $adminId, 'domain_autorenew_confirmed', json_encode(['id' => $id]));
            $done ? $flash = 'Vermerkt: Auto-Renew ist bei Skrime eingeschaltet.' : $flashError = 'Diese Domain ist nicht aktiv.';
            break;
        case 'tld':
            $tab = 'preise';
            $res = domainTldSave($_POST);
            $res['success'] ? $flash = 'Endung .' . ltrim(strtolower(trim((string) $_POST['tld'])), '.') . ' gespeichert.' : $flashError = $res['error'];
            break;
    }
}

$h = fn($v) => htmlspecialchars((string) $v);
$date = fn($d) => $d ? date('d.m.Y', strtotime((string) $d)) : '–';
domainsEnsureTables();
$db = getDB();
$openCount = (int) ($db->fetch("SELECT COUNT(*) AS n FROM domain_subscriptions WHERE status IN ('pending_approval','failed')
                                  OR (status IN ('active','past_due') AND skrime_auto_renew = 0 AND cancel_at_period_end = 0)")['n'] ?? 0);
$statusClass = ['pending_approval' => 'bg-amber-100 text-amber-800', 'approved' => 'bg-blue-100 text-blue-800', 'failed' => 'bg-red-100 text-red-800',
                'registering' => 'bg-blue-100 text-blue-800', 'active' => 'bg-green-100 text-green-800', 'past_due' => 'bg-amber-100 text-amber-800'];

ob_start();
?>
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="mb-6 flex flex-wrap justify-between items-end gap-4">
        <div>
            <h1 class="text-3xl font-bold text-gray-900">Domains</h1>
            <p class="text-gray-600">Registriert über Skrime im Jahresabo. Jede Bestellung gebe ich frei, bevor der Kunde bezahlt.</p>
        </div>
        <div class="flex gap-2 text-sm">
            <a href="/admin/domains" class="px-3 py-2 rounded-lg <?= $tab === 'bestellungen' ? 'bg-gray-900 text-white' : 'bg-white border' ?>">Bestellungen<?= $openCount ? " ($openCount)" : '' ?></a>
            <a href="/admin/domains?tab=preise" class="px-3 py-2 rounded-lg <?= $tab === 'preise' ? 'bg-gray-900 text-white' : 'bg-white border' ?>">Preise</a>
        </div>
    </div>

    <?php if (!domainSkrime()->isConfigured()): ?><div class="mb-4 bg-amber-50 border border-amber-300 text-amber-900 px-4 py-3 rounded">SKRIME_API_KEY fehlt in der .env: Suche und Preise gehen, Registrieren und Verwalten nicht.</div><?php endif; ?>
    <?php if ($flash): ?><div class="mb-4 bg-green-100 border border-green-400 text-green-800 px-4 py-3 rounded" role="status"><?= $h($flash) ?></div><?php endif; ?>
    <?php if ($flashError): ?><div class="mb-4 bg-red-100 border border-red-400 text-red-800 px-4 py-3 rounded" role="alert"><?= $h($flashError) ?></div><?php endif; ?>

<?php if ($tab === 'bestellungen'):
    $filter = ($_GET['status'] ?? 'open') === 'all' ? 'all' : 'open';
    $rows = $db->fetchAll("SELECT d.*, u.email, u.first_name, u.last_name FROM domain_subscriptions d LEFT JOIN users u ON u.id = d.user_id
                           " . ($filter === 'open' ? "WHERE d.status IN ('pending_approval','approved','failed','registering')
                                  OR (d.status IN ('active','past_due') AND d.skrime_auto_renew = 0 AND d.cancel_at_period_end = 0)" : '') . "
                           ORDER BY FIELD(d.status, 'failed','pending_approval','registering','approved') DESC, d.created_at DESC LIMIT 300");
?>
    <div class="flex gap-2 text-sm mb-4">
        <a href="/admin/domains" class="underline <?= $filter === 'open' ? 'font-semibold' : '' ?>">Offen</a> ·
        <a href="/admin/domains?status=all" class="underline <?= $filter === 'all' ? 'font-semibold' : '' ?>">Alle</a>
    </div>
    <?php if (!$rows): ?><div class="bg-white shadow rounded-lg p-10 text-center text-gray-500">Keine <?= $filter === 'open' ? 'offenen ' : '' ?>Bestellungen.</div><?php endif; ?>
    <div class="flex flex-col gap-4">
    <?php foreach ($rows as $r): $owner = json_decode((string) $r['owner_json'], true) ?: []; ?>
        <article class="bg-white shadow rounded-lg p-5">
            <div class="flex flex-wrap justify-between gap-3 mb-3">
                <div>
                    <h2 class="font-semibold text-gray-900 break-all"><?= $h($r['domain']) ?> <span class="text-sm font-normal text-gray-500">· <?= $r['action'] === 'transfer' ? 'Umzug' : 'Registrierung' ?> · <?= formatPrice((float) $r['yearly_price']) ?>/Jahr</span></h2>
                    <p class="text-sm text-gray-600">Bestellung <?= (int) $r['id'] ?> · <?= date('d.m.Y, H:i', strtotime($r['created_at'])) ?> Uhr · <?= $h(trim($r['first_name'] . ' ' . $r['last_name'])) ?>, <a class="text-blue-700 underline" href="mailto:<?= $h($r['email']) ?>"><?= $h($r['email']) ?></a></p>
                </div>
                <span class="self-start text-xs font-semibold px-2.5 py-1 rounded-full <?= $statusClass[$r['status']] ?? 'bg-gray-100 text-gray-700' ?>"><?= $h(domainStatusLabel($r['status'])) ?><?= !empty($r['cancel_at_period_end']) ? ', gekündigt' : '' ?></span>
            </div>
            <dl class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 text-sm">
                <div><dt class="text-xs text-gray-500">Inhaber</dt><dd><?= $h($owner['company'] ?? '') ?: '' ?><?= !empty($owner['company']) ? '<br>' : '' ?><?= $h(($owner['firstname'] ?? '') . ' ' . ($owner['lastname'] ?? '')) ?></dd></div>
                <div><dt class="text-xs text-gray-500">Anschrift</dt><dd><?= $h(($owner['street'] ?? '') . ' ' . ($owner['number'] ?? '')) ?><br><?= $h(($owner['postcode'] ?? '') . ' ' . ($owner['city'] ?? '') . ', ' . ($owner['country'] ?? '')) ?></dd></div>
                <div><dt class="text-xs text-gray-500">Telefon</dt><dd><?= $h($owner['phone'] ?? '') ?></dd></div>
                <div><dt class="text-xs text-gray-500">Bezahlt bis / läuft ab</dt><dd><?= $date($r['current_period_end']) ?> / <?= $date($r['expires_at']) ?><?= $r['skrime_order_id'] ? '<br><span class="text-xs text-gray-500">Skrime ' . $h($r['skrime_order_id']) . '</span>' : '' ?></dd></div>
            </dl>
            <?php if ($r['last_error']): ?><p class="mt-3 text-sm text-red-700"><span class="text-xs text-gray-500 block">Fehler von Skrime</span><?= $h($r['last_error']) ?></p><?php endif; ?>
            <?php if ($r['reject_reason']): ?><p class="mt-3 text-sm text-gray-700"><span class="text-xs text-gray-500 block">Ablehnungsgrund</span><?= $h($r['reject_reason']) ?></p><?php endif; ?>

            <?php if ($r['status'] === 'pending_approval' || ($r['status'] === 'approved' && !$r['stripe_subscription_id'])): ?>
            <div class="mt-4 pt-4 border-t flex flex-wrap gap-3 items-end">
                <?php if ($r['status'] === 'pending_approval'): ?>
                <form method="POST"><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <button type="submit" class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700">Freigeben</button></form>
                <?php endif; ?>
                <form method="POST" class="flex flex-wrap gap-2 items-end"><input type="hidden" name="action" value="reject"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <label class="text-sm">Grund an den Kunden (optional)<br><input type="text" name="reason" maxlength="500" class="border rounded px-3 py-2 w-72"></label>
                    <button type="submit" class="bg-white border border-red-300 text-red-700 px-4 py-2 rounded-lg hover:bg-red-50">Ablehnen</button></form>
            </div>
            <?php elseif ($r['status'] === 'failed'): ?>
            <div class="mt-4 pt-4 border-t flex flex-wrap gap-3 items-center">
                <form method="POST"><input type="hidden" name="action" value="retry"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700">Registrierung wiederholen</button></form>
                <p class="text-xs text-gray-500">Bezahlt. Klappt es nicht, mit dem Kunden klären; zum Erstatten im Stripe-Dashboard das Abo kündigen und die Zahlung erstatten, in Haben eine Gutschrift.</p>
            </div>
            <?php elseif (in_array($r['status'], ['active', 'past_due'], true) && !$r['skrime_auto_renew'] && !$r['cancel_at_period_end']): ?>
            <div class="mt-4 pt-4 border-t flex flex-wrap gap-3 items-center">
                <p class="text-sm text-amber-800"><strong>Auto-Renew offen:</strong> Skrime legt Domains ohne automatische Verlängerung an. Im Skrime-Kundenbereich einschalten, sonst läuft die Domain aus, obwohl Stripe weiter abbucht.</p>
                <form method="POST"><input type="hidden" name="action" value="autorenew"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <button type="submit" class="bg-white border px-4 py-2 rounded-lg hover:bg-gray-50">Ist eingeschaltet</button></form>
            </div>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    </div>

<?php else:
    $tlds = domainAllTlds();
    $skrimePrices = domainSkrimePrices();
?>
    <p class="text-sm text-gray-600 mb-4">Verkaufspreis im Jahr (<?= HABEN_PRICE_MODE === 'brutto' ? 'brutto' : 'netto' ?> wie alle Preise der Website). Zum Vergleich der Einkauf bei Skrime: Neu-Registrierung und Verlängerung; manche Endungen sind nur im ersten Jahr günstig, maßgeblich ist die Verlängerung.</p>
    <div class="bg-white shadow rounded-lg overflow-x-auto mb-6">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-left"><tr><th class="px-4 py-3">Endung</th><th class="px-4 py-3">Verkauf / Jahr</th><th class="px-4 py-3">Skrime neu / Verl.</th><th class="px-4 py-3">Beschreibung</th><th class="px-4 py-3">Beliebt</th><th class="px-4 py-3">Aktiv</th><th class="px-4 py-3"></th></tr></thead>
            <tbody>
            <?php foreach ($tlds as $t): $sp = $skrimePrices[$t['tld']] ?? null; $low = $sp && (float) $t['price_yearly'] < max($sp['renew'], $sp['create']);
                $fid = 'tld-' . preg_replace('/[^a-z0-9]/', '-', $t['tld']); $f = ' form="' . $fid . '"'; ?>
            <tr class="border-t">
                <td class="px-4 py-2 font-semibold">.<?= $h($t['tld']) ?></td>
                <td class="px-4 py-2"><input type="text" name="price_yearly"<?= $f ?> value="<?= $h(number_format((float) $t['price_yearly'], 2, ',', '')) ?>" class="border rounded px-2 py-1 w-24 <?= $low ? 'border-red-500' : '' ?>" aria-label="Preis .<?= $h($t['tld']) ?>"><?= $low ? '<span class="block text-xs text-red-700">unter Einkauf</span>' : '' ?></td>
                <td class="px-4 py-2 text-gray-600"><?= $sp ? formatPrice($sp['create']) . ' / ' . formatPrice($sp['renew']) . ($sp['offer'] ? ' <span class="text-xs text-amber-700">Angebot</span>' : '') : ($skrimePrices ? '<span class="text-red-700">bei Skrime nicht gelistet</span>' : '–') ?></td>
                <td class="px-4 py-2"><input type="text" name="description"<?= $f ?> value="<?= $h($t['description']) ?>" maxlength="255" class="border rounded px-2 py-1 w-48" aria-label="Beschreibung .<?= $h($t['tld']) ?>"></td>
                <td class="px-4 py-2"><input type="checkbox" name="popular"<?= $f ?> value="1" <?= $t['popular'] ? 'checked' : '' ?> aria-label="Beliebt .<?= $h($t['tld']) ?>"></td>
                <td class="px-4 py-2"><input type="checkbox" name="active"<?= $f ?> value="1" <?= $t['active'] ? 'checked' : '' ?> aria-label="Aktiv .<?= $h($t['tld']) ?>"></td>
                <td class="px-4 py-2"><button type="submit"<?= $f ?> class="text-blue-700 underline">Speichern</button></td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$tlds): ?><tr><td colspan="7" class="px-4 py-6 text-center text-gray-500">Noch keine Endung. Ohne aktive Endung lässt sich nichts bestellen.</td></tr><?php endif; ?>
            </tbody>
        </table>
        <?php foreach ($tlds as $t): ?>
        <form method="POST" id="tld-<?= $h(preg_replace('/[^a-z0-9]/', '-', $t['tld'])) ?>"><input type="hidden" name="action" value="tld"><input type="hidden" name="tld" value="<?= $h($t['tld']) ?>"></form>
        <?php endforeach; ?>
    </div>

    <form method="POST" class="bg-white shadow rounded-lg p-5 flex flex-wrap gap-3 items-end">
        <input type="hidden" name="action" value="tld"><input type="hidden" name="active" value="1">
        <h2 class="w-full font-semibold">Endung hinzufügen</h2>
        <label class="text-sm">Endung<br><input type="text" name="tld" placeholder="de" required class="border rounded px-3 py-2 w-28" list="skrime-tlds"></label>
        <label class="text-sm">Verkauf / Jahr<br><input type="text" name="price_yearly" placeholder="9,90" required class="border rounded px-3 py-2 w-28"></label>
        <label class="text-sm">Beschreibung (optional)<br><input type="text" name="description" maxlength="255" class="border rounded px-3 py-2 w-56" placeholder="Deutschland"></label>
        <label class="text-sm inline-flex items-center gap-2 pb-2"><input type="checkbox" name="popular" value="1"> Beliebt</label>
        <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700">Hinzufügen</button>
        <datalist id="skrime-tlds"><?php foreach (array_slice(array_keys($skrimePrices), 0, 1500) as $k): ?><option value="<?= $h($k) ?>"><?php endforeach; ?></datalist>
        <?php if (!$skrimePrices): ?><p class="w-full text-xs text-amber-700">Die Preisliste von Skrime ließ sich gerade nicht laden.</p><?php endif; ?>
    </form>
<?php endif; ?>
</div>
<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';

<?php
/**
 * Wartungsverträge über DocuSeal (includes/contract-documents.php): Stand aller Verträge, Wartungsabos ohne Vertrag
 * und „Vertrag senden“ für Bestandskunden, Softwarepflege und Abweichungen von Teil B.
 */
requireAuth();
requireRole('admin');
require_once __DIR__ . '/../../includes/contract-documents.php';
require_once __DIR__ . '/../../includes/contracts.php';

$pageTitle = 'Verträge - Dohmeyer Systems';
$db = getDB();
contractDocsEnsureTable();
contractDocsEnsureBookingColumns();
$h = fn($v) => htmlspecialchars((string) $v);
$date = fn($d) => $d ? date('d.m.Y', strtotime((string) $d)) : '–';
$flash = null;
$flashError = null;
$formErrors = [];
$form = null;          // Angaben für das Formular „Vertrag senden“
$formEmail = '';
$formSub = null;

/** Wartungsabos (Basis/Plus), die laufen und keinen Vertrag haben */
$maintenanceIds = array_map('intval', array_column($db->fetchAll("SELECT id FROM services WHERE slug IN ('" . implode("','", array_keys(CONTRACT_DOC_PACKAGES)) . "')"), 'id'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $doc = $id ? $db->fetch("SELECT * FROM contract_documents WHERE id = ?", [$id]) : null;
    if ($action === 'sync' && $doc) {
        $doc = contractDocSync($id);
        $flash = 'Stand abgerufen: ' . contractDocStateLabel($doc['status'] ?? '', true)[0] . '.';
    } elseif ($action === 'remind' && $doc && in_array($doc['status'], ['sent', 'opened'], true) && $doc['customer_submitter_id']) {
        $r = (new DocusealService())->resendInvitation((int) $doc['customer_submitter_id']);
        if ($r['success']) {
            $db->execute("UPDATE contract_documents SET reminders_sent = reminders_sent + 1 WHERE id = ?", [$id]);
            $flash = 'Einladung erneut an ' . $doc['customer_email'] . ' geschickt.';
        } else {
            $flashError = 'DocuSeal: ' . $r['error'];
        }
    } elseif ($action === 'send') {
        [$formErrors, $form] = contractDocValidateInput($_POST);
        $formEmail = trim((string) ($_POST['customer_email'] ?? ''));
        $formSub = (int) ($_POST['subscription_id'] ?? 0) ?: null;
        $customer = $formEmail !== '' ? $db->fetch("SELECT id FROM users WHERE LOWER(email) = LOWER(?)", [$formEmail]) : null;
        if (!$customer) {
            $formErrors['customer_email'] = 'Kein Kundenkonto mit dieser E-Mail-Adresse.';
        }
        if (!$formErrors) {
            if ($formSub) {
                $db->execute("DELETE FROM contract_documents WHERE subscription_id = ? AND status = 'failed'", [$formSub]);
            }
            $r = contractDocCreate((string) $customer['id'], $form, $formSub, (string) $_SESSION['user_id'], !empty($_POST['manual']));
            if ($r['success']) {
                $flash = $r['auto'] ? 'Vertrag angelegt und von Ihnen unterschrieben; die Einladung ist beim Kunden.'
                                    : 'Vertrag angelegt. DocuSeal schickt ihn zuerst an Sie; nach Ihrer Unterschrift geht er an den Kunden.';
                $form = null;
            } else {
                $flashError = $r['error'];
            }
        }
    }
}

// Formular öffnen: ?neu=1 leer, ?abo=<Abo-ID> vorbelegt aus dem Abo
if ($form === null && (isset($_GET['neu']) || isset($_GET['abo']))) {
    $form = contractDocBlankInput();
    $sub = isset($_GET['abo']) ? $db->fetch("SELECT s.*, u.email FROM service_subscriptions s JOIN users u ON u.id = s.user_id WHERE s.id = ?", [(int) $_GET['abo']]) : null;
    if ($sub) {
        $slug = contractServiceSlug((int) $sub['service_id']);
        $form = contractDocInputForSubscription($sub, (string) $slug);
        $formEmail = $sub['email'];
        $formSub = (int) $sub['id'];
    }
}

$docs = $db->fetchAll("SELECT d.*, u.first_name, u.last_name, b.company FROM contract_documents d
                       LEFT JOIN users u ON u.id = d.user_id
                       LEFT JOIN user_billing_addresses b ON b.user_id = d.user_id
                       ORDER BY FIELD(d.status, 'failed', 'provider', 'sent', 'opened', 'declined', 'signed'), d.created_at DESC LIMIT 300");
$withoutContract = $maintenanceIds ? $db->fetchAll("SELECT s.id, s.service_name, s.customer_type, s.website_url, s.created_at, u.email, u.first_name, u.last_name, b.company
        FROM service_subscriptions s JOIN users u ON u.id = s.user_id LEFT JOIN user_billing_addresses b ON b.user_id = s.user_id
        WHERE s.service_id IN (" . implode(',', $maintenanceIds) . ") AND s.status IN ('active', 'past_due')
          AND NOT EXISTS (SELECT 1 FROM contract_documents d WHERE d.subscription_id = s.id AND d.status <> 'failed')
          AND (s.customer_type IS NULL OR s.customer_type = 'business')
        ORDER BY s.created_at DESC") : [];

$configOk = contractDocsConfigured();
$hasSignature = contractDocProviderSignature() !== null;
$rateMissing = contractDocDefaultRate() === '';
$statusClass = ['ds-status--ok' => 'bg-green-100 text-green-800', 'ds-status--warn' => 'bg-amber-100 text-amber-800',
                'ds-status--open' => 'bg-blue-100 text-blue-800', 'ds-status--danger' => 'bg-red-100 text-red-800'];
$input = 'border rounded px-3 py-2 w-full';

ob_start();
?>
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="mb-6 flex flex-wrap justify-between items-end gap-4">
        <div>
            <h1 class="text-3xl font-bold text-gray-900">Verträge</h1>
            <p class="text-gray-600">Wartungsverträge mit AVV, elektronisch unterschrieben über DocuSeal. Mit der Arbeit erst beginnen, wenn „Unterschrieben“ steht.</p>
        </div>
        <a href="/admin/vertraege?neu=1#vertrag-senden" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700">Vertrag senden</a>
    </div>

    <?php if ($flash): ?><div class="mb-4 bg-green-100 border border-green-400 text-green-800 px-4 py-3 rounded" role="status"><?= $h($flash) ?></div><?php endif; ?>
    <?php if ($flashError): ?><div class="mb-4 bg-red-100 border border-red-400 text-red-800 px-4 py-3 rounded" role="alert"><?= $h($flashError) ?></div><?php endif; ?>
    <?php if (!$configOk): ?>
        <div class="mb-4 bg-amber-100 border border-amber-300 text-amber-900 px-4 py-3 rounded">DocuSeal ist nicht eingerichtet: DOCUSEAL_URL, DOCUSEAL_API_TOKEN und DOCUSEAL_TEMPLATE_ID in der Konfiguration setzen (tools/docuseal/README.md).</div>
    <?php endif; ?>
    <?php if ($rateMissing): ?>
        <div class="mb-4 bg-amber-100 border border-amber-300 text-amber-900 px-4 py-3 rounded">QUOTE_HOURLY_RATE fehlt: Ohne Stundensatz legt die Website nach einer Buchung keinen Vertrag an.</div>
    <?php endif; ?>
    <?php if ($configOk && !$hasSignature): ?>
        <div class="mb-4 bg-blue-50 border border-blue-200 text-blue-900 px-4 py-3 rounded text-sm">Keine Unterschrift hinterlegt (DOCUSEAL_PROVIDER_SIGNATURE): DocuSeal schickt Ihnen jeden Vertrag zuerst zum Unterschreiben.</div>
    <?php endif; ?>

    <?php if ($withoutContract): ?>
        <section class="mb-8" aria-labelledby="ohne-title">
            <h2 id="ohne-title" class="text-lg font-semibold text-gray-900 mb-2">Wartungsabos ohne Vertrag (<?= count($withoutContract) ?>)</h2>
            <div class="bg-white shadow rounded-lg divide-y">
                <?php foreach ($withoutContract as $s): ?>
                    <div class="px-5 py-3 flex flex-wrap items-center gap-3 text-sm">
                        <span class="flex-1 min-w-[14rem]">
                            <strong><?= $h($s['company'] ?: trim($s['first_name'] . ' ' . $s['last_name'])) ?></strong> · <?= $h($s['service_name']) ?> · Abo <?= (int) $s['id'] ?>
                            <span class="block text-gray-500"><?= $h($s['email']) ?><?= $s['website_url'] ? ' · ' . $h($s['website_url']) : '' ?> · seit <?= $date($s['created_at']) ?>
                                <?= $s['customer_type'] === null ? ' · vor der Abfrage Privat/Unternehmen gebucht' : '' ?></span>
                        </span>
                        <a href="/admin/vertraege?abo=<?= (int) $s['id'] ?>#vertrag-senden" class="px-3 py-1.5 rounded-lg border hover:bg-gray-50">Vertrag vorbereiten</a>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <section aria-labelledby="liste-title">
        <h2 id="liste-title" class="text-lg font-semibold text-gray-900 mb-2">Alle Verträge</h2>
        <?php if (!$docs): ?>
            <div class="bg-white shadow rounded-lg p-10 text-center text-gray-500">Noch keine Verträge.</div>
        <?php else: ?>
            <div class="bg-white shadow rounded-lg overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-left text-xs text-gray-500 uppercase">
                        <tr><th class="px-4 py-3">Vertrag</th><th class="px-4 py-3">Kunde</th><th class="px-4 py-3">Stand</th><th class="px-4 py-3">Erstellt</th><th class="px-4 py-3">Unterschrieben</th><th class="px-4 py-3"><span class="sr-only">Aktionen</span></th></tr>
                    </thead>
                    <tbody class="divide-y">
                    <?php foreach ($docs as $d): [$label, $cls] = contractDocStateLabel($d['status'], true); ?>
                        <tr class="align-top">
                            <td class="px-4 py-3"><strong><?= $h($d['title']) ?></strong>
                                <span class="block text-xs text-gray-500">Nr. <?= (int) $d['id'] ?><?= $d['subscription_id'] ? ' · Abo ' . (int) $d['subscription_id'] : '' ?><?= $d['auto_signed'] ? ' · automatisch unterschrieben' : '' ?></span>
                                <?php if ($d['error']): ?><span class="block text-xs text-red-700 mt-1"><?= $h($d['error']) ?></span><?php endif; ?></td>
                            <td class="px-4 py-3"><?= $h($d['company'] ?: trim($d['first_name'] . ' ' . $d['last_name'])) ?><span class="block text-xs text-gray-500"><?= $h($d['customer_email']) ?></span></td>
                            <td class="px-4 py-3"><span class="text-xs font-semibold px-2.5 py-1 rounded-full whitespace-nowrap <?= $statusClass[$cls] ?? 'bg-gray-100' ?>"><?= $h($label) ?></span>
                                <?php if ($d['reminders_sent']): ?><span class="block text-xs text-gray-500 mt-1"><?= (int) $d['reminders_sent'] ?>× erinnert</span><?php endif; ?></td>
                            <td class="px-4 py-3 whitespace-nowrap"><?= $date($d['created_at']) ?></td>
                            <td class="px-4 py-3 whitespace-nowrap"><?= $date($d['completed_at']) ?></td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-2 justify-end">
                                    <?php if ($d['status'] === 'signed'): ?>
                                        <a class="px-3 py-1.5 rounded-lg border hover:bg-gray-50" href="/dashboard/vertraege/datei?id=<?= (int) $d['id'] ?>">PDF</a>
                                        <?php if ($d['audit_path']): ?><a class="px-3 py-1.5 rounded-lg border hover:bg-gray-50" href="/dashboard/vertraege/datei?id=<?= (int) $d['id'] ?>&amp;art=protokoll">Prüfprotokoll</a><?php endif; ?>
                                    <?php elseif ($d['status'] === 'failed' && $d['subscription_id']): ?>
                                        <a class="px-3 py-1.5 rounded-lg border hover:bg-gray-50" href="/admin/vertraege?abo=<?= (int) $d['subscription_id'] ?>#vertrag-senden">Erneut senden</a>
                                    <?php elseif ($d['docuseal_submission_id']): ?>
                                        <?php if ($d['status'] === 'provider' && defined('DOCUSEAL_URL') && DOCUSEAL_URL !== ''): ?>
                                            <a class="px-3 py-1.5 rounded-lg border hover:bg-gray-50" href="<?= $h(DOCUSEAL_URL . '/submissions/' . (int) $d['docuseal_submission_id']) ?>" target="_blank" rel="noopener">In DocuSeal öffnen</a>
                                        <?php endif; ?>
                                        <form method="POST"><input type="hidden" name="action" value="sync"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                                            <button class="px-3 py-1.5 rounded-lg border hover:bg-gray-50">Stand abrufen</button></form>
                                        <?php if (in_array($d['status'], ['sent', 'opened'], true)): ?>
                                            <form method="POST"><input type="hidden" name="action" value="remind"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                                                <button class="px-3 py-1.5 rounded-lg border hover:bg-gray-50">Erinnern</button></form>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($form !== null):
        $err = fn($k) => isset($formErrors[$k]) ? '<p class="text-sm text-red-700 mt-1">' . $h($formErrors[$k]) . '</p>' : ''; ?>
        <section id="vertrag-senden" class="mt-10 bg-white shadow rounded-lg p-6" aria-labelledby="senden-title">
            <h2 id="senden-title" class="text-xl font-semibold text-gray-900 mb-1">Vertrag senden</h2>
            <p class="text-sm text-gray-600 mb-5">Ihre Felder im Leistungsschein. Firma, Anschrift, AVV-Angaben und Unterschrift füllt der Kunde in DocuSeal aus; Firma und Anschrift sind aus seinem Konto vorbelegt.
                <?= $hasSignature ? 'Standardpakete (Basis/Plus ohne Abweichungen) unterschreibt die Website für Sie, alles andere schickt DocuSeal zuerst an Sie.' : 'DocuSeal schickt den Vertrag zuerst an Sie zum Unterschreiben.' ?></p>
            <form method="POST" class="grid gap-5" action="/admin/vertraege#vertrag-senden">
                <input type="hidden" name="action" value="send">
                <input type="hidden" name="subscription_id" value="<?= (int) $formSub ?>">
                <div class="grid sm:grid-cols-2 gap-4">
                    <label class="text-sm">E-Mail des Kundenkontos
                        <input type="email" name="customer_email" required class="<?= $input ?>" value="<?= $h($formEmail) ?>"><?= $err('customer_email') ?></label>
                    <label class="text-sm">Vertragsbeginn
                        <input type="date" name="start" required class="<?= $input ?>" value="<?= $h($form['start']) ?>"><?= $err('start') ?></label>
                </div>
                <fieldset class="grid gap-3">
                    <legend class="text-sm font-semibold mb-1">Gebuchte Leistungen</legend>
                    <div class="flex flex-wrap gap-5 text-sm">
                        <?php foreach (['' => 'Keine Website-Wartung', 'Basis' => 'Website-Wartung Basis', 'Plus' => 'Website-Wartung Plus'] as $v => $l): ?>
                            <label class="inline-flex items-center gap-2"><input type="radio" name="package" value="<?= $v ?>" <?= $form['package'] === $v ? 'checked' : '' ?>> <?= $l ?></label>
                        <?php endforeach; ?>
                        <label class="inline-flex items-center gap-2"><input type="checkbox" name="pflege" value="1" <?= $form['pflege'] ? 'checked' : '' ?>> Pflege Individualsoftware (Teil B 2)</label>
                    </div>
                    <label class="text-sm">Weitere Wartung (Leistung, Umfang, Reaktionszeit)
                        <input type="text" name="weitere" maxlength="300" class="<?= $input ?>" value="<?= $h($form['weitere']) ?>"></label>
                    <?= $err('package') ?>
                </fieldset>
                <fieldset>
                    <legend class="text-sm font-semibold mb-2">Betreute Systeme</legend>
                    <div class="grid gap-2">
                        <?php foreach ($form['systems'] as $i => $s): ?>
                            <div class="grid sm:grid-cols-4 gap-2">
                                <?php foreach (['name' => 'System / Name', 'address' => 'Domain oder Adresse', 'software' => 'Software und Version', 'hoster' => 'Hoster / Server'] as $k => $l): ?>
                                    <input type="text" name="systems[<?= $i ?>][<?= $k ?>]" maxlength="120" placeholder="<?= $l ?>" aria-label="<?= $l ?> <?= $i + 1 ?>" class="<?= $input ?>" value="<?= $h($s[$k]) ?>">
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?= $err('systems') ?>
                </fieldset>
                <div class="grid sm:grid-cols-4 gap-4">
                    <label class="text-sm">Monatspauschale netto (€)<input type="text" name="monthly" inputmode="decimal" class="<?= $input ?>" value="<?= $h($form['monthly']) ?>"><?= $err('monthly') ?></label>
                    <label class="text-sm">Stunden je Monat<input type="text" name="hours" inputmode="decimal" class="<?= $input ?>" value="<?= $h($form['hours']) ?>"><?= $err('hours') ?></label>
                    <label class="text-sm">Stundensatz netto (€)<input type="text" name="rate" inputmode="decimal" class="<?= $input ?>" value="<?= $h($form['rate']) ?>"><?= $err('rate') ?></label>
                    <label class="text-sm">Zahlungsweise
                        <select name="payment" class="<?= $input ?>">
                            <?php foreach (CONTRACT_DOC_PAYMENTS as $p): ?><option value="<?= $p ?>" <?= $form['payment'] === $p ? 'selected' : '' ?>><?= $p === 'Rechnung' ? 'Rechnung, 14 Tage' : $p ?></option><?php endforeach; ?>
                        </select><?= $err('payment') ?></label>
                </div>
                <details <?= $form['dev_service'] . $form['dev_reaction'] . $form['dev_backup'] . $form['dev_updates'] . $form['other'] !== '' ? 'open' : '' ?>>
                    <summary class="text-sm font-semibold cursor-pointer">Abweichungen von Teil B (nur wenn nötig)</summary>
                    <div class="grid sm:grid-cols-2 gap-4 mt-3">
                        <?php foreach (['dev_service' => 'Servicezeiten', 'dev_reaction' => 'Reaktionszeiten', 'dev_backup' => 'Datensicherung (wer, wie oft, Aufbewahrung)', 'dev_updates' => 'Update-Rhythmus', 'other' => 'Weitere Vereinbarungen'] as $k => $l): ?>
                            <label class="text-sm"><?= $l ?><input type="text" name="<?= $k ?>" maxlength="300" class="<?= $input ?>" value="<?= $h($form[$k]) ?>"></label>
                        <?php endforeach; ?>
                    </div>
                </details>
                <?php if ($hasSignature): ?>
                    <label class="text-sm inline-flex items-center gap-2"><input type="checkbox" name="manual" value="1" <?= !empty($_POST['manual']) ? 'checked' : '' ?>> Selbst in DocuSeal unterschreiben, auch bei einem Standardpaket</label>
                <?php endif; ?>
                <div class="flex gap-3">
                    <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700" <?= $configOk ? '' : 'disabled' ?>>Vertrag anlegen und senden</button>
                    <a href="/admin/vertraege" class="px-4 py-2 rounded-lg border">Abbrechen</a>
                </div>
            </form>
        </section>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';

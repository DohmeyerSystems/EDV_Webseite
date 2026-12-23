<?php
/**
 * Kündigungen über den Kündigungsbutton (/kuendigen). Offene ordne ich hier zu, führe sie aus (Stripe/Kundenbereich)
 * und bestätige dem Kunden das Vertragsende; automatisch ausgeführte stehen zur Kontrolle mit dabei.
 */
requireAuth();
requireRole('admin');
require_once __DIR__ . '/../../includes/contracts.php';

$pageTitle = 'Kündigungen - Dohmeyer Systems';
$db = getDB();
contractCancellationsEnsureTable();

$flash = null;
$flashError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm') {
    $id   = (int) ($_POST['id'] ?? 0);
    $row  = $db->fetch("SELECT * FROM contract_cancellations WHERE id = ?", [$id]);
    $end  = (string) ($_POST['effective_date'] ?? '');
    $note = trim((string) ($_POST['admin_note'] ?? ''));
    $dt   = DateTime::createFromFormat('!Y-m-d', $end);
    if (!$row) {
        $flashError = 'Kündigung nicht gefunden.';
    } elseif (!$dt || $dt->format('Y-m-d') !== $end) {
        $flashError = 'Bitte das Datum angeben, an dem der Vertrag endet.';
    } else {
        $db->execute("UPDATE contract_cancellations SET status = 'done', effective_date = ?, admin_note = ?, processed_at = NOW() WHERE id = ?",
            [$end, $note !== '' ? $note : null, $id]);
        $row = $db->fetch("SELECT * FROM contract_cancellations WHERE id = ?", [$id]);
        if (!empty($_POST['send_mail'])) {
            if (contractCancellationConfirmMail($row)) {
                $db->execute("UPDATE contract_cancellations SET confirmed_at = NOW() WHERE id = ?", [$id]);
                $flash = 'Erledigt, Bestätigung an ' . $row['email'] . ' verschickt.';
            } else {
                $flashError = 'Erledigt, aber die Bestätigung ließ sich nicht verschicken. Bitte von Hand nachholen.';
            }
        } else {
            $flash = 'Als erledigt markiert, ohne Mail.';
        }
    }
}

$filter = ($_GET['status'] ?? 'open') === 'all' ? 'all' : 'open';
$rows = $db->fetchAll("SELECT c.*, u.id AS account_id FROM contract_cancellations c
                       LEFT JOIN users u ON u.id = c.user_id OR (c.user_id IS NULL AND LOWER(u.email) = LOWER(c.email))
                       " . ($filter === 'open' ? "WHERE c.status = 'open'" : '') . "
                       ORDER BY c.status = 'open' DESC, c.received_at DESC LIMIT 300");
$openCount = (int) ($db->fetch("SELECT COUNT(*) AS n FROM contract_cancellations WHERE status = 'open'")['n'] ?? 0);
$h = fn($v) => htmlspecialchars((string) $v);
$statusText = ['open' => ['Offen', 'bg-amber-100 text-amber-800'], 'auto' => ['Automatisch ausgeführt', 'bg-green-100 text-green-800'],
               'done' => ['Erledigt', 'bg-gray-100 text-gray-700']];

ob_start();
?>
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <div class="mb-6 flex flex-wrap justify-between items-end gap-4">
        <div>
            <h1 class="text-3xl font-bold text-gray-900">Kündigungen</h1>
            <p class="text-gray-600">Über den Kündigungsbutton eingegangen (§ 312k BGB). Offene bitte zügig ausführen und das Vertragsende bestätigen.</p>
        </div>
        <div class="flex gap-2 text-sm">
            <a href="/admin/kuendigungen" class="px-3 py-2 rounded-lg <?= $filter === 'open' ? 'bg-gray-900 text-white' : 'bg-white border' ?>">Offen (<?= $openCount ?>)</a>
            <a href="/admin/kuendigungen?status=all" class="px-3 py-2 rounded-lg <?= $filter === 'all' ? 'bg-gray-900 text-white' : 'bg-white border' ?>">Alle</a>
        </div>
    </div>

    <?php if ($flash): ?><div class="mb-4 bg-green-100 border border-green-400 text-green-800 px-4 py-3 rounded" role="status"><?= $h($flash) ?></div><?php endif; ?>
    <?php if ($flashError): ?><div class="mb-4 bg-red-100 border border-red-400 text-red-800 px-4 py-3 rounded" role="alert"><?= $h($flashError) ?></div><?php endif; ?>

    <?php if (!$rows): ?>
        <div class="bg-white shadow rounded-lg p-10 text-center text-gray-500"><?= $filter === 'open' ? 'Keine offenen Kündigungen.' : 'Noch keine Kündigungen.' ?></div>
    <?php endif; ?>

    <div class="flex flex-col gap-4">
        <?php foreach ($rows as $r): [$sLabel, $sClass] = $statusText[$r['status']] ?? [$r['status'], 'bg-gray-100']; ?>
            <article class="bg-white shadow rounded-lg p-5">
                <div class="flex flex-wrap justify-between gap-3 mb-3">
                    <div>
                        <h2 class="font-semibold text-gray-900"><?= $h($r['contract_label']) ?></h2>
                        <p class="text-sm text-gray-600"><?= $h($r['reference']) ?> · Eingang <?= date('d.m.Y, H:i', strtotime($r['received_at'])) ?> Uhr</p>
                    </div>
                    <span class="self-start text-xs font-semibold px-2.5 py-1 rounded-full <?= $sClass ?>"><?= $h($sLabel) ?></span>
                </div>
                <dl class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 text-sm">
                    <div><dt class="text-xs text-gray-500">Kunde</dt><dd><?= $h($r['name']) ?><br><a class="text-blue-700 underline" href="mailto:<?= $h($r['email']) ?>"><?= $h($r['email']) ?></a>
                        <?= $r['account_id'] ? '<br><span class="text-xs text-gray-500">Konto ' . $h($r['account_id']) . ($r['user_id'] ? ' (angemeldet)' : ' (gleiche E-Mail)') . '</span>' : '<br><span class="text-xs text-gray-500">ohne Konto</span>' ?></dd></div>
                    <div><dt class="text-xs text-gray-500">Art</dt><dd><?= $r['kind'] === 'ausserordentlich' ? '<strong>Außerordentlich</strong>' : 'Ordentlich' ?></dd></div>
                    <div><dt class="text-xs text-gray-500">Gewünscht</dt><dd><?= $r['timing'] === 'date' && $r['requested_date'] ? 'zum ' . date('d.m.Y', strtotime($r['requested_date'])) : 'nächstmöglich' ?></dd></div>
                    <div><dt class="text-xs text-gray-500">Vertragsende</dt><dd><?= $r['effective_date'] ? date('d.m.Y', strtotime($r['effective_date'])) : '–' ?><?= $r['confirmed_at'] ? '<br><span class="text-xs text-gray-500">bestätigt ' . date('d.m.Y', strtotime($r['confirmed_at'])) . '</span>' : '' ?></dd></div>
                    <?php if ($r['customer_number']): ?><div><dt class="text-xs text-gray-500">Kunden-/Vertragsnummer</dt><dd><?= $h($r['customer_number']) ?></dd></div><?php endif; ?>
                    <?php if ($r['contract_key']): ?><div><dt class="text-xs text-gray-500">Vertrag (intern)</dt><dd><code><?= $h($r['contract_key']) ?></code></dd></div><?php endif; ?>
                </dl>
                <?php if ($r['reason']): ?><p class="mt-3 text-sm"><span class="text-xs text-gray-500 block">Grund</span><?= nl2br($h($r['reason'])) ?></p><?php endif; ?>
                <?php if ($r['auto_note']): ?><p class="mt-3 text-sm text-gray-700"><span class="text-xs text-gray-500 block">Hinweis</span><?= $h($r['auto_note']) ?></p><?php endif; ?>
                <?php if ($r['admin_note']): ?><p class="mt-3 text-sm text-gray-700"><span class="text-xs text-gray-500 block">Notiz an den Kunden</span><?= nl2br($h($r['admin_note'])) ?></p><?php endif; ?>

                <?php if ($r['status'] === 'open'): ?>
                    <form method="POST" class="mt-4 pt-4 border-t grid sm:grid-cols-[auto_1fr_auto] gap-3 items-end">
                        <input type="hidden" name="action" value="confirm">
                        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                        <label class="text-sm">Vertrag endet am<br>
                            <input type="date" name="effective_date" required value="<?= $h($r['effective_date'] ?: ($r['requested_date'] ?: '')) ?>" class="border rounded px-3 py-2"></label>
                        <label class="text-sm">Notiz an den Kunden (optional)<br>
                            <input type="text" name="admin_note" maxlength="1000" class="border rounded px-3 py-2 w-full" placeholder="z. B. Daten-Export folgt bis …"></label>
                        <div class="flex flex-col gap-2">
                            <label class="text-sm inline-flex items-center gap-2"><input type="checkbox" name="send_mail" value="1" checked> Bestätigung mailen</label>
                            <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700">Erledigt</button>
                        </div>
                    </form>
                    <p class="text-xs text-gray-500 mt-2">Vorher den Vertrag selbst beenden: Stripe-Abo kündigen bzw. in der passenden Admin-Seite. „Erledigt“ ändert nur diese Liste und mailt dem Kunden.</p>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</div>
<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';

<?php
require_once __DIR__ . '/../../includes/ProjectManager.php';

if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$pageTitle = 'Meine Projekte - Kundenbereich';
$pageDescription = 'Stand, Nachrichten und Dateien zu Ihren Projekten.';

$conn = getDB()->getConnection();
$projectManager = new ProjectManager($conn);
$userId = $_SESSION['user_id'];

$tabs = ['overview' => 'Stand', 'messages' => 'Nachrichten', 'downloads' => 'Dateien'];
$currentTab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'overview';

// Ein Projekt ist ein Auftrag ab dem angenommenen Angebot
$projectStatuses = ['quote_accepted', 'invoice_sent', 'payment_pending', 'paid', 'processing', 'completed'];
$stmt = $conn->prepare("
    SELECT o.*, s.name AS service_name,
           COUNT(pm.id) AS milestone_count,
           SUM(CASE WHEN pm.status = 'completed' THEN 1 ELSE 0 END) AS completed_milestones
    FROM orders o
    LEFT JOIN services s ON o.service_id = s.id
    LEFT JOIN project_milestones pm ON o.id = pm.order_id
    WHERE o.user_id = ? AND o.status IN (" . implode(',', array_fill(0, count($projectStatuses), '?')) . ")
    GROUP BY o.id
    ORDER BY (o.status = 'completed'), o.created_at DESC
");
$stmt->execute(array_merge([$userId], $projectStatuses));
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Ohne Auswahl das erste Projekt zeigen (laufende stehen oben)
$selectedOrder = null;
foreach ($orders as $o) {
    if ((string) $o['id'] === (string) ($_GET['order_id'] ?? '')) {
        $selectedOrder = $o;
    }
}
$selectedOrder = $selectedOrder ?? ($orders[0] ?? null);

$milestones = $updates = $messages = $files = [];
$pm = null;
$unreadCount = 0;
if ($selectedOrder) {
    $oid = $selectedOrder['id'];
    try {
        $milestones = $projectManager->getProjectMilestones($oid);
        $updates = $projectManager->getProjectUpdates($oid);
        $messages = $projectManager->getMessages($oid);
        $files = $projectManager->getProjectFiles($oid);
        $pm = $projectManager->getAssignedProjectManager($oid);
        if ($currentTab === 'messages') {
            $projectManager->markMessagesAsRead($oid, $userId);
        } else {
            $unreadCount = (int) $projectManager->getUnreadCount($oid, $userId);
        }
    } catch (\Throwable $e) {
        error_log('Projekte laden: ' . $e->getMessage());
    }
}

$projectTitle = fn(array $o): string => trim((string) ($o['project_title'] ?? '')) ?: ($o['service_name'] ?? '') ?: 'Projekt ' . ($o['order_id'] ?? $o['id']);
$statusLabel = function (string $status): string {
    $text = t('orders.status_' . $status);
    return $text === 'orders.status_' . $status ? t('orders.status_unknown') : $text;
};
$statusTone = fn(string $s): string => ['completed' => 'ds-status--ok', 'invoice_sent' => 'ds-status--open', 'payment_pending' => 'ds-status--open'][$s] ?? '';
$doneCount = fn(array $o): int => (int) ($o['completed_milestones'] ?? 0);
$euro = fn($v) => number_format((float) $v, 2, ',', '.') . ' €';
$date = fn($d) => $d ? date('d.m.Y', strtotime($d)) : '';
$tabUrl = fn(string $tab) => '/dashboard/projects?order_id=' . urlencode((string) $selectedOrder['id']) . ($tab === 'overview' ? '' : '&tab=' . $tab);

$milestoneState = [
    'completed'   => ['Erledigt', 'ds-status--ok', 'fa-check', 'background:var(--ds-success);color:#fff'],
    'in_progress' => ['In Arbeit', '', 'fa-circle', 'background:var(--ds-navy-800);color:#fff'],
    'blocked'     => ['Pausiert', 'ds-status--warn', 'fa-pause', 'background:var(--ds-warn-bg);color:var(--ds-warn)'],
    'pending'     => ['Geplant', 'ds-status--muted', '', 'background:#fff;border:2px solid var(--ds-border-strong)'],
];
$fileCategories = ['deliverable' => 'Lieferung', 'source_code' => 'Quellcode', 'documentation' => 'Dokumentation', 'feedback' => 'Von Ihnen', 'asset' => 'Material'];

ob_start();
?>

<header class="mb-6">
    <h1 class="font-display font-extrabold text-3xl">Meine Projekte</h1>
    <p class="text-[15px] mt-1" style="color:var(--ds-muted)">Stand, Nachrichten und Dateien zu Ihren Projekten.</p>
</header>

<?php if (!$orders): ?>
<section class="ds-card p-6 sm:p-7 max-w-3xl">
    <h2 class="font-display font-bold text-[21px]">Noch kein Projekt</h2>
    <p class="text-[15px] mt-1" style="color:var(--ds-muted)">Sobald Sie ein Angebot annehmen, sehen Sie hier, woran ich gerade arbeite, und können mir Nachrichten und Dateien schicken.</p>
    <a href="/dashboard/orders" class="ds-btn ds-btn--light ds-btn--sm mt-5">Zu Anfragen &amp; Aufträgen</a>
</section>
<?php else: ?>

<div class="grid grid-cols-1 <?= count($orders) > 1 ? 'lg:grid-cols-[280px_minmax(0,1fr)]' : '' ?> gap-6 items-start">
    <?php if (count($orders) > 1): ?>
    <nav class="ds-card py-2" aria-label="Projekte">
        <ul>
            <?php foreach ($orders as $o):
                $active = $o['id'] === $selectedOrder['id'];
                $total = (int) $o['milestone_count']; ?>
            <li>
                <a href="/dashboard/projects?order_id=<?= urlencode((string) $o['id']) ?>" class="ds-project-link"<?= $active ? ' aria-current="page"' : '' ?>>
                    <span class="block font-semibold text-[15px] truncate"><?= htmlspecialchars($projectTitle($o)) ?></span>
                    <span class="block text-[13px] mt-0.5" style="color:var(--ds-muted)">
                        <?= htmlspecialchars($statusLabel($o['status'])) ?><?= $total ? ' · ' . $doneCount($o) . ' von ' . $total . ' Schritten' : '' ?>
                    </span>
                </a>
            </li>
            <?php endforeach; ?>
        </ul>
    </nav>
    <?php endif; ?>

    <section class="ds-card min-w-0" aria-labelledby="h-project">
        <div class="p-6 sm:p-7 pb-0 sm:pb-0">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <h2 id="h-project" class="font-display font-bold text-[21px]"><?= htmlspecialchars($projectTitle($selectedOrder)) ?></h2>
                <span class="ds-status <?= $statusTone($selectedOrder['status']) ?>"><?= htmlspecialchars($statusLabel($selectedOrder['status'])) ?></span>
            </div>
            <p class="text-[15px] mt-1" style="color:var(--ds-muted)">
                <?= htmlspecialchars(implode(' · ', array_filter([
                    'Nr. ' . ($selectedOrder['order_id'] ?: $selectedOrder['id']),
                    $selectedOrder['service_name'] && $selectedOrder['service_name'] !== $projectTitle($selectedOrder) ? $selectedOrder['service_name'] : null,
                    "seit\u{00A0}" . $date($selectedOrder['created_at']),
                    $euro(!empty($selectedOrder['quoted_amount']) ? $selectedOrder['quoted_amount'] : $selectedOrder['total_amount']),
                ]))) ?>
            </p>
            <?php if ($pm): ?>
            <p class="text-[15px] mt-1" style="color:var(--ds-muted)">Ansprechpartner: <span style="color:var(--ds-ink)"><?= htmlspecialchars(trim($pm['first_name'] . ' ' . $pm['last_name'])) ?></span></p>
            <?php endif; ?>

            <?php if ($milestones):
                $done = count(array_filter($milestones, fn($m) => $m['status'] === 'completed'));
                $pct = (int) round($done / count($milestones) * 100); ?>
            <div class="mt-5 max-w-md">
                <p class="text-[15px] font-semibold tabular-nums"><?= $done ?> von <?= count($milestones) ?> Schritten erledigt</p>
                <div class="h-2 rounded-full mt-2 overflow-hidden" style="background:var(--ds-surface-muted)" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Fortschritt">
                    <div class="h-full rounded-full" style="width:<?= $pct ?>%;background:var(--ds-navy-800)"></div>
                </div>
            </div>
            <?php endif; ?>

            <nav class="ds-tabs mt-6" aria-label="Bereiche des Projekts">
                <?php foreach ($tabs as $key => $label):
                    $count = $key === 'messages' ? $unreadCount : ($key === 'downloads' ? count($files) : 0); ?>
                <a href="<?= htmlspecialchars($tabUrl($key)) ?>" class="ds-tab"<?= $currentTab === $key ? ' aria-current="page"' : '' ?>>
                    <?= $label ?>
                    <?php if ($count): ?><span class="ds-tab__count<?= $key === 'messages' ? ' ds-tab__count--new' : '' ?>"><?= $count ?><?= $key === 'messages' ? '<span class="sr-only"> neu</span>' : '' ?></span><?php endif; ?>
                </a>
                <?php endforeach; ?>
            </nav>
        </div>

        <div class="p-6 sm:p-7">
        <?php if ($currentTab === 'overview'): ?>
            <?php if (!$milestones): ?>
            <p class="text-[15px]" style="color:var(--ds-muted)">Ich plane gerade die einzelnen Schritte. Sobald sie stehen, sehen Sie sie hier mit Termin.</p>
            <?php else: ?>
            <ol class="ds-steps">
                <?php foreach ($milestones as $m):
                    [$mLabel, $mTone, $mIcon, $mDot] = $milestoneState[$m['status']] ?? $milestoneState['pending']; ?>
                <li class="ds-steps__item">
                    <span class="ds-steps__dot" style="<?= $mDot ?>" aria-hidden="true"><?php if ($mIcon): ?><i class="fas <?= $mIcon ?>"></i><?php endif; ?></span>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <h3 class="font-semibold text-base"><?= htmlspecialchars($m['title']) ?></h3>
                            <span class="ds-status <?= $mTone ?>"><?= $mLabel ?></span>
                        </div>
                        <?php if (!empty($m['description'])): ?>
                        <p class="text-[15px] mt-1"><?= htmlspecialchars($m['description']) ?></p>
                        <?php endif; ?>
                        <p class="text-[13px] mt-1 tabular-nums" style="color:var(--ds-muted)">
                            <?= $m['completed_at'] ? 'Erledigt am ' . $date($m['completed_at']) : ($m['estimated_completion'] ? 'Geplant bis ' . $date($m['estimated_completion']) : '') ?>
                        </p>
                        <?php if (!empty($m['notes'])): ?>
                        <p class="text-[15px] mt-2" style="color:var(--ds-ink-soft)"><?= nl2br(htmlspecialchars($m['notes'])) ?></p>
                        <?php endif; ?>
                    </div>
                </li>
                <?php endforeach; ?>
            </ol>
            <?php endif; ?>

            <?php if ($updates): ?>
            <h3 class="font-display font-bold text-lg mt-8">Neuigkeiten</h3>
            <ul class="mt-2 divide-y">
                <?php foreach ($updates as $u): ?>
                <li class="py-4" style="border-color:var(--ds-border)">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                        <h4 class="font-semibold text-[15px]"><?= htmlspecialchars($u['title']) ?></h4>
                        <span class="text-[13px] tabular-nums" style="color:var(--ds-muted)"><?= date('d.m.Y, H:i', strtotime($u['created_at'])) ?> Uhr</span>
                    </div>
                    <p class="text-[15px] mt-1"><?= nl2br(htmlspecialchars($u['description'])) ?></p>
                    <?php if (!empty($u['first_name'])): ?>
                    <p class="text-[13px] mt-1" style="color:var(--ds-muted)"><?= htmlspecialchars(trim($u['first_name'] . ' ' . $u['last_name'])) ?></p>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>

        <?php elseif ($currentTab === 'messages'): ?>
            <div id="messages" class="ds-msgs" tabindex="0" aria-label="Nachrichtenverlauf">
                <?php if (!$messages): ?>
                <p class="text-[15px] m-auto text-center" style="color:var(--ds-muted)">Noch keine Nachrichten. Fragen, Wünsche oder Feedback: schreiben Sie mir hier.</p>
                <?php endif; ?>
                <?php foreach ($messages as $msg):
                    $mine = $msg['sender_id'] === $userId; ?>
                <div class="ds-msg<?= $mine ? ' ds-msg--mine' : '' ?>">
                    <?php if (!$mine): ?><p class="text-[13px] font-semibold mb-1"><?= htmlspecialchars(trim($msg['first_name'] . ' ' . $msg['last_name'])) ?></p><?php endif; ?>
                    <p class="whitespace-pre-wrap break-words"><?= htmlspecialchars($msg['message']) ?></p>
                    <?php foreach ($msg['attachments'] as $att): ?>
                    <a href="/api/download-attachment.php?id=<?= urlencode((string) $att['id']) ?>" class="ds-msg__file"><i class="fas fa-paperclip" aria-hidden="true"></i> <?= htmlspecialchars($att['filename']) ?> <span class="opacity-75">(<?= number_format($att['file_size'] / 1024, 0, ',', '.') ?> KB)</span></a>
                    <?php endforeach; ?>
                    <p class="text-[13px] mt-1 opacity-75 tabular-nums"><?= date('d.m.Y, H:i', strtotime($msg['created_at'])) ?> Uhr</p>
                </div>
                <?php endforeach; ?>
            </div>

            <form id="message-form" action="/api/send-message.php" method="POST" enctype="multipart/form-data" class="mt-5 flex flex-col gap-3">
                <input type="hidden" name="order_id" value="<?= htmlspecialchars((string) $selectedOrder['id']) ?>">
                <div>
                    <label for="message-input" class="ds-label">Nachricht</label>
                    <textarea id="message-input" name="message" rows="3" required></textarea>
                </div>
                <div id="message-error" class="ds-alert ds-alert--error" role="alert" hidden><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span></span></div>
                <div class="flex flex-wrap items-center gap-3">
                    <button type="submit" class="ds-btn ds-btn--navy">Senden</button>
                    <label class="ds-btn ds-btn--light ds-btn--sm ds-file-btn">
                        <i class="fas fa-paperclip" aria-hidden="true"></i> Anhang
                        <input type="file" name="attachments[]" multiple id="message-files">
                    </label>
                    <span id="message-file-names" class="text-[13px]" style="color:var(--ds-muted)"></span>
                </div>
            </form>

        <?php else: ?>
            <?php if (!$files): ?>
            <p class="text-[15px]" style="color:var(--ds-muted)">Noch keine Dateien. Was ich für Sie fertigstelle, liegt dann hier zum Herunterladen.</p>
            <?php else: ?>
            <ul class="divide-y -mt-3">
                <?php foreach ($files as $f): ?>
                <li class="py-3 flex flex-wrap items-center gap-x-4 gap-y-2" style="border-color:var(--ds-border)">
                    <span class="w-9 h-9 shrink-0 rounded-lg grid place-items-center" style="background:var(--ds-navy-tint);color:var(--ds-navy-800)" aria-hidden="true"><i class="fas fa-file text-sm"></i></span>
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-[15px] truncate"><?= htmlspecialchars($f['original_filename']) ?></p>
                        <p class="text-[13px] tabular-nums" style="color:var(--ds-muted)">
                            <?= htmlspecialchars(implode(' · ', array_filter([
                                $fileCategories[$f['category'] ?? ''] ?? null,
                                (int) ($f['version'] ?? 1) > 1 ? 'Version ' . (int) $f['version'] : null,
                                number_format($f['file_size'] / (1024 * 1024), 1, ',', '.') . ' MB',
                                $date($f['created_at']),
                            ]))) ?>
                        </p>
                        <?php if (!empty($f['description'])): ?><p class="text-[15px] mt-1"><?= htmlspecialchars($f['description']) ?></p><?php endif; ?>
                    </div>
                    <a href="/api/download-file.php?id=<?= urlencode((string) $f['id']) ?>" class="ds-btn ds-btn--light ds-btn--sm" aria-label="<?= htmlspecialchars($f['original_filename']) ?> herunterladen">Herunterladen</a>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>

            <form id="upload-form" action="/api/upload-project-file.php" method="POST" enctype="multipart/form-data" class="mt-6 pt-6 border-t flex flex-col gap-3" style="border-color:var(--ds-border)" aria-labelledby="h-upload">
                <input type="hidden" name="order_id" value="<?= htmlspecialchars((string) $selectedOrder['id']) ?>">
                <input type="hidden" name="category" value="feedback">
                <div>
                    <h3 id="h-upload" class="font-semibold text-base">Datei schicken</h3>
                    <p class="text-[15px] mt-1" style="color:var(--ds-muted)">Texte, Bilder, Screenshots oder Feedback, bis 100 MB je Datei.</p>
                </div>
                <div id="upload-error" class="ds-alert ds-alert--error" role="alert" hidden><i class="fas fa-circle-exclamation mt-0.5" aria-hidden="true"></i><span></span></div>
                <div class="flex flex-wrap items-center gap-3">
                    <label class="ds-btn ds-btn--light ds-file-btn">
                        <i class="fas fa-paperclip" aria-hidden="true"></i> Dateien auswählen
                        <input type="file" name="files[]" multiple required id="upload-files">
                    </label>
                    <button type="submit" class="ds-btn ds-btn--navy">Hochladen</button>
                    <span id="upload-file-names" class="text-[13px]" style="color:var(--ds-muted)"></span>
                </div>
            </form>
        <?php endif; ?>
        </div>
    </section>
</div>

<script>
(function () {
    // Gewählte Dateinamen neben dem Knopf zeigen
    [['message-files', 'message-file-names'], ['upload-files', 'upload-file-names']].forEach(function (ids) {
        var input = document.getElementById(ids[0]), out = document.getElementById(ids[1]);
        if (!input) return;
        input.addEventListener('change', function () {
            out.textContent = Array.prototype.map.call(input.files, function (f) { return f.name; }).join(', ');
        });
    });

    // Senden und Hochladen ohne Seitenwechsel; Fehler stehen am Formular statt als Rohtext
    function ajaxForm(form, errorBox) {
        if (!form) return;
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var button = form.querySelector('[type="submit"]');
            button.disabled = true;
            errorBox.hidden = true;
            fetch(form.action, { method: 'POST', body: new FormData(form) })
                .then(function (res) {
                    if (res.redirected) { location.href = res.url; return null; }
                    return res.json().catch(function () { return { success: res.ok }; });
                })
                .then(function (data) {
                    if (!data) return;
                    if (data.success) { location.reload(); return; }
                    throw new Error(data.error || '');
                })
                .catch(function (err) {
                    errorBox.querySelector('span').textContent = (err && err.message) || 'Das hat nicht geklappt. Bitte versuchen Sie es noch einmal.';
                    errorBox.hidden = false;
                    button.disabled = false;
                });
        });
    }
    ajaxForm(document.getElementById('message-form'), document.getElementById('message-error'));
    ajaxForm(document.getElementById('upload-form'), document.getElementById('upload-error'));

    var list = document.getElementById('messages');
    if (list) {
        list.scrollTop = list.scrollHeight;
        // Neue Nachrichten holen, aber nie einen angefangenen Text oder gewählte Anhänge verwerfen
        var input = document.getElementById('message-input'), files = document.getElementById('message-files');
        setInterval(function () {
            if (document.hidden || input.value.trim() !== '' || (files && files.files.length) || document.activeElement === input) return;
            location.reload();
        }, 30000);
    }
})();
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';

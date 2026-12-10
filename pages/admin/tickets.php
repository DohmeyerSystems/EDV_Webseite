<?php
requireAuth();
requireRole('admin');

$db  = getDB();
$pdo = $db->getConnection();

// Auto-create tables
$pdo->exec("CREATE TABLE IF NOT EXISTS `support_tickets` (
    `id` INT AUTO_INCREMENT PRIMARY KEY, `ticket_hash` VARCHAR(64) NOT NULL UNIQUE,
    `name` VARCHAR(100) NOT NULL, `email` VARCHAR(255) NOT NULL,
    `email_hash` VARCHAR(64) NOT NULL, `phone` VARCHAR(50) NULL, `company` VARCHAR(100) NULL,
    `subject` VARCHAR(255) NOT NULL, `priority` ENUM('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
    `message` TEXT NOT NULL, `status` ENUM('open','in_progress','waiting','resolved','closed') NOT NULL DEFAULT 'open',
    `admin_notes` TEXT NULL, `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_email_hash` (`email_hash`), INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS `support_ticket_messages` (
    `id` INT AUTO_INCREMENT PRIMARY KEY, `ticket_id` INT NOT NULL,
    `sender_type` ENUM('customer','admin') NOT NULL DEFAULT 'customer',
    `sender_name` VARCHAR(100) NULL, `message` TEXT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ticket_id` (`ticket_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$pdo->exec("CREATE TABLE IF NOT EXISTS `support_ticket_attachments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY, `ticket_id` INT NOT NULL, `message_id` INT NULL,
    `original_name` VARCHAR(255) NOT NULL, `stored_name` VARCHAR(255) NOT NULL,
    `mime_type` VARCHAR(100) NOT NULL, `file_size` INT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ticket_id` (`ticket_id`), INDEX `idx_message_id` (`message_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Clean up orphaned messages/attachments whose parent ticket no longer exists
$pdo->exec("DELETE FROM support_ticket_messages WHERE ticket_id NOT IN (SELECT id FROM support_tickets)");
$pdo->exec("DELETE FROM support_ticket_attachments WHERE ticket_id NOT IN (SELECT id FROM support_tickets)");

// Filters
$filterStatus   = $_GET['status']   ?? '';
$filterPriority = $_GET['priority'] ?? '';
$search         = trim($_GET['q']   ?? '');

$where = ['1=1']; $params = [];
if ($filterStatus   && in_array($filterStatus,   ['open','in_progress','waiting','resolved','closed'])) { $where[] = 'status = ?';   $params[] = $filterStatus; }
if ($filterPriority && in_array($filterPriority, ['low','medium','high','urgent']))                      { $where[] = 'priority = ?'; $params[] = $filterPriority; }
if ($search !== '') { $where[] = '(name LIKE ? OR email LIKE ? OR subject LIKE ? OR ticket_hash LIKE ?)'; $like = '%'.$search.'%'; $params = array_merge($params, [$like,$like,$like,$like]); }

$whereSQL = implode(' AND ', $where);
$stmt     = $pdo->prepare("SELECT * FROM support_tickets WHERE $whereSQL ORDER BY created_at DESC");
$stmt->execute($params);
$tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

$statsStmt = $pdo->query("SELECT status, COUNT(*) as cnt FROM support_tickets GROUP BY status");
$rawStats  = $statsStmt->fetchAll(PDO::FETCH_KEY_PAIR);
$stats     = ['open'=>0,'in_progress'=>0,'waiting'=>0,'resolved'=>0,'closed'=>0];
foreach ($rawStats as $s => $c) { if (isset($stats[$s])) $stats[$s] = $c; }

$pageTitle      = 'Support-Tickets – Admin';
$prioLabels     = ['low'=>'Niedrig','medium'=>'Mittel','high'=>'Hoch','urgent'=>'Dringend'];
$prioColors     = ['low'=>'bg-green-100 text-green-700','medium'=>'bg-blue-100 text-blue-700','high'=>'bg-orange-100 text-orange-700','urgent'=>'bg-red-100 text-red-700'];
$statusLabels   = ['open'=>'Offen','in_progress'=>'In Bearbeitung','waiting'=>'Wartet','resolved'=>'Gelöst','closed'=>'Geschlossen'];
$statusColors   = ['open'=>'bg-blue-100 text-blue-700','in_progress'=>'bg-yellow-100 text-yellow-700','waiting'=>'bg-orange-100 text-orange-700','resolved'=>'bg-green-100 text-green-700','closed'=>'bg-gray-100 text-gray-600'];
?>
<?php ob_start(); // Inhalt für admin-layout.php unten; fehlte, ohne lief ob_get_clean() ins Leere und die Seite lag hinter der Seitenleiste ?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config={theme:{extend:{colors:{primary:{50:'#f0f9ff',100:'#dbeafe',500:'#3b82f6',600:'#2563eb',700:'#1d4ed8'}}}}}</script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        @keyframes modalIn{from{opacity:0;transform:scale(.95) translateY(8px)}to{opacity:1;transform:scale(1) translateY(0)}}
        .animate-modal-in{animation:modalIn .18s ease-out}
        .msg-bubble-admin{background:#f8fafc;border:1px solid #e5e7eb;color:#1f2937}
        .msg-bubble-customer{background:#2563eb;color:white}
        #threadScroll::-webkit-scrollbar{width:4px}
        #threadScroll::-webkit-scrollbar-track{background:#f1f5f9}
        #threadScroll::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:2px}
    </style>
</head>
<body class="bg-gray-100 min-h-screen">

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

    <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Support-Tickets</h1>
            <p class="text-gray-500 text-sm mt-0.5">Verwaltung aller eingehenden Support-Anfragen</p>
        </div>
        <a href="/ticket" target="_blank"
            class="inline-flex items-center gap-2 text-sm text-primary-600 hover:text-primary-700 font-semibold bg-blue-50 hover:bg-blue-100 px-4 py-2 rounded-lg transition-colors">
            <i class="fas fa-external-link-alt"></i> Ticket-Portal öffnen
        </a>
    </div>

    <!-- Stats -->
    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 mb-6">
        <?php foreach ([
            ['open','Offen','bg-blue-500','fas fa-inbox'],
            ['in_progress','In Bearbeitung','bg-yellow-500','fas fa-spinner'],
            ['waiting','Wartet','bg-orange-500','fas fa-clock'],
            ['resolved','Gelöst','bg-green-500','fas fa-check-circle'],
            ['closed','Geschlossen','bg-gray-400','fas fa-times-circle'],
        ] as [$k,$label,$color,$icon]): ?>
        <a href="?status=<?php echo $k; ?>"
            class="bg-white rounded-xl p-4 shadow-sm border border-gray-200 hover:shadow-md transition-shadow text-center <?php echo $filterStatus===$k?'ring-2 ring-primary-500':''; ?>">
            <div class="w-8 h-8 <?php echo $color; ?> rounded-lg flex items-center justify-center mx-auto mb-2">
                <i class="<?php echo $icon; ?> text-white text-sm"></i>
            </div>
            <p class="text-2xl font-bold text-gray-900"><?php echo $stats[$k]; ?></p>
            <p class="text-xs text-gray-500"><?php echo $label; ?></p>
        </a>
        <?php endforeach; ?>
    </div>

    <!-- Filters -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 mb-4">
        <form method="GET" class="flex flex-wrap gap-3 items-end">
            <div class="flex-1 min-w-48">
                <label class="block text-xs font-semibold text-gray-600 mb-1 uppercase tracking-wide">Suche</label>
                <input type="text" name="q" value="<?php echo htmlspecialchars($search); ?>" placeholder="Name, E-Mail, Betreff, Hash…"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 outline-none" />
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1 uppercase tracking-wide">Status</label>
                <select name="status" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:ring-2 focus:ring-primary-500 outline-none">
                    <option value="">Alle</option>
                    <?php foreach ($statusLabels as $k=>$v): ?>
                    <option value="<?php echo $k; ?>" <?php echo $filterStatus===$k?'selected':''; ?>><?php echo $v; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1 uppercase tracking-wide">Priorität</label>
                <select name="priority" class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:ring-2 focus:ring-primary-500 outline-none">
                    <option value="">Alle</option>
                    <?php foreach ($prioLabels as $k=>$v): ?>
                    <option value="<?php echo $k; ?>" <?php echo $filterPriority===$k?'selected':''; ?>><?php echo $v; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="px-5 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-lg font-semibold text-sm transition-colors">Filtern</button>
            <?php if($filterStatus||$filterPriority||$search): ?>
            <a href="/admin/tickets" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg font-semibold text-sm transition-colors">Zurücksetzen</a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <?php if(empty($tickets)): ?>
        <div class="text-center py-16 text-gray-400">
            <i class="fas fa-ticket-alt text-4xl mb-3"></i>
            <p class="text-lg font-medium">Keine Tickets gefunden</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600 uppercase text-xs tracking-wide">Ticket-ID</th>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600 uppercase text-xs tracking-wide">Kontakt</th>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600 uppercase text-xs tracking-wide">Betreff</th>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600 uppercase text-xs tracking-wide">Prio</th>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600 uppercase text-xs tracking-wide">Status</th>
                        <th class="text-left px-4 py-3 font-semibold text-gray-600 uppercase text-xs tracking-wide">Datum</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach($tickets as $ticket): ?>
                    <tr class="hover:bg-gray-50 transition-colors" data-id="<?php echo $ticket['id']; ?>">
                        <td class="px-4 py-3">
                            <span class="font-mono text-xs font-bold text-gray-700 bg-gray-100 px-2 py-1 rounded">
                                #<?php echo strtoupper(substr($ticket['ticket_hash'],0,8)); ?>
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <p class="font-semibold text-gray-900"><?php echo htmlspecialchars($ticket['name']); ?></p>
                            <p class="text-gray-500 text-xs"><?php echo htmlspecialchars($ticket['email']); ?></p>
                            <?php if($ticket['company']): ?>
                            <p class="text-gray-400 text-xs"><?php echo htmlspecialchars($ticket['company']); ?></p>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3 max-w-xs">
                            <p class="font-medium text-gray-900 truncate"><?php echo htmlspecialchars($ticket['subject']); ?></p>
                            <p class="text-gray-500 text-xs truncate"><?php echo htmlspecialchars(substr($ticket['message'],0,80)); ?>…</p>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-1 rounded-full text-xs font-semibold <?php echo $prioColors[$ticket['priority']]??'bg-gray-100 text-gray-600'; ?>">
                                <?php echo $prioLabels[$ticket['priority']]??$ticket['priority']; ?>
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <span id="badge_<?php echo $ticket['id']; ?>" class="px-2 py-1 rounded-full text-xs font-semibold <?php echo $statusColors[$ticket['status']]??'bg-gray-100 text-gray-600'; ?>">
                                <?php echo $statusLabels[$ticket['status']]??$ticket['status']; ?>
                            </span>
                        </td>
                        <td class="px-4 py-3 text-gray-500 text-xs whitespace-nowrap">
                            <?php echo date('d.m.Y', strtotime($ticket['created_at'])); ?><br>
                            <?php echo date('H:i', strtotime($ticket['created_at'])); ?> Uhr
                        </td>
                        <td class="px-4 py-3">
                            <button onclick='openDetail(<?php echo json_encode($ticket); ?>)'
                                class="text-primary-600 hover:text-primary-700 font-semibold text-xs bg-blue-50 hover:bg-blue-100 px-3 py-1.5 rounded-lg transition-colors">
                                Details & Antwort
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
    <p class="text-gray-400 text-xs text-right mt-2"><?php echo count($tickets); ?> Ticket(s)</p>
</div>

<!-- ══ Detail/Konversations-Modal ══════════════════════════════════════════ -->
<div id="detailModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" onclick="closeDetail()"></div>
    <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-2xl flex flex-col animate-modal-in" style="max-height:90vh;">

        <!-- Header -->
        <div class="flex-shrink-0 bg-gradient-to-r from-gray-800 to-gray-900 text-white px-6 py-4 rounded-t-2xl flex items-center justify-between">
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <h2 class="text-lg font-bold">Ticket <span id="dm_id" class="font-mono text-primary-300 text-base"></span></h2>
                    <span id="dm_status_badge" class="text-xs px-2 py-0.5 rounded-full font-bold"></span>
                </div>
                <p id="dm_subject" class="text-gray-300 text-sm mt-0.5 truncate max-w-sm"></p>
            </div>
            <button onclick="closeDetail()" class="text-white/70 hover:text-white transition-colors p-1 ml-3">
                <i class="fas fa-times text-lg"></i>
            </button>
        </div>

        <!-- Ticket-Info -->
        <div class="flex-shrink-0 border-b border-gray-100 px-6 py-3 bg-gray-50">
            <div class="flex flex-wrap gap-x-6 gap-y-1 text-sm">
                <span class="text-gray-500">Von: <strong id="dm_name" class="text-gray-800"></strong></span>
                <a id="dm_email_link" href="#" class="text-primary-600 hover:underline" id="dm_email"></a>
                <span id="dm_phone_wrap" class="hidden text-gray-500">Tel: <strong id="dm_phone" class="text-gray-800"></strong></span>
                <span id="dm_company_wrap" class="hidden text-gray-500">Firma: <strong id="dm_company" class="text-gray-800"></strong></span>
                <span class="text-gray-500">Prio: <span id="dm_prio" class="font-semibold"></span></span>
            </div>
        </div>

        <!-- Ursprüngliche Nachricht + Thread (scrollbar) -->
        <div id="threadScroll" class="flex-1 overflow-y-auto px-6 py-4 space-y-3 min-h-0">

            <!-- Original message (read-only) -->
            <div class="flex flex-col items-start">
                <span class="text-xs text-gray-400 mb-1 ml-1">Ursprüngliche Anfrage von <span id="dm_orig_name"></span></span>
                <div class="max-w-full bg-gray-50 border border-gray-200 text-gray-800 rounded-2xl px-4 py-3 shadow-sm">
                    <p id="dm_orig_message" class="text-sm whitespace-pre-line"></p>
                </div>
                <span id="dm_orig_date" class="text-xs text-gray-400 mt-1 ml-1"></span>
            </div>

            <!-- Dynamic messages injected here -->
            <div id="dm_thread"></div>

            <div id="dm_loading" class="text-center py-4 text-gray-400 text-sm hidden">
                <i class="fas fa-circle-notch fa-spin mr-1"></i> Nachrichten werden geladen…
            </div>
        </div>

        <!-- Reply form -->
        <div class="flex-shrink-0 border-t border-gray-100 px-6 py-4 space-y-3 bg-white rounded-b-2xl">
            <!-- Status row -->
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Status</label>
                    <select id="dm_status" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white focus:ring-2 focus:ring-primary-500 outline-none">
                        <option value="open">Offen</option>
                        <option value="in_progress">In Bearbeitung</option>
                        <option value="waiting">Wartet auf Kunde</option>
                        <option value="resolved">Gelöst</option>
                        <option value="closed">Geschlossen</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Interne Notizen</label>
                    <input type="text" id="dm_notes" placeholder="Nur intern sichtbar…"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 outline-none" />
                </div>
            </div>

            <!-- Reply textarea -->
            <div>
                <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Antwort an Kunde senden</label>
                <textarea id="dm_reply" rows="3" placeholder="Nachricht an den Kunden… (Ctrl+Enter zum Senden)"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 outline-none resize-none"></textarea>
            </div>

            <!-- File upload row -->
            <div class="flex items-center gap-3">
                <label class="flex items-center gap-1.5 cursor-pointer text-sm text-gray-500 hover:text-primary-600 transition-colors">
                    <i class="fas fa-paperclip text-sm"></i>
                    Anhang
                    <input type="file" id="dm_files" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt,.zip" class="hidden" onchange="adminPreviewFiles()" />
                </label>
                <div id="dm_filePreview" class="flex flex-wrap gap-1.5 flex-1"></div>
            </div>

            <div id="dm_feedback" class="hidden text-sm rounded-lg px-4 py-2"></div>

            <div class="flex gap-3 justify-between">
                <button onclick="deleteTicket()" class="px-4 py-2 bg-red-50 hover:bg-red-100 text-red-600 hover:text-red-700 rounded-lg font-semibold text-sm transition-colors">
                    <i class="fas fa-trash mr-1"></i>Löschen
                </button>
                <div class="flex gap-3">
                    <button onclick="saveStatus()" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg font-semibold text-sm transition-colors">
                        <i class="fas fa-save mr-1"></i>Status speichern
                    </button>
                    <button onclick="sendAdminReply()" id="dm_replyBtn"
                        class="px-5 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-lg font-semibold text-sm transition-colors flex items-center gap-2">
                        <i class="fas fa-paper-plane"></i>
                        <span id="dm_replyBtnText">Antwort senden</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
let currentTicketId = null;
let currentTicketHash = '';

const prioLabels  = {low:'Niedrig',medium:'Mittel',high:'Hoch',urgent:'Dringend'};
const prioColors  = {low:'bg-green-100 text-green-700',medium:'bg-blue-100 text-blue-700',high:'bg-orange-100 text-orange-700',urgent:'bg-red-100 text-red-700'};
const statusLbls  = {open:'Offen',in_progress:'In Bearbeitung',waiting:'Wartet',resolved:'Gelöst',closed:'Geschlossen'};
const statusClrs  = {open:'bg-blue-100 text-blue-700',in_progress:'bg-yellow-100 text-yellow-700',waiting:'bg-orange-100 text-orange-700',resolved:'bg-green-100 text-green-700',closed:'bg-gray-100 text-gray-600'};

function fmtDate(s){const d=new Date(s);return d.toLocaleDateString('de-DE')+' '+d.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'})+' Uhr';}
function fmtBytes(b){if(b<1024)return b+' B';if(b<1048576)return(b/1024).toFixed(1)+' KB';return(b/1048576).toFixed(1)+' MB';}
function escHtml(s){return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}
function fileIcon(m){if(m.startsWith('image/'))return'🖼️';if(m==='application/pdf')return'📄';if(m.includes('word'))return'📝';if(m.includes('excel')||m.includes('spreadsheet'))return'📊';return'📎';}

function openDetail(ticket) {
    currentTicketId   = ticket.id;
    currentTicketHash = ticket.ticket_hash;

    document.getElementById('dm_id').textContent       = '#' + ticket.ticket_hash.substring(0,8).toUpperCase();
    document.getElementById('dm_subject').textContent  = ticket.subject;
    document.getElementById('dm_name').textContent     = ticket.name;
    document.getElementById('dm_email_link').textContent = ticket.email;
    document.getElementById('dm_email_link').href      = 'mailto:' + ticket.email;
    document.getElementById('dm_orig_name').textContent = ticket.name;
    document.getElementById('dm_orig_message').textContent = ticket.message;
    document.getElementById('dm_orig_date').textContent = fmtDate(ticket.created_at);

    // Prio
    const pEl = document.getElementById('dm_prio');
    pEl.textContent = prioLabels[ticket.priority] ?? ticket.priority;
    pEl.className   = 'font-semibold px-1.5 py-0.5 rounded text-xs ' + (prioColors[ticket.priority] ?? 'bg-gray-100 text-gray-600');

    // Status badge
    const sb = document.getElementById('dm_status_badge');
    sb.textContent = statusLbls[ticket.status] ?? ticket.status;
    sb.className   = 'text-xs px-2 py-0.5 rounded-full font-bold ' + (statusClrs[ticket.status] ?? 'bg-gray-100 text-gray-600');

    if(ticket.phone){document.getElementById('dm_phone').textContent=ticket.phone;document.getElementById('dm_phone_wrap').classList.remove('hidden')}else{document.getElementById('dm_phone_wrap').classList.add('hidden')}
    if(ticket.company){document.getElementById('dm_company').textContent=ticket.company;document.getElementById('dm_company_wrap').classList.remove('hidden')}else{document.getElementById('dm_company_wrap').classList.add('hidden')}

    document.getElementById('dm_status').value   = ticket.status;
    document.getElementById('dm_notes').value    = ticket.admin_notes ?? '';
    document.getElementById('dm_reply').value    = '';
    document.getElementById('dm_thread').innerHTML = '';
    document.getElementById('dm_files').value    = '';
    document.getElementById('dm_filePreview').innerHTML = '';
    const fb = document.getElementById('dm_feedback');
    fb.textContent = ''; fb.classList.add('hidden');

    document.getElementById('detailModal').classList.remove('hidden');
    document.body.style.overflow = 'hidden';

    loadThreadMessages();
}

function closeDetail() {
    document.getElementById('detailModal').classList.add('hidden');
    document.body.style.overflow = '';
    currentTicketId = null;
}

async function deleteTicket() {
    if (!currentTicketId) return;
    if (!confirm('Ticket wirklich löschen? Diese Aktion kann nicht rückgängig gemacht werden.')) return;
    try {
        const res  = await fetch('/api/tickets/delete', {method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({ticket_id: currentTicketId})});
        const data = await res.json();
        if (data.success) {
            closeDetail();
            location.reload();
        } else {
            alert(data.error ?? 'Fehler beim Löschen.');
        }
    } catch(e) {
        alert('Netzwerkfehler.');
    }
}

/* ── Load thread ─────────────────────────────────────────── */
async function loadThreadMessages() {
    if (!currentTicketId) return;
    document.getElementById('dm_loading').classList.remove('hidden');
    try {
        const res  = await fetch('/api/tickets/messages?ticket_id=' + currentTicketId);
        const data = await res.json();
        document.getElementById('dm_loading').classList.add('hidden');
        if (data.success) renderThread(data.messages);
    } catch(e) {
        document.getElementById('dm_loading').classList.add('hidden');
    }
}

function renderThread(messages) {
    const el = document.getElementById('dm_thread');
    if (!messages.length) { el.innerHTML = ''; return; }

    el.innerHTML = messages.map(m => {
        const isAdmin = m.sender_type === 'admin';
        const side    = isAdmin ? 'items-end' : 'items-start';
        const bubble  = isAdmin ? 'bg-primary-600 text-white' : 'msg-bubble-admin';
        const lbl     = isAdmin
            ? `<span class="text-xs text-gray-400 mb-1 mr-1 text-right">Support-Team${m.sender_name?' · '+escHtml(m.sender_name):''}</span>`
            : `<span class="text-xs text-gray-400 mb-1 ml-1">${escHtml(m.sender_name??'Kunde')}</span>`;

        const atts = (m.attachments||[]).map(a => `
            <a href="/api/tickets/download?id=${a.id}&hash=${encodeURIComponent(currentTicketHash)}"
               class="flex items-center gap-2 text-xs mt-2 px-3 py-1.5 ${isAdmin?'bg-white/20 text-white hover:bg-white/30':'bg-gray-100 text-primary-600 hover:bg-gray-200'} rounded-lg transition-colors">
                <span>${fileIcon(a.mime_type)}</span>
                <span class="truncate max-w-28">${escHtml(a.original_name)}</span>
                <span class="opacity-60">${fmtBytes(a.file_size)}</span>
                <i class="fas fa-download ml-auto text-xs"></i>
            </a>`).join('');

        return `
        <div class="flex flex-col ${side} mb-3">
            ${lbl}
            <div class="max-w-sm ${bubble} rounded-2xl px-4 py-2.5 shadow-sm">
                <p class="text-sm whitespace-pre-line">${escHtml(m.message)}</p>
                ${atts}
            </div>
            <span class="text-xs text-gray-400 mt-1 ${isAdmin?'mr-1':'ml-1'}">${fmtDate(m.created_at)}</span>
        </div>`;
    }).join('');

    // Scroll to bottom of thread
    const scroll = document.getElementById('threadScroll');
    setTimeout(() => scroll.scrollTop = scroll.scrollHeight, 50);
}

/* ── Admin file preview ──────────────────────────────────── */
function adminPreviewFiles() {
    const input = document.getElementById('dm_files');
    const prev  = document.getElementById('dm_filePreview');
    prev.innerHTML = '';
    Array.from(input.files).forEach((f,i) => {
        const t = document.createElement('span');
        t.className = 'flex items-center gap-1 bg-gray-100 text-gray-700 text-xs px-2 py-1 rounded-full';
        t.innerHTML = `${fileIcon(f.type)} <span class="truncate max-w-20">${escHtml(f.name)}</span>
            <button type="button" onclick="adminRemoveFile(${i})" class="text-gray-400 hover:text-red-500 ml-0.5 font-bold">×</button>`;
        prev.appendChild(t);
    });
}

function adminRemoveFile(idx) {
    const input = document.getElementById('dm_files');
    const dt = new DataTransfer();
    Array.from(input.files).forEach((f,i) => { if(i!==idx) dt.items.add(f); });
    input.files = dt.files;
    adminPreviewFiles();
}

/* ── Save status ─────────────────────────────────────────── */
async function saveStatus() {
    if (!currentTicketId) return;
    const fb = document.getElementById('dm_feedback');
    const payload = {id: currentTicketId, status: document.getElementById('dm_status').value, admin_notes: document.getElementById('dm_notes').value};

    try {
        const res  = await fetch('/api/tickets/admin', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify(payload)});
        const data = await res.json();
        if (data.success) {
            // Update badge in table
            const badge = document.getElementById('badge_' + currentTicketId);
            if (badge) {
                badge.textContent = statusLbls[payload.status] ?? payload.status;
                badge.className   = 'px-2 py-1 rounded-full text-xs font-semibold ' + (statusClrs[payload.status] ?? 'bg-gray-100 text-gray-600');
            }
            // Update modal badge
            const sb = document.getElementById('dm_status_badge');
            sb.textContent = statusLbls[payload.status] ?? payload.status;
            sb.className   = 'text-xs px-2 py-0.5 rounded-full font-bold ' + (statusClrs[payload.status] ?? 'bg-gray-100 text-gray-600');

            showFeedback('Status gespeichert.', 'green');
        } else {
            showFeedback(data.error ?? 'Fehler.', 'red');
        }
    } catch(e) {
        showFeedback('Netzwerkfehler.', 'red');
    }
}

/* ── Send admin reply ────────────────────────────────────── */
async function sendAdminReply() {
    const text  = document.getElementById('dm_reply').value.trim();
    const files = document.getElementById('dm_files').files;
    const btn   = document.getElementById('dm_replyBtn');
    const btnTx = document.getElementById('dm_replyBtnText');

    if (!text) { showFeedback('Bitte geben Sie eine Nachricht ein.', 'red'); return; }

    btn.disabled = true; btnTx.textContent = 'Wird gesendet…';

    try {
        let res, data;
        if (files.length > 0) {
            const fd = new FormData();
            fd.append('ticket_id', currentTicketId);
            fd.append('message', text);
            Array.from(files).forEach(f => fd.append('attachments[]', f));
            res  = await fetch('/api/tickets/message', {method:'POST', body:fd});
        } else {
            res  = await fetch('/api/tickets/message', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({ticket_id:currentTicketId, message:text})});
        }
        data = await res.json();

        if (data.success) {
            document.getElementById('dm_reply').value = '';
            document.getElementById('dm_files').value = '';
            document.getElementById('dm_filePreview').innerHTML = '';
            showFeedback('Antwort gesendet.', 'green');
            await loadThreadMessages();
        } else {
            showFeedback(data.error ?? 'Fehler.', 'red');
        }
    } catch(e) {
        showFeedback('Netzwerkfehler.', 'red');
    } finally {
        btn.disabled = false; btnTx.textContent = 'Antwort senden';
    }
}

function showFeedback(msg, color) {
    const fb = document.getElementById('dm_feedback');
    fb.textContent = msg;
    fb.className = `text-sm rounded-lg px-4 py-2 ${color==='green'?'bg-green-50 border border-green-200 text-green-700':'bg-red-50 border border-red-200 text-red-700'}`;
    fb.classList.remove('hidden');
    if (color === 'green') setTimeout(() => fb.classList.add('hidden'), 3000);
}

document.addEventListener('keydown', e => { if(e.key==='Escape') closeDetail(); });
document.getElementById('dm_reply').addEventListener('keydown', e => {
    if(e.key==='Enter' && (e.ctrlKey||e.metaKey)) sendAdminReply();
});
</script>
	
<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>	
</body>
</html>
<?php
$pageTitle       = 'Support-Tickets – Dohmeyer Systems';
$pageDescription = 'Erstellen Sie ein Support-Ticket oder verfolgen Sie ein bestehendes Ticket.';

$prefilledHash = htmlspecialchars(trim($_GET['hash'] ?? ''), ENT_QUOTES);
// Neue Tickets ohne Anmeldung: Cloudflare Turnstile (wie Registrierung und /kuendigen), Prüfung in api/router.php
$turnstileOn = !isLoggedIn() && defined('TURNSTILE_SITE_KEY') && TURNSTILE_SITE_KEY !== '';

ob_start();
?>

<!-- ── Hero ─────────────────────────────────────────────────────────────────── -->
<section class="hero-gradient text-white py-20 md:py-28 relative overflow-hidden">
    <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-primary-500 via-primary-600 to-primary-700"></div>
    <div class="absolute inset-0 overflow-hidden opacity-10">
        <div class="absolute -top-1/2 -right-1/2 w-full h-full bg-gradient-to-br from-primary-400 to-transparent rounded-full blur-3xl animate-pulse"></div>
    </div>
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10 text-center">
        <div class="inline-flex items-center px-4 py-2 bg-white/10 backdrop-blur-sm rounded-full text-sm font-semibold mb-6 border border-white/20 shadow-lg">
            <svg class="w-4 h-4 mr-2 text-yellow-300" fill="currentColor" viewBox="0 0 20 20">
                <path d="M2 5a2 2 0 012-2h7a2 2 0 012 2v4a2 2 0 01-2 2H9l-3 3v-3H4a2 2 0 01-2-2V5z"></path>
                <path d="M15 7v2a4 4 0 01-4 4H9.828l-1.766 1.767c.28.149.599.233.938.233h2l3 3v-3h2a2 2 0 002-2V9a2 2 0 00-2-2h-1z"></path>
            </svg>
            Support-Ticket-System
        </div>
        <h1 class="text-4xl md:text-5xl font-bold mb-4 leading-tight">Ich helfe Ihnen weiter</h1>
        <p class="text-lg md:text-xl text-gray-200 max-w-2xl mx-auto mb-10">
            Erstellen Sie ein Support-Ticket für eine schnelle Kontaktaufnahme – ganz ohne Account.
        </p>
        <button onclick="openCreateModal()"
            class="inline-flex items-center justify-center bg-white text-primary-700 px-8 py-4 rounded-xl font-bold text-lg hover:bg-gray-100 transition duration-200 transform hover:scale-105 shadow-2xl">
            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
            </svg>
            Neues Ticket erstellen
        </button>
    </div>
</section>

<!-- ── Ticket-Suche ───────────────────────────────────────────────────────── -->
<section class="py-10 bg-white border-b border-gray-200" id="searchSection">
    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="bg-gray-50 rounded-2xl p-5 shadow-sm border border-gray-200">
            <p class="text-sm font-semibold text-gray-600 mb-3">Bestehendes Ticket aufrufen</p>
            <div class="flex flex-col sm:flex-row gap-3">
                <input type="text" id="lookupHash" aria-label="Ticket-Referenz oder Hash" placeholder="Ticket-Referenz (z. B. AB12CD34) oder vollständigen Hash eingeben…"
                    value="<?php echo $prefilledHash; ?>"
                    class="flex-1 px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none font-mono text-sm"
                    maxlength="64" />
                <input type="email" id="lookupEmail" aria-label="E-Mail-Adresse des Tickets" placeholder="E-Mail-Adresse des Tickets" autocomplete="email"
                    class="sm:w-64 px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none text-sm" />
                <button onclick="lookupTicket()"
                    class="bg-primary-600 hover:bg-primary-700 text-white px-5 py-3 rounded-xl font-semibold transition duration-200 hover:scale-105 whitespace-nowrap text-sm">
                    Suchen
                </button>
            </div>
            <p class="mt-2 text-xs text-gray-500">Mit dem Link aus der Bestätigungsmail geht es direkt. Zur kurzen Referenz brauche ich die E-Mail-Adresse, mit der Sie das Ticket erstellt haben.</p>
            <div id="lookupError" class="hidden mt-2 text-sm text-red-600"></div>
        </div>
    </div>
</section>

<!-- ── Konversations-Ansicht (versteckt bis Ticket gefunden) ─────────────── -->
<section id="conversationSection" class="hidden py-8 bg-gray-50 min-h-screen">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">

        <!-- Ticket-Kopf -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 mb-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="flex flex-wrap items-center gap-2 mb-1">
                        <span id="cv_id" class="font-mono text-sm font-bold text-gray-700 bg-gray-100 px-2 py-1 rounded-lg"></span>
                        <span id="cv_status" class="text-xs px-3 py-1 rounded-full font-bold"></span>
                        <span id="cv_priority" class="text-xs px-3 py-1 rounded-full font-bold"></span>
                    </div>
                    <h2 id="cv_subject" class="text-lg font-bold text-gray-900"></h2>
                    <p class="text-sm text-gray-500 mt-0.5">Von: <span id="cv_name"></span> &middot; <span id="cv_created"></span></p>
                </div>
                <button onclick="closeConversation()"
                    class="text-gray-400 hover:text-gray-600 transition-colors text-sm flex items-center gap-1">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                    Schließen
                </button>
            </div>
            <!-- Ursprüngliche Nachricht -->
            <div class="mt-4 bg-gray-50 rounded-xl p-4 border border-gray-100">
                <p class="text-xs text-gray-400 uppercase font-semibold tracking-wide mb-1">Ursprüngliche Anfrage</p>
                <p id="cv_message" class="text-sm text-gray-700 whitespace-pre-line"></p>
            </div>
        </div>

        <!-- Nachrichten-Thread -->
        <div id="messageThread" class="space-y-3 mb-4">
            <!-- Messages rendered by JS -->
        </div>

        <!-- Antwort-Formular -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5">
            <h3 class="text-sm font-bold text-gray-700 mb-3 uppercase tracking-wide">Antwort senden</h3>
            <textarea id="replyText" rows="4"
                placeholder="Ihre Nachricht…"
                class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none text-sm resize-none mb-3"></textarea>

            <!-- Datei-Upload -->
            <div class="mb-3">
                <label class="flex items-center gap-2 cursor-pointer text-sm text-gray-600 hover:text-primary-600 transition-colors w-fit">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path>
                    </svg>
                    Anhang hinzufügen
                    <input type="file" id="replyFiles" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt,.zip" class="hidden" onchange="previewFiles()" />
                </label>
                <p class="text-xs text-gray-400 mt-1">Max. 10 MB pro Datei · JPG, PNG, PDF, DOC, XLS, ZIP erlaubt</p>
                <div id="filePreview" class="flex flex-wrap gap-2 mt-2"></div>
            </div>

            <div id="replyError" class="hidden text-sm text-red-600 mb-2"></div>
            <div class="flex justify-end">
                <button onclick="sendReply()" id="replyBtn"
                    class="inline-flex items-center gap-2 bg-primary-600 hover:bg-primary-700 text-white px-6 py-3 rounded-xl font-semibold text-sm transition duration-200 hover:scale-105">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path>
                    </svg>
                    <span id="replyBtnText">Nachricht senden</span>
                </button>
            </div>
        </div>
    </div>
</section>

<!-- ── Info-Karten (versteckt wenn Konversation offen) ───────────────────── -->
<section id="infoCards" class="py-16 bg-gray-50">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="bg-white rounded-2xl p-6 shadow-sm border border-gray-100 text-center">
                <div class="w-12 h-12 bg-blue-100 rounded-xl flex items-center justify-center mx-auto mb-4">
                    <svg class="w-6 h-6 text-primary-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                    </svg>
                </div>
                <h3 class="font-bold text-gray-900 mb-2">Ticket erstellen</h3>
                <p class="text-gray-600 text-sm">Beschreiben Sie Ihr Anliegen. Kein Account notwendig.</p>
            </div>
            <div class="bg-white rounded-2xl p-6 shadow-sm border border-gray-100 text-center">
                <div class="w-12 h-12 bg-green-100 rounded-xl flex items-center justify-center mx-auto mb-4">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                    </svg>
                </div>
                <h3 class="font-bold text-gray-900 mb-2">Hash per E-Mail</h3>
                <p class="text-gray-600 text-sm">Sie erhalten Ihren eindeutigen Ticket-Hash per E-Mail.</p>
            </div>
            <div class="bg-white rounded-2xl p-6 shadow-sm border border-gray-100 text-center">
                <div class="w-12 h-12 bg-purple-100 rounded-xl flex items-center justify-center mx-auto mb-4">
                    <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path>
                    </svg>
                </div>
                <h3 class="font-bold text-gray-900 mb-2">Konversation führen</h3>
                <p class="text-gray-600 text-sm">Schreiben Sie mit dem Support-Team und laden Sie Dateien hoch.</p>
            </div>
        </div>
    </div>
</section>

<!-- ════ MODAL: Ticket erstellen ═══════════════════════════════════════════ -->
<div id="createTicketModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" onclick="closeCreateModal()"></div>
    <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[90vh] overflow-y-auto animate-modal-in">
        <div class="sticky top-0 bg-gradient-to-r from-primary-600 to-primary-700 text-white px-6 py-5 rounded-t-2xl flex items-center justify-between">
            <div>
                <h2 class="text-xl font-bold">Neues Support-Ticket</h2>
                <p class="text-primary-100 text-sm mt-0.5">Beschreiben Sie Ihr Anliegen – ich melde mich innerhalb von 24 Stunden.</p>
            </div>
            <button onclick="closeCreateModal()" class="text-white/80 hover:text-white transition-colors p-1 rounded-lg hover:bg-white/10">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        </div>
        <div class="px-6 py-5 space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Name <span class="text-red-500">*</span></label>
                    <input type="text" id="ct_name" placeholder="Max Mustermann"
                        class="w-full px-3 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none text-sm" />
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">E-Mail <span class="text-red-500">*</span></label>
                    <input type="email" id="ct_email" placeholder="max@beispiel.de"
                        class="w-full px-3 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none text-sm" />
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Telefon <span class="text-gray-400 font-normal">(optional)</span></label>
                    <input type="tel" id="ct_phone" placeholder="+49 123 456789"
                        class="w-full px-3 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none text-sm" />
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Unternehmen <span class="text-gray-400 font-normal">(optional)</span></label>
                    <input type="text" id="ct_company" placeholder="Muster GmbH"
                        class="w-full px-3 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none text-sm" />
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="sm:col-span-2">
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Betreff <span class="text-red-500">*</span></label>
                    <input type="text" id="ct_subject" placeholder="Kurze Beschreibung des Problems"
                        class="w-full px-3 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none text-sm" />
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Priorität</label>
                    <select id="ct_priority"
                        class="w-full px-3 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none text-sm bg-white">
                        <option value="low">Niedrig</option>
                        <option value="medium" selected>Mittel</option>
                        <option value="high">Hoch</option>
                        <option value="urgent">Dringend</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Nachricht <span class="text-red-500">*</span></label>
                <textarea id="ct_message" rows="5" placeholder="Beschreiben Sie Ihr Anliegen so detailliert wie möglich…"
                    class="w-full px-3 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none text-sm resize-none"></textarea>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Anhänge <span class="text-gray-400 font-normal">(optional)</span></label>
                <label id="ct_dropzone" class="flex flex-col items-center justify-center w-full h-20 border-2 border-dashed border-gray-300 rounded-lg cursor-pointer bg-gray-50 hover:bg-gray-100 hover:border-primary-400 transition-colors">
                    <div class="flex items-center gap-2 text-gray-400">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                        <span class="text-xs">Dateien auswählen oder hierher ziehen</span>
                    </div>
                    <p class="text-xs text-gray-400 mt-1">JPG, PNG, PDF, DOCX, ZIP · bis zu 5 Dateien, je max. 10 MB</p>
                    <input type="file" id="ct_attachments" class="hidden" multiple
                        accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt,.zip,.7z" />
                </label>
                <ul id="ct_fileList" class="mt-2 space-y-1"></ul>
            </div>
            <?php if ($turnstileOn): ?>
            <div>
                <div id="ct_turnstile"></div>
                <p id="ct_turnstileError" class="hidden text-xs text-gray-500 mt-2">
                    Die Sicherheitsprüfung lädt nicht, oft wegen eines Werbeblockers. Laden Sie die Seite neu oder schreiben Sie mir an
                    <a href="mailto:<?= SITE_EMAIL ?>" class="underline underline-offset-2"><?= SITE_EMAIL ?></a>.
                </p>
            </div>
            <?php endif; ?>
            <div id="ct_errors" class="hidden bg-red-50 border border-red-200 text-red-700 rounded-lg px-4 py-3 text-sm"></div>
        </div>
        <div class="sticky bottom-0 bg-white border-t border-gray-100 px-6 py-4 rounded-b-2xl flex gap-3 justify-end">
            <button onclick="closeCreateModal()"
                class="px-5 py-2.5 text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg font-semibold text-sm transition-colors">
                Abbrechen
            </button>
            <button onclick="submitTicket()" id="ct_submitBtn"
                class="px-6 py-2.5 bg-primary-600 hover:bg-primary-700 text-white rounded-lg font-semibold text-sm transition duration-200 hover:scale-105 flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path>
                </svg>
                <span id="ct_submitText">Ticket senden</span>
            </button>
        </div>
    </div>
</div>

<!-- ════ MODAL: Erfolg ══════════════════════════════════════════════════════ -->
<div id="successModal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-black/60 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-md p-8 text-center animate-modal-in">
        <div class="w-20 h-20 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-5">
            <svg class="w-10 h-10 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
            </svg>
        </div>
        <h2 class="text-2xl font-bold text-gray-900 mb-2">Ticket erstellt!</h2>
        <p class="text-gray-600 mb-5">Eine Bestätigungs-E-Mail mit Ihrer Referenz wurde versendet.</p>
        <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 mb-3">
            <p class="text-xs text-blue-600 font-semibold uppercase tracking-wider mb-1">Ihre Ticket-Referenz</p>
            <p id="successRef" class="font-mono text-2xl font-bold text-blue-800 tracking-widest">&nbsp;</p>
            <p class="text-xs text-blue-500 mt-1">Diese Kurzreferenz steht auch in Ihrer Bestätigungs-E-Mail.</p>
        </div>
        <div class="bg-gray-50 border border-gray-200 rounded-xl p-3 mb-6">
            <p class="text-xs text-gray-500 font-semibold uppercase tracking-wider mb-1">Vollständiger Ticket-Hash</p>
            <p id="successHash" class="font-mono text-xs text-gray-700 break-all select-all cursor-pointer" title="Klicken zum Kopieren" onclick="copyHash()"></p>
            <p class="text-xs text-gray-400 mt-1">Klicken zum Kopieren – für den vollen Zugriff auf Ihr Ticket.</p>
        </div>
        <div class="flex gap-3 justify-center">
            <button onclick="copyHash()" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg font-semibold text-sm transition-colors">Hash kopieren</button>
            <button onclick="openSuccessTicket()" class="px-4 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-lg font-semibold text-sm transition-colors">Ticket öffnen</button>
        </div>
    </div>
</div>

<style>
@keyframes modalIn { from{opacity:0;transform:scale(.95) translateY(10px)} to{opacity:1;transform:scale(1) translateY(0)} }
.animate-modal-in { animation: modalIn .2s ease-out; }
</style>

<script>
/* ── State ──────────────────────────────────────────────────── */
let currentHash = '<?php echo $prefilledHash; ?>';
let currentTicket = null;

const statusLabels = {open:'Offen',in_progress:'In Bearbeitung',waiting:'Wartet',resolved:'Gelöst',closed:'Geschlossen'};
const statusColors  = {open:'bg-blue-100 text-blue-700',in_progress:'bg-yellow-100 text-yellow-700',waiting:'bg-orange-100 text-orange-700',resolved:'bg-green-100 text-green-700',closed:'bg-gray-100 text-gray-600'};
const prioLabels    = {low:'Niedrig',medium:'Mittel',high:'Hoch',urgent:'Dringend'};
const prioColors    = {low:'bg-green-100 text-green-700',medium:'bg-blue-100 text-blue-700',high:'bg-orange-100 text-orange-700',urgent:'bg-red-100 text-red-700'};

function fmtBytes(b) {
    if (b < 1024) return b + ' B';
    if (b < 1048576) return (b/1024).toFixed(1) + ' KB';
    return (b/1048576).toFixed(1) + ' MB';
}
function escHtml(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function fmtDate(s) {
    const d = new Date(s);
    return d.toLocaleDateString('de-DE') + ' ' + d.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'}) + ' Uhr';
}
function fileIcon(mime) {
    if (mime.startsWith('image/')) return '🖼️';
    if (mime === 'application/pdf') return '📄';
    if (mime.includes('word')) return '📝';
    if (mime.includes('excel') || mime.includes('spreadsheet')) return '📊';
    if (mime.includes('zip') || mime.includes('7z')) return '🗜️';
    return '📎';
}

/* ── Create modal ─────────────────────────────────────────── */
const turnstileOn = <?= $turnstileOn ? 'true' : 'false' ?>;
let turnstileWidget = null;
function renderTurnstile() {
    if (!turnstileOn || turnstileWidget !== null) return;
    const hint = document.getElementById('ct_turnstileError');
    if (typeof turnstile === 'undefined') { hint.classList.remove('hidden'); return; }
    turnstileWidget = turnstile.render('#ct_turnstile', {
        sitekey: <?= json_encode(defined('TURNSTILE_SITE_KEY') ? TURNSTILE_SITE_KEY : '') ?>, language: 'de', theme: 'light',
        callback: () => hint.classList.add('hidden'),
        'error-callback': () => hint.classList.remove('hidden'),
    });
}
function openCreateModal() {
    document.getElementById('createTicketModal').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    renderTurnstile();
    setTimeout(() => document.getElementById('ct_name').focus(), 50);
}
function closeCreateModal() {
    document.getElementById('createTicketModal').classList.add('hidden');
    document.body.style.overflow = '';
    ['ct_name','ct_email','ct_phone','ct_company','ct_subject','ct_message'].forEach(id => document.getElementById(id).value = '');
    document.getElementById('ct_priority').value = 'medium';
    document.getElementById('ct_attachments').value = '';
    document.getElementById('ct_fileList').innerHTML = '';
    const err = document.getElementById('ct_errors');
    err.textContent = ''; err.classList.add('hidden');
}

/* ── File preview for create modal ───────────────────────── */
document.addEventListener('DOMContentLoaded', () => {
    const input    = document.getElementById('ct_attachments');
    const fileList = document.getElementById('ct_fileList');
    const dropzone = document.getElementById('ct_dropzone');

    function renderFiles() {
        fileList.innerHTML = '';
        Array.from(input.files).forEach((f, i) => {
            const li = document.createElement('li');
            li.className = 'flex items-center justify-between bg-gray-50 border border-gray-200 rounded-lg px-3 py-1.5 text-sm';
            li.innerHTML = `<span class="truncate text-gray-700 mr-2">📎 ${escHtml(f.name)}</span>
                <span class="text-gray-400 shrink-0">${fmtBytes(f.size)}</span>`;
            fileList.appendChild(li);
        });
    }

    input.addEventListener('change', renderFiles);

    // Drag & drop onto the dropzone label
    ['dragenter','dragover'].forEach(ev => dropzone.addEventListener(ev, e => { e.preventDefault(); dropzone.classList.add('border-primary-400','bg-primary-50'); }));
    ['dragleave','drop'].forEach(ev => dropzone.addEventListener(ev, e => { e.preventDefault(); dropzone.classList.remove('border-primary-400','bg-primary-50'); }));
    dropzone.addEventListener('drop', e => {
        const dt = new DataTransfer();
        Array.from(input.files).forEach(f => dt.items.add(f));
        Array.from(e.dataTransfer.files).forEach(f => dt.items.add(f));
        input.files = dt.files;
        renderFiles();
    });
});

/* ── Submit new ticket ────────────────────────────────────── */
async function submitTicket() {
    const btn     = document.getElementById('ct_submitBtn');
    const btnText = document.getElementById('ct_submitText');
    const errBox  = document.getElementById('ct_errors');

    const name    = document.getElementById('ct_name').value.trim();
    const email   = document.getElementById('ct_email').value.trim();
    const phone   = document.getElementById('ct_phone').value.trim();
    const company = document.getElementById('ct_company').value.trim();
    const subject = document.getElementById('ct_subject').value.trim();
    const priority = document.getElementById('ct_priority').value;
    const message = document.getElementById('ct_message').value.trim();

    const errors = [];
    if (!name)                                    errors.push('Name ist erforderlich.');
    if (!email || !/\S+@\S+\.\S+/.test(email))   errors.push('Gültige E-Mail-Adresse erforderlich.');
    if (!subject)                                 errors.push('Betreff ist erforderlich.');
    if (!message)                                 errors.push('Nachricht ist erforderlich.');

    if (errors.length) {
        errBox.innerHTML = errors.map(e => `<p>• ${e}</p>`).join('');
        errBox.classList.remove('hidden');
        return;
    }
    errBox.classList.add('hidden');
    btn.disabled = true; btnText.textContent = 'Wird gesendet…';

    try {
        const fd = new FormData();
        fd.append('name', name);
        fd.append('email', email);
        fd.append('phone', phone);
        fd.append('company', company);
        fd.append('subject', subject);
        fd.append('priority', priority);
        fd.append('message', message);
        Array.from(document.getElementById('ct_attachments').files).forEach(f => fd.append('attachments[]', f));
        if (turnstileOn && turnstileWidget !== null) fd.append('cf-turnstile-response', turnstile.getResponse(turnstileWidget) || '');

        const res  = await fetch('/api/tickets', {method:'POST', body: fd});
        const data = await res.json();
        if (data.success) {
            closeCreateModal();
            document.getElementById('successRef').textContent  = data.ticket_ref ?? '';
            document.getElementById('successHash').textContent = data.ticket_hash;
            document.getElementById('successModal').classList.remove('hidden');
            document.body.style.overflow = 'hidden';
            currentHash = data.ticket_hash;
        } else {
            if (turnstileOn && turnstileWidget !== null) turnstile.reset(turnstileWidget);
            const msgs = data.errors ?? [data.error ?? 'Unbekannter Fehler.'];
            errBox.innerHTML = msgs.map(e => `<p>• ${e}</p>`).join('');
            errBox.classList.remove('hidden');
        }
    } catch(e) {
        errBox.textContent = 'Netzwerkfehler. Bitte erneut versuchen.';
        errBox.classList.remove('hidden');
    } finally {
        btn.disabled = false; btnText.textContent = 'Ticket senden';
    }
}

function copyHash() {
    const h = document.getElementById('successHash').textContent;
    navigator.clipboard.writeText(h).then(() => {
        const el = document.getElementById('successHash');
        const orig = el.textContent;
        el.textContent = 'Kopiert!';
        setTimeout(() => el.textContent = orig, 1500);
    });
}
function openSuccessTicket() {
    document.getElementById('successModal').classList.add('hidden');
    document.body.style.overflow = '';
    document.getElementById('lookupHash').value = currentHash;
    lookupTicket();
}

/* ── Lookup & conversation ────────────────────────────────── */
async function lookupTicket() {
    const hash = document.getElementById('lookupHash').value.trim();
    const errEl = document.getElementById('lookupError');
    errEl.textContent = ''; errEl.classList.add('hidden');

    if (!hash) {
        errEl.textContent = 'Bitte geben Sie einen Ticket-Hash ein.';
        errEl.classList.remove('hidden');
        return;
    }

    try {
        const email = (document.getElementById('lookupEmail')?.value || '').trim();
        const res  = await fetch('/api/tickets/lookup?hash=' + encodeURIComponent(hash) + (hash.length <= 8 ? '&email=' + encodeURIComponent(email) : ''));
        const data = await res.json();
        if (data.success) {
            currentHash   = data.ticket.ticket_hash; // always use full hash for subsequent requests
            currentTicket = data.ticket;
            showConversation(data.ticket);
            loadMessages();
        } else {
            errEl.textContent = data.error ?? 'Ticket nicht gefunden.';
            errEl.classList.remove('hidden');
        }
    } catch(e) {
        errEl.textContent = 'Netzwerkfehler. Bitte erneut versuchen.';
        errEl.classList.remove('hidden');
    }
}

function showConversation(ticket) {
    document.getElementById('cv_id').textContent = '#' + ticket.ticket_hash.substring(0,8).toUpperCase();

    const sEl = document.getElementById('cv_status');
    sEl.textContent = statusLabels[ticket.status] ?? ticket.status;
    sEl.className   = 'text-xs px-3 py-1 rounded-full font-bold ' + (statusColors[ticket.status] ?? 'bg-gray-100 text-gray-600');

    const pEl = document.getElementById('cv_priority');
    pEl.textContent = prioLabels[ticket.priority] ?? ticket.priority;
    pEl.className   = 'text-xs px-3 py-1 rounded-full font-bold ' + (prioColors[ticket.priority] ?? 'bg-gray-100 text-gray-600');

    document.getElementById('cv_subject').textContent  = ticket.subject;
    document.getElementById('cv_name').textContent     = ticket.name;
    document.getElementById('cv_created').textContent  = fmtDate(ticket.created_at);
    document.getElementById('cv_message').textContent  = ticket.message;

    document.getElementById('conversationSection').classList.remove('hidden');
    document.getElementById('infoCards').classList.add('hidden');
    document.getElementById('conversationSection').scrollIntoView({behavior:'smooth', block:'start'});
}

function closeConversation() {
    document.getElementById('conversationSection').classList.add('hidden');
    document.getElementById('infoCards').classList.remove('hidden');
    document.getElementById('messageThread').innerHTML = '';
    currentTicket = null;
    document.getElementById('lookupHash').value = '';
}

/* ── Load messages ────────────────────────────────────────── */
async function loadMessages() {
    if (!currentHash) return;
    try {
        const res  = await fetch('/api/tickets/messages?hash=' + encodeURIComponent(currentHash));
        const data = await res.json();
        if (data.success) renderMessages(data.messages);
    } catch(e) {}
}

function renderMessages(messages) {
    const thread = document.getElementById('messageThread');
    if (!messages.length) {
        thread.innerHTML = '<p class="text-center text-gray-400 text-sm py-4">Noch keine weiteren Nachrichten.</p>';
        return;
    }
    thread.innerHTML = messages.map(m => {
        const isAdmin = m.sender_type === 'admin';
        const side    = isAdmin ? 'items-start' : 'items-end';
        const bubble  = isAdmin
            ? 'bg-white border border-gray-200 text-gray-800'
            : 'bg-primary-600 text-white';
        const label   = isAdmin
            ? `<span class="text-xs text-gray-400 mb-1 ml-1">Support-Team${m.sender_name ? ' · ' + escHtml(m.sender_name) : ''}</span>`
            : `<span class="text-xs text-gray-400 mb-1 mr-1 text-right">${escHtml(m.sender_name ?? 'Sie')}</span>`;

        const atts = (m.attachments || []).map(a => `
            <a href="/api/tickets/download?id=${a.id}&hash=${encodeURIComponent(currentHash)}"
               class="flex items-center gap-2 text-xs mt-2 px-3 py-2 ${isAdmin ? 'bg-gray-50 text-primary-600 hover:bg-gray-100 border border-gray-200' : 'bg-white/20 text-white hover:bg-white/30'} rounded-lg transition-colors">
                <span>${fileIcon(a.mime_type)}</span>
                <span class="truncate max-w-32">${escHtml(a.original_name)}</span>
                <span class="opacity-60">${fmtBytes(a.file_size)}</span>
                <svg class="w-3 h-3 ml-auto flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                </svg>
            </a>`).join('');

        return `
        <div class="flex flex-col ${side}">
            ${label}
            <div class="max-w-md ${bubble} rounded-2xl px-4 py-3 shadow-sm">
                <p class="text-sm whitespace-pre-line">${escHtml(m.message)}</p>
                ${atts}
            </div>
            <span class="text-xs text-gray-400 mt-1 ${isAdmin ? 'ml-1' : 'mr-1'}">${fmtDate(m.created_at)}</span>
        </div>`;
    }).join('');

    // Scroll to bottom
    const last = thread.lastElementChild;
    if (last) last.scrollIntoView({behavior:'smooth', block:'nearest'});
}

/* ── File preview ─────────────────────────────────────────── */
function previewFiles() {
    const input = document.getElementById('replyFiles');
    const preview = document.getElementById('filePreview');
    preview.innerHTML = '';
    Array.from(input.files).forEach((f, i) => {
        const tag = document.createElement('div');
        tag.className = 'flex items-center gap-1.5 bg-gray-100 text-gray-700 text-xs px-3 py-1.5 rounded-full';
        tag.innerHTML = `<span>${fileIcon(f.type)}</span><span class="truncate max-w-28">${escHtml(f.name)}</span><span class="text-gray-400">${fmtBytes(f.size)}</span>
            <button type="button" onclick="removeFile(${i})" class="text-gray-400 hover:text-red-500 ml-1 font-bold leading-none">×</button>`;
        preview.appendChild(tag);
    });
}

function removeFile(idx) {
    const input = document.getElementById('replyFiles');
    const dt = new DataTransfer();
    Array.from(input.files).forEach((f, i) => { if (i !== idx) dt.items.add(f); });
    input.files = dt.files;
    previewFiles();
}

/* ── Send reply ───────────────────────────────────────────── */
async function sendReply() {
    const text    = document.getElementById('replyText').value.trim();
    const files   = document.getElementById('replyFiles').files;
    const errEl   = document.getElementById('replyError');
    const btn     = document.getElementById('replyBtn');
    const btnText = document.getElementById('replyBtnText');

    errEl.textContent = ''; errEl.classList.add('hidden');
    if (!text) {
        errEl.textContent = 'Bitte geben Sie eine Nachricht ein.';
        errEl.classList.remove('hidden');
        return;
    }

    btn.disabled = true; btnText.textContent = 'Wird gesendet…';

    try {
        let res, data;
        if (files.length > 0) {
            const fd = new FormData();
            fd.append('hash', currentHash);
            fd.append('message', text);
            Array.from(files).forEach(f => fd.append('attachments[]', f));
            res  = await fetch('/api/tickets/message', {method:'POST', body: fd});
        } else {
            res  = await fetch('/api/tickets/message', {method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({hash: currentHash, message: text})});
        }
        data = await res.json();

        if (data.success) {
            document.getElementById('replyText').value = '';
            document.getElementById('replyFiles').value = '';
            document.getElementById('filePreview').innerHTML = '';
            loadMessages();
        } else {
            errEl.textContent = data.error ?? 'Fehler beim Senden.';
            errEl.classList.remove('hidden');
        }
    } catch(e) {
        errEl.textContent = 'Netzwerkfehler. Bitte erneut versuchen.';
        errEl.classList.remove('hidden');
    } finally {
        btn.disabled = false; btnText.textContent = 'Nachricht senden';
    }
}

/* ── Keyboard & auto-open ─────────────────────────────────── */
document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('lookupHash').addEventListener('keydown', e => {
        if (e.key === 'Enter') lookupTicket();
    });
    document.getElementById('replyText').addEventListener('keydown', e => {
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) sendReply();
    });
    <?php if ($prefilledHash): ?>
    lookupTicket();
    <?php endif; ?>
});
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closeCreateModal();
});
</script>

<?php
$content = ob_get_clean();
if ($turnstileOn) {
    $extraHead = '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit" async defer></script>';
}
require_once __DIR__ . '/../templates/layout.php';
?>
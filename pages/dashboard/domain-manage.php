<?php
/**
 * Domain Management Page
 * Allows users to manage DNS, Nameservers, DNSSEC, and Auth Code
 */

if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$db = getDB();
$orderId = intval($_GET['id'] ?? 0);

if (!$orderId) {
    header('Location: /dashboard/domains');
    exit;
}

// Get domain order - verify ownership
$domainOrder = $db->fetch("
    SELECT do.*, COALESCE(do.tld, dt.tld) as tld
    FROM domain_orders do
    LEFT JOIN domain_tlds dt ON do.tld_id = dt.id
    WHERE do.id = ? AND (do.user_id = ? OR ? = 1)
", [$orderId, $_SESSION['user_id'], isAdmin() ? 1 : 0]);

if (!$domainOrder) {
    header('Location: /dashboard/domains');
    exit;
}

$fullDomain = $domainOrder['domain_name'] . $domainOrder['tld'];
$isActive = $domainOrder['status'] === 'active';

$pageTitle = 'Domain verwalten: ' . $fullDomain . ' - Dohmeyer Systems';
$pageDescription = 'Verwalten Sie DNS, Nameserver und DNSSEC für ' . $fullDomain;

ob_start();
?>

<div class="min-h-screen bg-gray-50 py-8">
    <div class="max-w-6xl mx-auto px-4">
        <!-- Header -->
        <div class="mb-8">
            <a href="/dashboard/domains" class="text-blue-600 hover:text-blue-700 flex items-center mb-4">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                Zurück zu meinen Domains
            </a>
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-3xl font-bold text-gray-900"><?= htmlspecialchars($fullDomain) ?></h1>
                    <p class="text-gray-600">Domain-Verwaltung</p>
                </div>
                <span class="px-4 py-2 rounded-full text-sm font-semibold <?= $isActive ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700' ?>">
                    <?= $isActive ? 'Aktiv' : ucfirst($domainOrder['status']) ?>
                </span>
            </div>
        </div>

        <?php if (!$isActive): ?>
            <div class="bg-yellow-50 border border-yellow-200 rounded-xl p-6 mb-8">
                <div class="flex items-center">
                    <svg class="w-6 h-6 text-yellow-600 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                    <p class="text-yellow-800">Diese Domain ist noch nicht aktiv. Die Verwaltungsfunktionen sind erst nach erfolgreicher Registrierung verfügbar.</p>
                </div>
            </div>
        <?php else: ?>
            <!-- Tabs -->
            <div class="bg-white rounded-xl shadow-lg overflow-hidden">
                <div class="border-b border-gray-200">
                    <nav class="flex -mb-px">
                        <button onclick="showTab('dns')" id="tab-dns" class="tab-btn px-6 py-4 text-sm font-medium border-b-2 border-blue-500 text-blue-600">
                            <i class="fas fa-server mr-2"></i>DNS Zone
                        </button>
                        <button onclick="showTab('nameservers')" id="tab-nameservers" class="tab-btn px-6 py-4 text-sm font-medium border-b-2 border-transparent text-gray-500 hover:text-gray-700">
                            <i class="fas fa-network-wired mr-2"></i>Nameserver
                        </button>
                        <button onclick="showTab('dnssec')" id="tab-dnssec" class="tab-btn px-6 py-4 text-sm font-medium border-b-2 border-transparent text-gray-500 hover:text-gray-700">
                            <i class="fas fa-shield-alt mr-2"></i>DNSSEC
                        </button>
                        <button onclick="showTab('authcode')" id="tab-authcode" class="tab-btn px-6 py-4 text-sm font-medium border-b-2 border-transparent text-gray-500 hover:text-gray-700">
                            <i class="fas fa-key mr-2"></i>Auth-Code
                        </button>
                    </nav>
                </div>

                <!-- DNS Zone Tab -->
                <div id="content-dns" class="tab-content p-6">
                    <div class="flex items-center justify-between mb-6">
                        <h2 class="text-xl font-bold text-gray-900">DNS Einträge</h2>
                        <div class="flex gap-2">
                            <button onclick="openEasyDnsModal()" class="px-4 py-2 bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 font-semibold">
                                <i class="fas fa-magic mr-2"></i>Easy DNS
                            </button>
                            <button onclick="openDnsModal()" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-semibold">
                                <i class="fas fa-plus mr-2"></i>Eintrag hinzufügen
                            </button>
                        </div>
                    </div>

                    <div id="dns-loading" class="text-center py-8">
                        <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600 mx-auto"></div>
                        <p class="text-gray-500 mt-2">Lade DNS Einträge...</p>
                    </div>

                    <div id="dns-error" class="hidden bg-red-50 border border-red-200 rounded-lg p-4 mb-4">
                        <p class="text-red-700" id="dns-error-text"></p>
                    </div>

                    <div id="dns-table" class="hidden overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Typ</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Name</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Inhalt</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">TTL</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Prio</th>
                                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Aktionen</th>
                                </tr>
                            </thead>
                            <tbody id="dns-records" class="bg-white divide-y divide-gray-200">
                            </tbody>
                        </table>
                    </div>

                    <div id="dns-empty" class="hidden text-center py-8 text-gray-500">
                        <i class="fas fa-server text-4xl mb-4"></i>
                        <p>Keine DNS Einträge vorhanden.</p>
                    </div>
                </div>

                <!-- Nameservers Tab -->
                <div id="content-nameservers" class="tab-content p-6 hidden">
                    <h2 class="text-xl font-bold text-gray-900 mb-6">Nameserver</h2>

                    <div id="ns-loading" class="text-center py-8">
                        <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600 mx-auto"></div>
                        <p class="text-gray-500 mt-2">Lade Nameserver...</p>
                    </div>

                    <div id="ns-content" class="hidden">
                        <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-6">
                            <p class="text-blue-800 text-sm">
                                <i class="fas fa-info-circle mr-2"></i>
                                Änderungen an Nameservern können bis zu 48 Stunden dauern, bis sie weltweit übernommen werden.
                            </p>
                        </div>

                        <div id="ns-list" class="space-y-3 mb-6">
                            <!-- Nameserver inputs will be added here -->
                        </div>

                        <div class="flex gap-3">
                            <button onclick="addNameserverInput()" class="px-4 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300">
                                <i class="fas fa-plus mr-2"></i>Nameserver hinzufügen
                            </button>
                            <button onclick="saveNameservers()" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-semibold">
                                <i class="fas fa-save mr-2"></i>Speichern
                            </button>
                            <button onclick="resetToDefaultNs()" class="px-4 py-2 bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200">
                                Standard-NS
                            </button>
                        </div>
                    </div>
                </div>

                <!-- DNSSEC Tab -->
                <div id="content-dnssec" class="tab-content p-6 hidden">
                    <h2 class="text-xl font-bold text-gray-900 mb-6">DNSSEC</h2>

                    <div id="dnssec-loading" class="text-center py-8">
                        <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600 mx-auto"></div>
                        <p class="text-gray-500 mt-2">Lade DNSSEC Status...</p>
                    </div>

                    <div id="dnssec-content" class="hidden">
                        <div class="bg-gray-50 rounded-xl p-6 mb-6">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h3 class="font-semibold text-gray-900">DNSSEC Status</h3>
                                    <p class="text-gray-600 text-sm mt-1">Domain Name System Security Extensions</p>
                                </div>
                                <div id="dnssec-status">
                                    <!-- Status will be loaded here -->
                                </div>
                            </div>
                        </div>

                        <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-6">
                            <p class="text-blue-800 text-sm">
                                <i class="fas fa-shield-alt mr-2"></i>
                                DNSSEC schützt Ihre Domain vor DNS-Spoofing und Cache-Poisoning Angriffen.
                            </p>
                        </div>

                        <div id="dnssec-details" class="hidden">
                            <!-- DNSSEC details will be shown here -->
                        </div>
                    </div>
                </div>

                <!-- Auth Code Tab -->
                <div id="content-authcode" class="tab-content p-6 hidden">
                    <h2 class="text-xl font-bold text-gray-900 mb-6">Auth-Code (EPP-Code)</h2>

                    <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4 mb-6">
                        <p class="text-yellow-800 text-sm">
                            <i class="fas fa-exclamation-triangle mr-2"></i>
                            Der Auth-Code wird benötigt, um Ihre Domain zu einem anderen Anbieter zu transferieren.
                            Geben Sie diesen Code niemals an unbefugte Personen weiter!
                        </p>
                    </div>

                    <div id="authcode-container" class="bg-gray-50 rounded-xl p-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="font-semibold text-gray-900">Auth-Code abrufen</h3>
                                <p class="text-gray-600 text-sm mt-1">Klicken Sie auf den Button, um Ihren Auth-Code anzuzeigen.</p>
                            </div>
                            <button onclick="loadAuthCode()" id="authcode-btn" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-semibold">
                                <i class="fas fa-key mr-2"></i>Code abrufen
                            </button>
                        </div>

                        <div id="authcode-display" class="hidden mt-6">
                            <label class="block text-sm font-medium text-gray-700 mb-2">Ihr Auth-Code:</label>
                            <div class="flex items-center gap-3">
                                <input type="text" id="authcode-value" readonly
                                       class="flex-1 px-4 py-3 bg-white border-2 border-gray-300 rounded-lg font-mono text-lg">
                                <button onclick="copyAuthCode()" class="px-4 py-3 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300">
                                    <i class="fas fa-copy"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Easy DNS Modal -->
<div id="easyDnsModal" class="hidden fixed inset-0 bg-black bg-opacity-70 z-50 flex items-center justify-center p-4">
    <div class="bg-gray-900 rounded-2xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
        <div class="p-6 border-b border-gray-700 flex items-center justify-between">
            <h3 class="text-xl font-bold text-white flex items-center">
                <i class="fas fa-magic text-emerald-400 mr-3"></i>Easy DNS
            </h3>
            <button onclick="closeEasyDnsModal()" class="text-gray-400 hover:text-white">
                <i class="fas fa-times text-2xl"></i>
            </button>
        </div>

        <!-- Service Selection -->
        <div id="easyDnsServices" class="p-6">
            <p class="text-gray-400 mb-6">Wählen Sie den Dienst, den Sie einrichten möchten:</p>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <!-- Minecraft Server -->
                <button onclick="showEasyDnsForm('minecraft')" class="flex items-center p-4 bg-gray-800 rounded-xl hover:bg-gray-700 transition-colors text-left group">
                    <div class="w-12 h-12 bg-green-600 rounded-lg flex items-center justify-center mr-4">
                        <i class="fas fa-cube text-white text-xl"></i>
                    </div>
                    <div>
                        <h4 class="font-semibold text-white group-hover:text-green-400">Minecraft Server</h4>
                        <p class="text-gray-400 text-sm">SRV Eintrag für Minecraft</p>
                    </div>
                </button>

                <!-- Website -->
                <button onclick="showEasyDnsForm('website')" class="flex items-center p-4 bg-gray-800 rounded-xl hover:bg-gray-700 transition-colors text-left group">
                    <div class="w-12 h-12 bg-blue-600 rounded-lg flex items-center justify-center mr-4">
                        <i class="fas fa-globe text-white text-xl"></i>
                    </div>
                    <div>
                        <h4 class="font-semibold text-white group-hover:text-blue-400">Website verknüpfen</h4>
                        <p class="text-gray-400 text-sm">A Eintrag für Webserver</p>
                    </div>
                </button>

                <!-- FiveM Server -->
                <button onclick="showEasyDnsForm('fivem')" class="flex items-center p-4 bg-gray-800 rounded-xl hover:bg-gray-700 transition-colors text-left group">
                    <div class="w-12 h-12 bg-orange-600 rounded-lg flex items-center justify-center mr-4">
                        <i class="fas fa-car text-white text-xl"></i>
                    </div>
                    <div>
                        <h4 class="font-semibold text-white group-hover:text-orange-400">FiveM Server</h4>
                        <p class="text-gray-400 text-sm">SRV Eintrag für FiveM</p>
                    </div>
                </button>

                <!-- Email Server -->
                <button onclick="showEasyDnsForm('email')" class="flex items-center p-4 bg-gray-800 rounded-xl hover:bg-gray-700 transition-colors text-left group">
                    <div class="w-12 h-12 bg-red-600 rounded-lg flex items-center justify-center mr-4">
                        <i class="fas fa-envelope text-white text-xl"></i>
                    </div>
                    <div>
                        <h4 class="font-semibold text-white group-hover:text-red-400">E-Mail Server</h4>
                        <p class="text-gray-400 text-sm">MX Eintrag für E-Mails</p>
                    </div>
                </button>

                <!-- TeamSpeak Server -->
                <button onclick="showEasyDnsForm('teamspeak')" class="flex items-center p-4 bg-gray-800 rounded-xl hover:bg-gray-700 transition-colors text-left group">
                    <div class="w-12 h-12 bg-purple-600 rounded-lg flex items-center justify-center mr-4">
                        <i class="fas fa-headset text-white text-xl"></i>
                    </div>
                    <div>
                        <h4 class="font-semibold text-white group-hover:text-purple-400">TeamSpeak Server</h4>
                        <p class="text-gray-400 text-sm">SRV Eintrag für TeamSpeak</p>
                    </div>
                </button>

                <!-- Subdomain -->
                <button onclick="showEasyDnsForm('subdomain')" class="flex items-center p-4 bg-gray-800 rounded-xl hover:bg-gray-700 transition-colors text-left group">
                    <div class="w-12 h-12 bg-cyan-600 rounded-lg flex items-center justify-center mr-4">
                        <i class="fas fa-link text-white text-xl"></i>
                    </div>
                    <div>
                        <h4 class="font-semibold text-white group-hover:text-cyan-400">Subdomain weiterleiten</h4>
                        <p class="text-gray-400 text-sm">CNAME für Subdomain</p>
                    </div>
                </button>
            </div>
        </div>

        <!-- Minecraft Form -->
        <div id="easyDnsForm-minecraft" class="hidden p-6">
            <button onclick="showEasyDnsServices()" class="text-gray-400 hover:text-white mb-4 flex items-center">
                <i class="fas fa-arrow-left mr-2"></i>Zurück
            </button>
            <div class="flex items-center mb-6">
                <div class="w-12 h-12 bg-green-600 rounded-lg flex items-center justify-center mr-4">
                    <i class="fas fa-cube text-white text-xl"></i>
                </div>
                <div>
                    <h4 class="font-semibold text-white text-lg">Minecraft Server</h4>
                    <p class="text-gray-400 text-sm">Erstellt einen SRV Eintrag für Ihren Minecraft Server</p>
                </div>
            </div>
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">Server IP-Adresse *</label>
                    <input type="text" id="easy-minecraft-ip" placeholder="z. B. 192.168.1.100"
                           class="w-full bg-gray-800 border-2 border-gray-700 rounded-lg px-4 py-3 text-white focus:border-green-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">Port</label>
                    <input type="number" id="easy-minecraft-port" value="25565" min="1" max="65535"
                           class="w-full bg-gray-800 border-2 border-gray-700 rounded-lg px-4 py-3 text-white focus:border-green-500 focus:outline-none">
                </div>
                <button onclick="createEasyDns('minecraft')" class="w-full py-3 bg-green-600 text-white rounded-lg font-semibold hover:bg-green-700">
                    <i class="fas fa-plus mr-2"></i>Eintrag erstellen
                </button>
            </div>
        </div>

        <!-- Website Form -->
        <div id="easyDnsForm-website" class="hidden p-6">
            <button onclick="showEasyDnsServices()" class="text-gray-400 hover:text-white mb-4 flex items-center">
                <i class="fas fa-arrow-left mr-2"></i>Zurück
            </button>
            <div class="flex items-center mb-6">
                <div class="w-12 h-12 bg-blue-600 rounded-lg flex items-center justify-center mr-4">
                    <i class="fas fa-globe text-white text-xl"></i>
                </div>
                <div>
                    <h4 class="font-semibold text-white text-lg">Website verknüpfen</h4>
                    <p class="text-gray-400 text-sm">Erstellt einen A Eintrag für Ihre Website</p>
                </div>
            </div>
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">Server IP-Adresse *</label>
                    <input type="text" id="easy-website-ip" placeholder="z. B. 192.168.1.100"
                           class="w-full bg-gray-800 border-2 border-gray-700 rounded-lg px-4 py-3 text-white focus:border-blue-500 focus:outline-none">
                </div>
                <button onclick="createEasyDns('website')" class="w-full py-3 bg-blue-600 text-white rounded-lg font-semibold hover:bg-blue-700">
                    <i class="fas fa-plus mr-2"></i>Eintrag erstellen
                </button>
            </div>
        </div>

        <!-- FiveM Form -->
        <div id="easyDnsForm-fivem" class="hidden p-6">
            <button onclick="showEasyDnsServices()" class="text-gray-400 hover:text-white mb-4 flex items-center">
                <i class="fas fa-arrow-left mr-2"></i>Zurück
            </button>
            <div class="flex items-center mb-6">
                <div class="w-12 h-12 bg-orange-600 rounded-lg flex items-center justify-center mr-4">
                    <i class="fas fa-car text-white text-xl"></i>
                </div>
                <div>
                    <h4 class="font-semibold text-white text-lg">FiveM Server</h4>
                    <p class="text-gray-400 text-sm">Erstellt einen SRV Eintrag für Ihren FiveM Server</p>
                </div>
            </div>
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">Server IP-Adresse *</label>
                    <input type="text" id="easy-fivem-ip" placeholder="z. B. 192.168.1.100"
                           class="w-full bg-gray-800 border-2 border-gray-700 rounded-lg px-4 py-3 text-white focus:border-orange-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">Port</label>
                    <input type="number" id="easy-fivem-port" value="30120" min="1" max="65535"
                           class="w-full bg-gray-800 border-2 border-gray-700 rounded-lg px-4 py-3 text-white focus:border-orange-500 focus:outline-none">
                </div>
                <button onclick="createEasyDns('fivem')" class="w-full py-3 bg-orange-600 text-white rounded-lg font-semibold hover:bg-orange-700">
                    <i class="fas fa-plus mr-2"></i>Eintrag erstellen
                </button>
            </div>
        </div>

        <!-- Email Form -->
        <div id="easyDnsForm-email" class="hidden p-6">
            <button onclick="showEasyDnsServices()" class="text-gray-400 hover:text-white mb-4 flex items-center">
                <i class="fas fa-arrow-left mr-2"></i>Zurück
            </button>
            <div class="flex items-center mb-6">
                <div class="w-12 h-12 bg-red-600 rounded-lg flex items-center justify-center mr-4">
                    <i class="fas fa-envelope text-white text-xl"></i>
                </div>
                <div>
                    <h4 class="font-semibold text-white text-lg">E-Mail Server</h4>
                    <p class="text-gray-400 text-sm">Erstellt einen MX Eintrag für E-Mails</p>
                </div>
            </div>
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">Mail Server *</label>
                    <input type="text" id="easy-email-server" placeholder="z. B. mail.example.com"
                           class="w-full bg-gray-800 border-2 border-gray-700 rounded-lg px-4 py-3 text-white focus:border-red-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">Priorität</label>
                    <input type="number" id="easy-email-priority" value="10" min="0" max="65535"
                           class="w-full bg-gray-800 border-2 border-gray-700 rounded-lg px-4 py-3 text-white focus:border-red-500 focus:outline-none">
                </div>
                <button onclick="createEasyDns('email')" class="w-full py-3 bg-red-600 text-white rounded-lg font-semibold hover:bg-red-700">
                    <i class="fas fa-plus mr-2"></i>Eintrag erstellen
                </button>
            </div>
        </div>

        <!-- TeamSpeak Form -->
        <div id="easyDnsForm-teamspeak" class="hidden p-6">
            <button onclick="showEasyDnsServices()" class="text-gray-400 hover:text-white mb-4 flex items-center">
                <i class="fas fa-arrow-left mr-2"></i>Zurück
            </button>
            <div class="flex items-center mb-6">
                <div class="w-12 h-12 bg-purple-600 rounded-lg flex items-center justify-center mr-4">
                    <i class="fas fa-headset text-white text-xl"></i>
                </div>
                <div>
                    <h4 class="font-semibold text-white text-lg">TeamSpeak Server</h4>
                    <p class="text-gray-400 text-sm">Erstellt einen SRV Eintrag für TeamSpeak 3</p>
                </div>
            </div>
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">Server IP-Adresse *</label>
                    <input type="text" id="easy-teamspeak-ip" placeholder="z. B. 192.168.1.100"
                           class="w-full bg-gray-800 border-2 border-gray-700 rounded-lg px-4 py-3 text-white focus:border-purple-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">Port</label>
                    <input type="number" id="easy-teamspeak-port" value="9987" min="1" max="65535"
                           class="w-full bg-gray-800 border-2 border-gray-700 rounded-lg px-4 py-3 text-white focus:border-purple-500 focus:outline-none">
                </div>
                <button onclick="createEasyDns('teamspeak')" class="w-full py-3 bg-purple-600 text-white rounded-lg font-semibold hover:bg-purple-700">
                    <i class="fas fa-plus mr-2"></i>Eintrag erstellen
                </button>
            </div>
        </div>

        <!-- Subdomain Form -->
        <div id="easyDnsForm-subdomain" class="hidden p-6">
            <button onclick="showEasyDnsServices()" class="text-gray-400 hover:text-white mb-4 flex items-center">
                <i class="fas fa-arrow-left mr-2"></i>Zurück
            </button>
            <div class="flex items-center mb-6">
                <div class="w-12 h-12 bg-cyan-600 rounded-lg flex items-center justify-center mr-4">
                    <i class="fas fa-link text-white text-xl"></i>
                </div>
                <div>
                    <h4 class="font-semibold text-white text-lg">Subdomain weiterleiten</h4>
                    <p class="text-gray-400 text-sm">Erstellt einen CNAME Eintrag für eine Subdomain</p>
                </div>
            </div>
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">Subdomain *</label>
                    <div class="flex items-center">
                        <input type="text" id="easy-subdomain-name" placeholder="z. B. www"
                               class="flex-1 bg-gray-800 border-2 border-gray-700 rounded-l-lg px-4 py-3 text-white focus:border-cyan-500 focus:outline-none">
                        <span class="bg-gray-700 border-2 border-l-0 border-gray-700 rounded-r-lg px-4 py-3 text-gray-400">
                            .<?= htmlspecialchars($fullDomain) ?>
                        </span>
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-2">Ziel (CNAME) *</label>
                    <input type="text" id="easy-subdomain-target" placeholder="z. B. example.com"
                           class="w-full bg-gray-800 border-2 border-gray-700 rounded-lg px-4 py-3 text-white focus:border-cyan-500 focus:outline-none">
                </div>
                <button onclick="createEasyDns('subdomain')" class="w-full py-3 bg-cyan-600 text-white rounded-lg font-semibold hover:bg-cyan-700">
                    <i class="fas fa-plus mr-2"></i>Eintrag erstellen
                </button>
            </div>
        </div>
    </div>
</div>

<!-- DNS Record Modal -->
<div id="dnsModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full">
        <div class="p-6 border-b border-gray-200 flex items-center justify-between">
            <h3 id="dnsModalTitle" class="text-xl font-bold text-gray-900">DNS Eintrag hinzufügen</h3>
            <button onclick="closeDnsModal()" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times text-2xl"></i>
            </button>
        </div>

        <form id="dnsForm" class="p-6">
            <input type="hidden" id="dns-record-id">

            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Typ *</label>
                    <select id="dns-type" required onchange="updateDnsFields()"
                            class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-blue-500">
                        <option value="A">A (IPv4 Adresse)</option>
                        <option value="AAAA">AAAA (IPv6 Adresse)</option>
                        <option value="CNAME">CNAME (Alias)</option>
                        <option value="MX">MX (Mail Server)</option>
                        <option value="TXT">TXT (Text)</option>
                        <option value="NS">NS (Nameserver)</option>
                        <option value="SRV">SRV (Service)</option>
                        <option value="CAA">CAA (Certificate Authority)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Name</label>
                    <div class="flex items-center">
                        <input type="text" id="dns-name" placeholder="@"
                               class="flex-1 border-2 border-gray-300 rounded-l-lg px-4 py-3 focus:border-blue-500">
                        <span class="bg-gray-100 border-2 border-l-0 border-gray-300 rounded-r-lg px-4 py-3 text-gray-500">
                            .<?= htmlspecialchars($fullDomain) ?>
                        </span>
                    </div>
                    <p class="text-xs text-gray-500 mt-1">Leer oder @ für die Hauptdomain</p>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Inhalt *</label>
                    <input type="text" id="dns-content" required placeholder="z. B. 192.168.1.1"
                           class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-blue-500">
                </div>

                <div id="dns-priority-field" class="hidden">
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Priorität</label>
                    <input type="number" id="dns-priority" value="10" min="0" max="65535"
                           class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-blue-500">
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">TTL (Sekunden)</label>
                    <select id="dns-ttl" class="w-full border-2 border-gray-300 rounded-lg px-4 py-3 focus:border-blue-500">
                        <option value="300">5 Minuten</option>
                        <option value="600">10 Minuten</option>
                        <option value="1800">30 Minuten</option>
                        <option value="3600" selected>1 Stunde</option>
                        <option value="14400">4 Stunden</option>
                        <option value="86400">1 Tag</option>
                    </select>
                </div>
            </div>

            <div class="mt-6 flex gap-3">
                <button type="button" onclick="closeDnsModal()"
                        class="flex-1 px-6 py-3 bg-gray-200 text-gray-700 rounded-lg font-semibold hover:bg-gray-300">
                    Abbrechen
                </button>
                <button type="submit"
                        class="flex-1 px-6 py-3 bg-blue-600 text-white rounded-lg font-semibold hover:bg-blue-700">
                    <i class="fas fa-save mr-2"></i>Speichern
                </button>
            </div>
        </form>
    </div>
</div>

<script>
const orderId = <?= $orderId ?>;
const fullDomain = '<?= htmlspecialchars($fullDomain) ?>';
const defaultNameservers = [
    'nameserver01.eu',
    'nameserver02.eu',
    'nameserver03.eu',
    'nameserver04.eu',
    'nameserver05.eu',
    'nameserver06.eu'
];

// Tab handling
function showTab(tab) {
    document.querySelectorAll('.tab-content').forEach(c => c.classList.add('hidden'));
    document.querySelectorAll('.tab-btn').forEach(b => {
        b.classList.remove('border-blue-500', 'text-blue-600');
        b.classList.add('border-transparent', 'text-gray-500');
    });

    document.getElementById('content-' + tab).classList.remove('hidden');
    document.getElementById('tab-' + tab).classList.remove('border-transparent', 'text-gray-500');
    document.getElementById('tab-' + tab).classList.add('border-blue-500', 'text-blue-600');

    // Load data for the tab
    if (tab === 'dns') loadDnsRecords();
    if (tab === 'nameservers') loadNameservers();
    if (tab === 'dnssec') loadDnssec();
}

// API call helper
async function apiCall(action, data = {}) {
    const response = await fetch('/api/domain-manage.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action, order_id: orderId, ...data })
    });
    return await response.json();
}

// DNS Records
async function loadDnsRecords() {
    document.getElementById('dns-loading').classList.remove('hidden');
    document.getElementById('dns-table').classList.add('hidden');
    document.getElementById('dns-empty').classList.add('hidden');
    document.getElementById('dns-error').classList.add('hidden');

    try {
        const result = await apiCall('get_dns');

        document.getElementById('dns-loading').classList.add('hidden');

        if (!result.success) {
            document.getElementById('dns-error').classList.remove('hidden');
            const errorText = result.error || 'Fehler beim Laden';
            // Check if endpoint not found - API might not support this feature
            if (errorText.toLowerCase().includes('endpoint not found') || errorText.toLowerCase().includes('not found')) {
                document.getElementById('dns-error-text').textContent = 'DNS-Verwaltung ist für diese Domain nicht über die API verfügbar. Bitte verwalten Sie DNS-Einträge direkt über das Skrime Dashboard.';
            } else {
                document.getElementById('dns-error-text').textContent = errorText;
            }
            return;
        }

        const records = result.records || [];
        if (records.length === 0) {
            document.getElementById('dns-empty').classList.remove('hidden');
            return;
        }

        const tbody = document.getElementById('dns-records');
        tbody.innerHTML = records.map(r => `
            <tr class="hover:bg-gray-50">
                <td class="px-4 py-3"><span class="px-2 py-1 bg-blue-100 text-blue-700 rounded text-xs font-semibold">${r.type}</span></td>
                <td class="px-4 py-3 font-mono text-sm">${r.name || '@'}</td>
                <td class="px-4 py-3 font-mono text-sm max-w-xs truncate" title="${r.content}">${r.content}</td>
                <td class="px-4 py-3 text-sm text-gray-500">${r.ttl}</td>
                <td class="px-4 py-3 text-sm text-gray-500">${r.priority || '-'}</td>
                <td class="px-4 py-3 text-center">
                    <button onclick='editDnsRecord(${JSON.stringify(r)})' class="p-2 text-blue-600 hover:bg-blue-50 rounded">
                        <i class="fas fa-edit"></i>
                    </button>
                    <button onclick="deleteDnsRecord('${r.id}')" class="p-2 text-red-600 hover:bg-red-50 rounded">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            </tr>
        `).join('');

        document.getElementById('dns-table').classList.remove('hidden');
    } catch (error) {
        document.getElementById('dns-loading').classList.add('hidden');
        document.getElementById('dns-error').classList.remove('hidden');
        document.getElementById('dns-error-text').textContent = error.message;
    }
}

function openDnsModal(record = null) {
    document.getElementById('dnsModalTitle').textContent = record ? 'DNS Eintrag bearbeiten' : 'DNS Eintrag hinzufügen';
    document.getElementById('dns-record-id').value = record?.id || '';
    document.getElementById('dns-type').value = record?.type || 'A';
    document.getElementById('dns-name').value = record?.name || '';
    document.getElementById('dns-content').value = record?.content || '';
    document.getElementById('dns-ttl').value = record?.ttl || '3600';
    document.getElementById('dns-priority').value = record?.priority || '10';
    updateDnsFields();
    document.getElementById('dnsModal').classList.remove('hidden');
}

function closeDnsModal() {
    document.getElementById('dnsModal').classList.add('hidden');
}

function editDnsRecord(record) {
    openDnsModal(record);
}

function updateDnsFields() {
    const type = document.getElementById('dns-type').value;
    const priorityField = document.getElementById('dns-priority-field');
    priorityField.classList.toggle('hidden', !['MX', 'SRV'].includes(type));
}

document.getElementById('dnsForm').addEventListener('submit', async function(e) {
    e.preventDefault();

    const recordId = document.getElementById('dns-record-id').value;
    const action = recordId ? 'update_dns' : 'create_dns';

    const data = {
        type: document.getElementById('dns-type').value,
        name: document.getElementById('dns-name').value,
        content: document.getElementById('dns-content').value,
        ttl: parseInt(document.getElementById('dns-ttl').value),
        priority: parseInt(document.getElementById('dns-priority').value)
    };

    if (recordId) data.record_id = recordId;

    try {
        const result = await apiCall(action, data);
        if (result.success) {
            closeDnsModal();
            loadDnsRecords();
            customModal.success('DNS Eintrag erfolgreich gespeichert!');
        } else {
            customModal.error('Fehler: ' + (result.error || 'Unbekannter Fehler'));
        }
    } catch (error) {
        customModal.error('Fehler: ' + error.message);
    }
});

async function deleteDnsRecord(recordId) {
    const confirmed = await customModal.confirm('Möchten Sie diesen DNS Eintrag wirklich löschen?', 'Eintrag löschen');
    if (!confirmed) return;

    try {
        const result = await apiCall('delete_dns', { record_id: recordId });
        if (result.success) {
            loadDnsRecords();
            customModal.success('DNS Eintrag gelöscht!');
        } else {
            customModal.error('Fehler: ' + (result.error || 'Unbekannter Fehler'));
        }
    } catch (error) {
        customModal.error('Fehler: ' + error.message);
    }
}

// Nameservers
let currentNameservers = [];

async function loadNameservers() {
    document.getElementById('ns-loading').classList.remove('hidden');
    document.getElementById('ns-content').classList.add('hidden');

    try {
        const result = await apiCall('get_nameservers');
        document.getElementById('ns-loading').classList.add('hidden');
        document.getElementById('ns-content').classList.remove('hidden');

        currentNameservers = result.nameservers || defaultNameservers;
        renderNameserverInputs();
    } catch (error) {
        document.getElementById('ns-loading').classList.add('hidden');
        customModal.error('Fehler: ' + error.message);
    }
}

function renderNameserverInputs() {
    const container = document.getElementById('ns-list');
    container.innerHTML = currentNameservers.map((ns, i) => `
        <div class="flex items-center gap-3">
            <span class="w-8 text-gray-500 text-sm">NS${i + 1}</span>
            <input type="text" value="${ns}" onchange="currentNameservers[${i}] = this.value"
                   class="flex-1 px-4 py-2 border-2 border-gray-300 rounded-lg focus:border-blue-500">
            ${currentNameservers.length > 2 ? `
                <button onclick="removeNameserver(${i})" class="p-2 text-red-600 hover:bg-red-50 rounded">
                    <i class="fas fa-times"></i>
                </button>
            ` : '<div class="w-10"></div>'}
        </div>
    `).join('');
}

function addNameserverInput() {
    if (currentNameservers.length >= 6) {
        customModal.error('Maximal 6 Nameserver erlaubt');
        return;
    }
    currentNameservers.push('');
    renderNameserverInputs();
}

function removeNameserver(index) {
    if (currentNameservers.length <= 2) {
        customModal.error('Mindestens 2 Nameserver erforderlich');
        return;
    }
    currentNameservers.splice(index, 1);
    renderNameserverInputs();
}

function resetToDefaultNs() {
    currentNameservers = [...defaultNameservers];
    renderNameserverInputs();
}

async function saveNameservers() {
    const nameservers = currentNameservers.filter(ns => ns.trim() !== '');

    if (nameservers.length < 2) {
        customModal.error('Mindestens 2 Nameserver erforderlich');
        return;
    }

    try {
        const result = await apiCall('update_nameservers', { nameservers });
        if (result.success) {
            customModal.success('Nameserver erfolgreich aktualisiert!');
        } else {
            customModal.error('Fehler: ' + (result.error || 'Unbekannter Fehler'));
        }
    } catch (error) {
        customModal.error('Fehler: ' + error.message);
    }
}

// DNSSEC
async function loadDnssec() {
    document.getElementById('dnssec-loading').classList.remove('hidden');
    document.getElementById('dnssec-content').classList.add('hidden');

    try {
        const result = await apiCall('get_dnssec');
        document.getElementById('dnssec-loading').classList.add('hidden');
        document.getElementById('dnssec-content').classList.remove('hidden');

        const isEnabled = result.enabled || false;
        const dnssec = result.dnssec || null;

        document.getElementById('dnssec-status').innerHTML = `
            <div class="flex items-center gap-3">
                <span class="px-3 py-1 rounded-full text-sm font-semibold ${isEnabled ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-700'}">
                    ${isEnabled ? 'Aktiviert' : 'Deaktiviert'}
                </span>
                <button onclick="${isEnabled ? 'disableDnssec()' : 'enableDnssec()'}"
                        class="px-4 py-2 ${isEnabled ? 'bg-red-100 text-red-700 hover:bg-red-200' : 'bg-green-100 text-green-700 hover:bg-green-200'} rounded-lg font-semibold">
                    ${isEnabled ? 'Deaktivieren' : 'Aktivieren'}
                </button>
            </div>
        `;

        // Show DNSSEC details if enabled
        const detailsDiv = document.getElementById('dnssec-details');
        if (isEnabled && dnssec) {
            detailsDiv.classList.remove('hidden');
            detailsDiv.innerHTML = `
                <div class="bg-gray-50 rounded-lg p-4 mt-4">
                    <h4 class="font-semibold text-gray-900 mb-3">DNSSEC Konfiguration</h4>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                        <div>
                            <span class="text-gray-500">Flags:</span>
                            <span class="font-mono ml-2">${dnssec.flags || '-'}</span>
                        </div>
                        <div>
                            <span class="text-gray-500">Algorithmus:</span>
                            <span class="font-mono ml-2">${dnssec.algorithm || '-'}</span>
                        </div>
                        <div class="md:col-span-3">
                            <span class="text-gray-500">Public Key:</span>
                            <div class="font-mono text-xs bg-white p-2 rounded border mt-1 break-all">${dnssec.publicKey || '-'}</div>
                        </div>
                    </div>
                </div>
            `;
        } else {
            detailsDiv.classList.add('hidden');
        }
    } catch (error) {
        document.getElementById('dnssec-loading').classList.add('hidden');
        customModal.error('Fehler: ' + error.message);
    }
}

async function enableDnssec() {
    const confirmed = await customModal.confirm('Möchten Sie DNSSEC für diese Domain aktivieren?', 'DNSSEC aktivieren');
    if (!confirmed) return;

    try {
        const result = await apiCall('enable_dnssec');
        if (result.success) {
            loadDnssec();
            customModal.success('DNSSEC wurde aktiviert!');
        } else {
            customModal.error('Fehler: ' + (result.error || 'Unbekannter Fehler'));
        }
    } catch (error) {
        customModal.error('Fehler: ' + error.message);
    }
}

async function disableDnssec() {
    const confirmed = await customModal.confirm(
        'Möchten Sie DNSSEC wirklich deaktivieren? Dies kann die Sicherheit Ihrer Domain beeinträchtigen.',
        'DNSSEC deaktivieren',
        { confirmText: 'Deaktivieren', cancelText: 'Abbrechen' }
    );
    if (!confirmed) return;

    try {
        const result = await apiCall('disable_dnssec');
        if (result.success) {
            loadDnssec();
            customModal.success('DNSSEC wurde deaktiviert!');
        } else {
            customModal.error('Fehler: ' + (result.error || 'Unbekannter Fehler'));
        }
    } catch (error) {
        customModal.error('Fehler: ' + error.message);
    }
}

// Auth Code
async function loadAuthCode() {
    const btn = document.getElementById('authcode-btn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Lade...';

    try {
        const result = await apiCall('get_authcode');

        if (result.success && result.auth_code) {
            document.getElementById('authcode-value').value = result.auth_code;
            document.getElementById('authcode-display').classList.remove('hidden');
            btn.classList.add('hidden');
        } else {
            customModal.error('Fehler: ' + (result.error || 'Auth-Code konnte nicht abgerufen werden'));
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-key mr-2"></i>Code abrufen';
        }
    } catch (error) {
        customModal.error('Fehler: ' + error.message);
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-key mr-2"></i>Code abrufen';
    }
}

function copyAuthCode() {
    const input = document.getElementById('authcode-value');
    input.select();
    document.execCommand('copy');
    customModal.success('Auth-Code wurde kopiert!');
}

// Easy DNS Modal Functions
function openEasyDnsModal() {
    showEasyDnsServices();
    document.getElementById('easyDnsModal').classList.remove('hidden');
}

function closeEasyDnsModal() {
    document.getElementById('easyDnsModal').classList.add('hidden');
    // Reset all forms
    document.querySelectorAll('[id^="easyDnsForm-"]').forEach(form => form.classList.add('hidden'));
    document.getElementById('easyDnsServices').classList.remove('hidden');
}

function showEasyDnsServices() {
    document.querySelectorAll('[id^="easyDnsForm-"]').forEach(form => form.classList.add('hidden'));
    document.getElementById('easyDnsServices').classList.remove('hidden');
}

function showEasyDnsForm(service) {
    document.getElementById('easyDnsServices').classList.add('hidden');
    document.querySelectorAll('[id^="easyDnsForm-"]').forEach(form => form.classList.add('hidden'));
    document.getElementById('easyDnsForm-' + service).classList.remove('hidden');
}

async function createEasyDns(service) {
    let records = [];
    let validationError = null;

    switch(service) {
        case 'minecraft':
            const mcIp = document.getElementById('easy-minecraft-ip').value.trim();
            const mcPort = parseInt(document.getElementById('easy-minecraft-port').value) || 25565;
            if (!mcIp) {
                validationError = 'Bitte geben Sie die Server IP-Adresse ein.';
                break;
            }
            // Create SRV record for Minecraft
            // SRV format: priority weight port target
            records.push({
                type: 'SRV',
                name: '_minecraft._tcp',
                content: `0 5 ${mcPort} ${mcIp}.`,
                ttl: 3600,
                priority: 0
            });
            // Also create an A record for the root domain pointing to the server
            records.push({
                type: 'A',
                name: '',
                content: mcIp,
                ttl: 3600
            });
            break;

        case 'website':
            const webIp = document.getElementById('easy-website-ip').value.trim();
            if (!webIp) {
                validationError = 'Bitte geben Sie die Server IP-Adresse ein.';
                break;
            }
            // Create A records for @ and www
            records.push({
                type: 'A',
                name: '',
                content: webIp,
                ttl: 3600
            });
            records.push({
                type: 'A',
                name: 'www',
                content: webIp,
                ttl: 3600
            });
            break;

        case 'fivem':
            const fivemIp = document.getElementById('easy-fivem-ip').value.trim();
            const fivemPort = parseInt(document.getElementById('easy-fivem-port').value) || 30120;
            if (!fivemIp) {
                validationError = 'Bitte geben Sie die Server IP-Adresse ein.';
                break;
            }
            // Create SRV record for FiveM
            records.push({
                type: 'SRV',
                name: '_cfx._udp',
                content: `0 5 ${fivemPort} ${fivemIp}.`,
                ttl: 3600,
                priority: 0
            });
            // Also create an A record
            records.push({
                type: 'A',
                name: '',
                content: fivemIp,
                ttl: 3600
            });
            break;

        case 'email':
            const mailServer = document.getElementById('easy-email-server').value.trim();
            const mailPriority = parseInt(document.getElementById('easy-email-priority').value) || 10;
            if (!mailServer) {
                validationError = 'Bitte geben Sie den Mail Server ein.';
                break;
            }
            // Create MX record
            records.push({
                type: 'MX',
                name: '',
                content: mailServer.endsWith('.') ? mailServer : mailServer + '.',
                ttl: 3600,
                priority: mailPriority
            });
            break;

        case 'teamspeak':
            const tsIp = document.getElementById('easy-teamspeak-ip').value.trim();
            const tsPort = parseInt(document.getElementById('easy-teamspeak-port').value) || 9987;
            if (!tsIp) {
                validationError = 'Bitte geben Sie die Server IP-Adresse ein.';
                break;
            }
            // Create SRV record for TeamSpeak 3
            records.push({
                type: 'SRV',
                name: '_ts3._udp',
                content: `0 5 ${tsPort} ${tsIp}.`,
                ttl: 3600,
                priority: 0
            });
            // Also create an A record
            records.push({
                type: 'A',
                name: '',
                content: tsIp,
                ttl: 3600
            });
            break;

        case 'subdomain':
            const subName = document.getElementById('easy-subdomain-name').value.trim();
            const subTarget = document.getElementById('easy-subdomain-target').value.trim();
            if (!subName) {
                validationError = 'Bitte geben Sie die Subdomain ein.';
                break;
            }
            if (!subTarget) {
                validationError = 'Bitte geben Sie das Ziel ein.';
                break;
            }
            // Create CNAME record
            records.push({
                type: 'CNAME',
                name: subName,
                content: subTarget.endsWith('.') ? subTarget : subTarget + '.',
                ttl: 3600
            });
            break;
    }

    if (validationError) {
        customModal.error(validationError);
        return;
    }

    // Create each record
    let successCount = 0;
    let errors = [];

    for (const record of records) {
        try {
            const result = await apiCall('create_dns', record);
            if (result.success) {
                successCount++;
            } else {
                errors.push(result.error || 'Unbekannter Fehler');
            }
        } catch (error) {
            errors.push(error.message);
        }
    }

    if (successCount === records.length) {
        closeEasyDnsModal();
        loadDnsRecords();
        customModal.success(`${successCount} DNS Eintrag${successCount > 1 ? 'e' : ''} erfolgreich erstellt!`);
    } else if (successCount > 0) {
        closeEasyDnsModal();
        loadDnsRecords();
        customModal.error(`${successCount} von ${records.length} Einträgen erstellt. Fehler: ${errors.join(', ')}`);
    } else {
        customModal.error('Fehler beim Erstellen der Einträge: ' + errors.join(', '));
    }
}

// Close modal on outside click
document.getElementById('dnsModal').addEventListener('click', function(e) {
    if (e.target === this) closeDnsModal();
});

document.getElementById('easyDnsModal').addEventListener('click', function(e) {
    if (e.target === this) closeEasyDnsModal();
});

// Load initial data
document.addEventListener('DOMContentLoaded', function() {
    <?php if ($isActive): ?>
    loadDnsRecords();
    <?php endif; ?>
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';
?>
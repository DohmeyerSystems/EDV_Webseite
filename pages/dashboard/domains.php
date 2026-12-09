<?php
if (!isLoggedIn()) {
    header('Location: /login');
    exit;
}

$pageTitle = 'Meine Domains - Dohmeyer Systems';
$pageDescription = 'Verwalten Sie Ihre Domains';

$db = getDB();
$success = '';
$error = '';

// Get user's domain orders - TLD can be in tld column or via tld_id join
$domains = [];
try {
    $domains = $db->fetchAll("
        SELECT do.*, COALESCE(do.tld, dt.tld) as tld
        FROM domain_orders do
        LEFT JOIN domain_tlds dt ON do.tld_id = dt.id
        WHERE do.user_id = ?
        ORDER BY do.created_at DESC
    ", [$_SESSION['user_id']]);
} catch (Exception $e) {
    error_log("Domain query error: " . $e->getMessage());
}

// Calculate statistics
$totalDomains = count($domains);
$activeDomains = count(array_filter($domains, fn($d) => $d['status'] === 'active'));
$pendingDomains = count(array_filter($domains, fn($d) => in_array($d['status'], ['pending', 'processing'])));
$expiringDomains = count(array_filter($domains, fn($d) =>
    $d['status'] === 'active' &&
    !empty($d['expires_at']) &&
    strtotime($d['expires_at']) < strtotime('+30 days')
));

// Status labels and colors
$statusLabels = [
    'pending' => 'Ausstehend',
    'processing' => 'In Bearbeitung',
    'active' => 'Aktiv',
    'expired' => 'Abgelaufen',
    'cancelled' => 'Storniert',
    'transfer_pending' => 'Transfer ausstehend'
];

$statusColors = [
    'pending' => 'bg-yellow-100 text-yellow-800',
    'processing' => 'bg-blue-100 text-blue-800',
    'active' => 'bg-green-100 text-green-800',
    'expired' => 'bg-red-100 text-red-800',
    'cancelled' => 'bg-gray-100 text-gray-800',
    'transfer_pending' => 'bg-purple-100 text-purple-800'
];

$orderTypeLabels = [
    'register' => 'Registrierung',
    'transfer' => 'Transfer',
    'renewal' => 'Verlängerung'
];

ob_start();
?>

<div class="min-h-screen bg-gray-50 py-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <!-- Header -->
        <div class="mb-8 flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-3xl font-bold text-gray-900">Meine Domains</h1>
                <p class="text-gray-600 mt-2">Verwalten Sie Ihre registrierten Domains</p>
            </div>
            <a href="/domains" class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-semibold">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                </svg>
                Neue Domain
            </a>
        </div>

        <!-- Back to Dashboard -->
        <div class="mb-6">
            <a href="/dashboard" class="text-blue-600 hover:text-blue-700 flex items-center">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                Zurück zum Dashboard
            </a>
        </div>

        <?php if ($success): ?>
            <div class="mb-6 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative">
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="mb-6 bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
            <div class="bg-white overflow-hidden shadow rounded-lg">
                <div class="p-5">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-12 h-12 bg-blue-100 rounded-lg flex items-center justify-center">
                                <span class="text-blue-600 text-xl">🌐</span>
                            </div>
                        </div>
                        <div class="ml-5 w-0 flex-1">
                            <dl>
                                <dt class="text-sm font-medium text-gray-500 truncate">Gesamt</dt>
                                <dd class="text-2xl font-bold text-gray-900"><?php echo $totalDomains; ?></dd>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bg-white overflow-hidden shadow rounded-lg">
                <div class="p-5">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-12 h-12 bg-green-100 rounded-lg flex items-center justify-center">
                                <span class="text-green-600 text-xl">✓</span>
                            </div>
                        </div>
                        <div class="ml-5 w-0 flex-1">
                            <dl>
                                <dt class="text-sm font-medium text-gray-500 truncate">Aktiv</dt>
                                <dd class="text-2xl font-bold text-gray-900"><?php echo $activeDomains; ?></dd>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bg-white overflow-hidden shadow rounded-lg">
                <div class="p-5">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-12 h-12 bg-yellow-100 rounded-lg flex items-center justify-center">
                                <span class="text-yellow-600 text-xl">⏳</span>
                            </div>
                        </div>
                        <div class="ml-5 w-0 flex-1">
                            <dl>
                                <dt class="text-sm font-medium text-gray-500 truncate">Ausstehend</dt>
                                <dd class="text-2xl font-bold text-gray-900"><?php echo $pendingDomains; ?></dd>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bg-white overflow-hidden shadow rounded-lg">
                <div class="p-5">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <div class="w-12 h-12 bg-red-100 rounded-lg flex items-center justify-center">
                                <span class="text-red-600 text-xl">⚠</span>
                            </div>
                        </div>
                        <div class="ml-5 w-0 flex-1">
                            <dl>
                                <dt class="text-sm font-medium text-gray-500 truncate">Läuft bald ab</dt>
                                <dd class="text-2xl font-bold text-gray-900"><?php echo $expiringDomains; ?></dd>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Domains List -->
        <?php if (empty($domains)): ?>
            <div class="bg-white rounded-lg shadow p-8 text-center">
                <div class="w-20 h-20 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                    <span class="text-gray-400 text-4xl">🌐</span>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-2">Keine Domains vorhanden</h3>
                <p class="text-gray-500 mb-6">Sie haben noch keine Domains registriert oder transferiert.</p>
                <a href="/domains" class="inline-flex items-center px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-semibold">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    Domain suchen
                </a>
            </div>
        <?php else: ?>
            <div class="bg-white shadow overflow-hidden sm:rounded-lg">
                <div class="px-4 py-5 border-b border-gray-200 sm:px-6">
                    <h3 class="text-lg font-medium text-gray-900">Ihre Domains</h3>
                </div>
                <ul class="divide-y divide-gray-200">
                    <?php foreach ($domains as $domain): ?>
                        <?php
                        $fullDomain = $domain['domain_name'] . $domain['tld'];
                        $statusClass = $statusColors[$domain['status']] ?? 'bg-gray-100 text-gray-800';
                        $statusText = $statusLabels[$domain['status']] ?? ucfirst($domain['status']);
                        $orderTypeText = $orderTypeLabels[$domain['order_type']] ?? ucfirst($domain['order_type']);
                        $isExpiringSoon = $domain['status'] === 'active' &&
                                          !empty($domain['expires_at']) &&
                                          strtotime($domain['expires_at']) < strtotime('+30 days');
                        ?>
                        <li class="px-4 py-5 sm:px-6 hover:bg-gray-50">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center min-w-0 flex-1">
                                    <div class="flex-shrink-0">
                                        <div class="w-12 h-12 bg-gradient-to-br from-blue-500 to-blue-600 rounded-lg flex items-center justify-center text-white font-bold text-lg">
                                            <?php echo strtoupper(substr($domain['tld'], 1, 2)); ?>
                                        </div>
                                    </div>
                                    <div class="ml-4 min-w-0">
                                        <div class="flex items-center gap-2">
                                            <p class="text-lg font-semibold text-gray-900 truncate">
                                                <?php echo htmlspecialchars($fullDomain); ?>
                                            </p>
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                <?php echo $statusText; ?>
                                            </span>
                                            <?php if ($isExpiringSoon): ?>
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-orange-100 text-orange-800">
                                                    ⚠ Läuft bald ab
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="mt-1 flex items-center gap-4 text-sm text-gray-500">
                                            <span><?php echo $orderTypeText; ?></span>
                                            <span>•</span>
                                            <span>Registriert: <?php echo date('d.m.Y', strtotime($domain['created_at'])); ?></span>
                                            <?php if (!empty($domain['expires_at'])): ?>
                                                <span>•</span>
                                                <span>Läuft ab: <?php echo date('d.m.Y', strtotime($domain['expires_at'])); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="ml-4 flex items-center gap-2">
                                    <?php if ($domain['status'] === 'active'): ?>
                                        <a href="/dashboard/domain-manage?id=<?php echo $domain['id']; ?>"
                                           class="px-3 py-2 text-sm font-medium text-white bg-blue-600 rounded-lg hover:bg-blue-700">
                                            Verwalten
                                        </a>
                                        <button onclick="showDomainDetails(<?php echo $domain['id']; ?>)"
                                                class="px-3 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
                                            Details
                                        </button>
                                        <?php if ($isExpiringSoon): ?>
                                            <?php $renewalPrice = floatval($domain['total_amount'] ?? 0) / max(1, intval($domain['years'] ?? 1)); ?>
                                            <button onclick="renewDomain(<?php echo $domain['id']; ?>, '<?php echo htmlspecialchars($fullDomain, ENT_QUOTES); ?>', <?php echo $renewalPrice; ?>)"
                                                    class="px-3 py-2 text-sm font-medium text-white bg-green-600 rounded-lg hover:bg-green-700">
                                                Verlängern
                                            </button>
                                        <?php endif; ?>
                                    <?php elseif ($domain['status'] === 'pending'): ?>
                                        <span class="px-3 py-2 text-sm text-gray-500">
                                            Zahlung ausstehend
                                        </span>
                                    <?php elseif ($domain['status'] === 'processing'): ?>
                                        <span class="px-3 py-2 text-sm text-blue-600">
                                            Wird bearbeitet...
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- Info Section -->
        <div class="mt-8 bg-blue-50 rounded-xl p-6">
            <h3 class="text-lg font-bold text-gray-900 mb-4">Domain-Verwaltung</h3>
            <div class="grid md:grid-cols-3 gap-6">
                <div class="flex items-start">
                    <div class="flex-shrink-0 w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center mr-3">
                        <span class="text-blue-600">🔄</span>
                    </div>
                    <div>
                        <h4 class="font-semibold text-gray-900">Automatische Verlängerung</h4>
                        <p class="text-sm text-gray-600">Ihre Domains werden automatisch verlängert, sofern aktiviert.</p>
                    </div>
                </div>
                <div class="flex items-start">
                    <div class="flex-shrink-0 w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center mr-3">
                        <span class="text-blue-600">🔒</span>
                    </div>
                    <div>
                        <h4 class="font-semibold text-gray-900">Transfer-Schutz</h4>
                        <p class="text-sm text-gray-600">Schützen Sie Ihre Domains vor unbefugten Transfers.</p>
                    </div>
                </div>
                <div class="flex items-start">
                    <div class="flex-shrink-0 w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center mr-3">
                        <span class="text-blue-600">📧</span>
                    </div>
                    <div>
                        <h4 class="font-semibold text-gray-900">E-Mail Erinnerungen</h4>
                        <p class="text-sm text-gray-600">Ich erinnere Sie rechtzeitig vor Ablauf Ihrer Domains.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Domain Details Modal -->
<div id="domainModal" class="hidden fixed inset-0 bg-gray-600 bg-opacity-50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-11/12 md:w-3/4 lg:w-1/2 shadow-lg rounded-xl bg-white">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-xl font-bold text-gray-900">Domain-Details</h3>
            <button onclick="closeDomainModal()" class="text-gray-400 hover:text-gray-600">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
        <div id="domainContent">
            <!-- Content will be loaded here -->
        </div>
    </div>
</div>

<script>
const domainData = <?php echo json_encode($domains); ?>;

function showDomainDetails(domainId) {
    const domain = domainData.find(d => d.id == domainId);
    if (!domain) {
        alert('Domain nicht gefunden');
        return;
    }

    const fullDomain = domain.domain_name + domain.tld;
    const statusLabels = {
        'pending': 'Ausstehend',
        'processing': 'In Bearbeitung',
        'active': 'Aktiv',
        'expired': 'Abgelaufen',
        'cancelled': 'Storniert',
        'transfer_pending': 'Transfer ausstehend'
    };
    const orderTypeLabels = {
        'register': 'Registrierung',
        'transfer': 'Transfer',
        'renewal': 'Verlängerung'
    };

    const content = `
        <div class="space-y-6">
            <!-- Domain Header -->
            <div class="bg-gradient-to-r from-blue-500 to-blue-600 rounded-xl p-6 text-white">
                <div class="text-3xl font-bold mb-2">${fullDomain}</div>
                <div class="text-blue-100">${domain.tld}</div>
            </div>

            <!-- Domain Info Grid -->
            <div class="grid grid-cols-2 gap-4">
                <div class="bg-gray-50 rounded-lg p-4">
                    <p class="text-sm text-gray-500">Status</p>
                    <p class="font-semibold text-gray-900">${statusLabels[domain.status] || domain.status}</p>
                </div>
                <div class="bg-gray-50 rounded-lg p-4">
                    <p class="text-sm text-gray-500">Typ</p>
                    <p class="font-semibold text-gray-900">${orderTypeLabels[domain.order_type] || domain.order_type}</p>
                </div>
                <div class="bg-gray-50 rounded-lg p-4">
                    <p class="text-sm text-gray-500">Registriert am</p>
                    <p class="font-semibold text-gray-900">${formatDate(domain.created_at)}</p>
                </div>
                <div class="bg-gray-50 rounded-lg p-4">
                    <p class="text-sm text-gray-500">Läuft ab am</p>
                    <p class="font-semibold text-gray-900">${domain.expires_at ? formatDate(domain.expires_at) : 'Nicht festgelegt'}</p>
                </div>
                <div class="bg-gray-50 rounded-lg p-4">
                    <p class="text-sm text-gray-500">Laufzeit</p>
                    <p class="font-semibold text-gray-900">${domain.years} Jahr(e)</p>
                </div>
                <div class="bg-gray-50 rounded-lg p-4">
                    <p class="text-sm text-gray-500">Betrag</p>
                    <p class="font-semibold text-gray-900">${parseFloat(domain.total_amount).toFixed(2).replace('.', ',')} €</p>
                </div>
            </div>

            <!-- Actions -->
            <div class="border-t pt-4 flex flex-wrap gap-3 justify-end">
                <button onclick="closeDomainModal()" class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                    Schließen
                </button>
                ${domain.status === 'active' ? `
                    <button onclick="renewDomain(${domain.id}, '${fullDomain}', ${(parseFloat(domain.total_amount) || 0) / Math.max(1, parseInt(domain.years) || 1)})" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                        Verlängern
                    </button>
                ` : ''}
            </div>
        </div>
    `;

    document.getElementById('domainContent').innerHTML = content;
    document.getElementById('domainModal').classList.remove('hidden');
}

function closeDomainModal() {
    document.getElementById('domainModal').classList.add('hidden');
}

function renewDomain(domainId, domainName, price) {
    if (typeof customModal !== 'undefined') {
        customModal.confirm(
            `Möchten Sie die Domain <strong>${domainName}</strong> für <strong>${price.toFixed(2).replace('.', ',')} €</strong> um ein weiteres Jahr verlängern?`,
            'Domain verlängern',
            { confirmText: 'Jetzt verlängern', cancelText: 'Abbrechen' }
        ).then(confirmed => {
            if (confirmed) {
                // TODO: Implement renewal API call
                alert('Verlängerungsfunktion wird bald verfügbar sein.');
            }
        });
    } else {
        if (confirm(`Möchten Sie die Domain ${domainName} für ${price.toFixed(2).replace('.', ',')} € um ein weiteres Jahr verlängern?`)) {
            alert('Verlängerungsfunktion wird bald verfügbar sein.');
        }
    }
}

function formatDate(dateString) {
    if (!dateString) return 'N/A';
    const date = new Date(dateString);
    return date.toLocaleDateString('de-DE');
}

// Close modal when clicking outside
document.getElementById('domainModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeDomainModal();
    }
});

// Close modal with Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeDomainModal();
    }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/dashboard-layout.php';
?>
<?php
$pageTitle = 'Domains - Dohmeyer Systems';
$pageDescription = 'Registrieren Sie Ihre Wunschdomain zu günstigen Preisen. Große Auswahl an Domain-Endungen.';

require_once __DIR__ . '/../includes/SkrimeService.php';

// Suggested TLDs (only these will be shown as quick options)
$suggestedTlds = ['.de', '.com', '.net', '.eu'];

// Pagination settings
$perPage = 12;
$currentPage = max(1, intval($_GET['page'] ?? 1));

// Get filter parameters
$searchQuery = $_GET['search'] ?? '';

// Get prices from Skrime API only
$skrime = new SkrimeService();
$tldMap = [];
$apiAvailable = false;

if ($skrime->isConfigured()) {
    $priceResult = $skrime->getDomainPrices();
    if ($priceResult['success']) {
        $apiAvailable = true;

        // TLD name mappings for display
        $tldNames = [
            '.de' => 'Deutschland',
            '.com' => 'Commercial',
            '.net' => 'Network',
            '.eu' => 'Europa',
            '.org' => 'Organization',
            '.info' => 'Information',
            '.io' => 'Input/Output',
            '.dev' => 'Developer',
            '.app' => 'Application',
            '.at' => 'Österreich',
            '.ch' => 'Schweiz',
            '.nl' => 'Niederlande',
            '.be' => 'Belgien',
            '.fr' => 'Frankreich',
            '.it' => 'Italien',
            '.es' => 'Spanien',
            '.pl' => 'Polen',
            '.uk' => 'Großbritannien',
            '.co.uk' => 'Großbritannien',
            '.me' => 'Montenegro',
            '.biz' => 'Business',
            '.online' => 'Online',
            '.shop' => 'Shop',
            '.store' => 'Store',
            '.blog' => 'Blog',
            '.cloud' => 'Cloud',
            '.tech' => 'Technology',
        ];

        foreach ($priceResult['prices'] as $price) {
            $tld = $price['tld'] ?? null;
            if ($tld) {
                if (!str_starts_with($tld, '.')) {
                    $tld = '.' . $tld;
                }

                $tldMap[$tld] = [
                    'tld' => $tld,
                    'name' => $tldNames[$tld] ?? ucfirst(ltrim($tld, '.')),
                    'description' => '',
                    'price_yearly' => $price['price_register'] ?? 0,
                    'price_transfer' => $price['price_transfer'] ?? 0,
                    'price_renewal' => $price['price_renewal'] ?? 0,
                    'popular' => in_array($tld, $suggestedTlds) ? 1 : 0,
                    'offer' => $price['offer'] ?? false
                ];
            }
        }
    }
}

// Apply search filter to Skrime data if searching
if ($searchQuery && !empty($tldMap)) {
    $searchLower = strtolower($searchQuery);
    $tldMap = array_filter($tldMap, function($item) use ($searchLower) {
        return str_contains(strtolower($item['tld']), $searchLower) ||
               str_contains(strtolower($item['name'] ?? ''), $searchLower);
    });
}

$allTlds = array_values($tldMap);

// Sort: popular first, then by price
usort($allTlds, function($a, $b) {
    if ($a['popular'] != $b['popular']) {
        return $b['popular'] - $a['popular'];
    }
    return $a['price_yearly'] - $b['price_yearly'];
});

// Pagination
$totalTlds = count($allTlds);
$totalPages = max(1, ceil($totalTlds / $perPage));
$currentPage = min($currentPage, $totalPages);
$offset = ($currentPage - 1) * $perPage;
$tlds = array_slice($allTlds, $offset, $perPage);

// Get suggested TLDs for quick selection (from all TLDs, not paginated)
$suggestedTldData = array_filter($allTlds, fn($t) => in_array($t['tld'], $suggestedTlds));
$suggestedTldData = array_values($suggestedTldData);

// If no Skrime data, use fallback prices for suggested TLDs
if (empty($suggestedTldData)) {
    $suggestedTldData = [
        ['tld' => '.de', 'name' => 'Deutschland', 'price_yearly' => 9.99, 'price_transfer' => 9.99, 'popular' => 1],
        ['tld' => '.com', 'name' => 'Commercial', 'price_yearly' => 12.99, 'price_transfer' => 12.99, 'popular' => 1],
        ['tld' => '.net', 'name' => 'Network', 'price_yearly' => 14.99, 'price_transfer' => 14.99, 'popular' => 1],
        ['tld' => '.eu', 'name' => 'Europa', 'price_yearly' => 7.99, 'price_transfer' => 7.99, 'popular' => 1],
    ];
}

// Build TLD prices map for JavaScript
$tldPricesMap = [];
foreach ($allTlds as $t) {
    $tldPricesMap[$t['tld']] = [
        'register' => $t['price_yearly'],
        'transfer' => $t['price_transfer'] ?? $t['price_yearly'],
        'renewal' => $t['price_renewal'] ?? $t['price_yearly']
    ];
}

ob_start();
?>

<style>
.domain-search-box {
    background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 50%, #06b6d4 100%);
}

.tld-card {
    transition: all 0.3s ease;
}

.tld-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 20px 40px rgba(0,0,0,0.15);
}

.popular-badge {
    background: linear-gradient(135deg, #f59e0b 0%, #ef4444 100%);
}

.category-pill {
    transition: all 0.2s ease;
}

.category-pill:hover, .category-pill.active {
    transform: scale(1.05);
}

.price-tag {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
}

.availability-available {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
}

.availability-taken {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
}

.loading-spinner {
    animation: spin 1s linear infinite;
}

@keyframes spin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

.order-type-btn {
    transition: all 0.2s ease;
}

.order-type-btn.active {
    transform: scale(1.02);
}
</style>

<!-- Hero Section with Domain Search -->
<section class="domain-search-box py-16 px-4">
    <div class="max-w-4xl mx-auto text-center">
        <h1 class="text-4xl md:text-5xl font-bold text-white mb-4">
            Finden Sie Ihre perfekte Domain
        </h1>
        <p class="text-xl text-blue-100 mb-8">
            Prüfen Sie die Verfügbarkeit Ihrer Wunschdomain
        </p>

        <!-- Order Type Toggle -->
        <div class="flex justify-center gap-4 mb-6">
            <button type="button" id="btn-register" onclick="setOrderType('register')"
                    class="order-type-btn active px-6 py-3 bg-white text-blue-600 rounded-xl font-bold shadow-lg">
                <i class="fas fa-plus-circle mr-2"></i>
                Neue Domain
            </button>
            <button type="button" id="btn-transfer" onclick="setOrderType('transfer')"
                    class="order-type-btn px-6 py-3 bg-blue-800 bg-opacity-50 text-white rounded-xl font-bold hover:bg-opacity-70">
                <i class="fas fa-exchange-alt mr-2"></i>
                Domain Transfer
            </button>
        </div>

        <!-- Domain Search Form -->
        <form id="domain-search-form" class="bg-white rounded-2xl p-2 shadow-2xl flex flex-col md:flex-row gap-2">
            <div class="flex-1 relative">
                <i class="fas fa-globe absolute left-4 top-1/2 -translate-y-1/2 text-gray-400"></i>
                <input type="text"
                       id="domain-input"
                       placeholder="Domain eingeben (z.B. meinedomain.de)"
                       class="w-full pl-12 pr-4 py-4 text-lg border-0 focus:ring-0 rounded-xl"
                       autocomplete="off">
            </div>
            <button type="submit" id="check-btn" class="px-8 py-4 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-xl font-bold text-lg hover:from-blue-700 hover:to-blue-800 transition-all shadow-lg">
                <i class="fas fa-search mr-2"></i>
                <span id="check-btn-text">Verfügbarkeit prüfen</span>
            </button>
        </form>

        <!-- Transfer Auth Code Input (hidden by default) -->
        <div id="transfer-info" class="hidden mt-4 bg-blue-800 bg-opacity-30 rounded-xl p-4 text-left max-w-2xl mx-auto">
            <p class="text-blue-100 text-sm mb-3">
                <i class="fas fa-info-circle mr-2"></i>
                Für einen Domain-Transfer benötigen Sie den Auth-Code (EPP-Code) von Ihrem aktuellen Provider.
            </p>
            <input type="text" id="auth-code-input" placeholder="Auth-Code eingeben (optional für Prüfung)"
                   class="w-full px-4 py-3 rounded-lg text-gray-900 placeholder-gray-500">
        </div>

        <p class="text-blue-200 text-sm mt-4">
            <i class="fas fa-shield-alt mr-1"></i>
            Sichere Registrierung • Schnelle Aktivierung • 24/7 Support
        </p>
    </div>
</section>

<!-- Domain Search Result -->
<div id="search-result" class="hidden max-w-4xl mx-auto px-4 -mt-8 relative z-10 mb-8">
    <div id="search-result-content" class="bg-white rounded-2xl shadow-2xl p-6">
        <!-- Results will be loaded here -->
    </div>
</div>

<div class="max-w-7xl mx-auto px-4 py-12">
    <!-- Suggested TLDs Section -->
    <section class="mb-16" id="suggested-tlds-section">
        <div class="text-center mb-8">
            <h2 class="text-3xl font-bold text-gray-900 mb-2">
                <i class="fas fa-star text-yellow-500 mr-2"></i>
                Empfohlene Domain-Endungen
            </h2>
            <p class="text-gray-600" id="suggested-tlds-subtitle">Die beliebtesten TLDs für Ihre Online-Präsenz</p>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-6" id="suggested-tlds-grid">
            <?php foreach ($suggestedTldData as $tld): ?>
                <div class="tld-card bg-white rounded-xl shadow-lg p-6 text-center border-2 border-transparent hover:border-blue-500 cursor-pointer suggested-tld-card"
                     id="suggested-<?= htmlspecialchars(ltrim($tld['tld'], '.')) ?>"
                     data-tld="<?= htmlspecialchars($tld['tld']) ?>"
                     data-price="<?= $tld['price_yearly'] ?>"
                     onclick="selectSuggestedTld('<?= htmlspecialchars($tld['tld']) ?>')">
                    <!-- Status indicator (hidden by default) -->
                    <div class="suggested-status hidden mb-2">
                        <span class="status-checking hidden">
                            <i class="fas fa-spinner loading-spinner text-blue-500 text-xl"></i>
                        </span>
                        <span class="status-available hidden">
                            <i class="fas fa-check-circle text-green-500 text-2xl"></i>
                        </span>
                        <span class="status-taken hidden">
                            <i class="fas fa-times-circle text-red-500 text-2xl"></i>
                        </span>
                    </div>
                    <!-- Domain name preview (hidden by default) -->
                    <div class="domain-preview hidden text-sm font-semibold text-gray-700 mb-1"></div>
                    <div class="text-4xl font-bold text-blue-600 mb-2 tld-display"><?= htmlspecialchars($tld['tld']) ?></div>
                    <div class="text-sm text-gray-500 mb-4 tld-name"><?= htmlspecialchars($tld['name']) ?></div>
                    <div class="price-tag text-white font-bold py-2 px-4 rounded-full inline-block">
                        ab <?= number_format($tld['price_yearly'], 2) ?>€<span class="text-xs font-normal">/Jahr</span>
                    </div>
                    <!-- Action button (hidden by default, shown when available) -->
                    <div class="suggested-action hidden mt-4">
                        <button class="action-btn-register hidden px-4 py-2 bg-green-600 text-white rounded-lg font-semibold hover:bg-green-700 text-sm w-full">
                            <i class="fas fa-shopping-cart mr-1"></i> Registrieren
                        </button>
                        <button class="action-btn-transfer hidden px-4 py-2 bg-purple-600 text-white rounded-lg font-semibold hover:bg-purple-700 text-sm w-full">
                            <i class="fas fa-exchange-alt mr-1"></i> Transfer
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- All TLDs Section -->
    <section>
        <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
            <h2 class="text-2xl font-bold text-gray-900">
                <i class="fas fa-list mr-2 text-blue-600"></i>
                Alle verfügbaren Domain-Endungen
                <span class="text-lg font-normal text-gray-500">(<?= $totalTlds ?> TLDs)</span>
            </h2>

            <!-- Search in TLDs -->
            <form method="GET" class="flex gap-2">
                <input type="text" name="search" value="<?= htmlspecialchars($searchQuery) ?>"
                       placeholder="TLD suchen..."
                       class="border-2 border-gray-300 rounded-lg px-4 py-2 focus:border-blue-500 focus:ring-2 focus:ring-blue-200">
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-semibold">
                    <i class="fas fa-search mr-1"></i> Suchen
                </button>
                <?php if ($searchQuery): ?>
                    <a href="/domains" class="px-4 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 font-semibold">
                        <i class="fas fa-times mr-1"></i> Reset
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (!$apiAvailable): ?>
        <!-- API Unavailable Notice -->
        <div class="bg-yellow-50 border border-yellow-200 rounded-xl p-4 mb-6">
            <p class="text-yellow-800">
                <i class="fas fa-exclamation-triangle mr-2"></i>
                Domain-Preise sind derzeit nicht verfügbar. Bitte versuchen Sie es später erneut.
            </p>
        </div>
        <?php endif; ?>

        <!-- TLD Grid -->
        <?php if (empty($tlds)): ?>
            <div class="text-center py-16">
                <div class="w-24 h-24 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-search text-gray-400 text-3xl"></i>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-2">Keine Domain-Endungen gefunden</h3>
                <p class="text-gray-600 mb-4">Versuchen Sie andere Suchkriterien</p>
                <a href="/domains" class="inline-flex items-center px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                    <i class="fas fa-arrow-left mr-2"></i>Alle TLDs anzeigen
                </a>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
                <?php foreach ($tlds as $tld): ?>
                    <div class="tld-card bg-white rounded-xl shadow-lg overflow-hidden border border-gray-100">
                        <div class="p-6">
                            <div class="flex items-start justify-between mb-4">
                                <div>
                                    <div class="text-2xl font-bold text-gray-900"><?= htmlspecialchars($tld['tld']) ?></div>
                                    <div class="text-sm text-gray-500"><?= htmlspecialchars($tld['name'] ?? '') ?></div>
                                </div>
                                <?php if (!empty($tld['popular'])): ?>
                                    <span class="popular-badge text-white text-xs font-bold px-2 py-1 rounded-full">
                                        <i class="fas fa-star mr-1"></i>Beliebt
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($tld['offer'])): ?>
                                    <span class="bg-green-500 text-white text-xs font-bold px-2 py-1 rounded-full">
                                        <i class="fas fa-tag mr-1"></i>Angebot
                                    </span>
                                <?php endif; ?>
                            </div>

                            <?php if (!empty($tld['description'])): ?>
                            <p class="text-gray-600 text-sm mb-4 line-clamp-2">
                                <?= htmlspecialchars($tld['description']) ?>
                            </p>
                            <?php endif; ?>

                            <div class="flex items-end justify-between">
                                <div>
                                    <div class="text-3xl font-bold text-blue-600">
                                        <?= number_format($tld['price_yearly'], 2) ?>€
                                    </div>
                                    <div class="text-sm text-gray-500">pro Jahr</div>
                                </div>
                                <button onclick="searchDomain('<?= htmlspecialchars($tld['tld']) ?>')"
                                        class="px-4 py-2 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg font-semibold hover:from-blue-700 hover:to-blue-800 transition-all shadow-md">
                                    Wählen
                                </button>
                            </div>
                        </div>

                        <!-- Additional pricing info -->
                        <div class="bg-gray-50 px-6 py-3 border-t border-gray-100">
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-500">Transfer:</span>
                                <span class="font-semibold text-gray-700"><?= number_format($tld['price_transfer'] ?? $tld['price_yearly'], 2) ?>€</span>
                            </div>
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-500">Verlängerung:</span>
                                <span class="font-semibold text-gray-700"><?= number_format($tld['price_renewal'] ?? $tld['price_yearly'], 2) ?>€</span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
            <div class="mt-12 flex justify-center">
                <nav class="flex items-center gap-2">
                    <?php if ($currentPage > 1): ?>
                        <a href="?page=<?= $currentPage - 1 ?><?= $searchQuery ? '&search=' . urlencode($searchQuery) : '' ?>"
                           class="px-4 py-2 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 font-semibold text-gray-700">
                            <i class="fas fa-chevron-left mr-1"></i> Zurück
                        </a>
                    <?php endif; ?>

                    <?php
                    $startPage = max(1, $currentPage - 2);
                    $endPage = min($totalPages, $currentPage + 2);
                    ?>

                    <?php if ($startPage > 1): ?>
                        <a href="?page=1<?= $searchQuery ? '&search=' . urlencode($searchQuery) : '' ?>"
                           class="px-4 py-2 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 font-semibold text-gray-700">1</a>
                        <?php if ($startPage > 2): ?>
                            <span class="px-2 text-gray-400">...</span>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                        <a href="?page=<?= $i ?><?= $searchQuery ? '&search=' . urlencode($searchQuery) : '' ?>"
                           class="px-4 py-2 rounded-lg font-semibold <?= $i === $currentPage ? 'bg-blue-600 text-white' : 'bg-white border border-gray-300 hover:bg-gray-50 text-gray-700' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($endPage < $totalPages): ?>
                        <?php if ($endPage < $totalPages - 1): ?>
                            <span class="px-2 text-gray-400">...</span>
                        <?php endif; ?>
                        <a href="?page=<?= $totalPages ?><?= $searchQuery ? '&search=' . urlencode($searchQuery) : '' ?>"
                           class="px-4 py-2 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 font-semibold text-gray-700"><?= $totalPages ?></a>
                    <?php endif; ?>

                    <?php if ($currentPage < $totalPages): ?>
                        <a href="?page=<?= $currentPage + 1 ?><?= $searchQuery ? '&search=' . urlencode($searchQuery) : '' ?>"
                           class="px-4 py-2 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 font-semibold text-gray-700">
                            Weiter <i class="fas fa-chevron-right ml-1"></i>
                        </a>
                    <?php endif; ?>
                </nav>
            </div>
            <p class="text-center text-gray-500 text-sm mt-4">
                Seite <?= $currentPage ?> von <?= $totalPages ?> (<?= $totalTlds ?> Domain-Endungen)
            </p>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <!-- Info Section -->
    <section class="mt-16 bg-gradient-to-r from-blue-50 to-cyan-50 rounded-2xl p-8">
        <div class="grid md:grid-cols-3 gap-8">
            <div class="text-center">
                <div class="w-16 h-16 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-4">
                    <span class="text-blue-600 text-2xl font-bold">⚡</span>
                </div>
                <h3 class="text-lg font-bold text-gray-900 mb-2">Sofortige Aktivierung</h3>
                <p class="text-gray-600 text-sm">Ihre Domain ist innerhalb weniger Minuten nach der Registrierung aktiv</p>
            </div>
            <div class="text-center">
                <div class="w-16 h-16 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
                    <span class="text-green-600 text-2xl font-bold">⇄</span>
                </div>
                <h3 class="text-lg font-bold text-gray-900 mb-2">Einfacher Transfer</h3>
                <p class="text-gray-600 text-sm">Transferieren Sie Ihre bestehende Domain schnell und unkompliziert zu uns</p>
            </div>
            <div class="text-center">
                <div class="w-16 h-16 bg-purple-100 rounded-full flex items-center justify-center mx-auto mb-4">
                    <span class="text-purple-600 text-2xl font-bold">🎧</span>
                </div>
                <h3 class="text-lg font-bold text-gray-900 mb-2">24/7 Support</h3>
                <p class="text-gray-600 text-sm">Unser Support-Team steht Ihnen rund um die Uhr zur Verfügung</p>
            </div>
        </div>
    </section>
</div>

<script>
// TLD prices
const tldPrices = <?= json_encode($tldPricesMap) ?>;
const suggestedTlds = <?= json_encode(array_column($suggestedTldData, 'tld')) ?>;
let orderType = 'register';
let suggestedCheckTimeout = null;
let lastCheckedDomainName = '';

// Check availability for all suggested TLDs
async function checkSuggestedTlds(domainName) {
    if (!domainName || domainName.length < 2) {
        resetSuggestedTlds();
        return;
    }

    // Don't re-check if same domain name
    if (domainName === lastCheckedDomainName) {
        return;
    }
    lastCheckedDomainName = domainName;

    // Update subtitle
    document.getElementById('suggested-tlds-subtitle').innerHTML =
        `Verfügbarkeit für "<strong>${domainName}</strong>" wird geprüft...`;

    // Show checking state for all cards
    document.querySelectorAll('.suggested-tld-card').forEach(card => {
        const tld = card.dataset.tld;
        const statusDiv = card.querySelector('.suggested-status');
        const previewDiv = card.querySelector('.domain-preview');
        const actionDiv = card.querySelector('.suggested-action');

        statusDiv.classList.remove('hidden');
        statusDiv.querySelector('.status-checking').classList.remove('hidden');
        statusDiv.querySelector('.status-available').classList.add('hidden');
        statusDiv.querySelector('.status-taken').classList.add('hidden');

        previewDiv.classList.remove('hidden');
        previewDiv.textContent = domainName + tld;

        actionDiv.classList.add('hidden');

        // Reset card styling
        card.classList.remove('border-green-500', 'border-red-500', 'bg-green-50', 'bg-red-50');
    });

    // Check each TLD
    for (const tld of suggestedTlds) {
        const fullDomain = domainName + tld;
        const cardId = 'suggested-' + tld.replace('.', '');
        const card = document.getElementById(cardId);

        if (!card) continue;

        try {
            const response = await fetch(`/api/domain-check.php?domain=${encodeURIComponent(fullDomain)}`);
            const data = await response.json();

            const statusDiv = card.querySelector('.suggested-status');
            const actionDiv = card.querySelector('.suggested-action');
            const registerBtn = card.querySelector('.action-btn-register');
            const transferBtn = card.querySelector('.action-btn-transfer');
            const price = parseFloat(card.dataset.price);

            statusDiv.querySelector('.status-checking').classList.add('hidden');

            if (data.success) {
                if (data.available) {
                    statusDiv.querySelector('.status-available').classList.remove('hidden');
                    card.classList.add('border-green-500', 'bg-green-50');

                    actionDiv.classList.remove('hidden');
                    registerBtn.classList.remove('hidden');
                    transferBtn.classList.add('hidden');
                    registerBtn.onclick = (e) => {
                        e.stopPropagation();
                        orderDomain(domainName, tld, price, 'register');
                    };
                } else {
                    statusDiv.querySelector('.status-taken').classList.remove('hidden');
                    card.classList.add('border-red-500', 'bg-red-50');

                    actionDiv.classList.remove('hidden');
                    registerBtn.classList.add('hidden');
                    transferBtn.classList.remove('hidden');
                    transferBtn.onclick = (e) => {
                        e.stopPropagation();
                        setOrderType('transfer');
                        document.getElementById('domain-input').value = fullDomain;
                        document.getElementById('domain-input').scrollIntoView({ behavior: 'smooth' });
                    };
                }
            }
        } catch (error) {
            console.error('Error checking ' + fullDomain, error);
            const statusDiv = card.querySelector('.suggested-status');
            statusDiv.querySelector('.status-checking').classList.add('hidden');
        }
    }

    // Update subtitle
    document.getElementById('suggested-tlds-subtitle').innerHTML =
        `Verfügbarkeit für "<strong>${domainName}</strong>"`;
}

function resetSuggestedTlds() {
    lastCheckedDomainName = '';
    document.getElementById('suggested-tlds-subtitle').textContent =
        'Die beliebtesten TLDs für Ihre Online-Präsenz';

    document.querySelectorAll('.suggested-tld-card').forEach(card => {
        const statusDiv = card.querySelector('.suggested-status');
        const previewDiv = card.querySelector('.domain-preview');
        const actionDiv = card.querySelector('.suggested-action');

        statusDiv.classList.add('hidden');
        previewDiv.classList.add('hidden');
        actionDiv.classList.add('hidden');

        card.classList.remove('border-green-500', 'border-red-500', 'bg-green-50', 'bg-red-50');
    });
}

function selectSuggestedTld(tld) {
    const domainInput = document.getElementById('domain-input');
    const currentValue = domainInput.value.trim();

    // Extract domain name without any existing TLD
    let domainName = currentValue.replace(/\.[a-z]+$/i, '');

    if (domainName && domainName.length >= 2) {
        domainInput.value = domainName + tld;
        // Trigger the search form submit
        document.getElementById('domain-search-form').dispatchEvent(new Event('submit'));
    } else {
        domainInput.value = tld;
        domainInput.focus();
        domainInput.setSelectionRange(0, 0);
    }
}

// Listen for input changes to check suggested TLDs
document.addEventListener('DOMContentLoaded', function() {
    const domainInput = document.getElementById('domain-input');

    domainInput.addEventListener('input', function() {
        clearTimeout(suggestedCheckTimeout);

        const value = this.value.trim();
        // Extract just the domain name (without TLD)
        let domainName = value.replace(/\.[a-z]+$/i, '').toLowerCase();
        // Remove any invalid characters
        domainName = domainName.replace(/[^a-z0-9-]/g, '');

        if (domainName.length >= 2) {
            // Debounce: wait 500ms after user stops typing
            suggestedCheckTimeout = setTimeout(() => {
                checkSuggestedTlds(domainName);
            }, 500);
        } else {
            resetSuggestedTlds();
        }
    });
});

function setOrderType(type) {
    orderType = type;
    const btnRegister = document.getElementById('btn-register');
    const btnTransfer = document.getElementById('btn-transfer');
    const transferInfo = document.getElementById('transfer-info');
    const checkBtnText = document.getElementById('check-btn-text');
    const domainInput = document.getElementById('domain-input');

    if (type === 'transfer') {
        btnTransfer.classList.add('active', 'bg-white', 'text-blue-600');
        btnTransfer.classList.remove('bg-blue-800', 'bg-opacity-50', 'text-white');
        btnRegister.classList.remove('active', 'bg-white', 'text-blue-600');
        btnRegister.classList.add('bg-blue-800', 'bg-opacity-50', 'text-white');
        transferInfo.classList.remove('hidden');
        checkBtnText.textContent = 'Transfer prüfen';
        domainInput.placeholder = 'Ihre bestehende Domain (z.B. meinedomain.de)';
    } else {
        btnRegister.classList.add('active', 'bg-white', 'text-blue-600');
        btnRegister.classList.remove('bg-blue-800', 'bg-opacity-50', 'text-white');
        btnTransfer.classList.remove('active', 'bg-white', 'text-blue-600');
        btnTransfer.classList.add('bg-blue-800', 'bg-opacity-50', 'text-white');
        transferInfo.classList.add('hidden');
        checkBtnText.textContent = 'Verfügbarkeit prüfen';
        domainInput.placeholder = 'Domain eingeben (z.B. meinedomain.de)';
    }
}

function searchDomain(tld) {
    const input = document.getElementById('domain-input');
    const currentValue = input.value.trim();

    // Extract domain name without TLD
    let domainName = currentValue.replace(/\.[a-z]+$/i, '');

    if (domainName) {
        input.value = domainName + tld;
    } else {
        input.value = tld;
        input.setSelectionRange(0, 0);
    }

    input.focus();
}

function extractDomainParts(fullDomain) {
    fullDomain = fullDomain.toLowerCase().trim();

    // Remove protocol if present
    fullDomain = fullDomain.replace(/^https?:\/\//, '');
    // Remove www. if present
    fullDomain = fullDomain.replace(/^www\./, '');
    // Remove trailing slash and path
    fullDomain = fullDomain.split('/')[0];

    // Find the TLD
    const parts = fullDomain.split('.');
    if (parts.length < 2) {
        return null;
    }

    // Build TLD (could be multi-part like .co.uk)
    const tld = '.' + parts.slice(-1).join('.');
    const name = parts.slice(0, -1).join('.');

    return { name, tld, full: name + tld };
}

function getPrice(tld, type = 'register') {
    const prices = tldPrices[tld];
    if (prices) {
        return prices[type] || prices.register || 9.99;
    }
    return 9.99; // fallback
}

// Domain search form
document.getElementById('domain-search-form').addEventListener('submit', async function(e) {
    e.preventDefault();

    const domainInput = document.getElementById('domain-input');
    const checkBtn = document.getElementById('check-btn');
    const resultDiv = document.getElementById('search-result');
    const resultContent = document.getElementById('search-result-content');
    const authCode = document.getElementById('auth-code-input')?.value || '';

    const input = domainInput.value.trim();

    if (!input) {
        customModal.error('Bitte geben Sie eine Domain ein');
        return;
    }

    const domainParts = extractDomainParts(input);

    if (!domainParts || !domainParts.name) {
        customModal.error('Bitte geben Sie eine vollständige Domain ein (z.B. meinedomain.de)');
        return;
    }

    const fullDomain = domainParts.full;
    const tld = domainParts.tld;
    const price = getPrice(tld, orderType);
    const isTransfer = orderType === 'transfer';

    // Show loading state
    checkBtn.disabled = true;
    checkBtn.innerHTML = '<i class="fas fa-spinner loading-spinner mr-2"></i>Prüfe...';
    resultDiv.classList.remove('hidden');
    resultContent.innerHTML = `
        <div class="text-center py-8">
            <i class="fas fa-spinner loading-spinner text-blue-600 text-4xl mb-4"></i>
            <p class="text-gray-600">Prüfe ${isTransfer ? 'Transfer für' : 'Verfügbarkeit von'} <strong>${fullDomain}</strong>...</p>
        </div>
    `;

    try {
        const response = await fetch(`/api/domain-check.php?domain=${encodeURIComponent(fullDomain)}`);
        const data = await response.json();

        if (data.success) {
            if (isTransfer) {
                // Transfer: Domain should NOT be available (must be registered elsewhere)
                if (!data.available) {
                    resultContent.innerHTML = `
                        <div class="text-center">
                            <div class="availability-available text-white rounded-xl p-6 mb-6">
                                <i class="fas fa-exchange-alt text-5xl mb-4"></i>
                                <h3 class="text-2xl font-bold mb-2">${fullDomain} kann transferiert werden!</h3>
                                <p class="text-green-100">Transferieren Sie diese Domain zu uns</p>
                            </div>
                            <div class="flex items-center justify-center gap-6 mb-6">
                                <div class="text-center">
                                    <div class="text-3xl font-bold text-gray-900">${price.toFixed(2).replace('.', ',')}€</div>
                                    <div class="text-sm text-gray-500">Transfer + 1 Jahr</div>
                                </div>
                            </div>
                            <div class="bg-yellow-50 rounded-xl p-4 mb-6 text-left max-w-md mx-auto">
                                <p class="text-yellow-800 text-sm">
                                    <i class="fas fa-info-circle mr-2"></i>
                                    <strong>Hinweis:</strong> Für den Transfer benötigen Sie den Auth-Code von Ihrem aktuellen Provider.
                                </p>
                            </div>
                            <div class="flex gap-4 justify-center">
                                ${<?= isLoggedIn() ? 'true' : 'false' ?> ? `
                                    <button onclick="orderDomain('${domainParts.name}', '${tld}', ${price}, 'transfer', '${authCode}')"
                                            class="px-8 py-4 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-xl font-bold text-lg hover:from-green-700 hover:to-green-800 shadow-lg">
                                        <i class="fas fa-exchange-alt mr-2"></i>
                                        Transfer starten
                                    </button>
                                ` : `
                                    <a href="/login?redirect=/domains"
                                       class="px-8 py-4 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-xl font-bold text-lg hover:from-green-700 hover:to-green-800 shadow-lg">
                                        <i class="fas fa-sign-in-alt mr-2"></i>
                                        Anmelden zum Transferieren
                                    </a>
                                `}
                            </div>
                        </div>
                    `;
                } else {
                    resultContent.innerHTML = `
                        <div class="text-center">
                            <div class="availability-taken text-white rounded-xl p-6 mb-6">
                                <i class="fas fa-exclamation-triangle text-5xl mb-4"></i>
                                <h3 class="text-2xl font-bold mb-2">${fullDomain} ist nicht registriert</h3>
                                <p class="text-red-100">Diese Domain kann nicht transferiert werden, da sie verfügbar ist</p>
                            </div>
                            <div class="flex gap-4 justify-center">
                                <button onclick="setOrderType('register'); document.getElementById('domain-search-form').dispatchEvent(new Event('submit'));"
                                        class="px-8 py-4 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-xl font-bold text-lg hover:from-blue-700 hover:to-blue-800 shadow-lg">
                                    <i class="fas fa-plus-circle mr-2"></i>
                                    Stattdessen registrieren
                                </button>
                            </div>
                        </div>
                    `;
                }
            } else {
                // Registration: Domain should be available
                if (data.available) {
                    resultContent.innerHTML = `
                        <div class="text-center">
                            <div class="availability-available text-white rounded-xl p-6 mb-6">
                                <i class="fas fa-check-circle text-5xl mb-4"></i>
                                <h3 class="text-2xl font-bold mb-2">${fullDomain} ist verfügbar!</h3>
                                <p class="text-green-100">Sichern Sie sich diese Domain jetzt</p>
                            </div>
                            <div class="flex items-center justify-center gap-6 mb-6">
                                <div class="text-center">
                                    <div class="text-3xl font-bold text-gray-900">${price.toFixed(2).replace('.', ',')}€</div>
                                    <div class="text-sm text-gray-500">pro Jahr</div>
                                </div>
                            </div>
                            ${data.premium ? '<p class="text-yellow-600 text-sm mb-4"><i class="fas fa-crown mr-1"></i> Premium-Domain</p>' : ''}
                            <div class="flex gap-4 justify-center">
                                ${<?= isLoggedIn() ? 'true' : 'false' ?> ? `
                                    <button onclick="orderDomain('${domainParts.name}', '${tld}', ${price}, 'register')"
                                            class="px-8 py-4 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-xl font-bold text-lg hover:from-green-700 hover:to-green-800 shadow-lg">
                                        <i class="fas fa-shopping-cart mr-2"></i>
                                        Jetzt registrieren
                                    </button>
                                ` : `
                                    <a href="/login?redirect=/domains"
                                       class="px-8 py-4 bg-gradient-to-r from-green-600 to-green-700 text-white rounded-xl font-bold text-lg hover:from-green-700 hover:to-green-800 shadow-lg">
                                        <i class="fas fa-sign-in-alt mr-2"></i>
                                        Anmelden zum Bestellen
                                    </a>
                                `}
                                <button onclick="checkOtherTlds('${domainParts.name}')"
                                        class="px-8 py-4 bg-gray-200 text-gray-700 rounded-xl font-bold text-lg hover:bg-gray-300">
                                    <i class="fas fa-search mr-2"></i>
                                    Andere TLDs
                                </button>
                            </div>
                        </div>
                    `;
                } else {
                    resultContent.innerHTML = `
                        <div class="text-center">
                            <div class="availability-taken text-white rounded-xl p-6 mb-6">
                                <i class="fas fa-times-circle text-5xl mb-4"></i>
                                <h3 class="text-2xl font-bold mb-2">${fullDomain} ist leider vergeben</h3>
                                <p class="text-red-100">Versuchen Sie eine andere Domain oder TLD</p>
                            </div>
                            <div class="flex gap-4 justify-center flex-wrap">
                                <button onclick="checkOtherTlds('${domainParts.name}')"
                                        class="px-8 py-4 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-xl font-bold text-lg hover:from-blue-700 hover:to-blue-800 shadow-lg">
                                    <i class="fas fa-search mr-2"></i>
                                    Andere TLDs prüfen
                                </button>
                                <button onclick="setOrderType('transfer'); document.getElementById('auth-code-input').focus();"
                                        class="px-8 py-4 bg-purple-600 text-white rounded-xl font-bold text-lg hover:bg-purple-700 shadow-lg">
                                    <i class="fas fa-exchange-alt mr-2"></i>
                                    Domain transferieren
                                </button>
                            </div>
                        </div>
                    `;
                }
            }
        } else {
            resultContent.innerHTML = `
                <div class="text-center py-8">
                    <i class="fas fa-exclamation-triangle text-yellow-500 text-4xl mb-4"></i>
                    <p class="text-gray-600">Fehler bei der Prüfung: ${data.error || 'Unbekannter Fehler'}</p>
                    <button onclick="document.getElementById('search-result').classList.add('hidden');"
                            class="mt-4 px-6 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300">
                        Schließen
                    </button>
                </div>
            `;
        }
    } catch (error) {
        console.error('Error:', error);
        resultContent.innerHTML = `
            <div class="text-center py-8">
                <i class="fas fa-exclamation-triangle text-red-500 text-4xl mb-4"></i>
                <p class="text-gray-600">Verbindungsfehler. Bitte versuchen Sie es erneut.</p>
                <button onclick="document.getElementById('search-result').classList.add('hidden');"
                        class="mt-4 px-6 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300">
                    Schließen
                </button>
            </div>
        `;
    } finally {
        checkBtn.disabled = false;
        checkBtn.innerHTML = `<i class="fas fa-search mr-2"></i><span id="check-btn-text">${orderType === 'transfer' ? 'Transfer prüfen' : 'Verfügbarkeit prüfen'}</span>`;
    }
});

async function checkOtherTlds(domainName) {
    const resultContent = document.getElementById('search-result-content');
    const tlds = ['.de', '.com', '.net', '.eu'];

    resultContent.innerHTML = `
        <div class="text-center py-4 mb-4">
            <h3 class="text-xl font-bold text-gray-900 mb-2">Verfügbarkeit für "${domainName}" prüfen</h3>
            <p class="text-gray-600">Prüfe alle empfohlenen TLDs...</p>
        </div>
        <div class="space-y-3" id="multi-check-results">
            ${tlds.map(tld => `
                <div class="flex items-center justify-between p-4 bg-gray-50 rounded-xl" id="check-${tld.replace('.', '')}">
                    <div class="flex items-center gap-3">
                        <i class="fas fa-spinner loading-spinner text-blue-600"></i>
                        <span class="font-semibold">${domainName}${tld}</span>
                    </div>
                    <span class="text-gray-400">Prüfe...</span>
                </div>
            `).join('')}
        </div>
    `;

    for (const tld of tlds) {
        const fullDomain = domainName + tld;
        const elementId = `check-${tld.replace('.', '')}`;
        const element = document.getElementById(elementId);
        const price = getPrice(tld, 'register');

        try {
            const response = await fetch(`/api/domain-check.php?domain=${encodeURIComponent(fullDomain)}`);
            const data = await response.json();

            if (data.success && data.available) {
                element.innerHTML = `
                    <div class="flex items-center gap-3">
                        <i class="fas fa-check-circle text-green-600 text-xl"></i>
                        <span class="font-semibold">${fullDomain}</span>
                        <span class="text-green-600 text-sm">Verfügbar</span>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="font-bold text-gray-900">${price.toFixed(2).replace('.', ',')}€/Jahr</span>
                        <button onclick="orderDomain('${domainName}', '${tld}', ${price}, 'register')"
                                class="px-4 py-2 bg-green-600 text-white rounded-lg font-semibold hover:bg-green-700 text-sm">
                            Registrieren
                        </button>
                    </div>
                `;
                element.classList.remove('bg-gray-50');
                element.classList.add('bg-green-50', 'border', 'border-green-200');
            } else {
                element.innerHTML = `
                    <div class="flex items-center gap-3">
                        <i class="fas fa-times-circle text-red-500 text-xl"></i>
                        <span class="font-semibold text-gray-500">${fullDomain}</span>
                        <span class="text-red-500 text-sm">Vergeben</span>
                    </div>
                    <span class="text-gray-400">${price.toFixed(2).replace('.', ',')}€/Jahr</span>
                `;
                element.classList.remove('bg-gray-50');
                element.classList.add('bg-red-50', 'border', 'border-red-200');
            }
        } catch (error) {
            element.innerHTML = `
                <div class="flex items-center gap-3">
                    <i class="fas fa-exclamation-triangle text-yellow-500 text-xl"></i>
                    <span class="font-semibold text-gray-500">${fullDomain}</span>
                    <span class="text-yellow-500 text-sm">Fehler</span>
                </div>
            `;
        }
    }
}

function orderDomain(domainName, tld, price, type = 'register', authCode = '') {
    <?php if (!isLoggedIn()): ?>
    window.location.href = '/login?redirect=/domains';
    return;
    <?php endif; ?>

    const typeLabel = type === 'transfer' ? 'transferieren' : 'registrieren';
    const priceLabel = type === 'transfer' ? 'Transfer + 1 Jahr' : 'pro Jahr';

    customModal.confirm(
        `Möchten Sie die Domain <strong>${domainName}${tld}</strong> für <strong>${price.toFixed(2).replace('.', ',')}€</strong> (${priceLabel}) ${typeLabel}?`,
        `Domain ${typeLabel}`,
        { confirmText: 'Jetzt bestellen', cancelText: 'Abbrechen' }
    ).then(confirmed => {
        if (confirmed) {
            fetch('/api/domain-order.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    domain_name: domainName,
                    tld: tld,
                    years: 1,
                    order_type: type,
                    auth_code: authCode
                })
            })
            .then(async response => {
                const text = await response.text();
                console.log('API Response:', response.status, text);

                if (!response.ok) {
                    // Try to parse error message from response
                    try {
                        const errorData = JSON.parse(text);
                        throw new Error(errorData.error || `Server-Fehler (${response.status})`);
                    } catch (e) {
                        throw new Error(`Server-Fehler (${response.status}): ${text.substring(0, 200)}`);
                    }
                }

                try {
                    return JSON.parse(text);
                } catch (e) {
                    throw new Error('Ungültige Server-Antwort');
                }
            })
            .then(data => {
                if (data.success) {
                    if (data.redirect) {
                        window.location.href = data.redirect;
                    } else {
                        customModal.success('Domain-Bestellung wurde erstellt!');
                    }
                } else {
                    customModal.error(data.error || 'Fehler bei der Bestellung');
                }
            })
            .catch(error => {
                console.error('Order Error:', error);
                customModal.error(error.message || 'Fehler bei der Bestellung');
            });
        }
    });
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';
?>
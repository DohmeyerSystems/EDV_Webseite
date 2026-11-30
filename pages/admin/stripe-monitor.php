<?php
/**
 * Stripe-Monitor (ersetzt den Mollie-Monitor): die zuletzt empfangenen Webhook-Ereignisse mit ihrem Ergebnis.
 * Fehlgeschlagene Ereignisse stellt Stripe bis zu drei Tage erneut zu; im Stripe-Dashboard unter Entwickler →
 * Webhooks lassen sie sich auch von Hand erneut senden.
 */
requireAuth();
requireRole('admin');

$db = getDB();
$statusFilter = in_array($_GET['status'] ?? '', ['processed', 'failed', 'ignored', 'processing'], true) ? $_GET['status'] : '';

$events = [];
$counts = [];
$tableMissing = false;
try {
    $events = $db->fetchAll(
        "SELECT * FROM stripe_events " . ($statusFilter ? "WHERE status = ? " : '') . "ORDER BY received_at DESC LIMIT 200",
        $statusFilter ? [$statusFilter] : []
    );
    foreach ($db->fetchAll("SELECT status, COUNT(*) AS n FROM stripe_events WHERE received_at > NOW() - INTERVAL 30 DAY GROUP BY status") as $row) {
        $counts[$row['status']] = (int) $row['n'];
    }
} catch (Exception $e) {
    $tableMissing = true;
}

$configured = [
    'Geheimer Schlüssel (STRIPE_SECRET_KEY)'      => defined('STRIPE_SECRET_KEY') && STRIPE_SECRET_KEY !== '',
    'Webhook-Geheimnis (STRIPE_WEBHOOK_SECRET)'   => defined('STRIPE_WEBHOOK_SECRET') && STRIPE_WEBHOOK_SECRET !== '',
    'Livemodus'                                   => defined('STRIPE_SECRET_KEY') && preg_match('/^(sk|rk)_live_/', (string) STRIPE_SECRET_KEY) === 1,
];
$badge = [
    'processed'  => 'bg-green-100 text-green-800',
    'ignored'    => 'bg-gray-100 text-gray-700',
    'failed'     => 'bg-red-100 text-red-800',
    'processing' => 'bg-yellow-100 text-yellow-800',
];

$pageTitle = 'Stripe-Monitor – Admin';
ob_start();
?>
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
    <h1 class="text-2xl font-bold text-gray-900 mb-1">Stripe-Monitor</h1>
    <p class="text-sm text-gray-500 mb-6">Webhook-Ereignisse von Stripe (Endpunkt <code><?= htmlspecialchars(SITE_URL) ?>/api/webhook/stripe.php</code>)</p>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
        <?php foreach ($configured as $label => $ok): ?>
            <div class="bg-white rounded-lg shadow p-4 flex items-center gap-3">
                <i class="fas <?= $ok ? 'fa-check-circle text-green-600' : 'fa-exclamation-triangle text-amber-500' ?>"></i>
                <span class="text-sm text-gray-700"><?= htmlspecialchars($label) ?>: <?= $ok ? 'ja' : 'nein' ?></span>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($tableMissing): ?>
        <div class="bg-amber-50 border border-amber-200 text-amber-800 rounded-lg p-4">
            Die Tabelle <code>stripe_events</code> fehlt. Bitte <code>php scripts/run-stripe-migration.php</code> ausführen.
        </div>
    <?php else: ?>
        <div class="flex flex-wrap gap-2 mb-4 text-sm">
            <a href="/admin/stripe-monitor" class="px-3 py-1 rounded-full <?= $statusFilter === '' ? 'bg-gray-800 text-white' : 'bg-white border' ?>">Alle</a>
            <?php foreach (['processed' => 'Verarbeitet', 'failed' => 'Fehlgeschlagen', 'ignored' => 'Ignoriert', 'processing' => 'In Arbeit'] as $key => $label): ?>
                <a href="/admin/stripe-monitor?status=<?= $key ?>" class="px-3 py-1 rounded-full <?= $statusFilter === $key ? 'bg-gray-800 text-white' : 'bg-white border' ?>">
                    <?= $label ?> (30 Tage: <?= $counts[$key] ?? 0 ?>)
                </a>
            <?php endforeach; ?>
        </div>

        <div class="bg-white rounded-lg shadow overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Empfangen</th>
                        <th class="px-4 py-3 text-left">Ereignis</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Ergebnis</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                <?php if (!$events): ?>
                    <tr><td colspan="4" class="px-4 py-6 text-center text-gray-400">Noch keine Ereignisse</td></tr>
                <?php endif; ?>
                <?php foreach ($events as $ev): ?>
                    <tr>
                        <td class="px-4 py-3 whitespace-nowrap text-gray-500"><?= date('d.m.Y H:i:s', strtotime($ev['received_at'])) ?></td>
                        <td class="px-4 py-3">
                            <div class="font-mono text-gray-900"><?= htmlspecialchars($ev['type']) ?></div>
                            <div class="font-mono text-xs text-gray-400"><?= htmlspecialchars($ev['id']) ?><?= $ev['livemode'] ? '' : ' · Testmodus' ?></div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-xs font-medium <?= $badge[$ev['status']] ?? 'bg-gray-100' ?>"><?= htmlspecialchars($ev['status']) ?></span>
                            <?php if ((int) $ev['attempts'] > 0): ?><div class="text-xs text-gray-400 mt-1"><?= (int) $ev['attempts'] ?> Wiederholung(en)</div><?php endif; ?>
                        </td>
                        <td class="px-4 py-3 text-gray-700">
                            <?= htmlspecialchars((string) $ev['result']) ?>
                            <?php if ($ev['error']): ?><div class="text-red-600"><?= htmlspecialchars($ev['error']) ?></div><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';

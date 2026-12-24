<?php
/**
 * Unterschriebenen Vertrag oder Prüfprotokoll herunterladen (includes/contract-documents.php).
 * Nur der Kunde, dem der Vertrag gehört, oder ein Admin. Die Dateien liegen unter uploads/contracts, gesperrt für
 * direkte Aufrufe.
 */
requireAuth();
require_once __DIR__ . '/../../includes/contract-documents.php';

contractDocsEnsureTable();
$user = getCurrentUser();
$doc = getDB()->fetch("SELECT * FROM contract_documents WHERE id = ?", [(int) ($_GET['id'] ?? 0)]);
$isAdmin = ($_SESSION['user_role'] ?? '') === 'admin';
$which = ($_GET['art'] ?? '') === 'protokoll' ? 'protokoll' : 'vertrag';
$path = $doc && ($isAdmin || $doc['user_id'] === (string) $user['id']) ? contractDocFile($doc, $which) : null;

if (!$path) {
    http_response_code(404);
    $pageTitle = 'Datei nicht gefunden';
    $content = '<div class="ds-card p-8"><h1 class="font-display text-2xl font-bold mb-2">Datei nicht gefunden</h1>'
        . '<p style="color:var(--ds-muted)">Diesen Vertrag gibt es nicht, oder er gehört zu einem anderen Konto.</p>'
        . '<a href="/dashboard/vertraege" class="ds-btn ds-btn--navy mt-5">Zu den Verträgen</a></div>';
    include __DIR__ . '/../../templates/dashboard-layout.php';
    return;
}

$name = ($which === 'protokoll' ? 'Pruefprotokoll-' : '') . preg_replace('/[^A-Za-z0-9-]+/', '-', $doc['title'])
    . '-' . date('Y-m-d', strtotime((string) $doc['completed_at'])) . '.pdf';
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
exit;

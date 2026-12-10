<?php
/**
 * Software-Lizenzen im Monatsabo (zuerst die Statusseite, Produkt statuspage).
 *
 * Ablauf:
 *  - Bestellt wird auf der Produktseite (pages/license-product.php): lokales Abo in license_subscriptions, dann
 *    Stripe Checkout (Typ license in includes/subscriptions.php).
 *  - Erste Zahlung: Lizenz anlegen (ohne Bindung; der Kunde trägt Domain oder IP im Kundenbereich ein).
 *    Jede weitere Zahlung verlängert die Lizenz bis zur nächsten Abbuchung plus LICENSE_GRACE_DAYS.
 *  - Nach Ablauf sperrt validateOnline() die Lizenz, Offline-Tokens laufen spätestens mit expires_at aus
 *    (LicenseService::buildOfflineToken), Downloads und Updates gibt es nur mit gültiger Lizenz.
 *  - Kündigung zum Ende der bezahlten Periode im Kundenbereich; endet das Stripe-Abo, endet die Lizenz zum
 *    Periodenende.
 *
 * Versionen (license_releases) lädt der Admin unter /admin/licenses/releases hoch; die Dateien liegen in
 * uploads/releases/ (per .htaccess gesperrt) und gehen nur über die Download-Routen in api/router.php raus.
 */
require_once __DIR__ . '/LicenseService.php';

/** Tage nach der fälligen Abbuchung, in denen die Lizenz noch gilt (Stripe versucht eine gescheiterte Abbuchung erneut) */
const LICENSE_GRACE_DAYS = 3;
/** Wechsel von Domain/IP, die ein Kunde je Lizenz in 30 Tagen selbst vornehmen kann; das erste Eintragen zählt nicht */
const LICENSE_BINDING_CHANGES_PER_30_DAYS = 3;
/** Gültigkeit eines Download-Links aus der Update-Prüfung */
const LICENSE_DOWNLOAD_TOKEN_TTL = 900;
const LICENSE_RELEASE_DIR = __DIR__ . '/../uploads/releases';

/** Öffentliche Seite je Lizenzprodukt (Route in index.php) */
const LICENSE_PRODUCT_PATHS = ['statuspage' => 'statusseite'];

function licenseProductPath(string $slug): string
{
    return LICENSE_PRODUCT_PATHS[$slug] ?? 'dashboard/licenses';
}

function licenseService(): LicenseService
{
    static $svc = null;
    return $svc ??= new LicenseService(getDB()->getConnection());
}

function licenseProductBySlug(string $slug): ?array
{
    return getDB()->fetch("SELECT * FROM license_products WHERE slug = ?", [$slug]) ?: null;
}

/** Buchbar ist ein Produkt, wenn es aktiv ist und einen Monatspreis hat */
function licenseProductOrderable(?array $product): bool
{
    return $product && !empty($product['active']) && (float) ($product['price_monthly'] ?? 0) > 0;
}

/** Läuft die Lizenz? Aktiv und nicht abgelaufen. Bindung prüft erst validateOnline(). */
function licenseIsUsable(array $license): bool
{
    return ($license['status'] ?? '') === 'active'
        && (empty($license['expires_at']) || strtotime($license['expires_at']) > time());
}

/** Das Abo hinter einer Lizenz (das jüngste), null bei Lizenzen ohne Abo */
function licenseSubscriptionForLicense(int $licenseId): ?array
{
    try {
        return getDB()->fetch("SELECT * FROM license_subscriptions WHERE license_id = ? AND status <> 'pending' ORDER BY id DESC LIMIT 1", [$licenseId]) ?: null;
    } catch (Throwable $e) {
        return null;   // Migration noch nicht gelaufen
    }
}

// ── Versionen ─────────────────────────────────────────────────────────────────

function licenseLatestRelease(int $productId): ?array
{
    try {
        $rows = getDB()->fetchAll("SELECT * FROM license_releases WHERE product_id = ? AND published = 1", [$productId]);
    } catch (Throwable $e) {
        return null;
    }
    usort($rows, fn($a, $b) => version_compare($b['version'], $a['version']));
    return $rows[0] ?? null;
}

/** Dateigröße für Kunden: unter 1 MB in KB */
function licenseFormatSize(int $bytes): string
{
    return $bytes < 1048576
        ? max(1, (int) round($bytes / 1024)) . ' KB'
        : number_format($bytes / 1048576, 1, ',', '.') . ' MB';
}

function licenseReleaseById(int $id): ?array
{
    return getDB()->fetch("SELECT * FROM license_releases WHERE id = ?", [$id]) ?: null;
}

/** Datei einer Version ausliefern und beenden */
function licenseSendRelease(array $release): never
{
    $path = LICENSE_RELEASE_DIR . '/' . basename(dirname($release['file_path'])) . '/' . basename($release['file_path']);
    if (!is_file($path)) {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Datei nicht gefunden']);
        exit;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $release['file_name']) . '"');
    header('Content-Length: ' . filesize($path));
    header('X-Content-SHA256: ' . $release['sha256']);
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

/** Version speichern (Admin). Liefert ['success' => bool, 'error' => ?string] */
function licenseStoreRelease(array $product, string $version, string $changelog, array $upload): array
{
    $version = trim($version);
    if (!preg_match('/^\d+(\.\d+){0,3}([-+][0-9A-Za-z.-]+)?$/', $version)) {
        return ['success' => false, 'error' => 'Version bitte als Zahl mit Punkten, z. B. 1.4.0'];
    }
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
        return ['success' => false, 'error' => 'Die Datei ist nicht angekommen (zu groß oder fehlt).'];
    }
    $ext = strtolower(pathinfo((string) $upload['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['zip', 'gz', 'tgz'], true)) {
        return ['success' => false, 'error' => 'Erlaubt sind .zip und .tar.gz.'];
    }
    $db = getDB();
    if ($db->fetch("SELECT id FROM license_releases WHERE product_id = ? AND version = ?", [$product['id'], $version])) {
        return ['success' => false, 'error' => "Version $version gibt es schon."];
    }
    $dir = LICENSE_RELEASE_DIR . '/' . preg_replace('/[^a-z0-9-]/', '', strtolower($product['slug']));
    if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
        return ['success' => false, 'error' => 'Ordner für Versionen kann nicht angelegt werden.'];
    }
    $stored = $version . '-' . bin2hex(random_bytes(6)) . '.' . ($ext === 'gz' ? 'tar.gz' : $ext);
    if (!move_uploaded_file($upload['tmp_name'], "$dir/$stored")) {
        return ['success' => false, 'error' => 'Die Datei konnte nicht gespeichert werden.'];
    }
    $fileName = $product['slug'] . '-' . $version . '.' . ($ext === 'gz' ? 'tar.gz' : $ext);
    $db->execute("INSERT INTO license_releases (product_id, version, file_path, file_name, file_size, sha256, changelog, published)
                  VALUES (?, ?, ?, ?, ?, ?, ?, 1)",
        [$product['id'], $version, basename($dir) . '/' . $stored, $fileName, filesize("$dir/$stored"), hash_file('sha256', "$dir/$stored"),
         trim($changelog) !== '' ? trim($changelog) : null]);
    return ['success' => true, 'error' => null];
}

// ── Download-Links für die Software (Update-Prüfung) ──────────────────────────

function licenseDownloadToken(int $licenseId, int $releaseId): string
{
    return LicenseCrypto::sign(['purpose' => 'download', 'lid' => $licenseId, 'rid' => $releaseId, 'exp' => time() + LICENSE_DOWNLOAD_TOKEN_TTL]);
}

/** Prüft einen Download-Link; liefert [Lizenz, Version] oder eine Fehlermeldung */
function licenseResolveDownloadToken(string $token): array
{
    $payload = LicenseCrypto::verify($token);
    if (!$payload || ($payload['purpose'] ?? '') !== 'download') {
        return ['error' => 'Ungültiger Download-Link', 'status' => 403];
    }
    if (($payload['exp'] ?? 0) < time()) {
        return ['error' => 'Download-Link abgelaufen, bitte erneut nach Updates suchen', 'status' => 410];
    }
    $license = licenseService()->getLicenseById((int) $payload['lid']);
    $release = licenseReleaseById((int) $payload['rid']);
    if (!$license || !$release || !$release['published'] || (int) $release['product_id'] !== (int) $license['product_id']) {
        return ['error' => 'Version nicht gefunden', 'status' => 404];
    }
    if (!licenseIsUsable($license)) {
        return ['error' => 'Updates gibt es nur mit gültiger Lizenz', 'status' => 403];
    }
    return ['license' => $license, 'release' => $release];
}

/**
 * Update-Prüfung der Software: Lizenz wie bei validate prüfen (Bindung inklusive), dann die neueste Version.
 * Liefert [HTTP-Status, Antwort].
 */
function licenseUpdateCheck(string $key, string $slug, ?string $domain, ?string $ip, string $currentVersion): array
{
    $result = licenseService()->validateOnline($key, $slug, $domain, $ip);
    if (empty($result['valid'])) {
        return [403, ['valid' => false, 'update_available' => false, 'message' => $result['message'] ?? 'Lizenz ungültig']];
    }
    $license = getDB()->fetch("SELECT * FROM licenses WHERE license_key = ?", [$key]);
    $release = licenseLatestRelease((int) $license['product_id']);
    if (!$release) {
        return [200, ['valid' => true, 'update_available' => false, 'expires_at' => $license['expires_at'], 'message' => 'Noch keine Version veröffentlicht']];
    }
    return [200, [
        'valid'            => true,
        'update_available' => $currentVersion === '' || version_compare($release['version'], $currentVersion, '>'),
        'latest_version'   => $release['version'],
        'released_at'      => date('c', strtotime($release['created_at'])),
        'changelog'        => $release['changelog'],
        'file_name'        => $release['file_name'],
        'size'             => (int) $release['file_size'],
        'sha256'           => $release['sha256'],
        // Signiert mit dem Lizenzschlüssel: Die Software installiert nur, was hierzu passt (Version, Größe, Summe)
        'release_token'    => LicenseCrypto::sign(['purpose' => 'release', 'product' => $slug, 'version' => $release['version'],
                                                   'size' => (int) $release['file_size'], 'sha256' => $release['sha256'], 'issued_at' => time()]),
        'download_url'     => SITE_URL . '/api/licenses/download?token=' . rawurlencode(licenseDownloadToken((int) $license['id'], (int) $release['id'])),
        'download_expires' => date('c', time() + LICENSE_DOWNLOAD_TOKEN_TTL),
        'expires_at'       => $license['expires_at'],
    ]];
}

// ── Bindung durch den Kunden ──────────────────────────────────────────────────

function licenseBindingChangesLeft(int $licenseId): int
{
    try {
        $used = (int) (getDB()->fetch("SELECT COUNT(*) AS n FROM license_binding_changes WHERE license_id = ? AND created_at > NOW() - INTERVAL 30 DAY",
            [$licenseId])['n'] ?? 0);
    } catch (Throwable $e) {
        return LICENSE_BINDING_CHANGES_PER_30_DAYS;
    }
    return max(0, LICENSE_BINDING_CHANGES_PER_30_DAYS - $used);
}

/** Wann der nächste Wechsel wieder frei wird (ältester Wechsel der letzten 30 Tage + 30 Tage) */
function licenseBindingNextFreeAt(int $licenseId): ?string
{
    try {
        $oldest = getDB()->fetch("SELECT MIN(created_at) AS t FROM license_binding_changes WHERE license_id = ? AND created_at > NOW() - INTERVAL 30 DAY",
            [$licenseId])['t'] ?? null;
    } catch (Throwable $e) {
        return null;
    }
    return $oldest ? date('Y-m-d H:i:s', strtotime($oldest . ' +30 days')) : null;
}

/**
 * Zählt eine Änderung der Bindung, wenn sich etwas ändert und vorher schon etwas gebunden war.
 * Liefert false, wenn die Grenze erreicht ist (dann nichts speichern).
 */
function licenseBindingChangeAllowed(array $license, ?string $domain, array $ips): bool
{
    $oldIps = json_decode((string) ($license['allowed_ips'] ?? ''), true) ?: [];
    $hadBinding = !empty($license['domain']) || $oldIps;
    $changed = strtolower((string) $license['domain']) !== strtolower((string) $domain) || array_values($oldIps) !== array_values($ips);
    if (!$hadBinding || !$changed) {
        return true;
    }
    return licenseBindingChangesLeft((int) $license['id']) > 0;
}

function licenseRecordBindingChange(array $license, ?string $domain, array $ips, $userId): void
{
    $oldIps = json_decode((string) ($license['allowed_ips'] ?? ''), true) ?: [];
    $hadBinding = !empty($license['domain']) || $oldIps;
    $changed = strtolower((string) $license['domain']) !== strtolower((string) $domain) || array_values($oldIps) !== array_values($ips);
    if (!$hadBinding || !$changed) {
        return;
    }
    try {
        getDB()->execute("INSERT INTO license_binding_changes (license_id, user_id, old_domain, new_domain, old_ips, new_ips) VALUES (?, ?, ?, ?, ?, ?)",
            [$license['id'], $userId, $license['domain'], $domain, $oldIps ? json_encode($oldIps) : null, $ips ? json_encode($ips) : null]);
    } catch (Throwable $e) {
        error_log('[Lizenz] Bindungswechsel nicht vermerkt: ' . $e->getMessage());
    }
}

// ── Abo (Webhook und Kundenbereich) ───────────────────────────────────────────

/** Ablauf der Lizenz zu einer fälligen Abbuchung: Ende des Tages plus Karenz */
function licenseExpiryFor(string $nextBillingDate): string
{
    return date('Y-m-d 23:59:59', strtotime($nextBillingDate . ' +' . LICENSE_GRACE_DAYS . ' days'));
}

/** invoice.paid: Lizenz anlegen (erste Zahlung) oder verlängern */
function licenseSubscriptionPeriodPaid(array $sub, bool $isFirst, array $period): string
{
    $db = getDB();
    $expires = licenseExpiryFor($period['next']);
    $license = !empty($sub['license_id']) ? licenseService()->getLicenseById((int) $sub['license_id']) : null;
    if (!$license) {
        $result = licenseService()->createLicense([
            'product_id' => $sub['product_id'], 'type' => 'subscription', 'subscription_months' => 1,
            'user_id' => $sub['user_id'], 'notes' => 'Lizenz-Abo ' . $sub['id'],
        ]);
        if (empty($result['success'])) {
            habenNotifyAdmin('Lizenz nicht angelegt', "Lizenz-Abo {$sub['id']} ist bezahlt, die Lizenz konnte nicht angelegt werden: " . ($result['error'] ?? '?'));
            return 'Lizenz konnte nicht angelegt werden';
        }
        $db->execute("UPDATE license_subscriptions SET license_id = ? WHERE id = ?", [$result['license_id'], $sub['id']]);
        $db->execute("UPDATE licenses SET expires_at = ?, subscription_id = ? WHERE id = ?", [$expires, $sub['id'], $result['license_id']]);
        licenseSendStartedMail($sub, $result['license_key']);
        return "Lizenz {$result['license_key']} angelegt, gültig bis $expires";
    }
    // Verlängern; auch eine abgelaufene Lizenz wird mit der Zahlung wieder aktiv (gesperrte bleiben gesperrt)
    $db->execute("UPDATE licenses SET expires_at = GREATEST(COALESCE(expires_at, NOW()), ?), subscription_id = ?,
                         status = CASE WHEN status = 'suspended' THEN status ELSE 'active' END WHERE id = ?",
        [$expires, $sub['id'], $license['id']]);
    return "Lizenz {$license['license_key']} " . ($isFirst ? 'wieder aktiv' : 'verlängert') . " bis $expires";
}

/** customer.subscription.updated: Kündigung zum Periodenende spiegeln */
function licenseSubscriptionChanged(array $row, array $subscription): void
{
    $cancel = !empty($subscription['cancel_at_period_end']) ? 1 : 0;
    getDB()->execute("UPDATE license_subscriptions SET cancel_at_period_end = ?,
                             cancelled_at = CASE WHEN ? = 1 THEN COALESCE(cancelled_at, NOW()) ELSE NULL END,
                             status = CASE WHEN status IN ('active', 'past_due') THEN ? ELSE status END
                      WHERE id = ?", [$cancel, $cancel, ($subscription['status'] ?? '') === 'past_due' ? 'past_due' : 'active', $row['id']]);
}

/** customer.subscription.deleted: Abo beendet, Lizenz endet mit der bezahlten Periode */
function licenseSubscriptionEnd(array $row): string
{
    $db = getDB();
    $db->execute("UPDATE license_subscriptions SET status = 'cancelled', cancelled_at = COALESCE(cancelled_at, NOW()) WHERE id = ?", [$row['id']]);
    if (empty($row['license_id'])) {
        return "license {$row['id']}: Abo beendet (keine Lizenz)";
    }
    // Vom Kunden gekündigt: ohne Karenz zum Ende der bezahlten Periode. Sonst (Abbuchung gescheitert) bleibt die Karenz.
    if (!empty($row['cancel_at_period_end']) || !empty($row['cancelled_at'])) {
        $end = ($row['current_period_end'] ?: date('Y-m-d')) . ' 00:00:00';
        $db->execute("UPDATE licenses SET expires_at = LEAST(COALESCE(expires_at, ?), ?) WHERE id = ?", [$end, $end, $row['license_id']]);
    }
    $db->execute("UPDATE licenses SET status = 'expired', offline_token = NULL WHERE id = ? AND status = 'active' AND expires_at <= NOW()", [$row['license_id']]);
    return "license {$row['id']}: Abo beendet, Lizenz läuft zum Periodenende aus";
}

/** Kündigung zum Ende der bezahlten Periode (Kundenbereich) */
function licenseSubscriptionCancel(array $sub): array
{
    if (!empty($sub['stripe_subscription_id'])) {
        $res = stripe()->updateSubscription($sub['stripe_subscription_id'], ['cancel_at_period_end' => true]);
        if (empty($res['success'])) {
            return ['success' => false, 'error' => 'Die Kündigung konnte gerade nicht übermittelt werden. Bitte versuchen Sie es später erneut.'];
        }
    }
    getDB()->execute("UPDATE license_subscriptions SET cancel_at_period_end = 1, cancelled_at = NOW() WHERE id = ?", [$sub['id']]);
    return ['success' => true, 'error' => null];
}

/** Kündigung zurücknehmen, solange das Abo noch läuft */
function licenseSubscriptionRenew(array $sub): array
{
    if (!empty($sub['stripe_subscription_id'])) {
        $res = stripe()->updateSubscription($sub['stripe_subscription_id'], ['cancel_at_period_end' => false]);
        if (empty($res['success'])) {
            return ['success' => false, 'error' => 'Die Kündigung konnte gerade nicht zurückgenommen werden. Bitte versuchen Sie es später erneut.'];
        }
    }
    getDB()->execute("UPDATE license_subscriptions SET cancel_at_period_end = 0, cancelled_at = NULL WHERE id = ?", [$sub['id']]);
    return ['success' => true, 'error' => null];
}

/** Bestätigung mit Lizenzschlüssel und nächstem Schritt (Bindung eintragen) */
function licenseSendStartedMail(array $sub, string $licenseKey): void
{
    $db      = getDB();
    $user    = $db->fetch("SELECT email, first_name, last_name FROM users WHERE id = ?", [$sub['user_id']]);
    $product = $db->fetch("SELECT name FROM license_products WHERE id = ?", [$sub['product_id']]);
    if (empty($user['email'])) {
        return;
    }
    try {
        require_once __DIR__ . '/EmailService.php';
        (new EmailService($db->getPDO()))->sendLicenseSubscriptionStartedEmail($sub['user_id'], $user['email'],
            trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')), $product['name'] ?? 'Software', $licenseKey);
    } catch (Throwable $e) {
        error_log('[Lizenz] Bestätigung fehlgeschlagen: ' . $e->getMessage());
    }
}

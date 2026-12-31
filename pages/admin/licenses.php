<?php
require_once __DIR__ . '/../../includes/products.php';
requireAuth();
requireRole('admin');
require_once __DIR__ . '/../../includes/admin-errors.php';
adminShowErrors();

$db  = getDB();
$pdo = $db->getConnection();

require_once __DIR__ . '/../../includes/LicenseService.php';
$svc = new LicenseService($pdo);

// ── Auto-migrate tables ───────────────────────────────────────────────────────
$pdo->exec("CREATE TABLE IF NOT EXISTS `hostdesk_license_requests` (
    `id`                     INT AUTO_INCREMENT PRIMARY KEY,
    `name`                   VARCHAR(255) NOT NULL,
    `email`                  VARCHAR(255) NOT NULL,
    `company`                VARCHAR(255) NULL,
    `domain`                 VARCHAR(255) NOT NULL,
    `street`                 VARCHAR(255) NULL,
    `zip`                    VARCHAR(20)  NULL,
    `city`                   VARCHAR(100) NULL,
    `country`                VARCHAR(5)   NULL DEFAULT 'DE',
    `message`                TEXT NULL,
    `status`                 ENUM('new','contacted','approved','rejected') NOT NULL DEFAULT 'new',
    `subscription_id`        INT NULL,
    `approved_at`            TIMESTAMP NULL,
    `created_at`             TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$pdo->exec("CREATE TABLE IF NOT EXISTS `hostdesk_subscriptions` (
    `id`                INT AUTO_INCREMENT PRIMARY KEY,
    `request_id`        INT NOT NULL,
    `email`             VARCHAR(255) NOT NULL,
    `name`              VARCHAR(255) NOT NULL,
    `company`           VARCHAR(255) NULL,
    `domain`            VARCHAR(255) NOT NULL,
    `street`            VARCHAR(255) NULL,
    `zip`               VARCHAR(20)  NULL,
    `city`              VARCHAR(100) NULL,
    `country`           VARCHAR(5)   DEFAULT 'DE',
    `amount`            DECIMAL(10,2) NOT NULL DEFAULT 30.00,
    `status`            ENUM('pending_payment','active','cancelled','suspended') DEFAULT 'pending_payment',
    `stripe_customer_id` VARCHAR(64) NULL,
    `stripe_subscription_id` VARCHAR(64) NULL,
    `legacy_link_sent_at` DATETIME NULL,
    `current_period_start` DATE NULL,
    `current_period_end`   DATE NULL,
    `next_billing_date`    DATE NULL,
    `cancelled_at`      TIMESTAMP NULL,
    `created_at`        TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$pdo->exec("CREATE TABLE IF NOT EXISTS `hostdesk_payments` (
    `id`                     INT AUTO_INCREMENT PRIMARY KEY,
    `subscription_id`        INT NOT NULL,
    `stripe_invoice_id`      VARCHAR(64)  NULL,
    `amount`                 DECIMAL(10,2) NOT NULL DEFAULT 30.00,
    `status`                 ENUM('pending','paid','failed','cancelled') DEFAULT 'pending',
    `lexware_invoice_id`     VARCHAR(255) NULL,
    `lexware_voucher_number` VARCHAR(255) NULL,
    `haben_invoice_id`       VARCHAR(64)  NULL,
    `haben_invoice_number`   VARCHAR(64)  NULL,
    `paid_at`                TIMESTAMP NULL,
    `created_at`             TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

foreach ([
    "ALTER TABLE hostdesk_license_requests ADD COLUMN `street` VARCHAR(255) NULL AFTER `company`",
    "ALTER TABLE hostdesk_license_requests ADD COLUMN `zip` VARCHAR(20) NULL AFTER `street`",
    "ALTER TABLE hostdesk_license_requests ADD COLUMN `city` VARCHAR(100) NULL AFTER `zip`",
    "ALTER TABLE hostdesk_license_requests ADD COLUMN `country` VARCHAR(5) NULL DEFAULT 'DE' AFTER `city`",
    "ALTER TABLE hostdesk_license_requests ADD COLUMN `subscription_id` INT NULL",
    "ALTER TABLE hostdesk_license_requests ADD COLUMN `approved_at` TIMESTAMP NULL",
    // Legacy columns – kept for rows assigned before this update
    "ALTER TABLE hostdesk_license_requests ADD COLUMN `lexware_invoice_id` VARCHAR(255) NULL",
    "ALTER TABLE hostdesk_license_requests ADD COLUMN `lexware_voucher_number` VARCHAR(255) NULL",
    "ALTER TABLE hostdesk_subscriptions ADD COLUMN `license_key` VARCHAR(25) NULL",
    "ALTER TABLE hostdesk_subscriptions ADD COLUMN `user_id` INT NULL",
    "ALTER TABLE hostdesk_payments ADD COLUMN `pdf_url` VARCHAR(2048) NULL",
    // Rechnungen aus Haben (ersetzt Lexware)
    "ALTER TABLE hostdesk_payments ADD COLUMN `haben_invoice_id` VARCHAR(64) NULL",
    "ALTER TABLE hostdesk_payments ADD COLUMN `haben_invoice_number` VARCHAR(64) NULL",
    // Stripe Billing (ersetzt Mollie)
    "ALTER TABLE hostdesk_subscriptions ADD COLUMN `stripe_customer_id` VARCHAR(64) NULL",
    "ALTER TABLE hostdesk_subscriptions ADD COLUMN `stripe_subscription_id` VARCHAR(64) NULL",
    "ALTER TABLE hostdesk_subscriptions ADD COLUMN `legacy_link_sent_at` DATETIME NULL",
    "ALTER TABLE hostdesk_payments ADD COLUMN `stripe_invoice_id` VARCHAR(64) NULL",
] as $sql) {
    try { $pdo->exec($sql); } catch (\PDOException $e) { /* already exists */ }
}
// Paket an Anfragen und Abos, Bereitstellung und Kündigung an Abos
require_once __DIR__ . '/../../includes/hostdesk-schema.php';
ensureHostdeskLicenseRequestsTable($pdo);
ensureHostdeskSubscriptionColumns($pdo);
require_once __DIR__ . '/../../includes/hostdesk-provisioning.php';
require_once __DIR__ . '/../../includes/hostdesk-instance.php';

// ── Handle AJAX / form actions ────────────────────────────────────────────────
$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Assign HostDesk license (die Rechnung legt der HostDesk-Webhook nach der Zahlung in Haben an)
$hdSuccess = '';
$hdError   = '';

if ($action === 'hd_assign' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['hd_id'] ?? 0);
    $reqStmt = $pdo->prepare("SELECT * FROM hostdesk_license_requests WHERE id = ?");
    $reqStmt->execute([$id]);
    $hdReq = $reqStmt->fetch(PDO::FETCH_ASSOC);

    if ($hdReq) {
        // ── Resolve billing data (existing user or request form) ─────────────
        $userId    = (int)($_POST['hd_user_id'] ?? 0);
        $uRow      = null;
        $useCustomer = false;

        if ($userId > 0) {
            $uStmt = $pdo->prepare("
                SELECT u.id, u.first_name, u.last_name, u.email,
                       b.street, b.zip, b.city, b.country
                FROM users u
                LEFT JOIN user_billing_addresses b ON b.user_id = u.id
                WHERE u.id = ?
            ");
            $uStmt->execute([$userId]);
            $uRow = $uStmt->fetch(PDO::FETCH_ASSOC);
            if ($uRow) {
                $useCustomer = true;
            }
        }

        if ($useCustomer) {
            // Existing customer selected → use ALL of their stored data
            $invName    = trim(($uRow['first_name'] ?? '') . ' ' . ($uRow['last_name'] ?? ''));
            $invEmail   = $uRow['email'];
            $invCompany = ''; // no company field on users table
            $invStreet  = $uRow['street']  ?? '';
            $invZip     = $uRow['zip']     ?? '';
            $invCity    = $uRow['city']    ?? '';
            $invCountry = $uRow['country'] ?? 'DE';
        } else {
            // No existing customer → use request form data
            $invName    = $hdReq['name'];
            $invEmail   = $hdReq['email'];
            $invCompany = $hdReq['company'] ?? '';
            $invStreet  = $hdReq['street']  ?? '';
            $invZip     = $hdReq['zip']     ?? '';
            $invCity    = $hdReq['city']    ?? '';
            $invCountry = $hdReq['country'] ?? 'DE';
        }
        // Final safety: name must never be empty (Kontakt in Haben)
        if (empty(trim($invName))) { $invName = $invEmail; }

        // ── Create subscription record (Preis aus dem angefragten Paket) ──────
        $hdPackage  = hostdeskPackage($hdReq['package'] ?? null);
        $pdo->prepare("INSERT INTO hostdesk_subscriptions
            (request_id, user_id, email, name, company, domain, package, street, zip, city, country, amount, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_payment')")
            ->execute([$id, $useCustomer ? $userId : null,
                       $invEmail, $invName, $invCompany ?: null, $hdReq['domain'], $hdPackage['key'],
                       $invStreet ?: null, $invZip ?: null, $invCity ?: null, $invCountry ?: 'DE', $hdPackage['price']]);
        $subscriptionId = (int)$pdo->lastInsertId();

        // ── Zahlungslink: startet beim Klick ein Stripe-Abo (Checkout verfällt nach 24 h, der Link nicht) ──
        require_once __DIR__ . '/../../includes/payments.php';
        $paymentErr  = stripeConfigured() ? null : 'Stripe ist nicht konfiguriert (STRIPE_SECRET_KEY).';
        $checkoutUrl = $paymentErr ? null : stripePaymentLink('hostdesk', $subscriptionId);

        // ── Update request: mark approved, link subscription ─────────────────
        $pdo->prepare("UPDATE hostdesk_license_requests SET status='approved', approved_at=NOW(), subscription_id=? WHERE id=?")
            ->execute([$subscriptionId, $id]);

        // ── Mail mit Zahlungslink und dem weiteren Ablauf (includes/hostdesk-provisioning.php) ──
        $mailErr = null;
        $hdSub = ['id' => $subscriptionId, 'user_id' => $useCustomer ? $userId : null, 'name' => $invName, 'email' => $invEmail,
                  'domain' => $hdReq['domain'], 'package' => $hdPackage['key']];
        if (!hostdeskSendCustomerMail($hdSub, hostdeskPaymentLinkMail($hdSub, $checkoutUrl), 'hostdesk_payment_link')) {
            $mailErr = 'Versand fehlgeschlagen, Details im Fehlerprotokoll';
        }

        // ── Admin-Feedback ────────────────────────────────────────────────────
        if ($paymentErr) {
            $hdError = 'Zahlungsfehler: ' . htmlspecialchars($paymentErr) . ' – Antrag wurde trotzdem als genehmigt markiert.';
        } else {
            $hdSuccess = 'Lizenz genehmigt – Zahlungslink an <strong>' . htmlspecialchars($invEmail) . '</strong> gesendet.';
            if ($checkoutUrl) {
                $hdSuccess .= ' <a href="' . htmlspecialchars($checkoutUrl) . '" target="_blank" class="underline">Zahlungslink</a>';
            }
        }
        if ($mailErr) {
            $hdError .= ($hdError ? ' | ' : '') . 'E-Mail-Fehler: ' . htmlspecialchars($mailErr);
        }
    }
}

if ($action === 'hd_set_pdf' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $paymentId = (int)($_POST['hd_payment_id'] ?? 0);
    $pdfUrl    = trim($_POST['hd_pdf_url'] ?? '');
    if ($paymentId > 0) {
        $pdo->prepare("UPDATE hostdesk_payments SET pdf_url = ? WHERE id = ?")
            ->execute([$pdfUrl ?: null, $paymentId]);
        $hdSuccess = 'PDF-Link gespeichert.';
    }
    header('Location: ?tab=hostdesk');
    exit;
}

// Bereitstellung: Adresse und Installationscode der Instanz speichern, auf Wunsch die Zugangs-Mail senden (Formular unten, ?zugang=Abo)
$hdAccess       = null;
$hdAccessErrors = [];
$hdAccessInput  = [];
if ($action === 'hd_provision' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $subId = (int) ($_POST['hd_sub_id'] ?? 0);
    $hdAccess = $db->fetch("SELECT * FROM hostdesk_subscriptions WHERE id = ?", [$subId]) ?: null;
    if ($hdAccess && $hdAccess['status'] !== 'active') {
        $hdAccessErrors['form'] = 'Zugang erst nach der ersten Zahlung eintragen (Abo ist „' . $hdAccess['status'] . '“).';
    } elseif ($hdAccess) {
        [$hdAccessErrors, $hdAccessInput] = hostdeskValidateAccess($_POST);
    }
    if ($hdAccess && !$hdAccessErrors) {
        // Von Hand eingetragen: eine noch laufende Automatik hört damit auf
        $db->execute("UPDATE hostdesk_subscriptions SET instance_url = ?, install_code = ?, provision_note = ?, provisioned_at = COALESCE(provisioned_at, NOW()),
                      provision_status = IF(provision_status IN ('pending', 'waiting_dns', 'failed'), 'manual', provision_status)
                      WHERE id = ?", [$hdAccessInput['instance_url'], $hdAccessInput['install_code'], $hdAccessInput['provision_note'] ?: null, $subId]);
        $mailState = 'aus';
        if (!empty($_POST['send_mail'])) {
            $sub = $hdAccessInput + $hdAccess;
            $mailState = hostdeskSendCustomerMail($sub, hostdeskAccessMail($sub), 'hostdesk_access') ? '1' : '0';
            if ($mailState === '1') {
                $db->execute("UPDATE hostdesk_subscriptions SET access_sent_at = NOW() WHERE id = ?", [$subId]);
            }
        }
        header('Location: ?tab=hostdesk&bereitgestellt=' . $subId . '&mail=' . $mailState);
        exit;
    }
}
if (!$hdAccess && isset($_GET['zugang'])) {
    $hdAccess = $db->fetch("SELECT * FROM hostdesk_subscriptions WHERE id = ?", [(int) $_GET['zugang']]) ?: null;
}
if ($hdAccess && !$hdAccessInput) {
    // Vorschlag: Domain aus der Anfrage. Den Installationscode legt HostDesk selbst an (storage/app/install-code.txt)
    $hdAccessInput = ['instance_url' => $hdAccess['instance_url'] ?: 'https://' . $hdAccess['domain'],
                      'install_code' => (string) $hdAccess['install_code'],
                      'provision_note' => (string) $hdAccess['provision_note']];
}
if (isset($_GET['bereitgestellt'])) {
    $done = $db->fetch("SELECT email FROM hostdesk_subscriptions WHERE id = ?", [(int) $_GET['bereitgestellt']]);
    $to = htmlspecialchars($done['email'] ?? '');
    match ($_GET['mail'] ?? '') {
        '1'     => $hdSuccess = 'Zugang gespeichert und an <strong>' . $to . '</strong> geschickt.',
        '0'     => $hdError   = 'Zugang gespeichert, aber die Mail an ' . $to . ' ging nicht raus. Details im Fehlerprotokoll; nochmals senden über „Zugang ändern“.',
        default => $hdSuccess = 'Zugang gespeichert, ohne Mail an den Kunden.',
    };
}

// Automatische Bereitstellung (includes/hostdesk-instance.php): starten, sofort ausführen, nach Fehler erneut, Cronjob abhaken, Einstellungen
if (in_array($action, ['hd_auto_start', 'hd_auto_run', 'hd_auto_retry', 'hd_cron_done'], true) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $subId = (int) ($_POST['hd_sub_id'] ?? 0);
    $hdSub = $db->fetch("SELECT * FROM hostdesk_subscriptions WHERE id = ?", [$subId]);
    $msg = ['ok', ''];
    if (!$hdSub) {
        $msg = ['err', 'Abo nicht gefunden.'];
    } elseif ($action === 'hd_cron_done') {
        $db->execute("UPDATE hostdesk_subscriptions SET cron_done_at = NOW() WHERE id = ?", [$subId]);
        $msg = ['ok', 'Cronjob für ' . $hdSub['domain'] . ' abgehakt.'];
    } elseif ($hdSub['status'] !== 'active' || $hdSub['provisioned_at']) {
        $msg = ['err', 'Automatisch angelegt wird nur ein bezahltes Abo, das noch nicht bereitgestellt ist.'];
    } else {
        if ($action === 'hd_auto_start') {
            $reason = hostdeskQueueInstance($hdSub);
            $msg = $reason === null ? ['ok', 'Bereitstellung für ' . $hdSub['domain'] . ' gestartet.'] : ['err', $reason];
        } elseif ($action === 'hd_auto_retry') {
            $db->execute("UPDATE hostdesk_subscriptions SET provision_status = 'pending', provision_attempts = 0, provision_next_at = NOW() WHERE id = ?", [$subId]);
            $msg = ['ok', 'Bereitstellung für ' . $hdSub['domain'] . ' wird erneut versucht.'];
        }
        // Gleich hier ausführen statt auf den Cronjob zu warten (Hochladen kann einige Minuten dauern)
        if ($msg[0] === 'ok' && in_array($action, ['hd_auto_run', 'hd_auto_retry', 'hd_auto_start'], true)) {
            @set_time_limit(900);
            $lock = hostdeskInstanceLock();
            if ($lock) {
                $msg = ['ok', htmlspecialchars($hdSub['domain'] . ': ' . hostdeskRunInstance($subId))];
                flock($lock, LOCK_UN);
            } else {
                $msg[1] .= ' Der Cronjob arbeitet gerade; das Ergebnis steht gleich in der Tabelle.';
            }
        }
    }
    header('Location: ?tab=hostdesk&auto=' . $msg[0] . '&m=' . rawurlencode(strip_tags(html_entity_decode($msg[1]))));
    exit;
}
if ($action === 'hd_settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $plan = trim((string) ($_POST['hostdesk_plan'] ?? ''));
    $ip   = trim((string) ($_POST['server_ip'] ?? ''));
    if ($plan === '' || mb_strlen($plan) > 100) {
        $hdError = 'Bitte den Namen des Servicepakets in Plesk eintragen.';
    } elseif ($ip !== '' && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $hdError = 'Die Server-IP muss eine IPv4-Adresse sein, zum Beispiel 203.0.113.10, oder leer bleiben.';
    } else {
        $file = __DIR__ . '/../../config/plesk-config.json';
        $config = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        $config['hostdesk_plan'] = $plan;
        $config['hostdesk_auto'] = !empty($_POST['hostdesk_auto']);
        $config['server_ip'] = $ip;
        if (file_put_contents($file, json_encode($config, JSON_PRETTY_PRINT)) === false) {
            $hdError = 'config/plesk-config.json ließ sich nicht schreiben.';
        } else {
            header('Location: ?tab=hostdesk&auto=ok&m=' . rawurlencode('Einstellungen gespeichert.'));
            exit;
        }
    }
}
if (isset($_GET['auto'], $_GET['m']) && $_GET['m'] !== '') {
    $_GET['auto'] === 'ok' ? $hdSuccess = htmlspecialchars($_GET['m']) : $hdError = htmlspecialchars($_GET['m']);
}

if ($action === 'hd_status' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id  = (int)($_POST['hd_id'] ?? 0);
    $st  = $_POST['hd_status'] ?? '';
    if (in_array($st, ['new', 'contacted', 'rejected'])) {
        $pdo->prepare("UPDATE hostdesk_license_requests SET status=? WHERE id=?")->execute([$st, $id]);
        $hdSuccess = 'Status aktualisiert.';
    }
}

// ── Handle existing license actions ──────────────────────────────────────────
// Sperren und Löschen nur per POST: ein GET-Link liefe ohne CSRF-Token (includes/csrf.php prüft nur POST & Co.)
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPost && $action === 'delete' && isset($_POST['id'])) {
    $svc->deleteLicense((int)$_POST['id']);
    header('Location: /admin/licenses?deleted=1');
    exit;
}
if ($isPost && $action === 'toggle' && isset($_POST['id'])) {
    $lic = $svc->getLicenseById((int)$_POST['id']);
    if ($lic) {
        $newStatus = $lic['status'] === 'active' ? 'suspended' : 'active';
        $svc->updateLicense((int)$_POST['id'], ['status' => $newStatus]);
    }
    header('Location: /admin/licenses');
    exit;
}

// ── Load data ─────────────────────────────────────────────────────────────────
$filterStatus  = $_GET['status']     ?? '';
$filterProduct = $_GET['product_id'] ?? '';
$search        = trim($_GET['q']     ?? '');
$activeTab     = $_GET['tab']        ?? 'licenses';

$filters  = ['status' => $filterStatus, 'product_id' => $filterProduct, 'q' => $search];
$licenses = $svc->adminList($filters);
$stats    = $svc->stats();
$products = $svc->getProducts();
$users    = $pdo->query("SELECT id, email, first_name, last_name FROM users ORDER BY first_name, last_name")->fetchAll(PDO::FETCH_ASSOC);

// Users with billing addresses for HostDesk assign dropdown
$usersWithAddr = $pdo->query("
    SELECT u.id, u.email, u.first_name, u.last_name,
           b.street, b.zip, b.city, b.country
    FROM users u
    LEFT JOIN user_billing_addresses b ON b.user_id = u.id
    ORDER BY u.first_name, u.last_name
")->fetchAll(PDO::FETCH_ASSOC);

// HostDesk requests
$hdFilterStatus = $_GET['hd_status'] ?? '';
$hdSearch       = trim($_GET['hd_q'] ?? '');
$hdWhere        = ['1=1'];
$hdParams       = [];
if ($hdFilterStatus !== '') { $hdWhere[] = 'status = ?'; $hdParams[] = $hdFilterStatus; }
if ($hdSearch !== '') {
    $hdWhere[] = '(name LIKE ? OR email LIKE ? OR domain LIKE ?)';
    $s = '%'.$hdSearch.'%'; $hdParams = array_merge($hdParams, [$s,$s,$s]);
}
$hdStmt = $pdo->prepare("
    SELECT r.*,
           s.status        AS sub_status,
           s.next_billing_date,
           s.current_period_end,
           s.cancel_at_period_end,
           s.instance_url,
           s.provisioned_at,
           s.access_sent_at,
           s.provision_status,
           s.provision_step,
           s.provision_error,
           s.provision_attempts,
           s.provision_next_at,
           s.plesk_domain_id,
           s.dns_mail_sent_at,
           s.cron_done_at,
           s.stripe_subscription_id,
           p.id            AS payment_id,
           COALESCE(p.haben_invoice_number, p.lexware_voucher_number) AS last_voucher,
           p.pdf_url       AS payment_pdf_url,
           p.paid_at       AS last_paid_at
    FROM hostdesk_license_requests r
    LEFT JOIN hostdesk_subscriptions s ON s.id = r.subscription_id
    LEFT JOIN hostdesk_payments p ON p.subscription_id = s.id AND p.status = 'paid'
        AND p.id = (SELECT MAX(id) FROM hostdesk_payments WHERE subscription_id = s.id AND status = 'paid')
    WHERE " . implode(' AND ', $hdWhere) . "
    ORDER BY r.created_at DESC");
$hdStmt->execute($hdParams);
$hdRequests = array_map(function (array $r) {
    $pkg = hostdeskPackage($r['package'] ?? null);
    return $r + ['package_key' => $pkg['key'], 'package_label' => $pkg['label'] . ' (' . number_format($pkg['price'], 2, ',', '.') . ' €)'];
}, $hdStmt->fetchAll(PDO::FETCH_ASSOC));
$hdStats    = $pdo->query("SELECT status, COUNT(*) FROM hostdesk_license_requests GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$hdNew      = $hdStats['new'] ?? 0;
// Bezahlt, aber noch keine Instanz: der Kunde wartet auf Adresse und Installationscode. Was die Automatik erledigt, zählt getrennt.
$hdWaiting  = (int) $pdo->query("SELECT COUNT(*) FROM hostdesk_subscriptions WHERE status = 'active' AND provisioned_at IS NULL
                                 AND (provision_status IS NULL OR provision_status IN ('failed', 'manual'))")->fetchColumn();
$hdAuto     = $pdo->query("SELECT provision_status, COUNT(*) FROM hostdesk_subscriptions WHERE status = 'active' AND provisioned_at IS NULL
                           AND provision_status IN ('pending', 'waiting_dns') GROUP BY provision_status")->fetchAll(PDO::FETCH_KEY_PAIR);
$hdCronOpen = (int) $pdo->query("SELECT COUNT(*) FROM hostdesk_subscriptions WHERE status = 'active' AND plesk_domain_id IS NOT NULL
                                 AND provisioned_at IS NOT NULL AND cron_done_at IS NULL")->fetchColumn();
$hdBlockers = hostdeskInstanceBlockers();

$statusColors = [
    'active'    => 'bg-green-100 text-green-700',
    'suspended' => 'bg-orange-100 text-orange-700',
    'expired'   => 'bg-red-100 text-red-700',
    'pending'   => 'bg-gray-100 text-gray-600',
];
$hdStatusColors = [
    'new'       => 'bg-sky-100 text-sky-700',
    'contacted' => 'bg-yellow-100 text-yellow-700',
    'approved'  => 'bg-green-100 text-green-700',
    'rejected'  => 'bg-red-100 text-red-700',
];
$hdStatusLabels = ['new'=>'Neu','contacted'=>'Kontaktiert','approved'=>'Zugewiesen','rejected'=>'Abgelehnt'];
$typeLabels    = ['lifetime'=>'♾️ Lebenslang','subscription'=>'🔄 Abonnement','per_domain'=>'🌐 Pro-Domain'];
$prodTypeIcons = ['web'=>'🌐','minecraft_plugin'=>'🎮','software'=>'💻'];

$pageTitle = 'Lizenzen – Admin';
?>
<?php ob_start(); // Inhalt für admin-layout.php unten; fehlte, ohne lief ob_get_clean() ins Leere und die Seite lag hinter der Seitenleiste ?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <script src="/assets/js/vendor/tailwindcss-play-3.4.17.js"></script>
</head>
<body class="bg-gray-50 min-h-screen">

<?php if (file_exists(__DIR__ . '/../components/admin-nav.php')) require_once __DIR__ . '/../components/admin-nav.php'; ?>

<div class="max-w-7xl mx-auto px-4 py-8">

    <!-- Header -->
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">🔑 Lizenzsystem</h1>
            <p class="text-gray-500 text-sm mt-1">Lizenzen erstellen, verwalten und widerrufen</p>
        </div>
        <div class="flex gap-3">
            <a href="/admin/licenses/products" class="border border-gray-300 bg-white text-gray-700 px-4 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">Produkte verwalten</a>
            <button onclick="document.getElementById('createModal').classList.remove('hidden')"
                    class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-blue-700">
                + Lizenz erstellen
            </button>
        </div>
    </div>

    <?php if (isset($_GET['deleted'])): ?>
        <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-lg mb-4">Lizenz wurde gelöscht.</div>
    <?php endif; ?>

    <?php if ($hdSuccess): ?>
        <div class="bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-lg mb-4 text-sm"><?= $hdSuccess ?></div>
    <?php endif; ?>
    <?php if ($hdError): ?>
        <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-lg mb-4 text-sm"><?= $hdError ?></div>
    <?php endif; ?>

    <!-- Tab Navigation -->
    <div class="flex gap-1 mb-6 bg-gray-100 p-1 rounded-xl w-fit">
        <a href="?tab=licenses"
           class="px-5 py-2 rounded-lg text-sm font-medium transition <?= $activeTab !== 'hostdesk' ? 'bg-white shadow text-gray-900' : 'text-gray-500 hover:text-gray-700' ?>">
            Lizenzen
        </a>
        <a href="?tab=hostdesk"
           class="px-5 py-2 rounded-lg text-sm font-medium transition flex items-center gap-2 <?= $activeTab === 'hostdesk' ? 'bg-white shadow text-gray-900' : 'text-gray-500 hover:text-gray-700' ?>">
            HostDesk Anfragen
            <?php if ($hdNew > 0): ?>
            <span class="bg-sky-500 text-white text-xs font-bold px-1.5 py-0.5 rounded-full"><?= $hdNew ?></span>
            <?php endif; ?>
        </a>
    </div>

    <!-- ══ TAB: HostDesk Anfragen ══════════════════════════════════════════════ -->
    <?php if ($activeTab === 'hostdesk'): ?>

    <!-- HostDesk Stats -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
        <?php foreach (['new'=>['Neu','sky'],'contacted'=>['Kontaktiert','yellow'],'approved'=>['Zugewiesen','green'],'rejected'=>['Abgelehnt','red']] as $s=>[$lbl,$c]): ?>
        <a href="?tab=hostdesk&hd_status=<?= $s ?>" class="bg-<?= $c ?>-50 border border-<?= $c ?>-100 rounded-xl p-4 hover:border-<?= $c ?>-300 transition">
            <p class="text-xs text-<?= $c ?>-600 font-medium"><?= $lbl ?></p>
            <p class="text-2xl font-bold text-<?= $c ?>-800"><?= $hdStats[$s] ?? 0 ?></p>
        </a>
        <?php endforeach; ?>
    </div>

    <!-- HostDesk Filter -->
    <form method="GET" class="bg-white border border-gray-200 rounded-xl p-4 mb-6 flex flex-wrap gap-3">
        <input type="hidden" name="tab" value="hostdesk">
        <input name="hd_q" value="<?= htmlspecialchars($hdSearch) ?>" placeholder="Suche nach Name, E-Mail, Domain…"
               class="border border-gray-300 rounded-lg px-3 py-2 text-sm flex-1 min-w-48">
        <select name="hd_status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white">
            <option value="">Alle Status</option>
            <?php foreach ($hdStatusLabels as $v=>$l): ?>
            <option value="<?= $v ?>" <?= $hdFilterStatus===$v?'selected':'' ?>><?= $l ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium">Filtern</button>
        <a href="?tab=hostdesk" class="text-gray-500 px-3 py-2 text-sm hover:text-gray-700">Zurücksetzen</a>
    </form>

    <?php if ($hdWaiting > 0 && !$hdAccess): ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-900 px-4 py-3 rounded-lg mb-6 text-sm">
        <strong><?= $hdWaiting ?> bezahlte<?= $hdWaiting === 1 ? 's Abo wartet' : ' Abos warten' ?> auf die Bereitstellung.</strong>
        Die Kunden erwarten Adresse und Installationscode innerhalb von <?= HOSTDESK_PROVISION_HOURS ?> Stunden nach der Zahlung.
        In der Tabelle: „Automatisch anlegen“ bzw. „Erneut versuchen“, oder von Hand über „Zugang eintragen“.
    </div>
    <?php endif; ?>
    <?php if ($hdCronOpen > 0 && !$hdAccess): ?>
    <div class="bg-amber-50 border border-amber-200 text-amber-900 px-4 py-3 rounded-lg mb-6 text-sm">
        <strong>Bei <?= $hdCronOpen ?> Instanz<?= $hdCronOpen === 1 ? '' : 'en' ?> fehlt noch der Cronjob.</strong>
        Ohne ihn erledigt HostDesk nichts im Hintergrund. <?= htmlspecialchars(hostdeskCronHint('…')) ?>
    </div>
    <?php endif; ?>
    <?php if ($hdAuto && !$hdAccess): ?>
    <p class="text-sm text-gray-600 mb-6">
        Automatisch in Arbeit: <?= (int) ($hdAuto['pending'] ?? 0) ?> wird angelegt, <?= (int) ($hdAuto['waiting_dns'] ?? 0) ?> warte<?= (int) ($hdAuto['waiting_dns'] ?? 0) === 1 ? 't' : 'n' ?> auf die DNS-Umstellung des Kunden.
    </p>
    <?php endif; ?>

    <?php if (!$hdAccess): ?>
    <details class="bg-white border border-gray-200 rounded-xl p-4 mb-6 text-sm" <?= $hdBlockers && HOSTDESK_AUTO_PROVISION ? 'open' : '' ?>>
        <summary class="font-semibold text-gray-900 cursor-pointer">Automatische Bereitstellung auf Plesk:
            <?= !HOSTDESK_AUTO_PROVISION ? 'aus' : ($hdBlockers ? '<span class="text-red-700">nicht startklar</span>' : 'an') ?></summary>
        <?php if ($hdBlockers): ?>
        <ul class="list-disc pl-5 mt-3 text-red-800">
            <?php foreach ($hdBlockers as $b): ?><li><?= htmlspecialchars($b) ?></li><?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <p class="mt-3 text-gray-600">Nach der ersten Zahlung legt der Cronjob <code>cron/hostdesk-provision.php</code> (jede Minute) ein Plesk-Abo unter der
            Domain des Kunden an, dazu Datenbank, Dateien des neuesten HostDesk-Releases und den Installationscode. Zeigt die Domain noch nicht auf den
            Server, bekommt der Kunde einmal die DNS-Anleitung; danach folgen SSL-Zertifikat und Zugangs-Mail. Den Cronjob der Instanz legen Sie in Plesk an.</p>
        <form method="POST" action="?tab=hostdesk" class="mt-4 grid gap-4 md:grid-cols-3 items-end">
            <input type="hidden" name="action" value="hd_settings">
            <label class="block">
                <span class="font-medium text-gray-800">Servicepaket in Plesk</span>
                <input name="hostdesk_plan" value="<?= htmlspecialchars(HOSTDESK_PLESK_PLAN) ?>" required maxlength="100"
                       class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2" aria-describedby="hd-plan-hilfe">
                <span id="hd-plan-hilfe" class="block text-xs text-gray-500 mt-1">PHP 8.3, eine MySQL-Datenbank, Geplante Aufgaben erlaubt.</span>
            </label>
            <label class="block">
                <span class="font-medium text-gray-800">IP-Adresse des Plesk-Servers</span>
                <input name="server_ip" value="<?= htmlspecialchars(PLESK_SERVER_IP) ?>" inputmode="decimal" placeholder="aus <?= htmlspecialchars((string) parse_url(PLESK_HOST, PHP_URL_HOST)) ?>"
                       class="mt-1 w-full border border-gray-300 rounded-lg px-3 py-2" aria-describedby="hd-ip-hilfe">
                <span id="hd-ip-hilfe" class="block text-xs text-gray-500 mt-1">Steht in der DNS-Anleitung für den Kunden. Leer: IP des Plesk-Hostnamens.</span>
            </label>
            <div>
                <label class="flex items-center gap-2 mb-3">
                    <input type="checkbox" name="hostdesk_auto" value="1" <?= HOSTDESK_AUTO_PROVISION ? 'checked' : '' ?> class="h-4 w-4">
                    <span>Nach der Zahlung automatisch anlegen</span>
                </label>
                <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg font-medium">Einstellungen speichern</button>
            </div>
        </form>
    </details>
    <?php endif; ?>

    <?php if ($hdAccess): $hdE = $hdAccessErrors; $hdV = $hdAccessInput; ?>
    <!-- Bereitstellung: Zugang eintragen und senden -->
    <section id="zugang" class="bg-white border border-gray-200 rounded-xl p-5 mb-6 scroll-mt-4" aria-labelledby="zugang-titel">
        <div class="flex items-start justify-between gap-4 mb-4">
            <div>
                <h2 id="zugang-titel" class="text-lg font-bold text-gray-900">Zugang für <?= htmlspecialchars($hdAccess['domain']) ?></h2>
                <p class="text-sm text-gray-500"><?= htmlspecialchars(hostdeskPackage($hdAccess['package'] ?? null)['label']) ?> · Abo #<?= (int) $hdAccess['id'] ?> ·
                    <?= htmlspecialchars($hdAccess['name']) ?> &lt;<?= htmlspecialchars($hdAccess['email']) ?>&gt;
                    <?= $hdAccess['license_key'] ? ' · Lizenz <code class="font-mono">' . htmlspecialchars($hdAccess['license_key']) . '</code>' : '' ?></p>
            </div>
            <a href="?tab=hostdesk" class="text-sm text-gray-500 underline">Schließen</a>
        </div>
        <?php if (!empty($hdE['form'])): ?>
            <p class="bg-red-50 border border-red-200 text-red-800 px-3 py-2 rounded-lg mb-4 text-sm" role="alert"><?= htmlspecialchars($hdE['form']) ?></p>
        <?php endif; ?>
        <form method="POST" action="?tab=hostdesk&amp;zugang=<?= (int) $hdAccess['id'] ?>#zugang" class="grid gap-4 md:grid-cols-2" novalidate>
            <input type="hidden" name="action" value="hd_provision">
            <input type="hidden" name="hd_sub_id" value="<?= (int) $hdAccess['id'] ?>">
            <?php foreach (['instance_url' => ['Adresse der Instanz', 'url', 'Vollständig mit https://, so wie der Kunde sie öffnet.'],
                            'install_code' => ['Installationscode', 'text', 'Steht in storage/app/install-code.txt der Instanz (legt HostDesk beim ersten Aufruf von /install an).']] as $f => [$label, $type, $help]): ?>
            <div>
                <label for="hd-<?= $f ?>" class="block text-sm font-medium text-gray-700 mb-1"><?= $label ?></label>
                <input id="hd-<?= $f ?>" name="<?= $f ?>" type="<?= $type ?>" value="<?= htmlspecialchars($hdV[$f] ?? '') ?>" required
                       class="w-full border <?= isset($hdE[$f]) ? 'border-red-500' : 'border-gray-300' ?> rounded-lg px-3 py-2 text-sm font-mono"
                       aria-describedby="hd-<?= $f ?>-help<?= isset($hdE[$f]) ? ' hd-' . $f . '-error' : '' ?>"<?= isset($hdE[$f]) ? ' aria-invalid="true"' : '' ?>>
                <p id="hd-<?= $f ?>-help" class="text-xs text-gray-500 mt-1"><?= $help ?></p>
                <?php if (isset($hdE[$f])): ?><p id="hd-<?= $f ?>-error" class="text-xs text-red-700 mt-1"><?= htmlspecialchars($hdE[$f]) ?></p><?php endif; ?>
            </div>
            <?php endforeach; ?>
            <div class="md:col-span-2">
                <label for="hd-provision_note" class="block text-sm font-medium text-gray-700 mb-1">Hinweis an den Kunden <span class="font-normal text-gray-500">(optional)</span></label>
                <textarea id="hd-provision_note" name="provision_note" rows="3" maxlength="2000"
                          class="w-full border <?= isset($hdE['provision_note']) ? 'border-red-500' : 'border-gray-300' ?> rounded-lg px-3 py-2 text-sm"
                          aria-describedby="hd-provision_note-help"><?= htmlspecialchars($hdV['provision_note'] ?? '') ?></textarea>
                <p id="hd-provision_note-help" class="text-xs text-gray-500 mt-1">Steht in der Mail, zum Beispiel: „Bitte setzen Sie einen CNAME von panel.ihre-firma.de auf …“</p>
                <?php if (isset($hdE['provision_note'])): ?><p class="text-xs text-red-700 mt-1"><?= htmlspecialchars($hdE['provision_note']) ?></p><?php endif; ?>
            </div>
            <div class="md:col-span-2 flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-gray-100">
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="send_mail" value="1" <?= ($_SERVER['REQUEST_METHOD'] !== 'POST' || !empty($_POST['send_mail'])) ? 'checked' : '' ?> class="w-4 h-4">
                    Zugangs-Mail an <?= htmlspecialchars($hdAccess['email']) ?> senden<?= $hdAccess['access_sent_at'] ? ' (schon gesendet am ' . date('d.m.Y', strtotime($hdAccess['access_sent_at'])) . ')' : '' ?>
                </label>
                <button type="submit" class="bg-sky-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-sky-700">Zugang speichern</button>
            </div>
        </form>
    </section>
    <?php endif; ?>

    <!-- HostDesk Requests Table -->
    <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200">
                <tr>
                    <th class="px-4 py-3 text-left font-medium text-gray-600">Antragsteller</th>
                    <th class="px-4 py-3 text-left font-medium text-gray-600">Domain</th>
                    <th class="px-4 py-3 text-left font-medium text-gray-600">Adresse</th>
                    <th class="px-4 py-3 text-left font-medium text-gray-600">Abo / Rechnung</th>
                    <th class="px-4 py-3 text-left font-medium text-gray-600">Status</th>
                    <th class="px-4 py-3 text-left font-medium text-gray-600">Eingegangen</th>
                    <th class="px-4 py-3 text-left font-medium text-gray-600">Aktionen</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
            <?php if (empty($hdRequests)): ?>
                <tr><td colspan="7" class="px-4 py-8 text-center text-gray-400">Keine Anfragen gefunden</td></tr>
            <?php else: foreach ($hdRequests as $r): ?>
            <tr class="hover:bg-gray-50">
                <td class="px-4 py-3">
                    <div class="font-medium text-gray-900"><?= htmlspecialchars($r['name']) ?></div>
                    <div class="text-gray-400 text-xs"><?= htmlspecialchars($r['email']) ?></div>
                    <?php if ($r['company']): ?><div class="text-gray-400 text-xs"><?= htmlspecialchars($r['company']) ?></div><?php endif; ?>
                </td>
                <td class="px-4 py-3">
                    <code class="bg-gray-100 px-2 py-0.5 rounded text-xs font-mono"><?= htmlspecialchars($r['domain']) ?></code>
                    <div class="text-xs mt-1 <?= $r['package_key'] === 'bundle' ? 'font-semibold text-gray-800' : 'text-gray-500' ?>"><?= htmlspecialchars($r['package_label']) ?></div>
                </td>
                <td class="px-4 py-3 text-xs text-gray-500">
                    <?php if ($r['street']): ?>
                        <?= htmlspecialchars($r['street']) ?><br>
                        <?= htmlspecialchars($r['zip'] . ' ' . $r['city']) ?><br>
                        <?= htmlspecialchars($r['country'] ?? 'DE') ?>
                    <?php else: ?>
                        <span class="text-gray-300">–</span>
                    <?php endif; ?>
                </td>
                <td class="px-4 py-3 text-xs">
                    <?php
                    $subStatusMap = ['pending_payment'=>['Zahlung ausstehend','yellow'],'active'=>['Aktiv','green'],'cancelled'=>['Gekündigt','red'],'suspended'=>['Gesperrt','orange']];
                    if ($r['sub_status'] && isset($subStatusMap[$r['sub_status']])):
                        [$subLbl, $subC] = $subStatusMap[$r['sub_status']];
                    ?>
                    <span class="px-2 py-0.5 rounded bg-<?= $subC ?>-50 text-<?= $subC ?>-700 font-medium"><?= $subLbl ?></span>
                    <?php if ($r['sub_status'] === 'active' && $r['cancel_at_period_end']): ?>
                        <div class="text-red-700 mt-0.5 font-medium">kündigt zum <?= $r['current_period_end'] ? date('d.m.Y', strtotime($r['current_period_end'])) : 'Periodenende' ?></div>
                    <?php elseif ($r['sub_status'] === 'active' && $r['next_billing_date']): ?>
                        <div class="text-gray-400 mt-0.5">nächste Abbuchung: <?= date('d.m.Y', strtotime($r['next_billing_date'])) ?></div>
                    <?php endif; ?>
                    <?php if (in_array($r['sub_status'], ['active', 'cancelled', 'suspended'], true)): ?>
                        <div class="mt-1.5">
                        <?php $hdBtn = fn(string $act, string $label, string $cls = 'text-sky-700') => '<form method="POST" action="?tab=hostdesk" class="mt-1">'
                            . '<input type="hidden" name="action" value="' . $act . '"><input type="hidden" name="hd_sub_id" value="' . (int) $r['subscription_id'] . '">'
                            . '<button type="submit" class="' . $cls . ' underline font-medium">' . $label . '</button></form>'; ?>
                        <?php if ($r['provisioned_at']): ?>
                            <div class="text-gray-600">Bereitgestellt am <?= date('d.m.Y', strtotime($r['provisioned_at'])) ?></div>
                            <a href="<?= htmlspecialchars($r['instance_url']) ?>" target="_blank" rel="noopener" class="text-sky-600 underline break-all"><?= htmlspecialchars($r['instance_url']) ?></a>
                            <div class="text-gray-400"><?= $r['access_sent_at'] ? 'Zugang gesendet am ' . date('d.m.Y', strtotime($r['access_sent_at'])) : 'Zugang nicht per Mail gesendet' ?></div>
                            <?php if ($r['plesk_domain_id'] && !$r['cron_done_at'] && $r['sub_status'] === 'active'): ?>
                                <span class="inline-block mt-1 px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-medium">Cronjob offen</span>
                                <?= $hdBtn('hd_cron_done', 'Cronjob eingerichtet') ?>
                            <?php endif; ?>
                        <?php elseif ($r['sub_status'] === 'active' && $r['provision_status'] === 'pending'): ?>
                            <span class="px-2 py-0.5 rounded bg-sky-100 text-sky-800 font-medium">Wird angelegt</span>
                            <div class="text-gray-600 mt-0.5">Schritt: <?= htmlspecialchars(hostdeskInstanceStepLabel($r['provision_step'])) ?></div>
                            <?php if ($r['provision_error']): ?>
                                <div class="text-red-700 mt-0.5 break-words">Versuch <?= (int) $r['provision_attempts'] ?> fehlgeschlagen: <?= htmlspecialchars($r['provision_error']) ?></div>
                                <?php if ($r['provision_next_at']): ?><div class="text-gray-400">nächster Versuch <?= date('d.m. H:i', strtotime($r['provision_next_at'])) ?></div><?php endif; ?>
                            <?php endif; ?>
                            <?= $hdBtn('hd_auto_run', 'Jetzt ausführen') ?>
                        <?php elseif ($r['sub_status'] === 'active' && $r['provision_status'] === 'waiting_dns'): ?>
                            <span class="px-2 py-0.5 rounded bg-sky-100 text-sky-800 font-medium">Wartet auf DNS des Kunden</span>
                            <div class="text-gray-600 mt-0.5">A-Eintrag <?= htmlspecialchars($r['domain']) ?> → <?= htmlspecialchars((string) (new PleskService())->serverIp()) ?></div>
                            <?php if ($r['dns_mail_sent_at']): ?><div class="text-gray-400">Anleitung gesendet am <?= date('d.m.Y', strtotime($r['dns_mail_sent_at'])) ?></div><?php endif; ?>
                            <?= $hdBtn('hd_auto_run', 'Jetzt prüfen') ?>
                        <?php elseif ($r['sub_status'] === 'active' && $r['provision_status'] === 'failed'): ?>
                            <span class="px-2 py-0.5 rounded bg-red-100 text-red-800 font-medium">Bereitstellung fehlgeschlagen</span>
                            <div class="text-red-700 mt-0.5 break-words"><?= htmlspecialchars(hostdeskInstanceStepLabel($r['provision_step'])) ?>: <?= htmlspecialchars((string) $r['provision_error']) ?></div>
                            <?= $hdBtn('hd_auto_retry', 'Erneut versuchen') ?>
                        <?php elseif ($r['sub_status'] === 'active'): ?>
                            <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-medium">Bereitstellung offen</span>
                            <?php if (!$hdBlockers): ?><?= $hdBtn('hd_auto_start', 'Automatisch anlegen') ?><?php endif; ?>
                        <?php endif; ?>
                        <?php if ($r['sub_status'] === 'active'): ?>
                            <a href="?tab=hostdesk&amp;zugang=<?= (int) $r['subscription_id'] ?>#zugang" class="block mt-1 text-sky-700 underline font-medium">
                                <?= $r['provisioned_at'] ? 'Zugang ändern' : 'Zugang eintragen' ?>
                            </a>
                        <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($r['last_voucher']): ?>
                        <div class="text-green-700 mt-0.5 font-semibold"><?= htmlspecialchars($r['last_voucher']) ?></div>
                    <?php endif; ?>
                    <?php if ($r['payment_id']): ?>
                        <div class="mt-1">
                            <?php if ($r['payment_pdf_url']): ?>
                                <a href="<?= htmlspecialchars($r['payment_pdf_url']) ?>" target="_blank"
                                   class="text-xs text-sky-600 underline">PDF ansehen</a>
                                <span class="text-gray-300 mx-1">|</span>
                            <?php endif; ?>
                            <button type="button"
                                    onclick="openHdPdf(<?= $r['payment_id'] ?>, <?= htmlspecialchars(json_encode($r['payment_pdf_url'] ?? '')) ?>)"
                                    class="text-xs text-gray-400 hover:text-gray-600 underline">
                                <?= $r['payment_pdf_url'] ? 'Link ändern' : 'PDF-Link eintragen' ?>
                            </button>
                        </div>
                    <?php endif; ?>
                    <?php else: ?>
                        <span class="text-gray-300">–</span>
                    <?php endif; ?>
                </td>
                <td class="px-4 py-3">
                    <span class="px-2 py-1 rounded-full text-xs font-medium <?= $hdStatusColors[$r['status']] ?? '' ?>">
                        <?= $hdStatusLabels[$r['status']] ?? $r['status'] ?>
                    </span>
                </td>
                <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap"><?= date('d.m.Y H:i', strtotime($r['created_at'])) ?></td>
                <td class="px-4 py-3">
                    <div class="flex gap-2 flex-wrap">
                        <?php if ($r['status'] !== 'approved'): ?>
                        <button onclick="openHdAssign(<?= htmlspecialchars(json_encode($r)) ?>)"
                                class="text-xs px-2 py-1 rounded border border-sky-300 text-sky-600 hover:bg-sky-50">
                            Lizenz zuweisen
                        </button>
                        <?php endif; ?>
                        <?php if ($r['status'] === 'new'): ?>
                        <form method="POST" class="inline">
                            <input type="hidden" name="action" value="hd_status">
                            <input type="hidden" name="hd_id" value="<?= $r['id'] ?>">
                            <input type="hidden" name="hd_status" value="contacted">
                            <button class="text-xs px-2 py-1 rounded border border-yellow-300 text-yellow-600 hover:bg-yellow-50">Kontaktiert</button>
                        </form>
                        <?php endif; ?>
                        <?php if (!in_array($r['status'], ['approved','rejected'])): ?>
                        <form method="POST" class="inline" onsubmit="return confirm('Anfrage ablehnen?')">
                            <input type="hidden" name="action" value="hd_status">
                            <input type="hidden" name="hd_id" value="<?= $r['id'] ?>">
                            <input type="hidden" name="hd_status" value="rejected">
                            <button class="text-xs px-2 py-1 rounded border border-red-300 text-red-600 hover:bg-red-50">Ablehnen</button>
                        </form>
                        <?php endif; ?>
                        <?php if ($r['message']): ?>
                        <button onclick="showHdMsg(<?= htmlspecialchars(json_encode($r['message'])) ?>)"
                                class="text-xs px-2 py-1 rounded border border-gray-300 text-gray-500 hover:bg-gray-50" title="Nachricht">💬</button>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
        </div>
    </div>

    <?php else: /* ══ TAB: Lizenzen ══════════════════════════════════════════ */ ?>

    <!-- Stats -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
        <?php
        $statDefs = [
            ['label' => 'Gesamt',      'key' => 'total',     'color' => 'blue'],
            ['label' => 'Aktiv',       'key' => 'active',    'color' => 'green'],
            ['label' => 'Gesperrt',    'key' => 'suspended', 'color' => 'orange'],
            ['label' => 'Abgelaufen', 'key' => 'expired',   'color' => 'red'],
            ['label' => 'Ausstehend', 'key' => 'pending',   'color' => 'gray'],
        ];
        $colorMap = ['blue'=>['bg-blue-50','text-blue-700','text-blue-900'],'green'=>['bg-green-50','text-green-700','text-green-900'],'orange'=>['bg-orange-50','text-orange-700','text-orange-900'],'red'=>['bg-red-50','text-red-700','text-red-900'],'gray'=>['bg-gray-50','text-gray-600','text-gray-900']];
        foreach ($statDefs as $sd):
            [$bg, $label, $val] = $colorMap[$sd['color']];
        ?>
        <div class="<?= $bg ?> rounded-xl p-4">
            <p class="text-xs <?= $label ?> font-medium"><?= $sd['label'] ?></p>
            <p class="text-2xl font-bold <?= $val ?>"><?= $stats[$sd['key']] ?></p>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Filters -->
    <form method="GET" class="bg-white border border-gray-200 rounded-xl p-4 mb-6 flex flex-wrap gap-3">
        <input type="hidden" name="action" value="">
        <input name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Suche (Key, E-Mail, Domain)…"
               class="border border-gray-300 rounded-lg px-3 py-2 text-sm flex-1 min-w-48">
        <select name="status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
            <option value="">Alle Status</option>
            <?php foreach (['active'=>'Aktiv','suspended'=>'Gesperrt','expired'=>'Abgelaufen','pending'=>'Ausstehend'] as $v=>$l): ?>
                <option value="<?= $v ?>" <?= $filterStatus === $v ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
        </select>
        <select name="product_id" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
            <option value="">Alle Produkte</option>
            <?php foreach ($products as $p): ?>
                <option value="<?= $p['id'] ?>" <?= (string)$filterProduct === (string)$p['id'] ? 'selected' : '' ?>><?= htmlspecialchars($p['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium">Filtern</button>
        <a href="/admin/licenses" class="text-gray-500 px-3 py-2 text-sm hover:text-gray-700">Zurücksetzen</a>
    </form>

    <!-- Table -->
    <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Schlüssel</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Produkt</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Typ</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Kunde</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Domain / IP</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Status</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Gültig bis</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Erstellt</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-600">Aktionen</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php if (empty($licenses)): ?>
                    <tr><td colspan="9" class="px-4 py-8 text-center text-gray-400">Keine Lizenzen gefunden</td></tr>
                    <?php else: foreach ($licenses as $lic): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <code class="bg-gray-100 px-2 py-0.5 rounded text-xs font-mono"><?= htmlspecialchars($lic['license_key']) ?></code>
                        </td>
                        <td class="px-4 py-3">
                            <span><?= ($prodTypeIcons[$lic['product_type'] ?? ''] ?? '') ?> <?= htmlspecialchars($lic['product_name'] ?? '—') ?></span>
                        </td>
                        <td class="px-4 py-3"><?= $typeLabels[$lic['type']] ?? $lic['type'] ?></td>
                        <td class="px-4 py-3">
                            <?php if ($lic['user_email']): ?>
                                <div class="font-medium"><?= htmlspecialchars($lic['user_name'] ?? '') ?></div>
                                <div class="text-gray-400 text-xs"><?= htmlspecialchars($lic['user_email']) ?></div>
                            <?php else: ?>
                                <span class="text-gray-400">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600">
                            <?= htmlspecialchars($lic['domain'] ?? '') ?>
                            <?php if ($lic['allowed_ips']): ?>
                                <div class="text-gray-400"><?= htmlspecialchars(implode(', ', json_decode($lic['allowed_ips'], true) ?? [])) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-1 rounded-full text-xs font-medium <?= $statusColors[$lic['status']] ?? 'bg-gray-100 text-gray-600' ?>">
                                <?= ucfirst($lic['status']) ?>
                            </span>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600">
                            <?= $lic['expires_at'] ? date('d.m.Y', strtotime($lic['expires_at'])) : '<span class="text-green-600">Lebenslang</span>' ?>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-500"><?= date('d.m.Y', strtotime($lic['created_at'])) ?></td>
                        <td class="px-4 py-3">
                            <div class="flex gap-2">
                                <form method="POST" class="contents">
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?= (int)$lic['id'] ?>">
                                    <button type="submit"
                                       class="text-xs px-2 py-1 rounded border <?= $lic['status'] === 'active' ? 'border-orange-300 text-orange-600 hover:bg-orange-50' : 'border-green-300 text-green-600 hover:bg-green-50' ?>">
                                        <?= $lic['status'] === 'active' ? 'Sperren' : 'Aktivieren' ?>
                                    </button>
                                </form>
                                <button onclick="openEditModal(<?= htmlspecialchars(json_encode($lic)) ?>)"
                                        class="text-xs px-2 py-1 rounded border border-blue-300 text-blue-600 hover:bg-blue-50">
                                    Bearbeiten
                                </button>
                                <form method="POST" class="contents" onsubmit="return confirm('Lizenz wirklich löschen?')">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$lic['id'] ?>">
                                    <button type="submit"
                                       class="text-xs px-2 py-1 rounded border border-red-300 text-red-600 hover:bg-red-50">
                                        Löschen
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php endif; /* end tab */ ?>

</div><!-- end max-w-7xl -->

<!-- ── HostDesk Assign Modal ─────────────────────────────────────────────── -->
<div id="hdAssignModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-md max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between p-5 border-b sticky top-0 bg-white">
            <div>
                <h2 class="text-lg font-bold">Lizenz zuweisen</h2>
                <p class="text-sm text-gray-500">Betrag nach Paket; die Rechnung entsteht nach der Zahlung in Haben</p>
            </div>
            <button onclick="document.getElementById('hdAssignModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
        </div>
        <form method="POST" class="p-5 space-y-4">
            <input type="hidden" name="action" value="hd_assign">
            <input type="hidden" name="hd_id" id="hdAssignId">
            <input type="hidden" name="hd_user_id" id="hdAssignUserId" value="">

            <!-- Antragsteller-Info -->
            <div class="bg-gray-50 border border-gray-200 rounded-lg p-3 text-sm space-y-0.5">
                <div><span class="text-gray-400 w-16 inline-block">Name:</span> <span id="hdModalName" class="font-medium"></span></div>
                <div><span class="text-gray-400 w-16 inline-block">E-Mail:</span> <span id="hdModalEmail"></span></div>
                <div><span class="text-gray-400 w-16 inline-block">Domain:</span> <code id="hdModalDomain" class="text-xs bg-gray-200 px-1 rounded font-mono"></code></div>
                <div><span class="text-gray-400 w-16 inline-block">Paket:</span> <span id="hdModalPackage" class="font-medium"></span></div>
            </div>

            <!-- Kundenzuweisung Toggle -->
            <div>
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Rechnungsadresse</p>
                <div class="flex rounded-lg border border-gray-200 overflow-hidden text-sm">
                    <button type="button" id="hdTabForm"
                            onclick="hdSwitchTab('form')"
                            class="flex-1 py-2 font-medium transition bg-sky-500 text-white">
                        Aus Antrag
                    </button>
                    <button type="button" id="hdTabUser"
                            onclick="hdSwitchTab('user')"
                            class="flex-1 py-2 font-medium transition bg-white text-gray-500 hover:bg-gray-50">
                        Bestehender Kunde
                    </button>
                </div>
            </div>

            <!-- Adresse aus Antrag -->
            <div id="hdAddrForm" class="space-y-1 text-sm">
                <div class="bg-amber-50 border border-amber-100 rounded-lg p-3 text-xs text-amber-700 mb-2">
                    Adresse aus dem Antragsformular – wurde vom Kunden selbst angegeben.
                </div>
                <div><span class="text-gray-400 w-20 inline-block">Straße:</span> <span id="hdModalStreet" class="text-gray-700"></span></div>
                <div><span class="text-gray-400 w-20 inline-block">PLZ / Ort:</span> <span id="hdModalZipCity" class="text-gray-700"></span></div>
                <div><span class="text-gray-400 w-20 inline-block">Land:</span> <span id="hdModalCountry" class="text-gray-700"></span></div>
            </div>

            <!-- Bestehender Kunde Dropdown -->
            <div id="hdAddrUser" class="hidden space-y-3">
                <div>
                    <input type="text" id="hdUserSearch" placeholder="Kunde suchen (Name oder E-Mail)…"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mb-1">
                    <select id="hdUserSelect" onchange="hdSelectUser(this)"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white">
                        <option value="">– Kunden auswählen –</option>
                        <?php foreach ($usersWithAddr as $u): ?>
                        <option value="<?= $u['id'] ?>"
                                data-name="<?= htmlspecialchars(trim($u['first_name'].' '.$u['last_name'])) ?>"
                                data-email="<?= htmlspecialchars($u['email']) ?>"
                                data-street="<?= htmlspecialchars($u['street'] ?? '') ?>"
                                data-zip="<?= htmlspecialchars($u['zip'] ?? '') ?>"
                                data-city="<?= htmlspecialchars($u['city'] ?? '') ?>"
                                data-country="<?= htmlspecialchars($u['country'] ?? 'DE') ?>">
                            <?= htmlspecialchars(trim($u['first_name'].' '.$u['last_name'])) ?>
                            (<?= htmlspecialchars($u['email']) ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <!-- Preview der gewählten Adresse -->
                <div id="hdUserPreview" class="hidden bg-gray-50 border border-gray-200 rounded-lg p-3 text-sm space-y-0.5">
                    <div><span class="text-gray-400 w-20 inline-block">Name:</span> <span id="hdUserName" class="font-medium text-gray-800"></span></div>
                    <div><span class="text-gray-400 w-20 inline-block">E-Mail:</span> <span id="hdUserEmail" class="text-gray-700"></span></div>
                    <div id="hdUserAddrRow"><span class="text-gray-400 w-20 inline-block">Adresse:</span> <span id="hdUserAddr" class="text-gray-700"></span></div>
                    <div id="hdUserNoAddr" class="hidden text-amber-600 text-xs">⚠ Keine Rechnungsadresse hinterlegt – Rechnung wird ohne Adresse erstellt.</div>
                </div>
            </div>

            <div class="flex gap-3 pt-2">
                <button type="button" onclick="document.getElementById('hdAssignModal').classList.add('hidden')"
                        class="flex-1 border border-gray-300 text-gray-700 px-4 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">Abbrechen</button>
                <button type="submit"
                        class="flex-1 bg-sky-500 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-sky-600">
                    Zuweisen & Rechnung erstellen
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ── HostDesk PDF-Link Modal ────────────────────────────────────────────── -->
<div id="hdPdfModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-md p-5">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-bold text-gray-900">PDF-Link eintragen</h3>
            <button onclick="document.getElementById('hdPdfModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="hd_set_pdf">
            <input type="hidden" name="tab" value="hostdesk">
            <input type="hidden" name="hd_payment_id" id="hdPdfPaymentId">
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">PDF-URL</label>
                <input type="url" name="hd_pdf_url" id="hdPdfUrl"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-sky-500 focus:border-sky-500"
                       placeholder="https://...">
                <p class="text-xs text-gray-400 mt-1">Link zur Rechnungs-PDF (wird nach der Zahlung automatisch aus Haben gesetzt)</p>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('hdPdfModal').classList.add('hidden')"
                        class="px-4 py-2 text-sm border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">Abbrechen</button>
                <button type="submit" class="px-4 py-2 text-sm bg-sky-600 text-white rounded-lg hover:bg-sky-700">Speichern</button>
            </div>
        </form>
    </div>
</div>

<!-- ── HostDesk Message Modal ─────────────────────────────────────────────── -->
<div id="hdMsgModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-sm p-5">
        <div class="flex items-center justify-between mb-3">
            <h3 class="font-bold text-gray-900">Nachricht</h3>
            <button onclick="document.getElementById('hdMsgModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
        </div>
        <p id="hdMsgText" class="text-sm text-gray-600 whitespace-pre-wrap leading-relaxed"></p>
    </div>
</div>

<script>
function openHdAssign(r) {
    document.getElementById('hdAssignId').value          = r.id;
    document.getElementById('hdModalName').textContent   = r.name;
    document.getElementById('hdModalEmail').textContent  = r.email;
    document.getElementById('hdModalDomain').textContent = r.domain;
    document.getElementById('hdModalPackage').textContent = r.package_label;
    document.getElementById('hdModalStreet').textContent  = r.street  || '–';
    document.getElementById('hdModalZipCity').textContent = ((r.zip||'') + ' ' + (r.city||'')).trim() || '–';
    document.getElementById('hdModalCountry').textContent = r.country || 'DE';
    // Reset to "Aus Antrag" tab
    hdSwitchTab('form');
    // Reset user selection
    document.getElementById('hdUserSelect').value = '';
    document.getElementById('hdUserSearch').value = '';
    document.getElementById('hdUserPreview').classList.add('hidden');
    document.getElementById('hdAssignUserId').value = '';
    // Restore all options in case search was active
    hdRestoreUserOptions();
    document.getElementById('hdAssignModal').classList.remove('hidden');
}

function hdSwitchTab(tab) {
    const isUser = tab === 'user';
    document.getElementById('hdTabForm').className = 'flex-1 py-2 font-medium transition ' +
        (isUser ? 'bg-white text-gray-500 hover:bg-gray-50' : 'bg-sky-500 text-white');
    document.getElementById('hdTabUser').className = 'flex-1 py-2 font-medium transition ' +
        (isUser ? 'bg-sky-500 text-white' : 'bg-white text-gray-500 hover:bg-gray-50');
    document.getElementById('hdAddrForm').classList.toggle('hidden', isUser);
    document.getElementById('hdAddrUser').classList.toggle('hidden', !isUser);
    if (!isUser) {
        // Clear user override when switching back
        document.getElementById('hdAssignUserId').value = '';
    }
}

function hdSelectUser(sel) {
    const opt     = sel.options[sel.selectedIndex];
    const userId  = sel.value;
    const preview = document.getElementById('hdUserPreview');

    if (!userId) {
        preview.classList.add('hidden');
        document.getElementById('hdAssignUserId').value = '';
        return;
    }

    document.getElementById('hdAssignUserId').value = userId;
    document.getElementById('hdUserName').textContent  = opt.dataset.name  || '';
    document.getElementById('hdUserEmail').textContent = opt.dataset.email || '';

    const street  = opt.dataset.street  || '';
    const zip     = opt.dataset.zip     || '';
    const city    = opt.dataset.city    || '';
    const country = opt.dataset.country || 'DE';

    if (street || city) {
        document.getElementById('hdUserAddr').textContent =
            [street, (zip + ' ' + city).trim(), country].filter(Boolean).join(', ');
        document.getElementById('hdUserAddrRow').classList.remove('hidden');
        document.getElementById('hdUserNoAddr').classList.add('hidden');
    } else {
        document.getElementById('hdUserAddrRow').classList.add('hidden');
        document.getElementById('hdUserNoAddr').classList.remove('hidden');
    }

    preview.classList.remove('hidden');
}

// Save all user-select options on page load for live-search restore
const _hdAllUserOpts = (() => {
    const sel = document.getElementById('hdUserSelect');
    return sel ? Array.from(sel.options).slice(1).map(o => ({
        value: o.value, text: o.text, label: o.text,
        name: o.dataset.name, email: o.dataset.email,
        street: o.dataset.street, zip: o.dataset.zip,
        city: o.dataset.city, country: o.dataset.country,
    })) : [];
})();

function hdRestoreUserOptions() {
    const sel = document.getElementById('hdUserSelect');
    if (!sel) return;
    while (sel.options.length > 1) sel.remove(1);
    _hdAllUserOpts.forEach(o => {
        const opt = new Option(o.label, o.value);
        opt.dataset.name    = o.name;
        opt.dataset.email   = o.email;
        opt.dataset.street  = o.street;
        opt.dataset.zip     = o.zip;
        opt.dataset.city    = o.city;
        opt.dataset.country = o.country;
        sel.add(opt);
    });
}

document.getElementById('hdUserSearch').addEventListener('input', function() {
    const q   = this.value.toLowerCase();
    const sel = document.getElementById('hdUserSelect');
    const prev = sel.value;
    while (sel.options.length > 1) sel.remove(1);
    const matches = q ? _hdAllUserOpts.filter(o => o.text.toLowerCase().includes(q)) : _hdAllUserOpts;
    if (matches.length === 0) {
        sel.add(new Option('Keine Treffer', ''));
        document.getElementById('hdAssignUserId').value = '';
    } else {
        matches.forEach(o => {
            const opt = new Option(o.label, o.value);
            opt.dataset.name    = o.name;
            opt.dataset.email   = o.email;
            opt.dataset.street  = o.street;
            opt.dataset.zip     = o.zip;
            opt.dataset.city    = o.city;
            opt.dataset.country = o.country;
            sel.add(opt);
        });
        // Restore previous selection if still in results
        if (prev && Array.from(sel.options).some(o => o.value === prev)) {
            sel.value = prev;
        } else if (matches.length === 1) {
            // Auto-select when only one result
            sel.value = matches[0].value;
            hdSelectUser(sel);
        } else {
            sel.value = '';
            document.getElementById('hdAssignUserId').value = '';
        }
    }
});

// Validate before submit: if on user tab, a user must be selected
document.getElementById('hdAssignModal').querySelector('form').addEventListener('submit', function(e) {
    const isUserTab = !document.getElementById('hdAddrUser').classList.contains('hidden');
    if (isUserTab && !document.getElementById('hdAssignUserId').value) {
        e.preventDefault();
        alert('Bitte einen Kunden aus der Liste auswählen oder zum Tab "Aus Antrag" wechseln.');
    }
});

function showHdMsg(msg) {
    document.getElementById('hdMsgText').textContent = msg;
    document.getElementById('hdMsgModal').classList.remove('hidden');
}

function openHdPdf(paymentId, currentUrl) {
    document.getElementById('hdPdfPaymentId').value = paymentId;
    document.getElementById('hdPdfUrl').value = currentUrl || '';
    document.getElementById('hdPdfModal').classList.remove('hidden');
}
</script>

<!-- Create Modal -->
<div id="createModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-lg">
        <div class="flex items-center justify-between p-6 border-b">
            <h2 class="text-lg font-bold">Neue Lizenz erstellen</h2>
            <button onclick="document.getElementById('createModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
        </div>
        <form id="createForm" class="p-6 space-y-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Produkt *</label>
                <select name="product_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="">– Produkt wählen –</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?> (<?= $p['type'] ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Lizenztyp *</label>
                <select name="type" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" onchange="toggleExpiry(this.value)">
                    <option value="lifetime">♾️ Lebenslang</option>
                    <option value="subscription">🔄 Abonnement</option>
                    <option value="per_domain">🌐 Pro-Domain</option>
                </select>
            </div>
            <div id="expiryRow" class="hidden">
                <label class="block text-sm font-medium text-gray-700 mb-1">Laufzeit (Monate)</label>
                <input name="subscription_months" type="number" min="1" value="12" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Kunde (optional)</label>
                <select name="user_id" id="createUserSelect" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="">– Kein Kunde zugewiesen –</option>
                    <?php foreach ($users as $u): ?>
                        <option value="<?= $u['id'] ?>">
                            <?= htmlspecialchars(trim($u['first_name'] . ' ' . $u['last_name'])) ?>
                            (<?= htmlspecialchars($u['email']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="text-xs text-gray-400 mt-1">Der Lizenzschlüssel wird per E-Mail zugesendet, sobald ein Kunde ausgewählt wird.</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Domain (optional)</label>
                <input name="domain" type="text" placeholder="example.com" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Erlaubte IPs (kommagetrennt, optional)</label>
                <input name="allowed_ips" type="text" placeholder="1.2.3.4, 5.6.7.8" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Notizen (intern)</label>
                <textarea name="notes" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
            </div>
            <div id="createError" class="hidden text-red-600 text-sm"></div>
            <div class="flex gap-3 pt-2">
                <button type="submit" class="bg-blue-600 text-white px-5 py-2 rounded-lg text-sm font-medium hover:bg-blue-700 flex-1">Erstellen</button>
                <button type="button" onclick="document.getElementById('createModal').classList.add('hidden')"
                        class="border border-gray-300 text-gray-700 px-5 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">Abbrechen</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Modal -->
<div id="editModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-lg">
        <div class="flex items-center justify-between p-6 border-b">
            <h2 class="text-lg font-bold">Lizenz bearbeiten</h2>
            <button onclick="document.getElementById('editModal').classList.add('hidden')" class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
        </div>
        <form id="editForm" class="p-6 space-y-4">
            <input type="hidden" name="id" id="editId">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                <select name="status" id="editStatus" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="active">Aktiv</option>
                    <option value="suspended">Gesperrt</option>
                    <option value="expired">Abgelaufen</option>
                    <option value="pending">Ausstehend</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Domain</label>
                <input name="domain" id="editDomain" type="text" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Ablaufdatum (leer = lebenslang)</label>
                <input name="expires_at" id="editExpires" type="date" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Notizen</label>
                <textarea name="notes" id="editNotes" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
            </div>
            <div id="editError" class="hidden text-red-600 text-sm"></div>
            <div class="flex gap-3 pt-2">
                <button type="submit" class="bg-blue-600 text-white px-5 py-2 rounded-lg text-sm font-medium hover:bg-blue-700 flex-1">Speichern</button>
                <button type="button" onclick="document.getElementById('editModal').classList.add('hidden')"
                        class="border border-gray-300 text-gray-700 px-5 py-2 rounded-lg text-sm font-medium hover:bg-gray-50">Abbrechen</button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleExpiry(type) {
    document.getElementById('expiryRow').classList.toggle('hidden', type !== 'subscription');
}

// Live-Suche für Kunden-Dropdown (behält Auswahl beim Filtern)
(function() {
    const sel = document.getElementById('createUserSelect');
    if (!sel) return;

    // Alle Optionen (außer der ersten Leer-Option) einmalig speichern
    const allOptions = Array.from(sel.options).slice(1).map(o => ({
        value: o.value,
        text:  o.text.toLowerCase(),
        label: o.text,
    }));

    // Suche-Eingabe vor dem Select einfügen
    const wrapper = sel.parentElement;
    const search  = document.createElement('input');
    search.type        = 'text';
    search.placeholder = 'Kunde suchen…';
    search.className   = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mb-1';
    wrapper.insertBefore(search, sel);

    search.addEventListener('input', function() {
        const q            = this.value.toLowerCase();
        const prevValue    = sel.value; // Auswahl vor dem Neuaufbau merken
        while (sel.options.length > 1) sel.remove(1);
        const filtered = q ? allOptions.filter(o => o.text.includes(q)) : allOptions;
        filtered.forEach(o => {
            const opt = new Option(o.label, o.value);
            sel.add(opt);
        });
        if (filtered.length === 0) {
            sel.add(new Option('Keine Treffer', ''));
        }
        // Auswahl wiederherstellen, falls Option noch sichtbar ist
        if (prevValue) sel.value = prevValue;
    });
})();

function openEditModal(lic) {
    document.getElementById('editId').value      = lic.id;
    document.getElementById('editStatus').value  = lic.status;
    document.getElementById('editDomain').value  = lic.domain ?? '';
    document.getElementById('editNotes').value   = lic.notes  ?? '';
    document.getElementById('editExpires').value = lic.expires_at ? lic.expires_at.substring(0, 10) : '';
    document.getElementById('editModal').classList.remove('hidden');
}

// Create form submit
document.getElementById('createForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const fd    = new FormData(this);
    const data  = Object.fromEntries(fd.entries());

    // Leere Strings zu null konvertieren, damit der Backend-Typ stimmt
    if (!data.user_id)  delete data.user_id;   // kein Kunde ausgewählt → weglassen
    if (!data.domain)   delete data.domain;
    if (!data.notes)    delete data.notes;

    const ipRaw = data.allowed_ips;
    if (ipRaw) data.allowed_ips = ipRaw.split(',').map(s => s.trim()).filter(Boolean);
    else delete data.allowed_ips;

    const btn = this.querySelector('button[type="submit"]');
    btn.disabled    = true;
    btn.textContent = 'Erstelle…';

    try {
        const r    = await fetch('/api/admin/licenses', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(data),
        });
        const json = await r.json();
        if (json.success) {
            alert('✅ Lizenz erstellt: ' + json.license_key);
            location.reload();
        } else {
            const err = document.getElementById('createError');
            err.textContent = json.error ?? 'Fehler';
            err.classList.remove('hidden');
            btn.disabled    = false;
            btn.textContent = 'Erstellen';
        }
    } catch (e) {
        btn.disabled    = false;
        btn.textContent = 'Erstellen';
        alert('Netzwerkfehler: ' + e.message);
    }
});

// Edit form submit
document.getElementById('editForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const fd   = new FormData(this);
    const id   = fd.get('id');
    const data = Object.fromEntries(fd.entries());
    delete data.id;

    const r = await fetch('/api/admin/licenses/' + id, {
        method: 'PUT',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(data),
    });
    const json = await r.json();
    if (json.success) {
        location.reload();
    } else {
        const err = document.getElementById('editError');
        err.textContent = json.error ?? 'Fehler';
        err.classList.remove('hidden');
    }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/admin-layout.php';
?>	
</body>
</html>
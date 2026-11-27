<?php
/**
 * Mollie Webhook – HostDesk Subscription Payments
 * On confirmed payment:
 *  - Activates / renews the subscription
 *  - Creates or extends the license key (via LicenseService)
 *  - Creates a Lexware invoice
 *  - Sends an activation/receipt email including the license key
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/mollie.php';
require_once __DIR__ . '/../../includes/LexwareService.php';
require_once __DIR__ . '/../../includes/LicenseService.php';

error_log('[HostDesk Webhook] Received webhook call');

$paymentId = $_POST['id'] ?? null;
if (!$paymentId) {
    error_log('[HostDesk Webhook] No payment ID received');
    http_response_code(400);
    exit;
}

try {
    $db     = getDB();
    $pdo    = $db->getConnection();
    $mollie = new MollieService();

    // Fetch payment from Mollie
    $payment = $mollie->getPayment($paymentId);
    if (!$payment) {
        error_log('[HostDesk Webhook] Payment not found: ' . $paymentId);
        http_response_code(404);
        exit;
    }

    error_log('[HostDesk Webhook] Payment status: ' . $payment['status']);

    $metadata = $payment['metadata'] ?? [];
    if (($metadata['type'] ?? '') !== 'hostdesk_subscription') {
        http_response_code(200);
        exit;
    }

    $subscriptionId = (int)($metadata['subscription_id'] ?? 0);
    $requestId      = (int)($metadata['request_id']      ?? 0);

    if (!$subscriptionId) {
        error_log('[HostDesk Webhook] Missing subscription_id in metadata');
        http_response_code(400);
        exit;
    }

    // Load or insert local payment record
    $lpStmt = $pdo->prepare("SELECT * FROM hostdesk_payments WHERE mollie_payment_id = ?");
    $lpStmt->execute([$paymentId]);
    $localPayment = $lpStmt->fetch(PDO::FETCH_ASSOC);

    if (!$localPayment) {
        $pdo->prepare("INSERT INTO hostdesk_payments (subscription_id, mollie_payment_id, amount, status) VALUES (?, ?, 30.00, ?)")
            ->execute([$subscriptionId, $paymentId, $payment['status']]);
        $localPaymentId = (int)$pdo->lastInsertId();
    } else {
        $localPaymentId = (int)$localPayment['id'];
        $pdo->prepare("UPDATE hostdesk_payments SET status = ? WHERE id = ?")
            ->execute([$payment['status'], $localPaymentId]);
    }

    if ($payment['status'] !== 'paid') {
        http_response_code(200);
        exit;
    }

    // ── Load subscription ─────────────────────────────────────────────────────
    $subStmt = $pdo->prepare("SELECT * FROM hostdesk_subscriptions WHERE id = ?");
    $subStmt->execute([$subscriptionId]);
    $sub = $subStmt->fetch(PDO::FETCH_ASSOC);

    if (!$sub) {
        error_log('[HostDesk Webhook] Subscription not found: ' . $subscriptionId);
        http_response_code(500);
        exit;
    }

    $isFirstPayment = ($sub['current_period_start'] === null);
    $nextBilling    = date('Y-m-d', strtotime('+1 month'));

    // ── Activate / renew subscription ─────────────────────────────────────────
    $pdo->prepare("UPDATE hostdesk_subscriptions
        SET status = 'active',
            mollie_mandate_id    = ?,
            current_period_start = CURDATE(),
            current_period_end   = ?,
            next_billing_date    = ?
        WHERE id = ?")
        ->execute([
            $payment['mandateId'] ?? $sub['mollie_mandate_id'],
            $nextBilling,
            $nextBilling,
            $subscriptionId,
        ]);

    $pdo->prepare("UPDATE hostdesk_payments SET status='paid', paid_at=NOW() WHERE id=?")
        ->execute([$localPaymentId]);

    // ── Find the registered user matching this email (if any) ─────────────────
    $userStmt = $pdo->prepare("SELECT id, lexware_contact_id FROM users WHERE email = ? LIMIT 1");
    $userStmt->execute([$sub['email']]);
    $matchedUser   = $userStmt->fetch(PDO::FETCH_ASSOC);
    $matchedUserId = $matchedUser['id'] ?? null;
    $lexContactId  = $matchedUser['lexware_contact_id'] ?? null;

    // Back-fill user_id on subscription if missing (allows dashboard lookup)
    if ($matchedUserId && empty($sub['user_id'])) {
        $pdo->prepare("UPDATE hostdesk_subscriptions SET user_id = ? WHERE id = ?")
            ->execute([$matchedUserId, $subscriptionId]);
    }

    // ── Create / extend license ───────────────────────────────────────────────
    $licenseKey = $sub['license_key'] ?? null;
    $svc        = new LicenseService($pdo);

    // Find or auto-create the HostDesk license product
    $productStmt = $pdo->prepare("SELECT id FROM license_products WHERE slug = 'hostdesk' LIMIT 1");
    $productStmt->execute();
    $productId = $productStmt->fetchColumn();
    if (!$productId) {
        $pdo->prepare("INSERT INTO license_products (name, slug, description, type, price_monthly, active)
                       VALUES ('HostDesk Lizenz', 'hostdesk', 'HostDesk Hosting-Panel Lizenz – Dohmeyer Systems', 'software', 30.00, 1)")
            ->execute();
        $productId = (int)$pdo->lastInsertId();
        error_log('[HostDesk Webhook] Created license product: ' . $productId);
    }

    if ($isFirstPayment || !$licenseKey) {
        // First payment → create a new license key
        $result = $svc->createLicense([
            'product_id'         => $productId,
            'type'               => 'subscription',
            'subscription_months'=> 1,
            'domain'             => $sub['domain'],
            'user_id'            => $matchedUserId,
            'notes'              => 'HostDesk Abo – ' . $sub['email'],
        ]);
        if ($result['success']) {
            $licenseKey = $result['license_key'];
            $pdo->prepare("UPDATE hostdesk_subscriptions SET license_key = ? WHERE id = ?")
                ->execute([$licenseKey, $subscriptionId]);
            error_log('[HostDesk Webhook] License created: ' . $licenseKey);
        } else {
            error_log('[HostDesk Webhook] License creation failed: ' . ($result['error'] ?? '?'));
        }
    } else {
        // Renewal → extend existing license by 1 month
        $pdo->prepare("UPDATE licenses SET expires_at = DATE_ADD(GREATEST(expires_at, NOW()), INTERVAL 1 MONTH), status = 'active' WHERE license_key = ?")
            ->execute([$licenseKey]);
        error_log('[HostDesk Webhook] License renewed: ' . $licenseKey);
    }

    // ── Create Lexware invoice ────────────────────────────────────────────────
    $invoiceId = $voucherNumber = null;
    try {
        $lexware = new LexwareService();
        if (!$lexware->isConfigured()) {
            error_log('[HostDesk Webhook] Lexware not configured – skipping invoice');
        } else {
            $nameParts   = explode(' ', $sub['name'], 2);
            $invoiceData = [
                'date'              => date('Y-m-d'),
                'first_name'        => $nameParts[0],
                'last_name'         => $nameParts[1] ?? '',
                'company'           => $sub['company'] ?? '',
                'email'             => $sub['email'],
                'country'           => $sub['country'] ?: 'DE',
                'street'            => $sub['street'] ?? '',
                'zip'               => $sub['zip']    ?? '',
                'city'              => $sub['city']   ?? '',
                'title'             => 'HostDesk Lizenz',
                'service_name'      => 'HostDesk Lizenz (monatlich)',
                'description'       => 'HostDesk Hosting-Panel Lizenz für ' . $sub['domain'] . ' – Dohmeyer Systems',
                'amount'            => 30.00,
                'payment_term_days' => 0,
                'introduction'      => 'Vielen Dank für Ihre Zahlung. Anbei Ihre Rechnung für die HostDesk Lizenz.',
                'remark'            => 'Diese Rechnung ist bereits beglichen. Vielen Dank!',
            ];
            if ($lexContactId) {
                $invoiceData['contact_id'] = $lexContactId;
            }

            $lxResult = $lexware->createInvoice($invoiceData, true);
            if ($lxResult['success'] && !empty($lxResult['invoice_id'])) {
                $invoiceId     = $lxResult['invoice_id'];
                $voucherNumber = $lxResult['voucher_number'] ?? null;

                // Lexware often omits voucherNumber in the POST response – fetch to get it
                if (empty($voucherNumber)) {
                    $fetchResult = $lexware->getInvoice($invoiceId);
                    if ($fetchResult['success']) {
                        $voucherNumber = $fetchResult['data']['voucherNumber'] ?? null;
                    }
                }

                // Note: markInvoicePaidWithDetails is not used here – the
                // /invoices/{id}/payments endpoint does not exist in Lexware Office API.
                // The invoice is finalized (open) and Lexware shows it as paid
                // once reconciled via bank import.

                $pdo->prepare("UPDATE hostdesk_payments SET lexware_invoice_id=?, lexware_voucher_number=? WHERE id=?")
                    ->execute([$invoiceId, $voucherNumber, $localPaymentId]);
                error_log('[HostDesk Webhook] Lexware invoice created: ' . $voucherNumber . ' (ID: ' . $invoiceId . ')');
            } else {
                $details = !empty($lxResult['data']['details']) ? json_encode($lxResult['data']['details']) : '';
                error_log('[HostDesk Webhook] Lexware error: ' . ($lxResult['error'] ?? '?') . ' HTTP ' . ($lxResult['http_code'] ?? '?') . ($details ? ' | ' . $details : ''));
            }
        }
    } catch (\Exception $e) {
        error_log('[HostDesk Webhook] Lexware exception: ' . $e->getMessage());
    }

    // ── Send email with license key ───────────────────────────────────────────
    try {
        require_once __DIR__ . '/../../includes/PHPMailer/Exception.php';
        require_once __DIR__ . '/../../includes/PHPMailer/PHPMailer.php';
        require_once __DIR__ . '/../../includes/PHPMailer/SMTP.php';

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USERNAME;
        $mail->Password   = SMTP_PASSWORD;
        $mail->SMTPSecure = SMTP_ENCRYPTION === 'ssl'
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
            : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port    = SMTP_PORT;
        $mail->CharSet = 'UTF-8';

        $mail->setFrom(SMTP_USERNAME, 'Dohmeyer Systems');
        $mail->addAddress($sub['email'], $sub['name']);
        $mail->isHTML(true);

        $firstName = explode(' ', $sub['name'])[0];
        $mail->Subject = $isFirstPayment
            ? '✅ Deine HostDesk Lizenz ist aktiv – Lizenzschlüssel'
            : '✅ HostDesk verlängert – Zahlung erhalten';

        $keyBlock = $licenseKey
            ? '<div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:16px 20px;margin:20px 0;text-align:center;">
                 <p style="margin:0 0 6px;font-size:12px;color:#16a34a;font-weight:700;text-transform:uppercase;letter-spacing:.05em;">Dein Lizenzschlüssel</p>
                 <p style="margin:0;font-size:22px;font-weight:700;color:#111827;letter-spacing:.1em;font-family:monospace;">' . htmlspecialchars($licenseKey) . '</p>
                 <p style="margin:6px 0 0;font-size:12px;color:#6b7280;">Bitte sicher aufbewahren – wird zur Aktivierung von HostDesk benötigt</p>
               </div>'
            : '';

        $invoiceRow = $voucherNumber
            ? '<tr style="background:#f9fafb;"><td style="padding:10px 16px;color:#6b7280;border-top:1px solid #e5e7eb;">Rechnungsnr.</td><td style="padding:10px 16px;border-top:1px solid #e5e7eb;">' . htmlspecialchars($voucherNumber) . '</td></tr>'
            : '';

        $dashboardLink = $matchedUserId
            ? '<p style="margin:16px 0 0;font-size:13px;color:#374151;">Rechnungen einsehen: <a href="' . SITE_URL . '/dashboard/invoices" style="color:#0ea5e9;">' . SITE_URL . '/dashboard/invoices</a></p>'
            : '';

        $mail->Body = '
<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"></head>
<body style="margin:0;padding:0;background:#f3f4f6;font-family:Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:40px 0;">
  <tr><td align="center">
    <table width="580" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.08);">
      <tr><td style="background:#059669;padding:32px 40px;">
        <p style="margin:0;font-size:22px;font-weight:700;color:#ffffff;">✅ Zahlung erhalten</p>
        <p style="margin:6px 0 0;font-size:14px;color:#a7f3d0;">Dohmeyer Systems – HostDesk Lizenz aktiv</p>
      </td></tr>
      <tr><td style="padding:36px 40px;">
        <p style="margin:0 0 12px;font-size:15px;color:#374151;">Hallo <strong>' . htmlspecialchars($firstName) . '</strong>,</p>
        <p style="margin:0 0 4px;font-size:15px;color:#374151;">deine Zahlung für die <strong>HostDesk Lizenz</strong> (<code style="background:#f1f5f9;padding:2px 6px;border-radius:4px;font-size:13px;">' . htmlspecialchars($sub['domain']) . '</code>) ist eingegangen.</p>
        ' . $keyBlock . '
        <table cellpadding="0" cellspacing="0" style="width:100%;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;font-size:14px;margin:0 0 12px;">
          <tr style="background:#f9fafb;"><td style="padding:10px 16px;color:#6b7280;width:150px;">Produkt</td><td style="padding:10px 16px;font-weight:600;">HostDesk Lizenz (monatlich)</td></tr>
          <tr><td style="padding:10px 16px;color:#6b7280;border-top:1px solid #e5e7eb;">Domain</td><td style="padding:10px 16px;border-top:1px solid #e5e7eb;">' . htmlspecialchars($sub['domain']) . '</td></tr>
          <tr style="background:#f9fafb;"><td style="padding:10px 16px;color:#6b7280;border-top:1px solid #e5e7eb;">Betrag</td><td style="padding:10px 16px;font-weight:700;color:#059669;border-top:1px solid #e5e7eb;">30,00 € bezahlt</td></tr>
          <tr><td style="padding:10px 16px;color:#6b7280;border-top:1px solid #e5e7eb;">Nächste Abbuchung</td><td style="padding:10px 16px;border-top:1px solid #e5e7eb;">' . date('d.m.Y', strtotime($nextBilling)) . '</td></tr>
          ' . $invoiceRow . '
        </table>
        ' . $dashboardLink . '
        <p style="margin:12px 0 0;font-size:13px;color:#9ca3af;">Fragen? <a href="mailto:' . SITE_EMAIL . '" style="color:#0ea5e9;">' . SITE_EMAIL . '</a></p>
      </td></tr>
      <tr><td style="background:#f9fafb;border-top:1px solid #e5e7eb;padding:16px 40px;text-align:center;">
        <p style="margin:0;font-size:12px;color:#9ca3af;">Dohmeyer Systems · ' . SITE_URL . '</p>
      </td></tr>
    </table>
  </td></tr>
</table>
</body></html>';

        $keyText = $licenseKey ? "\nLizenzschlüssel: $licenseKey\n" : '';
        $mail->AltBody = 'Hallo ' . $firstName . ', deine Zahlung für HostDesk (' . $sub['domain'] . ') ist eingegangen.' . $keyText . ' Nächste Abbuchung: ' . date('d.m.Y', strtotime($nextBilling)) . '. Fragen: ' . SITE_EMAIL;
        $mail->send();
    } catch (\Exception $e) {
        error_log('[HostDesk Webhook] Mail error: ' . $e->getMessage());
    }

    error_log('[HostDesk Webhook] Done – subscription ' . $subscriptionId . ($licenseKey ? ' | key: ' . $licenseKey : ''));
    http_response_code(200);

} catch (\Exception $e) {
    error_log('[HostDesk Webhook] Fatal: ' . $e->getMessage());
    http_response_code(500);
}
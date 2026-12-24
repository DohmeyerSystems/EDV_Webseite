<?php
// Load PHPMailer manually (no Composer required)
require_once __DIR__ . '/PHPMailer/Exception.php';
require_once __DIR__ . '/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class EmailService {
    private $pdo;
    private $fromEmail;
    private $fromName;

    public function __construct($pdo) {
        $this->pdo = $pdo;
        $this->fromEmail = SMTP_FROM_EMAIL;
        $this->fromName = SMTP_FROM_NAME;
    }
    
    /**
     * Send email verification email
     */
    public function sendVerificationEmail($userId, $userEmail, $userName, $verificationToken, ?string $redirect = null) {
        $subject = 'E-Mail-Adresse bestätigen - Dohmeyer-Systems';
        $message = $this->getVerificationEmailTemplate($userName, $verificationToken, $redirect);
        
        return $this->sendEmail($userId, $userEmail, $subject, $message, 'verification');
    }
    
    /**
     * Send registration confirmation email
     */
    public function sendRegistrationEmail($userId, $userEmail, $userName) {
        $subject = 'Willkommen bei Dohmeyer-Systems!';
        $message = $this->getRegistrationEmailTemplate($userName);
        
        return $this->sendEmail($userId, $userEmail, $subject, $message, 'registration');
    }
    
    /**
     * Send order confirmation email
     */
    public function sendOrderConfirmationEmail($userId, $userEmail, $userName, $orderDetails) {
        $subject = 'Bestellbestätigung - Auftrag #' . $orderDetails['order_id'];
        $message = $this->getOrderConfirmationTemplate($userName, $orderDetails);
        
        return $this->sendEmail($userId, $userEmail, $subject, $message, 'order_confirmation');
    }
    
    /**
     * Send project completion email
     */
    public function sendProjectCompletionEmail($userId, $userEmail, $userName, $projectDetails) {
        $subject = 'Projekt abgeschlossen - ' . $projectDetails['service_name'];
        $message = $this->getProjectCompletionTemplate($userName, $projectDetails);
        
        return $this->sendEmail($userId, $userEmail, $subject, $message, 'project_completion');
    }
    
    /**
     * Send order status update email
     */
    public function sendOrderStatusUpdateEmail($userId, $userEmail, $userName, $orderDetails, $newStatus) {
        $statusTexts = [
            'pending' => 'In Bearbeitung',
            'in_progress' => 'In Entwicklung',
            'completed' => 'Abgeschlossen',
            'delivered' => 'Ausgeliefert',
            'cancelled' => 'Storniert'
        ];
        
        $statusText = $statusTexts[$newStatus] ?? $newStatus;
        $subject = 'Status-Update: Auftrag #' . $orderDetails['order_id'] . ' - ' . $statusText;
        $message = $this->getOrderStatusUpdateTemplate($userName, $orderDetails, $newStatus, $statusText);
        
        return $this->sendEmail($userId, $userEmail, $subject, $message, 'order_status_update');
    }
    
    /**
     * Send payment confirmation email
     */
    public function sendPaymentConfirmationEmail($userId, $userEmail, $userName, $orderDetails) {
        $subject = 'Zahlung bestätigt - Auftrag #' . $orderDetails['order_id'];
        $message = $this->getPaymentConfirmationTemplate($userName, $orderDetails);
        
        return $this->sendEmail($userId, $userEmail, $subject, $message, 'payment_confirmation');
    }
    
    /**
     * Send 2FA setup email
     */
    public function send2FASetupEmail($userId, $userEmail, $userName) {
        $subject = 'Zwei-Faktor-Authentifizierung aktiviert';
        $message = $this->get2FASetupTemplate($userName);

        return $this->sendEmail($userId, $userEmail, $subject, $message, '2fa_setup');
    }

    /**
     * Send password reset email
     */
    public function sendPasswordResetEmail($userId, $userEmail, $userName, $resetToken) {
        $subject = 'Passwort zurücksetzen - Dohmeyer-Systems';
        $message = $this->getPasswordResetTemplate($userName, $resetToken);

        return $this->sendEmail($userId, $userEmail, $subject, $message, 'password_reset');
    }

    /**
     * Send quote email to customer
     * @param array|null $attachment Optional PDF attachment ['content' => binary, 'filename' => 'name.pdf']
     */
    public function sendQuoteEmail($userId, $userEmail, $userName, $quoteDetails, $attachment = null) {
        $subject = 'Ihr Angebot von Dohmeyer Systems - ' . ($quoteDetails['project_title'] ?? 'Projekt');
        $message = $this->getQuoteEmailTemplate($userName, $quoteDetails);

        $attachments = [];
        if ($attachment && !empty($attachment['content']) && !empty($attachment['filename'])) {
            $attachments[] = $attachment;
        }

        return $this->sendEmail($userId, $userEmail, $subject, $message, 'quote', $attachments);
    }

    /**
     * Rechnung zum angenommenen Angebot, wenn Haben sie nicht selbst versenden kann (kein Mail-Zugang dort)
     * $details: project_title, invoice_number, amount (Euro brutto), pay_link; $attachment wie bei sendQuoteEmail
     */
    public function sendQuoteInvoiceEmail($userId, $userEmail, $userName, array $details, $attachment = null) {
        $h = fn($v) => htmlspecialchars((string) $v);
        $number  = $details['invoice_number'] ?? '';
        $subject = 'Ihre Rechnung' . ($number !== '' ? ' ' . $number : '') . ' von Dohmeyer Systems';
        $message = '
        <div style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
            <h2 style="color: #2563eb;">Vielen Dank für Ihren Auftrag</h2>
            <p>Hallo ' . $h($userName ?: 'Kunde') . ',</p>
            <p>Sie haben mein Angebot für <strong>' . $h($details['project_title'] ?? 'Ihr Projekt') . '</strong> angenommen.
            Anbei erhalten Sie die Rechnung' . ($number !== '' ? ' <strong>' . $h($number) . '</strong>' : '') . ' über
            <strong>' . number_format((float) ($details['amount'] ?? 0), 2, ',', '.') . ' €</strong>.</p>
            <p style="text-align:center;margin:28px 0;">
                <a href="' . $h($details['pay_link']) . '" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;padding:12px 28px;border-radius:8px;font-weight:700;">Jetzt bezahlen</a>
            </p>
            <p>Sobald die Zahlung eingegangen ist, beginne ich mit der Umsetzung. Bei Fragen antworten Sie einfach auf diese E-Mail.</p>
            <p style="color: #666; font-size: 14px; margin-top: 32px;">Mit freundlichen Grüßen<br>Phil Dohmeyer · Dohmeyer Systems</p>
        </div>';

        $attachments = [];
        if ($attachment && !empty($attachment['content']) && !empty($attachment['filename'])) {
            $attachments[] = $attachment;
        }
        return $this->sendEmail($userId, $userEmail, $subject, $message, 'quote_invoice', $attachments);
    }

    /** Service-Abo gestartet (erste Zahlung über Stripe): Bestätigung an den Kunden, Hinweis an den Admin */
    public function sendServiceSubscriptionStartedEmail($userId, $userEmail, $userName, array $sub) {
        $h = fn($v) => htmlspecialchars((string) $v);
        $price = number_format((float) $sub['monthly_price'], 2, ',', '.') . ' €';
        $subject = 'Ihr Abo ' . $sub['service_name'] . ' ist gestartet';
        $message = '
        <div style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
            <h2 style="color: #2563eb;">Willkommen an Bord</h2>
            <p>Hallo ' . $h($userName ?: 'Kunde') . ',</p>
            <p>vielen Dank für Ihre Buchung von <strong>' . $h($sub['service_name']) . '</strong> für ' . $price . ' im Monat.
            Die Zahlung ist eingegangen, die Rechnung finden Sie im Kundenbereich unter „Rechnungen“.</p>
            <p>Ich melde mich innerhalb von 24 Stunden, um Zugänge und Prioritäten zu klären.</p>'
            . (($sub['customer_type'] ?? '') === 'business' ? '
            <p>Den Wartungsvertrag mit dem Vertrag zur Auftragsverarbeitung bekommen Sie in einer eigenen E-Mail zum Unterschreiben.
            Sie finden ihn auch im Kundenbereich unter „Verträge“. Mit der Arbeit an Ihrer Website beginne ich nach Ihrer Unterschrift.</p>' : '') . '
            <p>Das Abo ist monatlich kündbar, jederzeit im Kundenbereich unter „Abos“.</p>
            <p style="text-align:center;margin:28px 0;">
                <a href="' . $h(SITE_URL . '/dashboard/abos') . '" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;padding:12px 28px;border-radius:8px;font-weight:700;">Zu meinen Abos</a>
            </p>
            <p style="color: #666; font-size: 14px; margin-top: 32px;">Mit freundlichen Grüßen<br>Phil Dohmeyer · Dohmeyer Systems</p>
        </div>';
        $ok = $this->sendEmail($userId, $userEmail, $subject, $message, 'service_subscription');

        $adminEmail = defined('ADMIN_EMAIL') ? ADMIN_EMAIL : SMTP_FROM_EMAIL;
        $note = trim((string) ($sub['customer_note'] ?? ''));
        $adminMessage = '
        <div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;">
            <h2 style="color: #1a56db;">Neues Service-Abo</h2>
            <p><strong>' . $h($sub['service_name']) . '</strong>, ' . $price . ' / Monat (Abo ' . (int) $sub['id'] . ')</p>
            <p>Kunde: ' . $h($userName) . ' &lt;' . $h($userEmail) . '&gt;</p>
            <p>Hinweis des Kunden:<br>' . ($note !== '' ? nl2br($h($note)) : '–') . '</p>
            <p>Bitte innerhalb von 24 Stunden beim Kunden melden.</p>
        </div>';
        $this->sendEmail(null, $adminEmail, 'Neues Service-Abo: ' . $sub['service_name'], $adminMessage, 'admin_service_subscription');
        return $ok;
    }

    /** Lizenz-Abo gestartet (erste Zahlung über Stripe): Schlüssel und nächster Schritt (Bindung eintragen) */
    public function sendLicenseSubscriptionStartedEmail($userId, $userEmail, $userName, string $productName, string $licenseKey) {
        $h = fn($v) => htmlspecialchars((string) $v);
        $subject = 'Ihre Lizenz für ' . $productName;
        $message = '
        <div style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
            <p>Hallo ' . $h($userName ?: 'Kunde') . ',</p>
            <p>vielen Dank für Ihre Bestellung. Die Zahlung ist eingegangen, Ihre Lizenz für <strong>' . $h($productName) . '</strong> ist angelegt:</p>
            <p style="font-family: monospace; font-size: 20px; letter-spacing: .1em; padding: 12px 16px; background: #f4f1ea; border-radius: 8px; text-align: center;">' . $h($licenseKey) . '</p>
            <p>Damit sie funktioniert, tragen Sie bitte im Kundenbereich die Domain oder IP-Adresse Ihres Servers ein. Dort laden Sie auch die aktuelle Version herunter.</p>
            <p style="text-align:center;margin:28px 0;">
                <a href="' . $h(SITE_URL . '/dashboard/licenses') . '" style="display:inline-block;background:#2563eb;color:#ffffff;text-decoration:none;padding:12px 28px;border-radius:8px;font-weight:700;">Zu meinen Lizenzen</a>
            </p>
            <p>Die Rechnung finden Sie im Kundenbereich unter „Rechnungen“. Das Abo ist monatlich kündbar, jederzeit bei der Lizenz im Kundenbereich.</p>
            <p style="color: #666; font-size: 14px; margin-top: 32px;">Mit freundlichen Grüßen<br>Phil Dohmeyer · Dohmeyer Systems</p>
        </div>';
        return $this->sendEmail($userId, $userEmail, $subject, $message, 'license_subscription');
    }

    /** Fertig gebaute Mail an einen Kunden senden und protokollieren (Vorlagen außerhalb, z. B. includes/hostdesk-provisioning.php) */
    public function sendCustomerEmail($userId, string $toEmail, string $subject, string $message, string $type): bool {
        return $this->sendEmail($userId, $toEmail, $subject, $message, $type);
    }

    /**
     * Send ticket confirmation email to customer
     */
    public function sendTicketConfirmationEmail($toEmail, $name, $ticketData) {
        $subject = 'Ticket erstellt - ' . $ticketData['subject'] . ' [#' . ($ticketData['ticket_ref'] ?? strtoupper(substr($ticketData['ticket_hash'], 0, 8))) . ']';
        $message = $this->getTicketConfirmationTemplate($name, $ticketData);
        // Use email as user_id placeholder – email_notifications.user_id is NOT NULL
        $guestId = 'guest:' . substr($ticketData['ticket_hash'], 0, 16);
        return $this->sendEmail($guestId, $toEmail, $subject, $message, 'ticket_confirmation');
    }

    /**
     * Send ticket notification email to admin
     */
    public function sendTicketAdminNotification($ticketData) {
        $adminEmail = defined('ADMIN_EMAIL') ? ADMIN_EMAIL : SMTP_FROM_EMAIL;
        $subject = 'Neues Support-Ticket - ' . $ticketData['subject'] . ' [' . strtoupper($ticketData['priority']) . ']';
        $message = $this->getTicketAdminTemplate($ticketData);
        // Use a fixed system id – email_notifications.user_id is NOT NULL
        $guestId = 'guest:' . substr($ticketData['ticket_hash'], 0, 16);
        return $this->sendEmail($guestId, $adminEmail, $subject, $message, 'ticket_admin_notification');
    }

    /**
     * Ticket confirmation email template for customer
     */
    private function getTicketConfirmationTemplate($name, $ticketData) {
        $ticketId = ($ticketData['ticket_ref'] ?? strtoupper(substr($ticketData['ticket_hash'], 0, 8)));
        $ticketUrl = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'dohmeyer-systems.de') . '/ticket?hash=' . $ticketData['ticket_hash'];
        $priorityLabels = ['low' => 'Niedrig', 'medium' => 'Mittel', 'high' => 'Hoch', 'urgent' => 'Dringend'];
        $priorityLabel = $priorityLabels[$ticketData['priority']] ?? $ticketData['priority'];

        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Ticket erstellt - Dohmeyer-Systems</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; background: #f8fafc;'>
            <div style='max-width: 600px; margin: 0 auto; padding: 20px;'>
                <div style='text-align: center; margin-bottom: 30px;'>
                    <h1 style='color: #2563eb;'>Dohmeyer-Systems</h1>
                </div>

                <div style='background: white; border-radius: 12px; padding: 32px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);'>
                    <h2 style='color: #1e3a8a; margin-top: 0;'>Ihr Support-Ticket wurde erstellt</h2>

                    <p>Hallo " . htmlspecialchars($name) . ",</p>

                    <p>Ihr Support-Ticket wurde erfolgreich erstellt. Ich melde mich innerhalb von 24 Stunden bei Ihnen.</p>

                    <div style='background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 20px; margin: 20px 0;'>
                        <h3 style='color: #1d4ed8; margin-top: 0; font-size: 14px; text-transform: uppercase; letter-spacing: 0.05em;'>Ihre Ticket-Referenz</h3>
                        <p style='font-family: monospace; font-size: 22px; font-weight: bold; color: #1e3a8a; margin: 0; letter-spacing: 0.1em;'>#" . $ticketId . "</p>
                        <p style='margin: 8px 0 0; font-size: 13px; color: #6b7280;'>Bewahren Sie diese Nummer sorgfältig auf.</p>
                    </div>

                    <table style='width: 100%; border-collapse: collapse; margin: 20px 0;'>
                        <tr>
                            <td style='padding: 10px; border-bottom: 1px solid #e5e7eb; font-weight: bold; width: 35%;'>Betreff:</td>
                            <td style='padding: 10px; border-bottom: 1px solid #e5e7eb;'>" . htmlspecialchars($ticketData['subject']) . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 10px; border-bottom: 1px solid #e5e7eb; font-weight: bold;'>Priorität:</td>
                            <td style='padding: 10px; border-bottom: 1px solid #e5e7eb;'>" . $priorityLabel . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 10px; font-weight: bold;'>Erstellt am:</td>
                            <td style='padding: 10px;'>" . date('d.m.Y H:i') . " Uhr</td>
                        </tr>
                    </table>

                    <div style='text-align: center; margin: 28px 0;'>
                        <a href='" . $ticketUrl . "' style='background: #2563eb; color: white; padding: 14px 32px; text-decoration: none; border-radius: 8px; font-weight: bold; display: inline-block;'>
                            Ticket verfolgen
                        </a>
                    </div>

                    <p style='font-size: 13px; color: #6b7280;'>
                        Sie können Ihr Ticket jederzeit über den obigen Link oder direkt unter
                        <a href='/ticket' style='color: #2563eb;'>dohmeyer-systems.de/ticket</a> mit Ihrem Ticket-Hash aufrufen.
                    </p>
                </div>

                <p style='color: #9ca3af; font-size: 12px; text-align: center; margin-top: 24px;'>
                    Diese E-Mail wurde automatisch generiert.<br>Phil Dohmeyer · Dohmeyer Systems
                </p>
            </div>
        </body>
        </html>";
    }

    /**
     * Ticket admin notification template
     */
    private function getTicketAdminTemplate($ticketData) {
        $ticketId = ($ticketData['ticket_ref'] ?? strtoupper(substr($ticketData['ticket_hash'], 0, 8)));
        $priorityColors = ['low' => '#10b981', 'medium' => '#f59e0b', 'high' => '#f97316', 'urgent' => '#ef4444'];
        $priorityLabels = ['low' => 'Niedrig', 'medium' => 'Mittel', 'high' => 'Hoch', 'urgent' => 'Dringend'];
        $priorityColor = $priorityColors[$ticketData['priority']] ?? '#6b7280';
        $priorityLabel = $priorityLabels[$ticketData['priority']] ?? $ticketData['priority'];

        return "
        <!DOCTYPE html>
        <html>
        <head><meta charset='UTF-8'><title>Neues Support-Ticket</title></head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
            <div style='max-width: 600px; margin: 0 auto; padding: 20px;'>
                <h2 style='color: #1e3a8a;'>Neues Support-Ticket eingegangen</h2>

                <div style='background: #fef3c7; border: 1px solid #f59e0b; border-radius: 8px; padding: 16px; margin: 16px 0;'>
                    <strong>Ticket-ID:</strong> <span style='font-family: monospace; font-size: 16px;'>#" . $ticketId . "</span> &nbsp;
                    <span style='background: " . $priorityColor . "; color: white; padding: 2px 10px; border-radius: 12px; font-size: 13px;'>" . $priorityLabel . "</span>
                </div>

                <table style='width: 100%; border-collapse: collapse; margin: 16px 0;'>
                    <tr>
                        <td style='padding: 8px; border-bottom: 1px solid #e5e7eb; font-weight: bold; width: 30%;'>Name:</td>
                        <td style='padding: 8px; border-bottom: 1px solid #e5e7eb;'>" . htmlspecialchars($ticketData['name']) . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 8px; border-bottom: 1px solid #e5e7eb; font-weight: bold;'>E-Mail:</td>
                        <td style='padding: 8px; border-bottom: 1px solid #e5e7eb;'><a href='mailto:" . htmlspecialchars($ticketData['email']) . "'>" . htmlspecialchars($ticketData['email']) . "</a></td>
                    </tr>" .
                    (!empty($ticketData['phone']) ? "<tr>
                        <td style='padding: 8px; border-bottom: 1px solid #e5e7eb; font-weight: bold;'>Telefon:</td>
                        <td style='padding: 8px; border-bottom: 1px solid #e5e7eb;'>" . htmlspecialchars($ticketData['phone']) . "</td>
                    </tr>" : '') .
                    (!empty($ticketData['company']) ? "<tr>
                        <td style='padding: 8px; border-bottom: 1px solid #e5e7eb; font-weight: bold;'>Unternehmen:</td>
                        <td style='padding: 8px; border-bottom: 1px solid #e5e7eb;'>" . htmlspecialchars($ticketData['company']) . "</td>
                    </tr>" : '') . "
                    <tr>
                        <td style='padding: 8px; border-bottom: 1px solid #e5e7eb; font-weight: bold;'>Betreff:</td>
                        <td style='padding: 8px; border-bottom: 1px solid #e5e7eb;'>" . htmlspecialchars($ticketData['subject']) . "</td>
                    </tr>
                </table>

                <div style='background: #f8fafc; border-radius: 8px; padding: 16px; margin: 16px 0;'>
                    <strong>Nachricht:</strong>
                    <p style='margin: 8px 0 0; white-space: pre-line;'>" . htmlspecialchars($ticketData['message']) . "</p>
                </div>

                <p style='color: #6b7280; font-size: 13px;'>
                    Ticket verwalten: <a href='https://" . ($_SERVER['HTTP_HOST'] ?? 'dohmeyer-systems.de') . "/admin/tickets'>Admin-Bereich öffnen</a>
                </p>
            </div>
        </body>
        </html>";
    }

    /**
     * Notify customer that admin replied to their ticket
     */
    public function sendTicketReplyNotification($toEmail, $name, $ticketData, $replyMessage, $guestId) {
        $ticketId  = ($ticketData['ticket_ref'] ?? strtoupper(substr($ticketData['ticket_hash'], 0, 8)));
        $subject   = 'Antwort auf Ihr Ticket #' . $ticketId . ' - ' . $ticketData['subject'];
        $ticketUrl = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'dohmeyer-systems.de') . '/ticket?hash=' . $ticketData['ticket_hash'];

        $html = "<!DOCTYPE html><html><head><meta charset='UTF-8'></head>
        <body style='font-family:Arial,sans-serif;line-height:1.6;color:#333;background:#f8fafc;'>
        <div style='max-width:600px;margin:0 auto;padding:20px;'>
            <h1 style='color:#2563eb;'>Dohmeyer-Systems</h1>
            <div style='background:white;border-radius:12px;padding:32px;box-shadow:0 1px 3px rgba(0,0,0,.1);'>
                <h2 style='color:#1e3a8a;margin-top:0;'>Neue Antwort auf Ihr Ticket</h2>
                <p>Hallo " . htmlspecialchars($name) . ",</p>
                <p>ich habe auf Ihr Ticket <strong>#" . $ticketId . "</strong> geantwortet.</p>
                <div style='background:#f0f9ff;border-left:4px solid #2563eb;padding:16px;border-radius:0 8px 8px 0;margin:20px 0;'>
                    <p style='margin:0;color:#1e3a8a;white-space:pre-line;'>" . htmlspecialchars($replyMessage) . "</p>
                </div>
                <div style='text-align:center;margin:24px 0;'>
                    <a href='" . $ticketUrl . "' style='background:#2563eb;color:white;padding:14px 32px;text-decoration:none;border-radius:8px;font-weight:bold;display:inline-block;'>
                        Jetzt antworten
                    </a>
                </div>
                <p style='font-size:13px;color:#6b7280;'>Ticket-Hash: <code style='background:#f3f4f6;padding:2px 6px;border-radius:4px;'>" . $ticketData['ticket_hash'] . "</code></p>
            </div>
        </div></body></html>";

        return $this->sendEmail($guestId, $toEmail, $subject, $html, 'ticket_reply');
    }

    /**
     * Notify customer that the ticket status changed
     */
    public function sendTicketStatusChangeNotification($ticketData, $oldStatus, $newStatus) {
        $ticketId  = ($ticketData['ticket_ref'] ?? strtoupper(substr($ticketData['ticket_hash'], 0, 8)));
        $ticketUrl = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'dohmeyer-systems.de') . '/ticket?hash=' . $ticketData['ticket_hash'];
        $guestId   = 'guest:' . substr($ticketData['ticket_hash'], 0, 16);

        $statusLabels = [
            'open'        => 'Offen',
            'in_progress' => 'In Bearbeitung',
            'waiting'     => 'Wartet auf Ihre Rückmeldung',
            'resolved'    => 'Gelöst',
            'closed'      => 'Geschlossen',
        ];
        $statusColors = [
            'open'        => '#2563eb',
            'in_progress' => '#d97706',
            'waiting'     => '#ea580c',
            'resolved'    => '#16a34a',
            'closed'      => '#6b7280',
        ];

        $oldLabel = $statusLabels[$oldStatus] ?? $oldStatus;
        $newLabel = $statusLabels[$newStatus] ?? $newStatus;
        $color    = $statusColors[$newStatus] ?? '#2563eb';

        $subject = 'Statusänderung bei Ticket #' . $ticketId . ' – ' . $newLabel;

        $html = "<!DOCTYPE html><html><head><meta charset='UTF-8'></head>
        <body style='font-family:Arial,sans-serif;line-height:1.6;color:#333;background:#f8fafc;'>
        <div style='max-width:600px;margin:0 auto;padding:20px;'>
            <h1 style='color:#2563eb;'>Dohmeyer-Systems</h1>
            <div style='background:white;border-radius:12px;padding:32px;box-shadow:0 1px 3px rgba(0,0,0,.1);'>
                <h2 style='color:#1e3a8a;margin-top:0;'>Status Ihres Tickets wurde geändert</h2>
                <p>Hallo " . htmlspecialchars($ticketData['name']) . ",</p>
                <p>der Status Ihres Tickets <strong>#" . $ticketId . "</strong> &ndash; <em>" . htmlspecialchars($ticketData['subject']) . "</em> &ndash; wurde aktualisiert.</p>
                <table style='width:100%;border-collapse:collapse;margin:20px 0;'>
                    <tr>
                        <td style='padding:10px 14px;background:#f3f4f6;border-radius:6px 0 0 6px;font-weight:bold;width:40%;'>Alter Status</td>
                        <td style='padding:10px 14px;background:#f3f4f6;border-radius:0 6px 6px 0;'>" . htmlspecialchars($oldLabel) . "</td>
                    </tr>
                    <tr><td colspan='2' style='height:6px;'></td></tr>
                    <tr>
                        <td style='padding:10px 14px;background:#f3f4f6;border-radius:6px 0 0 6px;font-weight:bold;'>Neuer Status</td>
                        <td style='padding:10px 14px;background:#f3f4f6;border-radius:0 6px 6px 0;'><span style='color:" . $color . ";font-weight:bold;'>" . htmlspecialchars($newLabel) . "</span></td>
                    </tr>
                </table>
                <div style='text-align:center;margin:24px 0;'>
                    <a href='" . $ticketUrl . "' style='background:#2563eb;color:white;padding:14px 32px;text-decoration:none;border-radius:8px;font-weight:bold;display:inline-block;'>
                        Ticket aufrufen
                    </a>
                </div>
                <p style='font-size:13px;color:#6b7280;'>Ticket-Referenz: <strong>#" . $ticketId . "</strong><br>
                Ticket-Hash: <code style='background:#f3f4f6;padding:2px 6px;border-radius:4px;'>" . $ticketData['ticket_hash'] . "</code></p>
            </div>
        </div></body></html>";

        return $this->sendEmail($guestId, $ticketData['email'], $subject, $html, 'ticket_status_change');
    }

    /**
     * Notify admin that customer replied to a ticket
     */
    public function sendTicketCustomerReplyNotification($ticketData, $replyMessage, $guestId) {
        $adminEmail = defined('ADMIN_EMAIL') ? ADMIN_EMAIL : SMTP_FROM_EMAIL;
        $ticketId   = ($ticketData['ticket_ref'] ?? strtoupper(substr($ticketData['ticket_hash'], 0, 8)));
        $subject    = 'Kundenantwort auf Ticket #' . $ticketId . ' - ' . $ticketData['subject'];

        $html = "<!DOCTYPE html><html><head><meta charset='UTF-8'></head>
        <body style='font-family:Arial,sans-serif;line-height:1.6;color:#333;'>
        <div style='max-width:600px;margin:0 auto;padding:20px;'>
            <h2 style='color:#1e3a8a;'>Kundenantwort auf Ticket #" . $ticketId . "</h2>
            <p><strong>" . htmlspecialchars($ticketData['name']) . "</strong>
            (" . htmlspecialchars($ticketData['email']) . ") hat geantwortet:</p>
            <div style='background:#fef3c7;border-left:4px solid #f59e0b;padding:16px;border-radius:0 8px 8px 0;margin:16px 0;'>
                <p style='margin:0;white-space:pre-line;'>" . htmlspecialchars($replyMessage) . "</p>
            </div>
            <p><a href='https://" . ($_SERVER['HTTP_HOST'] ?? 'dohmeyer-systems.de') . "/admin/tickets'>Im Admin-Bereich ansehen</a></p>
        </div></body></html>";

        return $this->sendEmail($guestId, $adminEmail, $subject, $html, 'ticket_customer_reply');
    }

    /**
     * Send admin notification when a quote is accepted
     * Informiert den Admin: Angebot angenommen, Rechnung in Haben erstellt
     */
    /**
     * Umstellung eines Abos auf Stripe: Der Kunde hinterlegt einmal seine Zahlungsmethode über den Link;
     * die erste Abbuchung bei Stripe liegt am Ende der schon bezahlten Periode.
     * $details: service (Bezeichnung), amount (Euro je Monat), link, first_charge (JJJJ-MM-TT)
     */
    public function sendPaymentMethodSwitchEmail($userId, $userEmail, $userName, array $details) {
        $h = fn($v) => htmlspecialchars((string) $v);
        $firstCharge = !empty($details['first_charge']) ? date('d.m.Y', strtotime($details['first_charge'])) : null;
        $subject = 'Bitte Zahlungsmethode hinterlegen – ' . $details['service'];
        $message = '
        <div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;">
            <h2 style="color: #1a56db;">Neue Zahlungsabwicklung für Ihr Abo</h2>
            <p>Hallo ' . $h($userName ?: 'Kunde') . ',</p>
            <p>ich habe die Zahlungsabwicklung auf <strong>Stripe</strong> umgestellt. Damit Ihr Abo
            <strong>' . $h($details['service']) . '</strong> ohne Unterbrechung weiterläuft, hinterlegen Sie bitte einmalig Ihre
            Zahlungsmethode (z. B. Karte oder SEPA-Lastschrift).</p>
            <p style="text-align:center;margin:28px 0;">
                <a href="' . $h($details['link']) . '" style="display:inline-block;background:#1a56db;color:#ffffff;text-decoration:none;padding:12px 28px;border-radius:8px;font-weight:700;">Zahlungsmethode hinterlegen</a>
            </p>
            <p>Betrag: <strong>' . number_format((float) $details['amount'], 2, ',', '.') . ' € pro Monat</strong>'
            . ($firstCharge ? '<br>Erste Abbuchung über Stripe: <strong>' . $firstCharge . '</strong> (Ihre bezahlte Laufzeit bleibt erhalten)' : '') . '</p>
            <p style="color: #6b7280; font-size: 14px;">Ohne hinterlegte Zahlungsmethode kann das Abo nach Ablauf der bezahlten Laufzeit nicht verlängert werden.
            Bei Fragen antworten Sie einfach auf diese E-Mail.</p>
        </div>';
        return $this->sendEmail($userId, $userEmail, $subject, $message, 'payment_method_switch');
    }

    public function sendAdminQuoteAcceptedNotification($orderDetails, $invoiceReference) {
        $adminEmail = defined('ADMIN_EMAIL') ? ADMIN_EMAIL : SMTP_FROM_EMAIL;

        $subject = 'Angebot akzeptiert - Rechnung erstellt';

        $message = '
        <div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;">
            <h2 style="color: #1a56db;">Angebot wurde akzeptiert</h2>

            <p>Ein Kunde hat ein Angebot akzeptiert. Die Rechnung wurde in der Buchhaltung (Haben) automatisch erstellt,
            das Angebot ist dort als angenommen vermerkt.</p>

            <table style="width: 100%; border-collapse: collapse; margin: 20px 0;">
                <tr>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb;"><strong>Projekt:</strong></td>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb;">' . htmlspecialchars($orderDetails['project_title'] ?? 'N/A') . '</td>
                </tr>
                <tr>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb;"><strong>Kunde:</strong></td>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb;">' . htmlspecialchars(($orderDetails['first_name'] ?? '') . ' ' . ($orderDetails['last_name'] ?? '')) . '</td>
                </tr>
                <tr>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb;"><strong>Betrag:</strong></td>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb;">' . number_format($orderDetails['quoted_amount'] ?? 0, 2, ',', '.') . ' EUR</td>
                </tr>
                <tr>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb;"><strong>Rechnung:</strong></td>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb; font-family: monospace;">' . htmlspecialchars((string) $invoiceReference) . '</td>
                </tr>
            </table>

            <p style="color: #6b7280; font-size: 14px;">
                Diese E-Mail wurde automatisch generiert. Bitte nicht antworten.
            </p>
        </div>';

        return $this->sendEmail(null, $adminEmail, $subject, $message, 'admin_notification');
    }

    /** Hinweis an mich, wenn ein Kunde ein Angebot ablehnt, mit seinem Grund (optional) */
    public function sendAdminQuoteRejectedNotification(array $order, string $reason = '') {
        $adminEmail = defined('ADMIN_EMAIL') ? ADMIN_EMAIL : SMTP_FROM_EMAIL;
        $subject = 'Angebot abgelehnt: ' . ($order['project_title'] ?? $order['order_id'] ?? '');
        $message = '<div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;">'
            . '<h2 style="color: #0F1D33;">Angebot abgelehnt</h2>'
            . '<p>Projekt: <strong>' . htmlspecialchars((string) ($order['project_title'] ?? '')) . '</strong> (' . htmlspecialchars((string) ($order['order_id'] ?? '')) . ')<br>'
            . 'Betrag: ' . number_format((float) ($order['quoted_amount'] ?? 0), 2, ',', '.') . ' EUR</p>'
            . '<p><strong>Grund des Kunden:</strong><br>' . ($reason !== '' ? nl2br(htmlspecialchars($reason)) : '<em>keiner angegeben</em>') . '</p>'
            . '</div>';
        return $this->sendEmail(null, $adminEmail, $subject, $message, 'admin_notification');
    }

    /**
     * Send admin notification when a payment is received
     * In Haben ordnet der Bankabgleich die Zahlung zu (Haben ruft die Stripe-Umsätze selbst ab)
     */
    public function sendAdminPaymentReceivedNotification($paymentDetails) {
        $adminEmail = defined('ADMIN_EMAIL') ? ADMIN_EMAIL : SMTP_FROM_EMAIL;

        $subject = 'Zahlung eingegangen';

        $message = '
        <div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;">
            <h2 style="color: #059669;">Zahlung eingegangen</h2>

            <p>Eine Zahlung wurde über Stripe erfolgreich abgeschlossen.</p>

            <p>In der Buchhaltung (Haben) erscheint die Zahlung mit dem nächsten Stripe-Abruf im Bankabgleich;
            dort ordnest du sie der Rechnung zu.</p>

            <table style="width: 100%; border-collapse: collapse; margin: 20px 0;">
                <tr>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb;"><strong>Rechnungsnummer:</strong></td>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb;">' . htmlspecialchars($paymentDetails['invoice_number'] ?? 'N/A') . '</td>
                </tr>
                <tr>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb;"><strong>Betrag:</strong></td>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb; color: #059669; font-weight: bold;">' . number_format($paymentDetails['amount'] ?? 0, 2, ',', '.') . ' EUR</td>
                </tr>
                <tr>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb;"><strong>Stripe-Zahlung:</strong></td>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb; font-family: monospace;">' . htmlspecialchars($paymentDetails['payment_reference'] ?? 'N/A') . '</td>
                </tr>
                <tr>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb;"><strong>Rechnungs-ID (Haben):</strong></td>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb; font-family: monospace;">' . htmlspecialchars($paymentDetails['invoice_id'] ?? 'N/A') . '</td>
                </tr>
                <tr>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb;"><strong>Kunde:</strong></td>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb;">' . htmlspecialchars($paymentDetails['customer_name'] ?? 'N/A') . '</td>
                </tr>
                <tr>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb;"><strong>Zahlungsdatum:</strong></td>
                    <td style="padding: 8px; border-bottom: 1px solid #e5e7eb;">' . date('d.m.Y H:i') . '</td>
                </tr>
            </table>

            <p style="color: #6b7280; font-size: 14px;">
                Diese E-Mail wurde automatisch generiert. Bitte nicht antworten.
            </p>
        </div>';

        return $this->sendEmail(null, $adminEmail, $subject, $message, 'admin_notification');
    }

    /**
     * Core email sending function using SMTP
     * @param array $attachments Optional array of attachments [['content' => binary, 'filename' => 'name.pdf'], ...]
     */
    private function sendEmail($userId, $toEmail, $subject, $message, $type, $attachments = []) {
        // email_notifications.user_id ist NOT NULL: Mails ohne Kundenkonto (Gäste, HostDesk-Abos, Admin-Benachrichtigungen)
        // bekommen eine feste Kennung aus der Empfängeradresse, sonst bricht schon das Protokollieren den Versand ab
        $userId = (string) ($userId ?? '') !== '' ? $userId : 'mail:' . substr(hash('sha256', strtolower(trim((string) $toEmail))), 0, 16);

        // Log email to database
        $this->logEmail($userId, $type, $subject, $message);

        // Check if SMTP is configured
        if (empty(SMTP_HOST) || empty(SMTP_USERNAME) || empty(SMTP_PASSWORD)) {
            error_log('SMTP credentials not configured');
            $this->updateEmailStatus($userId, $type, 'failed');
            return false;
        }

        try {
            // Create PHPMailer instance
            $mail = new PHPMailer(true);

            // Server settings
            $mail->isSMTP();
            $mail->Host = SMTP_HOST;
            $mail->SMTPAuth = true;
            $mail->Username = SMTP_USERNAME;
            $mail->Password = SMTP_PASSWORD;
            $mail->SMTPSecure = SMTP_ENCRYPTION; // 'tls' or 'ssl'
            $mail->Port = SMTP_PORT;
            $mail->CharSet = 'UTF-8';

            // Disable SSL verification for development (enable in production)
            if (DEBUG) {
                $mail->SMTPOptions = [
                    'ssl' => [
                        'verify_peer' => false,
                        'verify_peer_name' => false,
                        'allow_self_signed' => true
                    ]
                ];
            }

            // Recipients
            $mail->setFrom($this->fromEmail, $this->fromName);
            $mail->addAddress($toEmail);

            // Content
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $message;
            $mail->AltBody = strip_tags($message); // Plain text version

            // Add attachments (binary content, not file path)
            if (!empty($attachments)) {
                foreach ($attachments as $attachment) {
                    if (!empty($attachment['content']) && !empty($attachment['filename'])) {
                        $mail->addStringAttachment(
                            $attachment['content'],
                            $attachment['filename'],
                            'base64',
                            $attachment['type'] ?? 'application/pdf'
                        );
                    }
                }
            }

            // Send email
            $success = $mail->send();

            // Log email attempt
            error_log("SMTP email attempt - To: $toEmail, Subject: $subject, Success: " . ($success ? 'Yes' : 'No'));

            // Update email status in database
            $this->updateEmailStatus($userId, $type, $success ? 'sent' : 'failed');

            return $success;

        } catch (Exception $e) {
            error_log("SMTP email failed: " . $mail->ErrorInfo);
            error_log("PHPMailer Exception: " . $e->getMessage());
            $this->updateEmailStatus($userId, $type, 'failed');
            return false;
        }
    }
    
    /**
     * Log email to database
     */
    private function logEmail($userId, $type, $subject, $message) {
        // Das Protokoll ist Nebensache: scheitert es, wird die Mail trotzdem verschickt
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO email_notifications (user_id, type, subject, message, status) 
                VALUES (?, ?, ?, ?, 'pending')
            ");
            $stmt->execute([$userId, $type, $subject, $message]);
        } catch (\Throwable $e) {   // nicht Exception: das wäre hier PHPMailers Exception (use oben)
            error_log('E-Mail-Protokoll fehlgeschlagen (' . $type . '): ' . $e->getMessage());
        }
    }
    
    /**
     * Update email status
     */
    private function updateEmailStatus($userId, $type, $status) {
        try {
            $stmt = $this->pdo->prepare("
                UPDATE email_notifications 
                SET status = ?, sent_at = CURRENT_TIMESTAMP 
                WHERE user_id = ? AND type = ? 
                ORDER BY id DESC LIMIT 1
            ");
            $stmt->execute([$status, $userId, $type]);
        } catch (\Throwable $e) {   // nicht Exception: das wäre hier PHPMailers Exception (use oben)
            error_log('E-Mail-Status nicht gespeichert (' . $type . '): ' . $e->getMessage());
        }
    }
    
    /**
     * Email verification template
     */
    private function getVerificationEmailTemplate($userName, $verificationToken, ?string $redirect = null) {
        // Ziel nach der Anmeldung (z. B. das Paket, das gebucht werden sollte) reist im Link mit
        $verificationUrl = "https://" . $_SERVER['HTTP_HOST'] . "/verify-email?token=" . $verificationToken
            . ($redirect ? '&weiter=' . rawurlencode($redirect) : '');
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>E-Mail-Adresse bestätigen - Dohmeyer-Systems</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
            <div style='max-width: 600px; margin: 0 auto; padding: 20px;'>
                <div style='text-align: center; margin-bottom: 30px;'>
                    <h1 style='color: #2563eb;'>Dohmeyer-Systems</h1>
                </div>
                
                <h2>E-Mail-Adresse bestätigen</h2>
                
                <p>Hallo " . htmlspecialchars($userName) . ",</p>
                
                <p>vielen Dank für Ihre Registrierung bei Dohmeyer-Systems! Um Ihr Konto zu aktivieren, müssen Sie Ihre E-Mail-Adresse bestätigen.</p>
                
                <div style='background-color: #f8fafc; padding: 20px; border-radius: 8px; margin: 20px 0; text-align: center;'>
                    <p style='margin-bottom: 20px;'><strong>Klicken Sie auf den Button, um Ihre E-Mail-Adresse zu bestätigen:</strong></p>
                    <a href='" . $verificationUrl . "' style='background-color: #2563eb; color: white; padding: 15px 30px; text-decoration: none; border-radius: 6px; display: inline-block; font-weight: bold;'>E-Mail bestätigen</a>
                </div>
                
                <p style='color: #666; font-size: 14px;'>
                    Falls der Button nicht funktioniert, können Sie auch diesen Link in Ihren Browser kopieren:<br>
                    <a href='" . $verificationUrl . "'>" . $verificationUrl . "</a>
                </p>
                
                <p style='color: #666; font-size: 14px;'>
                    <strong>Wichtig:</strong> Dieser Link ist 24 Stunden gültig. Falls Sie diese E-Mail nicht angefordert haben, können Sie sie ignorieren.
                </p>
                
                <p style='color: #666; font-size: 14px; text-align: center; margin-top: 40px;'>
                    Bei Fragen antworten Sie einfach auf diese E-Mail.<br>
                    Phil Dohmeyer · Dohmeyer Systems
                </p>
            </div>
        </body>
        </html>";
    }
    
    /**
     * Registration email template
     */
    private function getRegistrationEmailTemplate($userName) {
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Willkommen bei Dohmeyer-Systems</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
            <div style='max-width: 600px; margin: 0 auto; padding: 20px;'>
                <div style='text-align: center; margin-bottom: 30px;'>
                    <h1 style='color: #2563eb;'>Dohmeyer-Systems</h1>
                </div>
                
                <h2>Willkommen, " . htmlspecialchars($userName) . "!</h2>
                
                <p>Vielen Dank für Ihre Registrierung bei Dohmeyer-Systems. Ihr Account wurde erfolgreich erstellt.</p>
                
                <div style='background-color: #f8fafc; padding: 20px; border-radius: 8px; margin: 20px 0;'>
                    <h3 style='color: #2563eb; margin-top: 0;'>Meine Leistungen:</h3>
                    <ul>
                        <li><strong>Web Development:</strong> Professionelle Webentwicklung</li>
                        <li><strong>Minecraft Plugins:</strong> Custom Java Plugin-Entwicklung</li>
                        <li><strong>Consulting & Support:</strong> IT-Beratung und technischer Support</li>
                    </ul>
                </div>
                
                <p>Sie können sich jetzt anmelden.</p>
                
                <div style='text-align: center; margin: 30px 0;'>
                    <a href='https://dohmeyer-systems.de/login' style='background-color: #2563eb; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; display: inline-block;'>Jetzt einloggen</a>
                </div>
                
                <p style='color: #666; font-size: 14px; text-align: center; margin-top: 40px;'>
                    Bei Fragen antworten Sie einfach auf diese E-Mail.<br>
                    Phil Dohmeyer · Dohmeyer Systems
                </p>
            </div>
        </body>
        </html>";
    }
    
    /**
     * Order confirmation email template
     */
    private function getOrderConfirmationTemplate($userName, $orderDetails) {
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Bestellbestätigung</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
            <div style='max-width: 600px; margin: 0 auto; padding: 20px;'>
                <div style='text-align: center; margin-bottom: 30px;'>
                    <h1 style='color: #2563eb;'>Dohmeyer-Systems</h1>
                </div>
                
                <h2>Bestellbestätigung</h2>
                
                <p>Hallo " . htmlspecialchars($userName) . ",</p>
                
                <p>vielen Dank für Ihre Bestellung! Ihr Auftrag ist bei mir angekommen.</p>
                
                <div style='background-color: #f8fafc; padding: 20px; border-radius: 8px; margin: 20px 0;'>
                    <h3 style='color: #2563eb; margin-top: 0;'>Bestelldetails:</h3>
                    <p><strong>Auftragsnummer:</strong> #" . htmlspecialchars($orderDetails['order_id']) . "</p>
                    <p><strong>Service:</strong> " . htmlspecialchars($orderDetails['service_name']) . "</p>
                    <p><strong>Betrag:</strong> €" . number_format($orderDetails['amount'], 2, ',', '.') . "</p>
                    <p><strong>Status:</strong> " . htmlspecialchars($orderDetails['status']) . "</p>
                </div>
                
                <p>Sie erhalten eine weitere E-Mail, sobald ich mit Ihrem Projekt beginne.</p>
                
                <div style='text-align: center; margin: 30px 0;'>
                    <a href='https://dohmeyer-systems.de/dashboard' style='background-color: #2563eb; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; display: inline-block;'>Dashboard öffnen</a>
                </div>
                
                <p style='color: #666; font-size: 14px; text-align: center; margin-top: 40px;'>
                    Bei Fragen antworten Sie einfach auf diese E-Mail.<br>
                    Phil Dohmeyer · Dohmeyer Systems
                </p>
            </div>
        </body>
        </html>";
    }
    
    /**
     * Project completion email template
     */
    private function getProjectCompletionTemplate($userName, $projectDetails) {
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Projekt abgeschlossen</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
            <div style='max-width: 600px; margin: 0 auto; padding: 20px;'>
                <div style='text-align: center; margin-bottom: 30px;'>
                    <h1 style='color: #2563eb;'>Dohmeyer-Systems</h1>
                </div>
                
                <h2>Projekt abgeschlossen! 🎉</h2>
                
                <p>Hallo " . htmlspecialchars($userName) . ",</p>
                
                <p>Ihr Projekt ist abgeschlossen.</p>
                
                <div style='background-color: #f0fdf4; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #22c55e;'>
                    <h3 style='color: #16a34a; margin-top: 0;'>Projektdetails:</h3>
                    <p><strong>Projekt:</strong> " . htmlspecialchars($projectDetails['service_name']) . "</p>
                    <p><strong>Auftragsnummer:</strong> #" . htmlspecialchars($projectDetails['order_id']) . "</p>
                    <p><strong>Abgeschlossen am:</strong> " . date('d.m.Y H:i') . "</p>
                </div>
                
                <p>Sie können Ihr abgeschlossenes Projekt jetzt in Ihrem Dashboard einsehen und herunterladen.</p>
                
                <div style='text-align: center; margin: 30px 0;'>
                    <a href='https://dohmeyer-systems.de/dashboard' style='background-color: #22c55e; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; display: inline-block;'>Projekt ansehen</a>
                </div>
                
                <p>Vielen Dank für Ihr Vertrauen!</p>
                
                <p style='color: #666; font-size: 14px; text-align: center; margin-top: 40px;'>
                    Bei Fragen antworten Sie einfach auf diese E-Mail.<br>
                    Phil Dohmeyer · Dohmeyer Systems
                </p>
            </div>
        </body>
        </html>";
    }
    
    /**
     * 2FA setup email template
     */
    private function get2FASetupTemplate($userName) {
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Zwei-Faktor-Authentifizierung aktiviert</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
            <div style='max-width: 600px; margin: 0 auto; padding: 20px;'>
                <div style='text-align: center; margin-bottom: 30px;'>
                    <h1 style='color: #2563eb;'>Dohmeyer-Systems</h1>
                </div>
                
                <h2>Zwei-Faktor-Authentifizierung aktiviert</h2>
                
                <p>Hallo " . htmlspecialchars($userName) . ",</p>
                
                <p>die Zwei-Faktor-Authentifizierung wurde erfolgreich für Ihr Konto aktiviert.</p>
                
                <div style='background-color: #fef3c7; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #f59e0b;'>
                    <h3 style='color: #d97706; margin-top: 0;'>Sicherheitshinweise:</h3>
                    <ul>
                        <li>Bewahren Sie Ihre Backup-Codes sicher auf</li>
                        <li>Teilen Sie diese Codes niemals mit anderen</li>
                        <li>Bei Verlust Ihres Geräts melden Sie sich bitte umgehend bei mir</li>
                    </ul>
                </div>
                
                <p>Ihr Account ist jetzt noch sicherer geschützt!</p>
                
                <p style='color: #666; font-size: 14px; text-align: center; margin-top: 40px;'>
                    Bei Fragen antworten Sie einfach auf diese E-Mail.<br>
                    Phil Dohmeyer · Dohmeyer Systems
                </p>
            </div>
        </body>
        </html>";
    }

    /**
     * Password reset email template
     */
    private function getPasswordResetTemplate($userName, $resetToken) {
        $resetUrl = "https://" . ($_SERVER['HTTP_HOST'] ?? 'dohmeyer-systems.de') . "/reset-password?token=" . $resetToken;

        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Passwort zurücksetzen - Dohmeyer-Systems</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
            <div style='max-width: 600px; margin: 0 auto; padding: 20px;'>
                <div style='text-align: center; margin-bottom: 30px;'>
                    <h1 style='color: #2563eb;'>Dohmeyer-Systems</h1>
                </div>

                <h2>Passwort zurücksetzen</h2>

                <p>Hallo " . htmlspecialchars($userName) . ",</p>

                <p>Sie haben angefordert, Ihr Passwort zurückzusetzen. Klicken Sie auf den folgenden Button, um ein neues Passwort festzulegen:</p>

                <div style='background-color: #f8fafc; padding: 20px; border-radius: 8px; margin: 20px 0; text-align: center;'>
                    <a href='" . $resetUrl . "' style='background-color: #2563eb; color: white; padding: 15px 30px; text-decoration: none; border-radius: 6px; display: inline-block; font-weight: bold;'>Passwort zurücksetzen</a>
                </div>

                <p style='color: #666; font-size: 14px;'>
                    Falls der Button nicht funktioniert, können Sie auch diesen Link in Ihren Browser kopieren:<br>
                    <a href='" . $resetUrl . "'>" . $resetUrl . "</a>
                </p>

                <div style='background-color: #fef3c7; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #f59e0b;'>
                    <h3 style='color: #d97706; margin-top: 0;'>Wichtige Hinweise:</h3>
                    <ul style='margin-bottom: 0;'>
                        <li>Dieser Link ist <strong>1 Stunde</strong> gültig</li>
                        <li>Falls Sie diese E-Mail nicht angefordert haben, können Sie sie ignorieren</li>
                        <li>Ihr Passwort wird erst geändert, wenn Sie ein neues festlegen</li>
                    </ul>
                </div>

                <p style='color: #666; font-size: 14px; text-align: center; margin-top: 40px;'>
                    Bei Fragen antworten Sie einfach auf diese E-Mail.<br>
                    Phil Dohmeyer · Dohmeyer Systems
                </p>
            </div>
        </body>
        </html>";
    }

    /**
     * Order status update email template
     */
    private function getOrderStatusUpdateTemplate($userName, $orderDetails, $newStatus, $statusText) {
        $statusColors = [
            'pending' => '#f59e0b',
            'in_progress' => '#3b82f6',
            'completed' => '#22c55e',
            'delivered' => '#10b981',
            'cancelled' => '#ef4444'
        ];
        
        $statusColor = $statusColors[$newStatus] ?? '#6b7280';
        
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Status-Update für Auftrag #" . htmlspecialchars($orderDetails['order_id']) . "</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
            <div style='max-width: 600px; margin: 0 auto; padding: 20px;'>
                <div style='text-align: center; margin-bottom: 30px;'>
                    <h1 style='color: #2563eb;'>Dohmeyer-Systems</h1>
                </div>
                
                <h2>Status-Update für Ihren Auftrag</h2>
                
                <p>Hallo " . htmlspecialchars($userName) . ",</p>
                
                <p>der Status Ihres Auftrags hat sich geändert:</p>
                
                <div style='background-color: #f8fafc; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid " . $statusColor . ";'>
                    <h3 style='color: " . $statusColor . "; margin-top: 0;'>Neuer Status: " . htmlspecialchars($statusText) . "</h3>
                    <p><strong>Auftragsnummer:</strong> #" . htmlspecialchars($orderDetails['order_id']) . "</p>
                    <p><strong>Service:</strong> " . htmlspecialchars($orderDetails['service_name']) . "</p>
                    <p><strong>Letzte Aktualisierung:</strong> " . date('d.m.Y H:i') . "</p>
                </div>
                
                <p>Sie können den aktuellen Status jederzeit in Ihrem Dashboard einsehen.</p>
                
                <div style='text-align: center; margin: 30px 0;'>
                    <a href='https://dohmeyer-systems.de/dashboard/orders' style='background-color: #2563eb; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; display: inline-block;'>Dashboard öffnen</a>
                </div>
                
                <p style='color: #666; font-size: 14px; text-align: center; margin-top: 40px;'>
                    Bei Fragen antworten Sie einfach auf diese E-Mail.<br>
                    Phil Dohmeyer · Dohmeyer Systems
                </p>
            </div>
        </body>
        </html>";
    }
    
    /**
     * Quote email template
     */
    /** Positionen des Angebots (Menge, Einheit, Preis je Einheit) als Tabelle; ohne Positionen leer */
    private function quoteItemsTable(array $items): string {
        if (!$items) return '';
        $h = fn($v) => htmlspecialchars((string) $v);
        $money = fn($v) => number_format((float) $v, 2, ',', '.') . ' €';
        $qty = fn($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
        $rows = '';
        foreach ($items as $item) {
            $line = round(round($item['quantity'] * 1000) * round($item['price'] * 100) / 1000) / 100;
            $rows .= "<tr><td style='padding:6px 8px;border-bottom:1px solid #e5e7eb;'>" . $h($item['name']) . "</td>"
                . "<td style='padding:6px 8px;border-bottom:1px solid #e5e7eb;text-align:right;white-space:nowrap;'>" . $qty($item['quantity']) . ' ' . $h($item['unit']) . "</td>"
                . "<td style='padding:6px 8px;border-bottom:1px solid #e5e7eb;text-align:right;white-space:nowrap;'>" . $money($item['price']) . "</td>"
                . "<td style='padding:6px 8px;border-bottom:1px solid #e5e7eb;text-align:right;white-space:nowrap;'>" . $money($line) . "</td></tr>";
        }
        return "<table style='width:100%;border-collapse:collapse;margin:12px 0;font-size:14px;'>"
            . "<tr style='text-align:left;color:#6b7280;'><th style='padding:6px 8px;'>Position</th><th style='padding:6px 8px;text-align:right;'>Menge</th>"
            . "<th style='padding:6px 8px;text-align:right;'>Preis je Einheit</th><th style='padding:6px 8px;text-align:right;'>Betrag</th></tr>"
            . $rows . "</table>";
    }

    private function getQuoteEmailTemplate($userName, $quoteDetails) {
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Ihr Angebot von Dohmeyer Systems</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
            <div style='max-width: 600px; margin: 0 auto; padding: 20px;'>
                <div style='text-align: center; margin-bottom: 30px;'>
                    <h1 style='color: #2563eb;'>Dohmeyer-Systems</h1>
                </div>

                <h2>Ihr Angebot</h2>

                <p>Sehr geehrte/r " . htmlspecialchars($userName) . ",</p>

                <p>vielen Dank für Ihre Anfrage. Gerne mache ich Ihnen folgendes Angebot:</p>

                <div style='background-color: #f8fafc; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #2563eb;'>
                    <h3 style='color: #2563eb; margin-top: 0;'>Angebotsdetails:</h3>
                    <p><strong>Projekt:</strong> " . htmlspecialchars($quoteDetails['project_title'] ?? 'Dienstleistung') . "</p>
                    <p><strong>Beschreibung:</strong> " . htmlspecialchars($quoteDetails['description'] ?? '-') . "</p>
                    " . $this->quoteItemsTable($quoteDetails['items'] ?? []) . "
                    <p><strong>Angebotspreis:</strong> " . number_format($quoteDetails['amount'] ?? 0, 2, ',', '.') . " €</p>
                    <p><strong>Gültig bis:</strong> " . date('d.m.Y', strtotime('+30 days')) . "</p>
                </div>

                <p>Dieses Angebot ist 30 Tage gültig. Sie können es in Ihrem Kundenbereich unter „Bestellungen“ annehmen oder ablehnen; mit der Annahme erhalten Sie die Rechnung.</p>

                <div style='text-align: center; margin: 30px 0;'>
                    <a href='" . htmlspecialchars(SITE_URL . '/dashboard/orders') . "' style='background-color: #2563eb; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; display: inline-block;'>Angebot ansehen und annehmen</a>
                </div>

                <p>Bei Fragen antworten Sie einfach auf diese E-Mail.</p>

                <p style='color: #666; font-size: 14px; text-align: center; margin-top: 40px;'>
                    Mit freundlichen Grüßen<br>
                    Phil Dohmeyer · Dohmeyer Systems
                </p>
            </div>
        </body>
        </html>";
    }

    /**
     * Payment confirmation email template
     */
    private function getPaymentConfirmationTemplate($userName, $orderDetails) {
        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Zahlung bestätigt - Auftrag #" . htmlspecialchars($orderDetails['order_id']) . "</title>
        </head>
        <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
            <div style='max-width: 600px; margin: 0 auto; padding: 20px;'>
                <div style='text-align: center; margin-bottom: 30px;'>
                    <h1 style='color: #2563eb;'>Dohmeyer-Systems</h1>
                </div>
                
                <h2>Zahlungsbestätigung</h2>
                
                <p>Hallo " . htmlspecialchars($userName) . ",</p>
                
                <p>Ihre Zahlung wurde erfolgreich verarbeitet. Ich beginne umgehend mit Ihrem Auftrag.</p>
                
                <div style='background-color: #dcfce7; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #22c55e;'>
                    <h3 style='color: #22c55e; margin-top: 0;'>✓ Zahlung erfolgreich</h3>
                    <p><strong>Auftragsnummer:</strong> #" . htmlspecialchars($orderDetails['order_id']) . "</p>
                    <p><strong>Service:</strong> " . htmlspecialchars($orderDetails['service_name']) . "</p>
                    <p><strong>Betrag:</strong> €" . number_format($orderDetails['amount'], 2, ',', '.') . "</p>
                    <p><strong>Zahlungsdatum:</strong> " . date('d.m.Y H:i') . "</p>
                </div>
                
                <div style='background-color: #fef3c7; padding: 20px; border-radius: 8px; margin: 20px 0;'>
                    <h3 style='color: #d97706; margin-top: 0;'>Nächste Schritte:</h3>
                    <ul>
                        <li>Ich starte Ihr Projekt innerhalb von 24 Stunden</li>
                        <li>Sie erhalten regelmäßige Updates zum Fortschritt</li>
                        <li>Bei Fragen antworten Sie einfach auf diese E-Mail</li>
                    </ul>
                </div>
                
                <div style='text-align: center; margin: 30px 0;'>
                    <a href='https://dohmeyer-systems.de/dashboard/orders' style='background-color: #2563eb; color: white; padding: 12px 24px; text-decoration: none; border-radius: 6px; display: inline-block;'>Auftrag verfolgen</a>
                </div>
                
                <p>Vielen Dank für Ihr Vertrauen!</p>
                
                <p style='color: #666; font-size: 14px; text-align: center; margin-top: 40px;'>
                    Bei Fragen antworten Sie einfach auf diese E-Mail.<br>
                    Phil Dohmeyer · Dohmeyer Systems
                </p>
            </div>
        </body>
        </html>";
    }

    // ── License created – send key to customer ────────────────────────────────
    public function sendLicenseCreatedEmail(string $toEmail, string $toName, array $license, array $product): bool
    {
        $subject = 'Ihr Lizenzschlüssel – ' . $product['name'];
        $key     = $license['license_key'];
        $type    = match($license['type']) {
            'lifetime'     => 'Lebenslang',
            'subscription' => 'Abonnement',
            'per_domain'   => 'Pro-Domain',
            default        => $license['type'],
        };
        $expiry = $license['expires_at']
            ? date('d.m.Y', strtotime($license['expires_at']))
            : 'Niemals (lebenslang)';
        $siteUrl = defined('SITE_URL') ? SITE_URL : 'https://dohmeyer-systems.de';

        $body = "
        <html><body style='font-family:Arial,sans-serif;background:#f3f4f6;padding:20px;'>
        <div style='max-width:600px;margin:0 auto;background:#fff;border-radius:12px;padding:32px;'>
            <h2 style='color:#1d4ed8;'>Ihr Lizenzschlüssel</h2>
            <p>Hallo " . htmlspecialchars($toName) . ",</p>
            <p>vielen Dank! Hier ist Ihr Lizenzschlüssel für <strong>" . htmlspecialchars($product['name']) . "</strong>:</p>
            <div style='background:#f0f9ff;border:2px solid #3b82f6;border-radius:8px;padding:20px;text-align:center;margin:24px 0;'>
                <p style='font-size:11px;color:#64748b;margin:0 0 8px 0;letter-spacing:1px;'>LIZENZSCHLÜSSEL</p>
                <p style='font-size:22px;font-weight:bold;letter-spacing:3px;color:#1e40af;margin:0;font-family:monospace;'>" . htmlspecialchars($key) . "</p>
            </div>
            <table style='width:100%;border-collapse:collapse;margin-bottom:24px;'>
                <tr><td style='padding:8px;color:#64748b;'>Produkt</td><td style='padding:8px;font-weight:bold;'>" . htmlspecialchars($product['name']) . "</td></tr>
                <tr style='background:#f8fafc;'><td style='padding:8px;color:#64748b;'>Lizenztyp</td><td style='padding:8px;font-weight:bold;'>" . $type . "</td></tr>
                <tr><td style='padding:8px;color:#64748b;'>Gültig bis</td><td style='padding:8px;font-weight:bold;'>" . $expiry . "</td></tr>
                " . ($license['domain'] ? "<tr style='background:#f8fafc;'><td style='padding:8px;color:#64748b;'>Domain</td><td style='padding:8px;font-weight:bold;'>" . htmlspecialchars($license['domain']) . "</td></tr>" : '') . "
            </table>
            <div style='background:#fef3c7;border-radius:8px;padding:16px;margin-bottom:24px;'>
                <strong>⚠️ Wichtig:</strong> Teile diesen Schlüssel nicht mit Dritten. Jede Lizenz gilt nur für eine Instanz.
            </div>
            <div style='text-align:center;'>
                <a href='{$siteUrl}/dashboard/licenses' style='background:#2563eb;color:#fff;padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:bold;display:inline-block;'>Lizenzen verwalten</a>
            </div>
            <p style='color:#666;font-size:13px;text-align:center;margin-top:32px;'>
                Dohmeyer Systems · <a href='mailto:support@dohmeyer-systems.de'>support@dohmeyer-systems.de</a>
            </p>
        </div></body></html>";

        return $this->sendEmail($toEmail, $toName, $subject, $body);
    }
}
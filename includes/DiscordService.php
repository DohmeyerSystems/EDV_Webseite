<?php
/**
 * Discord Webhook Service
 * Sends notifications to Discord channels via webhooks
 */
class DiscordService {
    private $webhookUrl;

    public function __construct() {
        $this->webhookUrl = defined('DISCORD_WEBHOOK_URL') ? DISCORD_WEBHOOK_URL : '';
    }

    /**
     * Check if Discord webhook is configured
     */
    public function isConfigured(): bool {
        return !empty($this->webhookUrl);
    }

    /**
     * Send a message to Discord
     */
    /**
     * Discord (USA) bekommt keine personenbezogenen Daten: nur Titel, Link und Felder aus dieser Liste.
     * Namen, E-Mail-Adressen, Domains, Nachrichten und Schlüssel stehen in der Mail an ADMIN_EMAIL bzw. im Adminbereich.
     */
    private const SAFE_FIELDS = ['Referenz', 'Priorität', 'Status', 'Betrag', 'Rechnungsnummer', 'Rechnung', 'Stripe-Zahlung',
        'Rechnungs-ID (Haben)', 'Produkt', 'Typ', 'Paket', 'Gültig bis', 'Abo', 'Automatik'];

    private function sanitizeEmbed(array $embed): array {
        $clean = array_intersect_key($embed, array_flip(['title', 'url', 'color', 'timestamp', 'footer']));
        $clean['description'] = 'Details im Adminbereich bzw. in der Mail an ' . (defined('ADMIN_EMAIL') ? ADMIN_EMAIL : 'den Admin') . '.';
        $fields = array_values(array_filter($embed['fields'] ?? [], fn($f) => in_array($f['name'] ?? '', self::SAFE_FIELDS, true)));
        if ($fields) $clean['fields'] = $fields;
        return $clean;
    }

    public function sendMessage(string $content, array $embeds = []): bool {
        if (!$this->isConfigured()) {
            error_log('Discord webhook not configured');
            return false;
        }

        // Freitext nicht weitergeben (könnte Personendaten enthalten); alle Aufrufer nutzen Embeds
        $payload = ['content' => $content === '' ? '' : 'Neue Meldung, Details im Adminbereich.'];

        if (!empty($embeds)) {
            $payload['embeds'] = array_map(fn($e) => $this->sanitizeEmbed($e), $embeds);
        }

        $ch = curl_init($this->webhookUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode >= 200 && $httpCode < 300) {
            return true;
        }

        error_log("Discord webhook failed with HTTP $httpCode: $response");
        return false;
    }

    /**
     * Send payment received notification
     */
    public function sendPaymentNotification(array $paymentDetails): bool {
        $embed = [
            'title' => 'Zahlung eingegangen',
            'color' => 0x059669, // Green
            'fields' => [
                [
                    'name' => 'Rechnungsnummer',
                    'value' => $paymentDetails['invoice_number'] ?? 'N/A',
                    'inline' => true
                ],
                [
                    'name' => 'Betrag',
                    'value' => number_format($paymentDetails['amount'] ?? 0, 2, ',', '.') . ' EUR',
                    'inline' => true
                ],
                [
                    'name' => 'Kunde',
                    'value' => $paymentDetails['customer_name'] ?? 'N/A',
                    'inline' => true
                ],
                [
                    'name' => 'Stripe-Zahlung',
                    'value' => '`' . ($paymentDetails['payment_reference'] ?? 'N/A') . '`',
                    'inline' => false
                ],
                [
                    'name' => 'Rechnungs-ID (Haben)',
                    'value' => '`' . ($paymentDetails['invoice_id'] ?? 'N/A') . '`',
                    'inline' => false
                ]
            ],
            'footer' => [
                'text' => 'Haben ordnet die Zahlung beim Stripe-Abruf im Bankabgleich zu'
            ],
            'timestamp' => date('c')
        ];

        return $this->sendMessage('', [$embed]);
    }

    /**
     * Send new support ticket notification
     */
    public function sendNewTicketNotification(array $ticketData): bool {
        $priorityLabels = [
            'low'    => 'Niedrig',
            'medium' => 'Mittel',
            'high'   => 'Hoch',
            'urgent' => 'Dringend',
        ];
        $priorityColors = [
            'low'    => 0x10B981, // Green
            'medium' => 0xF59E0B, // Amber
            'high'   => 0xF97316, // Orange
            'urgent' => 0xEF4444, // Red
        ];
        $priority = $ticketData['priority'] ?? 'medium';

        // Truncate long messages for the embed preview
        $preview = $ticketData['message'] ?? '';
        if (mb_strlen($preview) > 300) {
            $preview = mb_substr($preview, 0, 297) . '…';
        }

        $embed = [
            'title'  => '🎫 Neues Support-Ticket #' . ($ticketData['ticket_ref'] ?? ''),
            'color'  => $priorityColors[$priority] ?? 0xF59E0B,
            'fields' => [
                [
                    'name'   => 'Referenz',
                    'value'  => '`' . ($ticketData['ticket_ref'] ?? 'N/A') . '`',
                    'inline' => true,
                ],
                [
                    'name'   => 'Priorität',
                    'value'  => $priorityLabels[$priority] ?? $priority,
                    'inline' => true,
                ],
                [
                    'name'   => 'Name',
                    'value'  => $ticketData['name'] ?? 'N/A',
                    'inline' => true,
                ],
                [
                    'name'   => 'E-Mail',
                    'value'  => $ticketData['email'] ?? 'N/A',
                    'inline' => true,
                ],
                [
                    'name'   => 'Betreff',
                    'value'  => $ticketData['subject'] ?? 'N/A',
                    'inline' => false,
                ],
                [
                    'name'   => 'Nachricht',
                    'value'  => $preview ?: '—',
                    'inline' => false,
                ],
            ],
            'footer'    => ['text' => 'Dohmeyer Systems · Support-Portal'],
            'timestamp' => date('c'),
        ];

        return $this->sendMessage('', [$embed]);
    }

    /**
     * Send customer reply notification
     */
    public function sendCustomerReplyNotification(array $ticket, string $message): bool {
        $preview = mb_strlen($message) > 300
            ? mb_substr($message, 0, 297) . '…'
            : $message;

        $ref = $ticket['ticket_ref'] ?? strtoupper(substr($ticket['ticket_hash'] ?? '', 0, 8));

        $embed = [
            'title'  => '💬 Kundenantwort auf Ticket #' . $ref,
            'color'  => 0x3B82F6, // Blue
            'fields' => [
                [
                    'name'   => 'Referenz',
                    'value'  => '`' . $ref . '`',
                    'inline' => true,
                ],
                [
                    'name'   => 'Status',
                    'value'  => $ticket['status'] ?? 'N/A',
                    'inline' => true,
                ],
                [
                    'name'   => 'Name',
                    'value'  => $ticket['name'] ?? 'N/A',
                    'inline' => true,
                ],
                [
                    'name'   => 'E-Mail',
                    'value'  => $ticket['email'] ?? 'N/A',
                    'inline' => true,
                ],
                [
                    'name'   => 'Betreff',
                    'value'  => $ticket['subject'] ?? 'N/A',
                    'inline' => false,
                ],
                [
                    'name'   => 'Nachricht',
                    'value'  => $preview ?: '—',
                    'inline' => false,
                ],
            ],
            'footer'    => ['text' => 'Dohmeyer Systems · Support-Portal'],
            'timestamp' => date('c'),
        ];

        return $this->sendMessage('', [$embed]);
    }

    /**
     * Send license created notification
     */
    public function sendLicenseCreatedNotification(array $license, array $product, ?array $user): bool {
        $type = match($license['type'] ?? '') {
            'lifetime'     => 'Lebenslang',
            'subscription' => 'Abonnement',
            'per_domain'   => 'Pro-Domain',
            default        => $license['type'] ?? '—',
        };
        $embed = [
            'title'  => '🔑 Neue Lizenz erstellt',
            'color'  => 0x10B981, // Green
            'fields' => [
                ['name' => 'Schlüssel',   'value' => '`' . ($license['license_key'] ?? '—') . '`', 'inline' => false],
                ['name' => 'Produkt',     'value' => $product['name'] ?? '—',                       'inline' => true],
                ['name' => 'Typ',         'value' => $type,                                          'inline' => true],
                ['name' => 'Status',      'value' => $license['status'] ?? '—',                     'inline' => true],
                ['name' => 'Kunde',       'value' => $user['name']  ?? '—',                         'inline' => true],
                ['name' => 'E-Mail',      'value' => $user['email'] ?? '—',                         'inline' => true],
                ['name' => 'Gültig bis',  'value' => $license['expires_at'] ? date('d.m.Y', strtotime($license['expires_at'])) : 'Lebenslang', 'inline' => true],
            ],
            'footer'    => ['text' => 'Dohmeyer Systems · Lizenzsystem'],
            'timestamp' => date('c'),
        ];
        return $this->sendMessage('', [$embed]);
    }

    /**
     * Send quote accepted notification
     */
    public function sendQuoteAcceptedNotification(array $orderDetails, string $invoiceReference): bool {
        $embed = [
            'title' => 'Angebot akzeptiert',
            'color' => 0x3B82F6, // Blue
            'fields' => [
                [
                    'name' => 'Projekt',
                    'value' => $orderDetails['project_title'] ?? 'N/A',
                    'inline' => true
                ],
                [
                    'name' => 'Betrag',
                    'value' => number_format($orderDetails['quoted_amount'] ?? 0, 2, ',', '.') . ' EUR',
                    'inline' => true
                ],
                [
                    'name' => 'Kunde',
                    'value' => ($orderDetails['first_name'] ?? '') . ' ' . ($orderDetails['last_name'] ?? ''),
                    'inline' => true
                ],
                [
                    'name' => 'Rechnung',
                    'value' => '`' . $invoiceReference . '`',
                    'inline' => false
                ]
            ],
            'footer' => [
                'text' => 'Rechnung in Haben erstellt'
            ],
            'timestamp' => date('c')
        ];

        return $this->sendMessage('', [$embed]);
    }
}
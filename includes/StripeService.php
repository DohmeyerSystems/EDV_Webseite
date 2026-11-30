<?php
/**
 * StripeService – schlanker Client für die Stripe-API (ersetzt Mollie), ohne SDK und Composer.
 *
 * Stripe erwartet Formular-Parameter (application/x-www-form-urlencoded) mit Klammer-Notation für verschachtelte Felder
 * (line_items[0][price_data][currency]=eur) und antwortet mit JSON. Beträge in Cent.
 *
 * Doku: https://docs.stripe.com/api
 */
class StripeService
{
    private string $secretKey;
    private string $apiBase;
    /** @var callable|null fn(string $method, string $url, array $headers, ?string $body): array{status:int, body:string} */
    private $transport;

    public function __construct(?string $secretKey = null, ?callable $transport = null, ?string $apiBase = null)
    {
        $this->secretKey = $secretKey ?? (defined('STRIPE_SECRET_KEY') ? STRIPE_SECRET_KEY : '');
        $this->apiBase   = rtrim($apiBase ?? (defined('STRIPE_API_BASE') && STRIPE_API_BASE ? STRIPE_API_BASE : 'https://api.stripe.com'), '/');
        $this->transport = $transport;
    }

    public function isConfigured(): bool
    {
        return $this->secretKey !== '';
    }

    // ── HTTP ──────────────────────────────────────────────────────────────────

    /**
     * Antwort immer als Array: success, status, data (decoded JSON), error (Meldung), code (Stripe-Fehlercode oder Typ)
     *
     * $idempotencyKey: Stripe führt eine POST-Anfrage mit demselben Schlüssel höchstens einmal aus (24 h). So legt
     * ein doppelt abgeschicktes Formular oder ein wiederholter Webhook nichts doppelt an.
     */
    public function request(string $method, string $path, array $params = [], ?string $idempotencyKey = null): array
    {
        if (!$this->isConfigured()) {
            return $this->failure(0, 'not_configured', 'Stripe ist nicht konfiguriert (STRIPE_SECRET_KEY).');
        }
        $url     = $this->apiBase . '/v1' . $path;
        $body    = null;
        $headers = ['Authorization: Bearer ' . $this->secretKey];
        $encoded = self::encode($params);
        if ($method === 'GET' || $method === 'DELETE') {
            if ($encoded !== '') {
                $url .= '?' . $encoded;
            }
        } else {
            $body      = $encoded;
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            if ($idempotencyKey !== null) {
                $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
            }
        }

        try {
            $response = $this->send($method, $url, $headers, $body);
        } catch (Throwable $e) {
            error_log('[Stripe] ' . $method . ' ' . $path . ' fehlgeschlagen: ' . $e->getMessage());
            return $this->failure(0, 'network', 'Stripe nicht erreichbar: ' . $e->getMessage());
        }

        $decoded = json_decode($response['body'], true);
        if ($response['status'] >= 200 && $response['status'] < 300) {
            return ['success' => true, 'status' => $response['status'], 'data' => $decoded, 'error' => null, 'code' => null];
        }
        $error   = is_array($decoded['error'] ?? null) ? $decoded['error'] : [];
        $message = $error['message'] ?? ('HTTP ' . $response['status']);
        error_log('[Stripe] ' . $method . ' ' . $path . ' → ' . $response['status'] . ': ' . $message);
        return $this->failure($response['status'], $error['code'] ?? ($error['type'] ?? 'http_' . $response['status']), $message);
    }

    private function failure(int $status, string $code, string $message): array
    {
        return ['success' => false, 'status' => $status, 'data' => null, 'error' => $message, 'code' => $code];
    }

    private function send(string $method, string $url, array $headers, ?string $body): array
    {
        if ($this->transport) {
            return ($this->transport)($method, $url, $headers, $body);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 60,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $responseBody = curl_exec($ch);
        if ($responseBody === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException($error);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['status' => $status, 'body' => (string) $responseBody];
    }

    /**
     * Formular-Kodierung nach Stripe: verschachtelte Arrays in Klammer-Notation, Wahrheitswerte als true/false,
     * null-Werte werden weggelassen, leere Zeichenkette löscht ein Feld (Stripe-Konvention).
     */
    public static function encode(array $params, string $prefix = ''): string
    {
        $parts = [];
        foreach ($params as $key => $value) {
            if ($value === null) {
                continue;
            }
            $name = $prefix === '' ? (string) $key : $prefix . '[' . $key . ']';
            if (is_array($value)) {
                $nested = self::encode($value, $name);
                if ($nested !== '') {
                    $parts[] = $nested;
                }
                continue;
            }
            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }
            $parts[] = rawurlencode($name) . '=' . rawurlencode((string) $value);
        }
        return implode('&', $parts);
    }

    // ── Ressourcen ────────────────────────────────────────────────────────────

    public function createCustomer(array $params, ?string $idempotencyKey = null): array
    {
        return $this->request('POST', '/customers', $params, $idempotencyKey);
    }

    public function updateCustomer(string $id, array $params): array
    {
        return $this->request('POST', '/customers/' . rawurlencode($id), $params);
    }

    public function retrieveCustomer(string $id): array
    {
        return $this->request('GET', '/customers/' . rawurlencode($id));
    }

    public function createCheckoutSession(array $params, ?string $idempotencyKey = null): array
    {
        return $this->request('POST', '/checkout/sessions', $params, $idempotencyKey);
    }

    public function retrieveCheckoutSession(string $id, array $expand = []): array
    {
        return $this->request('GET', '/checkout/sessions/' . rawurlencode($id), $expand ? ['expand' => $expand] : []);
    }

    public function retrieveSubscription(string $id): array
    {
        return $this->request('GET', '/subscriptions/' . rawurlencode($id));
    }

    public function updateSubscription(string $id, array $params, ?string $idempotencyKey = null): array
    {
        return $this->request('POST', '/subscriptions/' . rawurlencode($id), $params, $idempotencyKey);
    }

    /** Sofort kündigen (ohne Erstattung); zum Periodenende kündigt updateSubscription mit cancel_at_period_end */
    public function cancelSubscription(string $id): array
    {
        return $this->request('DELETE', '/subscriptions/' . rawurlencode($id));
    }

    public function createBillingPortalSession(array $params): array
    {
        return $this->request('POST', '/billing_portal/sessions', $params);
    }

    // ── Webhooks ──────────────────────────────────────────────────────────────

    /**
     * Prüft die Signatur eines Webhooks (Header Stripe-Signature: t=…,v1=…) nach
     * https://docs.stripe.com/webhooks#verify-manually und liefert das Ereignis oder null.
     * $tolerance: höchstens so viele Sekunden alt (Schutz gegen Wiedereinspielen).
     */
    public static function verifyWebhook(string $payload, string $signatureHeader, string $secret, int $tolerance = 300, ?int $now = null): ?array
    {
        if ($secret === '' || $signatureHeader === '') {
            return null;
        }
        $timestamp  = null;
        $signatures = [];
        foreach (explode(',', $signatureHeader) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't') {
                $timestamp = (int) $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }
        if (!$timestamp || !$signatures) {
            return null;
        }
        if (abs(($now ?? time()) - $timestamp) > $tolerance) {
            return null;
        }
        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                $event = json_decode($payload, true);
                return is_array($event) && isset($event['id'], $event['type']) ? $event : null;
            }
        }
        return null;
    }

    /** Signatur-Header für Tests und lokale Simulation */
    public static function signPayload(string $payload, string $secret, ?int $timestamp = null): string
    {
        $timestamp ??= time();
        return 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
    }
}

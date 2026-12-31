<?php
/**
 * HabenService – Anbindung an die Buchhaltung „Haben“ (Fork DohmeyerSystems/Buchhaltung) über die REST-API /api/v1.
 *
 * Ersetzt Lexware Office vollständig: Kontakte, Rechnungen (anlegen + festschreiben), Angebote (anlegen, festschreiben,
 * PDF, Rechnung daraus). Die Stripe-Umsätze holt Haben für den Bankabgleich selbst ab (Einstellungen → Bank → Stripe).
 *
 * Einheiten wie in Haben: Beträge in Cent, Steuersätze in Basispunkten (1900 = 19 %), Mengen in Tausendsteln.
 * Nach außen (Website) arbeitet der Service mit Euro-Beträgen als float, wie bisher LexwareService.
 *
 * Benötigte Token-Rechte (Haben → Einstellungen → KI-Assistenten und API):
 *   kontakte:schreiben, rechnungen:festschreiben, angebote:festschreiben
 *
 * Doku der API: docs/api.md im Buchhaltungs-Repo bzw. https://<haben>/api/v1/openapi.json
 */
class HabenService
{
    /** Kennung dieser Website als externe Quelle in Haben (externalSource) */
    public const EXTERNAL_SOURCE = 'website';

    /** Präfix der externen Referenz für Rechnungen, die beim Anlegen schon über Stripe bezahlt sind */
    public const PAID_PREFIX = 'stripe-';

    private string $baseUrl;
    private string $token;
    /** @var callable|null fn(string $method, string $url, array $headers, ?string $body): array{status:int, body:string, headers:array} */
    private $transport;

    public function __construct(?string $baseUrl = null, ?string $token = null, ?callable $transport = null)
    {
        $this->baseUrl   = rtrim($baseUrl ?? (defined('HABEN_API_URL') ? HABEN_API_URL : ''), '/');
        $this->token     = $token ?? (defined('HABEN_API_TOKEN') ? HABEN_API_TOKEN : '');
        $this->transport = $transport;
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl !== '' && $this->token !== '';
    }

    // ── HTTP ──────────────────────────────────────────────────────────────────

    /**
     * Ein Aufruf der API. Antwort immer als Array:
     *   success (bool), status (int), data (array|null), error (string|null), code (string|null),
     *   errorDetails (array|null, z. B. existingId oder umsatzgrenze), raw (string, nur bei $raw = true)
     */
    public function request(string $method, string $path, ?array $body = null, array $query = [], bool $raw = false): array
    {
        if (!$this->isConfigured()) {
            return $this->failure(0, 'not_configured', 'Haben ist nicht konfiguriert (HABEN_API_URL / HABEN_API_TOKEN).');
        }

        $url = $this->baseUrl . $path;
        $query = array_filter($query, fn($v) => $v !== null && $v !== '');
        if ($query) {
            $url .= '?' . http_build_query($query);
        }

        $headers = ['Authorization: Bearer ' . $this->token, 'Accept: application/json'];
        $payload = null;
        if ($body !== null) {
            $payload   = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $headers[] = 'Content-Type: application/json';
        }

        try {
            $response = $this->send($method, $url, $headers, $payload);
        } catch (Throwable $e) {
            error_log('[Haben] ' . $method . ' ' . $path . ' fehlgeschlagen: ' . $e->getMessage());
            return $this->failure(0, 'network', 'Haben nicht erreichbar: ' . $e->getMessage());
        }

        $status = $response['status'];
        if ($status >= 200 && $status < 300) {
            if ($raw) {
                return ['success' => true, 'status' => $status, 'data' => null, 'raw' => $response['body'],
                        'headers' => $response['headers'], 'error' => null, 'code' => null, 'errorDetails' => null];
            }
            $decoded = $response['body'] === '' ? null : json_decode($response['body'], true);
            return ['success' => true, 'status' => $status, 'data' => $decoded, 'error' => null, 'code' => null, 'errorDetails' => null];
        }

        $decoded = json_decode($response['body'], true);
        $error   = is_array($decoded['error'] ?? null) ? $decoded['error'] : [];
        $message = $error['message'] ?? ('HTTP ' . $status);
        error_log('[Haben] ' . $method . ' ' . $path . ' → ' . $status . ': ' . $message);
        return $this->failure($status, $error['code'] ?? 'http_' . $status, $message, $error);
    }

    private function failure(int $status, string $code, string $message, array $details = []): array
    {
        return ['success' => false, 'status' => $status, 'data' => null, 'error' => $message, 'code' => $code,
                'errorDetails' => $details ?: null];
    }

    private function send(string $method, string $url, array $headers, ?string $body): array
    {
        if ($this->transport) {
            return ($this->transport)($method, $url, $headers, $body);
        }

        $responseHeaders = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$responseHeaders) {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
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
        return ['status' => $status, 'body' => (string) $responseBody, 'headers' => $responseHeaders];
    }

    // ── Umrechnung ────────────────────────────────────────────────────────────

    public static function toCents($euro): int
    {
        return (int) round(((float) $euro) * 100);
    }

    public static function toEuro($cents): float
    {
        return round(((int) $cents) / 100, 2);
    }

    /** Einheiten der Website (Lexware-Schreibweise) auf die Einheiten von Haben */
    public static function unit(?string $unit): string
    {
        $map = [
            'stück' => 'Stk.', 'stk' => 'Stk.', 'stk.' => 'Stk.', 'stueck' => 'Stk.',
            'monat' => 'Monat', 'monate' => 'Monat',
            'stunde' => 'Std.', 'stunden' => 'Std.', 'std' => 'Std.', 'std.' => 'Std.',
            'tag' => 'Tag', 'tage' => 'Tag',
            'pauschal' => 'Psch.', 'pauschale' => 'Psch.', 'psch' => 'Psch.', 'psch.' => 'Psch.',
            'km' => 'km',
        ];
        $key = mb_strtolower(trim((string) $unit));
        return $map[$key] ?? 'Stk.';
    }

    private static function taxRate(): int
    {
        return defined('HABEN_TAX_RATE') ? (int) HABEN_TAX_RATE : 0;
    }

    private static function priceMode(): string
    {
        return (defined('HABEN_PRICE_MODE') && HABEN_PRICE_MODE === 'brutto') ? 'brutto' : 'netto';
    }

    /** Positionen im Format von Haben aus items[] oder einer Einzelposition (service_name, description, amount) */
    public static function lines(array $data): array
    {
        $items = $data['items'] ?? [];
        if (!$items) {
            $items = [[
                'name'        => $data['service_name'] ?? $data['title'] ?? 'Dienstleistung',
                'description' => $data['description'] ?? '',
                'quantity'    => 1,
                'unit'        => 'Stk.',
                'price'       => $data['amount'] ?? 0,
            ]];
        }

        $lines = [];
        foreach ($items as $item) {
            $line = [
                // Haben verlangt eine einzeilige Bezeichnung; der Rest gehört in detail
                'description' => mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($item['name'] ?? 'Dienstleistung'))), 0, 200),
                'quantity'    => (int) round(((float) ($item['quantity'] ?? 1)) * 1000),
                'unit'        => self::unit($item['unit'] ?? null),
                'unitPrice'   => self::toCents($item['price'] ?? 0),
                'taxRate'     => isset($item['tax_rate_bp']) ? (int) $item['tax_rate_bp'] : self::taxRate(),
            ];
            if (!empty($item['description'])) {
                $line['detail'] = mb_substr((string) $item['description'], 0, 2000);
            }
            $lines[] = $line;
        }
        return $lines;
    }

    // ── Kontakte ──────────────────────────────────────────────────────────────

    /** Kontaktfelder von Haben aus first_name, last_name, company, email, street, zip, city, country, phone, vat_id */
    public static function contactPayload(array $data): array
    {
        $person = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
        $name   = trim((string) ($data['company'] ?? '')) !== '' ? trim($data['company']) : $person;
        if ($name === '') {
            $name = $data['email'] ?? 'Unbekannt';
        }
        $country = strtoupper(trim((string) ($data['country'] ?? 'DE')));
        $payload = [
            'name'    => mb_substr($name, 0, 200),
            'strasse' => mb_substr((string) ($data['street'] ?? ''), 0, 200),
            'plz'     => mb_substr((string) ($data['zip'] ?? ''), 0, 10),
            'ort'     => mb_substr((string) ($data['city'] ?? ''), 0, 100),
            'land'    => preg_match('/^[A-Z]{2}$/', $country) ? $country : 'DE',
            'email'   => (string) ($data['email'] ?? ''),
        ];
        if (!empty($data['phone'])) {
            $payload['telefon'] = (string) $data['phone'];
        }
        if (!empty($data['vat_id'])) {
            $payload['ustId'] = strtoupper(preg_replace('/[\s.\-]/', '', (string) $data['vat_id']));
        }
        return $payload;
    }

    /**
     * Felder, die Haben bei validation_failed weglassen darf, ohne dass der Kontakt falsch wird: Telefon und USt-IdNr.
     * (z. B. eine ältere USt-IdNr. in einer Form, die Haben nicht annimmt). Liefert $data ohne das erste davon oder null.
     */
    private static function withoutOptionalField(array $data): ?array
    {
        foreach (['phone', 'vat_id'] as $field) {
            if (!empty($data[$field])) {
                unset($data[$field]);
                return $data;
            }
        }
        return null;
    }

    public function createContact(array $data): array
    {
        $result = $this->request('POST', '/kontakte', self::contactPayload($data));
        if ($result['success'] && isset($result['data']['id'])) {
            return ['success' => true, 'contact_id' => $result['data']['id'], 'data' => $result['data']];
        }
        // Eine ungültige Telefonnummer oder USt-IdNr. soll den Kontakt nicht verhindern
        if (!$result['success'] && ($result['code'] ?? '') === 'validation_failed' && ($fewer = self::withoutOptionalField($data)) !== null) {
            return $this->createContact($fewer);
        }
        return $result;
    }

    /**
     * Kontakt ändern. Nur Felder mit Inhalt gehen mit: Ein leeres Feld der Website (z. B. noch keine Rechnungsadresse)
     * soll die in Haben gepflegte Anschrift nicht löschen. Name und Land setzt contactPayload immer.
     * Ausnahme USt-IdNr.: Steht vat_id in $data (auch leer, z. B. nach dem Wechsel zu Privatperson), gilt sie.
     */
    public function updateContact(string $contactId, array $data): array
    {
        $payload = array_filter(self::contactPayload($data), fn($value) => $value !== '');
        if (array_key_exists('vat_id', $data)) {
            $payload['ustId'] = self::contactPayload(['vat_id' => $data['vat_id']])['ustId'] ?? '';
        }
        $result  = $this->request('PATCH', '/kontakte/' . rawurlencode($contactId), $payload);
        if (!$result['success'] && ($result['code'] ?? '') === 'validation_failed' && ($fewer = self::withoutOptionalField($data)) !== null) {
            return $this->updateContact($contactId, $fewer);
        }
        return $result;
    }

    public function getContact(string $contactId): array
    {
        return $this->request('GET', '/kontakte/' . rawurlencode($contactId));
    }

    /** Sucht einen Kontakt, dessen E-Mail-Adresse genau passt (q sucht unscharf in Name, E-Mail und Kundennummer) */
    public function findContactByEmail(string $email): array
    {
        $email = mb_strtolower(trim($email));
        if ($email === '') {
            return ['success' => false, 'error' => 'Keine E-Mail-Adresse'];
        }
        $result = $this->request('GET', '/kontakte', null, ['q' => $email, 'limit' => 50]);
        if (!$result['success']) {
            return $result;
        }
        foreach ($result['data']['data'] ?? [] as $contact) {
            $addresses = array_map(fn($a) => mb_strtolower(trim($a)), explode(',', (string) ($contact['email'] ?? '')));
            if (in_array($email, $addresses, true)) {
                return ['success' => true, 'contact_id' => $contact['id'], 'data' => $contact];
            }
        }
        return ['success' => false, 'error' => 'Kein Kontakt mit dieser E-Mail-Adresse'];
    }

    public function findOrCreateContact(array $data): array
    {
        if (!empty($data['email'])) {
            $found = $this->findContactByEmail($data['email']);
            if ($found['success']) {
                return ['success' => true, 'contact_id' => $found['contact_id'], 'created' => false];
            }
            if (($found['code'] ?? null) === 'network' || ($found['code'] ?? null) === 'not_configured') {
                return $found;
            }
        }
        $created = $this->createContact($data);
        if ($created['success']) {
            return ['success' => true, 'contact_id' => $created['contact_id'], 'created' => true];
        }
        return $created;
    }

    /** Vorhandene ID prüfen, sonst per E-Mail finden oder anlegen; liefert die ID oder null */
    public function ensureContact(array $data, ?string $knownId = null): ?string
    {
        if ($knownId) {
            $existing = $this->getContact($knownId);
            if ($existing['success']) {
                return $knownId;
            }
        }
        $result = $this->findOrCreateContact($data);
        return $result['success'] ? $result['contact_id'] : null;
    }

    // ── Rechnungen ────────────────────────────────────────────────────────────

    /**
     * Rechnung anlegen und (Vorgabe) festschreiben.
     *
     * $data:
     *   contact_id (Pflicht, Haben-Kontakt), items[] {name, description, quantity, unit, price} oder service_name/amount,
     *   date, service_from, service_to, payment_term_days, introduction, remark, order_reference,
     *   external_id (Idempotenz: dieselbe ID liefert dieselbe Rechnung), paid_via + paid_on (bereits bezahlt)
     *
     * Antwort: success, invoice_id, invoice_number, finalized, data (normalisiert), error, code
     * Kann Haben nicht festschreiben (code umsatzgrenze: Kleinunternehmergrenze bestätigen; code unprocessable: es fehlt
     * etwas, z. B. die Anschrift des Kunden), bleibt die Rechnung Entwurf: success = true, finalized = false,
     * needs_review = true. Das erledigt bewusst ein Mensch in Haben.
     */
    public function createInvoice(array $data, bool $finalize = true): array
    {
        if (empty($data['contact_id'])) {
            return ['success' => false, 'error' => 'Rechnung ohne Haben-Kontakt (contact_id) nicht möglich.'];
        }

        $draft = ['contactId' => $data['contact_id'], 'lines' => self::lines($data), 'priceMode' => self::priceMode()];
        if (!empty($data['date']))              $draft['issueDate'] = date('Y-m-d', strtotime($data['date']));
        if (!empty($data['service_from']))      $draft['serviceFrom'] = $data['service_from'];
        if (!empty($data['service_to']))        $draft['serviceTo'] = $data['service_to'];
        if (!empty($data['payment_term_days'])) $draft['paymentTermDays'] = (int) $data['payment_term_days'];
        if (!empty($data['introduction']))      $draft['intro'] = $data['introduction'];
        if (!empty($data['remark']))            $draft['note'] = $data['remark'];
        if (!empty($data['order_reference']))   $draft['sellerOrderReference'] = mb_substr((string) $data['order_reference'], 0, 100);
        if (!empty($data['external_id'])) {
            $draft['externalSource'] = self::EXTERNAL_SOURCE;
            $draft['externalId']     = mb_substr((string) $data['external_id'], 0, 100);
        }
        if (!empty($data['paid_via'])) {
            $draft['paymentMethod'] = 'bereits_bezahlt';
            $draft['paidVia']       = $data['paid_via'];
            $draft['paidOn']        = date('Y-m-d', strtotime($data['paid_on'] ?? 'today'));
        }

        $created = $this->request('POST', '/rechnungen', $draft);
        if (!$created['success'] || empty($created['data']['id'])) {
            return $created + ['invoice_id' => null];
        }

        $invoice = $created['data'];
        if (!$finalize || ($invoice['status'] ?? '') === 'final') {
            return $this->invoiceResult($invoice, ($invoice['status'] ?? '') === 'final');
        }
        return $this->finalizeInvoice($invoice['id']);
    }

    /** Entwurf festschreiben; ist er schon festgeschrieben, kommt die Rechnung unverändert zurück */
    public function finalizeInvoice(string $invoiceId): array
    {
        $result = $this->request('POST', '/rechnungen/' . rawurlencode($invoiceId) . '/festschreiben');
        if ($result['success']) {
            return $this->invoiceResult($result['data'], true);
        }
        if (($result['code'] ?? '') === 'conflict') {
            $current = $this->request('GET', '/rechnungen/' . rawurlencode($invoiceId));
            if ($current['success'] && ($current['data']['status'] ?? '') === 'final') {
                return $this->invoiceResult($current['data'], true);
            }
        }
        if (in_array($result['code'] ?? '', ['umsatzgrenze', 'unprocessable'], true)) {
            // Die Rechnung liegt als Entwurf in Haben: Kleinunternehmergrenze bestätigen oder fehlende Angaben
            // (etwa die Anschrift des Kunden) ergänzen und dort festschreiben. Die ID bleibt, ein erneuter Aufruf mit
            // derselben externen Referenz versucht das Festschreiben noch einmal.
            $draft = $this->request('GET', '/rechnungen/' . rawurlencode($invoiceId));
            $out = $this->invoiceResult($draft['data'] ?? ['id' => $invoiceId], false);
            $out['needs_review'] = true;
            $out['error'] = $result['error'];
            $out['code']  = $result['code'];
            return $out;
        }
        return $result + ['invoice_id' => $invoiceId, 'finalized' => false];
    }

    private function invoiceResult(array $invoice, bool $finalized): array
    {
        $normalized = self::normalizeInvoice($invoice);
        return [
            'success'        => true,
            'invoice_id'     => $normalized['id'],
            'invoice_number' => $normalized['number'],
            'finalized'      => $finalized,
            'needs_review'   => false,
            'data'           => $normalized,
            'error'          => null,
            'code'           => null,
        ];
    }

    /** Rechnung aus Haben in die Form, die die Website anzeigt (Beträge in Euro) */
    public static function normalizeInvoice(array $invoice): array
    {
        $lines = $invoice['lines'] ?? [];
        return [
            'id'          => $invoice['id'] ?? null,
            'number'      => $invoice['number'] ?? null,
            'status'      => $invoice['status'] ?? null,           // draft | final
            'list_status' => $invoice['listStatus'] ?? null,       // entwurf, offen, teilbezahlt, bezahlt, ueberfaellig, storniert …
            'kind'        => $invoice['kind'] ?? 'rechnung',
            'contact_id'  => $invoice['contactId'] ?? null,
            'customer'    => $invoice['customer'] ?? '',
            'issue_date'  => $invoice['issueDate'] ?? null,
            'due_date'    => $invoice['dueDate'] ?? null,
            'net'         => self::toEuro($invoice['net'] ?? 0),
            'gross'       => self::toEuro($invoice['gross'] ?? 0),
            'paid'        => self::toEuro($invoice['paid'] ?? 0),
            'open'        => self::toEuro($invoice['open'] ?? 0),
            'payment_method' => $invoice['paymentMethod'] ?? null,
            'title'       => $lines[0]['description'] ?? ($invoice['customer'] ?? 'Rechnung'),
            'external_id' => $invoice['externalId'] ?? null,
            'url'         => $invoice['url'] ?? null,
        ];
    }

    /**
     * Zustand für die Website: paid, open, overdue, draft, cancelled.
     * Ein Vermerk „bereits bezahlt“ zählt als bezahlt, auch bevor der Bankabgleich die Zahlung zugeordnet hat.
     */
    public static function displayStatus(array $normalized): string
    {
        $status = $normalized['list_status'] ?? '';
        if (($normalized['status'] ?? '') === 'draft') return 'draft';
        if (in_array($status, ['storniert', 'storno', 'korrektur'], true)) return 'cancelled';
        if (in_array($status, ['bezahlt', 'ausgebucht'], true)) return 'paid';
        if (($normalized['payment_method'] ?? '') === 'bereits_bezahlt') return 'paid';
        // Die Liste von Haben (GET /rechnungen) nennt die Zahlungsart nicht. Die Referenz stripe-<ID> vergibt die
        // Website nur für Rechnungen, die schon über Stripe bezahlt sind (habenCreatePaidInvoice).
        if (strpos((string) ($normalized['external_id'] ?? ''), self::PAID_PREFIX) === 0) return 'paid';
        if ($status === 'ueberfaellig') return 'overdue';
        return 'open';
    }

    public function getInvoice(string $invoiceId): array
    {
        $result = $this->request('GET', '/rechnungen/' . rawurlencode($invoiceId));
        if ($result['success']) {
            $result['invoice'] = self::normalizeInvoice($result['data']);
        }
        return $result;
    }

    /** Rechnung zu einer externen Referenz (externalSource = website) */
    public function findInvoiceByExternalId(string $externalId): ?array
    {
        $result = $this->request('GET', '/rechnungen', null,
            ['externalSource' => self::EXTERNAL_SOURCE, 'externalId' => $externalId, 'limit' => 1]);
        $row = $result['success'] ? ($result['data']['data'][0] ?? null) : null;
        return $row ? self::normalizeInvoice($row) : null;
    }

    /** Festgeschriebene Rechnungen eines Kontakts (Entwürfe sieht der Kunde nicht) */
    public function getContactInvoices(string $contactId): array
    {
        $invoices = [];
        $offset   = 0;
        do {
            $result = $this->request('GET', '/rechnungen', null,
                ['contactId' => $contactId, 'status' => 'final', 'limit' => 500, 'offset' => $offset]);
            if (!$result['success']) {
                return $result + ['invoices' => []];
            }
            if (!is_array($result['data'] ?? null) || !is_array($result['data']['data'] ?? null)) {
                // z. B. HTML-Login-Seite statt JSON (falsche HABEN_API_URL oder Proxy davor)
                error_log('[Haben] GET /rechnungen: unerwartete Antwort (kein JSON mit "data"). HABEN_API_URL prüfen.');
                return ['success' => false, 'error' => 'Unerwartete Antwort der Buchhaltung.', 'invoices' => []];
            }
            foreach ($result['data']['data'] as $row) {
                if (is_array($row)) {   // unerwartete Einträge überspringen statt TypeError
                    $invoices[] = self::normalizeInvoice($row);
                }
            }
            $offset += 500;
        } while ($offset < (int) ($result['data']['total'] ?? 0));
        return ['success' => true, 'invoices' => $invoices];
    }

    public function getInvoicePdf(string $invoiceId): array
    {
        return $this->downloadPdf('/rechnungen/' . rawurlencode($invoiceId) . '/pdf', 'Rechnung');
    }

    private function downloadPdf(string $path, string $fallbackName): array
    {
        $result = $this->request('GET', $path, null, [], true);
        if (!$result['success']) {
            return $result;
        }
        $filename = $fallbackName . '.pdf';
        $disposition = $result['headers']['content-disposition'] ?? '';
        if (preg_match("/filename\\*=UTF-8''([^;]+)/i", $disposition, $m)) {
            $filename = rawurldecode($m[1]);
        }
        return ['success' => true, 'pdf' => $result['raw'], 'filename' => $filename];
    }

    // ── Angebote ──────────────────────────────────────────────────────────────

    /**
     * Angebot anlegen und (Vorgabe) festschreiben.
     * $data: contact_id, items[] oder service_name/description/amount, date, expiration_date, introduction, remark
     * Antwort: success, quote_id, quote_number, finalized, data
     */
    public function createQuote(array $data, bool $finalize = true): array
    {
        if (empty($data['contact_id'])) {
            return ['success' => false, 'error' => 'Angebot ohne Haben-Kontakt (contact_id) nicht möglich.'];
        }
        $draft = ['contactId' => $data['contact_id'], 'lines' => self::lines($data), 'priceMode' => self::priceMode()];
        if (!empty($data['date']))            $draft['issueDate'] = date('Y-m-d', strtotime($data['date']));
        if (!empty($data['expiration_date'])) $draft['validUntil'] = date('Y-m-d', strtotime($data['expiration_date']));
        if (!empty($data['introduction']))    $draft['intro'] = $data['introduction'];
        if (!empty($data['remark']))          $draft['note'] = $data['remark'];
        if (!empty($data['order_reference'])) $draft['sellerOrderReference'] = mb_substr((string) $data['order_reference'], 0, 100);

        $created = $this->request('POST', '/angebote', $draft);
        if (!$created['success'] || empty($created['data']['id'])) {
            return $created + ['quote_id' => null];
        }
        $quote = $created['data'];
        if ($finalize) {
            $final = $this->request('POST', '/angebote/' . rawurlencode($quote['id']) . '/festschreiben');
            if (!$final['success']) {
                return $final + ['quote_id' => $quote['id'], 'finalized' => false];
            }
            $quote = $final['data'];
        }
        return [
            'success'      => true,
            'quote_id'     => $quote['id'],
            'quote_number' => $quote['number'] ?? null,
            'finalized'    => ($quote['status'] ?? '') === 'final',
            'data'         => $quote,
        ];
    }

    public function getQuote(string $quoteId): array
    {
        return $this->request('GET', '/angebote/' . rawurlencode($quoteId));
    }

    public function getQuotePdf(string $quoteId): array
    {
        return $this->downloadPdf('/angebote/' . rawurlencode($quoteId) . '/pdf', 'Angebot');
    }

    /** angenommen | abgelehnt | null */
    public function setQuoteDecision(string $quoteId, ?string $decision): array
    {
        return $this->request('POST', '/angebote/' . rawurlencode($quoteId) . '/entscheidung', ['decision' => $decision]);
    }

    /**
     * Rechnung aus dem Angebot (gilt damit als angenommen) und festschreiben. Gibt es die Rechnung schon (409 mit
     * existingId, etwa nach einem Abbruch), wird sie weiterverwendet statt eine zweite anzulegen.
     */
    public function createInvoiceFromQuote(string $quoteId, bool $finalize = true): array
    {
        $result = $this->request('POST', '/angebote/' . rawurlencode($quoteId) . '/rechnung');
        if ($result['success']) {
            $invoiceId = $result['data']['id'];
        } elseif (($result['code'] ?? '') === 'conflict' && !empty($result['errorDetails']['existingId'])) {
            $invoiceId = $result['errorDetails']['existingId'];
        } else {
            return $result + ['invoice_id' => null];
        }

        if (!$finalize) {
            $current = $this->request('GET', '/rechnungen/' . rawurlencode($invoiceId));
            return $current['success'] ? $this->invoiceResult($current['data'], ($current['data']['status'] ?? '') === 'final')
                                       : $current + ['invoice_id' => $invoiceId];
        }
        return $this->finalizeInvoice($invoiceId);
    }

    /**
     * Festgeschriebenes Angebot bzw. festgeschriebene Rechnung mit der Mail-Vorlage aus Haben an den Kunden senden
     * (Recht angebote:versenden bzw. rechnungen:versenden). $hint steht als eigener Absatz vor der Grußformel, etwa ein
     * Link zum Annehmen oder Bezahlen. Jeder Aufruf sendet eine Mail; nur nach einem Fehler wiederholen.
     * Antwort: success, data (to, subject, attachments) bzw. error
     */
    public function sendQuoteMail(string $quoteId, ?string $hint = null, ?string $to = null): array
    {
        return $this->request('POST', '/angebote/' . rawurlencode($quoteId) . '/versenden', self::mailBody($hint, $to));
    }

    public function sendInvoiceMail(string $invoiceId, ?string $hint = null, ?string $to = null): array
    {
        return $this->request('POST', '/rechnungen/' . rawurlencode($invoiceId) . '/versenden', self::mailBody($hint, $to));
    }

    /** null statt [] ohne Felder: json_encode machte aus dem leeren Array eine JSON-Liste, die Haben ablehnt */
    private static function mailBody(?string $hint, ?string $to): ?array
    {
        $body = [];
        if ($hint !== null && trim($hint) !== '') $body['hinweis'] = mb_substr(trim($hint), 0, 2000);
        if ($to !== null && trim($to) !== '')     $body['to'] = trim($to);
        return $body ?: null;
    }
}

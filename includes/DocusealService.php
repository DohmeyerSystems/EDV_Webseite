<?php
/**
 * DocuSeal (selbst betrieben, tools/docuseal/README.md): Verträge zum Unterschreiben anlegen, Stand abfragen,
 * unterschriebene PDFs laden. Was die Website daraus macht, steht in includes/contract-documents.php.
 *
 * Nur die API der freien Ausgabe: POST /api/submissions, GET /api/submissions/{id}, PUT /api/submitters/{id},
 * DELETE /api/submissions/{id}. Getestet gegen DocuSeal 3.4.4.
 */
class DocusealService
{
    private string $baseUrl;
    private string $token;
    /** @var callable|null fn(string $method, string $url, array $headers, ?string $body): array{status:int, body:string} */
    private $transport;

    public function __construct(?string $baseUrl = null, ?string $token = null, ?callable $transport = null)
    {
        $this->baseUrl   = rtrim($baseUrl ?? (defined('DOCUSEAL_URL') ? DOCUSEAL_URL : ''), '/');
        $this->token     = $token ?? (defined('DOCUSEAL_API_TOKEN') ? DOCUSEAL_API_TOKEN : '');
        $this->transport = $transport;
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl !== '' && $this->token !== '';
    }

    /**
     * Vertrag aus einer Vorlage anlegen. $submitters in der Reihenfolge, in der unterschrieben wird; je Eintrag
     * role, email, optional name, values (Feld => Wert), completed, send_email, external_id.
     * Antwort: success, data (Liste der Unterzeichner mit id, slug, role, embed_src, status), error.
     */
    public function createSubmission(int $templateId, array $submitters, bool $preserveOrder = true): array
    {
        return $this->request('POST', '/api/submissions', [
            'template_id' => $templateId,
            'send_email'  => true,
            'order'       => $preserveOrder ? 'preserved' : 'random',
            'submitters'  => $submitters,
        ]);
    }

    /** Einreichung mit Unterzeichnern, Stand, Dokumenten (documents[].url) und audit_log_url */
    public function getSubmission(int $id): array
    {
        return $this->request('GET', '/api/submissions/' . $id);
    }

    /** Einladung eines Unterzeichners erneut per E-Mail schicken (Erinnerung) */
    public function resendInvitation(int $submitterId): array
    {
        return $this->request('PUT', '/api/submitters/' . $submitterId, ['send_email' => true]);
    }

    /** Einreichung in DocuSeal archivieren (offene Einladungen nach Ablauf der Frist) */
    public function archiveSubmission(int $id): array
    {
        return $this->request('DELETE', '/api/submissions/' . $id);
    }

    /**
     * Datei laden, deren Adresse DocuSeal geliefert hat (unterschriebenes PDF, Prüfprotokoll). Nur Adressen auf dem
     * eigenen DocuSeal-Server: Eine fremde Adresse aus einer Antwort würde sonst Anfragen an beliebige Hosts auslösen.
     */
    public function download(string $url): array
    {
        if (!$this->isOwnUrl($url)) {
            return $this->failure(0, 'foreign_url', 'Die Datei liegt nicht auf dem DocuSeal-Server.');
        }
        try {
            $r = $this->send('GET', $url, ['X-Auth-Token: ' . $this->token], null);
        } catch (Throwable $e) {
            return $this->failure(0, 'network', 'DocuSeal nicht erreichbar: ' . $e->getMessage());
        }
        if ($r['status'] !== 200 || $r['body'] === '') {
            return $this->failure($r['status'], 'http_' . $r['status'], 'Datei nicht geladen (HTTP ' . $r['status'] . ')');
        }
        return ['success' => true, 'status' => 200, 'data' => null, 'raw' => $r['body'], 'error' => null, 'code' => null];
    }

    /** Gleicher Host wie DOCUSEAL_URL; DocuSeal liefert Dateiadressen mit der Adresse aus HOST */
    public function isOwnUrl(string $url): bool
    {
        $own = parse_url($this->baseUrl);
        $got = parse_url($url);
        return !empty($own['host']) && !empty($got['host'])
            && strcasecmp($own['host'], $got['host']) === 0
            && ($own['port'] ?? null) === ($got['port'] ?? null)
            && in_array($got['scheme'] ?? '', array_unique(['https', $own['scheme'] ?? 'https']), true);
    }

    // ── HTTP ──────────────────────────────────────────────────────────────────

    /** Antwort: success, status, data (dekodiertes JSON), error, code */
    public function request(string $method, string $path, ?array $body = null): array
    {
        if (!$this->isConfigured()) {
            return $this->failure(0, 'not_configured', 'DocuSeal ist nicht konfiguriert (DOCUSEAL_URL / DOCUSEAL_API_TOKEN).');
        }
        $headers = ['X-Auth-Token: ' . $this->token, 'Accept: application/json'];
        $payload = null;
        if ($body !== null) {
            $payload   = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $headers[] = 'Content-Type: application/json';
        }
        try {
            $r = $this->send($method, $this->baseUrl . $path, $headers, $payload);
        } catch (Throwable $e) {
            error_log('[DocuSeal] ' . $method . ' ' . $path . ' fehlgeschlagen: ' . $e->getMessage());
            return $this->failure(0, 'network', 'DocuSeal nicht erreichbar: ' . $e->getMessage());
        }
        $decoded = $r['body'] === '' ? null : json_decode($r['body'], true);
        if ($r['status'] >= 200 && $r['status'] < 300) {
            return ['success' => true, 'status' => $r['status'], 'data' => $decoded, 'error' => null, 'code' => null];
        }
        $message = is_array($decoded) ? (string) ($decoded['error'] ?? $decoded['message'] ?? '') : '';
        $message = $message !== '' ? $message : 'HTTP ' . $r['status'];
        error_log('[DocuSeal] ' . $method . ' ' . $path . ' → ' . $r['status'] . ': ' . $message);
        return $this->failure($r['status'], 'http_' . $r['status'], $message);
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
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 60,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $response = curl_exec($ch);
        if ($response === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException($error);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['status' => $status, 'body' => (string) $response];
    }
}

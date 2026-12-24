<?php
/**
 * Wartungsvertrag in DocuSeal einrichten: Rollen und Felder einer hochgeladenen Vorlage setzen.
 *
 * Vorher in DocuSeal das PDF wartungsvertrag.pdf hochladen (Vorlage anlegen, ohne Felder zu setzen).
 * Das Skript legt die Rollen „Dohmeyer Systems“ (zuerst) und „Kunde“ an und setzt alle Felder aus
 * felder.json an ihre Stellen. Es ersetzt die Felder der Vorlage, darf also wiederholt laufen.
 *
 * Aufruf: php tools/docuseal/vorlage-einrichten.php <DocuSeal-Adresse> <Vorlagen-ID>
 * Der API-Schlüssel kommt aus der Umgebungsvariable DOCUSEAL_TOKEN (DocuSeal: Einstellungen → API),
 * damit er nicht in der Shell-Historie landet. Die Vorlagen-ID ist die Zahl in /templates/<ID>/edit.
 */

const ROLE_PROVIDER = 'Dohmeyer Systems';
const ROLE_CUSTOMER = 'Kunde';

function fail(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

function uuid4(): string
{
    $hex = bin2hex(random_bytes(16));
    return sprintf('%s-%s-4%s-%x%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 13, 3),
        8 + (hexdec($hex[16]) & 3), substr($hex, 17, 3), substr($hex, 20, 12));
}

function api(string $method, string $url, string $token, ?array $body = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => ['X-Auth-Token: ' . $token, 'Content-Type: application/json'],
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
    $response = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($response === false || $status >= 300) {
        $detail = $response === false ? curl_error($ch) : mb_substr($response, 0, 300);
        fail("$method $url: HTTP $status $detail");
    }
    return json_decode($response, true) ?? [];
}

/** Baut die Felder für PUT /api/templates/:id aus felder.json. */
function buildFields(array $spec, array $roleUuids, string $documentUuid): array
{
    $fields = [];
    foreach ($spec as $item) {
        $field = [
            'uuid' => uuid4(),
            'submitter_uuid' => $roleUuids[$item['role']] ?? fail("Unbekannte Rolle {$item['role']} bei {$item['name']}"),
            'name' => $item['name'],
            'type' => $item['type'],
            'required' => $item['required'],
            'preferences' => $item['preferences'] ?? (object) [],
        ];
        if (isset($item['title'])) {
            $field['title'] = $item['title'];
        }
        $optionUuids = [];
        if (isset($item['options'])) {
            foreach ($item['options'] as $value) {
                $optionUuids[$value] = uuid4();
                $field['options'][] = ['uuid' => $optionUuids[$value], 'value' => $value];
            }
        }
        foreach ($item['areas'] as $a) {
            $area = ['x' => $a['x'], 'y' => $a['y'], 'w' => $a['w'], 'h' => $a['h'], 'page' => $a['page'],
                'attachment_uuid' => $documentUuid];
            if (isset($a['option'])) {
                $area['option_uuid'] = $optionUuids[$a['option']];
            }
            $field['areas'][] = $area;
        }
        $fields[] = $field;
    }
    return $fields;
}

if (PHP_SAPI !== 'cli') {
    fail('Nur auf der Kommandozeile.');
}
if ($argc !== 3) {
    fail('Aufruf: DOCUSEAL_TOKEN=… php ' . $argv[0] . ' <DocuSeal-Adresse> <Vorlagen-ID>');
}
$token = getenv('DOCUSEAL_TOKEN') ?: fail('DOCUSEAL_TOKEN ist nicht gesetzt.');
$base = rtrim($argv[1], '/');
$templateId = (int) $argv[2];
$spec = json_decode(file_get_contents(__DIR__ . '/felder.json'), true, flags: JSON_THROW_ON_ERROR);

$template = api('GET', "$base/api/templates/$templateId", $token);
$documents = $template['documents'] ?? [];
if (count($documents) !== 1) {
    fail('Die Vorlage muss genau ein Dokument haben (wartungsvertrag.pdf), sie hat ' . count($documents) . '.');
}
// Die Feldpositionen gelten nur für genau dieses PDF; ein anderes (z. B. neu erzeugtes) setzt sie daneben.
$ch = curl_init($documents[0]['url']);
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60]);
$uploaded = curl_exec($ch);
if ($uploaded === false || curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) {
    fail('Das PDF der Vorlage ließ sich nicht laden: ' . curl_error($ch));
}
if (hash('sha256', $uploaded) !== hash_file('sha256', __DIR__ . '/wartungsvertrag.pdf')) {
    fail('In der Vorlage liegt ein anderes PDF als tools/docuseal/wartungsvertrag.pdf. Bitte genau diese Datei hochladen.');
}

// Vorhandene Rollen behalten (gleiche UUID), damit laufende Einreichungen ihre Zuordnung nicht verlieren.
$existing = array_column($template['submitters'] ?? [], 'uuid', 'name');
$roleUuids = [
    ROLE_PROVIDER => $existing[ROLE_PROVIDER] ?? $template['submitters'][0]['uuid'] ?? uuid4(),
];
$roleUuids[ROLE_CUSTOMER] = $existing[ROLE_CUSTOMER] ?? uuid4();
if ($roleUuids[ROLE_CUSTOMER] === $roleUuids[ROLE_PROVIDER]) {
    $roleUuids[ROLE_CUSTOMER] = uuid4();
}

$fields = buildFields($spec['felder'], $roleUuids, $documents[0]['uuid']);
api('PUT', "$base/api/templates/$templateId", $token, [
    'name' => 'Wartungsvertrag',
    'submitters' => [
        ['uuid' => $roleUuids[ROLE_PROVIDER], 'name' => ROLE_PROVIDER],
        ['uuid' => $roleUuids[ROLE_CUSTOMER], 'name' => ROLE_CUSTOMER],
    ],
    'fields' => $fields,
]);

$byRole = array_count_values(array_column($spec['felder'], 'role'));
printf("Fertig: %d Felder, %d für %s, %d für %s.\n", count($fields),
    $byRole[ROLE_PROVIDER] ?? 0, ROLE_PROVIDER, $byRole[ROLE_CUSTOMER] ?? 0, ROLE_CUSTOMER);

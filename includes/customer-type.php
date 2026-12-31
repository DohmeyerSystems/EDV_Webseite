<?php
/**
 * Kundenart am Konto: Privatperson oder Unternehmen (users.customer_type, NULL = noch nicht angegeben).
 *
 * Unternehmen haben eine Firma (user_billing_addresses.company, Pflicht) und optional eine USt-IdNr.
 * (user_billing_addresses.vat_id). Haben kennt keine Kundenart: Dort steht bei Unternehmen die Firma als Name und
 * die USt-IdNr. im Feld ustId (includes/haben.php). Gesetzt wird die Art bei der Registrierung, im Profil, beim
 * Anlegen im Admin und bei der Buchung eines Wartungspakets.
 */

const CUSTOMER_TYPES = ['private' => 'Privatperson', 'business' => 'Unternehmen'];

/** Form wie in Haben (stammdaten/contacts.ts): Länderkürzel und 2 bis 12 Zeichen, z. B. DE123456789 */
const CUSTOMER_VAT_ID_PATTERN = '/^[A-Z]{2}[0-9A-Z+*.]{2,12}$/';

/**
 * Spalten users.customer_type, user_billing_addresses.company und .vat_id; legen sich beim ersten Mal selbst an.
 * Vor einer Transaktion aufrufen: ALTER TABLE beendet sie.
 */
function customerTypeEnsureColumns(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $pdo = getDB()->getConnection();
        $add = [
            ['users', 'customer_type', "ENUM('private','business') NULL"],
            ['user_billing_addresses', 'company', 'VARCHAR(255) NULL'],
            ['user_billing_addresses', 'vat_id', 'VARCHAR(32) NULL'],
        ];
        foreach ($add as [$table, $column, $definition]) {
            $has = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
            $has->execute([$table, $column]);
            if (!$has->fetch()) {
                $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
            }
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('[Kundenart] Spalten fehlen und ließen sich nicht anlegen: ' . $e->getMessage());
        return $ok = false;
    }
}

/** USt-IdNr. ohne Leerzeichen, Punkte und Bindestriche, in Großbuchstaben: „de 123.456.789“ wird DE123456789 */
function customerNormalizeVatId(string $vatId): string
{
    return strtoupper(preg_replace('/[\s.\-]/', '', $vatId));
}

/**
 * Kundenart aus einem Formular: customer_type, company, vat_id.
 * Antwort: type (private|business|null), company, vat_id, errors (Feld => Text). $required: ohne Auswahl ein Fehler.
 */
function customerTypeInput(array $post, bool $required = true): array
{
    $out = ['type' => null, 'company' => '', 'vat_id' => '', 'errors' => []];
    $type = (string) ($post['customer_type'] ?? '');
    if ($type === '' && !$required) return $out;
    if (!isset(CUSTOMER_TYPES[$type])) {
        $out['errors']['customer_type'] = 'Bitte wählen Sie Privatperson oder Unternehmen.';
        return $out;
    }
    $out['type'] = $type;
    if ($type === 'private') return $out;

    $out['company'] = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($post['company'] ?? ''))), 0, 255);
    if ($out['company'] === '') {
        $out['errors']['company'] = 'Bitte geben Sie die Firma mit Rechtsform an, z. B. Muster GmbH.';
    }
    $vat = customerNormalizeVatId((string) ($post['vat_id'] ?? ''));
    if ($vat !== '' && !preg_match(CUSTOMER_VAT_ID_PATTERN, $vat)) {
        $out['errors']['vat_id'] = 'Die USt-IdNr. beginnt mit dem Länderkürzel, z. B. DE123456789.';
    } else {
        $out['vat_id'] = $vat;
    }
    return $out;
}

/**
 * Kundenart, Firma und USt-IdNr. speichern. Bei Privatpersonen werden Firma und USt-IdNr. geleert.
 * Legt die Zeile der Rechnungsanschrift an, falls es sie noch nicht gibt.
 */
function customerTypeSave(string $userId, ?string $type, string $company = '', string $vatId = ''): bool
{
    if (!customerTypeEnsureColumns() || ($type !== null && !isset(CUSTOMER_TYPES[$type]))) return false;
    $db = getDB();
    $isBusiness = $type === 'business';
    $company = $isBusiness && $company !== '' ? $company : null;
    $vatId = $isBusiness && $vatId !== '' ? $vatId : null;
    $db->execute("UPDATE users SET customer_type = ?, updated_at = NOW() WHERE id = ?", [$type, $userId]);
    $db->execute(
        "INSERT INTO user_billing_addresses (user_id, company, vat_id, street, zip, city, country, created_at, updated_at)
         VALUES (?, ?, ?, '', '', '', 'DE', NOW(), NOW())
         ON DUPLICATE KEY UPDATE company = VALUES(company), vat_id = VALUES(vat_id), updated_at = NOW()",
        [$userId, $company, $vatId]
    );
    return true;
}

/** Kundenart eines Kontos oder null (noch nicht angegeben bzw. Spalte fehlt) */
function customerTypeOf(string $userId): ?string
{
    if (!customerTypeEnsureColumns()) return null;
    $row = getDB()->fetch("SELECT customer_type FROM users WHERE id = ?", [$userId]);
    return $row['customer_type'] ?? null;
}

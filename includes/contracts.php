<?php
/**
 * Verträge eines Kunden über alle Arten hinweg (Kundenbereich „Verträge“) und Kündigungen über den Kündigungsbutton
 * nach § 312k BGB (/kuendigen).
 *
 * Laufende Verträge sind die Stripe-Abos der Website: Service-Abos (Wartung, Minecraft, Plugin-Flat, Sparring),
 * Lizenz-Abos, HostDesk, Webspaces und Discord-Bots. Domains verkauft die Website nicht mehr (SpectraHost).
 *
 * Jede Kündigung über den Button wird als Erklärung in contract_cancellations gespeichert (Inhalt, Eingang mit
 * Datum und Uhrzeit), der Kunde bekommt sofort eine Eingangsbestätigung in Textform (§ 312k Abs. 4 BGB). Wählt ein
 * angemeldeter Kunde einen eigenen Vertrag und kündigt ordentlich zum nächstmöglichen Zeitpunkt, führe ich sie gleich
 * aus (Stripe-Abo zum Periodenende). Alles andere (ohne Anmeldung, außerordentlich, späteres Datum) bearbeite ich unter
 * /admin/kuendigungen und bestätige dort das Vertragsende.
 */
require_once __DIR__ . '/subscriptions.php';
require_once __DIR__ . '/maintenance-terms.php';

const CONTRACT_KINDS = ['service', 'license', 'hostdesk', 'webspace', 'discord_bot', 'domain'];

/** Bezeichnung der Vertragsart für Listen, Formular und Mails */
function contractKindLabel(string $kind): string
{
    return [
        'service'     => 'Service-Abo',
        'license'     => 'Lizenz-Abo',
        'hostdesk'    => 'HostDesk',
        'webspace'    => 'Webspace',
        'discord_bot' => 'Discord-Bot-Hosting',
        'domain'      => 'Domain',
    ][$kind] ?? 'Vertrag';
}

/**
 * Alle Verträge eines Kunden, laufende zuerst. Jede Art für sich: Fehlt eine Tabelle (Migration nie gelaufen),
 * fehlt nur diese Art.
 *
 * Ein Eintrag: key (art:id), kind, id, title, detail, price (Preis je Abrechnung oder null), period (month|year), billing, since,
 * state (active|past_due|suspended|ending|ended), paid_until, end_date, cancellable, manage_url, terms ([Text, URL]…).
 */
function contractsForUser(string $userId, string $email = ''): array
{
    $db = getDB();
    $list = [];
    $load = function (string $kind, callable $fn) use (&$list) {
        try {
            foreach ($fn() as $c) {
                $list[] = $c + ['kind' => $kind, 'key' => $kind . ':' . $c['id']];
            }
        } catch (Throwable $e) {
            error_log("[Verträge] $kind: " . $e->getMessage());
        }
    };
    $agb = ['AGB', '/agb'];

    $load('service', function () use ($db, $userId, $agb) {
        $out = [];
        foreach ($db->fetchAll("SELECT * FROM service_subscriptions WHERE user_id = ? AND status <> 'pending' ORDER BY created_at DESC", [$userId]) as $r) {
            $paid = $r['current_period_end'] ?: $r['next_billing_date'];
            $terms = [$agb];
            $slug = contractServiceSlug((int) $r['service_id']);
            if ($slug && in_array($slug, MAINTENANCE_SERVICE_SLUGS, true)) {
                $terms[] = ['Wartungsbedingungen', '/wartungsbedingungen#b1'];
            }
            $out[] = contractRow($r, [
                'title'      => $r['service_name'],
                'detail'     => '',
                'price'      => (float) $r['monthly_price'],
                'state'      => contractState($r['status'], !empty($r['cancel_at_period_end'])),
                'paid_until' => $paid,
                'manage_url' => '/dashboard/abos',
                'terms'      => $terms,
            ]);
        }
        return $out;
    });

    $load('license', function () use ($db, $userId, $agb) {
        $out = [];
        foreach ($db->fetchAll("SELECT s.*, p.name AS product_name FROM license_subscriptions s
                                LEFT JOIN license_products p ON p.id = s.product_id
                                WHERE s.user_id = ? AND s.status <> 'pending' ORDER BY s.created_at DESC", [$userId]) as $r) {
            $out[] = contractRow($r, [
                'title'      => ($r['product_name'] ?: 'Software') . ' (Lizenz)',
                'detail'     => '',
                'price'      => (float) $r['monthly_price'],
                'state'      => contractState($r['status'], !empty($r['cancel_at_period_end'])),
                'paid_until' => $r['current_period_end'] ?: $r['next_billing_date'],
                'manage_url' => '/dashboard/licenses',
                'terms'      => [$agb],
            ]);
        }
        return $out;
    });

    $load('hostdesk', function () use ($db, $userId, $email, $agb) {
        require_once __DIR__ . '/hostdesk-schema.php';
        ensureHostdeskSubscriptionColumns($db->getConnection());
        // Ältere HostDesk-Abos hängen nur an der E-Mail-Adresse, nicht am Konto
        $rows = $db->fetchAll("SELECT * FROM hostdesk_subscriptions
                               WHERE (user_id = ? OR (user_id IS NULL AND ? <> '' AND LOWER(email) = LOWER(?)))
                                 AND status <> 'pending_payment' ORDER BY created_at DESC", [$userId, $email, $email]);
        $out = [];
        foreach ($rows as $r) {
            $out[] = contractRow($r, [
                'title'      => 'HostDesk ' . ucfirst((string) $r['package']),
                'detail'     => (string) $r['domain'],
                'price'      => (float) $r['amount'],
                'state'      => contractState($r['status'], !empty($r['cancel_at_period_end'])),
                'paid_until' => $r['current_period_end'] ?: $r['next_billing_date'],
                'manage_url' => '/dashboard/licenses',
                'terms'      => [$agb, ['Betrieb', '/hostdesk#betrieb']],
            ]);
        }
        return $out;
    });

    $load('webspace', function () use ($db, $userId, $agb) {
        $out = [];
        foreach ($db->fetchAll("SELECT * FROM webspace_subscriptions WHERE user_id = ? AND status <> 'pending_payment' ORDER BY created_at DESC", [$userId]) as $r) {
            $out[] = contractRow($r, [
                'title'      => 'Webspace ' . $r['package_name'],
                'detail'     => (string) $r['domain'],
                'price'      => (float) $r['monthly_price'],
                'state'      => contractState($r['status'], !empty($r['cancelled_at'])),
                'paid_until' => webspacePaidUntil($r),
                'manage_url' => '/dashboard/webspaces/manage?id=' . (int) $r['id'],
                'terms'      => [$agb],
            ]);
        }
        return $out;
    });

    $load('discord_bot', function () use ($db, $userId, $agb) {
        $out = [];
        $rows = $db->fetchAll("SELECT s.*, srv.name AS server_name, srv.status AS server_status, srv.id AS server_id,
                                      p.name AS plan_name, p.monthly_price
                               FROM discord_bot_subscriptions s
                               JOIN discord_bot_servers srv ON srv.id = s.server_id
                               JOIN discord_bot_plans p ON p.id = srv.plan_id
                               WHERE s.user_id = ? AND s.status NOT IN ('pending', 'pending_payment')
                               ORDER BY s.id DESC", [$userId]);
        foreach ($rows as $r) {
            // Gekündigte Bots stehen sofort auf cancelled, laufen aber bis zur nächsten Abbuchung weiter
            $runningServer = $r['server_status'] === 'active' && $r['next_billing_date'] && $r['next_billing_date'] >= date('Y-m-d');
            $state = $r['status'] === 'cancelled' || !empty($r['cancelled_at'])
                ? ($runningServer ? 'ending' : 'ended')
                : contractState($r['status'], false);
            $out[] = contractRow($r, [
                'title'      => 'Discord-Bot ' . $r['plan_name'],
                'detail'     => (string) $r['server_name'],
                'price'      => (float) ($r['amount'] ?: $r['monthly_price']),
                'state'      => $state,
                'since'      => $r['current_period_start'] ?? null,
                'paid_until' => $r['current_period_end'] ?: $r['next_billing_date'],
                'manage_url' => '/dashboard/discord-bots/manage?id=' . (int) $r['server_id'],
                'terms'      => [$agb],
            ]);
        }
        return $out;
    });

    $load('domain', function () use ($db, $userId, $agb) {
        require_once __DIR__ . '/domains.php';
        domainsEnsureTables();
        $out = [];
        // Nur bezahlte Domains sind Verträge; offene Bestellungen zieht der Kunde im Kundenbereich zurück
        foreach ($db->fetchAll("SELECT * FROM domain_subscriptions WHERE user_id = ? AND stripe_subscription_id IS NOT NULL ORDER BY created_at DESC", [$userId]) as $r) {
            $out[] = contractRow($r, [
                'title'      => 'Domain ' . $r['domain'],
                'detail'     => $r['action'] === 'transfer' ? 'Umzug zu mir' : 'Registrierung',
                'price'      => (float) $r['yearly_price'],
                'period'     => 'year',
                'billing'    => 'jährlich im Voraus, zum Ende des bezahlten Jahres kündbar',
                'state'      => contractState(in_array($r['status'], ['failed', 'registering'], true) ? 'active' : $r['status'], !empty($r['cancel_at_period_end'])),
                'paid_until' => $r['current_period_end'] ?: $r['next_billing_date'],
                'manage_url' => '/dashboard/domains/manage?id=' . (int) $r['id'],
                'terms'      => [$agb],
            ]);
        }
        return $out;
    });

    // Laufende vor gekündigten vor beendeten, darin die neuesten zuerst
    $rank = ['past_due' => 0, 'suspended' => 0, 'active' => 1, 'ending' => 2, 'ended' => 3];
    usort($list, fn($a, $b) => [$rank[$a['state']] ?? 1, $b['since'] ?? ''] <=> [$rank[$b['state']] ?? 1, $a['since'] ?? '']);
    return $list;
}

/** Gemeinsame Felder eines Vertrags aus der Tabellenzeile */
function contractRow(array $r, array $c): array
{
    $c += [
        'id'          => (int) $r['id'],
        'since'       => $r['created_at'] ?? null,
        'billing'     => 'monatlich, zum Ende des Abrechnungsmonats kündbar',
        'period'      => 'month',
        'end_date'    => null,
        'cancellable' => null,
        'row'         => $r,
    ];
    if (in_array($c['state'], ['ending', 'ended'], true) && !$c['end_date']) {
        $c['end_date'] = $c['paid_until'];
    }
    // Kündigen lässt sich, was läuft und noch nicht gekündigt ist
    $c['cancellable'] ??= in_array($c['state'], ['active', 'past_due', 'suspended'], true);
    return $c;
}

/** Stand aus dem Status der Tabelle und der Kündigung zum Periodenende */
function contractState(string $status, bool $cancelAtPeriodEnd): string
{
    if (in_array($status, ['cancelled', 'expired', 'ended'], true)) {
        return 'ended';
    }
    if ($cancelAtPeriodEnd) {
        return 'ending';
    }
    return in_array($status, ['past_due', 'suspended'], true) ? $status : 'active';
}

/** Anzeige des Stands: [Text, CSS-Klasse von ds-status] */
function contractStateLabel(array $c): array
{
    $date = fn($d) => $d ? date('d.m.Y', strtotime((string) $d)) : null;
    return match ($c['state']) {
        'past_due'  => ['Zahlung offen', 'ds-status--warn'],
        'suspended' => ['Gesperrt', 'ds-status--danger'],
        'ending'    => [$c['end_date'] ? 'Gekündigt zum ' . $date($c['end_date']) : 'Gekündigt', 'ds-status--open'],
        'ended'     => ['Beendet', 'ds-status--muted'],
        default     => ['Läuft', 'ds-status--ok'],
    };
}

/** Slug eines Katalog-Services (für die passenden Bedingungen) */
function contractServiceSlug(int $serviceId): ?string
{
    static $cache = [];
    if (!array_key_exists($serviceId, $cache)) {
        try {
            $cache[$serviceId] = getDB()->fetch("SELECT slug FROM services WHERE id = ?", [$serviceId])['slug'] ?? null;
        } catch (Throwable $e) {
            $cache[$serviceId] = null;
        }
    }
    return $cache[$serviceId];
}

/** Ein Vertrag des Kunden nach Schlüssel (art:id), oder null */
function contractFind(string $userId, string $email, string $key): ?array
{
    foreach (contractsForUser($userId, $email) as $c) {
        if ($c['key'] === $key) {
            return $c;
        }
    }
    return null;
}

/**
 * Kündigung zum Ende der bezahlten Periode ausführen (Stripe und lokale Zeile).
 * Liefert ['success' => bool, 'error' => ?string, 'end' => ?Datum].
 */
function contractCancel(array $c, string $reason = 'Über den Kündigungsbutton gekündigt'): array
{
    $row = $c['row'];
    $fail = fn(string $msg) => ['success' => false, 'error' => $msg, 'end' => null];
    $stripeCancel = function (?string $stripeId) {
        if (!$stripeId) {
            return true;
        }
        $res = stripe()->updateSubscription($stripeId, ['cancel_at_period_end' => true]);
        if (!$res['success'] && ($res['code'] ?? '') !== 'resource_missing') {
            error_log('[Kündigung] Stripe: ' . ($res['error'] ?? 'unbekannt'));
            return false;
        }
        return true;
    };
    $retry = 'Die Kündigung ließ sich gerade nicht an den Zahlungsdienst übermitteln. Ihre Erklärung ist trotzdem eingegangen, ich führe sie von Hand aus.';

    switch ($c['kind']) {
        case 'service':
            if (!$stripeCancel($row['stripe_subscription_id'] ?? null)) return $fail($retry);
            getDB()->execute("UPDATE service_subscriptions SET cancel_at_period_end = 1, cancelled_at = COALESCE(cancelled_at, NOW()) WHERE id = ?", [$row['id']]);
            return ['success' => true, 'error' => null, 'end' => $c['paid_until']];
        case 'license':
            $res = licenseSubscriptionCancel($row);
            return $res['success'] ? ['success' => true, 'error' => null, 'end' => $c['paid_until']] : $fail($retry);
        case 'hostdesk':
            if (!$stripeCancel($row['stripe_subscription_id'] ?? null)) return $fail($retry);
            getDB()->execute("UPDATE hostdesk_subscriptions SET cancel_at_period_end = 1 WHERE id = ?", [$row['id']]);
            require_once __DIR__ . '/hostdesk-provisioning.php';
            hostdeskNotifyCancellation($row, true, null);
            return ['success' => true, 'error' => null, 'end' => $c['paid_until']];
        case 'webspace':
            $res = webspaceCancel($row);
            return $res['success'] ? ['success' => true, 'error' => null, 'end' => $res['end']] : $fail($retry);
        case 'discord_bot':
            $res = discordBotSubscriptionCancel($row, $reason);
            return $res['success'] ? ['success' => true, 'error' => null, 'end' => $c['paid_until']] : $fail($retry);
        case 'domain':
            require_once __DIR__ . '/domains.php';
            $res = domainCancel($row);
            return $res['success'] ? ['success' => true, 'error' => null, 'end' => $res['end']] : $fail($retry);
    }
    return $fail('Diesen Vertrag kann ich nicht automatisch kündigen. Ihre Erklärung ist eingegangen, ich bearbeite sie von Hand.');
}

// ── Kündigungserklärungen (§ 312k BGB) ────────────────────────────────────────

/** Tabelle der Kündigungserklärungen anlegen (idempotent) */
function contractCancellationsEnsureTable(): void
{
    static $done = false;
    if ($done) return;
    getDB()->getConnection()->exec("CREATE TABLE IF NOT EXISTS contract_cancellations (
        id              INT AUTO_INCREMENT PRIMARY KEY,
        reference       VARCHAR(32)  NOT NULL UNIQUE,
        user_id         VARCHAR(50)  NULL,
        name            VARCHAR(200) NOT NULL,
        email           VARCHAR(255) NOT NULL,
        customer_number VARCHAR(100) NULL,
        contract_key    VARCHAR(40)  NULL,
        contract_label  VARCHAR(500) NOT NULL,
        kind            ENUM('ordentlich','ausserordentlich') NOT NULL,
        reason          TEXT NULL,
        timing          ENUM('next','date') NOT NULL DEFAULT 'next',
        requested_date  DATE NULL,
        effective_date  DATE NULL,
        status          ENUM('open','auto','done') NOT NULL DEFAULT 'open',
        auto_note       VARCHAR(500) NULL,
        admin_note      TEXT NULL,
        received_at     DATETIME NOT NULL,
        processed_at    DATETIME NULL,
        confirmed_at    DATETIME NULL,
        ip_hash         CHAR(64)     NULL,
        INDEX idx_cc_status (status),
        INDEX idx_cc_user (user_id),
        INDEX idx_cc_email (email),
        INDEX idx_cc_ip (ip_hash, received_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Tabellen aus der ersten Fassung ohne ip_hash nachrüsten (SHOW statt ADD COLUMN IF NOT EXISTS, das MySQL nicht kann)
    $pdo = getDB()->getConnection();
    if (!$pdo->query("SHOW COLUMNS FROM contract_cancellations LIKE 'ip_hash'")->fetch()) {
        $pdo->exec("ALTER TABLE contract_cancellations ADD COLUMN ip_hash CHAR(64) NULL, ADD INDEX idx_cc_ip (ip_hash, received_at)");
    }
    $done = true;
}

/** Grenzen für Kündigungen ohne Anmeldung: Schutz vor Bots und davor, dass jemand fremde Postfächer mit Bestätigungen füllt */
const CANCELLATION_GUEST_PER_IP_HOUR   = 5;
const CANCELLATION_GUEST_PER_EMAIL_DAY = 3;
const CANCELLATION_IP_KEEP_DAYS        = 7;

/** IP-Adresse nur als HMAC speichern: reicht zum Zählen, lässt sich ohne Schlüssel nicht zurückrechnen */
function contractCancellationIpHash(string $ip): ?string
{
    if ($ip === '') return null;
    $key = defined('SESSION_SECRET') && SESSION_SECRET !== '' ? SESSION_SECRET : 'kuendigen';
    return hash_hmac('sha256', $ip, $key);
}

/**
 * Hat jemand ohne Anmeldung dieselbe Erklärung gerade schon abgegeben (Doppelklick, Neuladen)? Dann deren Referenz.
 */
function contractCancellationRecentDuplicate(array $d, ?string $userId): ?string
{
    contractCancellationsEnsureTable();
    $label = $d['contract'] ? null : $d['contract_text'];
    $row = getDB()->fetch("SELECT reference FROM contract_cancellations
        WHERE email = ? AND kind = ? AND received_at > NOW() - INTERVAL 10 MINUTE
          AND (contract_key <=> ?) AND (? IS NULL OR contract_label = ?) AND (user_id <=> ?)
        ORDER BY id DESC LIMIT 1",
        [$d['email'], $d['kind'], $d['contract']['key'] ?? null, $label, $label, $userId]);
    return $row['reference'] ?? null;
}

/** Grenzen für Gäste prüfen. Liefert eine Fehlermeldung oder null. Alte IP-Hashes werden dabei gelöscht. */
function contractCancellationGuestLimit(string $email, ?string $ipHash): ?string
{
    contractCancellationsEnsureTable();
    $db = getDB();
    $db->execute("UPDATE contract_cancellations SET ip_hash = NULL WHERE ip_hash IS NOT NULL AND received_at < NOW() - INTERVAL " . CANCELLATION_IP_KEEP_DAYS . " DAY");
    $alt = ' Bitte kündigen Sie in diesem Fall per E-Mail an ' . SITE_EMAIL . '; das ist genauso wirksam.';
    if ($ipHash && (int) $db->fetch("SELECT COUNT(*) AS n FROM contract_cancellations WHERE ip_hash = ? AND user_id IS NULL AND received_at > NOW() - INTERVAL 1 HOUR", [$ipHash])['n']
        >= CANCELLATION_GUEST_PER_IP_HOUR) {
        return 'Von Ihrem Anschluss sind in der letzten Stunde schon mehrere Kündigungen eingegangen.' . $alt;
    }
    if ((int) $db->fetch("SELECT COUNT(*) AS n FROM contract_cancellations WHERE email = ? AND user_id IS NULL AND received_at > NOW() - INTERVAL 1 DAY", [$email])['n']
        >= CANCELLATION_GUEST_PER_EMAIL_DAY) {
        return 'Für diese E-Mail-Adresse sind heute schon mehrere Kündigungen ohne Anmeldung eingegangen. Melden Sie sich an, um weitere Verträge zu kündigen.' . $alt;
    }
    return null;
}

/**
 * Eingabe aus dem Formular prüfen. Liefert [Daten, Fehler je Feld].
 * $contracts: die Verträge des angemeldeten Kunden (leer ohne Anmeldung).
 */
function contractCancellationValidate(array $in, array $contracts): array
{
    $err = [];
    $d = [
        'name'            => trim((string) ($in['name'] ?? '')),
        'email'           => trim((string) ($in['email'] ?? '')),
        'customer_number' => trim((string) ($in['customer_number'] ?? '')),
        'contract_key'    => (string) ($in['contract'] ?? ''),
        'contract_text'   => trim((string) ($in['contract_text'] ?? '')),
        'kind'            => ($in['kind'] ?? 'ordentlich') === 'ausserordentlich' ? 'ausserordentlich' : 'ordentlich',
        'reason'          => trim((string) ($in['reason'] ?? '')),
        'timing'          => ($in['timing'] ?? 'next') === 'date' ? 'date' : 'next',
        'requested_date'  => trim((string) ($in['requested_date'] ?? '')),
        'contract'        => null,
    ];
    if ($d['name'] === '' || mb_strlen($d['name']) > 200) $err['name'] = 'Bitte geben Sie Ihren Namen an.';
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($d['email']) > 255) $err['email'] = 'Bitte geben Sie eine gültige E-Mail-Adresse an. An sie geht die Bestätigung.';
    if (mb_strlen($d['customer_number']) > 100) $err['customer_number'] = 'Bitte kürzer fassen.';

    if ($d['contract_key'] !== '' && $d['contract_key'] !== 'other') {
        foreach ($contracts as $c) {
            if ($c['key'] === $d['contract_key'] && $c['cancellable']) {
                $d['contract'] = $c;
            }
        }
        if (!$d['contract']) $err['contract'] = 'Bitte wählen Sie einen Ihrer laufenden Verträge.';
    } elseif ($d['contract_text'] === '') {
        $err['contract_text'] = 'Bitte nennen Sie den Vertrag, z. B. Paket und Domain oder Vertragsnummer.';
    } elseif (mb_strlen($d['contract_text']) > 400) {
        $err['contract_text'] = 'Bitte kürzer fassen (höchstens 400 Zeichen).';
    }

    if ($d['kind'] === 'ausserordentlich' && $d['reason'] === '') $err['reason'] = 'Für eine fristlose Kündigung nennen Sie bitte den wichtigen Grund.';
    if (mb_strlen($d['reason']) > 4000) $err['reason'] = 'Bitte kürzer fassen (höchstens 4000 Zeichen).';

    if ($d['timing'] === 'date') {
        $dt = DateTime::createFromFormat('!Y-m-d', $d['requested_date']);
        if (!$dt || $dt->format('Y-m-d') !== $d['requested_date']) {
            $err['requested_date'] = 'Bitte wählen Sie ein Datum.';
        } elseif ($d['requested_date'] < date('Y-m-d')) {
            $err['requested_date'] = 'Das Datum liegt in der Vergangenheit. Wählen Sie „nächstmöglicher Zeitpunkt“ oder ein späteres Datum.';
        }
    } else {
        $d['requested_date'] = '';
    }
    return [$d, $err];
}

/**
 * Erklärung speichern, wenn möglich gleich ausführen, Bestätigungen verschicken. Liefert die gespeicherte Zeile.
 */
function contractCancellationSubmit(array $d, ?string $userId, ?string $ipHash = null): array
{
    contractCancellationsEnsureTable();
    $db = getDB();
    $c = $d['contract'];
    $label = $c ? contractKindLabel($c['kind']) . ': ' . $c['title'] . ($c['detail'] ? ' (' . $c['detail'] . ')' : '') : $d['contract_text'];
    $earliest = $c['paid_until'] ?? null;

    // Sofort ausführen nur bei eigenem Vertrag, angemeldet, ordentlich, nicht später als zum nächstmöglichen Termin
    $status = 'open';
    $effective = null;
    $autoNote = null;
    $wantsLater = $d['timing'] === 'date' && $earliest && $d['requested_date'] > date('Y-m-d', strtotime((string) $earliest));
    if ($c && $userId && $d['kind'] === 'ordentlich' && !$wantsLater) {
        $res = contractCancel($c);
        if ($res['success']) {
            $status = 'auto';
            $effective = $res['end'] ? date('Y-m-d', strtotime((string) $res['end'])) : null;
            $autoNote = 'Automatisch zum Periodenende gekündigt';
        } else {
            $autoNote = 'Automatisch kündigen fehlgeschlagen: ' . $res['error'];
        }
    } elseif ($c && $wantsLater) {
        $effective = $d['requested_date'];   // ordentlich zu einem späteren Monatsende: setze ich von Hand
    }

    $reference = 'K-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    $db->execute("INSERT INTO contract_cancellations
        (reference, user_id, name, email, customer_number, contract_key, contract_label, kind, reason, timing, requested_date,
         effective_date, status, auto_note, received_at, processed_at, ip_hash)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)", [
        $reference, $userId, $d['name'], $d['email'], $d['customer_number'] ?: null, $c['key'] ?? null, mb_substr($label, 0, 500),
        $d['kind'], $d['reason'] ?: null, $d['timing'], $d['requested_date'] ?: null, $effective, $status, $autoNote,
        $status === 'auto' ? date('Y-m-d H:i:s') : null, $ipHash,
    ]);
    $record = $db->fetch("SELECT * FROM contract_cancellations WHERE reference = ?", [$reference]);
    $record['earliest'] = $earliest;
    contractCancellationMails($record);
    return $record;
}

/** Wann endet der Vertrag nach dieser Erklärung? Satz für Bestätigungsseite und Mail (§ 312k Abs. 4 BGB) */
function contractCancellationEndText(array $r): string
{
    $date = fn($d) => date('d.m.Y', strtotime((string) $d));
    if ($r['status'] === 'auto' && $r['effective_date']) {
        return 'Ihr Vertrag endet am ' . $date($r['effective_date']) . '. Bis dahin läuft die Leistung weiter, danach wird nichts mehr abgebucht.';
    }
    if ($r['status'] === 'done' && $r['effective_date']) {
        return 'Ihr Vertrag endet am ' . $date($r['effective_date']) . '.';
    }
    if ($r['kind'] === 'ausserordentlich') {
        $when = $r['timing'] === 'date' && $r['requested_date'] ? 'zum gewünschten Datum (' . $date($r['requested_date']) . ')' : 'mit Eingang dieser Erklärung';
        return 'Sie kündigen außerordentlich aus wichtigem Grund. Ist der Grund berechtigt, endet der Vertrag ' . $when . '. '
            . 'Andernfalls gilt sie als ordentliche Kündigung zum nächstmöglichen Zeitpunkt, also zum Ende des laufenden Abrechnungsmonats'
            . (!empty($r['earliest']) ? ' (' . $date($r['earliest']) . ')' : '') . '. Das genaue Datum bestätige ich Ihnen gesondert.';
    }
    if ($r['timing'] === 'date' && $r['requested_date']) {
        return 'Sie kündigen zum ' . $date($r['requested_date']) . '. Liegt dieses Datum vor dem nächstmöglichen Termin, endet der Vertrag zum Ende des laufenden '
            . 'Abrechnungsmonats' . (!empty($r['earliest']) ? ' (' . $date($r['earliest']) . ')' : '') . '. Ich bestätige Ihnen das genaue Datum gesondert.';
    }
    return 'Ihr Vertrag endet zum nächstmöglichen Zeitpunkt, bei monatlich kündbaren Verträgen zum Ende des laufenden Abrechnungsmonats'
        . (!empty($r['earliest']) ? ' (' . $date($r['earliest']) . ')' : '') . '. Ich ordne Ihre Kündigung Ihrem Vertrag zu und bestätige Ihnen das genaue Datum gesondert.';
}

/** Inhalt der Erklärung als Zeilen [Feld => Wert] für Seite, Mail und Admin */
function contractCancellationFields(array $r): array
{
    return array_filter([
        'Eingang'              => date('d.m.Y, H:i:s', strtotime((string) $r['received_at'])) . ' Uhr',
        'Kündigungsnummer'     => $r['reference'],
        'Name'                 => $r['name'],
        'E-Mail'               => $r['email'],
        'Kundennummer'         => $r['customer_number'] ?: null,
        'Vertrag'              => $r['contract_label'],
        'Art der Kündigung'    => $r['kind'] === 'ausserordentlich' ? 'Außerordentlich (fristlos aus wichtigem Grund)' : 'Ordentlich',
        'Grund'                => $r['reason'] ?: null,
        'Gewünschtes Ende'     => $r['timing'] === 'date' && $r['requested_date'] ? date('d.m.Y', strtotime((string) $r['requested_date'])) : 'Nächstmöglicher Zeitpunkt',
    ], fn($v) => $v !== null);
}

/** Eingangsbestätigung an den Kunden, Meldung an mich */
function contractCancellationMails(array $r): void
{
    require_once __DIR__ . '/EmailService.php';
    $h = fn($v) => htmlspecialchars((string) $v);
    $rows = '';
    foreach (contractCancellationFields($r) as $k => $v) {
        $rows .= '<tr><td style="padding:6px 12px 6px 0;color:#666;vertical-align:top;white-space:nowrap">' . $h($k) . '</td><td style="padding:6px 0">' . nl2br($h($v)) . '</td></tr>';
    }
    $table = '<table style="border-collapse:collapse;font-size:15px;margin:16px 0">' . $rows . '</table>';
    $end = contractCancellationEndText($r);
    $mailer = new EmailService(getDB()->getConnection());

    $customer = '
    <div style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
        <h2 style="color:#16233b;margin:0 0 12px">Ihre Kündigung ist eingegangen</h2>
        <p>Hallo ' . $h($r['name']) . ',</p>
        <p>hiermit bestätige ich den Eingang Ihrer Kündigung. Das ist der Inhalt Ihrer Erklärung:</p>
        ' . $table . '
        <p><strong>' . $h($end) . '</strong></p>
        <p>Bewahren Sie diese E-Mail als Nachweis auf. Bei Fragen antworten Sie einfach darauf und nennen die Kündigungsnummer.</p>
        <p style="color: #666; font-size: 14px; margin-top: 32px;">Mit freundlichen Grüßen<br>Phil Dohmeyer · Dohmeyer Systems</p>
    </div>';
    if (!$mailer->sendCustomerEmail($r['user_id'], $r['email'], 'Eingangsbestätigung Ihrer Kündigung ' . $r['reference'], $customer, 'cancellation_receipt')) {
        error_log('[Kündigung] Eingangsbestätigung an ' . $r['email'] . ' nicht versandt (' . $r['reference'] . ')');
    }

    $todo = match ($r['status']) {
        'auto'  => 'Automatisch zum Periodenende gekündigt. Nichts zu tun, außer Zugänge zum Vertragsende zu beenden.',
        default => 'Bitte unter /admin/kuendigungen zuordnen, ausführen und das Vertragsende bestätigen.'
                   . ($r['auto_note'] ? ' Hinweis: ' . $r['auto_note'] : ''),
    };
    $admin = '<div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;">
        <h2 style="color:#16233b">Kündigung über den Kündigungsbutton</h2>' . $table . '<p>' . $h($todo) . '</p>
        <p><a href="' . $h(SITE_URL . '/admin/kuendigungen') . '">Zu den Kündigungen</a></p></div>';
    $adminEmail = defined('ADMIN_EMAIL') ? ADMIN_EMAIL : SMTP_FROM_EMAIL;
    $mailer->sendCustomerEmail(null, $adminEmail, 'Kündigung ' . $r['reference'] . ': ' . mb_substr($r['contract_label'], 0, 80), $admin, 'admin_cancellation');
}

/** Bestätigung des Vertragsendes (Kündigung von Hand bearbeitet) */
function contractCancellationConfirmMail(array $r): bool
{
    require_once __DIR__ . '/EmailService.php';
    $h = fn($v) => htmlspecialchars((string) $v);
    $note = trim((string) ($r['admin_note'] ?? ''));
    $message = '
    <div style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
        <h2 style="color:#16233b;margin:0 0 12px">Bestätigung Ihrer Kündigung</h2>
        <p>Hallo ' . $h($r['name']) . ',</p>
        <p>Ihre Kündigung vom ' . date('d.m.Y, H:i', strtotime((string) $r['received_at'])) . ' Uhr (Nr. ' . $h($r['reference']) . ') für
        „' . $h($r['contract_label']) . '“ ist bearbeitet.</p>
        <p><strong>Ihr Vertrag endet am ' . date('d.m.Y', strtotime((string) $r['effective_date'])) . '.</strong></p>
        ' . ($note !== '' ? '<p>' . nl2br($h($note)) . '</p>' : '') . '
        <p style="color: #666; font-size: 14px; margin-top: 32px;">Mit freundlichen Grüßen<br>Phil Dohmeyer · Dohmeyer Systems</p>
    </div>';
    return (new EmailService(getDB()->getConnection()))->sendCustomerEmail($r['user_id'], $r['email'], 'Bestätigung Ihrer Kündigung ' . $r['reference'], $message, 'cancellation_confirmed');
}

/** Kündigungen eines Kunden (Konto oder E-Mail), neueste zuerst */
function contractCancellationsForUser(string $userId, string $email): array
{
    try {
        contractCancellationsEnsureTable();
        return getDB()->fetchAll("SELECT * FROM contract_cancellations WHERE user_id = ? OR (user_id IS NULL AND ? <> '' AND LOWER(email) = LOWER(?)) ORDER BY received_at DESC LIMIT 50",
            [$userId, $email, $email]);
    } catch (Throwable $e) {
        error_log('[Kündigungen] ' . $e->getMessage());
        return [];
    }
}

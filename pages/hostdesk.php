<?php
/**
 * Produktseite HostDesk: Verkaufstext, Rundgang mit Bildern, zwei Pakete (HostDesk, HostDesk + Statusseite), Lizenzanfrage, Changelog.
 * Die Texte folgen dem Stand von HostDesk 2.0.3 (veröffentlicht ist 2.0.2, siehe Changelog). Was im Code, aber noch nicht veröffentlicht ist, trägt den Hinweis
 * „Mit dem nächsten Update“; Anbindungen ohne Code (Pterodactyl, WISP, Keyweb) stehen nur als geplant da.
 * Die Anfrage landet in hostdesk_license_requests (mit Paket); freigegeben wird sie in pages/admin/licenses.php.
 */
require_once __DIR__ . '/../includes/products.php';
require_once __DIR__ . '/../includes/license-subscriptions.php';   // licenseProductBySlug
require_once __DIR__ . '/../includes/hostdesk-provisioning.php';  // Meldung an mich, HOSTDESK_PROVISION_HOURS

$packages = hostdeskPackages();
$euro = fn(float $v) => rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',') . "\u{00A0}€";
$fromPrice = $euro(min(array_column($packages, 'price')));

// Ersparnis des Pakets nur zeigen, wenn die Statusseite einzeln buchbar ist und das Paket wirklich günstiger ist
$bundleSaving = 0.0;
try {
    $statusProduct = licenseProductBySlug('statuspage');
    if (licenseProductOrderable($statusProduct)) {
        $bundleSaving = HOSTDESK_MONTHLY_PRICE + (float) $statusProduct['price_monthly'] - HOSTDESK_BUNDLE_PRICE;
    }
} catch (Throwable $e) {
    error_log('HostDesk: Preis der Statusseite nicht lesbar: ' . $e->getMessage());
}

$hideFooterCta = true;   // Die Seite endet mit eigener Anfrage, kein allgemeines „Projekt anfragen“
$pageTitle = 'HostDesk – Hosting-Panel für Proxmox und Plesk – Dohmeyer Systems';
$pageDescription = 'HostDesk verbindet Proxmox, Plesk, Zahlungen, Rechnungen und Kundenbereich in einer Oberfläche. Von mir gehostet, ab '
    . $fromPrice . ' im Monat, monatlich kündbar.';

$countries = ['DE' => 'Deutschland', 'AT' => 'Österreich', 'CH' => 'Schweiz', 'LU' => 'Luxemburg'];
$fieldLabels = ['package' => 'Paket', 'name' => 'Name', 'email' => 'E-Mail-Adresse', 'domain' => 'Adresse für HostDesk',
                'street' => 'Straße und Hausnummer', 'zip' => 'PLZ', 'city' => 'Ort'];

$fieldErrors = [];
$formError = '';
$formSuccess = false;
$in = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['name', 'email', 'company', 'domain', 'street', 'zip', 'city', 'message'] as $f) {
        $in[$f] = trim((string) ($_POST[$f] ?? ''));
    }
    $in['country'] = isset($countries[$_POST['country'] ?? '']) ? $_POST['country'] : 'DE';
    $in['package'] = isset($packages[$_POST['package'] ?? '']) ? $_POST['package'] : '';
    // Nur der Hostname zählt: „https://panel.firma.de/“ wird zu „panel.firma.de“
    $in['domain'] = strtolower(rtrim(preg_replace('#^https?://#i', '', $in['domain']), '/'));

    if ($in['package'] === '') {
        $fieldErrors['package'] = 'Bitte wählen Sie ein Paket.';
    }
    foreach (['name', 'email', 'domain', 'street', 'zip', 'city'] as $f) {
        if ($in[$f] === '') {
            $fieldErrors[$f] = 'Bitte ausfüllen.';
        }
    }
    if (empty($fieldErrors['email']) && !validateEmail($in['email'])) {
        $fieldErrors['email'] = 'Bitte geben Sie eine gültige E-Mail-Adresse an.';
    }
    if (empty($fieldErrors['domain']) && !preg_match('/^(?=.{4,253}$)([a-z0-9äöü-]+\.)+[a-z]{2,}$/u', $in['domain'])) {
        $fieldErrors['domain'] = 'Bitte geben Sie eine Adresse wie panel.ihre-firma.de an, ohne Pfad.';
    }
    if (!$fieldErrors && !verifyTurnstile($_POST['cf-turnstile-response'] ?? '', $_SERVER['REMOTE_ADDR'] ?? '')) {
        $formError = 'Die Prüfung, dass Sie kein Roboter sind, hat nicht geklappt. Bitte bestätigen Sie sie und senden Sie erneut.';
    }

    if (!$fieldErrors && !$formError) {
        try {
            $pdo = getDB()->getConnection();
            require_once __DIR__ . '/../includes/hostdesk-schema.php';
            ensureHostdeskLicenseRequestsTable($pdo);
            $pdo->prepare("INSERT INTO hostdesk_license_requests (name, email, company, domain, package, street, zip, city, country, message)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$in['name'], $in['email'], $in['company'] ?: null, $in['domain'], $in['package'],
                           $in['street'], $in['zip'], $in['city'], $in['country'], $in['message'] ?: null]);
            hostdeskNotifyRequest($in, hostdeskPackage($in['package']));
            $formSuccess = true;
        } catch (Exception $e) {
            error_log('HostDesk license request error: ' . $e->getMessage());
            $formError = 'Die Anfrage konnte nicht gespeichert werden. Bitte versuchen Sie es in ein paar Minuten noch einmal.';
        }
    }
}

/** Neue Anfrage an mich: E-Mail und, falls eingerichtet, Discord */
function hostdeskNotifyRequest(array $in, array $package): void
{
    $rows = ['Paket' => $package['label'] . ' (' . hostdeskEuro($package['price']) . ' im Monat)', 'Name' => $in['name'], 'E-Mail' => $in['email'],
             'Unternehmen' => $in['company'] ?: '–', 'Domain' => $in['domain'],
             'Adresse' => $in['street'] . ', ' . $in['zip'] . ' ' . $in['city'] . ', ' . $in['country'], 'Nachricht' => $in['message'] ?: '–'];
    hostdeskNotifyAdmin('HostDesk-Anfrage: ' . $package['label'] . ' für ' . $in['domain'], 'Neue HostDesk-Anfrage', $rows,
        'Freigeben unter Admin → Lizenzen → HostDesk. Auf der Seite steht: Antwort innerhalb von 24 Stunden.', [$in['email'], $in['name']]);
}

// Vorauswahl des Pakets: nach einem Fehler die Eingabe, sonst ?paket= aus den Preiskarten
$selectedPackage = $in['package'] ?? (isset($packages[$_GET['paket'] ?? '']) ? $_GET['paket'] : '');
$val = fn(string $f, string $fallback = '') => htmlspecialchars((string) ($in[$f] ?? $fallback), ENT_QUOTES, 'UTF-8');
$invalid = fn(string $id, string $hint = '') => isset($fieldErrors[$id])
    ? ' aria-invalid="true" aria-describedby="' . trim($hint . ' ' . $id . '-error') . '"'
    : ($hint ? ' aria-describedby="' . $hint . '"' : '');
$fieldError = fn(string $id) => isset($fieldErrors[$id])
    ? '<p id="' . $id . '-error" class="ds-field-error"><i class="fas fa-circle-exclamation" aria-hidden="true"></i> ' . htmlspecialchars($fieldErrors[$id]) . '</p>'
    : '';

// Rückkehr vom Stripe-Checkout (success_url / cancel_url in includes/subscriptions.php)
$paymentNotice = ['success' => ['success', 'Danke, Ihre Zahlung ist angekommen. Den Lizenzschlüssel schicke ich Ihnen per E-Mail.'],
                  'cancelled' => ['info', 'Die Zahlung wurde abgebrochen. Den Link aus meiner E-Mail können Sie jederzeit wieder öffnen.']][$_GET['payment'] ?? ''] ?? null;

$extraHead = defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)
    ? '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>'
    : '';

$soon = '<span class="inline-block align-middle text-xs font-semibold px-2 py-0.5 rounded-md ml-1" style="background:var(--ds-info-bg);color:var(--ds-ink-soft)">Mit dem nächsten Update</span>';

$features = [
    ['id' => 'server', 'icon' => 'fa-server', 'title' => 'Server und Webhosting', 'items' => [
        ['Proxmox VE (KVM und LXC)', 'Server werden nach der Bezahlung automatisch eingerichtet. Kunden starten, stoppen, installieren neu, setzen das Root-Passwort zurück und sehen den Auslastungsverlauf.'],
        ['Konsole im Browser' . $soon, 'Kunden öffnen den Bildschirm ihres Servers direkt im Kundenbereich (noVNC), mit Zugang nur für eine Minute.'],
        ['Backups und Tarifwechsel', 'Kunden legen Backups selbst an und stellen sie wieder her. Beim Wechsel in einen größeren Tarif zahlen sie nur die Differenz für die restliche Laufzeit.'],
        ['IP-Verwaltung', 'IP-Pools mit IPv4 und IPv6, auch hinter NAT: Proxmox bekommt die interne Adresse, der Kunde sieht seine öffentliche.'],
        ['Plesk', 'Webhosting-Konten mit Domain und FTP werden automatisch angelegt, gesperrt und gelöscht.'],
        ['Proxmox-Prüfung', 'Ein Klick zeigt, ob Node, Storage, Bridge, Vorlagen, IP-Pool und Token-Rechte stimmen. Fehlt etwas, steht dort genau, was.'],
    ]],
    ['id' => 'abrechnung', 'icon' => 'fa-receipt', 'title' => 'Bezahlen und Abrechnen', 'items' => [
        ['Guthaben', 'Kunden laden per Stripe, Mollie, Banküberweisung (mit QR-Code) oder Gutschein auf. Verlängerungen werden automatisch abgebucht.'],
        ['Zahlungsarten', 'Kreditkarte, SEPA-Lastschrift, PayPal, iDEAL und weitere, je nachdem, was Sie bei Stripe oder Mollie freigeschaltet haben.'],
        ['Rechnungen als PDF', 'Jede Rechnung wird automatisch erstellt und mit PDF per E-Mail verschickt. Firmendaten und Empfänger bleiben so, wie sie am Tag der Ausstellung waren.'],
        ['Mahnwesen ohne Handarbeit', 'Kunden werden vor einer Verlängerung erinnert, wenn ihr Guthaben nicht reicht. Unbezahlte Dienste werden nach einer Kulanzfrist gesperrt und später gelöscht. Beide Fristen stellen Sie selbst ein.'],
        ['Auf Wunsch', '„Freunde werben“ mit Provision und Sofortkündigung mit anteiliger Gutschrift. Beides lässt sich abschalten.'],
    ]],
    ['id' => 'kundenbereich', 'icon' => 'fa-user', 'title' => 'Kundenbereich', 'items' => [
        ['Selbstbedienung', 'Bestellen, Server verwalten, Rechnungen herunterladen, Guthaben aufladen, Tickets schreiben.'],
        ['Dienste teilen', 'Kunden laden andere Konten zu einem Server ein, wahlweise nur zum Ansehen oder auch zum Schalten.'],
        ['Sicherheit', 'Anmeldung in zwei Schritten (TOTP), SSH-Schlüssel, API-Schlüssel für die REST-API.'],
        ['Postfach', 'Alle Nachrichten an den Kunden liegen zusätzlich im Kundenbereich. Welche E-Mails er bekommt, stellt er selbst ein.'],
    ]],
    ['id' => 'verwaltung', 'icon' => 'fa-sliders', 'title' => 'Verwaltung', 'items' => [
        ['Support-Tickets', 'Mit Dateianhängen und internen Notizen.'],
        ['Website-Baukasten', 'Die öffentliche Website besteht aus Bausteinen und wird im Adminbereich bearbeitet.'],
        ['Protokoll', 'Jede Änderung im Adminbereich wird festgehalten.'],
        ['Erweiterbar' . $soon, 'Eigene Module für Seiten, Menüpunkte, Bereitstellungs-Treiber, Zahlungsarten und Ereignisse. Installiert wird nur, was ich signiert habe.'],
    ]],
    ['id' => 'betrieb', 'icon' => 'fa-cloud', 'title' => 'Betrieb und Updates', 'items' => [
        ['Von mir gehostet', 'Ich stelle HostDesk auf meiner Infrastruktur bereit. Sie brauchen keinen eigenen Server und keinen Webspace.'],
        ['Einrichtung im Browser', 'Sie bekommen Zugangsadresse und Installationscode, legen im Einrichtungsassistenten Firma und Admin-Konto an und verbinden danach Proxmox, Plesk und Zahlungen.'],
        ['Updates mit einem Klick', 'HostDesk prüft stündlich, ob es eine neue Version gibt, und zeigt sie Ihnen mit allen Änderungen an. Eingespielt wird sie von Ihnen, wann es Ihnen passt. Installiert werden nur signierte Pakete; schlägt ein Update fehl, kommt der vorherige Stand automatisch zurück.'],
    ]],
];

$integrations = [
    ['Proxmox VE', 'KVM-Server und LXC-Container einrichten, schalten, neu installieren, sichern, im Tarif wechseln; Konsole im Browser mit dem nächsten Update'],
    ['Plesk', 'Webhosting-Konten anlegen, sperren, entsperren, löschen'],
    ['Stripe', 'Aufladung per Kreditkarte, SEPA und weitere Stripe-Zahlungsarten'],
    ['Mollie', 'Aufladung per PayPal, iDEAL, Kreditkarte, SEPA und weitere Mollie-Zahlungsarten'],
    ['Banküberweisung', 'Zahlungsdaten mit QR-Code für die Banking-App; die Buchung bestätigen Sie im Adminbereich'],
    ['Statusseite', 'Link zu Ihrer Statusseite im Kundenbereich, in der Fußzeile und beim Ticket-Formular'],
];

$needs = [
    ['fa-circle-check', 'Für HostDesk selbst', 'Nichts. Server, PHP, Datenbank und Cronjob stelle ich.'],
    ['fa-globe', 'Eine eigene Domain', 'Oder eine Subdomain für Ihr Panel, zum Beispiel panel.ihre-firma.de. Die Lizenz gilt für diese eine Domain.'],
    ['fa-server', 'Für Proxmox', 'Einen API-Token mit den nötigen Rechten; die Proxmox-Prüfung zeigt, welche fehlen. Ihr Proxmox muss von meinem Server aus über Port 8006 erreichbar sein.'],
    ['fa-terminal', 'Für die Konsole im Browser', 'Einen kleinen Weiterleiter auf Ihrem Proxmox-Host. Er ist in Python geschrieben, liegt bei und ist im Handbuch beschrieben.'],
    ['fa-credit-card', 'Für Zahlungen', 'Ein Konto bei Stripe, bei Mollie oder bei beiden. Die Schlüssel tragen Sie im Adminbereich ein.'],
    ['fa-signal', 'Für die Statusseite (nur im Paket)', 'Eigenen Webspace mit PHP 8.1 oder neuer, MySQL 5.7+ oder MariaDB 10.3+ und einem Cronjob jede Minute, oder das Docker-Paket. Mehr auf der Seite zur <a href="/statusseite" class="underline underline-offset-2" style="color:var(--ds-navy-700)">Statusseite</a>.'],
];

// Betrieb der Instanz: gilt mit den AGB, keine Wartungsbedingungen (die gelten nur für gebuchte Website-Wartung)
$operation = [
    ['fa-server', 'Hosting', 'Webspace, Datenbank, Cronjob und SSL-Zertifikat (Let’s Encrypt, verlängert sich selbst) unter Ihrer Domain auf meinem Server. Die Lizenz ist im Monatspreis enthalten und endet mit dem Abo.'],
    ['fa-shield-halved', 'Server aktuell', 'Betriebssystem, PHP und Serversoftware halte ich aktuell und überwache den Server.'],
    ['fa-arrows-rotate', 'HostDesk-Updates', 'Neue Versionen stelle ich bereit, Sie spielen sie in Ihrer Verwaltung ein, wann es Ihnen passt. Schließt ein Update eine Sicherheitslücke, darf ich es nach Ankündigung selbst einspielen.'],
    ['fa-box-archive', 'Sicherung', 'Täglich Dateien und Datenbank Ihrer Instanz, getrennt vom Server aufbewahrt für 7 Tage.'],
    ['fa-envelope', 'Support', 'Per E-Mail zu Bedienung und Störungen Ihrer Instanz, Antwort in der Regel innerhalb von 24 Stunden an Werktagen. Nicht enthalten: Einrichtung Ihrer Systeme wie Proxmox und Support für Ihre Kunden.'],
    ['fa-user-shield', 'Daten Ihrer Kunden', 'Dafür schließen wir einen Vertrag zur Auftragsverarbeitung; ich schicke ihn mit der Freigabe Ihrer Anfrage. Nach dem Ende des Abos bekommen Sie auf Wunsch 30 Tage lang Datenbank und Dateien, danach lösche ich sie.'],
];

$steps = [
    ['Ich prüfe Ihre Anfrage', 'und melde mich innerhalb von 24 Stunden per E-Mail.'],
    ['Sie richten das Monatsabo ein', 'über den Link in meiner E-Mail. Danach stelle ich Ihre HostDesk-Instanz bereit und schicke Ihnen innerhalb von ' . HOSTDESK_PROVISION_HOURS . ' Stunden Adresse und Installationscode.'],
    ['Sie richten HostDesk im Browser ein:', 'Firma, Admin-Konto, fertig.'],
    ['Auf Wunsch helfe ich', 'bei der Anbindung von Proxmox, Plesk und Zahlungen.'],
];

// Rundgang: vier Ansichten mit Beispieldaten einer erfundenen Firma (Nordlicht Hosting). Auf dem Handy ein
// Ausschnitt derselben Aufnahme (-handy.webp), weil die ganze Ansicht dort nicht lesbar wäre
$img = '/assets/img/hostdesk/';
$tour = [
    [
        'img' => 'kunde-dashboard', 'mobile' => [1000, 886],
        'alt' => 'Übersicht im Kundenbereich: vier aktive Dienste, ein beantwortetes Ticket, die Server des Kunden mit Laufzeit und Preis, rechts Guthaben und letzte Buchungen.',
        'cap' => 'Kundenbereich: Übersicht',
        'title' => 'Ihre Kunden finden alles auf einer Seite',
        'text' => 'Nach der Anmeldung sieht jeder Kunde seine Dienste, sein Guthaben und alles, was gerade seine Aufmerksamkeit braucht.',
        'points' => [
            'Dienste nach Art getrennt: KVM-Server, LXC-Container, Webhosting',
            'Guthaben, letzte Buchungen und die nächste Verlängerung auf einen Blick',
            'Antworten auf Tickets und Nachrichten im Postfach',
            'Suche über Dienste, Seiten und Aktionen mit Strg+K',
        ],
    ],
    [
        'img' => 'kunde-dienst', 'mobile' => [1000, 1041],
        'alt' => 'Serveransicht im Kundenbereich: Schaltflächen zum Neustarten und Herunterfahren, Auslastung von Prozessor, Arbeitsspeicher und Speicherplatz, Zugangsdaten mit SSH-Befehl, rechts Laufzeit und Preis.',
        'cap' => 'Kundenbereich: ein Server',
        'title' => 'Server verwalten, ohne Ihnen zu schreiben',
        'text' => 'Ihre Kunden starten ihre Server selbst neu, sehen die Auslastung und finden ihre Zugangsdaten. Sie bekommen weniger Tickets.',
        'points' => [
            'Neu starten, herunterfahren, hart ausschalten',
            'Auslastung von Prozessor, Arbeitsspeicher und Speicherplatz, mit Verlauf nach Stunde, Tag, Woche und Monat',
            'Zugangsdaten und SSH-Befehl zum Kopieren; Passwörter erst auf Klick',
            'Netzwerk, Tarifwechsel, Neuinstallation und Freigaben für andere Konten',
        ],
    ],
    [
        'img' => 'kunde-guthaben', 'mobile' => [581, 700],
        'alt' => 'Seite Guthaben und Rechnungen: aktuelles Guthaben, Aufladen per Stripe oder Mollie, Liste der anstehenden Verlängerungen mit dem Hinweis, ob das Guthaben reicht.',
        'cap' => 'Kundenbereich: Guthaben und Rechnungen',
        'title' => 'Bezahlt wird aus dem Guthaben',
        'text' => 'Kunden laden Guthaben auf, Verlängerungen werden automatisch abgebucht. Vorher sehen sie, wie lange es reicht.',
        'points' => [
            'Aufladen per Stripe, Mollie oder Banküberweisung',
            'Anstehende Verlängerungen der nächsten 90 Tage, je mit Hinweis, ob das Guthaben reicht',
            'Bis wann das Guthaben reicht und was danach fehlt',
            'Jede Rechnung als PDF, automatisch per E-Mail',
        ],
    ],
    [
        'img' => 'admin-uebersicht', 'mobile' => [1200, 503],
        'alt' => 'Übersicht der Verwaltung: Dienste nach Zustand, zwei Tickets, die auf Antwort warten, Kennzahlen zu Kunden und Umsatz, darunter die neuesten Bestellungen.',
        'cap' => 'Verwaltung: Übersicht',
        'title' => 'Sie sehen zuerst, was auf Sie wartet',
        'text' => 'Die Verwaltung zeigt den Zustand aller Dienste, offene Tickets und neue Bestellungen auf einer Seite.',
        'points' => [
            'Dienste nach Zustand: aktiv, in Einrichtung, gesperrt, Störung',
            'Tickets, die auf eine Antwort warten, mit Wartezeit',
            'Neueste Bestellungen mit Zahlungsstand',
            'Kennzahlen: Kunden, Umsatz im Monat, offene Bestellungen, Guthaben aller Kunden',
        ],
    ],
];

ob_start();

// Hero-Bild: Kundenbereich in dunkler Darstellung, Übersicht und Serveransicht. Browserrahmen und dunkler
// Hintergrund sind Teil der Aufnahme. Auf dem Handy ausgeblendet: dort wäre der Text im Bild nicht lesbar
$aside = '<figure class="hidden sm:block">'
    . '<img src="' . $img . 'hero-kundenbereich.webp" alt="" width="1400" height="751" class="block w-full h-auto rounded-[14px]"'
    .   ' style="border:1px solid rgba(255,255,255,.10)" fetchpriority="high">'
    . '<figcaption class="text-xs mt-3" style="color:var(--ds-muted-dark)">Kundenbereich: Übersicht und Serveransicht (Beispieldaten)</figcaption>'
    . '</figure>';

echo ds_hero([
    'title'   => 'Ein Hosting-Panel, <span class="text-gold-300">das Sie wirklich verwenden.</span>',
    'text'    => 'Proxmox, Plesk, Zahlungen, Rechnungen und Kundenbereich in einer Oberfläche. Ihre Kunden bestellen, bezahlen und verwalten ihre Server selbst. Sie behalten den Überblick.',
    'buttons' => [
        ['label' => 'Lizenz anfragen – ab ' . $fromPrice . ' im Monat', 'href' => '#lizenz-anfragen', 'variant' => 'gold'],
        ['label' => 'So sieht es aus', 'href' => '#rundgang', 'variant' => 'ghost-dark'],
    ],
    'after'   => '<p class="text-sm leading-relaxed" style="color:var(--ds-muted-dark)"><strong class="font-semibold text-white">Beta.</strong> '
               . 'Von mir gehostet, eingerichtet in wenigen Minuten im Browser. Monatlich kündbar, ' . htmlspecialchars(priceTaxNote(true)) . '.</p>',
    'chips'   => [
        ['icon' => 'fas fa-headset', 'label' => 'Deutscher Support'],
        ['icon' => 'fas fa-users', 'label' => 'Unbegrenzte Kunden'],
        ['icon' => 'fas fa-circle-check', 'label' => 'Keine Einrichtungsgebühr'],
    ],
    'aside'   => $aside,
]);
?>

<?php if ($paymentNotice): ?>
<div class="ds-container pt-8">
    <p class="ds-alert ds-alert--<?= $paymentNotice[0] ?>" role="status">
        <i class="fas <?= $paymentNotice[0] === 'success' ? 'fa-circle-check' : 'fa-circle-info' ?> mt-1" aria-hidden="true"></i><span><?= htmlspecialchars($paymentNotice[1]) ?></span>
    </p>
</div>
<?php endif; ?>

<!-- Rundgang: Bild und Punkte im Wechsel, wie auf /statusseite -->
<section id="rundgang" class="py-16 md:py-24 bg-white scroll-mt-20" style="border-bottom:1px solid var(--ds-border)" aria-labelledby="rundgang-titel">
    <div class="ds-container">
        <?= str_replace('<h2 ', '<h2 id="rundgang-titel" ', ds_section_head('', 'So arbeiten Sie und Ihre Kunden mit HostDesk',
            'Die Bilder zeigen HostDesk mit Beispieldaten einer erfundenen Firma.')) ?>
        <div class="flex flex-col gap-16 md:gap-24">
            <?php foreach ($tour as $i => $r): $flip = $i % 2 === 1; ?>
                <div class="grid gap-8 lg:gap-14 items-center [&>*]:min-w-0 <?= $flip ? 'lg:grid-cols-[1fr_1.3fr]' : 'lg:grid-cols-[1.3fr_1fr]' ?>" data-reveal>
                    <figure class="<?= $flip ? 'lg:order-2' : '' ?>">
                        <a href="<?= $img . $r['img'] ?>.webp" target="_blank" rel="noopener" class="block rounded-[14px]">
                            <picture>
                            <source media="(max-width: 639px)" srcset="<?= $img . $r['img'] ?>-handy.webp" width="<?= $r['mobile'][0] ?>" height="<?= $r['mobile'][1] ?>">
                            <img src="<?= $img . $r['img'] ?>.webp" alt="<?= htmlspecialchars($r['alt']) ?>" width="1600" height="1080" loading="lazy" decoding="async"
                                 class="block w-full h-auto rounded-[14px]" style="border:1px solid var(--ds-border);box-shadow:0 1px 2px rgba(15,29,51,.06)">
                            </picture>
                            <span class="sr-only">(Bild in voller Größe, neues Fenster)</span>
                        </a>
                        <figcaption class="text-xs mt-2.5" style="color:var(--ds-muted)"><?= htmlspecialchars($r['cap']) ?> (Beispieldaten)</figcaption>
                    </figure>
                    <div class="flex flex-col gap-4">
                        <h3 class="font-display text-2xl md:text-3xl font-extrabold leading-tight"><?= $r['title'] ?></h3>
                        <p class="text-[16px] leading-relaxed" style="color:var(--ds-ink-soft)"><?= $r['text'] ?></p>
                        <ul class="flex flex-col gap-2.5 mt-1">
                            <?php foreach ($r['points'] as $p): ?>
                                <li class="flex gap-3 items-start text-[15px] leading-relaxed"><i class="fas fa-check ds-check mt-1.5 text-sm" aria-hidden="true"></i><span><?= $p ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Funktionen: fünf Gruppen, links der Name, rechts die Punkte -->
<section id="funktionen" class="py-16 md:py-24 scroll-mt-20" aria-labelledby="funktionen-titel">
    <div class="ds-container">
        <?= str_replace('<h2 ', '<h2 id="funktionen-titel" ', ds_section_head('', 'Alles, was ein Hosting-Anbieter täglich braucht',
            'Was mit „Mit dem nächsten Update“ markiert ist, ist fertig gebaut und kommt mit der nächsten Version.')) ?>
        <div class="flex flex-col">
            <?php foreach ($features as $g): ?>
                <div class="grid gap-6 lg:grid-cols-[17rem_1fr] py-9 [&>*]:min-w-0" style="border-top:1px solid var(--ds-border)" data-reveal>
                    <h3 class="font-display text-xl font-bold flex items-center gap-3 self-start">
                        <span class="w-10 h-10 rounded-lg grid place-items-center shrink-0" style="background:var(--ds-gold-tint);color:var(--ds-gold-dark)"><i class="fas <?= $g['icon'] ?>" aria-hidden="true"></i></span>
                        <?= $g['title'] ?>
                    </h3>
                    <dl class="grid gap-x-10 gap-y-6 md:grid-cols-2">
                        <?php foreach ($g['items'] as [$t, $d]): ?>
                            <div>
                                <dt class="font-semibold text-[16px]"><?= $t ?></dt>
                                <dd class="mt-1.5 text-[15px] leading-relaxed" style="color:var(--ds-ink-soft)"><?= $d ?></dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Integrationen -->
<section class="py-16 md:py-20 bg-white" style="border-top:1px solid var(--ds-border);border-bottom:1px solid var(--ds-border)" aria-labelledby="integrationen-titel">
    <div class="ds-container grid gap-10 lg:grid-cols-[1fr_1.6fr] [&>*]:min-w-0">
        <div class="flex flex-col gap-3">
            <h2 id="integrationen-titel" class="font-display font-extrabold text-3xl leading-tight">Proxmox, Plesk, Stripe, Mollie</h2>
            <p class="text-base leading-relaxed" style="color:var(--ds-muted)">Was HostDesk mit jeder Anbindung macht. Pterodactyl, WISP und Keyweb sind in Planung; schreiben Sie mir im <a href="#lizenz-anfragen" class="underline underline-offset-2" style="color:var(--ds-navy-700)">Anfrageformular</a>, welche Anbindung Sie brauchen.</p>
        </div>
        <dl class="flex flex-col" data-reveal>
            <?php foreach ($integrations as $i => [$name, $text]): ?>
                <div class="grid gap-1 sm:gap-6 sm:grid-cols-[10rem_1fr] py-4" style="<?= $i ? 'border-top:1px solid var(--ds-border)' : '' ?>">
                    <dt class="font-semibold"><?= $name === 'Statusseite' ? '<a href="/statusseite" class="underline underline-offset-2" style="color:var(--ds-navy-700)">Statusseite</a>' : $name ?></dt>
                    <dd class="text-[15px] leading-relaxed" style="color:var(--ds-ink-soft)"><?= $text ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </div>
</section>

<!-- Preise -->
<section id="preise" class="py-16 md:py-24 scroll-mt-20" aria-labelledby="preise-titel">
    <div class="ds-container">
        <?= str_replace('<h2 ', '<h2 id="preise-titel" ', ds_section_head('', 'Zwei Pakete. Alles inklusive.',
            'Keine Einrichtungsgebühr, monatlich kündbar, kein Aufpreis für Kunden, Dienste oder Transaktionen.')) ?>
        <div class="grid gap-6 md:grid-cols-2 max-w-4xl">
            <?= ds_price_card([
                'name' => 'HostDesk', 'desc' => 'Für kleine bis mittelgroße Hosting-Anbieter.',
                'price' => HOSTDESK_MONTHLY_PRICE, 'price_text' => $euro(HOSTDESK_MONTHLY_PRICE), 'unit' => 'im Monat',
                'features' => ['Alle Funktionen und Anbindungen von HostDesk', 'Unbegrenzte Kunden und Dienste', 'Updates inklusive', 'Deutscher Support',
                               'Keine Einrichtungsgebühr, monatlich kündbar'],
                'cta' => ['label' => 'HostDesk anfragen', 'href' => '?paket=hostdesk#lizenz-anfragen'],
            ]) ?>
            <?= ds_price_card([
                'name' => 'HostDesk + Statusseite', 'desc' => 'Panel und öffentliche Statusseite aus einer Hand.',
                'price' => HOSTDESK_BUNDLE_PRICE, 'price_text' => $euro(HOSTDESK_BUNDLE_PRICE), 'unit' => 'im Monat', 'featured' => true, 'badge' => 'Empfohlen',
                'features' => array_values(array_filter([
                    'Alles aus „HostDesk“',
                    'Lizenz der <a href="/statusseite" class="underline underline-offset-2">Statusseite</a>: prüft Ihre Dienste selbst, meldet Störungen und Wartungen und benachrichtigt Abonnenten, unter Ihrer eigenen Domain',
                    'Im Kundenbereich von HostDesk verlinkt: Ihre Kunden sehen Störungen, bevor sie ein Ticket schreiben',
                    'Ein Vertrag, eine Rechnung',
                    $bundleSaving > 0 ? 'Sie sparen ' . $euro($bundleSaving) . ' im Monat gegenüber der Einzelbuchung' : null,
                ])),
                'cta' => ['label' => 'Paket anfragen', 'href' => '?paket=bundle#lizenz-anfragen'],
                'note' => 'Die Statusseite läuft auf Ihrem eigenen Webspace, getrennt vom Panel.',
            ]) ?>
        </div>
        <p class="text-sm mt-6" style="color:var(--ds-muted)">Preise im Monat. <?= htmlspecialchars(priceTaxNote(false)) ?></p>
    </div>
</section>

<!-- Was Sie brauchen -->
<section class="py-16 md:py-20 bg-white" style="border-top:1px solid var(--ds-border);border-bottom:1px solid var(--ds-border)" aria-labelledby="brauchen-titel">
    <div class="ds-container">
        <h2 id="brauchen-titel" class="font-display font-extrabold text-3xl leading-tight mb-8">Was Sie brauchen</h2>
        <dl class="grid gap-x-10 gap-y-7 md:grid-cols-2 lg:grid-cols-3 text-[15px] leading-relaxed">
            <?php foreach ($needs as [$icon, $t, $d]): ?>
                <div>
                    <dt class="font-semibold text-[16px]"><i class="fas <?= $icon ?> text-sm mr-2" style="color:var(--ds-navy-600)" aria-hidden="true"></i><?= $t ?></dt>
                    <dd class="mt-1.5" style="color:var(--ds-ink-soft)"><?= $d ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </div>
</section>

<!-- Betrieb -->
<section id="betrieb" class="py-16 md:py-20 scroll-mt-20" aria-labelledby="betrieb-titel">
    <div class="ds-container">
        <h2 id="betrieb-titel" class="font-display font-extrabold text-3xl leading-tight mb-2">So betreibe ich Ihre Instanz</h2>
        <p class="mb-8 max-w-2xl" style="color:var(--ds-muted)">Das gehört zum Monatspreis. Es gelten die <a href="/agb" class="underline underline-offset-2" style="color:var(--ds-navy-700)">AGB</a>; das Abo ist monatlich kündbar.</p>
        <dl class="grid gap-x-10 gap-y-7 md:grid-cols-2 lg:grid-cols-3 text-[15px] leading-relaxed">
            <?php foreach ($operation as [$icon, $t, $d]): ?>
                <div>
                    <dt class="font-semibold text-[16px]"><i class="fas <?= $icon ?> text-sm mr-2" style="color:var(--ds-navy-600)" aria-hidden="true"></i><?= $t ?></dt>
                    <dd class="mt-1.5" style="color:var(--ds-ink-soft)"><?= $d ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </div>
</section>

<!-- Lizenzanfrage -->
<section id="lizenz-anfragen" class="py-16 md:py-24 scroll-mt-20" aria-labelledby="anfrage-titel">
    <div class="ds-container grid gap-12 lg:grid-cols-[1fr_1.5fr] items-start [&>*]:min-w-0">
        <div class="flex flex-col gap-6 lg:sticky lg:top-24">
            <div class="flex flex-col gap-3">
                <h2 id="anfrage-titel" class="font-display font-extrabold text-3xl md:text-4xl leading-tight">Lizenz anfragen</h2>
                <p class="text-base leading-relaxed" style="color:var(--ds-muted)">Die Anfrage ist unverbindlich. Bezahlt wird erst, wenn Sie das Abo über den Link in meiner E-Mail einrichten.</p>
            </div>
            <ol class="flex flex-col gap-5">
                <?php foreach ($steps as $i => [$t, $d]): ?>
                    <li class="grid grid-cols-[2rem_1fr] gap-3">
                        <span class="text-sm font-semibold tabular-nums pt-0.5" style="color:var(--ds-gold-dark)"><?= sprintf('%02d', $i + 1) ?></span>
                        <span class="text-[15px] leading-relaxed"><strong class="font-semibold"><?= $t ?></strong> <span style="color:var(--ds-ink-soft)"><?= $d ?></span></span>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>

        <div>
        <?php if ($formSuccess): ?>
            <div class="ds-card p-8 md:p-10 text-center" role="status" tabindex="-1" id="anfrage-ok">
                <span class="w-14 h-14 rounded-full grid place-items-center mx-auto mb-5" style="background:var(--ds-success-bg);color:var(--ds-success)"><i class="fas fa-check text-xl" aria-hidden="true"></i></span>
                <h3 class="font-display text-2xl font-bold mb-3">Ihre Anfrage ist angekommen</h3>
                <p class="text-[16px] leading-relaxed mx-auto" style="color:var(--ds-muted);max-width:46ch">
                    Paket: <?= htmlspecialchars(hostdeskPackage($in['package'])['label']) ?>, Domain <?= htmlspecialchars($in['domain']) ?>.
                    Ich melde mich innerhalb von 24 Stunden per E-Mail bei Ihnen.
                </p>
            </div>
        <?php else: ?>
            <?php if ($fieldErrors || $formError): ?>
                <div class="ds-alert ds-alert--error mb-6" role="alert" tabindex="-1" id="anfrage-fehler">
                    <i class="fas fa-circle-exclamation mt-1" aria-hidden="true"></i>
                    <div>
                        <?php if ($formError): ?><p class="font-semibold"><?= htmlspecialchars($formError) ?></p><?php endif; ?>
                        <?php if ($fieldErrors): ?>
                            <p class="font-semibold">Bitte prüfen Sie diese Angaben:</p>
                            <ul class="mt-1 list-disc pl-5">
                                <?php foreach ($fieldErrors as $id => $msg): ?>
                                    <li><a href="#<?= $id === 'package' ? 'package-hostdesk' : $id ?>" class="underline underline-offset-2"><?= $fieldLabels[$id] ?></a>: <?= htmlspecialchars($msg) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <form method="POST" action="/hostdesk#lizenz-anfragen" class="ds-form ds-card p-6 md:p-8 flex flex-col gap-6" novalidate>
                <fieldset<?= isset($fieldErrors['package']) ? ' aria-describedby="package-error"' : '' ?>>
                    <legend class="ds-label">Paket <span aria-hidden="true">*</span></legend>
                    <div class="grid gap-3 sm:grid-cols-2 mt-1">
                        <?php foreach ($packages as $key => $p): ?>
                            <label class="ds-choice" for="package-<?= $key ?>">
                                <input type="radio" id="package-<?= $key ?>" name="package" value="<?= $key ?>" required <?= $selectedPackage === $key ? 'checked' : '' ?>>
                                <span><strong class="block text-[15px]"><?= htmlspecialchars($p['label']) ?></strong>
                                    <span class="block text-sm" style="color:var(--ds-muted)"><?= $euro($p['price']) ?> im Monat</span></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <?= $fieldError('package') ?>
                </fieldset>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="name" class="ds-label">Name <span aria-hidden="true">*</span></label>
                        <input type="text" id="name" name="name" required maxlength="255" autocomplete="name" value="<?= $val('name') ?>"<?= $invalid('name') ?>>
                        <?= $fieldError('name') ?>
                    </div>
                    <div>
                        <label for="email" class="ds-label">E-Mail-Adresse <span aria-hidden="true">*</span></label>
                        <input type="email" id="email" name="email" required maxlength="255" autocomplete="email" inputmode="email" value="<?= $val('email') ?>"<?= $invalid('email') ?>>
                        <?= $fieldError('email') ?>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="company" class="ds-label">Firma</label>
                        <input type="text" id="company" name="company" maxlength="255" autocomplete="organization" value="<?= $val('company') ?>">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="domain" class="ds-label">Adresse für HostDesk <span aria-hidden="true">*</span></label>
                        <p id="domain-hint" class="ds-hint">Unter dieser Adresse erreichen Ihre Kunden HostDesk, zum Beispiel panel.ihre-firma.de. Die Lizenz gilt für diese Domain; wie Sie sie per DNS auf meinen Server zeigen lassen, schreibe ich Ihnen nach der Anfrage.</p>
                        <input type="text" id="domain" name="domain" required maxlength="253" autocomplete="off" autocapitalize="none" spellcheck="false"
                               placeholder="panel.ihre-firma.de" value="<?= $val('domain') ?>"<?= $invalid('domain', 'domain-hint') ?>>
                        <?= $fieldError('domain') ?>
                    </div>
                </div>

                <fieldset class="grid gap-5 sm:grid-cols-[1fr_2fr]">
                    <legend class="font-display text-lg font-bold mb-4">Rechnungsadresse</legend>
                    <div class="sm:col-span-2">
                        <label for="street" class="ds-label">Straße und Hausnummer <span aria-hidden="true">*</span></label>
                        <input type="text" id="street" name="street" required maxlength="255" autocomplete="street-address" value="<?= $val('street') ?>"<?= $invalid('street') ?>>
                        <?= $fieldError('street') ?>
                    </div>
                    <div>
                        <label for="zip" class="ds-label">PLZ <span aria-hidden="true">*</span></label>
                        <input type="text" id="zip" name="zip" required maxlength="20" autocomplete="postal-code" inputmode="numeric" value="<?= $val('zip') ?>"<?= $invalid('zip') ?>>
                        <?= $fieldError('zip') ?>
                    </div>
                    <div>
                        <label for="city" class="ds-label">Ort <span aria-hidden="true">*</span></label>
                        <input type="text" id="city" name="city" required maxlength="100" autocomplete="address-level2" value="<?= $val('city') ?>"<?= $invalid('city') ?>>
                        <?= $fieldError('city') ?>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="country" class="ds-label">Land</label>
                        <select id="country" name="country" autocomplete="country">
                            <?php foreach ($countries as $code => $label): ?>
                                <option value="<?= $code ?>" <?= ($in['country'] ?? 'DE') === $code ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </fieldset>

                <div>
                    <label for="message" class="ds-label">Nachricht</label>
                    <p id="message-hint" class="ds-hint">Welche Anbindungen brauchen Sie, wie viele Kunden haben Sie ungefähr, gibt es Fragen?</p>
                    <textarea id="message" name="message" rows="4" maxlength="5000" aria-describedby="message-hint"><?= $val('message') ?></textarea>
                </div>

                <?php if (defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)): ?>
                    <div class="flex flex-col items-start gap-2">
                        <div class="cf-turnstile"
                             data-sitekey="<?= htmlspecialchars(TURNSTILE_SITE_KEY) ?>"
                             data-theme="light" data-size="normal" data-appearance="always" data-execution="render"
                             data-callback="onTurnstileSuccess" data-error-callback="onTurnstileError" data-expired-callback="onTurnstileExpired"></div>
                        <p id="turnstile-error" class="ds-alert ds-alert--error hidden" role="alert">
                            <i class="fas fa-circle-exclamation mt-1" aria-hidden="true"></i><span>Die Prüfung, dass Sie kein Roboter sind, konnte nicht geladen werden. Bitte laden Sie die Seite neu oder erlauben Sie challenges.cloudflare.com in Ihrem Werbeblocker.</span>
                        </p>
                    </div>
                <?php endif; ?>

                <div class="flex flex-col gap-3">
                    <button type="submit" class="ds-btn ds-btn--gold self-start">Anfrage senden <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i></button>
                    <p class="text-sm" style="color:var(--ds-muted)">
                        Ich nutze Ihre Angaben nur für diese Anfrage und eine spätere Lizenz. Mehr dazu in der
                        <a href="/datenschutz" class="underline underline-offset-2" style="color:var(--ds-navy-700)">Datenschutzerklärung</a>.
                    </p>
                </div>
            </form>
        <?php endif; ?>
        </div>
    </div>
</section>

<?php
// Changelog vom Update-Server, eine Stunde zwischengespeichert. HostDesk ist Beta: kein Etikett „Stable“
$cacheFile = sys_get_temp_dir() . '/hostdesk_changelog_cache.json';
$changelog = [];
try {
    if (is_file($cacheFile) && time() - filemtime($cacheFile) < 3600) {
        $changelog = json_decode((string) file_get_contents($cacheFile), true) ?: [];
    } else {
        $ctx = stream_context_create(['http' => [
            'method' => 'GET', 'timeout' => 5,
            'header' => "User-Agent: DohmeyerSystems-Website\r\nAccept: application/json\r\n",
        ]]);
        $raw = @file_get_contents('https://updates.hostdesk.eu/version', false, $ctx);
        $changelog = $raw ? array_slice((json_decode($raw, true) ?: [])['changelog'] ?? [], 0, 3) : [];
        @file_put_contents($cacheFile, json_encode($changelog));
        if (!$raw) {
            @touch($cacheFile, time() - 3000);   // Server nicht erreichbar: erst in 10 Minuten wieder fragen, nicht bei jedem Aufruf 5 s warten
        }
    }
} catch (Throwable $e) {
    error_log('HostDesk changelog fetch failed: ' . $e->getMessage());
}
// Tragen alle Versionen dasselbe Datum, ist es kein Veröffentlichungsdatum: dann keins zeigen
$dateCounts = array_count_values(array_map('strval', array_column($changelog, 'release_date')));
$changeSections = ['features' => 'Neu', 'improvements' => 'Verbessert', 'fixes' => 'Behoben'];
?>
<section id="changelog" class="py-16 md:py-20 bg-white" style="border-top:1px solid var(--ds-border)" aria-labelledby="changelog-titel">
    <div class="ds-container" style="max-width:860px">
        <h2 id="changelog-titel" class="font-display font-extrabold text-3xl leading-tight mb-2">Was zuletzt neu war</h2>
        <p class="text-base leading-relaxed mb-8" style="color:var(--ds-muted)">Die letzten Versionen, direkt vom Update-Server. HostDesk ist noch in der Beta.</p>
        <?php if ($changelog): ?>
            <ol class="flex flex-col">
                <?php foreach ($changelog as $i => $release):
                    $ts = !empty($release['release_date']) && ($dateCounts[(string) $release['release_date']] ?? 0) === 1 ? strtotime((string) $release['release_date']) : false; ?>
                    <li class="py-6" style="border-top:1px solid var(--ds-border)">
                        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 mb-3">
                            <h3 class="font-display text-lg font-bold">Version <?= htmlspecialchars((string) ($release['version'] ?? '')) ?></h3>
                            <?php if ($i === 0): ?><span class="text-xs font-semibold px-2 py-0.5 rounded-md" style="background:var(--ds-info-bg);color:var(--ds-ink-soft)">Aktuell</span><?php endif; ?>
                            <?php if ($ts): ?><time datetime="<?= date('Y-m-d', $ts) ?>" class="text-sm tabular-nums sm:ml-auto" style="color:var(--ds-muted)"><?= date('d.m.Y', $ts) ?></time><?php endif; ?>
                        </div>
                        <?php foreach ($changeSections as $key => $label):
                            if (empty($release[$key]) || !is_array($release[$key])) continue; ?>
                            <div class="grid sm:grid-cols-[6.5rem_1fr] gap-1 sm:gap-4 mt-2">
                                <p class="text-sm font-semibold" style="color:var(--ds-ink-soft)"><?= $label ?></p>
                                <ul class="flex flex-col gap-1.5 text-[15px] leading-relaxed list-disc pl-5 sm:pl-4" style="color:var(--ds-ink-soft)">
                                    <?php foreach ($release[$key] as $item): ?><li><?= htmlspecialchars((string) $item) ?></li><?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endforeach; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php else: ?>
            <p class="ds-alert ds-alert--info"><i class="fas fa-circle-info mt-1" aria-hidden="true"></i><span>Der Update-Server antwortet gerade nicht. Schauen Sie später noch einmal vorbei.</span></p>
        <?php endif; ?>
    </div>
</section>

<script>
// Preiskarten: Paket im Formular wählen und hinspringen, ohne die Seite neu zu laden
document.querySelectorAll('a[href^="?paket="]').forEach(function (link) {
    link.addEventListener('click', function (e) {
        var key = new URLSearchParams(link.getAttribute('href').split('#')[0]).get('paket');
        var radio = document.getElementById('package-' + key);
        if (!radio) return;   // Formular nicht da (nach dem Absenden): normal weiterleiten
        e.preventDefault();
        radio.checked = true;
        document.getElementById('lizenz-anfragen').scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        radio.focus({ preventScroll: true });
        history.replaceState(null, '', '?paket=' + key + '#lizenz-anfragen');
    });
});
// Nach dem Absenden: Fehlerliste oder Bestätigung vorlesen lassen und in den Blick holen.
// Erst nach dem Laden, sonst nimmt der Sprung zum Anker #lizenz-anfragen den Fokus wieder weg.
var formFocus = document.getElementById('anfrage-fehler') || document.getElementById('anfrage-ok');
if (formFocus) window.addEventListener('load', function () { setTimeout(function () { formFocus.focus(); }, 0); });
</script>

<?php if (defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)): ?>
<script>
function onTurnstileSuccess() { document.getElementById('turnstile-error').classList.add('hidden'); }
function onTurnstileError(code) { document.getElementById('turnstile-error').classList.remove('hidden'); console.error('[Turnstile] Error:', code); }
function onTurnstileExpired() { document.getElementById('turnstile-error').classList.remove('hidden'); }
setTimeout(function () {
    if (typeof turnstile === 'undefined') document.getElementById('turnstile-error').classList.remove('hidden');
}, 5000);
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
require_once __DIR__ . '/../templates/layout.php';

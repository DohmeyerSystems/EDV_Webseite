<?php
/**
 * Service-Katalog von Dohmeyer Systems: Webentwicklung & Software, Minecraft, Beratung & Audits.
 *
 * Quelle für scripts/services-katalog.php, das die Einträge per slug in die Tabelle services schreibt und alle anderen
 * ausblendet. Preise hier ändern und das Skript erneut laufen lassen; Änderungen im Admin werden dabei überschrieben.
 *
 * price_model:
 *   project – „ab“-Preis; Bestellung wird eine Anfrage, daraus das Angebot mit Positionen
 *   fixed   – Festpreis-Paket; Bestellung wird eine Anfrage zum Festpreis
 *   hourly  – Preis je Stunde; Anfrage, abgerechnet nach Aufwand
 *   monthly – Monats-Paket; direkt buchbar als Abo über Stripe Billing, monatlich kündbar
 *
 * Kalkulationsbasis des Vorschlags: 60 €/Std. Pakete mit Stunden liegen etwas darunter. Kleinunternehmer: Endpreise.
 */

/** Kategorien wie in der Datenbank (andere Seiten werten diese Schlüssel aus) und ihre Anzeige */
const SERVICE_CATEGORIES = [
    'Web Development'      => 'Webentwicklung & Software',
    'Minecraft Plugin'     => 'Minecraft',
    'Consulting & Support' => 'Beratung & Audits',
];

const SERVICE_PRICE_MODELS = ['project', 'fixed', 'hourly', 'monthly'];

function serviceCatalog(): array
{
    return [
        // ── Webentwicklung & Software ─────────────────────────────────────────
        [
            'slug' => 'website', 'category' => 'Web Development', 'price_model' => 'project', 'base_price' => 490,
            'name' => 'Website & Landingpage',
            'description' => 'Moderne, schnelle Website für Ihr Unternehmen oder Projekt – vom Onepager bis zur mehrseitigen Präsenz, auf Wunsch mit einfacher Pflege der Inhalte.',
            'features' => ['Passt sich Handy, Tablet und PC an', 'Gut bei Google auffindbar, schnell geladen', 'Kontaktformular mit Spam-Schutz', 'Impressum & Datenschutz eingebunden', '30 Tage Fehlerbehebung nach Abnahme'],
        ],
        [
            'slug' => 'wordpress', 'category' => 'Web Development', 'price_model' => 'project', 'base_price' => 249,
            'name' => 'WordPress-Themes & Plugins',
            'description' => 'Eigene WordPress-Themes nach Ihrem Design und Plugins für Funktionen, die es so nicht fertig gibt – vom kleinen Zusatz bis zum kompletten Theme mit eigenen Blöcken.',
            'features' => ['Komplettes Theme nach Ihrem Design', 'Plugins & WooCommerce-Erweiterungen', 'Eigene Blöcke für den Block-Editor', 'Updatesicher nach WordPress-Standards', '30 Tage Fehlerbehebung nach Abnahme'],
        ],
        [
            'slug' => 'software', 'category' => 'Web Development', 'price_model' => 'hourly', 'base_price' => 60,
            'name' => 'Web-App & individuelle Software',
            'description' => 'Individuelle Anwendungen, Kundenportale und interne Tools – geplant mit Ihnen, umgesetzt in kurzen Schritten mit regelmäßigen Zwischenständen.',
            'features' => ['Oberfläche, Server und Datenbank aus einer Hand', 'Regelmäßige Demos & Abstimmung', 'Dokumentation & saubere Übergabe', 'Der Quellcode gehört Ihnen', 'Abrechnung nach Aufwand oder Festpreis'],
        ],
        [
            'slug' => 'schnittstellen', 'category' => 'Web Development', 'price_model' => 'project', 'base_price' => 290,
            'name' => 'Schnittstellen & Automatisierung',
            'description' => 'Ihre Systeme sprechen miteinander: Anbindung von Zahlungsanbietern, Buchhaltung, Shop oder CRM und Automatisierung wiederkehrender Abläufe.',
            'features' => ['Anbindung über Schnittstellen (REST-API, Webhooks)', 'Zahlungsanbieter (z. B. Stripe)', 'Datenabgleich zwischen Systemen', 'Fehlerbehandlung & Protokoll', 'Dokumentierte Übergabe'],
        ],
        [
            'slug' => 'stundenpaket-10', 'category' => 'Web Development', 'price_model' => 'fixed', 'base_price' => 550,
            'name' => 'Stundenpaket 10 Std.',
            'description' => 'Zehn Entwicklungsstunden im Voraus zum Vorteilspreis – flexibel einsetzbar für Änderungen, neue Funktionen oder Fehlerbehebung.',
            'features' => ['10 Std. zu je 55 €', '6 Monate gültig', 'Für alle Entwicklungsleistungen', 'Stundennachweis auf Wunsch', 'Bevorzugte Bearbeitung'],
        ],
        [
            'slug' => 'wartung-basis', 'category' => 'Web Development', 'price_model' => 'monthly', 'base_price' => 29,
            'name' => 'Website-Wartung Basis',
            'description' => 'Ihre Website bleibt aktuell und erreichbar: Updates, Überwachung und ein kurzer Monatsbericht. Änderungen nach Aufwand.',
            'features' => ['Updates von System & Erweiterungen', 'Überwachung, ob die Seite erreichbar ist', 'Prüfung der Backups', 'Monatlicher Kurzbericht', 'E-Mail-Support (48 h)'],
        ],
        [
            'slug' => 'wartung-plus', 'category' => 'Web Development', 'price_model' => 'monthly', 'base_price' => 79,
            'name' => 'Website-Wartung Plus',
            'description' => 'Wartung mit fester Zeit für Änderungen: Inhalte anpassen, kleine Funktionen ergänzen, schneller Ansprechpartner.',
            'features' => ['Alles aus Wartung Basis', '1 Std. Änderungen pro Monat', 'Sicherheits-Check monatlich', 'Prioritäts-Support (24 h)', 'Nicht genutzte Zeit verfällt zum Monatsende'],
        ],

        // ── Minecraft ─────────────────────────────────────────────────────────
        [
            'slug' => 'minecraft-plugin', 'category' => 'Minecraft Plugin', 'price_model' => 'project', 'base_price' => 49,
            'name' => 'Individuelles Minecraft-Plugin',
            'description' => 'Plugins und Systeme genau für Ihren Server – von kleinen Befehlen bis zu kompletten Spielmodi, sauber konfigurierbar.',
            'features' => ['Paper, Spigot, Velocity & BungeeCord', 'Konfigurierbare Funktionen', 'Datenbank-Anbindung möglich', 'Dokumentation inklusive', '30 Tage Fehlerbehebung'],
        ],
        [
            'slug' => 'minecraft-setup', 'category' => 'Minecraft Plugin', 'price_model' => 'fixed', 'base_price' => 149,
            'name' => 'Server-Setup & Launch',
            'description' => 'Ihr Minecraft-Server schlüsselfertig eingerichtet: passende Plugins, Rechte und Performance – bereit für die ersten Spieler.',
            'features' => ['Einrichtung Paper/Spigot oder Proxy', 'Auswahl & Konfiguration der Plugins', 'Rechte, Schutz & Performance', 'Begleitung beim Start', '14 Tage Support danach'],
        ],
        [
            'slug' => 'minecraft-managed-basic', 'category' => 'Minecraft Plugin', 'price_model' => 'monthly', 'base_price' => 25,
            'name' => 'Managed Minecraft Basic',
            'description' => 'Grundbetreuung für einen Server: Updates, Backups und Hilfe, wenn etwas nicht läuft. Den Server stellen Sie, ich kümmere mich um den Betrieb.',
            'features' => ['1 Server', 'Plugin- & Server-Updates monatlich', 'Wöchentliche Backups', 'E-Mail-Support (48 h)', 'Monatlich kündbar'],
        ],
        [
            'slug' => 'minecraft-managed-pro', 'category' => 'Minecraft Plugin', 'price_model' => 'monthly', 'base_price' => 49,
            'name' => 'Managed Minecraft Pro',
            'description' => 'Engere Betreuung für aktive Communities: häufigere Updates, tägliche Backups und Überwachung mit schneller Reaktion.',
            'features' => ['Bis zu 3 Server', 'Wöchentliche Updates', 'Tägliche Backups', 'Überwachung & Ausfall-Meldungen', 'Prioritäts-Support (24 h)'],
        ],
        [
            'slug' => 'minecraft-plugin-flat', 'category' => 'Minecraft Plugin', 'price_model' => 'monthly', 'base_price' => 149,
            'name' => 'Plugin-Flat',
            'description' => 'Laufende Weiterentwicklung Ihrer eigenen Plugins: jeden Monat neue Funktionen, Fehlerbehebung und Updates auf neue Versionen.',
            'features' => ['3 Entwicklungsstunden pro Monat', 'Neue Funktionen & Fehlerbehebung', 'Updates auf neue Minecraft-Versionen', 'Der Quellcode gehört Ihnen', 'Monatlich kündbar'],
        ],

        // ── Beratung & Audits ─────────────────────────────────────────────────
        [
            'slug' => 'audit-quick-check', 'category' => 'Consulting & Support', 'price_model' => 'fixed', 'base_price' => 149,
            'name' => 'Quick-Check',
            'description' => 'Schneller, fokussierter Blick auf ein Modul oder eine konkrete Frage – mit klaren Empfehlungen, was als Nächstes zu tun ist.',
            'features' => ['1 Projekt oder Programmteil', 'Bis zu 5 priorisierte Befunde', 'Kurzbericht als PDF', '30 Min. Nachbesprechung', 'Ergebnis in wenigen Tagen'],
        ],
        [
            'slug' => 'audit-full', 'category' => 'Consulting & Support', 'price_model' => 'project', 'base_price' => 449,
            'name' => 'Code- & Sicherheits-Audit',
            'description' => 'Gründliche Prüfung Ihrer Anwendung: Code-Qualität, Performance und Sicherheit, mit einem Maßnahmenplan nach Priorität.',
            'features' => ['Gesamte Codebasis', 'Typische Sicherheitslücken (nach OWASP Top 10)', 'Veraltete oder unsichere Bibliotheken finden', 'Bericht mit Maßnahmenplan', '60 Min. Nachbesprechung'],
        ],
        [
            'slug' => 'beratung', 'category' => 'Consulting & Support', 'price_model' => 'hourly', 'base_price' => 60,
            'name' => 'Technische Beratung',
            'description' => 'Unterstützung bei Technik-Entscheidungen, Architektur, Hosting oder der Auswahl von Software – per Videocall oder E-Mail.',
            'features' => ['Architektur & Technologiewahl', 'Hosting & Infrastruktur', 'Zweitmeinung zu Angeboten', 'Protokoll mit Empfehlungen', 'Abrechnung im 15-Minuten-Takt'],
        ],
        [
            'slug' => 'beratung-abo', 'category' => 'Consulting & Support', 'price_model' => 'monthly', 'base_price' => 99,
            'name' => 'Technik-Sparring',
            'description' => 'Fester Ansprechpartner für technische Fragen: regelmäßiger Austausch und Code-Reviews für kleine Teams und Selbstständige.',
            'features' => ['2 Beratungsstunden pro Monat', 'Ich lese Ihren Code gegen (Code-Review)', 'Austausch per Videocall', 'E-Mail-Support (48 h)', 'Nicht genutzte Zeit verfällt zum Monatsende'],
        ],
    ];
}

/** Kategorie für die Anzeige */
function serviceCategoryLabel(string $category): string
{
    if (function_exists('getCurrentLanguage') && getCurrentLanguage() !== 'de') {
        return ['Web Development' => 'Web & Software', 'Minecraft Plugin' => 'Minecraft', 'Consulting & Support' => 'Consulting & Audits'][$category] ?? $category;
    }
    return SERVICE_CATEGORIES[$category] ?? ['Technical Service' => 'Technik-Service'][$category] ?? $category;
}

/**
 * Preis für die Anzeige nach Preismodell: ['prefix' => 'ab', 'amount' => '490,00 €', 'suffix' => '']
 * Ohne Spalte price_model (Migration noch nicht gelaufen) gilt der alte „ab“-Preis.
 */
function servicePriceParts(array $service): array
{
    $value  = (float) ($service['base_price'] ?? 0);
    $amount = number_format($value, floor($value) == $value ? 0 : 2, ',', '.') . ' €';
    $en = function_exists('getCurrentLanguage') && getCurrentLanguage() !== 'de';
    return match ($service['price_model'] ?? 'project') {
        'fixed'   => ['prefix' => $en ? 'Fixed price' : 'Festpreis', 'amount' => $amount, 'suffix' => ''],
        'hourly'  => ['prefix' => $en ? 'Hourly rate' : 'Stundensatz', 'amount' => $amount, 'suffix' => $en ? '/ hour' : '/ Std.'],
        'monthly' => ['prefix' => $en ? 'Subscription' : 'Abo', 'amount' => $amount, 'suffix' => $en ? '/ month' : '/ Monat'],
        default   => ['prefix' => $en ? 'from' : 'ab', 'amount' => $amount, 'suffix' => ''],
    };
}

/** Monats-Pakete bucht der Kunde direkt (Stripe-Abo), alles andere geht als Anfrage über /order */
function serviceIsMonthly(array $service): bool
{
    return ($service['price_model'] ?? '') === 'monthly';
}

/** Beschriftung des Knopfs auf der Leistungskarte, passend zum Preismodell */
function serviceActionLabel(array $service): string
{
    if (serviceIsMonthly($service)) return t('services.book_package');
    if (($service['price_model'] ?? '') === 'fixed') return t('services.request_fixed');
    if (($service['category'] ?? '') === 'Consulting & Support' && ($service['price_model'] ?? '') === 'hourly') return t('services.request_consulting');
    return t('services.order_now');
}

function serviceOrderUrl(array $service): string
{
    return serviceIsMonthly($service) ? '/service-abo?service=' . (int) $service['id'] : '/order?service=' . (int) $service['id'];
}

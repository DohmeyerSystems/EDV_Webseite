<?php
/**
 * Zusatzinhalte für Projektseiten (Referenzen), passend zum Slug in der
 * Tabelle `projects`. Grunddaten (Titel, Beschreibung, Bild, Technologien)
 * kommen weiterhin aus der Datenbank bzw. dem Admin-Bereich „Portfolio“;
 * hier stehen nur Inhalte, für die es keine Datenbankfelder gibt.
 */
function getProjectShowcase(string $slug): ?array
{
    $showcases = [
        'spectrahost' => [
            'tagline'  => 'Hosting, das mitwächst – von der Infrastruktur bis zum Kundenkonto.',
            'role'     => 'Eigenes Projekt · komplette Umsetzung',
            'stats'    => [
                ['2', 'Rechenzentren (DE &amp; NL)'],
                ['10 Gbit/s', 'Netzwerk-Uplink'],
                ['99,9 %', 'Uptime-SLA'],
                ['24/7', 'Support per Ticket &amp; Discord'],
            ],
            'services' => [
                ['fa-window-maximize', 'Website &amp; Shop', 'Produktseiten für KVM, Webhosting, Gameserver, Cloud-Storage und Domains, KVM-Konfigurator, Bestellstrecke und Kundenkonto.'],
                ['fa-gauge-high', 'Panel &amp; Backend', 'Kunden- und Verwaltungs-Panel auf Basis von HostDesk: Abrechnung, Zahlungen und automatische Bereitstellung über Proxmox, Plesk und WISP.'],
                ['fa-server', 'Infrastruktur', 'KVM-Knoten auf Proxmox mit NVMe-Speicher, DDoS-Schutz und täglichen Backups – verteilt auf Deutschland und die Niederlande.'],
            ],
            'gallery'  => [
                ['/assets/img/projects/spectrahost-start.webp', 'Startseite von SpectraHost'],
                ['/assets/img/projects/spectrahost-produkte.webp', 'Produktübersicht mit KVM-Konfigurator, Webhosting, Gameserver und Domains'],
            ],
        ],
        'ravex-studio' => [
            'tagline'  => 'Premium-FiveM-Ressourcen – vom eigenen Store bis zum fertigen Script.',
            'role'     => 'Eigenes Projekt · Store, Integration &amp; Scripts',
            'stats'    => [
                ['3', 'Frameworks: ESX, QBCore, Qbox'],
                ['DE / EN', 'zweisprachiger Store'],
                ['Tebex', 'Checkout &amp; Zahlungen'],
                ['Sofort', 'Auslieferung über Cfx.re Keymaster'],
            ],
            'services' => [
                ['fa-store', 'Store-Website', 'Zweisprachiger Shop (DE/EN) mit Produktseiten, Filtern nach Framework, Warenkorb, Währungswahl, Docs und kostenlosen Scripts.'],
                ['fa-credit-card', 'Tebex-Integration', 'Checkout und Zahlungen laufen über Tebex; gekaufte Ressourcen werden automatisch über Cfx.re Keymaster ausgeliefert.'],
                ['fa-code', 'FiveM-Scripts', 'Eigene Ressourcen wie RAVEX HUD, Business-System, Multicharacter, Character Creator und Blackbox (3D-Replays für Reports).'],
            ],
            'gallery'  => [
                ['/assets/img/projects/ravex-studio-start.webp', 'Startseite von RAVEX Studio'],
                ['/assets/img/projects/ravex-studio-scripts.webp', 'Script-Übersicht mit Preisen und Framework-Angaben'],
            ],
        ],
    ];

    return $showcases[$slug] ?? null;
}

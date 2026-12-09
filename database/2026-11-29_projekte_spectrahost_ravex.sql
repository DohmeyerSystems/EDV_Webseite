-- Projekte/Referenzen aktualisieren (Redesign "Navy & Gold")
-- 1) Spalten für Fallstudien-Inhalte anlegen
-- 2) (entfällt, siehe unten)
-- 3) SpectraHost und RAVEX Studio anlegen
-- 4) Fallstudien-Inhalte setzen (später im Admin unter "Portfolio" änderbar)
-- Mehrfach ausführbar. Bilder liegen unter /assets/img/projects/.
--
-- Hinweis: "ADD COLUMN IF NOT EXISTS" versteht MariaDB (Standard bei Plesk).
-- Bei MySQL 8 stattdessen einmal Admin -> Portfolio öffnen (legt die Spalten
-- automatisch an) und Schritt 1 hier weglassen.

-- 1) Spalten
ALTER TABLE projects
  ADD COLUMN IF NOT EXISTS tagline    VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS role_label VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS stats      TEXT NULL,
  ADD COLUMN IF NOT EXISTS services   TEXT NULL,
  ADD COLUMN IF NOT EXISTS gallery    TEXT NULL;

-- 2) (entfällt seit 07.12.2026: EldoriaCraft ist wieder Referenz, siehe 2026-12-07_projekt_eldoriacraft.sql –
--    das frühere DELETE würde den Eintrag beim erneuten Ausführen wieder löschen)

-- 3) Neue Projekte (nur anlegen, wenn der Slug noch fehlt)
INSERT INTO projects (title, slug, description, category, status, client, year, duration,
                      technologies, featured_image, project_url, github_url, demo_url,
                      is_featured, is_public, sort_order)
SELECT 'Hosting-Plattform von der Infrastruktur bis zum Kundenkonto', 'spectrahost',
       'SpectraHost ist unsere eigene Hosting-Marke: KVM-Server, Webhosting, Gameserver, Cloud-Storage und Domains über ein Kundenkonto. Dohmeyer Systems hat die komplette Plattform umgesetzt – Website und Bestellstrecke, das Kunden- und Verwaltungs-Panel auf Basis von HostDesk sowie die Server-Infrastruktur mit Knoten in Deutschland und den Niederlanden.',
       'Hosting & Infrastruktur', 'live', 'SpectraHost', 2026, 'laufend',
       'PHP,JavaScript,HostDesk,Proxmox VE,KVM,Plesk,WISP,Cloudflare',
       '/assets/img/projects/spectrahost.webp', 'https://spectrahost.de', NULL, NULL,
       1, 1, 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM projects WHERE slug = 'spectrahost');

INSERT INTO projects (title, slug, description, category, status, client, year, duration,
                      technologies, featured_image, project_url, github_url, demo_url,
                      is_featured, is_public, sort_order)
SELECT 'FiveM-Script-Store mit Tebex-Checkout', 'ravex-studio',
       'RAVEX Studio ist unser Label für Premium-FiveM-Ressourcen für Roleplay-Server. Wir haben den zweisprachigen Store (DE/EN) gebaut, den Checkout über Tebex integriert – die Auslieferung läuft automatisch über Cfx.re Keymaster – und entwickeln die Scripts selbst: HUD, Business-System, Multicharacter, Character Creator und Blackbox.',
       'E-Commerce & FiveM', 'live', 'RAVEX Studio', 2026, 'laufend',
       'Lua,JavaScript,NUI,Tebex,Cfx.re Keymaster,ESX,QBCore,Qbox',
       '/assets/img/projects/ravex-studio.webp', 'https://ravex-studio.eu', NULL, NULL,
       1, 1, 2
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM projects WHERE slug = 'ravex-studio');

-- 4) Fallstudien-Inhalte
UPDATE projects SET
  tagline    = 'Hosting, das mitwächst – von der Infrastruktur bis zum Kundenkonto.',
  role_label = 'Eigenes Projekt · komplette Umsetzung',
  stats      = '[{"value": "2", "label": "Rechenzentren (DE & NL)"}, {"value": "10 Gbit/s", "label": "Netzwerk-Uplink"}, {"value": "99,9 %", "label": "Uptime-SLA"}, {"value": "24/7", "label": "Support per Ticket & Discord"}]',
  services   = '[{"icon": "fa-window-maximize", "title": "Website & Shop", "text": "Produktseiten für KVM, Webhosting, Gameserver, Cloud-Storage und Domains, KVM-Konfigurator, Bestellstrecke und Kundenkonto."}, {"icon": "fa-gauge-high", "title": "Panel & Backend", "text": "Kunden- und Verwaltungs-Panel auf Basis von HostDesk: Abrechnung, Zahlungen und automatische Bereitstellung über Proxmox, Plesk und WISP."}, {"icon": "fa-server", "title": "Infrastruktur", "text": "KVM-Knoten auf Proxmox mit NVMe-Speicher, DDoS-Schutz und täglichen Backups – verteilt auf Deutschland und die Niederlande."}]',
  gallery    = '[{"src": "/assets/img/projects/spectrahost-start.webp", "alt": "Startseite von SpectraHost"}, {"src": "/assets/img/projects/spectrahost-produkte.webp", "alt": "Produktübersicht mit KVM-Konfigurator, Webhosting, Gameserver und Domains"}]'
WHERE slug = 'spectrahost';

UPDATE projects SET
  tagline    = 'Premium-FiveM-Ressourcen – vom eigenen Store bis zum fertigen Script.',
  role_label = 'Eigenes Projekt · Store, Integration & Scripts',
  stats      = '[{"value": "3", "label": "Frameworks: ESX, QBCore, Qbox"}, {"value": "DE / EN", "label": "zweisprachiger Store"}, {"value": "Tebex", "label": "Checkout & Zahlungen"}, {"value": "Sofort", "label": "Auslieferung über Cfx.re Keymaster"}]',
  services   = '[{"icon": "fa-store", "title": "Store-Website", "text": "Zweisprachiger Shop (DE/EN) mit Produktseiten, Filtern nach Framework, Warenkorb, Währungswahl, Docs und kostenlosen Scripts."}, {"icon": "fa-credit-card", "title": "Tebex-Integration", "text": "Checkout und Zahlungen laufen über Tebex; gekaufte Ressourcen werden automatisch über Cfx.re Keymaster ausgeliefert."}, {"icon": "fa-code", "title": "FiveM-Scripts", "text": "Eigene Ressourcen wie RAVEX HUD, Business-System, Multicharacter, Character Creator und Blackbox (3D-Replays für Reports)."}]',
  gallery    = '[{"src": "/assets/img/projects/ravex-studio-start.webp", "alt": "Startseite von RAVEX Studio"}, {"src": "/assets/img/projects/ravex-studio-scripts.webp", "alt": "Script-Übersicht mit Preisen und Framework-Angaben"}]'
WHERE slug = 'ravex-studio';

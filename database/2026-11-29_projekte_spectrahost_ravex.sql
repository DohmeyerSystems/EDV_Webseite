-- Projekte/Referenzen aktualisieren (Redesign "Navy & Gold")
-- 1) EldoriaCraft entfernen
-- 2) SpectraHost und RAVEX Studio anlegen (nur wenn der Slug noch nicht existiert)
-- Bilder liegen unter /assets/img/projects/, Zusatzinhalte in includes/project-showcases.php

DELETE FROM projects
 WHERE slug LIKE '%eldoria%' OR client LIKE '%Eldoria%' OR title LIKE '%Eldoria%';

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

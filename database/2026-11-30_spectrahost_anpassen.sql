-- SpectraHost-Eintrag an das neue Projekt-Layout anpassen
-- Hintergrund: In der Live-Datenbank existierte "spectrahost" bereits (Inhouse-Projekt,
-- langer Markdown-Text, kein Bild). Das erste Skript hat den Eintrag deshalb nicht neu
-- angelegt, sondern nur die Fallstudien-Felder gesetzt.
--
-- Dieses Skript:
--  * legt die Spalte `content` an (ausführlicher Projekttext),
--  * verschiebt den bisherigen langen Text dorthin (nur wenn `content` noch leer ist),
--  * setzt kurzen Teaser, Titel, Projektname, Kategorie, Bild und Link.
-- Mehrfach ausführbar. Vorher Backup der Tabelle `projects` empfohlen.
--
-- MySQL 8 statt MariaDB: die ALTER-Zeile weglassen und vorher einmal
-- Admin -> Portfolio öffnen (legt die Spalte automatisch an).

ALTER TABLE projects ADD COLUMN IF NOT EXISTS content LONGTEXT NULL;

UPDATE projects SET
  content        = CASE
                     WHEN (content IS NULL OR content = '') AND CHAR_LENGTH(description) > 320
                     THEN description
                     ELSE content
                   END,
  title          = 'Hosting-Plattform von der Infrastruktur bis zum Kundenkonto',
  client         = 'SpectraHost',
  description    = 'SpectraHost ist unsere eigene Hosting-Marke: KVM-Server, Webhosting, Gameserver, Cloud-Storage und Domains über ein Kundenkonto. Dohmeyer Systems hat die komplette Plattform umgesetzt – Website und Bestellstrecke, das Panel auf Basis von HostDesk und die Server-Infrastruktur in Deutschland und den Niederlanden.',
  category       = 'Hosting & Infrastruktur',
  status         = 'live',
  featured_image = '/assets/img/projects/spectrahost.webp',
  project_url    = 'https://spectrahost.de',
  is_featured    = 1,
  is_public      = 1,
  sort_order     = 1
WHERE slug = 'spectrahost';

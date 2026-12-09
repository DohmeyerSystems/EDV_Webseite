-- Projekt/Referenz EldoriaCraft wieder anlegen (Redesign "Navy & Gold")
-- EldoriaCraft ist ein eigener Minecraft-Städteserver von Dohmeyer Systems: eigenes Server-Plugin
-- (EldoriaCraft Core + Extensions) und eigene Website. Stand: in Entwicklung, Serverstart in Vorbereitung.
--
-- Mehrfach ausführbar: legt den Eintrag nur an, wenn der Slug fehlt, und setzt danach alle Inhalte.
-- Bilder liegen unter /assets/img/projects/eldoriacraft*.webp.
--
-- Voraussetzung: Spalten tagline, role_label, stats, services, gallery, content
-- (angelegt von 2026-11-29_projekte_spectrahost_ravex.sql bzw. 2026-11-30_spectrahost_anpassen.sql
-- oder automatisch beim Öffnen von Admin -> Portfolio).

INSERT INTO projects (title, slug, description, category, status, client, year, duration,
                      technologies, featured_image, project_url, github_url, demo_url,
                      is_featured, is_public, sort_order)
SELECT 'Minecraft-Städteserver mit eigenem Plugin und Website', 'eldoriacraft',
       'EldoriaCraft', 'Minecraft Plugin', 'in_progress', 'EldoriaCraft', 2026, 'laufend',
       '', NULL, NULL, NULL, NULL, 1, 1, 3
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM projects WHERE slug = 'eldoriacraft');

UPDATE projects SET
  title          = 'Minecraft-Städteserver mit eigenem Plugin und Website',
  client         = 'EldoriaCraft',
  description    = 'EldoriaCraft ist unser eigener Minecraft-Städteserver für Java und Bedrock: Spieler gründen Städte mit eigener Welt, kaufen Grundstücke, bauen Gebäude, verdienen in Berufen und handeln miteinander. Dohmeyer Systems entwickelt das komplette Server-Plugin – einen modularen Core mit nachladbaren Erweiterungen – sowie die Website mit Stadtverzeichnis, Rangliste und Shop.',
  category       = 'Minecraft Plugin',
  status         = 'in_progress',
  year           = 2026,
  duration       = 'laufend',
  technologies   = 'Java 25,Paper 26.2,MariaDB,HikariCP,Maven,Floodgate/Geyser,ItemsAdder/Nexo,PHP,SCSS,JavaScript',
  featured_image = '/assets/img/projects/eldoriacraft.webp',
  project_url    = 'https://eldoriacraft.de',
  github_url     = NULL,
  demo_url       = NULL,
  is_featured    = 1,
  is_public      = 1,
  sort_order     = 3,
  tagline        = 'Deine Stadt. Deine Wirtschaft. Deine Geschichte.',
  role_label     = 'Eigenes Projekt · Plugin-Entwicklung, Website & Betrieb',
  stats          = '[{"value": "Java & Bedrock", "label": "Crossplay über Geyser/Floodgate"}, {"value": "13", "label": "Stadtstufen mit wachsender Weltgrenze"}, {"value": "19", "label": "Module und Erweiterungen"}, {"value": "1", "label": "eigenes Plugin statt Plugin-Sammlung"}]',
  services       = '[{"icon": "fa-cubes", "title": "Core & Extensions", "text": "Eigenes Paper-Plugin mit Modulsystem, Datenbank-Migrationen, Befehlen, Nachrichten und Menüs; Erweiterungen lassen sich im laufenden Betrieb neu laden."}, {"icon": "fa-city", "title": "Städte & Wirtschaft", "text": "Stadtgründung mit eigener Welt, Grundstücke und Wohnungen, Stadtkasse und Stadtsteuer, Gebäude mit Stufen, Skill Tree, NPC-Bewohner mit Jobs, Berufe und Spieler-Shops."}, {"icon": "fa-window-maximize", "title": "Website & Community", "text": "Website mit Spielkonzept, Stadtverzeichnis, Rangliste, Saison-Pass und Shop; Anbindung an den Server über eine eigene Web-API."}]',
  gallery        = '[{"src": "/assets/img/projects/eldoriacraft-start.webp", "alt": "Startseite von EldoriaCraft mit Server-IP"}, {"src": "/assets/img/projects/eldoriacraft-staedte.webp", "alt": "Städte-Seite mit Stadtverzeichnis und Stadtmenü"}]',
  content        = '## Die Idee

EldoriaCraft ist ein deutscher Minecraft-Städteserver. Im Mittelpunkt stehen Städte, die Spieler selbst gründen und führen: Jede Stadt bekommt eine eigene Welt, eine Stadtkasse, Ränge mit Rechten und wächst über Stadtstufen – mit jeder Stufe wird die Weltgrenze größer.

## Das Spielsystem

Statt viele fremde Plugins zu kombinieren, entwickeln wir das Spielsystem als **ein eigenes Plugin**:

- **Core:** Modulsystem, Konfiguration, Datenbank mit Migrationen (MariaDB), Spielerprofile, Befehle, Nachrichten und Menüs
- **Städte & Grundstücke:** Gründung mit eigener Welt, Grundstücke mit Auswahlstab, Kauf, Miete und Grundsteuer, Wohnungen und Hotelzimmer
- **Wirtschaft:** eigene Währung, Stadtsteuer, Berufe mit Level und Lohn, Spieler-Shops und Marktplatz
- **Stadtausbau:** Gebäude mit Pflichtblöcken und Stufen, Skill Tree der Stadt, NPC-Bewohner, die einziehen, Miete zahlen und in Werkstätten arbeiten
- **Komfort & Moderation:** Teleports und Warps, Homes, HUD und Scoreboard, Moderationswerkzeuge
- **Crossplay:** Bedrock-Spieler bekommen eigene Formulare statt Truhenmenüs

## Website

Die Website erklärt das Spielkonzept und zeigt Städte, Rangliste, Saison-Pass und Shop. Sie ist in PHP ohne Framework mit SCSS und Vanilla JavaScript umgesetzt und wird über eine eigene Web-API mit dem Server verbunden (im Aufbau).

## Stand

Das Projekt ist in Entwicklung, der Serverstart ist in Vorbereitung.'
WHERE slug = 'eldoriacraft';

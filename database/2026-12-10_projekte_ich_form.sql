-- Projekttexte auf die Ich-Form umstellen (Dohmeyer Systems ist ein Einzelunternehmen, die Website spricht als Phil Dohmeyer)
--
-- Ersetzt nur die bekannten Sätze aus den Skripten vom 29.11., 30.11. und 07.12.2026. Texte, die im Admin unter
-- „Portfolio“ schon geändert wurden, bleiben, wie sie sind. Mehrfach ausführbar: ein zweiter Lauf findet nichts mehr.
-- Vorher Backup der Tabelle `projects` empfohlen.
--
-- Die letzte Abfrage listet Projekte, in denen danach noch „wir“, „uns“ oder „unser…“ steht. Die bitte im Admin
-- von Hand umschreiben (z. B. den alten, langen Text von SpectraHost im Feld `content`, der nicht aus diesen Skripten
-- stammt).

SET NAMES utf8mb4;

-- SpectraHost
UPDATE projects SET
  description = REPLACE(REPLACE(description,
    'SpectraHost ist unsere eigene Hosting-Marke:', 'SpectraHost ist meine eigene Hosting-Marke:'),
    'Dohmeyer Systems hat die komplette Plattform umgesetzt', 'Ich habe die komplette Plattform umgesetzt')
WHERE slug = 'spectrahost';

-- RAVEX Studio
UPDATE projects SET
  description = REPLACE(REPLACE(REPLACE(description,
    'RAVEX Studio ist unser Label', 'RAVEX Studio ist mein Label'),
    'Wir haben den zweisprachigen Store', 'Ich habe den zweisprachigen Store'),
    'und entwickeln die Scripts selbst', 'und entwickle die Scripts selbst')
WHERE slug = 'ravex-studio';

-- EldoriaCraft
UPDATE projects SET
  description = REPLACE(REPLACE(description,
    'EldoriaCraft ist unser eigener Minecraft-Städteserver', 'EldoriaCraft ist mein eigener Minecraft-Städteserver'),
    'Dohmeyer Systems entwickelt das komplette Server-Plugin', 'Ich entwickle das komplette Server-Plugin'),
  content = REPLACE(content,
    'entwickeln wir das Spielsystem als', 'entwickle ich das Spielsystem als')
WHERE slug = 'eldoriacraft';

-- Prüfung: wo steht noch die Wir-Form?
SELECT slug,
       description REGEXP '\\b(wir|uns|unser[a-z]*)\\b' AS wir_im_teaser,
       COALESCE(content, '') REGEXP '\\b(wir|uns|unser[a-z]*)\\b' AS wir_im_text,
       COALESCE(tagline, '') REGEXP '\\b(wir|uns|unser[a-z]*)\\b' AS wir_im_untertitel
FROM projects
WHERE description REGEXP '\\b(wir|uns|unser[a-z]*)\\b'
   OR COALESCE(content, '') REGEXP '\\b(wir|uns|unser[a-z]*)\\b'
   OR COALESCE(tagline, '') REGEXP '\\b(wir|uns|unser[a-z]*)\\b';

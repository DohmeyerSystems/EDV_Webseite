# Wartungsvertrag online unterschreiben (DocuSeal)

Den Wartungsvertrag füllen Anbieter und Kunde im Browser aus und unterschreiben ihn dort. Das läuft über
[DocuSeal](https://github.com/docusealco/docuseal) (Open Source, AGPLv3) auf dem eigenen Server. Alle Daten
bleiben auf diesem Server, es ist kein Drittanbieter beteiligt. Geprüft mit DocuSeal 3.4.4 (freie Ausgabe).

| Datei | Zweck |
| --- | --- |
| `wartungsvertrag.pdf` | Der Vertrag mit Leistungsschein (Anlage 1), AVV (Anlage 2) und Wartungsbedingungen (Anlage 3). Diese Datei wird in DocuSeal hochgeladen. |
| `felder.json` | 60 Felder mit Name, Typ, Rolle, Pflicht und Position |
| `vorlage-einrichten.php` | Setzt die Rollen und Felder in einer hochgeladenen Vorlage über die API |
| `felder-erkennen.py` | Erzeugt `felder.json` neu, wenn sich das PDF ändert |
| `compose.yml` | Docker Compose für vweb01 (Port 127.0.0.1:3001, Daten in `./data`) |

## Ablauf

1. **Dohmeyer Systems** füllt zuerst den Leistungsschein aus: Paket, Vertragsbeginn, betreute Systeme,
   Preise, Zahlungsweise und Abweichungen. Danach unterschreibt Dohmeyer Systems.
2. DocuSeal schickt dem **Kunden** dann eine E-Mail mit einem Link. Der Kunde trägt ein:
   - Firma, Anschrift, Vertreter und USt-IdNr.;
   - die Ansprechpartner;
   - die Angaben zur AVV (Zweck, Datenarten, betroffene Personen, Art. 9);
   - Ort und Datum.

   Danach unterschreibt er einmal. Diese Unterschrift steht im Vertrag und in der AVV.
3. Beide Seiten erhalten das fertige PDF mit Prüfprotokoll. Es zeigt, wer wann geöffnet, ausgefüllt und
   unterschrieben hat, mit IP-Adresse. DocuSeal versiegelt das PDF mit einer digitalen Signatur, damit
   nachträgliche Änderungen auffallen.

**Rechtliches (keine Rechtsberatung):**
- Für den Wartungsvertrag schreibt das Gesetz keine Form vor. Eine einfache elektronische Signatur reicht.
- Die AVV darf nach Art. 28 Abs. 9 DSGVO elektronisch geschlossen werden.

## Installation auf vweb01 (Plesk mit Docker)

Wie Haben: DocuSeal läuft mit Docker Compose unter `/opt/docuseal` und ist nur auf `127.0.0.1` erreichbar. HTTPS
und das Zertifikat macht Plesk, sein nginx leitet die Subdomain weiter. Haben belegt Port 3000, DocuSeal nimmt
3001. Ist der Port schon vergeben (`ss -tlnp | grep 3001`), in `compose.yml` eine andere linke Zahl wählen und
dieselbe in der Proxy-Regel.

1. **Subdomain und Zertifikat:** In Plesk die Subdomain `sign.dohmeyer-systems.de` anlegen. Dazu einen A-Eintrag
   auf die IP von vweb01 setzen. Ein Let's-Encrypt-Zertifikat ausstellen und unter „Hosting-Einstellungen“ die
   301-Weiterleitung auf HTTPS einschalten.
2. **DocuSeal starten** (als `root`):

   ```bash
   mkdir -p /opt/docuseal/data && cd /opt/docuseal
   ```

   `tools/docuseal/compose.yml` aus dem Repo nach `/opt/docuseal/compose.yml` kopieren, dann:

   ```bash
   docker compose up -d && docker compose logs -f app
   ```

   Warten bis `Listening on`. `ss -tlnp | grep 3001` muss `127.0.0.1:3001` zeigen, nicht `0.0.0.0`.
3. **nginx in Plesk:** Bei der Subdomain unter „Einstellungen für Apache & nginx“:
   - den Proxymodus ausschalten;
   - „Maximale Größe einer Client-Anforderung“ auf `25m` setzen;
   - in „Zusätzliche nginx-Anweisungen“ eintragen:

     ```nginx
     add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
     add_header X-Content-Type-Options nosniff always;
     add_header Referrer-Policy same-origin always;
     ```
4. **Proxy-Regel:** „Websites & Domains“ → `sign.dohmeyer-systems.de` → „Docker-Proxy-Regeln“ → Container
   `docuseal-app-1`, Port `3001`.
   Prüfen mit `curl -sI https://sign.dohmeyer-systems.de/ | head -3`. Erwartet ist `200` oder eine
   Weiterleitung auf `/sign_in` oder `/setup`. Zeigt der Browser „zu viele Weiterleitungen“, gibt die
   Proxy-Regel nicht weiter, dass die Anfrage über HTTPS kam, und `FORCE_SSL` leitet endlos um. Dann die
   Proxy-Regel löschen und stattdessen in „Zusätzliche nginx-Anweisungen“ ergänzen:

   ```nginx
   location / {
       proxy_pass http://127.0.0.1:3001;
       proxy_set_header Host $host;
       proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
       proxy_set_header X-Forwarded-Proto https;
   }
   ```
5. **Konto anlegen:** `https://sign.dohmeyer-systems.de` sofort öffnen und das Administratorkonto anlegen. Das
   erste Konto, das sich dort anlegt, wird Administrator.

Die Container verwaltet Compose, nicht Plesk. Wie bei Haben in der Docker-Oberfläche von Plesk nichts mit „OK“
oder „Übernehmen“ bestätigen: Plesk legt den Container sonst nach eigenen Werten neu an.

Startet der Container mit einem Fehler zu Schreibrechten in `/data`, gehört `data/` dem falschen Benutzer.
Welchen Benutzer das Image nutzt, zeigt `docker run --rm --entrypoint id docuseal/docuseal:3.4.4`. Danach
`chown -R <uid>:<gid> /opt/docuseal/data` ausführen. Lokal lief der Test ohne diesen Schritt.

## Einrichtung in DocuSeal

1. **E-Mail** (`/settings/email`): den eigenen Mailserver eintragen, mit einem Postfach wie
   `vertrag@dohmeyer-systems.de`, Port 587, STARTTLS. Als Host den Namen des Mailservers angeben, nicht
   `localhost`: Im Container zeigt `localhost` auf den Container selbst. Danach eine Testmail schicken.
2. **Konto** (`/settings/account`): Firmenname „Dohmeyer Systems“, Sprache Deutsch. Im Profil die
   Zwei-Faktor-Anmeldung für das Administratorkonto einschalten, denn das Konto sieht alle Verträge.
3. **Vorlage hochladen:** „Neue Vorlage“ → `wartungsvertrag.pdf` hochladen, keine Felder setzen. Die Zahl
   in der Adresse (`/templates/<ID>/edit`) ist die Vorlagen-ID.
4. **API-Schlüssel** unter `/settings/api` kopieren und die Felder setzen:

   ```bash
   DOCUSEAL_TOKEN='…' php tools/docuseal/vorlage-einrichten.php https://sign.dohmeyer-systems.de <Vorlagen-ID>
   ```

   Das Skript prüft, ob in der Vorlage genau dieses PDF liegt. Es legt die Rollen „Dohmeyer Systems“ und
   „Kunde“ an und setzt alle Felder. Es darf wiederholt laufen.
5. Die Vorlage im Editor ansehen. Rot sind die Felder von Dohmeyer Systems, blau die des Kunden.

## Anbindung an die Website

Die Website legt Wartungsverträge selbst in DocuSeal an, hält ihren Stand und legt das unterschriebene PDF mit
Prüfprotokoll ab (`includes/contract-documents.php`).

**Wann ein Vertrag entsteht**
- **Buchung von Wartung Basis oder Plus als Unternehmen:** Bei der Buchung wählt der Kunde „Privatperson“ oder
  „Unternehmen, Verein oder Behörde“. Unternehmen geben Firma, Adresse der Website und, falls vorhanden, die
  USt-IdNr. an. Nach der ersten Zahlung legt die Website den Vertrag an. Privatpersonen buchen wie bisher ohne
  Vertrag.
- **Von Hand** unter `/admin/vertraege` → „Vertrag senden“: für Bestandskunden, Softwarepflege, weitere Wartung
  oder Abweichungen von Teil B. Dort stehen auch Wartungsabos ohne Vertrag mit „Vertrag vorbereiten“.

**Wer zuerst unterschreibt**
- Ein **Standardpaket** (Basis oder Plus, keine weiteren Leistungen, keine Abweichungen) unterschreibt die
  Website für Sie mit der Bilddatei aus `DOCUSEAL_PROVIDER_SIGNATURE`. Die Einladung geht sofort an den Kunden.
- **Alles andere**, oder wenn keine Bilddatei hinterlegt ist: DocuSeal schickt den Vertrag zuerst an
  `DOCUSEAL_PROVIDER_EMAIL`. Ihre Felder sind schon ausgefüllt; Sie prüfen, unterschreiben, dann geht er an den
  Kunden.

**Ihre Felder im Leistungsschein** füllt die Website aus: Paket, Vertragsbeginn (Tag der Buchung), die Website
als System 1, Monatspauschale netto, Stundenkontingent (Plus 1, Basis 0), Stundensatz netto aus
`QUOTE_HOURLY_RATE`, Zahlungsweise „Stripe“ und Ihre Telefonnummer. Firma, Anschrift, USt-IdNr. und
Ansprechpartner sind aus dem Kundenkonto vorbelegt; der Kunde kann sie ändern und ergänzt die AVV-Angaben.

**Danach**
- Der Kunde sieht den Vertrag im Kundenbereich unter „Verträge“: einen Hinweis mit „Vertrag unterschreiben“ und
  unter „Vertragsunterlagen“ den Stand. Nach der Unterschrift lädt er dort PDF und Prüfprotokoll herunter.
- Die Website legt beide Dateien in `uploads/contracts/<Konto>/` ab (für Besucher gesperrt) und merkt sich die
  SHA-256-Prüfsumme des PDFs. Sie bekommen eine Mail; erst dann mit der Arbeit beginnen, denn vorher gibt es
  keine AVV.
- `cron/contract-reminders.php` erinnert den Kunden nach 3 und 7 Tagen, meldet sich nach 14 Tagen bei Ihnen und
  löscht nicht unterschriebene Verträge nach 6 Monaten, auch in DocuSeal.

### Einrichten

1. In die `.env` im Hauptverzeichnis der Website eintragen (Vorlage: `.env.example`; die Website liest nur `.env`):

   | Wert | Bedeutung |
   | --- | --- |
   | `DOCUSEAL_URL` | `https://sign.dohmeyer-systems.de` |
   | `DOCUSEAL_API_TOKEN` | API-Schlüssel aus `/settings/api` |
   | `DOCUSEAL_TEMPLATE_ID` | ID der Vorlage aus `vorlage-einrichten.php` |
   | `DOCUSEAL_WEBHOOK_SECRET` | beliebige lange Zeichenfolge, z. B. `openssl rand -hex 24` |
   | `DOCUSEAL_PROVIDER_EMAIL` | Ihre Adresse für Verträge, die Sie selbst unterschreiben (leer: `ADMIN_EMAIL`) |
   | `DOCUSEAL_PROVIDER_SIGNATURE` | Pfad zu Ihrer Unterschrift als PNG, außerhalb des Webverzeichnisses, z. B. `/var/www/vhosts/…/private/unterschrift.png`; leer: Sie unterschreiben jeden Vertrag selbst |
   | `DOCUSEAL_PROVIDER_PHONE` | Telefonnummer für den Leistungsschein |
   | `QUOTE_HOURLY_RATE` | Stundensatz wie auf /services; ohne ihn legt die Website keinen Vertrag an |

2. In DocuSeal unter `/settings/webhooks` die Adresse `https://dohmeyer-systems.de/api/webhook/docuseal.php`
   eintragen, Ereignisse `form.viewed`, `form.completed`, `form.declined` und `submission.completed`. Als
   geheimen Header `X-Docuseal-Secret` mit dem Wert aus `DOCUSEAL_WEBHOOK_SECRET` hinzufügen.
3. Cron-Job anlegen:

   ```
   23 9 * * * php /var/www/vhosts/…/dohmeyer-systems.de/cron/contract-reminders.php
   ```

4. Unter `/admin/vertraege` prüfen, dass keine gelbe Warnung mehr steht, und einen Vertrag an ein eigenes
   Testkonto senden.

Die Website verlässt sich nicht auf den Inhalt der Webhooks: Sie nimmt daraus nur die Nummer und fragt den Stand
selbst bei DocuSeal ab. PDFs lädt sie nur von der Adresse in `DOCUSEAL_URL`.

## Wenn sich der Vertrag ändert

Die Feldpositionen gelten nur für genau dieses PDF. Nach jeder Änderung:

1. PDF neu erzeugen und hier als `wartungsvertrag.pdf` ablegen.
2. `python3 -I tools/docuseal/felder-erkennen.py tools/docuseal/wartungsvertrag.pdf tools/docuseal/felder.json`
   ausführen. Das braucht `pdfplumber`.
3. In DocuSeal eine neue Vorlage hochladen und das Skript mit ihrer ID ausführen. Laufende Verträge behalten
   die alte Fassung.

Das Skript erkennt Leerstellen an Tabellenzeilen, Unterstrichen und Kästchen. Es bricht ab, wenn es nicht
genau so viele Felder findet wie erwartet (`EXPECTED_FIELDS`), statt still eines wegzulassen. Kommt ein Feld
bewusst hinzu, die Zahl dort anpassen.

## Sicherung und Aufbewahrung

- `/opt/docuseal/data` in die Sicherung von vweb01 aufnehmen. Das Backup von Plesk erfasst `/opt` nicht.
- Unterschriebene Verträge sind Handelsbriefe. Sie müssen 6 Jahre aufbewahrt werden (§ 257 HGB,
  § 147 AO). Die Hetzner-Sicherungen löschen nach 30 Tagen. DocuSeal ist deshalb kein Archiv. Die Website legt
  jedes fertige PDF unter `uploads/contracts/` ab; diesen Ordner in die dauerhafte Sicherung aufnehmen. Verträge,
  die Sie direkt in DocuSeal versenden, von Hand ablegen.
- Updates: Die Änderungen von DocuSeal lesen und `/opt/docuseal/data` sichern. Dann in `compose.yml` die neue
  Version eintragen und in `/opt/docuseal` `docker compose pull && docker compose up -d` ausführen.

## Datenschutzerklärung

Der Abschnitt „Elektronische Unterschrift von Verträgen (DocuSeal)“ und die beiden Zeilen in der Tabelle der
Löschfristen stehen in `pages/legal/datenschutz.php`. Ändert sich etwas an DocuSeal (Server, Mailversand,
Fristen), dort mit anpassen.

Nicht unterschriebene Einladungen, die die Website angelegt hat, löscht `cron/contract-reminders.php` nach
6 Monaten (in DocuSeal über `DELETE /api/submissions/<id>`, das sie archiviert). Ob DocuSeal archivierte
Einreichungen wirklich entfernt oder nur ausblendet, beim ersten Mal prüfen. Einladungen, die Sie direkt in
DocuSeal verschickt haben, weiter einmal im Quartal unter „Einreichungen“ durchsehen.

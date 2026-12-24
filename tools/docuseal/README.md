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

## Vertrag schicken

In der Vorlage auf „Senden“ klicken. Bei „Dohmeyer Systems“ die eigene Adresse eintragen, bei „Kunde“ die
des Kunden, und die Reihenfolge beibehalten. Dann den eigenen Teil ausfüllen und unterschreiben. Erst
danach bekommt der Kunde seine E-Mail.

Über die API geht das genauso. So kann die Website es später bei einer Buchung mit Wartung selbst
anstoßen:

```bash
curl -X POST https://sign.dohmeyer-systems.de/api/submissions -H "X-Auth-Token: $DOCUSEAL_TOKEN" -H 'Content-Type: application/json' -d '{"template_id": 1, "order": "preserved", "submitters": [{"role": "Dohmeyer Systems", "email": "vertrieb@dohmeyer-systems.de", "values": {"Monatspauschale netto in Euro": "49,00"}}, {"role": "Kunde", "email": "kunde@example.com"}]}'
```

Bei `submission.completed` ruft DocuSeal einen Webhook auf (`/settings/webhooks`). Die Nachricht enthält
alle Werte und den Link zum unterschriebenen PDF. Damit kann die Website den Vertrag als unterschrieben
markieren und das PDF ablegen.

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
  § 147 AO). Die Hetzner-Sicherungen löschen nach 30 Tagen. DocuSeal ist deshalb kein Archiv: Jedes fertige
  PDF zusätzlich dauerhaft ablegen, von Hand oder per Webhook.
- Updates: Die Änderungen von DocuSeal lesen und `/opt/docuseal/data` sichern. Dann in `compose.yml` die neue
  Version eintragen und in `/opt/docuseal` `docker compose pull && docker compose up -d` ausführen.

## Datenschutzerklärung (erst einfügen, wenn DocuSeal läuft)

Abschnitt für `pages/legal/datenschutz.php`:

> **Elektronische Unterschrift von Verträgen**
>
> Wartungsverträge und Verträge zur Auftragsverarbeitung können Sie bei mir online ausfüllen und
> unterschreiben. Dafür nutze ich die Open-Source-Software DocuSeal. Sie läuft auf meinem eigenen Server im
> Rechenzentrum der SkyLink Data Center in Eygelshoven (Niederlande). Ein weiterer Anbieter ist nicht
> beteiligt.
>
> Verarbeitet werden:
> - Ihr Name und Ihre E-Mail-Adresse;
> - die Angaben, die Sie im Vertrag eintragen;
> - Ihre Unterschrift als Bild;
> - ein Prüfprotokoll mit IP-Adresse, Browserkennung und den Zeitpunkten, zu denen Sie den Vertrag
>   geöffnet, ausgefüllt und unterschrieben haben.
>
> Die Einladung und das fertige Dokument verschicke ich über meinen eigenen Mailserver.
>
> Rechtsgrundlagen sind:
> - Art. 6 Abs. 1 lit. b DSGVO (Abschluss des Vertrags);
> - Art. 6 Abs. 1 lit. c DSGVO (Aufbewahrungspflicht);
> - Art. 6 Abs. 1 lit. f DSGVO: Mein berechtigtes Interesse ist, den Vertragsschluss nachweisen zu können.
>
> Unterschriebene Verträge und ihr Prüfprotokoll bewahre ich 6 Jahre nach Ende des Jahres auf, in dem der
> Vertrag endet (§ 257 HGB, § 147 AO). Nicht unterschriebene Einladungen lösche ich nach 6 Monaten.

Dazu in der Tabelle der Löschfristen eine Zeile ergänzen: „Elektronisch unterschriebene Verträge mit
Prüfprotokoll: 6 Jahre nach Vertragsende; nicht unterschriebene Einladungen: 6 Monate“.

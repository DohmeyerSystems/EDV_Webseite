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

Zuerst prüfen: Läuft auf vweb01 Docker? Unter Plesk heißt das: Gibt es die Erweiterung „Docker“? Auf
manchen virtuellen Servern lässt der Anbieter Docker nicht zu. Dann braucht DocuSeal einen anderen Server.

1. **Subdomain** `sign.dohmeyer-systems.de` in Plesk anlegen. Einen A-Eintrag auf die IP von vweb01 setzen.
   Ein Let's-Encrypt-Zertifikat ausstellen.
2. **Ordner für die Daten** anlegen, zum Beispiel `/var/lib/docuseal`. Darin liegen später die Datenbank
   (SQLite), die hochgeladenen PDFs und die unterschriebenen Verträge.
3. **Container starten:** Plesk → Docker → Image `docuseal/docuseal` mit einer festen Version (z. B.
   `3.4.4`, nicht `latest`), dann „Ausführen“ mit diesen Einstellungen:
   - Automatischer Start: an.
   - Port: manuell, Container-Port 3000 auf Host-Port 3000. Der Port darf von außen nicht erreichbar sein.
     Das prüfen Sie nach dem Start mit `ss -tlnp | grep 3000`: Dort muss `127.0.0.1:3000` stehen, nicht
     `0.0.0.0:3000`. Sonst blockiert ihn die Firewall.
   - Volume: Host `/var/lib/docuseal` auf Container `/data`.
   - Umgebungsvariablen: `HOST=sign.dohmeyer-systems.de` und `FORCE_SSL=true`.
4. **Weiterleitung:** Plesk → `sign.dohmeyer-systems.de` → Docker-Proxyregeln → Regel für die URL `/` auf
   den DocuSeal-Container, Port 3000.
5. `https://sign.dohmeyer-systems.de` öffnen und das Administratorkonto anlegen. Das erste Konto, das sich
   anmeldet, wird Administrator, also gleich nach dem Start erledigen.

Ohne die Docker-Erweiterung geht es auch mit der Kommandozeile:

```bash
docker run -d --name docuseal --restart unless-stopped -p 127.0.0.1:3000:3000 -v /var/lib/docuseal:/data -e HOST=sign.dohmeyer-systems.de -e FORCE_SSL=true docuseal/docuseal:3.4.4
```

Die Weiterleitung kommt dann in Plesk unter „Apache & nginx“ → „Zusätzliche nginx-Anweisungen“
(`proxy_pass http://127.0.0.1:3000;` mit den Headern `Host` und `X-Forwarded-Proto https`). Dieser Weg ist
nicht getestet. Plesk lässt `location /` nur zu, wenn der Proxymodus für die Domain aus ist.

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

- `/var/lib/docuseal` in die Sicherung von vweb01 aufnehmen.
- Unterschriebene Verträge sind Handelsbriefe. Sie müssen 6 Jahre aufbewahrt werden (§ 257 HGB,
  § 147 AO). Die Hetzner-Sicherungen löschen nach 30 Tagen. DocuSeal ist deshalb kein Archiv: Jedes fertige
  PDF zusätzlich dauerhaft ablegen, von Hand oder per Webhook.
- Updates: im Image-Tag die neue Version eintragen, vorher die Änderungen von DocuSeal lesen und
  `/var/lib/docuseal` sichern.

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

# Dohmeyer Systems – Website & Kundenportal

PHP-Webanwendung von **Dohmeyer Systems** (dohmeyer-systems.de): öffentliche Firmenwebsite plus Kundenportal, Admin-Backend und Projektmanagement für Softwareentwicklung, Hosting-Produkte, Domains und Lizenzen.

> Quelle: Inhalt von `Dohmeyer-Systems.zip` (Server-Export, letzte Änderungen Juli/Nov. 2026), entpackt ins Repository-Root.

---

## Funktionsumfang

| Bereich | Beschreibung | Wichtige Dateien |
|---|---|---|
| **Website** | Landingpage, Services, Projekt-Portfolio, Jobs, Rechtstexte (Impressum, Datenschutz, AGB, Widerruf) | `pages/landing.php`, `pages/services.php`, `pages/projekte.php`, `pages/jobs.php`, `pages/legal/` |
| **Accounts** | Registrierung, E-Mail-Verifizierung, Login, Passwort-Reset, 2FA, Security-Log, Cloudflare Turnstile | `pages/login.php`, `includes/TwoFactorAuth*.php`, `includes/SecurityLogger.php` |
| **Bestellungen & Projekte** | Service-Bestellung, Angebote (Annahme per Link), Projektstatus, Nachrichten, Dateiversionen | `pages/order.php`, `pages/accept-quote.php`, `includes/ProjectManager.php` |
| **Zahlungen & Rechnungen** | Mollie-Zahlungen inkl. Webhooks; Angebote und Rechnungen (Nummer, PDF, E-Rechnung) aus der Buchhaltung **Haben**, Mollie-Umsätze für deren Bankabgleich | `includes/mollie.php`, `includes/HabenService.php`, `includes/haben.php`, `api/webhook/`, `api/haben-pdf.php` |
| **Domains** | Domainsuche, -bestellung und -verwaltung über Skrime | `includes/SkrimeService.php`, `pages/domains.php`, `api/domain-*.php` |
| **Webspace** | Webspace-Abos inkl. Reselling, Provisionierung über Plesk | `includes/PleskService.php`, `pages/webspace.php`, `pages/reselling/` |
| **Discord-Bot-Hosting** | Bot-Server bestellen/verwalten, Provisionierung über Pterodactyl, Planwechsel | `includes/PterodactylService.php`, `includes/DiscordService.php`, `pages/dashboard/discord-bot-*.php` |
| **HostDesk & Lizenzen** | Produktseite HostDesk, Lizenzverwaltung mit RSA-signierten Lizenzen, Abo-Abrechnung | `pages/hostdesk.php`, `includes/LicenseService.php`, `includes/LicenseCrypto.php`, `client/dohmeyer-license.php` |
| **Support** | Ticketsystem mit Anhängen (auch ohne Login per Ticket-Lookup) | `pages/ticket.php`, `pages/admin/tickets.php`, `api/tickets.php` |
| **Statusseite** | Service-Monitoring, Incidents, Wartungen, Badges, öffentliche API-Doku | `includes/StatusService.php`, `pages/status/`, `pages/admin/status/` |
| **Admin** | Benutzer, Bestellungen, Rechnungen, Angebote, Services, Portfolio, Jobs, Banner, E-Mail-Einstellungen, Mollie-Monitor | `pages/admin/`, `templates/admin-layout.php` |
| **Mehrsprachigkeit** | Deutsch / Englisch | `includes/language.php`, `lang/` |

### Rollen

`user` (Kunde), `project_manager` (Bereich `/pm`), `admin` (Bereich `/admin`). Prüfung über `requireAuth()` / `requireRole()` in `index.php`.

---

## Technik

- **PHP ≥ 8.0** (geprüft: alle Dateien syntaxfehlerfrei mit `php -l` unter PHP 8.3), ohne Framework, ohne Composer
- **MySQL/MariaDB** über PDO (`config/database.php`, Singleton `Database`)
- **Apache** mit `mod_rewrite` – `.htaccess` leitet alle Anfragen auf `index.php`
- PHP-Erweiterungen: `pdo_mysql`, `curl`, `openssl`, `mbstring`
- Mitgeliefert: PHPMailer (`includes/PHPMailer/`)
- Frontend: serverseitig gerenderte Templates (`templates/`), eigenes CSS/JS in `assets/`

### Routing

```
Request ─▶ .htaccess ─▶ index.php
                         ├─ /api/*  ─▶ api/router.php  (JSON-API: auth, orders, payments, tickets, status, licenses …)
                         └─ sonst   ─▶ switch($route) ─▶ pages/*.php
```

Einzelne Endpunkte unter `api/*.php` und `api/webhook/*.php` werden direkt aufgerufen (Ausnahme in `.htaccess`).

---

## Verzeichnisstruktur

```
.
├── index.php            # Front-Controller / Web-Router
├── .htaccess            # Rewrite-Regeln
├── api/                 # JSON-API, Webhooks (Mollie, HostDesk, Webspace, Discord-Bot), Admin-API
├── assets/              # CSS, JS, Bilder, Screenshots
├── client/              # License-Client zum Einbinden in Kundenprojekte
├── config/              # config.php, database.php, Lizenz-Public-Key, *.example.json
├── cron/                # Abrechnungs-, Status- und Wartungsjobs
├── database/            # SQL-Migrationen (nur Teil-Schema, siehe „Bekannte Lücken“)
├── includes/            # Services (Mollie, Haben, Plesk, Pterodactyl, Skrime, E-Mail …) und functions.php
├── lang/                # Übersetzungen de/en (+ Ergänzungsdateien *_discord, *_webspace)
├── pages/               # Seiten: öffentlich, dashboard/, admin/, pm/, status/, payment/, legal/
├── scripts/             # Einmalige Migrations-/Backfill-Skripte
├── templates/           # Layouts (öffentlich, Dashboard, Admin, PM, Status)
├── tests/haben/         # Tests der Haben-Anbindung (php tests/haben/run.php)
├── uploads/             # Laufzeit-Uploads (nicht im Git)
└── cache/               # Laufzeit-Cache (nicht im Git)
```

---

## Installation

1. **Webserver**: Apache mit `mod_rewrite`, DocumentRoot = Projekt-Root.
2. **Konfiguration**
   ```bash
   cp .env.example .env
   ```
   Werte in `.env` eintragen. Optional zusätzlich:
   ```bash
   cp config/smtp-config.example.json config/smtp-config.json
   ```
   ```bash
   cp config/plesk-config.example.json config/plesk-config.json
   ```
   (Die JSON-Dateien werden auch vom Admin-Panel geschrieben und haben Vorrang vor `.env`.)
3. **Lizenzschlüssel**: `config/license_private.pem` / `config/license_public.pem` (RSA). Der private Schlüssel ist nicht im Repo und muss vom Produktivserver übernommen werden – ein neues Schlüsselpaar macht alle bestehenden Lizenzen ungültig.
4. **Datenbank**: Schema anlegen (siehe „Bekannte Lücken“), danach `database/project-management-system.sql` ausführen. Mehrere Tabellen (`licenses`, `support_tickets`, `webspace_subscriptions`, `hostdesk_*`, `site_banners` …) legt der Code per `CREATE TABLE IF NOT EXISTS` selbst an.
5. **Buchhaltung (Haben)** anbinden, siehe [Buchhaltung](#buchhaltung-haben), und einmal die Migration ausführen:
   ```bash
   php scripts/run-haben-migration.php
   ```
6. **Schreibrechte** für `uploads/` und `cache/`.
7. **Cronjobs** einrichten:

| Skript | Intervall | Zweck |
|---|---|---|
| `cron/mollie-status-checker.php` | jede Minute | offene Mollie-Zahlungen abgleichen |
| `cron/status-health-checks.php` | alle 5 Minuten | Health-Checks der Statusseite |
| `cron/process-plan-downgrades.php` | täglich 02:00 | geplante Plan-Downgrades ausführen |
| `cron/hostdesk-billing.php` | täglich 08:00 | HostDesk-Abos abrechnen |
| `cron/license-subscription-billing.php` | täglich | Lizenz-Abos abrechnen (1 Rechnung pro Monat) |
| `cron/suspend-overdue-servers.php` | täglich | überfällige Discord-Bot-Server sperren |
| `cron/haben-mollie-sync.php` | täglich, z. B. 06:15 | Mollie-Umsätze (Zahlungen, Gebühren, Auszahlungen) bis gestern an Haben liefern |

```bash
* * * * * php /pfad/zum/projekt/cron/mollie-status-checker.php
```

---

## Externe Dienste

| Dienst | Zweck | Konfiguration |
|---|---|---|
| Mollie | Zahlungen, wiederkehrende Abbuchungen | `MOLLIE_API_KEY` |
| Haben (eigene Buchhaltung) | Kontakte, Angebote, Rechnungen, Bankabgleich | `HABEN_API_URL`, `HABEN_API_TOKEN`, `HABEN_TAX_RATE` |
| Mollie Balances API | Saldo-Bewegungen für den Bankabgleich | `MOLLIE_BALANCE_TOKEN`, `HABEN_MOLLIE_ACCOUNT_ID` |
| Skrime | Domains | `SKRIME_API_KEY` |
| Plesk | Webspace-Provisionierung | `PLESK_*` bzw. `config/plesk-config.json` |
| Pterodactyl | Discord-Bot-Server | `PTERODACTYL_*` |
| Discord | Admin-Benachrichtigungen per Webhook | `DISCORD_WEBHOOK_URL` |
| SMTP (Office 365) | E-Mail-Versand | `SMTP_*` bzw. `config/smtp-config.json` |
| Cloudflare Turnstile | Bot-Schutz Login/Registrierung | `TURNSTILE_*` |
| GitHub | Plugin-Downloads | `GITHUB_API_TOKEN` |

---

## Buchhaltung (Haben)

Lexware Office ist vollständig ersetzt durch **Haben**, die eigene Buchhaltung aus [DohmeyerSystems/Buchhaltung](https://github.com/DohmeyerSystems/Buchhaltung) (Fork von Haben, Open Source, AGPL-3.0). Haben läuft als eigene Anwendung, z. B. unter `haben.dohmeyer-systems.de` (Docker, Anleitung für Plesk dort in `docs/plesk.md`). Die Website spricht nur über die REST-API `/api/v1` mit ihr, Code wird nicht geteilt.

> [!IMPORTANT]
> Die Website braucht die Angebots-Endpunkte aus dem Fork-Branch `angebote-abschliessen-api` (`POST /angebote/{id}/festschreiben`, `GET /angebote/{id}/pdf`, `POST /angebote/{id}/entscheidung`, `POST /angebote/{id}/rechnung`). Erst nach dessen Merge und Deployment funktionieren Angebote.

### Einrichtung

1. In Haben die **Firmendaten** vollständig pflegen (sonst lässt sich nichts festschreiben), Kleinunternehmer ja/nein wie bisher.
2. **Einstellungen → KI-Assistenten und API**: Zugang einschalten, Token „Website“ mit den Rechten `kontakte:schreiben`, `rechnungen:festschreiben`, `angebote:festschreiben`, `bank:importieren`; den Haken bei MCP entfernen.
3. In `.env`: `HABEN_API_URL=https://haben.…/api/v1`, `HABEN_API_TOKEN=hb_…`, `HABEN_TAX_RATE=0` (Kleinunternehmer) bzw. `1900`.
4. **Mollie im Bankabgleich**: In Haben unter **Bank** ein Zahlungsdienstleister-Konto „Mollie“ (Anbieter „sonstige“) anlegen, dort **Externe Quelle hinzufügen** mit Anbieter `mollie` und einer Kennung, z. B. der Mollie-Organisations-ID. Diese Kennung als `HABEN_MOLLIE_ACCOUNT_ID` eintragen, dazu `MOLLIE_BALANCE_TOKEN` (Mollie-Organisations-Token mit `balances.read`; die Balances API nimmt keinen API-Key). Erster Lauf als Probe: `php cron/haben-mollie-sync.php --dry-run`.
5. `php scripts/run-haben-migration.php` (legt die Spalten `haben_*` an; `--dry-run` zeigt sie nur).

### Was wohin geht

| Vorgang | Haben |
| --- | --- |
| Erster Beleg eines Kunden | Kontakt anlegen bzw. per E-Mail finden (`users.haben_contact_id`); erst dann, weil Kontakte in Haben versioniert sind und sich nicht löschen lassen. Profiländerungen gehen danach mit. |
| Admin erstellt Angebot (`/admin/quotes`) | Angebot anlegen und festschreiben; das PDF geht per E-Mail an den Kunden (`orders.haben_quote_id`) |
| Kunde nimmt Angebot an / lehnt ab | Rechnung aus dem Angebot und festschreiben (`orders.haben_invoice_id`) bzw. Absage am Angebot vermerken |
| Discord-Bot, Webspace, HostDesk nach Mollie-Zahlung | Rechnung mit „bereits bezahlt“ (Mollie), externe Referenz `mollie-<Payment-ID>`: ein wiederholter Webhook erzeugt keine zweite Rechnung |
| Lizenz-Abo (Cron) | Rechnung je Lizenz und Monat, Referenz `license-<id>-<JJJJ-MM>` |
| Manuelle Rechnung (`/admin/invoices`) | Rechnung anlegen und festschreiben |
| Kunde bezahlt offene Rechnung online | Mollie-Zahlung über den offenen Betrag; in Haben kommt sie über den Bankabgleich an |
| PDFs im Kundenportal | `/api/haben-pdf.php` lädt das beim Festschreiben gespeicherte PDF, nur für eigene Belege (Admins alle) |

Kann Haben eine Rechnung nicht festschreiben (Kundenanschrift fehlt, Kleinunternehmergrenze zu bestätigen, Firmendaten unvollständig), bleibt sie dort als **Entwurf**; der Admin bekommt einen Hinweis im Log und per Discord. Nach dem Ergänzen in Haben festschreiben; ein erneuter Aufruf mit derselben Referenz schreibt ebenfalls fest.

**Altbestand:** Rechnungen aus Lexware bleiben nur als lokale Datensätze (`lexware_*`-Spalten) sichtbar, ohne PDF. Für die Bücher übernimmt Haben die Lexware-Daten mit seinem Import (Doku im Buchhaltungs-Repo: `docs/lexoffice.md`).

### Tests

```bash
php tests/haben/run.php
```

Ohne Netz prüft das Umrechnung, Statuslogik und die Mollie-Lieferung. Mit `HABEN_E2E_URL`, `HABEN_E2E_TOKEN` (und `HABEN_E2E_MOLLIE_ACCOUNT`) laufen zusätzlich die echten Abläufe gegen eine **Test-Instanz** von Haben, nie gegen die echte Buchhaltung: Der Test schreibt Rechnungen fest.

## Nicht im Repository

Per `.gitignore` ausgeschlossen (liegen weiterhin in `Dohmeyer-Systems.zip` bzw. auf dem Server):

- `.env`, `.env.php` – Zugangsdaten
- `config/smtp-config.json`, `config/plesk-config.json`, `config/license_private.pem`
- `uploads/**` – Kundendateien, Ticket-Anhänge, `upload-debug.log`
- `cache/*`

---

## ⚠️ Bekannte Probleme & offene Punkte

**Sicherheit (hohe Priorität)**

1. **Hartcodierte Live-Zugangsdaten im Code**: `config/config.php` enthält als Fallback-Werte echte Schlüssel (Mollie live, GitHub-Token, Skrime, Pterodactyl Application + Client, Discord-Webhook, Turnstile-Secret, `CRON_SECRET`; auskommentiert auch Plesk), `config/database.php` und `api/webhook/mollie.php` das DB-Passwort, `test-token.php` einen sevDesk-Token. Empfehlung: alle betroffenen Schlüssel rotieren, Fallbacks durch `''` ersetzen und Werte nur noch über `.env` setzen.
2. **`.env.php` statt `.env`**: `config/config.php` liest nur `.env`. Die Datei `.env.php` wird nicht geladen – die Seite läuft daher vermutlich auf den hartcodierten Fallbacks. Zusätzlich hat `.env.php` kein `<?php`-Tag; ist sie im Webroot erreichbar, gibt PHP ihren Inhalt als Klartext aus.
3. **Direkt abrufbare sensible Dateien**: `.htaccess` liefert existierende Dateien direkt aus. Ohne zusätzliche Serverregeln sind u. a. `config/*.json`, `config/license_private.pem`, `uploads/…` und `uploads/upload-debug.log` per URL abrufbar. Empfehlung: `Require all denied` für `config/`, `cron/`, `scripts/`, `database/`, `includes/`, `cache/` sowie für Dateien in `uploads/` (Auslieferung nur über `api/download*.php`).
4. **Debug-/Testskripte im Webroot**: `debug-query.php` (gibt Benutzerdaten ohne Login-Prüfung aus), `debug-discord-bots.php`, `test-token.php`, `test_existing_sevdesk_order.php`. Empfehlung: vom Produktivserver entfernen.

**Funktional**

5. **Defekte Dateinamen**: `includes/BannerService.php#U200e` und `lang/de_webspace.php#U200e` – im Original-ZIP mit unsichtbarem Zeichen U+200E am Ende. Folge: die deutschen Webspace-Übersetzungen werden nicht geladen (`language.php` sucht `de_*.php`). `BannerService` ist zusätzlich in `includes/functions.php` definiert, dort also folgenlos.
6. **Unvollständiges DB-Schema**: Basistabellen (`users`, `orders`, `services`, `invoices` …) fehlen als SQL. Ein Dump vom Produktivserver (`mysqldump --no-data`) sollte nach `database/` übernommen werden.
7. **Altlasten**: sevDesk-Testskripte, `pages/legal/legals.zip`, `uploads/nova.zip`, leeres `attached_assets/`.

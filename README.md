# Dohmeyer Systems – Website & Kundenportal

PHP-Webanwendung von **Dohmeyer Systems** (dohmeyer-systems.de): öffentliche Firmenwebsite plus Kundenportal, Admin-Backend und Projektmanagement für Softwareentwicklung, Hosting-Produkte, Domains und Lizenzen.

> Quelle: Inhalt von `Dohmeyer-Systems.zip` (Server-Export, letzte Änderungen Juli/Nov. 2026), entpackt ins Repository-Root.

---

## Funktionsumfang

| Bereich | Beschreibung | Wichtige Dateien |
|---|---|---|
| **Website** | Landingpage, Services, Projekt-Portfolio, Jobs, Rechtstexte (Impressum, Datenschutz, AGB, Widerruf, Wartungsbedingungen) | `pages/landing.php`, `pages/services.php`, `pages/projekte.php`, `pages/jobs.php`, `pages/legal/` |
| **Accounts** | Registrierung, E-Mail-Verifizierung, Login, Passwort-Reset, 2FA, Security-Log, Cloudflare Turnstile | `pages/login.php`, `includes/TwoFactorAuth*.php`, `includes/SecurityLogger.php` |
| **Services** | Katalog in drei Bereichen (Webentwicklung & Software, Minecraft, Beratung & Audits) mit ab-, Fest-, Stunden- und Monatspreisen; Monats-Pakete direkt als Stripe-Abo buchbar | `includes/service-catalog.php`, `pages/services.php`, `pages/service-abo.php`, `pages/dashboard/abos.php` |
| **Bestellungen & Projekte** | Service-Anfrage, Angebote (Mail aus Haben, Annahme im Kundenbereich, Rechnung per Mail), Projektstatus, Nachrichten, Dateiversionen | `pages/order.php`, `pages/admin/quotes.php`, `pages/dashboard/orders.php`, `includes/quote-mail.php`, `includes/ProjectManager.php` |
| **Zahlungen & Rechnungen** | **Stripe**: Einmalzahlungen über Stripe Checkout, Abos über Stripe Billing; Angebote und Rechnungen (Nummer, PDF, E-Rechnung) aus der Buchhaltung **Haben** | `includes/StripeService.php`, `includes/payments.php`, `includes/subscriptions.php`, `api/webhook/stripe.php`, `includes/HabenService.php`, `api/haben-pdf.php` |
| **Webspace** | Webspace-Abos, Provisionierung über Plesk; Reselling läuft auf dohmeyer-reseller.de (`/reselling/webspace` leitet per 301 dorthin) | `includes/PleskService.php`, `pages/webspace.php` |
| **Domains** | Suche, Bestellung (neu oder Umzug mit Auth-Code), Freigabe durch den Admin vor der Zahlung, Jahresabo über Stripe, Registrierung bei Skrime nach der Zahlung, DNS, Nameserver und Auth-Code im Kundenbereich, Kündigung zum Ende des bezahlten Jahres | `includes/SkrimeService.php`, `includes/domains.php`, `includes/domain-lifecycle.php`, `pages/domains.php`, `pages/dashboard/domain-*.php`, `pages/admin/domains.php` |
| **Discord-Bot-Hosting** | Bot-Server bestellen/verwalten, Provisionierung über Pterodactyl, Planwechsel | `includes/PterodactylService.php`, `includes/DiscordService.php`, `pages/dashboard/discord-bot-*.php` |
| **HostDesk & Lizenzen** | Produktseite HostDesk mit zwei Paketen (HostDesk 30 €, HostDesk + Statusseite 45 €; Preise in `includes/products.php`), Lizenzverwaltung mit RSA-signierten Lizenzen, Abo-Abrechnung. Beim Paket mit Statusseite legt die Zahlung auch die Lizenz der Statusseite an. Bereitstellung und Kunden-Mails in `includes/hostdesk-provisioning.php`, automatische Bereitstellung auf Plesk in `includes/hostdesk-instance.php` | `pages/hostdesk.php`, `includes/hostdesk-provisioning.php`, `includes/hostdesk-instance.php`, `includes/LicenseService.php`, `includes/LicenseCrypto.php`, `client/dohmeyer-license.php` |
| **Software-Lizenzen im Abo** | Statusseiten-Software als Monatsabo: Verkaufsseite `/statusseite` mit Bildern aus Beispieldaten und Link zur Live-Statusseite, Bestellung über Stripe, Schlüssel, Bindung und Download im Kundenbereich, Updates nur mit gültiger Lizenz, Sperre nach Ablauf | `pages/license-product.php`, `pages/license-products/` (Verkaufsteil je Produkt), `assets/img/statusseite/`, `includes/license-subscriptions.php`, `pages/dashboard/licenses.php`, `pages/admin/license-releases.php` |
| **Verträge & Kündigung** | Kundenbereich „Verträge“ mit allen Abos (Service, Lizenz, HostDesk, Webspace, Discord-Bot, Domain): Preis, Laufzeit, Ende, geltende Bedingungen. Kündigungsbutton nach § 312k BGB unter `/kuendigen` (Fußzeile „Verträge hier kündigen“, ohne Anmeldung): speichert die Erklärung, zeigt sie mit Eingangszeit zum Speichern, schickt sofort eine Eingangsbestätigung. Ohne Anmeldung schützen Cloudflare Turnstile, ein verstecktes Feld und Grenzen (5 je IP und Stunde, IP nur als HMAC und 7 Tage; 3 je Empfängeradresse und Tag); doppelt Abgeschicktes zeigt die erste Erklärung. Angemeldet, eigener Vertrag, ordentlich zum nächstmöglichen Termin: gleich zum Periodenende gekündigt. Alles andere unter `/admin/kuendigungen` von Hand ausführen und das Ende bestätigen | `includes/contracts.php`, `pages/kuendigen.php`, `pages/dashboard/vertraege.php`, `pages/admin/kuendigungen.php` |
| **Support** | Ticketsystem mit Anhängen (auch ohne Login per Ticket-Lookup) | `pages/ticket.php`, `pages/admin/tickets.php`, `api/tickets.php` |
| **Status** | läuft nicht mehr in der Website, sondern mit der Statusseiten-Software auf status.dohmeyer-systems.de; `/status` und `/admin/status` leiten dorthin um. Die alten Tabellen `status_*` bleiben in der Datenbank, nichts liest sie mehr | `includes/products.php` (`STATUS_PAGE_URL`) |
| **Admin** | Benutzer, Bestellungen, Rechnungen, Angebote, Services, Portfolio, Jobs, Banner, Stripe-Monitor | `pages/admin/`, `templates/admin-layout.php` |
| **Mehrsprachigkeit** | Deutsch / Englisch | `includes/language.php`, `lang/` |

### Rollen

`user` (Kunde), `project_manager` (Bereich `/pm`), `admin` (Bereich `/admin`). Prüfung über `requireAuth()` / `requireRole()` in `index.php`.

---

## Technik

- **PHP ≥ 8.0** (geprüft: alle Dateien syntaxfehlerfrei mit `php -l` unter PHP 8.3), ohne Framework, ohne Composer
- **MySQL/MariaDB** über PDO (`config/database.php`, Singleton `Database`)
- **Apache** mit `mod_rewrite` – `.htaccess` leitet alle Anfragen auf `index.php`
- PHP-Erweiterungen: `pdo_mysql`, `curl`, `openssl`, `mbstring`
- Mitgeliefert: PHPMailer 7.5.3 (`includes/PHPMailer/`, unverändert aus dem Upstream-Archiv `src/`, LGPL-2.1). Zum Aktualisieren die Dateien aus `src/` des neuen Release ersetzen und eine Test-Mail senden, z. B. „Passwort vergessen“ für das eigene Konto. SMTP-Zugang steht in `.env` (`SMTP_*`) oder `config/smtp-config.json`, eine Admin-Seite dafür gibt es nicht.
- Frontend: serverseitig gerenderte Templates (`templates/`), eigenes CSS/JS in `assets/`; Schriften (`assets/fonts/`, `assets/css/fonts.css`) und Font Awesome 6.5.1 (`assets/vendor/fontawesome/`) liegen lokal, damit öffentliche Seiten nichts von Google oder cdnjs laden (Datenschutz). Auch Admin und Projektverwaltung laden Tailwind-Play und Chart.js aus `assets/js/vendor/`.
- **Tailwind CSS** vorab gebaut nach `assets/css/tailwind.css` (eingecheckt, der Server braucht kein Node).
  Konfiguration mit den Navy-&-Gold-Farben in `tools/tailwind/tailwind.config.js`. Nach neuen oder geänderten
  Klassen in PHP/JS neu bauen, sonst fehlen sie auf der Seite:

  ```bash
  npm install            # einmalig, nur Tailwind
  npm run build:css      # baut assets/css/tailwind.css
  npm run check:css      # meldet, ob die eingecheckte Datei veraltet ist
  ```

  Klassen, die PHP aus Variablen zusammensetzt (`text-<?= $color ?>-600`), stehen in der `safelist` der Konfiguration.
  Admin und Projektverwaltung laden das Tailwind-Play-Skript in fester Version aus `assets/js/vendor/` mit eigenem Farbschema.

### Routing

```
Request ─▶ .htaccess ─▶ index.php
                         ├─ /api/*  ─▶ api/router.php  (JSON-API: auth, orders, payments, tickets, licenses …)
                         └─ sonst   ─▶ switch($route) ─▶ pages/*.php
```

Einzelne Endpunkte unter `api/*.php` und `api/webhook/*.php` werden direkt aufgerufen (Ausnahme in `.htaccess`).

### CSRF-Schutz

Schreibende Anfragen (POST, PUT, PATCH, DELETE) einer angemeldeten Person brauchen das Token ihrer Sitzung, sonst antwortet die Seite mit 403 („Seite nicht mehr aktuell“, bei JSON `{"code":"csrf"}`). Ohne Anmeldung wird nur die Anmeldung selbst (`/login`) geprüft; Webhooks und Cronjobs schicken kein Sitzungscookie. Nach der Anmeldung gibt es ein neues Token. Das Sitzungscookie hat zusätzlich `SameSite=Lax` und `HttpOnly`.

Seiten müssen dafür nichts tun: `index.php` setzt das Token in jedes POST-Formular an die eigene Website und gibt `fetch()` den Header `X-CSRF-Token` mit (`includes/csrf.php`). Formulare an fremde Adressen (z. B. die Plesk-Anmeldung) bekommen kein Token.

- Ändernde Aktionen nie hinter einen GET-Link legen (GET wird nicht geprüft); ein kleines POST-Formular nehmen.
- Neue Datei unter `api/*.php`, die eine Sitzung startet: nach `session_start()` und `includes/functions.php` `csrf_protect();` aufrufen.
- Eigene HTML-Ausgabe außerhalb von `index.php` mit Formular: `<input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">`.
- `XMLHttpRequest` oder `navigator.sendBeacon` werden nicht ergänzt; dafür `fetch()` nehmen.

Test: `php tests/csrf/run.php`.

### Konto-Sicherheit

- **Zwei-Faktor-Anmeldung** (`/dashboard/security`): Der QR-Code entsteht im Browser (`assets/js/vendor/qrcode-generator-1.4.4.js`, MIT); der geheime Schlüssel geht an keinen fremden Dienst. Ersatzcodes zeigt die Seite einmal, direkt nach dem Einschalten oder Neuerzeugen.
- **Sicherheitsprotokoll** (`/dashboard/security-log`): Geschrieben wird mit `securityLog('logLogin', $userId, true)` aus `includes/functions.php`; ein Fehler dort bricht die Aktion nicht ab. Protokolliert werden Anmeldungen (erfolgreich nach dem letzten Schritt, fehlgeschlagen bei falschem Passwort oder 2FA-Code), Passwortwechsel, geänderte Kontaktdaten und das Ein- und Ausschalten der 2FA. Anzeigen über `includes/security-log.php`. Einträge bleiben 90 Tage: die Seite zeigt nichts Älteres, `cron/security-log-cleanup.php` löscht es.
- **Begrenzte Fehlversuche** (`includes/auth-throttle.php`, Tabelle `auth_throttle` legt sich selbst an, speichert nur SHA-256 der Adresse bzw. IP): Anmeldung 10 Fehlversuche je Adresse und 50 je IP in 15 Minuten, 2FA-Code 10 je Konto in 15 Minuten (über Sitzungen hinweg), Passwort-Reset 3 je Adresse und 10 je IP pro Stunde, Ticket-Suche per Referenz 20 Fehlversuche je IP in 15 Minuten, neue Tickets ohne Anmeldung 5 je IP und Stunde (dazu Turnstile, höchstens 5 Anhänge). Die IP kommt nur aus `REMOTE_ADDR`, auch im Sicherheitsprotokoll.
- **Sitzungen** (`authSessionValid()` in `includes/functions.php`): Die Sitzung merkt sich eine Kennung des Passwort-Hashes. Ändert sich das Passwort (Profil, „Passwort vergessen“, Admin), sind alle anderen Sitzungen beim nächsten Aufruf abgemeldet; die eigene bleibt nach einem Wechsel im Profil angemeldet. Die Rolle wird bei jeder Anfrage aus der Datenbank gelesen, eine Herabstufung wirkt sofort.
- **Konten von Hand anlegen** (Admin → Benutzer → „Benutzer anlegen“, `includes/admin-users.php`): ohne Mail, sofort bestätigt, Rolle wählbar. Ohne eingegebenes Passwort entsteht ein zufälliges (16 Zeichen), das die Seite einmal anzeigt. Gast-Anfragen mit derselben Adresse ordnet die erste Anmeldung zu; vor dem Anlegen die Adresse also genau prüfen. Kundenart, Firma, USt-IdNr. und Rechnungsanschrift lassen sich gleich mit eintragen; mit dem Häkchen „Kontakt in Haben gleich anlegen“ entsteht der Haben-Kontakt sofort statt mit dem ersten Beleg. Ist Haben nicht erreichbar, bleibt das Konto trotzdem bestehen.
- **Kundenart** (`users.customer_type`: `private` oder `business`, leer = noch nicht angegeben; `includes/customer-type.php`): Kunden wählen sie bei der Registrierung, im Profil (Rechnungsanschrift) oder bei der Buchung eines Wartungspakets, der Admin beim Anlegen. Unternehmen brauchen eine Firma mit Rechtsform, die USt-IdNr. ist freiwillig (`user_billing_addresses.company`, `.vat_id`); bei Privatpersonen werden beide geleert. Die Benutzerliste im Admin zeigt die Art und filtert danach („Kunden ohne Angabe“ für Bestandskonten). Spalten legen sich beim ersten Aufruf selbst an. Haben kennt keine Kundenart: Dort steht bei Unternehmen die Firma als Name und die USt-IdNr. im Kontakt.
- **Admin-Eingriffe im Protokoll**: „Als Kunde anmelden“ steht im Sicherheitsprotokoll des Kunden und des Admins, ebenso von Hand angelegte Konten, 2FA-Zurücksetzen und Rollenwechsel (nur `user`, `project_manager`, `admin`).
- **Projektmanager** sehen und bearbeiten nur Aufträge, die ihnen zugewiesen sind (`project_manager_assignments`, `ProjectManager::canAccessOrder`); `/admin/projects` ist nur für Admins.
- **Geheimnisse in der Datenbank** (`includes/secret-box.php`): 2FA-Schlüssel und Panel-Passwörter (Pterodactyl, Plesk) werden mit AES-256-GCM und `DATA_ENCRYPTION_KEY` aus der `.env` verschlüsselt, Ersatzcodes als bcrypt-Hash gespeichert. Alte Klartextwerte bleiben lesbar und werden beim nächsten Schreiben verschlüsselt. Ohne Schlüssel bleibt alles im Klartext. Den Schlüssel nie ändern: sonst 2FA im Admin zurücksetzen und Panel-Passwörter neu setzen.
- **Header** (`config/config.php`, für statische Dateien `.htaccess`): `X-Frame-Options`/`frame-ancestors 'self'`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, über HTTPS `Strict-Transport-Security`. Keine `script-src`-Regel, weil viele Seiten Inline-Skripte haben.
- **TLS zu Plesk und Pterodactyl-Wings** wird geprüft. Nur bei einem selbst signierten Zertifikat abschalten: `PLESK_VERIFY_TLS=false` (bzw. `"verify_tls": false` in `config/plesk-config.json`) oder `PTERODACTYL_WINGS_VERIFY_TLS=false`. Sonst könnte jemand im Netz den Plesk-API-Schlüssel mitlesen. SMTP prüft das Zertifikat, solange `ENVIRONMENT=production` gesetzt ist.
- **Mail-Links** entstehen aus `SITE_URL`, nie aus dem `Host`-Header der Anfrage.
- **Admin und Projektverwaltung** laden Tailwind (Play-Skript 3.4.17) und Chart.js 4.6.4 aus `assets/js/vendor/`, nicht von fremden Servern.
- **E-Mail-Adresse ändern** (`includes/email-change.php`, Seite `/email-bestaetigen`): verlangt das aktuelle Passwort; die neue Adresse gilt erst, wenn der Link aus der Mail an sie geöffnet wird (24 Stunden gültig, in der Tabelle `email_changes` liegt nur der Hash). Die alte Adresse bekommt einen Hinweis. Rechnungen, Kündigungen und HostDesk-Abos werden nur dann über die E-Mail-Adresse zugeordnet, wenn sie keinem Konto gehören.
- **Uploads** (`includes/upload-guard.php`): nur Endungen aus einer festen Liste, gespeichert unter einem zufälligen Namen, MIME-Typ aus dem Inhalt; `uploads/.htaccess` sperrt den direkten Abruf (Auslieferung über `api/download*.php`).
- **Bezahlen einer Bestellung**: nur der Besitzer, nur im Status „Zahlung offen“, immer zum Angebotspreis (`quoted_amount`, sonst `total_amount`). Meldet Stripe weniger als verlangt, bleibt die Bestellung offen und es entsteht ein Eintrag im Fehlerprotokoll.

Test: `php tests/security/run.php` (ohne Datenbank); mit `SECURITY_TEST_DB=1` und den `MYSQL_*`-Variablen einer leeren Datenbank, deren Name auf `_test` endet, auch Begrenzung, 2FA, E-Mail-Wechsel und Unterzahlung.

---

## Verzeichnisstruktur

```
.
├── index.php            # Front-Controller / Web-Router
├── .htaccess            # Rewrite-Regeln
├── api/                 # JSON-API, Stripe-Webhook, Zahlungslinks, Admin-API
├── assets/              # CSS, JS, Bilder, Screenshots
├── client/              # License-Client zum Einbinden in Kundenprojekte
├── config/              # config.php, database.php, Lizenz-Public-Key, *.example.json
├── cron/                # Abrechnungs- und Wartungsjobs
├── database/            # SQL-Migrationen (nur Teil-Schema, siehe „Bekannte Lücken“)
├── includes/            # Services (Stripe, Haben, Plesk, Pterodactyl, E-Mail …) und functions.php
├── lang/                # Übersetzungen de/en (+ Ergänzungsdateien *_discord, *_webspace)
├── pages/               # Seiten: öffentlich, dashboard/, admin/, pm/, payment/, legal/
├── scripts/             # Einmalige Migrations-/Backfill-Skripte
├── templates/           # Layouts (öffentlich, Dashboard, Admin, PM)
├── tests/               # Tests: tests/haben, tests/quotes, tests/stripe, tests/csrf, tests/security (je run.php)
├── tools/               # Tailwind-Build, .htaccess-Prüfung, Wartungsvertrag für DocuSeal (tools/docuseal)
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
5. **Zahlungen (Stripe)** und **Buchhaltung (Haben)** anbinden, siehe [Zahlungen](#zahlungen-stripe) und [Buchhaltung](#buchhaltung-haben), und einmal die Migrationen ausführen:
   ```bash
   php scripts/run-haben-migration.php
   ```
   ```bash
   php scripts/run-stripe-migration.php
   ```
   ```bash
   php scripts/run-license-subscription-migration.php
   ```
6. **Schreibrechte** für `uploads/` und `cache/`.
7. **Cronjobs** einrichten:

| Skript | Intervall | Zweck |
|---|---|---|
| `cron/process-plan-downgrades.php` | täglich 02:00 | geplante Plan-Downgrades ausführen |
| `cron/license-subscription-billing.php` | täglich | Lizenzen ohne Stripe-Abo abrechnen (1 Rechnung pro Monat) |
| `cron/suspend-overdue-servers.php` | täglich | überfällige Discord-Bot-Server sperren (fragt bei Stripe-Abos erst Stripe) |
| `cron/stripe-legacy-renewals.php` | täglich, z. B. 09:20 | Altabos aus der Mollie-Zeit: Zahlungslink zur Umstellung auf Stripe |
| `cron/quote-invoice-mails.php` | stündlich | Rechnungen zu angenommenen Angeboten senden, die bei der Annahme noch Entwurf waren |
| `cron/security-log-cleanup.php` | täglich | Sicherheitsprotokoll: Einträge nach 90 Tagen löschen (`SECURITY_LOG_RETENTION_DAYS`) |
| `cron/data-retention.php` | täglich | Löschfristen der Datenschutzerklärung: Cookie-Einwilligungen 3 Jahre, erledigte Tickets mit Anhängen 3 Jahre, Kündigungserklärungen 3 Jahre ab Ende des Vertragsjahres (`--dry-run` zählt nur) |
| `cron/contract-reminders.php` | täglich, z. B. 09:23 | Wartungsverträge (DocuSeal): Stand abgleichen, Kunden nach 3 und 7 Tagen erinnern, nach 14 Tagen Hinweis an Sie, nicht unterschriebene nach 6 Monaten löschen (`--dry-run`) |
| `cron/webspace-cancellations.php` | täglich | gekündigte Webspaces ohne Stripe-Abo (Altabos) nach dem letzten bezahlten Tag löschen |
| `cron/hostdesk-provision.php` | jede Minute | bezahlte HostDesk-Abos auf Plesk anlegen (siehe „HostDesk-Instanzen“) |

Die monatliche Abbuchung der Abos übernimmt Stripe Billing selbst, dafür gibt es keinen Cronjob.

```bash
20 9 * * * php /pfad/zum/projekt/cron/stripe-legacy-renewals.php
```

---

## Externe Dienste

| Dienst | Zweck | Konfiguration |
|---|---|---|
| Stripe | Zahlungen (Checkout), Abos (Billing), Kundenportal | `STRIPE_SECRET_KEY`, `STRIPE_WEBHOOK_SECRET` |
| Haben (eigene Buchhaltung) | Kontakte, Angebote, Rechnungen, Bankabgleich | `HABEN_API_URL`, `HABEN_API_TOKEN`, `HABEN_TAX_RATE` |
| Plesk | Webspace-Provisionierung | `PLESK_*` bzw. `config/plesk-config.json` |
| Pterodactyl | Discord-Bot-Server | `PTERODACTYL_*` |
| Skrime | Domains: Verfügbarkeit, Preisliste, Registrierung, DNS, Nameserver, Auth-Code | `SKRIME_API_KEY`, optional `SKRIME_API_URL` |
| Discord | Admin-Benachrichtigungen per Webhook, nur Titel, Referenz, Betrag und Link (`DiscordService::SAFE_FIELDS`); Namen, E-Mail-Adressen und Nachrichten gehen nur per Mail an `ADMIN_EMAIL` | `DISCORD_WEBHOOK_URL` |
| SMTP (Office 365) | E-Mail-Versand | `SMTP_*` bzw. `config/smtp-config.json` |
| Cloudflare Turnstile | Bot-Schutz Login/Registrierung | `TURNSTILE_*` |
| GitHub | Plugin-Downloads | `GITHUB_API_TOKEN` |
| DocuSeal (eigener Server) | Wartungsvertrag mit AVV online unterschreiben: nach der Buchung von Wartung als Unternehmen oder unter `/admin/vertraege`; PDF und Prüfprotokoll im Kundenbereich | `DOCUSEAL_*`, siehe `tools/docuseal/README.md` |

---

## Service-Katalog

Die Services stehen in der Tabelle `services`; die Vorlage dafür ist `includes/service-catalog.php` (Bereiche Webentwicklung & Software, Minecraft, Beratung & Audits; Kalkulationsbasis 60 €/Std.). Jeder Eintrag hat ein Preismodell:

| Preismodell | Anzeige | Bestellung |
| --- | --- | --- |
| `project` | „ab 490 €“ | Anfrage (`/order`), daraus das Angebot mit Positionen |
| `fixed` | „Festpreis 149 €“ | Anfrage zum Festpreis |
| `hourly` | „ab 60 € / Std.“ | Anfrage, abgerechnet nach Aufwand |
| `monthly` | „Abo 29 € / Monat“ | direkt buchbar (`/service-abo`), Stripe-Abo, monatlich kündbar |

Einrichten bzw. Preise ändern:

```bash
php scripts/run-services-migration.php
```

```bash
php scripts/services-katalog.php --dry-run
```

```bash
php scripts/services-katalog.php
```

Das Katalog-Skript legt die Einträge per `slug` an oder aktualisiert sie und **blendet alle anderen Services aus** (`is_active = 0`). Ausgeblendete bleiben für alte Bestellungen erhalten und lassen sich unter `/admin/services` wieder einblenden; dort lassen sich auch Preismodell und Reihenfolge ändern. Ein erneuter Lauf des Skripts überschreibt Änderungen aus dem Admin an Katalog-Einträgen. `--keep-others` lässt andere Services sichtbar.

**Service-Abos** (Monats-Pakete): Der Kunde bucht angemeldet unter `/service-abo?service=…`. Er braucht eine Rechnungsanschrift im Profil und bestätigt AGB, Datenschutz und den Beginn vor Ende der Widerrufsfrist (mit Zeitpunkt gespeichert, `service_subscriptions.consent_at`). Bezahlt wird über Stripe Checkout; der Webhook verbucht jede Periode wie bei den anderen Abos (Zahlung, Rechnung in Haben „bereits bezahlt“, Referenz `stripe-<Rechnung>`). Bei der ersten Zahlung bekommen Kunde und Admin (`ADMIN_EMAIL`) eine Mail. Der Kunde sieht seine Abos unter **Kundenbereich → Service-Abos** und kündigt dort über das Stripe-Kundenportal zum Periodenende; die Übersicht für den Admin steht unten auf `/admin/services`. Die Leistung selbst (Wartung, Betreuung, Stunden) erbringst du; die Website verwaltet nur Buchung, Zahlung und Rechnung.

## Buchhaltung (Haben)

Lexware Office ist vollständig ersetzt durch **Haben**, die eigene Buchhaltung aus [DohmeyerSystems/Buchhaltung](https://github.com/DohmeyerSystems/Buchhaltung) (Fork von Haben, Open Source, AGPL-3.0). Haben läuft als eigene Anwendung, z. B. unter `haben.dohmeyer-systems.de` (Docker, Anleitung für Plesk dort in `docs/plesk.md`). Die Website spricht nur über die REST-API `/api/v1` mit ihr, Code wird nicht geteilt.

> [!IMPORTANT]
> Die Website braucht die Endpunkte aus dem Fork: Angebote abschließen (`POST /angebote/{id}/festschreiben`, `GET /angebote/{id}/pdf`, `POST /angebote/{id}/entscheidung`, `POST /angebote/{id}/rechnung`, auf `main`) und Belege versenden (`POST /angebote/{id}/versenden`, `POST /rechnungen/{id}/versenden`, Branch `belege-per-api-versenden`). Solange der Versand fehlt, schickt die Website ihre eigene Mail mit dem PDF aus Haben.

### Einrichtung

1. In Haben die **Firmendaten** vollständig pflegen (sonst lässt sich nichts festschreiben), Kleinunternehmer ja/nein wie bisher.
2. **Einstellungen → KI-Assistenten und API**: Zugang einschalten, Token „Website“ mit den Rechten `kontakte:schreiben`, `rechnungen:festschreiben`, `angebote:festschreiben`, `angebote:versenden`, `rechnungen:versenden`; den Haken bei MCP entfernen.
   Unter **Einstellungen → E-Mail-Versand** den Mail-Zugang einrichten und die Vorlagen für Angebot und Rechnung prüfen: Mit ihnen schickt Haben Angebote und Rechnungen an die Kunden.
3. In `.env`: `HABEN_API_URL=https://haben.…/api/v1`, `HABEN_API_TOKEN=hb_…`, `HABEN_TAX_RATE=0` (Kleinunternehmer) bzw. `1900`, `QUOTE_HOURLY_RATE=60` (Standard-Stundensatz für Angebote; derselbe Wert wie „ab 60 € / Std.“ im Service-Katalog, beide bei einer Preisänderung zusammen anpassen).
4. **Stripe im Bankabgleich**: Haben holt die Stripe-Umsätze selbst ab. Unter **Bank** ein Konto der Art **Zahlungsdienstleister** mit Anbieter **Stripe** anlegen, dann unter **Einstellungen → Bank → Stripe** einen eingeschränkten Stripe-Schlüssel nur mit Lesezugriff auf Guthaben und Konto eintragen (Live-Modus; Testschlüssel nimmt Haben nicht an). Zahlungen, Gebühren und Auszahlungen kommen dann mit Geldtransit zum Bankkonto (Doku im Buchhaltungs-Repo: `docs/bank-zahlungsdienstleister.md`).
5. `php scripts/run-haben-migration.php` (legt die Spalten `haben_*` an; `--dry-run` zeigt sie nur).

### Was wohin geht

| Vorgang | Haben |
| --- | --- |
| Erster Beleg eines Kunden | Kontakt anlegen bzw. per E-Mail finden (`users.haben_contact_id`); erst dann, weil Kontakte in Haben versioniert sind und sich nicht löschen lassen. Ausnahme: Beim Anlegen im Admin kann der Kontakt sofort entstehen. Profiländerungen (auch Kundenart, Firma, USt-IdNr.) gehen danach mit. |
| Admin erstellt Angebot (`/admin/quotes`) | Angebot mit den Positionen aus dem Formular anlegen und festschreiben (`orders.haben_quote_id`); Haben schickt es mit seiner Mail-Vorlage und dem PDF an den Kunden, dazu den Link zum Annehmen im Kundenbereich |
| Kunde nimmt Angebot an (Kundenbereich → Bestellungen) | Rechnung aus dem Angebot und festschreiben (`orders.haben_invoice_id`); Haben schickt sie mit Zahlungslink (`/checkout?invoice=…`) an den Kunden. Bleibt sie wegen einer Rückfrage Entwurf, sendet `cron/quote-invoice-mails.php` sie nach dem Festschreiben |
| Kunde lehnt Angebot ab | Absage am Angebot vermerken |
| Bezahlte Stripe-Periode eines Abos (Discord-Bot, Webspace, HostDesk, Lizenz-Abo) | Rechnung mit „bereits bezahlt“ (Stripe) und dem Leistungszeitraum der Periode, Referenz `stripe-<Stripe-Rechnung>`: ein wiederholter Webhook erzeugt keine zweite Rechnung |
| Bezahlte Bestellung | Rechnung mit „bereits bezahlt“ (Stripe), Referenz `stripe-<Zahlung>` |
| Lizenz ohne Stripe-Abo (Cron) | Rechnung je Lizenz und Monat, Referenz `license-<id>-<JJJJ-MM>` |
| Manuelle Rechnung (`/admin/invoices`) | Rechnung anlegen und festschreiben |
| Kunde bezahlt offene Rechnung online | Stripe Checkout über den offenen Betrag; in Haben kommt die Zahlung über den Stripe-Abruf im Bankabgleich an |
| PDFs im Kundenportal | `/api/haben-pdf.php` lädt das beim Festschreiben gespeicherte PDF, nur für eigene Belege (Admins alle) |

Kann Haben eine Rechnung nicht festschreiben (Kundenanschrift fehlt, Kleinunternehmergrenze zu bestätigen, Firmendaten unvollständig), bleibt sie dort als **Entwurf**; der Admin bekommt einen Hinweis im Log und per Discord. Nach dem Ergänzen in Haben festschreiben; ein erneuter Aufruf mit derselben Referenz schreibt ebenfalls fest.

**Rechnungen im Kundenbereich:** Übersicht und `/dashboard/invoices` holen die Liste aus einer Funktion, `customerInvoices()` in `includes/customer-invoices.php`. Die Liste von Haben enthält keine Positionen; den Titel und das Zahlungsdatum ergänzt der lokale Datensatz zur Rechnung. Entwürfe erscheinen nicht. Bezahlte Posten ohne Rechnung aus Haben (Haben war beim Bezahlen nicht erreichbar) stehen mit „Rechnung anfordern“ in der Liste, damit „Bezahlt insgesamt“ stimmt.

**Firma:** Die Firma aus Registrierung und Profil steht in `user_billing_addresses.company` und geht als Kontaktname nach Haben. Die Spalte legt sich beim ersten Aufruf selbst an (`billingEnsureCompanyColumn()`).

**Altbestand:** Rechnungen aus Lexware bleiben nur als lokale Datensätze (`lexware_*`-Spalten) sichtbar, ohne PDF. Für die Bücher übernimmt Haben die Lexware-Daten mit seinem Import (Doku im Buchhaltungs-Repo: `docs/lexoffice.md`).

### Angebote per Mail

Im Formular unter `/admin/quotes` stehen die Positionen des Angebots: Bezeichnung, Menge, Einheit (Std., Pauschal, Stück, Tage, Monat) und Preis je Einheit, z. B. „Webentwicklung 12,5 Std. × 60 €“ und „Einrichtung 1 Pauschal × 199 €“. Bei Stunden ist der Standard-Stundensatz aus `QUOTE_HOURLY_RATE` vorbelegt und je Angebot änderbar. Jede Zeile wird eine Position in Haben, die Projektbeschreibung steht unter der ersten. Der Betrag am Auftrag ist die Summe, die Haben beim Festschreiben ausweist.

Haben sendet Angebot und Rechnung, nicht die Website: Betreff, Text und Signatur kommen aus den Mail-Vorlagen in Haben, das PDF hängt an, und der Versand steht im Mail-Protokoll am Beleg. Die Website gibt nur einen Absatz dazu, der vor der Grußformel steht: beim Angebot den Link in den Kundenbereich, bei der Rechnung den Zahlungslink. Kann Haben nicht senden (kein Mail-Zugang, Mailserver lehnt ab, Haben nicht erreichbar), geht die Mail der Website mit dem PDF aus Haben (`includes/quote-mail.php`).

Angenommen wird nur angemeldet im Kundenbereich: auf der Startseite ein Hinweis auf offene Angebote, unter **Bestellungen** die Knöpfe Annehmen und Ablehnen. Die alte Adresse `/accept-quote` leitet dorthin; sie nahm früher Angebote ohne Anmeldung an. Bezahlt wird die Rechnung aus dem Angebot über `/checkout?invoice=…`; das bezahlt genau diese Rechnung, statt in Haben eine zweite anzulegen.

### Tests

```bash
php tests/haben/run.php
```

```bash
php tests/quotes/run.php
```

Ohne Netz prüft das Umrechnung, Statuslogik und Fehlerbehandlung. Mit `HABEN_E2E_URL` und `HABEN_E2E_TOKEN` laufen zusätzlich die echten Abläufe gegen eine **Test-Instanz** von Haben, nie gegen die echte Buchhaltung: Der Test schreibt Rechnungen fest.

## Zahlungen (Stripe)

Mollie ist vollständig ersetzt. Einmalzahlungen (Bestellung, offene Rechnung) laufen über **Stripe Checkout**, Abos (Discord-Bot, Webspace, HostDesk, Service-Abos) über **Stripe Billing**: Stripe bucht monatlich selbst ab, wiederholt fehlgeschlagene Abbuchungen und hält Karten aktuell. Die Website reagiert nur auf Webhooks. Welche Zahlungsarten angeboten werden, steuert das Stripe-Dashboard.

### Einrichtung

1. **API-Schlüssel**: Stripe-Dashboard → Entwickler → API-Schlüssel; den geheimen Schlüssel als `STRIPE_SECRET_KEY` in `.env` (zum Testen erst `sk_test_…`).
2. **Webhook**: Entwickler → Webhooks → Endpunkt `https://<Website>/api/webhook/stripe.php` mit den Ereignissen `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `checkout.session.expired`, `invoice.paid`, `invoice.payment_failed`, `customer.subscription.updated`, `customer.subscription.deleted`. Das Signatur-Geheimnis (`whsec_…`) als `STRIPE_WEBHOOK_SECRET`.
3. **Zahlungsmethoden** (Einstellungen → Zahlungsmethoden): etwa Karte, SEPA-Lastschrift, PayPal, Klarna. Für Abos zeigt Checkout nur Arten, die sich wiederkehrend belasten lassen.
4. **Billing**: unter Einstellungen → Billing → Abos und E-Mails festlegen, wie oft Stripe fehlgeschlagene Abbuchungen wiederholt und was danach passiert (empfohlen: Abo kündigen). Die **Rechnungs-E-Mails von Stripe abschalten**: Die Rechnung nach UStG kommt aus Haben, die Stripe-Rechnung ist nur Zahlungsbeleg. Das **Kundenportal** einschalten (Zahlungsmethode ändern, Abos kündigen, Kündigung **zum Ende der Abrechnungsperiode**); verlinkt ist es unter „Rechnungen“ und „Service-Abos“ im Kundenbereich der Website.
5. `php scripts/run-stripe-migration.php` (Tabelle `stripe_events`, Spalten `stripe_*`; `--dry-run` zeigt sie nur).

### Abläufe

| Vorgang | Stripe | Website |
| --- | --- | --- |
| Bestellung, offene Rechnung | Checkout (Modus payment) | `checkout.session.completed` bzw. bei SEPA `…async_payment_succeeded`: bezahlt, Rechnung in Haben |
| Neues Abo | Checkout (Modus subscription) | `invoice.paid` (erste Periode): Zahlung, Rechnung, bereitstellen (Pterodactyl, Plesk, Lizenz, Domain bei Skrime) |
| Folgemonat | Stripe bucht ab | `invoice.paid`: Zahlung, Rechnung, verlängern; gesperrter Server wird entsperrt |
| Upgrade Discord-Bot | Preis sofort, Anteil sofort abgebucht | Ressourcen sofort, anteilige Rechnung über `invoice.paid` |
| Downgrade Discord-Bot | neuer Preis ab nächster Periode | Ressourcen zum Periodenende (`cron/process-plan-downgrades.php`) |
| Kündigung Discord-Bot | zum Periodenende | Server bis dahin aktiv, `customer.subscription.deleted` sperrt |
| Lizenz-Abo (Statusseite) | Checkout (Modus subscription), dann monatlich | erste Zahlung legt die Lizenz an, jede weitere verlängert sie bis zur nächsten Abbuchung plus 3 Tage; Kündigung im Kundenbereich zum Periodenende, `customer.subscription.deleted` lässt die Lizenz dann auslaufen |
| Kündigung Webspace | zum Periodenende (gesperrter Webspace: sofort) | Webspace bis dahin aktiv, Kündigung zurücknehmbar; `customer.subscription.deleted` löscht ihn in Plesk. Altabos ohne Stripe-Abo beendet `cron/webspace-cancellations.php` |
| HostDesk-Freigabe (Admin) | – | E-Mail mit signiertem Zahlungslink (`/api/stripe-pay.php`), der beim Klick ein frisches Checkout startet (eine Checkout-Sitzung verfällt nach 24 h, der Link nicht). Der Betrag kommt aus dem angefragten Paket |
| HostDesk bezahlt | Checkout (Modus subscription), dann monatlich | erste Zahlung: Lizenz, Bestätigung an den Kunden, Meldung an den Admin (E-Mail und Discord) und die Instanz wird zur automatischen Bereitstellung vorgemerkt (siehe „HostDesk-Instanzen“); Folgemonate nur Bestätigung. Geht die Automatik nicht, trägt der Admin Adresse und Installationscode unter **Admin → Lizenzen → HostDesk → Zugang eintragen** ein, die Zugangs-Mail geht dabei an den Kunden (Frist auf der Seite: `HOSTDESK_PROVISION_HOURS`, 24 h) |
| Kündigung HostDesk | zum Periodenende | Hinweis an den Admin bei Kündigung, Rücknahme und Ende (`customer.subscription.deleted`: Instanz abschalten) |
| Abbuchung fehlgeschlagen | Stripe wiederholt | Hinweis an den Admin; bei SEPA sperrt der Cron erst, wenn Stripe das Abo nicht mehr als aktiv führt |

Jedes Ereignis wird genau einmal verarbeitet (Tabelle `stripe_events`); scheitert die Verarbeitung, antwortet der Webhook mit 500 und Stripe stellt erneut zu. Ist Haben vorübergehend nicht erreichbar, holt die erneute Zustellung die Rechnung nach. Das Protokoll zeigt **Admin → Stripe Monitor**.

**Altabos aus der Mollie-Zeit:** Mollie-Mandate lassen sich nicht übertragen. `cron/stripe-legacy-renewals.php` schickt jedem aktiven Abo ohne Stripe-Abo bis zu 10 Tage vor Fälligkeit einmal einen Zahlungslink. Der Kunde hinterlegt damit seine Zahlungsmethode; Stripe bucht erst am Ende der schon bezahlten Periode ab. Wer nicht reagiert, wird nach Fälligkeit wie bisher gesperrt. Probelauf: `php cron/stripe-legacy-renewals.php --dry-run`.

### HostDesk-Instanzen

Nach der ersten Zahlung legt `cron/hostdesk-provision.php` die Instanz auf dem Plesk-Server aus **Admin → Webspace → Plesk-Einstellungen** an, unter der Domain aus der Anfrage. Die Schritte stehen in `includes/hostdesk-instance.php`; jeder wird bei einem Fehler bis zu fünfmal wiederholt (nach 2, 10, 30 und 60 Minuten), danach steht das Abo auf „Fehler“ und der Admin bekommt eine Meldung.

1. **Plesk-Abo** mit dem Servicepaket aus den Einstellungen (Standard „HostDesk“), Eigentümer ist der Plesk-Admin: der Kunde bekommt keinen Plesk-Zugang.
2. **Datenbank** und Datenbankbenutzer im Abo.
3. **Dateien:** das neueste veröffentlichte Release des Produkts „hostdesk“ (**Admin → Lizenz-Releases**, als `.zip` aus `bin/release.sh` im HostDesk-Repository) per FTPS hochladen und mit einem Einmal-Skript auf dem Server entpacken. Der Installationscode wird nach `storage/app/install-code.txt` geschrieben.
4. **DNS:** zeigt die Domain noch nicht auf die Server-IP, bekommt der Kunde einmal eine Anleitung für den A-Eintrag; alle 10 Minuten wird nachgesehen.
5. **SSL:** Let's-Encrypt-Zertifikat über die Plesk-CLI (`plesk bin extension --exec letsencrypt cli.php`).
6. **Zugangs-Mail** mit Adresse, Installationscode und Datenbankdaten. FTP- und Datenbank-Passwort lagen bis hier verschlüsselt in `provision_secrets` und werden danach gelöscht.

Von Hand bleibt der **Cronjob der Instanz** (die Plesk-API kann keine geplanten Aufgaben anlegen): in Plesk unter Websites & Domains → Domain → Geplante Aufgaben „PHP-Skript ausführen“, Skript `httpdocs/artisan`, Argument `schedule:run`, jede Minute. Die Meldung „bereitgestellt“ nennt das, im Admin steht bis zum Abhaken „Cronjob offen“.

Voraussetzungen, die der Admin-Bereich unter **Automatische Bereitstellung auf Plesk** prüft:

- In Plesk ein Servicepaket mit PHP 8.3 (mit `zip`, `pdo_mysql`, `mbstring`, `openssl`, `curl`, `fileinfo`, `dom`), einer MySQL-Datenbank und geplanten Aufgaben.
- Der Plesk-API-Schlüssel braucht Admin-Rechte (für `/cli/extension/call`), FTP über TLS muss erreichbar sein.
- Auf diesem Server die PHP-Erweiterungen `ftp`, `zip` und `openssl`.
- Die IP-Adresse des Plesk-Servers: eingetragen oder aus dem Plesk-Hostnamen aufgelöst. Sie steht in der DNS-Anleitung.

Abschalten lässt sich die Automatik dort mit einem Haken; dann gilt der Weg von Hand. Endet ein Abo, wird die Instanz nicht gelöscht: der Admin bekommt die Meldung und schaltet sie selbst ab.

### Tests

```bash
php tests/stripe/run.php
```

Ohne Netz prüft das Formular-Kodierung, Webhook-Signatur, Zahlungslinks und das Lesen der Stripe-Objekte (vor und nach API-Version 2025-03). Mit `STRIPE_OPENAPI_SPEC` (OpenAPI-Beschreibung von Stripe, z. B. aus [stripe-mock](https://github.com/stripe/stripe-mock) unter `embedded/openapi/spec3.json`) prüft er jeden Parameternamen der Anfragen, mit `STRIPE_MOCK_URL` dieselben Abläufe gegen stripe-mock. Nie gegen das echte Stripe-Konto.

## Software-Lizenzen im Abo

Zuerst die Statusseiten-Software (Produkt `statuspage`, Seite `/statusseite`). Weitere Produkte: Eintrag in
`license_products` (Typ `software`), Route in `index.php` und `LICENSE_PRODUCT_PATHS` in `includes/license-subscriptions.php`.
Optional ein Verkaufsteil in `pages/license-products/<slug>.php` (Hero, Bilder, Fragen um den Bestellbereich); die Bilder der
Statusseite entstehen mit Beispieldaten einer erfundenen Firma und tragen auf der Seite diesen Hinweis.

### Einrichtung

1. `php scripts/run-license-subscription-migration.php` (Tabellen `license_subscriptions`, `license_subscription_payments`, `license_releases`, `license_binding_changes`, Spalte `licenses.subscription_id`, Produkt `statuspage` für 19,00 € im Monat).
2. Den Preis ändern Sie unter **Admin → Lizenz-Produkte**. Ohne Preis zeigt `/statusseite` „Noch nicht bestellbar“.
3. Version hochladen unter **Admin → Versionen** (`.zip` oder `.tar.gz`, Versionsnummer wie `1.4.0`). Die Dateien liegen in `uploads/releases/`, das die `.htaccess` sperrt; `upload_max_filesize` und `post_max_size` in PHP begrenzen die Größe.

### Regeln

| | |
| --- | --- |
| Laufzeit | monatlich im Voraus über Stripe, kündbar im Kundenbereich zum Ende des bezahlten Monats, Kündigung bis dahin zurücknehmbar |
| Bindung | Domain und/oder IP-Adressen; der Kunde trägt sie im Kundenbereich ein, danach bis zu 3 Wechsel in 30 Tagen (`LICENSE_BINDING_CHANGES_PER_30_DAYS`), mehr per Ticket |
| Ablauf | Lizenz gilt bis zur nächsten Abbuchung plus 3 Tage (`LICENSE_GRACE_DAYS`), damit eine wiederholte Abbuchung nicht sofort sperrt. Nach einer Kündigung endet sie ohne diese Tage zum Periodenende. Offline-Tokens gelten höchstens bis zum Ablauf |
| Updates und Download | nur mit aktiver, nicht abgelaufener Lizenz; im Kundenbereich und über die Update-Prüfung |
| Neu bestellen | nach Ablauf über `/statusseite`; das neue Abo übernimmt Schlüssel und Bindung der alten Lizenz |

### Schnittstelle für die Software

Die Software bindet `client/dohmeyer-license.php` ein (Produkt-Slug `statuspage`, öffentlicher Schlüssel aus **Admin → Lizenz-Produkte**). Der Client prüft beim Start und sperrt ohne gültige Lizenz; `dhlc_check_update()` fragt nach Updates.

| Anfrage | Antwort |
| --- | --- |
| `POST /api/licenses/validate` mit `license_key`, `product_slug`, `domain`; geprüft wird die IP des Absenders (`REMOTE_ADDR`), ein gesendetes `server_ip` zählt nicht | `valid`, `expires_at`, `offline_token` (RSA-signiert, höchstens 7 Tage, nie über den Ablauf hinaus) |
| `POST /api/licenses/update-check` mit denselben Feldern und `current_version` | ohne gültige Lizenz 403; sonst `update_available`, `latest_version`, `changelog`, `sha256`, `size`, `download_url` (15 Minuten gültig) |
| `GET /api/licenses/download?token=…` | die Datei; prüft beim Abruf noch einmal, ob die Lizenz gilt |

Der alte Abrechnungs-Cron (`cron/license-subscription-billing.php`) lässt Lizenzen aus, die Stripe abbucht (Lizenz-Abos und HostDesk).

## Domains (Skrime)

Domains laufen als Jahresabo (Abo-Typ `domain` in `includes/subscriptions.php`). Die Tabellen `domain_tlds`,
`domain_subscriptions` und `domain_subscription_payments` legt `domainsEnsureTables()` beim ersten Aufruf an; fehlende
Spalten einer alten `domain_tlds` ergänzt es. Die alte Tabelle `domain_orders` liest nichts mehr.

### Einrichtung

1. `SKRIME_API_KEY` in der `.env` setzen (Skrime-Konto → API). Ohne Schlüssel zeigt **Admin → Domains** eine Warnung.
2. Unter **Admin → Domains → Preise** die Endungen mit Verkaufspreis im Jahr anlegen. Die Tabelle zeigt den Einkauf bei
   Skrime (Neu und Verlängerung) und markiert Preise unter dem Einkauf. Nur aktive Endungen mit Preis sind bestellbar.
3. Im Skrime-Konto Guthaben bzw. Zahlungsmittel hinterlegen; Bestellungen und Verlängerungen bucht Skrime davon ab.
4. Vor dem ersten echten Kunden gegen die Sandbox von Skrime prüfen (kostet nichts, legt keine echte Domain an):
   `php scripts/skrime-sandbox-check.php` liest Preisliste und Verfügbarkeit, mit `--order test-123.de` zusätzlich
   Testbestellung, DNS setzen und zurücklesen (zeigt, wie ein MX-Eintrag zurückkommt), Nameserver und Auth-Code.

Endungen: `.it` lässt der Admin nicht zu (Skrime verlangt dafür eine Steuer- oder Ausweisnummer, `regCode`). `.eu` nimmt
die Bestellung nur von Inhabern in der EU oder im EWR an, also nicht aus der Schweiz.

### Ablauf

| Schritt | Was passiert |
| --- | --- |
| Bestellen | Kunde wählt im Kundenbereich Neu oder Umzug, gibt Telefon (und optional Bundesland) an, stimmt AGB und frühem Beginn zu. Inhaber sind die Daten aus dem Konto. Status `pending_approval`, Mail an den Admin |
| Freigeben / Ablehnen | **Admin → Domains**: Freigabe prüft die Verfügbarkeit noch einmal und schickt dem Kunden einen Bezahl-Link; Ablehnung mit Grund löscht den Auth-Code. Nichts ist bezahlt, also nichts zu erstatten |
| Bezahlen | Stripe-Abo mit `interval=year`. Die Zahlung legt die Rechnung in Haben an (Position „Psch.“, Leistungszeitraum ein Jahr) und registriert bei Skrime |
| Fehlschlag | Status `failed`, Fehlertext von Skrime im Admin, Mail an den Admin; „Registrierung wiederholen“ im Admin. Lässt es sich nicht lösen: in Stripe erstatten und das Abo beenden |
| Auto-Renew | Skrime legt Domains mit `autoRenew = false` an, ein Endpunkt zum Einschalten ist nicht dokumentiert. Nach der Registrierung bekommt der Admin eine Mail; **im Skrime-Kundenbereich einschalten** und unter **Admin → Domains** „Ist eingeschaltet“ klicken. Bis dahin steht die Domain unter den offenen Bestellungen |
| Verlängerung | Stripe bucht jährlich ab, die Website legt die Rechnung an und meldet die Verlängerung dem Admin. Bei Skrime verlängert die Domain über deren Auto-Renew |
| Kündigung | Kundenbereich oder `/kuendigen`: Stripe endet zum Periodenende, der Admin bekommt eine Mail, **bei Skrime das Auto-Renew von Hand auszuschalten**. Am Ende Status `cancelled` |

Von Hand bleibt, weil die Skrime-Schnittstelle dafür nichts dokumentiert: Auto-Renew ein- und ausschalten, Domains
löschen, Erstattungen in Stripe. DNS-Einträge gehen wie in der Skrime-Doku mit `@` für die Domain selbst; die MX-Priorität
steht im Wert („10 mail.example.de“), das ist nicht dokumentiert und mit dem Sandbox-Skript zu prüfen.

### Tests

```bash
php tests/domains/run.php
DOMAINS_TEST_DB=1 MYSQL_HOST=127.0.0.1 MYSQL_DATABASE=edv_domains_test MYSQL_USER=… MYSQL_PASSWORD=… php tests/domains/run.php
```

Ohne Datenbank prüft das den `SkrimeService` gegen eine Attrappe (Anfragen, Fehler, kein Protokoll von Kontaktdaten),
Domainnamen, Straße/Hausnummer, Telefonnummern, DNS-Prüfung und den jährlichen Checkout. Mit Testdatenbank (Name endet auf
`_test`, Tabellen werden geleert) den ganzen Ablauf von der Bestellung bis zum Ende des Abos, mit Attrappen für Skrime,
Stripe und Haben. Nie gegen das echte Skrime-Konto.

Rechtstexte: Entwurf in `docs/ENTWURF-domains-rechtstexte.md`, noch nicht in Datenschutz und AGB übernommen.

## Nicht im Repository

Per `.gitignore` ausgeschlossen (liegen weiterhin in `Dohmeyer-Systems.zip` bzw. auf dem Server):

- `.env`, `.env.php` – Zugangsdaten
- `config/smtp-config.json`, `config/plesk-config.json`, `config/license_private.pem`
- `uploads/**` – Kundendateien, Ticket-Anhänge, `upload-debug.log`
- `cache/*`

---

## ⚠️ Bekannte Probleme & offene Punkte

**Sicherheit (hohe Priorität)**

1. **Alte Zugangsdaten in der Git-Historie**: Bis Dezember 2026 standen echte Schlüssel als Fallback-Werte im Code (`config/config.php`: GitHub-Token, Skrime, Pterodactyl Application + Client, Discord-Webhook, Turnstile-Secret, `CRON_SECRET`, `SESSION_SECRET`, SMTP-Zugang (Microsoft 365), auskommentiert Plesk; `config/database.php`: DB-Passwort; `test-token.php`: sevDesk-Token; dazu die alten Lexware- und Mollie-Schlüssel). Die Fallbacks sind jetzt leer, die Werte kommen nur noch aus `.env`. Weil das Repository öffentlich war, bleiben die alten Werte in der Historie lesbar: **jeden dieser Schlüssel rotieren**, ein Entfernen aus dem Code reicht nicht.
2. **`.env` ist Pflicht**: `config/config.php` liest nur `.env` im Hauptverzeichnis, nicht `.env.php`. Ohne die früheren Fallbacks fehlt jeder Schlüssel, der nicht in `.env` steht (Mails, Domains, Bots, CAPTCHA). Vorlage: `.env.example`. Eine alte `.env.php` auf dem Server löschen: Sie hat kein `<?php`-Tag und würde im Webroot als Klartext ausgeliefert.
3. **Direkt abrufbare sensible Dateien** – per `.htaccess` gesperrt (403), **auf dem Server noch zu prüfen**:
   versteckte Dateien (`.env`, `.env.php`, `.git`), die Verzeichnisse `config/`, `database/`, `scripts/`, `tests/`,
   `tools/`, `node_modules/`, `uploads/` (Auslieferung nur über `api/download*.php`), `cache/`, `includes/`,
   `templates/`, `lang/`, `pages/`, `client/`, die Cron-Jobs ohne Secret-Prüfung, Debug-/Testskripte im Webroot sowie
   `.sql`, `.log`, `.pem`, `.zip` u. a. Prüfen mit `bash tools/check-htaccess.sh https://<domain>`.
   Die Sperre greift nur unter Apache mit `AllowOverride` für mod_rewrite; unter nginx braucht es eigene Regeln.
4. **Altes Testkonto für Projektmanager**: Frühere Fassungen von `database/project-management-system.sql` legten `pm@dohmeyer-systems.de` mit dem Passwort `password` an. Auf dem Server prüfen und löschen: `DELETE FROM users WHERE id = 'pm-001';`
5. **Debug-/Testskripte**: `debug-query.php`, `debug-discord-bots.php`, `test-token.php` und `test_existing_sevdesk_order.php` sind aus dem Repository entfernt; auf dem Produktivserver ebenfalls löschen.

**Funktional**

6. **Defekte Dateinamen**: `includes/BannerService.php#U200e` und `lang/de_webspace.php#U200e` – im Original-ZIP mit unsichtbarem Zeichen U+200E am Ende. Folge: die deutschen Webspace-Übersetzungen werden nicht geladen (`language.php` sucht `de_*.php`). `BannerService` ist zusätzlich in `includes/functions.php` definiert, dort also folgenlos.
7. **Unvollständiges DB-Schema**: Basistabellen (`users`, `orders`, `services`, `invoices` …) fehlen als SQL. Ein Dump vom Produktivserver (`mysqldump --no-data`) sollte nach `database/` übernommen werden.
8. **Altlasten**: sevDesk-Testskripte, `pages/legal/legals.zip`, `uploads/nova.zip`, leeres `attached_assets/`.
9. **Zustimmungen bei Bestellungen nicht gespeichert**: Webspace und Discord-Bot verlangen AGB und den früheren Beginn vor Ende der Widerrufsfrist (beides auf dem Server geprüft), gespeichert wird beides nicht. Als Nachweis bräuchte es Spalten mit Zeitpunkt und Text-Version.
10. **`db_only` beim Plesk-Passwort**: `includes/subscriptions.php` (Zeile 538) und `pages/admin/webspace.php` (Zeilen 134, 187) werten ein Ergebnis mit `db_only` noch als Erfolg; das Passwort ist dann nur lokal geändert. Der Kundenbereich behandelt es bereits als Fehler.
11. **Offene Bot-Bestellungen**: Bricht jemand den Stripe Checkout ab, bleiben die Zeilen mit Status `pending` liegen (in der Liste unsichtbar); jedes neue Absenden legt neue an. Webspaces nehmen eine offene Bestellung derselben Adresse wieder auf.

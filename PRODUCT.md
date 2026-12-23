# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

**Zuerst kleine Unternehmen**: Selbstständige, Praxen, Handwerksbetriebe, Vereine. Sie brauchen eine Website, eine Web-App,
ein internes Werkzeug oder eine Schnittstelle zwischen ihren Systemen. Sie sind meist keine Techniker. Sie wollen
wissen, was es kostet, wer es baut und ob sie danach noch jemanden erreichen. Oft müssen sie die Ausgabe vor anderen
rechtfertigen, etwa vor Partnern, einem Vorstand oder der Steuerberatung, und brauchen dafür ein schriftliches Angebot
mit Positionen.

**Danach Gaming-Communitys**: Betreiber von Minecraft-Servern und Discord-Communitys. Für sie gibt es Plugins,
Server-Setup, Managed Minecraft und Hosting von Discord-Bots. Sie sind technisch versierter, preisbewusst und buchen
lieber feste Monatspakete als Projekte.

**Hosting-Kunden**: Webspace, Discord-Bot-Hosting, Domains und HostDesk-Lizenzen (ein Hosting-Panel für Anbieter).
Das Webspace-Reselling läuft auf einer eigenen Seite (dohmeyer-reseller.de) und gehört nicht zu dieser Website.

## Product Purpose

Dohmeyer Systems ist die Firmenwebsite und das Kundenportal von Phil Dohmeyer, Einzelunternehmer. Die Website soll
ernsthafte Projektanfragen bringen und Monatspakete verkaufen. Das Portal soll den Ablauf ohne Medienbruch abwickeln:
Anfrage, Angebot, Annahme, Rechnung, Zahlung und laufende Leistungen.

Erfolg heißt:

- Eine Anfrage kommt mit genug Angaben, um ein Angebot zu schreiben.
- Der Kunde nimmt das Angebot im Kundenbereich an, ohne nachzufragen.
- Ein Paket ist ohne Gespräch gebucht.

## Positioning

Ein Mensch statt einer Agentur. Wer anfragt, spricht immer mit dem, der den Code schreibt, auch Monate nach der
Übergabe. Vor dem Start gibt es ein schriftliches Angebot, entweder als Festpreis oder zum festen Stundensatz.
Kleinunternehmer nach § 19 UStG, deshalb sind alle Preise Endpreise.

## Operating Context

- **Projekte**:
  1. Der Kunde schickt über `/order` eine unverbindliche Anfrage. Ein Konto ist dafür nicht nötig, das Budget ist optional.
  2. Phil schreibt das Angebot im Admin-Bereich. Es wird in der Buchhaltung Haben festgeschrieben und per Mail mit PDF verschickt.
  3. Der Kunde nimmt es im Kundenbereich an oder lehnt es ab.
  4. Nach der Annahme erstellt Haben die Rechnung und verschickt sie per Mail. Bezahlt wird über Stripe.
- **Monatspakete** werden direkt gebucht, als Abo über Stripe Billing, monatlich kündbar. Rechnungen kommen aus Haben.
- **Hosting** wird automatisch eingerichtet: Plesk für Webspace, Pterodactyl für Bots. Domains gibt es nicht mehr hier, sondern bei SpectraHost.
- Support läuft über Tickets, auch ohne Login.
- Die Website ist zweisprachig, Deutsch zuerst und Englisch daneben.
- Phil bedient Kunden und Admin-Bereich allein. Wiederkehrende Aufgaben laufen als Cron-Jobs über Plesk.

## Capabilities and Constraints

- **Angebot** (`includes/service-catalog.php`) in drei Bereichen:
  - Webentwicklung & Software
  - Minecraft
  - Beratung & Audits
- **Preismodelle**:
  - „ab“-Preis für Projekte
  - Festpreis
  - Stundensatz (Kalkulationsbasis 60 €/Std.)
  - Monatspaket
- **Steuer**: Kleinunternehmerregelung (§ 19 UStG), auch für das Reselling. Jeder Preis zeigt denselben Hinweis
  „ohne USt. (§ 19 UStG)“. Nie „zzgl. MwSt.“ schreiben.
- **Discord**: nur Bot-Hosting. Individuelle Bot-Entwicklung wird nicht angeboten. Zusammenstellung von Gaming-PCs auch nicht.
- **Technik**: PHP 8 ohne Framework, MySQL/MariaDB, Apache mit `mod_rewrite` auf Plesk. Tailwind ist vorab gebaut, auf dem
  Server läuft kein Node.
- **Begriffe**: Kunden „fragen ein Projekt an“ und „buchen ein Paket“. Angebote werden „zahlungspflichtig angenommen“.
- **Offen**: Ein Gast, der ohne Konto anfragt, ist noch nicht mit einem späteren Konto verknüpft.

## Brand Commitments

- **Name**: Dohmeyer Systems.
- **Inhaber und einziger Entwickler**: Phil Dohmeyer.
- **Ansprache**: Kunden werden immer mit „Sie“ angesprochen.
- **Ich-Form**: Das Unternehmen spricht in der Ich-Form, nicht als „wir“ oder „kleines Team“. Der Ein-Personen-Betrieb
  ist die Stärke. Der bestehende Text nutzt noch „wir“ und muss umgestellt werden.
- **Ton**: ehrlich und konkret, ohne Agentur-Floskeln. Lieber eine unbequeme Einschätzung als eine teure Überraschung.

## Evidence on Hand

- **Referenzen**: Projekte pflegt Phil im Admin-Bereich unter Portfolio (Tabelle `projects`). Die Startseite zeigt sie nur,
  wenn sie als „featured“ markiert sind. Wie viele es in Produktion gibt, ist hier nicht bekannt.
- **Was fehlt**: Es gibt keine Kundenstimmen, keine Fallzahlen und keine Logos von Kunden. Nichts davon erfinden.
- **Rechtstexte**: Impressum, Datenschutz, AGB und Widerruf liegen unter `pages/legal/`.

## Product Principles

1. **Der Mensch ist das Angebot.** Wo Vertrauen entsteht, steht Phil mit Namen dahinter, nicht eine anonyme Firma.
2. **Verbindlich nur mit vollem Wissen.** Wer bucht oder annimmt, sieht vorher Umfang, Preis und Bedingungen.
3. **Anfragen ist kostenlos und ohne Risiko.** Bis zum Angebot entsteht nichts Verbindliches, und es wird nur gefragt,
   was für das Angebot nötig ist.
4. **Preise ehrlich und vollständig.** Endpreise mit Einheit, ein einziger Steuerhinweis, keine Lockpreise.
5. **Nichts versprechen, was es nicht gibt.** Jede Leistung, die die Website nennt, lässt sich auch anfragen oder buchen.

## Accessibility & Inclusion

Ziel ist WCAG 2.1 AA:

- Kontrast mindestens 4,5:1 für Text und 3:1 für Ränder von Feldern.
- Klickflächen mindestens 44 px.
- Alles mit der Tastatur bedienbar und mit sichtbarem Fokus.
- Bei reduzierter Bewegung wird nur ein- und ausgeblendet, nichts verschoben.
- Kunden nutzen die Seite oft auf dem Handy. Formulare verwenden deshalb 16 px Schrift, damit iOS beim Antippen nicht zoomt.

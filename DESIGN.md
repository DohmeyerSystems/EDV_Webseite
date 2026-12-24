---
name: Dohmeyer Systems
description: Navy & Gold – Website und Kundenportal eines Einzelentwicklers
colors:
  marineblau-tief: "#060D18"
  marineblau-nacht: "#0A1424"
  marineblau: "#0F1D33"
  marineblau-hover: "#16284A"
  marineblau-hell: "#1F3A66"
  champagner: "#D6B370"
  champagner-hell: "#E2C487"
  champagner-dunkel: "#8A6A2C"
  tinte: "#0E1A2B"
  grau-text: "#556274"
  grau-auf-dunkel: "#A8B3C5"
  papier: "#F4F6F9"
  weiss: "#FFFFFF"
  flaeche-hell: "#EEF1F6"
  linie: "#E1E6EE"
  linie-hover: "#C9D2E0"
  linie-feld: "#8A94A6"
  fehler: "#B91C1C"
  tinte-leise: "#3A4A63"
  flaeche-alt: "#F8FAFC"
  info-flaeche: "#F2F5FA"
  champagner-flaeche: "#F4ECDC"
  champagner-text: "#6B5222"
  erfolg-flaeche: "#E7F8EE"
  erfolg: "#15803D"
  hinweis-flaeche: "#FBF7EE"
  hinweis-linie: "#EBDDBF"
  hinweis-text: "#4D3B18"
  warnung: "#9A3412"
  fehler-flaeche: "#FEF2F2"
  fehler-linie: "#FECACA"
  fehler-text: "#991B1B"
  fehler-auf-dunkel: "#FCA5A5"
  fehler-icon-flaeche: "#FEE2E2"
  warnung-flaeche: "#FFF1E6"
  warnung-linie: "#FED7AA"
  erfolg-linie: "#BBF7D0"
  marineblau-toenung: "#E3E9F2"
  label-auf-dunkel: "#8A97AD"
  code-schluesselwort: "#8FB4F0"
  code-kommentar: "#6F7D93"
typography:
  display:
    fontFamily: "Plus Jakarta Sans, Inter, system-ui, sans-serif"
    fontSize: "clamp(34px, 5.4vw, 68px)"
    fontWeight: 800
    lineHeight: 1.04
    letterSpacing: "-0.015em"
  headline:
    fontFamily: "Plus Jakarta Sans, Inter, system-ui, sans-serif"
    fontSize: "42px"
    fontWeight: 800
    lineHeight: 1.25
    letterSpacing: "-0.015em"
  title:
    fontFamily: "Plus Jakarta Sans, Inter, system-ui, sans-serif"
    fontSize: "21px"
    fontWeight: 700
    lineHeight: 1.3
    letterSpacing: "-0.015em"
  body:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "16px"
    fontWeight: 400
    lineHeight: 1.625
  body-small:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "15px"
    fontWeight: 400
    lineHeight: 1.5
  label:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "14px"
    fontWeight: 600
    lineHeight: 1.4
  caption:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "13px"
    fontWeight: 600
    lineHeight: 1.3
  overline:
    fontFamily: "Inter, system-ui, sans-serif"
    fontSize: "11px"
    fontWeight: 700
    lineHeight: 1.3
    letterSpacing: "0.1em"
  mono:
    fontFamily: "JetBrains Mono, ui-monospace, monospace"
    fontSize: "14px"
    fontWeight: 400
    lineHeight: 1.6
rounded:
  chip: "6px"
  control: "8px"
  meldung: "10px"
  menue: "12px"
  karte: "14px"
  dialog: "16px"
  band: "20px"
  pille: "999px"
spacing:
  rand: "clamp(16px, 4vw, 40px)"
  feld: "14px"
  karte: "28px"
  dialog: "24px"
  abschnitt: "64px"
  abschnitt-gross: "96px"
components:
  button-gold:
    backgroundColor: "{colors.champagner}"
    textColor: "{colors.tinte}"
    rounded: "{rounded.control}"
    padding: "12.8px 22.4px"
    height: "48px"
  button-gold-hover:
    backgroundColor: "{colors.champagner-hell}"
    textColor: "{colors.tinte}"
  button-navy:
    backgroundColor: "{colors.marineblau}"
    textColor: "{colors.weiss}"
    rounded: "{rounded.control}"
    padding: "12.8px 22.4px"
    height: "48px"
  button-navy-hover:
    backgroundColor: "{colors.marineblau-hover}"
  button-light:
    backgroundColor: "{colors.flaeche-hell}"
    textColor: "{colors.tinte}"
    rounded: "{rounded.control}"
    height: "48px"
  button-ghost-dark:
    backgroundColor: "transparent"
    textColor: "{colors.weiss}"
    rounded: "{rounded.control}"
    height: "48px"
  button-sm:
    height: "44px"
    padding: "10.4px 17.6px"
  card:
    backgroundColor: "{colors.weiss}"
    rounded: "{rounded.karte}"
    padding: "{spacing.karte}"
  input:
    backgroundColor: "{colors.weiss}"
    textColor: "{colors.tinte}"
    rounded: "{rounded.control}"
    padding: "10px 14px"
    height: "46px"
  chip-dark:
    textColor: "{colors.grau-auf-dunkel}"
    rounded: "{rounded.chip}"
    padding: "6px 10px"
  filter:
    backgroundColor: "{colors.flaeche-hell}"
    textColor: "{colors.tinte}"
    rounded: "{rounded.pille}"
    height: "44px"
  filter-active:
    backgroundColor: "{colors.marineblau}"
    textColor: "{colors.weiss}"
  alert-info:
    backgroundColor: "#F2F5FA"
    textColor: "{colors.marineblau-hover}"
    rounded: "{rounded.meldung}"
    padding: "14px 16px"
  dialog:
    backgroundColor: "{colors.weiss}"
    textColor: "{colors.tinte}"
    rounded: "{rounded.dialog}"
    padding: "{spacing.dialog}"
    width: "min(560px, calc(100vw - 32px))"
  sidebar:
    backgroundColor: "{colors.marineblau-nacht}"
    textColor: "#DCE3EE"
    width: "256px"
---

# Design System: Dohmeyer Systems

## Overview

**Creative North Star: „Büro bei Nacht“**

Dunkles Marineblau, und in einem Fenster brennt warmes Licht: Einer arbeitet noch an Ihrem Projekt. Das System ist
ruhig und seriös, die dunklen Flächen tragen die Marke (Navigation, Hero, Seitenleiste, Fußzeile). Champagner ist das
eine Licht. Es ist selten und markiert, wohin der Blick gehen soll und wo etwas Verbindliches passiert.

Inhalte stehen auf hellem Papiergrau in weißen Karten. Die Dichte ist mittel: großzügige Abschnitte auf den
öffentlichen Seiten, kompaktere Listen im Kundenbereich. Bedienelemente sind griffig und direkt. Buttons geben beim
Drücken sichtbar nach, verlinkte Karten heben sich unter der Maus. Bewegung ist kurz, kräftig abgebremst und nie
Selbstzweck.

Das System dient einer Person, nicht einer Agentur. Es soll handfest wirken, nicht nach Template. Abgelehnt sind
Farbverläufe, schwebende Blobs, Glitzer-Effekte, Labels über jeder Überschrift und Seitenstreifen an Meldungen.

**Key Characteristics:**
- Marineblau als Raum, Champagner als einziges Licht
- Weiße Karten auf Papiergrau, fast flach in Ruhe
- Plus Jakarta Sans für Überschriften (extrabold), Inter für alles andere
- Griffiges Feedback: Druck, Anheben, kräftige Ease-out-Kurven
- Barrierefrei als Grundlage: Kontrast AA, 44-px-Ziele, sichtbarer Fokus

## Colors

Ein Raum aus Marineblau-Stufen, ein warmes Champagner-Licht, neutrales Papiergrau für Inhalte.

### Primary
- **Marineblau** (marineblau): Hauptfläche für Hero, Aktionsband und Menüs. Außerdem Fläche des Navy-Buttons, aktive Filter und Häkchen in Formularen.
- **Marineblau Nacht** (marineblau-nacht): Navigation, Fußzeile und die Seitenleiste des Kundenbereichs. Die dunkelste Fläche, die man großflächig sieht.
- **Marineblau Tief** (marineblau-tief): Tiefster Ton für Code-Fenster und Ränder dunkler Elemente.
- **Marineblau Hover** (marineblau-hover): Hover des Navy-Buttons und Text in Info-Meldungen.
- **Marineblau Hell** (marineblau-hell): Fokusrahmen auf hellem Grund, Links in Formularen, Rand gewählter Auswahlkarten.

### Secondary
- **Champagner** (champagner): Fläche des Gold-Buttons, die Fokusfarbe auf dunklem Grund, Textmarkierung und Akzente auf Marineblau (Häkchen, Wellenlinie).
- **Champagner Hell** (champagner-hell): Hover des Gold-Buttons. Aktive und gehoverte Links in der Navigation.
- **Champagner Dunkel** (champagner-dunkel): Champagner als Text oder Icon auf hellem Grund. Das helle Champagner erreicht dort nur etwa 2:1.

### Neutral
- **Tinte** (tinte): Text auf hellem Grund und Text auf dem Gold-Button.
- **Grau-Text** (grau-text): Nebentext, Hinweise und Beschreibungen auf Weiß (4,5:1).
- **Grau auf Dunkel** (grau-auf-dunkel): Nebentext auf Marineblau.
- **Papier** (papier): Seitenhintergrund.
- **Weiß** (weiss): Karten, Dialoge und Eingabefelder.
- **Fläche hell** (flaeche-hell): heller Button und Filter in Ruhe.
- **Linie** (linie): Rand von Karten.
- **Linie Hover** (linie-hover): Rand beim Hover und für geöffnete Details.
- **Linie Feld** (linie-feld): Rand von Eingabefeldern und Auswahlkarten (3:1 auf Weiß).
- **Fehler** (fehler): Feldfehler und ungültige Felder (6,5:1 auf Weiß).
- **Tinte leise** (tinte-leise): längerer Fließtext neben Tinte. **Fläche alt** (flaeche-alt): Produktkarten auf weißem Grund.
- **Champagner-Fläche** und **Champagner-Text**: Badges wie „Beta“.

### Status
Jeder Status hat Fläche, Rahmen und Text, nie nur eine Farbe: Erfolg (bezahlt, aktiv), Hinweis (braucht eine Aktion von
Ihnen, z. B. Lizenz eintragen), Warnung (überfällig) und Fehler. Auf Marineblau steht Fehler als „Fehler auf Dunkel“.

Im Code stehen alle Farben als `--ds-*`-Variable in `assets/css/ds-theme.css` (z. B. `--ds-muted`, `--ds-note-bg`,
`--ds-danger-ink`). Inline-Styles verwenden `var(--ds-…)`, keine Hex-Werte.

Ältere Seiten nutzen Tailwind-Farben. Der Build in `tools/tailwind/tailwind.config.js` mappt sie um:
- blue, sky, primary, indigo, purple und violet werden zu Marineblau-Stufen.
- yellow, amber, orange, pink und rose werden zu Champagner-Stufen.

Neue Seiten verwenden direkt `navy-*` und `gold-*` oder die `--ds-*`-Variablen.

### Named Rules
**Die Ein-Licht-Regel.** Champagner als Fläche gibt es nur für die eine verbindliche Hauptaktion einer Ansicht: Projekt
anfragen, Paket buchen, Angebot zahlungspflichtig annehmen. Zweitrangige Aktionen sind Navy, hell oder Ghost. Zwei
Gold-Buttons nebeneinander sind ein Fehler. Daraus folgt:
- Der Anfrage-Knopf in der Navigation ist hell (Ghost), solange ein anderer Gold-Knopf im Bild ist, sonst gold
  (`data-nav-cta="auto"`). Seiten mit eigener verbindlicher Aktion (Service-Abo, Checkout) setzen `$navCta = 'ghost'`,
  auf /order fehlt er (`none`). Im offenen Handy-Menü steht kein zweiter Gold-Knopf.
- Listen mit vielen gleichen Aktionen (Bezahlen je Rechnung) sind Navy, nicht Gold.
- Im Kundenbereich ist der Kopfknopf „Projekt anfragen“ hell. Gold trägt die offene verbindliche Aktion: zuerst ein
  Angebot („Prüfen und annehmen“), sonst offene Rechnungen.

**Die Fokus-Regel.** Der Fokusrahmen ist auf hellem Grund Marineblau Hell, auf dunklem Grund Champagner. Champagner auf
Weiß ist zu schwach. Ein Gold-Button auf dunklem Grund bekommt einen weißen Rahmen, weil ein Champagner-Rahmen mit
seiner Fläche verschwimmt.

## Typography

**Display Font:** Plus Jakarta Sans (mit Inter, system-ui)
**Body Font:** Inter (mit system-ui, -apple-system, Segoe UI)
**Label/Mono Font:** JetBrains Mono, nur für Code und technische Werte

**Character:** Plus Jakarta Sans in 800 gibt den Überschriften Gewicht und etwas Wärme, Inter bleibt neutral und gut
lesbar. Mono ist Inhalt, nie Dekoration.

### Hierarchy
- **Display** (800, clamp(34px, 5.4vw, 68px), 1.04): nur die H1 im Hero der Startseite.
- **Headline** (800, 42px ab md, 30px darunter, 1.25): H2 der Abschnitte. Die H1 der Unterseiten und des Kundenbereichs liegt bei 30px.
- **Title** (700, 21px, 1.3): Titel in Karten und Dialogen.
- **Body** (400, 16px, 1.625): Fließtext. Beschreibungen in Karten 15px. Fließtext aus der Datenbank höchstens 72ch breit.
- **Label** (600, 14px): Feldbeschriftungen, Button-Text (15px, ab `ds-btn--sm` 14px) und Navigation.
- **Body Small** (400, 15px): Beschreibungen unter Überschriften und in Karten, Titel in Listenzeilen (dann 600).
- **Caption** (600, 13px): Chips und Status-Chips.
- **Kleintext** (400, 12px, `text-xs`): Hilfszeilen unter Feldern, Metadaten in Listen, Fußnoten zum Preis.
- **Abzeichen** (700, 11px, Großbuchstaben mit Laufweite): „LIVE“, „In Arbeit“, Hervorhebung an Karten. 10px nur für
  Zähler in der Seitenleiste und kleine Pfeil-Icons. Kleiner als 10px gibt es nicht.
- Die Stufen sind 16 / 15 / 14 / 13 / 12 / 11: Fließtext, Karte, Label, Chip, Kleintext, Abzeichen. Neue Größen
  dazwischen nicht einführen.
- **Overline** (700, 11px, Versalien, 0.1em): nur die Gruppenlabels der Seitenleiste auf Marineblau Nacht.

### Named Rules
**Die Keine-Dachzeilen-Regel.** Über Überschriften steht kein Versal-Label (Eyebrow). Die Überschrift trägt selbst.
`ds_hero()`, `ds_section_head()` und `ds_auth_open()` ignorieren den Parameter dafür.

**Die Umbruch-Regel.** Überschriften verwenden `text-wrap: balance`, Absätze und Listen `text-wrap: pretty`. Einzelwörter allein in der letzten Zeile werden nicht geduldet.

**Die Satzzeichen-Regel.** Plus Jakarta Sans lässt vor Komma, Punkt, Ausrufe- und Fragezeichen viel Raum, bei enger
Laufweite sieht das aus wie ein Leerzeichen. `ds_tight_punctuation()` setzt diese Zeichen in Display-Überschriften
(`h1`/`h2` mit `font-display`) in `.ds-punct` (−0,08em). `templates/layout.php` wendet es auf den ganzen Seiteninhalt an.

**Die Ziffern-Regel.** Schrittnummern und Zahlen im Fließtext stehen in Inter mit `tabular-nums`, nie in Mono.

**Die 16-px-Regel.** Eingabefelder haben immer 16px Schrift. Sonst zoomt iOS beim Antippen.

## Layout

- **Container:** höchstens 1240px breit, mit Seitenrand clamp(16px, 4vw, 40px), über `.ds-container`.
- **Abschnitte:** 64px Abstand oben und unten, ab md 96px. Aufeinanderfolgende Abschnitte mit gleichem Hintergrund
  verzichten oben auf den Abstand.
- **Raster:** Karten stehen in `auto-fit`-Rastern mit Mindestbreite (meist `minmax(min(100%, 300px), 1fr)`). Auf
  schmalen Bildschirmen werden sie so einspaltig, ohne eigene Breakpoints.
- **Breakpoints:** Tailwind-Standard (640, 768, 1024, 1280).
- **Kundenbereich:** 256px breite Seitenleiste in Marineblau Nacht. Unter 1024px fährt sie als Schublade herein.
- **Handy:** Buttons dürfen unter 640px umbrechen statt die Seite zu verbreitern. Keine Seite scrollt bei 390px seitlich.
- **Kartenabstand:** im Inneren 28px, Lücken im Raster 20 bis 28px.

## Elevation & Depth

Tiefe entsteht zuerst durch Fläche: dunkles Marineblau gegen Papiergrau, weiße Karten mit feiner Linie. Schatten sind
eine Antwort auf Zustand, kein Dauerzustand.

### Shadow Vocabulary
- **Ruhe** (`box-shadow: 0 1px 2px rgba(14, 26, 43, .04)`): Karten in Ruhe. Kaum sichtbar.
- **Anheben** (`box-shadow: 0 18px 40px -22px rgba(14,26,43,.35)`): verlinkte Karten beim Hover, zusammen mit 2px nach oben.
- **Menü** (`box-shadow: 0 24px 48px rgba(0,0,0,.45)`): aufgeklappte Menüs auf Marineblau.
- **Dialog** (`box-shadow: 0 24px 64px rgba(10, 22, 45, .28)`): native Dialoge, über einem Backdrop mit rgba(10, 22, 45, .55).

### Named Rules
**Die Schatten-als-Antwort-Regel.** In Ruhe ist alles fast flach. Schatten erscheinen bei Hover, beim Aufklappen
eines Menüs und bei einem Dialog. Eine Karte mit großem Schatten in Ruhe ist ein Fehler.

## Shapes

Sanft gerundet, eine Leiter von Radien nach Größe des Elements:

| Radius | Wo |
|---|---|
| 6px | Chips, Navigationslinks |
| 8px | Buttons, Eingabefelder |
| 10px | Meldungen und Auswahlkarten |
| 12px | Menüs |
| 14px | Karten |
| 16px | Dialoge |
| 20px | Aktionsband |
| Pillenform (999px) | Filter und der Live-Status |

Ränder sind 1px voll umlaufend. Auf Marineblau liegt eine dezente Wellenlinie (`.ds-waves`) aus zwei blauen und einer
Champagner-Linie, sie ist das einzige wiederkehrende Ornament.

## Components

### Buttons
Griffig und direkt.
- **Shape:** sanft gerundet (8px), mindestens 48px hoch, klein (`ds-btn--sm`) mindestens 44px.
- **Gold:** Champagner mit Tinte. Nur für die verbindliche Hauptaktion (Ein-Licht-Regel).
- **Navy:** Marineblau mit Weiß. Starke Nebenaktion auf hellem Grund.
- **Hell:** Fläche hell mit Rand linie-hover. Ruhige Nebenaktion.
- **Ghost dunkel:** transparent mit halbweißem Rand. Nebenaktion auf Marineblau.
- **Gefahr (`ds-btn--danger`):** Weiß mit rotem Rand und roter Schrift, nie gefüllt. Für Ausschalten, Kündigen,
  Löschen; davor steht eine Bestätigung im Formular (Passwort, Code) oder inline im Dialog.
- **Hover / Focus / Active:**
  - Farbwechsel in 150ms.
  - Beim Drücken `scale(0.97)` in 160ms mit `--ease-out`.
  - Fokus nach der Fokus-Regel.
  - Gesperrt mit 55 % Deckkraft.
- **Beschriftung:** Verb und Folge, bei Verbindlichem ausdrücklich: „Angebot zahlungspflichtig annehmen“,
  „Zahlungspflichtig buchen – weiter zu Stripe“.

### Cards / Containers
- **Corner Style:** 14px.
- **Background:** Weiß auf Papier.
- **Shadow Strategy:** Ruhe-Schatten. Verlinkte Karten heben sich beim Hover um 2px mit dem Anheben-Schatten (nur bei
  feinem Zeiger), beim Drücken `scale(0.99)`.
- **Border:** 1px Linie, beim Hover Linie Hover.
- **Internal Padding:** 28px. Keine Karte in einer Karte. Innen gliedern Linien oder Flächen.

### Inputs / Fields
- **Style:** Weiß, 1px Linie Feld (3:1), 8px Radius, mindestens 46px hoch, 16px Schrift, Platzhalter #63728A.
- **Focus:** Rand Marineblau Hell plus 3px Ring rgba(31, 58, 102, .25).
- **Error:**
  - Rand in Fehlerrot.
  - Darunter `.ds-field-error` in 14px mit Icon, verknüpft über `aria-describedby`.
  - Oben eine Fehlerliste mit Sprungmarken.
- **Auswahlkarten (`.ds-choice`):** Radio oder Checkbox als ganze Fläche. Gewählt mit Rand Marineblau Hell und heller
  Tönung. Checkboxen 20px. Passt eine Option gerade nicht (Sprache nicht im gewählten Plan), ist sie `disabled` und
  sagt in der zweiten Zeile, warum.
- **Auswahlknopf (`.ds-choice-btn`):** ganze Fläche als `<button>`, wenn die Wahl sofort etwas öffnet (Vorlage im
  DNS-Assistenten), statt ein Formularwert zu sein.
- **Endung am Feld (`.ds-input-suffix`):** feste Endung rechts am Feld („.dohmeyer-systems.de“), grau hinterlegt,
  schrumpft nicht und wird bei Platzmangel mit „…“ gekürzt.
- **Bezahlte Bestellung:** Unter der Zusammenfassung zwei Pflicht-Checkboxen (AGB und Datenschutz; früherer Beginn vor
  Ende der Widerrufsfrist), beide auch auf dem Server geprüft. Der goldene Knopf heißt „Zahlungspflichtig bestellen –
  weiter zu Stripe“, darunter in 13px, wann abgebucht wird und wo die Zugangsdaten danach stehen. Fehlt die
  Rechnungsanschrift, steht oben ein Info-Hinweis mit Link ins Profil, der zurück zur Bestellung führt
  (`?return=…#rechnungsanschrift`), und der Knopf ist aus.

### Chips
- **Style:** auf Marineblau, 6% Weiß, Rand 12% Weiß, Text Grau auf Dunkel, 13px.
- Filter (`.ds-filter`) sind eigene Knöpfe: Pillenform, 44px hoch, an über `aria-pressed` (dann Marineblau mit Weiß).
  Jeder Filter zeigt seine Trefferzahl, eine `aria-live`-Zeile sagt das Ergebnis an, der Bereich steht in der URL
  (`/services?bereich=minecraft`), Links auf einen Bereich nutzen das.
- Lädt der Filter die Seite neu (Kundenbereich, z. B. `/dashboard/invoices?status=paid`), ist er ein Link mit
  `.ds-filter`, an über `aria-current="true"`. Filter mit 0 Treffern fallen weg, „Alle“ bleibt.
- **Status-Chip (`.ds-status`):** Pillenform, 13px/600, Text sagt den Zustand („Offen“, „Bezahlt“), die Farbe hilft
  nur. `--open` Champagner-Tönung, `--ok` Erfolg, `--danger` Fehler, `--warn` Warnung, `--muted` grau, ohne Zusatz
  Marineblau-Tönung.

### Reiter
- Reiter (`.ds-tabs`, `.ds-tab`) sind Links mit eigener URL (`?tab=messages`), aktiv über `aria-current="page"`: Tinte
  mit 2px-Strich unten in Marineblau, sonst gedämpft. 48px hoch, auf dem Handy waagerecht scrollbar.
- Eine Zahl am Reiter (`.ds-tab__count`) ist grau; Ungelesenes in Marineblau mit „neu“ für Screenreader.
- Ein unbekannter Reiter in der URL zeigt den ersten.
- Schalten Reiter nur Bereiche derselben Seite um (Domain verwalten), sind es Knöpfe mit `role="tab"` und
  `aria-selected`, gleich gestaltet; der Reiter steht im Hash (`#nameservers`), damit Neuladen und Links ihn behalten.
- **Zeilen mit vielen Werten (`.ds-dns-row`):** statt einer Tabelle ein Grid je Eintrag. Auf dem Handy oben Typ, Name
  und Aktionen, darunter der Inhalt über die volle Breite, darunter TTL und Priorität klein; ab `md` eine Zeile mit
  Kopfzeile (`--head`). Lange Werte brechen überall um.
- **Knopf nur mit Symbol (`.ds-icon-btn`):** 44px, grau, Name nur über `aria-label`; `--danger` für Löschen.

### Projekt: Schritte und Nachrichten
- **Schritte (`.ds-steps`):** Punkt links (28px), dazwischen eine 2px-Linie. Erledigt grün mit Haken, in Arbeit
  Marineblau mit Punkt, geplant leerer Ring, pausiert in Warnfarbe. Daneben Titel, Status-Chip, Termin in 13px.
- **Fortschritt:** ein Satz („2 von 4 Schritten erledigt“) und darunter ein 8px-Balken in Marineblau, keine Prozentzahl
  als Blickfang.
- **Nachrichten (`.ds-msgs`, `.ds-msg`):** eingelassene Fläche mit Rand, keine Karte. Eigene Nachrichten rechts in
  Marineblau, fremde links in Weiß mit Namen. Das Nachladen wartet, solange Text im Feld steht oder es den Fokus hat.
- **Datei-Knopf (`.ds-file-btn`):** heller Knopf mit unsichtbarem, aber fokussierbarem Dateifeld; die gewählten Namen
  stehen daneben.

### Navigation
- **Leiste:**
  - Marineblau Nacht.
  - Links 14px/500 in #DCE3EE.
  - Hover und aktive Seite in Champagner Hell.
  - Die aktive Seite trägt unten einen 2px-Strich in Champagner.
- **Menüs:**
  - Marineblau mit Menü-Schatten.
  - Öffnen aus Richtung des Auslösers in 150ms (`@starting-style`, `scale(0.97)`), Schließen sofort.
  - `aria-expanded` gesetzt, Escape schließt.
- **Handy:**
  - Burger-Menü, daneben immer ein kompakter Anfrage-Knopf („Anfragen“).
  - Im Kundenbereich fährt die Seitenleiste als Schublade herein (300ms, `--ease-drawer`). Sie hat oben ein eigenes X.
    Beim Öffnen geht der Fokus auf das X, beim Schließen zurück zum Menüknopf. Geschlossen ist sie `inert`, also weder
    per Tab erreichbar noch vorgelesen.
  - Footer-Links stehen auf dem Handy ohne Abstand, dafür 44px hoch (`.ds-footer-links`).
- **Seitenleiste aktiv:** Tönung in Champagner, Text Champagner Hell, halbfett. Kein Strich an der Seite.
- **Kundenbereich:** Navigation und Übersicht zeigen nur Produktarten, die der Kunde nutzt (`customerProductUsage()`).
  Die Seitenleiste hat vier Gruppen; die erste ohne Label, ihr erster Eintrag heißt „Übersicht“, danach Meine
  Leistungen, Konto, Weitere. Abmelden ist neutral, nicht rot. Auf der Website heißt der Link „Kundenbereich“.
  Die Übersicht beginnt mit einer Zeile Begrüßung, darunter stehen die Hinweise als nächster Schritt. Kennzahl-Kacheln
  gibt es nicht; ist nichts offen, sagt eine Zeile „Alles erledigt.“
- **Kundenbereich, Seiten:** kein „Zurück zum Dashboard“ (die Seitenleiste ist immer da). Seitentitel und Eintrag in
  der Seitenleiste heißen gleich („Sicherheitsprotokoll“). Listen sind eine Karte mit
  Zeilen: Titel und Status-Chip oben, darunter Nummer und Datum, rechts Betrag (`whitespace-nowrap`) und Aktionen als
  `ds-btn--sm`. Formulare stehen in Karten ohne innere Karte; der Knopf sitzt links unter den Feldern, nicht über die
  volle Breite.
- **Externe Ziele:** Links auf eigene andere Websites (Reseller) tragen das Icon `fa-arrow-up-right-from-square` und für
  Screenreader „(eigene Website: Domain)“.
- **Seitentitel:** „Seite – Bereich – Dohmeyer Systems“ mit Halbgeviertstrich. `formatPageTitle()` in den Layouts
  vereinheitlicht, was Seiten in `$pageTitle` setzen.
- **Anmeldung mit Ziel:** `/login?redirect=/pfad` führt nach der Anmeldung dorthin zurück (nur Pfade dieser Website,
  `loginRedirectPath()`) und sagt in einem Satz, wofür die Anmeldung nötig ist.
  Der Kopfknopf „Projekt anfragen“ ist dort nicht gold, weil er vom Vorhaben wegführt. Seiten zum Buchen sind
  auch abgemeldet sichtbar (Paket, Preis, Bedingungen); statt des Formulars steht „Konto anlegen und buchen“ (gold)
  und „Ich habe schon ein Konto“, beide mit dem Ziel.
- **Kosten vor der Zustimmung:** Abbuchung und Kündigung stehen in einem getönten Block über den Pflicht-Häkchen,
  nicht unter dem Gold-Knopf. Vor einer verbindlichen Annahme steht, an wen die Rechnung geht („Rechnung an …“, mit
  „ändern“, wenn die Anschrift aus dem Profil kommt).

### Meldungen
- Voll umrandet und getönt, nie mit Seitenstreifen: Fehler rot, Erfolg grün, Info Marineblau-Tönung.
- Radius 10px, 15px Schrift, Icon links.

### Dialog
- Nativer `<dialog class="ds-dialog">`. Der Browser übernimmt Fokusfalle, Escape und Modal-Semantik.
- Größe und Rand: 560px breit, 16px Radius.
- Schließen-Knopf 44px, ein Klick auf den Backdrop schließt.
- Animation: Einblenden in 250ms aus `scale(.96) translateY(8px)`, Ausblenden in 150ms.
- Rückfragen (z. B. „Wirklich ablehnen?“) stehen inline im Dialog, nie als zweiter Dialog darüber.
- **Bestätigen:** Folgenreiche Aktionen (Bot stoppen, Plan wechseln, Abo kündigen) fragen in einem kleinen Dialog mit
  Titel als Frage, einem Satz zu den Folgen (Datum, Betrag) und zwei Knöpfen; der bestätigende rechts, bei Kündigen
  `--danger`. Escape oder Abbrechen löst nichts aus. Harmlose Aktionen (Bot starten) fragen nicht.
- Das Ergebnis steht danach in einer Meldung oben auf der Seite (`role="status"`), nicht in einem Toast.

### Belege und Person
- **Echte Arbeit statt Deko:** Der Hero zeigt den reinen Screenshot eines Referenzprojekts (`…-start.webp`) im
  Browserrahmen (`.ds-hero-shot`), mit Adresse oben und Projektkarte unten links. Kein Code als Kulisse.
  Auf dem Handy (unter `sm`) steht statt des Bildes eine kompakte Projektkarte unter den Knöpfen: Vorschaubild,
  Name, LIVE, „Von mir umgesetzt · ansehen“.
- **Ein Mensch:** Der Block „Ich bin Phil Dohmeyer.“ zeigt Foto (`/assets/img/phil-dohmeyer.webp`, 4:5), Rolle mit Ort
  und drei Versprechen. Ohne Foto stehen die Initialen in Champagner auf Marineblau (`.ds-monogram`).
- **Linien auf Hell:** Gold als Linie oder Akzent auf heller Fläche ist immer Champagner Dunkel (`--ds-gold-dark`);
  helles Champagner nur auf Marineblau.
- **Referenzen:** Karten mit Bild 16:10, Name als `h3`, Status („LIVE“ oder „In Arbeit“) und drei Techniken.
- **Status LIVE:** `.ds-live` (helles Grün) nur auf Marineblau. Auf heller Fläche `.ds-live ds-live--light` (Erfolgsgrün
  auf hellem Grün, 4,5:1).
- **Kartentitel:** Titel von Karten sind Überschriften (`h3` unter dem `h2` des Abschnitts), keine `strong`. Auf den
  Seiten für das Kundenkonto ist der Titel der Formularkarte das `h1`; die Seitenleiste daneben fehlt auf dem Handy.

### Cookie-Banner
- „Nur notwendige“ und „Alle akzeptieren“ sind gleich gewichtet (beide weiß, nebeneinander). Einstellungen und
  Datenschutz stehen als Links im Text. Auf dem Handy höchstens ein Viertel der Höhe.

### Ankündigungs-Banner
- Leiste über der Navigation, Inhalt in derselben Breite wie die Navigation (1240px), 14px, auf dem Handy 13px.
- Info ist Marineblau Nacht mit Champagner-Icon und wirkt wie ein Teil des Kopfs. Warnung, Fehler und Erfolg
  nutzen die hellen Status-Flächen (Fläche, Linie, Text) und fallen bewusst auf.
- Icons aus Font Awesome, keine Emoji. Keine Verläufe, Schatten oder pulsierenden Icons. Schließen ist ein
  44px-Symbolknopf mit `aria-label`.
- Code an einer Stelle: `includes/site-banner.php`, auch für die Vorschau im Admin.

### Leistungskarten (/services)
- Knopf immer Navy, beschriftet nach Preismodell: „Paket buchen“, „Festpreis anfragen“, „Projekt anfragen“,
  „Beratung anfragen“. Gold bleibt dem Formular dahinter.
- Auf dem Handy drei Leistungspunkte, der Rest hinter „Alle Leistungen zeigen (+n)“. Die Filterleiste bleibt unter der
  Navigation stehen und scrollt quer.
- Karten tragen keine Bereichszeile über dem Titel; den Bereich sagen Filter und Blocküberschrift. Die Startseite zeigt
  je Bereich eine Karte (drei), der Rest steht auf /services.
- Technik steht als Satz in den FAQ, nicht als Chip-Wand. FAQ wiederholen nicht, was der Ablauf schon zeigt.
- Klartext zuerst, Fachbegriff in Klammern dahinter: „Typische Sicherheitslücken (nach OWASP Top 10)“. Minecraft-Begriffe
  wie Paper oder Spigot bleiben, die Zielgruppe kennt sie.

### Preis
- `priceTaxNote()` gibt den einen Steuerhinweis aus: „ohne USt. (§ 19 UStG)“ am Preis, als Satz unter einer
  Preisliste „Alle Preise ohne USt. (§ 19 UStG).“
- Preise stehen mit Einheit da (€, € / Monat, € / Std.), „ab“ nur bei Projekten. Stundenpreise tragen „Stundensatz“,
  Pakete „Festpreis“, Abos „Abo“.
- Ein Festpreis-Paket, das erst angefragt wird, sagt darunter, warum: erst prüfen, dann Angebot zum Festpreis.
- Weicht ein Angebot vom Listen-Stundensatz ab, steht die Begründung als „Hinweis zum Angebot“ beim Kunden und im
  Beleg; ohne Begründung lässt der Admin das Angebot nicht raus.

## Do's and Don'ts

### Do:
- **Do** Champagner-Flächen nur für die eine verbindliche Hauptaktion einer Ansicht verwenden (Ein-Licht-Regel).
- **Do** die Easing-Variablen nehmen: `--ease-out` (cubic-bezier(0.23, 1, 0.32, 1)) für Ein- und Ausblenden und Feedback, `--ease-in-out` für Bewegung, `--ease-drawer` für Schubladen. UI-Bewegung bleibt unter 300ms, Dialoge und Schubladen bis 300ms.
- **Do** Hover-Bewegung nur bei feinem Zeiger: `@media (hover: hover) and (pointer: fine)`.
- **Do** bei `prefers-reduced-motion` nur blenden und nichts verschieben oder skalieren.
- **Do** Klickziele mindestens 44px groß machen, Text mindestens 4,5:1, Feldränder mindestens 3:1.
- **Do** neue Tailwind-Klassen mit `npm run build:css` bauen und die gebaute `assets/css/tailwind.css` einchecken.
- **Do** Farben über `--ds-*`-Variablen oder `navy-*`/`gold-*`-Klassen setzen.
- **Do** dem Attribut `hidden` vertrauen: `[hidden]` gewinnt immer gegen `display` aus Klassen.

### Don't:
- **Don't** ein Versal-Label über eine Überschrift setzen (Keine-Dachzeilen-Regel).
- **Don't** Meldungen oder Karten mit farbigem Seitenstreifen kennzeichnen.
- **Don't** Farbverläufe, Verlaufstext, Blobs oder Glow einsetzen.
- **Don't** Karten in Karten schachteln.
- **Don't** Karten in Ruhe mit großem Schatten zeigen.
- **Don't** Champagner als Text oder Rahmen auf Weiß verwenden, dafür gibt es Champagner Dunkel.
- **Don't** einen verbindlichen Abschluss in Navy und einen anderen in Gold gestalten.
- **Don't** Hex-Farben inline im `style` schreiben. Die Fokusfarbe auf dunklem Grund hängt noch am Style-String (`[style*="background:var(--ds-navy-800)"]`); eine dunkle Fläche schreibt ihren Hintergrund deshalb genau so, ohne Leerzeichen.
- **Don't** Monospace oder Code-Fenster als Dekoration einsetzen.
- **Don't** Flaggen-Emoji für Sprachen verwenden.

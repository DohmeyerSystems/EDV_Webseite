<?php
/**
 * Datenschutzerklärung. Fristen hier und in cron/data-retention.php, cron/security-log-cleanup.php,
 * includes/contracts.php (CANCELLATION_IP_KEEP_DAYS) gemeinsam ändern.
 */
$pageTitle = 'Datenschutzerklärung – Dohmeyer Systems';
$pageDescription = 'Welche Daten Dohmeyer Systems verarbeitet, wo sie liegen, wie lange sie bleiben und welche Rechte Sie haben.';

const PRIVACY_VERSION = '31.12.2026';

$a = fn(string $href, string $text) => '<a href="' . $href . '" class="underline underline-offset-2"' . (str_starts_with($href, 'http') ? ' target="_blank" rel="noopener noreferrer"' : '') . '>' . $text . '</a>';
$mailDs = $a('mailto:datenschutz@dohmeyer-systems.de', 'datenschutz@dohmeyer-systems.de');

$sections = [
    ['verantwortlicher', 'Verantwortlicher', <<<HTML
        <p>Verantwortlich für die Verarbeitung personenbezogener Daten auf dieser Website ist:</p>
        <p class="ds-card p-5" style="margin-top:.75em">
            <strong>Dohmeyer Systems</strong> (Einzelunternehmen), Inhaber Phil Dohmeyer<br>
            Im Grützeberg 2, 31535 Neustadt am Rübenberge, Deutschland<br>
            Telefon: {$a('tel:' . SITE_PHONE_TEL, SITE_PHONE)}<br>
            E-Mail: {$a('mailto:vertrieb@dohmeyer-systems.de', 'vertrieb@dohmeyer-systems.de')}
        </p>
        <p>Einen Datenschutzbeauftragten habe ich nicht bestellt, weil die gesetzlichen Voraussetzungen dafür nicht vorliegen.
           Fragen zum Datenschutz und Anträge zu Ihren Rechten schicken Sie bitte an $mailDs.</p>
    HTML],

    ['ueberblick', 'Überblick und Rechtsgrundlagen', <<<HTML
        <p>Ich verarbeite personenbezogene Daten, um diese Website bereitzustellen, Anfragen zu beantworten, Verträge zu erfüllen,
           Zahlungen abzuwickeln und meine gesetzlichen Pflichten zu erfüllen. Ich verkaufe keine Daten und nutze sie nicht für Werbung durch Dritte.</p>
        <p>Rechtsgrundlagen sind je nach Zweck:</p>
        <ul>
            <li>Art. 6 Abs. 1 lit. a DSGVO: Ihre Einwilligung (z. B. Webanalyse, Benachrichtigungen der Statusseite)</li>
            <li>Art. 6 Abs. 1 lit. b DSGVO: Vertrag oder vorvertragliche Anfrage (z. B. Kundenkonto, Projekt, Abo)</li>
            <li>Art. 6 Abs. 1 lit. c DSGVO: gesetzliche Pflicht (z. B. Aufbewahrung von Rechnungen, Kündigungsbestätigung)</li>
            <li>Art. 6 Abs. 1 lit. f DSGVO: mein berechtigtes Interesse (z. B. sicherer Betrieb, Schutz vor Missbrauch)</li>
        </ul>
        <p>Für das Speichern und Auslesen von Informationen auf Ihrem Gerät gilt zusätzlich § 25 TDDDG: Technisch notwendige Speicherungen
           erfolgen nach § 25 Abs. 2 Nr. 2 TDDDG, alle anderen nur mit Ihrer Einwilligung (§ 25 Abs. 1 TDDDG).</p>
    HTML],

    ['hosting', 'Hosting, Server-Logdateien und Sicherungen', <<<HTML
        <p><strong>Rechenzentrum.</strong> Diese Website, der Webspace- und Mailserver und die Server für Discord-Bots laufen auf meinen Servern im
           Rechenzentrum der SkyLink Data Center in Eygelshoven, Niederlande (EU). Die Daten verlassen dabei die EU nicht.</p>
        <p><strong>Server-Logdateien.</strong> Bei jedem Aufruf speichert der Webserver automatisch IP-Adresse, Datum und Uhrzeit, aufgerufene Adresse,
           übertragene Datenmenge, Statuscode, die zuvor besuchte Seite (Referrer) und die Angaben Ihres Browsers (User-Agent). Ich brauche diese Daten,
           um Fehler zu finden und Angriffe abzuwehren. Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO. Die Logdateien werden nach <strong>14 Tagen</strong> gelöscht.</p>
        <p><strong>Sicherungen.</strong> Damit bei einem Ausfall nichts verloren geht, sichere ich die Server regelmäßig auf Speicher der
           Hetzner Online GmbH, Industriestr. 25, 91710 Gunzenhausen, in Rechenzentren in der EU. Die Sicherungen werden rollierend überschrieben, spätestens nach 30 Tagen; gelöschte Daten
           verschwinden damit auch aus den Sicherungen. Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO (Verfügbarkeit und Wiederherstellbarkeit) und Art. 32 DSGVO.</p>
        <p>Mit SkyLink und Hetzner bestehen Verträge zur Auftragsverarbeitung nach Art. 28 DSGVO.</p>
    HTML],

    ['schriften', 'Schriften und Symbole', <<<HTML
        <p>Schriften (Inter, Plus Jakarta Sans, JetBrains Mono) und Symbole (Font Awesome) liegen auf meinem eigenen Server.
           Beim Aufruf der Website wird dafür keine Verbindung zu Google, cdnjs oder anderen Anbietern aufgebaut.</p>
    HTML],

    ['cookies', 'Cookies, Speicher im Browser und Einwilligung', <<<HTML
        <p><strong>Technisch notwendig</strong> (ohne Einwilligung, § 25 Abs. 2 Nr. 2 TDDDG):</p>
        <ul>
            <li>ein Sitzungs-Cookie, das Sie nach der Anmeldung angemeldet hält und Formulare gegen Fälschung schützt (gelöscht beim Abmelden bzw. Schließen des Browsers)</li>
            <li>ein Cookie für die gewählte Sprache (1 Jahr)</li>
            <li>Einträge im Speicher Ihres Browsers (localStorage): Ihre Cookie-Auswahl, ausgeblendete Hinweise und gegebenenfalls Ihr Warenkorb. Diese Einträge bleiben auf Ihrem Gerät, bis Sie sie im Browser löschen.</li>
        </ul>
        <p><strong>Einwilligung.</strong> Optionale Dienste (derzeit nur Google Analytics, siehe unten) lade ich erst, wenn Sie im Cookie-Banner zustimmen.
           Als Nachweis speichere ich Ihre Auswahl mit einer zufälligen Kennung, Datum und Uhrzeit, IP-Adresse und Browserangaben, bei angemeldeten Kunden auch die Kundennummer.
           Rechtsgrundlage ist Art. 6 Abs. 1 lit. c DSGVO in Verbindung mit Art. 7 Abs. 1 DSGVO (Nachweispflicht). Den Nachweis lösche ich <strong>3 Jahre</strong> nach Ihrer letzten Änderung.</p>
        <p><strong>Widerruf.</strong> Über das Cookie-Symbol unten links öffnen Sie die Einstellungen jederzeit wieder und können Ihre Einwilligung mit Wirkung für die Zukunft widerrufen.</p>
    HTML],

    ['kundenkonto', 'Kundenkonto, Anmeldung und Sicherheitsprotokoll', <<<HTML
        <p>Für ein Kundenkonto speichere ich Name, E-Mail-Adresse, das Passwort als nicht umkehrbaren Hash und die Angaben, die Sie im Profil eintragen
           (z. B. Firma, Anschrift, USt-IdNr.). Wenn Sie die Zwei-Faktor-Anmeldung einschalten, speichere ich den dafür nötigen geheimen Schlüssel.
           Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO.</p>
        <p><strong>Sicherheitsprotokoll.</strong> Anmeldungen, fehlgeschlagene Anmeldeversuche und sicherheitsrelevante Änderungen (z. B. Passwort, Zwei-Faktor) protokolliere ich
           mit Zeitpunkt, IP-Adresse und Browserangaben. Sie sehen das Protokoll unter Kundenbereich → Sicherheit. Es dient dem Schutz Ihres Kontos (Art. 6 Abs. 1 lit. f DSGVO)
           und wird nach <strong>90 Tagen</strong> automatisch gelöscht.</p>
        <p>Das Konto bleibt bestehen, bis Sie die Löschung verlangen; schreiben Sie dazu an $mailDs. Daten, die ich aufbewahren muss (z. B. Rechnungen), sperre ich bis zum Ende der Frist und lösche sie dann.</p>
    HTML],

    ['anfragen', 'Projektanfragen, Angebote und Projekte', <<<HTML
        <p>Wenn Sie ein Projekt anfragen, mir schreiben oder ein Angebot annehmen, verarbeite ich Ihre Kontaktdaten, Ihre Beschreibung, Angebote, Nachrichten und Dateien im Projekt.
           Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO, bei allgemeinen Anfragen Art. 6 Abs. 1 lit. f DSGVO (Beantwortung Ihrer Anfrage).
           Angebote und Schriftverkehr zu Verträgen bewahre ich als Geschäftsbriefe <strong>6 Jahre</strong> auf (§ 257 HGB, § 147 AO); Anfragen, aus denen kein Auftrag wird, lösche ich nach 6 Monaten.</p>
    HTML],

    ['dienste', 'Abos, Webspace, Discord-Bots, Lizenzen und HostDesk', <<<HTML
        <p>Für gebuchte Leistungen verarbeite ich die Daten, die für die Bereitstellung nötig sind (Art. 6 Abs. 1 lit. b DSGVO):</p>
        <ul>
            <li><strong>Webspace und HostDesk:</strong> Domain, Zugangsdaten und die Inhalte, die Sie hochladen, auf meinem Webspace-Server (Plesk) im Rechenzentrum SkyLink.</li>
            <li><strong>Discord-Bots:</strong> Servername, Zugangsdaten und Dateien Ihres Bots auf meinem Bot-Server (Pterodactyl) im Rechenzentrum SkyLink.</li>
            <li><strong>Software-Lizenzen</strong> (z. B. Statusseite): Lizenzschlüssel, Domain der Installation und Zeitpunkt der letzten Prüfung. Bei der Prüfung übermittelt Ihr Server seine IP-Adresse, die in den Server-Logdateien landet.</li>
            <li><strong>Abos:</strong> gebuchtes Paket, Laufzeit, Status und Zahlungsverlauf.</li>
        </ul>
        <p>Für Inhalte, die Sie selbst auf Webspace, HostDesk oder Bots speichern, sind Sie verantwortlich; ich verarbeite sie in Ihrem Auftrag (siehe „Wartung und Auftragsverarbeitung“).</p>
    HTML],

    ['stripe', 'Zahlungen über Stripe', <<<HTML
        <p>Zahlungen wickle ich über Stripe Payments Europe, Ltd., 1 Grand Canal Street Lower, Grand Canal Dock, Dublin, D02 H210, Irland („Stripe“) ab.
           Dafür übermittle ich die nötigen Bestell- und Zahlungsdaten an Stripe (z. B. Name, E-Mail-Adresse, Betrag, Währung, Rechnungsdaten).
           Ihre Karten- oder Kontodaten geben Sie direkt auf einer Seite von Stripe ein; ich erhalte sie nicht vollständig. Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO.</p>
        <p>Bei Abos speichert Stripe Ihr Zahlungsmittel, um die Beträge zu den vereinbarten Terminen einzuziehen. Zur Betrugsabwehr verarbeitet Stripe außerdem Geräte- und
           Transaktionsdaten (Art. 6 Abs. 1 lit. f DSGVO). Stripe handelt dabei teils als eigener Verantwortlicher. Daten können an Stripe, Inc. in die USA übermittelt werden;
           Stripe ist nach dem EU-U.S. Data Privacy Framework zertifiziert, ergänzend gelten Standardvertragsklauseln.
           Mehr dazu: {$a('https://stripe.com/de/privacy', 'Datenschutzerklärung von Stripe')}.</p>
    HTML],

    ['haben', 'Rechnungen und Buchhaltung (Haben)', <<<HTML
        <p>Rechnungen, Angebote und meine Buchhaltung erstelle ich mit der Software „Haben“, die ich selbst auf meinem Server im Rechenzentrum SkyLink betreibe.
           Es geht dabei kein Datensatz an einen externen Buchhaltungsdienst. Gespeichert werden Name bzw. Firma, Anschrift, E-Mail-Adresse, gegebenenfalls USt-IdNr.,
           Leistungen, Beträge und Zahlungseingänge. Rechnungen schickt Haben über meinen eigenen Mailserver.</p>
        <p>Rechtsgrundlage ist Art. 6 Abs. 1 lit. b und c DSGVO. Rechnungen und Buchungsbelege bewahre ich <strong>8 Jahre</strong> auf, Handels- und Geschäftsbriefe <strong>6 Jahre</strong>
           (§ 147 AO, § 257 HGB, § 14b UStG), jeweils ab Ende des Kalenderjahres.</p>
    HTML],

    ['vertraege', 'Elektronische Unterschrift von Verträgen (DocuSeal)', <<<HTML
        <p>Wartungsverträge und Verträge zur Auftragsverarbeitung können Sie bei mir online ausfüllen und unterschreiben.
           Dafür nutze ich die Open-Source-Software DocuSeal, die ich selbst auf meinem Server im Rechenzentrum SkyLink betreibe. Ein weiterer Anbieter ist nicht beteiligt.
           Die Einladung und das fertige Dokument verschicke ich über meinen eigenen Mailserver.</p>
        <p>Verarbeitet werden Ihr Name und Ihre E-Mail-Adresse, die Angaben, die Sie im Vertrag eintragen, Ihre Unterschrift als Bild und ein Prüfprotokoll
           mit IP-Adresse, Browserangaben und den Zeitpunkten, zu denen Sie den Vertrag geöffnet, ausgefüllt und unterschrieben haben.
           Buchen Sie Website-Wartung als Unternehmen, trage ich Firma, Anschrift, USt-IdNr. und die Adresse der Website aus Ihrem Kundenkonto in den Vertrag ein.
           Den unterschriebenen Vertrag mit Prüfprotokoll lege ich auch in Ihrem Kundenkonto ab, wo Sie ihn herunterladen können.</p>
        <p>Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO (Abschluss des Vertrags), für die Aufbewahrung Art. 6 Abs. 1 lit. c DSGVO und für das Prüfprotokoll
           Art. 6 Abs. 1 lit. f DSGVO: Mein berechtigtes Interesse ist, den Vertragsschluss nachweisen zu können.
           Unterschriebene Verträge bewahre ich mit Prüfprotokoll <strong>6 Jahre</strong> ab Ende des Kalenderjahres auf, in dem der Vertrag endet (§ 257 HGB, § 147 AO).
           Einladungen, die nicht unterschrieben werden, lösche ich nach 6 Monaten.</p>
    HTML],

    ['email', 'E-Mail', <<<HTML
        <p>E-Mails an meine Adressen (z. B. vertrieb@, datenschutz@) und E-Mails der Website (Bestätigungen, Rechnungen, Benachrichtigungen) laufen über meinen eigenen Mailserver
           (Plesk mit SOGo) im Rechenzentrum SkyLink. Die Übertragung ist, soweit der Server der Gegenseite es unterstützt, mit TLS verschlüsselt.
           Wie lange ich E-Mails aufbewahre, richtet sich nach ihrem Inhalt (siehe „Speicherdauer“).</p>
    HTML],

    ['tickets', 'Support-Tickets', <<<HTML
        <p>Für ein Ticket speichere ich Name, E-Mail-Adresse, auf Wunsch Telefonnummer und Firma, Betreff, Nachrichten und Anhänge.
           Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO, bei Anfragen ohne Vertrag Art. 6 Abs. 1 lit. f DSGVO.
           Erledigte Tickets lösche ich mit allen Nachrichten und Anhängen <strong>3 Jahre</strong> nach dem Abschluss automatisch.</p>
    HTML],

    ['kuendigung', 'Kündigung über die Website', <<<HTML
        <p>Wenn Sie über {$a('/kuendigen', '„Verträge hier kündigen“')} kündigen, speichere ich Ihre Angaben (Name, E-Mail-Adresse, Vertrag, Art, Grund und gewünschter Zeitpunkt,
           auf Wunsch Kunden- oder Vertragsnummer) mit Datum und Uhrzeit des Eingangs und schicke Ihnen eine Eingangsbestätigung.
           Rechtsgrundlage ist Art. 6 Abs. 1 lit. c DSGVO in Verbindung mit § 312k BGB sowie Art. 6 Abs. 1 lit. b DSGVO.
           Die Erklärung bewahre ich als Nachweis bis zum Ablauf der Verjährungsfrist auf: <strong>3 Jahre</strong> ab Ende des Jahres, in dem der Vertrag endet.</p>
        <p>Kündigen Sie ohne Anmeldung, speichere ich zusätzlich einen mit einem geheimen Schlüssel gebildeten Prüfwert (HMAC) Ihrer IP-Adresse. Damit begrenze ich, wie viele Kündigungen
           von einem Anschluss eingehen, damit niemand fremde Postfächer mit Bestätigungen füllt. Aus dem Prüfwert lässt sich die IP-Adresse nicht zurückrechnen; ich lösche ihn nach
           <strong>7 Tagen</strong>. Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO (Schutz vor Missbrauch).</p>
    HTML],

    ['turnstile', 'Schutz vor Missbrauch: Cloudflare Turnstile', <<<HTML
        <p>Bei Registrierung, Anmeldung, Projekt- und HostDesk-Anfragen, bei neuen Support-Tickets ohne Anmeldung und bei der Kündigung ohne Anmeldung nutze ich Cloudflare Turnstile der Cloudflare, Inc.,
           101 Townsend St., San Francisco, CA 94107, USA. Turnstile prüft, ob ein Mensch das Formular absendet. Dafür lädt Ihr Browser ein Skript von Cloudflare und übermittelt
           technische Daten wie IP-Adresse, Browser- und Geräteangaben und Merkmale der Bedienung. Ich erhalte nur das Ergebnis der Prüfung.</p>
        <p>Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO; mein berechtigtes Interesse ist der Schutz der Formulare vor automatisiertem Missbrauch und Spam.
           Soweit dabei Informationen auf Ihrem Gerät gespeichert oder ausgelesen werden, ist das für den von Ihnen gewünschten Dienst unbedingt erforderlich (§ 25 Abs. 2 Nr. 2 TDDDG).
           Cloudflare ist nach dem EU-U.S. Data Privacy Framework zertifiziert. Mehr dazu: {$a('https://www.cloudflare.com/turnstile-privacy-policy/', 'Datenschutzhinweise zu Turnstile')}.
           Lädt Turnstile bei Ihnen nicht, können Sie mir auch per E-Mail schreiben oder kündigen.</p>
    HTML],

    ['analyse', 'Webanalyse: Google Analytics 4', <<<HTML
        <p>Nur wenn Sie im Cookie-Banner zustimmen, nutze ich Google Analytics 4 der Google Ireland Limited, Gordon House, Barrow Street, Dublin 4, Irland.
           Damit sehe ich, welche Seiten wie oft aufgerufen werden, und kann das Angebot verbessern. Verarbeitet werden Online-Kennungen (Cookies), Geräte- und Browserangaben,
           Seitenaufrufe und Interaktionen sowie der ungefähre Standort. Vollständige IP-Adressen speichert Google Analytics 4 nach Angaben von Google nicht.</p>
        <p>Rechtsgrundlage ist Ihre Einwilligung (Art. 6 Abs. 1 lit. a DSGVO, § 25 Abs. 1 TDDDG). Die Daten werden nach höchstens <strong>14 Monaten</strong> gelöscht.
           Eine Übermittlung an Google LLC in die USA ist möglich; Google ist nach dem EU-U.S. Data Privacy Framework zertifiziert.
           Ohne Einwilligung wird Google Analytics nicht geladen. Mehr dazu: {$a('https://policies.google.com/privacy?hl=de', 'Datenschutzerklärung von Google')}.</p>
    HTML],

    ['bewerbungen', 'Bewerbungen', <<<HTML
        <p>Bewerbungen nehme ich per E-Mail entgegen und verarbeite die Unterlagen, um über die Stelle zu entscheiden (Art. 6 Abs. 1 lit. b DSGVO).
           Kommt keine Zusammenarbeit zustande, lösche ich die Unterlagen <strong>6 Monate</strong> nach Abschluss des Verfahrens, damit ich mich gegen mögliche Ansprüche
           nach dem AGG verteidigen kann (Art. 6 Abs. 1 lit. f DSGVO). Länger nur, wenn Sie ausdrücklich zustimmen.</p>
    HTML],

    ['statusseite', 'Statusseite status.dohmeyer-systems.de', <<<HTML
        <p>Unter {$a('https://status.dohmeyer-systems.de', 'status.dohmeyer-systems.de')} zeige ich, ob meine Dienste laufen. Die Statusseite läuft mit meiner eigenen Software auf meinen Servern;
           sie lädt keine Inhalte von Dritten.</p>
        <ul>
            <li><strong>Server-Logdateien</strong> wie oben beschrieben, gelöscht nach 14 Tagen.</li>
            <li><strong>Besucherzählung ohne Cookies:</strong> Aus IP-Adresse und Browserangaben bilde ich mit einem täglich wechselnden Zufallswert einen gekürzten Hash, nur um Besucher eines Tages
                einmal zu zählen. Diese Hashes lösche ich am Folgetag; danach bleiben nur Tageszahlen ohne Personenbezug. Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO.</li>
            <li><strong>Sprache:</strong> Wenn Sie die Sprache umstellen, speichert ein Cookie Ihre Wahl.</li>
            <li><strong>Benachrichtigungen per E-Mail:</strong> Wenn Sie Störungsmeldungen abonnieren, speichere ich Ihre E-Mail-Adresse, die gewählten Dienste und zur Bestätigung (Double-Opt-in)
                Zeitpunkt und IP-Adresse. Rechtsgrundlage ist Ihre Einwilligung (Art. 6 Abs. 1 lit. a DSGVO). Unbestätigte Anmeldungen lösche ich nach 7 Tagen. Abmelden können Sie sich
                über den Link in jeder E-Mail; dann lösche ich Ihre Adresse.</li>
        </ul>
    HTML],

    ['auftragsverarbeitung', 'Wartung und Auftragsverarbeitung', <<<HTML
        <p>Wenn ich für Sie eine Website warte, Software pflege oder Webspace, HostDesk oder Bots betreibe, verarbeite ich die darin enthaltenen personenbezogenen Daten
           (z. B. Daten Ihrer Kunden oder Besucher) in Ihrem Auftrag. Verantwortlicher sind dann Sie; ich handle nur nach Ihren Weisungen. Dafür schließen wir einen
           Vertrag zur Auftragsverarbeitung nach Art. 28 DSGVO, bei Wartung als Teil des {$a('/wartungsbedingungen', 'Wartungsvertrags')}.
           Nach Vertragsende gebe ich Ihre Daten auf Wunsch heraus und lösche sie spätestens nach <strong>30 Tagen</strong>.</p>
    HTML],

    ['empfaenger', 'Empfänger', <<<HTML
        <p>Personenbezogene Daten erhalten nur:</p>
        <ul>
            <li>SkyLink Data Center, Eygelshoven (Niederlande): Rechenzentrum für meine Server, als Auftragsverarbeiter</li>
            <li>Hetzner Online GmbH, Gunzenhausen: Speicher für Sicherungen in der EU, als Auftragsverarbeiter</li>
            <li>Stripe Payments Europe, Ltd.: Zahlungsabwicklung</li>
            <li>Cloudflare, Inc.: Schutz der Formulare (Turnstile)</li>
            <li>Google Ireland Limited: Webanalyse, nur mit Ihrer Einwilligung</li>
            <li>Behörden, Steuerberater oder Gerichte, soweit ein Gesetz mich dazu verpflichtet</li>
        </ul>
        <p>Interne Benachrichtigungen an mich (z. B. „neue Zahlung“) über Discord enthalten keine personenbezogenen Daten, nur eine Referenz und einen Link in meinen Verwaltungsbereich.</p>
    HTML],

    ['drittland', 'Übermittlung in Drittländer', <<<HTML
        <p>Meine Server und Sicherungen stehen in der EU. In die USA können Daten nur bei Stripe, Cloudflare und, mit Ihrer Einwilligung, Google gelangen.
           Alle drei sind nach dem EU-U.S. Data Privacy Framework zertifiziert; die Übermittlung stützt sich auf den Angemessenheitsbeschluss der EU-Kommission (Art. 45 DSGVO).</p>
    HTML],

    ['speicherdauer', 'Speicherdauer', null],

    ['rechte', 'Ihre Rechte', <<<HTML
        <p>Sie haben das Recht auf Auskunft (Art. 15 DSGVO), Berichtigung (Art. 16), Löschung (Art. 17), Einschränkung der Verarbeitung (Art. 18) und Datenübertragbarkeit (Art. 20).
           Eine Einwilligung können Sie jederzeit mit Wirkung für die Zukunft widerrufen (Art. 7 Abs. 3). Schreiben Sie dazu an $mailDs.</p>
        <div class="ds-card p-5" style="margin-top:1em">
            <p><strong>Widerspruchsrecht (Art. 21 DSGVO).</strong> Verarbeite ich Daten auf Grundlage meines berechtigten Interesses (Art. 6 Abs. 1 lit. f DSGVO), können Sie aus Gründen,
               die sich aus Ihrer besonderen Situation ergeben, jederzeit widersprechen. Ich verarbeite die Daten dann nicht mehr, es sei denn, ich kann zwingende schutzwürdige Gründe nachweisen,
               die Ihre Interessen überwiegen, oder die Verarbeitung dient der Geltendmachung, Ausübung oder Verteidigung von Rechtsansprüchen.</p>
        </div>
        <p>Sie können sich bei einer Datenschutz-Aufsichtsbehörde beschweren (Art. 77 DSGVO). Für mich zuständig ist:
           Die Landesbeauftragte für den Datenschutz Niedersachsen, Prinzenstraße 5, 30159 Hannover, {$a('https://www.lfd.niedersachsen.de', 'lfd.niedersachsen.de')}.</p>
    HTML],

    ['sonstiges', 'Pflicht zur Bereitstellung, keine automatisierten Entscheidungen', <<<HTML
        <p>Für einen Vertrag brauche ich die als Pflicht markierten Angaben; ohne sie kann ich den Vertrag nicht schließen oder erfüllen. Darüber hinaus sind Sie nicht verpflichtet, mir Daten zu geben.</p>
        <p>Automatisierte Entscheidungen im Einzelfall einschließlich Profiling nach Art. 22 DSGVO finden nicht statt.</p>
    HTML],

    ['sicherheit', 'Datensicherheit', <<<HTML
        <p>Ich schütze Ihre Daten mit technischen und organisatorischen Maßnahmen nach Art. 32 DSGVO, unter anderem: verschlüsselte Übertragung (TLS), Passwörter nur als Hash,
           Zwei-Faktor-Anmeldung, regelmäßige Updates, Zugriffsbeschränkungen, regelmäßige Sicherungen und automatisches Löschen nach den genannten Fristen.</p>
    HTML],
];

/** Speicherdauer: dieselben Fristen wie in den Abschnitten oben */
$retention = [
    ['Server-Logdateien (Website und Statusseite)', '14 Tage'],
    ['Sicherheitsprotokoll des Kundenkontos', '90 Tage'],
    ['Prüfwert der IP-Adresse bei Kündigung ohne Anmeldung', '7 Tage'],
    ['Nachweis der Cookie-Einwilligung', '3 Jahre nach der letzten Änderung'],
    ['Kundenkonto', 'bis Sie die Löschung verlangen'],
    ['Rechnungen und Buchungsbelege', '8 Jahre ab Ende des Kalenderjahres'],
    ['Geschäftsbriefe (Angebote, Verträge, Schriftverkehr dazu)', '6 Jahre ab Ende des Kalenderjahres'],
    ['Elektronisch unterschriebene Verträge mit Prüfprotokoll', '6 Jahre ab Ende des Jahres, in dem der Vertrag endet'],
    ['Nicht unterschriebene Vertragseinladungen', '6 Monate'],
    ['Anfragen ohne Auftrag', '6 Monate'],
    ['Support-Tickets mit Anhängen', '3 Jahre nach Abschluss'],
    ['Kündigungserklärungen', '3 Jahre ab Ende des Jahres, in dem der Vertrag endet'],
    ['Bewerbungen ohne Einstellung', '6 Monate nach Abschluss des Verfahrens'],
    ['Google Analytics (mit Einwilligung)', 'höchstens 14 Monate'],
    ['Abo der Statusseite', 'bis zur Abmeldung; unbestätigt 7 Tage'],
    ['Daten aus Auftragsverarbeitung', '30 Tage nach Vertragsende'],
    ['Sicherungen', 'höchstens 30 Tage'],
];

ob_start();
?>

<section class="py-12 md:py-16">
    <div class="ds-container" style="max-width:860px">
        <header class="mb-8">
            <h1 class="font-display text-3xl md:text-[40px] font-extrabold leading-tight mb-3">Datenschutzerklärung</h1>
            <p class="text-[15px] leading-relaxed" style="color:var(--ds-muted)">
                Welche Daten ich verarbeite, wo sie liegen, wie lange sie bleiben und welche Rechte Sie haben. Stand: <?= PRIVACY_VERSION ?>.
            </p>
        </header>

        <nav class="ds-card p-6 mb-10 text-sm" aria-label="Inhalt">
            <h2 class="font-display text-lg font-bold mb-3">Inhalt</h2>
            <ol class="grid gap-1 md:grid-cols-2 md:gap-x-8">
                <?php foreach ($sections as $i => [$id, $title]): ?>
                    <li><a href="#<?= $id ?>" class="underline underline-offset-2"><?= $i + 1 ?>. <?= htmlspecialchars($title) ?></a></li>
                <?php endforeach; ?>
            </ol>
        </nav>

        <div class="grid gap-10 mb-10">
            <?php foreach ($sections as $i => [$id, $title, $html]): ?>
                <section id="<?= $id ?>" class="scroll-mt-24">
                    <h2 class="font-display text-xl md:text-2xl font-bold mb-3"><?= $i + 1 ?>. <?= htmlspecialchars($title) ?></h2>
                    <?php if ($id === 'speicherdauer'): ?>
                        <p class="text-[15px] leading-relaxed mb-4">Ich lösche Daten, sobald der Zweck entfällt und keine Aufbewahrungspflicht mehr besteht. Die Fristen im Überblick; die Löschung läuft automatisch, wo das technisch möglich ist:</p>
                        <div class="ds-card overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead>
                                    <tr style="border-bottom:1px solid var(--ds-border)">
                                        <th scope="col" class="text-left font-semibold p-3">Daten</th>
                                        <th scope="col" class="text-left font-semibold p-3">Frist</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($retention as [$what, $when]): ?>
                                        <tr style="border-bottom:1px solid var(--ds-border)">
                                            <td class="p-3 align-top"><?= htmlspecialchars($what) ?></td>
                                            <td class="p-3 align-top"><?= htmlspecialchars($when) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="ds-prose" style="max-width:none;font-size:15px"><?= $html ?></div>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>

        <p class="text-sm" style="color:var(--ds-muted)">
            Ich passe diese Erklärung an, wenn sich Dienste oder Abläufe ändern. Es gilt die hier veröffentlichte Fassung.
        </p>
    </div>
</section>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';

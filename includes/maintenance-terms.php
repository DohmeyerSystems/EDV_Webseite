<?php
/**
 * Wartungsbedingungen (Seite /wartungsbedingungen, pages/legal/wartung.php).
 * Text an einer Stelle: Die Seite zeigt ihn an, die Buchung (pages/service-abo.php) verlinkt ihn.
 * Gilt nur, wo der Kunde Wartung bucht: Website-Wartung und vereinbarte Softwarepflege. Andere Pakete (Minecraft, HostDesk) laufen nach AGB und Paketbeschreibung.
 * Ein Absatz ist ein String (nummeriert als (1), (2) …), eine Aufzählung ein Array mit dem Schlüssel 'list'.
 * Bei inhaltlichen Änderungen MAINTENANCE_TERMS_VERSION anheben: Sie steht auf der Seite und in der Vertragsvorlage.
 */

const MAINTENANCE_TERMS_VERSION = '24.12.2026';

/** Slugs aus dem Service-Katalog, für die diese Bedingungen gelten */
const MAINTENANCE_SERVICE_SLUGS = ['wartung-basis', 'wartung-plus'];

function maintenanceTermsApply(array $service): bool
{
    return in_array($service['slug'] ?? '', MAINTENANCE_SERVICE_SLUGS, true);
}

/** Teil A: gilt für alle Wartungs- und Betreuungsleistungen */
function maintenanceTermsGeneral(): array
{
    $mail = '<a href="mailto:vertrieb@dohmeyer-systems.de" class="underline">vertrieb@dohmeyer-systems.de</a>';
    return [
        ['id' => 'a1', 'num' => '§ 1', 'title' => 'Geltungsbereich', 'items' => [
            'Diese Wartungsbedingungen gelten für Wartungsleistungen von Dohmeyer Systems (Anbieter), die der Kunde ausdrücklich bucht und die monatlich abgerechnet werden: '
            . 'Website-Wartung Basis und Plus (auch für WordPress) und die Pflege von Individualsoftware, wenn sie im Angebot oder in einem Wartungsvertrag vereinbart ist.',
            'Für andere Pakete und Produkte, etwa Managed Minecraft, die Plugin-Flat, Webspace oder HostDesk, gelten sie nicht. '
            . 'Dort gelten die AGB und die Beschreibung des Pakets, es sei denn, eine Wartung nach diesen Bedingungen ist ausdrücklich vereinbart.',
            'Sie ergänzen die <a href="/agb" class="underline">AGB</a>. Widersprechen sie sich, gehen diese Wartungsbedingungen vor. '
            . 'Eine individuelle Vereinbarung, etwa ein unterschriebener Wartungsvertrag mit Leistungsschein oder ein angenommenes Angebot, geht beiden vor.',
            'Was ein Paket genau umfasst, steht in Teil B und in der Paketbeschreibung bei der Buchung.',
        ]],
        ['id' => 'a2', 'num' => '§ 2', 'title' => 'Art der Leistung', 'items' => [
            'Der Anbieter erbringt die Wartung als Dienstleistung. Er schuldet die sorgfältige Ausführung der beschriebenen Tätigkeiten, '
            . 'nicht einen bestimmten Erfolg wie eine ununterbrochene Erreichbarkeit, soweit Teil B oder eine Vereinbarung nichts anderes zusagt.',
            'Fehler in Software, die der Anbieter selbst erstellt hat, behebt er so, dass der Fehler beseitigt ist oder sich mit zumutbarem Aufwand umgehen lässt.',
            'Die gesetzlichen Rechte von Verbrauchern bleiben unberührt.',
        ]],
        ['id' => 'a3', 'num' => '§ 3', 'title' => 'Nicht enthaltene Leistungen und Zusatzaufwand', 'items' => [
            'Nicht im Monatspreis enthalten ist, soweit Teil B nichts anderes sagt:',
            ['list' => [
                'neue Funktionen, Neugestaltung, Umzug auf ein anderes System oder zu einem anderen Hoster;',
                'Inhalte erstellen oder pflegen (Texte, Bilder, Produkte);',
                'Fehler beheben, die der Kunde oder Dritte durch eigene Eingriffe verursacht haben;',
                'Wiederherstellung nach einem Angriff oder Datenverlust, soweit sie über das Einspielen einer vorhandenen Sicherung hinausgeht;',
                'Kosten für Hosting, Domains, Lizenzen und kostenpflichtige Erweiterungen Dritter;',
                'Betreuung von Software, für die der Hersteller keine Sicherheitsupdates mehr liefert.',
            ]],
            'Solche Arbeiten übernimmt der Anbieter auf Wunsch nach Aufwand zum Stundensatz laut Website oder nach Angebot. '
            . 'Vorher nennt er den voraussichtlichen Aufwand und beginnt erst, wenn der Kunde in Textform (zum Beispiel per E-Mail) zugestimmt hat.',
            'Droht unmittelbar Schaden, etwa weil eine Website Schadcode verbreitet oder angegriffen wird, darf der Anbieter das betroffene System vorübergehend '
            . 'vom Netz nehmen. Er informiert den Kunden unverzüglich. Dafür entstehen keine Kosten.',
        ]],
        ['id' => 'a4', 'num' => '§ 4', 'title' => 'Zeitkontingente', 'items' => [
            'Enthält ein Paket Arbeitsstunden (Website-Wartung Plus oder ein Kontingent laut Angebot oder Leistungsschein), rechnet der Anbieter in Schritten von 15 Minuten ab.',
            'Nicht genutzte Zeit verfällt zum Ende des jeweiligen Abrechnungsmonats und wird nicht ausgezahlt oder übertragen.',
            'Reicht das Kontingent für eine Aufgabe nicht, sagt der Anbieter das vorher. Mehraufwand berechnet er nur, wenn der Kunde zustimmt (§ 3 Abs. 2); '
            . 'sonst setzt er die Arbeit im folgenden Monat fort.',
            'Die verbrauchte Zeit steht im Monatsbericht oder wird auf Anfrage mitgeteilt.',
        ]],
        ['id' => 'a5', 'num' => '§ 5', 'title' => 'Servicezeiten, Meldungen und Reaktionszeiten', 'items' => [
            'Servicezeiten sind Montag bis Freitag von 9 bis 17 Uhr, außer an gesetzlichen Feiertagen in Niedersachsen sowie am 24. und 31. Dezember. '
            . 'Ausgenommen sind außerdem Betriebsferien des Anbieters an bis zu 15 Werktagen im Kalenderjahr, die er mindestens 14 Tage vorher mit einem Hinweis auf seiner Website und im Kundenbereich ankündigt. '
            . 'Diese Tage zählen auch bei Fristen, die in Werktagen bemessen sind, nicht mit.',
            'Störungen und Wünsche meldet der Kunde per E-Mail an ' . $mail . ' oder über ein <a href="/ticket" class="underline">Support-Ticket</a>.',
            'Die Reaktionszeit ist die Zeit bis zur ersten Rückmeldung eines Menschen mit einer Einschätzung des Problems. Sie wird ab Eingang der Meldung in Stunden gezählt; '
            . 'Samstage, Sonntage und die Tage nach Abs. 1 zählen nicht mit. Beispiel: Meldung am Freitag um 16 Uhr, Reaktionszeit 24 Stunden, Rückmeldung bis Montag um 16 Uhr.',
            'Die Reaktionszeit ist keine Zusage, bis wann ein Problem behoben ist. Welche Reaktionszeit gilt, steht in Teil B.',
            'Außerhalb der Servicezeiten bearbeitet der Anbieter Meldungen nach Möglichkeit, aber ohne Zusage.',
        ]],
        ['id' => 'a6', 'num' => '§ 6', 'title' => 'Updates und Wartungsarbeiten', 'items' => [
            'Der Anbieter spielt Updates in den Abständen ein, die Teil B nennt. Vorher sichert er den aktuellen Stand, danach prüft er die wichtigsten Funktionen stichprobenartig.',
            'Updates, die eine bekannte und bereits ausgenutzte Sicherheitslücke schließen, spielt er unabhängig davon ein, in der Regel innerhalb von zwei Werktagen nach ihrer Veröffentlichung.',
            'Ein Update kann Funktionen ändern oder Fehler enthalten, die der Hersteller zu verantworten hat. Der Anbieter stellt dann den vorherigen Stand wieder her '
            . 'oder umgeht den Fehler. Ein Update mit absehbar großen Auswirkungen, etwa eine neue Hauptversion, spricht er vorher mit dem Kunden ab.',
            'Arbeiten, bei denen ein System kurz nicht erreichbar ist, legt der Anbieter möglichst in ruhige Zeiten. Dauern sie voraussichtlich länger als 15 Minuten, kündigt er sie vorher an. '
            . 'Störungen und geplante Arbeiten an eigenen Diensten veröffentlicht er unter <a href="https://status.dohmeyer-systems.de" class="underline">status.dohmeyer-systems.de</a>.',
        ]],
        ['id' => 'a7', 'num' => '§ 7', 'title' => 'Datensicherung', 'items' => [
            'Welche Sicherungen der Anbieter erstellt oder prüft, steht in Teil B. Eigene Sicherungen bewahrt er getrennt vom gesicherten System auf.',
            'Soweit der Anbieter die Sicherung nicht ausdrücklich übernimmt, bleibt der Kunde dafür verantwortlich. Der Anbieter empfiehlt zusätzlich eine eigene Sicherung der wichtigsten Daten.',
            'Muss eine Sicherung wegen eines Fehlers eingespielt werden, den der Anbieter zu vertreten hat, ist das kostenlos. In allen anderen Fällen gilt § 3 Abs. 2 oder das Kontingent nach § 4.',
        ]],
        ['id' => 'a8', 'num' => '§ 8', 'title' => 'Mitwirkung des Kunden', 'items' => [
            'Der Kunde',
            ['list' => [
                'stellt die nötigen Zugänge bereit (Verwaltung des Systems, Hosting, FTP oder SSH) und hält sie aktuell;',
                'nennt einen Ansprechpartner, der Rückfragen in angemessener Zeit beantwortet;',
                'sagt vorher Bescheid, wenn er oder Dritte am System arbeiten, Erweiterungen installieren oder den Hoster wechseln;',
                'bezahlt Lizenzen für kostenpflichtige Erweiterungen Dritter und stellt sie bereit;',
                'beschreibt Fehler so genau wie möglich: was passiert, seit wann, wo, am besten mit Bildschirmfoto;',
                'bleibt für die Inhalte seines Systems verantwortlich, auch für Impressum, Datenschutzerklärung und die Rechte an Texten und Bildern.',
            ]],
            'Fehlt eine Mitwirkung, verschieben sich Reaktionszeiten und Termine entsprechend. Mehraufwand, der dadurch entsteht, berechnet der Anbieter nur nach § 3 Abs. 2.',
        ]],
        ['id' => 'a9', 'num' => '§ 9', 'title' => 'Zugangsdaten', 'items' => [
            'Der Anbieter nutzt Zugangsdaten nur für diesen Vertrag, speichert sie verschlüsselt und gibt sie nur an eingesetzte Unterauftragnehmer weiter, soweit es für die Leistung nötig ist (§ 17).',
            'Nach Vertragsende löscht er sie. Der Kunde sollte dann die Zugänge ändern und Konten des Anbieters entfernen.',
        ]],
        ['id' => 'a10', 'num' => '§ 10', 'title' => 'Datenschutz und Auftragsverarbeitung', 'items' => [
            'Bei der Wartung kann der Anbieter Zugriff auf personenbezogene Daten haben, die der Kunde verarbeitet, zum Beispiel Kontaktanfragen oder Kundenkonten. '
            . 'Er verarbeitet sie dann nur im Auftrag und nach Weisung des Kunden.',
            'Nutzt der Kunde das System nicht ausschließlich privat, schließen die Parteien einen Vertrag zur Auftragsverarbeitung nach Art. 28 DSGVO. '
            . 'Der Anbieter stellt ihn bereit; der Kunde fordert ihn per E-Mail an ' . $mail . ' an.',
            'Im Übrigen gilt die <a href="/datenschutz" class="underline">Datenschutzerklärung</a>.',
        ]],
        ['id' => 'a11', 'num' => '§ 11', 'title' => 'Vergütung', 'items' => [
            'Es gilt der Monatspreis laut Buchung oder Leistungsschein. Er ist jeweils zu Beginn eines Abrechnungsmonats im Voraus fällig und wird über das bei Stripe hinterlegte Zahlungsmittel eingezogen.',
            'Zusatzaufwand nach § 3 Abs. 2 und § 4 Abs. 3 rechnet der Anbieter nach Ende des Monats ab.',
        ]],
        ['id' => 'a12', 'num' => '§ 12', 'title' => 'Laufzeit und Kündigung', 'items' => [
            'Der Vertrag läuft auf unbestimmte Zeit. Ein Abrechnungsmonat beginnt mit dem Tag der Buchung.',
            'Der Kunde kann jederzeit zum Ende des laufenden Abrechnungsmonats kündigen: über die Schaltfläche <a href="/kuendigen" class="underline">„Verträge hier kündigen“</a> '
            . '(auch ohne Anmeldung), im <a href="/dashboard/vertraege" class="underline">Kundenbereich unter „Verträge“</a> oder in Textform an ' . $mail . '. Der bezahlte Monat wird nicht anteilig erstattet; die Leistung läuft bis zu seinem Ende weiter.',
            'Der Anbieter kann mit einer Frist von einem Monat zum Ende eines Abrechnungsmonats in Textform kündigen.',
            'Das Recht zur außerordentlichen Kündigung aus wichtigem Grund bleibt unberührt. Ein wichtiger Grund für den Anbieter ist insbesondere, '
            . 'wenn der Kunde trotz Mahnung mit mehr als einem Monatspreis in Verzug ist oder das betreute System für rechtswidrige Zwecke nutzt.',
            'Nach Vertragsende gibt der Anbieter auf Wunsch innerhalb von 30 Tagen die vorhandenen Sicherungen und Daten in einem üblichen Format heraus. '
            . 'Danach löscht er sie, soweit ihn keine gesetzliche Pflicht zur Aufbewahrung trifft.',
        ]],
        ['id' => 'a13', 'num' => '§ 13', 'title' => 'Änderungen von Preisen und Leistungen', 'items' => [
            'Änderungen von Preisen oder Leistungen bietet der Anbieter mindestens sechs Wochen vor ihrem Wirksamwerden in Textform an. '
            . 'Sie gelten nur, wenn der Kunde zustimmt. Stimmt er nicht zu, läuft der Vertrag zu den bisherigen Bedingungen weiter; der Anbieter kann ihn dann nach § 12 Abs. 3 kündigen.',
            'Ohne Zustimmung darf der Anbieter eine Leistung nur anpassen, wenn es technisch oder rechtlich nötig ist, etwa weil ein Hersteller eine Schnittstelle einstellt, '
            . 'und der Kunde dadurch nicht schlechter gestellt wird.',
        ]],
        ['id' => 'a14', 'num' => '§ 14', 'title' => 'Mängel', 'items' => [
            'Hat der Anbieter eine Leistung fehlerhaft erbracht, holt er sie auf Hinweis des Kunden kostenlos nach und beseitigt ihre Folgen. Der Kunde meldet solche Fehler möglichst bald.',
            'Für Verbraucher gelten die gesetzlichen Rechte, bei digitalen Produkten die §§ 327 ff. BGB.',
            'Für Fehler in Software Dritter (System, Themes, Erweiterungen) ist der Anbieter nicht verantwortlich, wohl aber für deren sorgfältige Auswahl und das sachgerechte Einspielen.',
        ]],
        ['id' => 'a15', 'num' => '§ 15', 'title' => 'Haftung', 'items' => [
            'Es gilt die Haftungsregelung der <a href="/agb" class="underline">AGB</a>.',
            'Für den Verlust von Daten haftet der Anbieter bei leichter Fahrlässigkeit nur bis zu dem Aufwand, der bei einer ordnungsgemäßen Datensicherung durch den Kunden '
            . 'zur Wiederherstellung nötig gewesen wäre. Das gilt nicht, soweit der Anbieter die Datensicherung nach Teil B übernommen hat.',
        ]],
        ['id' => 'a16', 'num' => '§ 16', 'title' => 'Widerrufsrecht', 'items' => [
            'Verbrauchern steht ein Widerrufsrecht nach der <a href="/widerruf" class="underline">Widerrufsbelehrung</a> zu.',
            'Beginnt der Anbieter auf ausdrückliches Verlangen des Verbrauchers vor Ende der Widerrufsfrist mit der Leistung, '
            . 'schuldet der Verbraucher bei einem Widerruf Wertersatz für die bis dahin erbrachten Leistungen (§ 357a Abs. 2 BGB).',
        ]],
        ['id' => 'a17', 'num' => '§ 17', 'title' => 'Unterauftragnehmer', 'items' => [
            'Der Anbieter darf geeignete Dritte einsetzen, etwa Rechenzentren und Hosting-Dienstleister. Für ihr Verschulden haftet er wie für eigenes.',
            'Verarbeiten sie personenbezogene Daten des Kunden, gelten die Regeln des Vertrags zur Auftragsverarbeitung.',
        ]],
    ];
}

/** Teil B: Leistungsbeschreibung je Paket ('price' nur zur Anzeige; maßgeblich ist der Preis bei der Buchung) */
function maintenanceTermsPackages(): array
{
    return [
        ['id' => 'b1', 'num' => 'B 1', 'title' => 'Website-Wartung (auch WordPress)', 'intro' =>
            'Für eine Website (eine Installation unter einer Hauptdomain) mit WordPress oder einem anderen System, das der Anbieter bei der Buchung bestätigt.',
         'tiers' => [
            ['name' => 'Basis', 'price' => '29 € im Monat', 'items' => [
                'Updates von System, Themes und Erweiterungen mindestens einmal im Monat, Sicherheitsupdates nach § 6 Abs. 2; vorher Sicherung, danach Prüfung der Startseite, '
                . 'des Kontaktformulars und von bis zu fünf weiteren vereinbarten Seiten.',
                'Überwachung der Erreichbarkeit mindestens alle 5 Minuten mit der eigenen Statusseite des Anbieters. Bei einem Ausfall prüft der Anbieter in den Servicezeiten die Ursache und informiert den Kunden. '
                . 'Ausfälle durch ein Update behebt er; andere Ursachen (Hoster, Domain) meldet er dem Kunden und hilft nach Aufwand.',
                'Monatliche Prüfung, ob die Sicherungen des Hosters oder einer Erweiterung regelmäßig entstehen und aktuell sind.',
                'Monatlicher Kurzbericht per E-Mail: eingespielte Updates, Ausfälle, Auffälligkeiten.',
                'Support per E-Mail, Reaktionszeit 48 Stunden.',
                'Änderungen an Inhalten und Funktionen nach Aufwand (§ 3 Abs. 2).',
            ]],
            ['name' => 'Plus', 'price' => '79 € im Monat', 'items' => [
                'Alles aus Basis.',
                '1 Stunde Arbeitszeit im Monat für Änderungen: Inhalte anpassen, kleine Funktionen ergänzen, Fehler beheben (§ 4).',
                'Monatlicher Sicherheits-Check: Benutzerkonten und Rechte, bekannte Lücken der eingesetzten Erweiterungen, Suche nach Schadcode, HTTPS und Zertifikat.',
                'Support per E-Mail, Reaktionszeit 24 Stunden.',
            ]],
         ],
         'notes' => [
            'Themes und Plugins, die der Anbieter für den Kunden entwickelt hat: Laufen sie nach einem Update von WordPress oder PHP nicht mehr, passt der Anbieter sie an, '
            . 'bei Plus im Rahmen der Stunde, bei Basis nach Aufwand. In den 30 Tagen Fehlerbehebung nach Abnahme des Projekts ist das kostenlos.',
         ]],
        ['id' => 'b2', 'num' => 'B 2', 'title' => 'Pflege von Individualsoftware', 'intro' =>
            'Für Software, die der Anbieter für den Kunden entwickelt hat, in der übergebenen Fassung und ihren späteren Versionen. '
            . 'Monatspreis, Stundenkontingent und abweichende Reaktionszeiten stehen im Angebot oder Leistungsschein.',
         'tiers' => [
            ['name' => 'Fehlerbehebung', 'price' => 'im Monatspreis enthalten', 'items' => [
                'Ein Fehler ist eine Abweichung vom vereinbarten oder dokumentierten Verhalten. Der Anbieter stuft ihn nach der Meldung in Absprache mit dem Kunden ein:',
                '<strong>Klasse 1, kritisch:</strong> Die Software ist nicht nutzbar, Daten gehen verloren oder es besteht eine Sicherheitslücke. Reaktionszeit 8 Stunden; '
                . 'der Anbieter arbeitet bis zu einer Lösung oder Umgehung ohne Unterbrechung in den Servicezeiten.',
                '<strong>Klasse 2, erheblich:</strong> Eine wichtige Funktion ist gestört, die Arbeit geht nur eingeschränkt. Reaktionszeit 24 Stunden.',
                '<strong>Klasse 3, gering:</strong> Alle übrigen Fehler. Reaktionszeit 5 Werktage, Behebung in der Regel mit der nächsten Version.',
            ]],
            ['name' => 'Pflege', 'price' => 'laut Angebot', 'items' => [
                'Sicherheitsupdates der eingesetzten Bibliotheken und Frameworks.',
                'Anpassung an neue Versionen der Laufzeitumgebung (zum Beispiel PHP, Datenbank, Browser), wenn die bisherige keine Sicherheitsupdates mehr erhält, '
                . 'im Rahmen des Kontingents oder nach Angebot.',
                'Neue Funktionen nur im vereinbarten Kontingent oder nach gesondertem Angebot.',
            ]],
         ],
         'notes' => [
            'Nicht enthalten sind der Betrieb von Servern, soweit nicht vereinbart, und Fehler, die durch Änderungen Dritter am Quellcode entstehen.',
            'Für Updates gelten dieselben Nutzungsrechte wie für die ursprüngliche Software.',
         ]],
    ];
}

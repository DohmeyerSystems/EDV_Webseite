# ENTWURF – Rechtstexte für Domains (nicht geprüft, nicht live)

> **Entwurf, keine Rechtsberatung.** Diese Texte sind nicht in die Website eingebaut. Bitte vor dem Livegang prüfen
> (lassen) und dann in `pages/legal/datenschutz.php` und `pages/legal/agb.php` übernehmen. Platzhalter in `[eckigen Klammern]`
> müssen Sie ausfüllen. Das Bestellformular unter `/dashboard/domains/order` verweist bereits auf die
> Datenschutzerklärung und die AGB; ohne diese Abschnitte stimmt der Verweis nicht.

## 1. Datenschutzerklärung: neuer Abschnitt „Domains“

Als Eintrag im Array der Abschnitte in `pages/legal/datenschutz.php`, z. B. nach „Zahlungen über Stripe“:

```php
['domains', 'Registrierung von Domains', <<<HTML
    <p>Wenn Sie bei mir eine Domain bestellen, registriere ich sie über die Skrime [Firmenname, Rechtsform und Anschrift laut
       Impressum von skrime.eu] („Skrime“) bei der Vergabestelle der jeweiligen Endung. Dafür übermittle ich die Inhaberdaten:
       Name, ggf. Firma, Anschrift, E-Mail-Adresse und Telefonnummer, bei einem Umzug zusätzlich den Auth-Code.
       Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO; ohne diese Angaben kann keine Domain registriert werden.</p>
    <p>Die Vergabestellen verarbeiten die Daten in eigener Verantwortung, etwa für die Domain-Datenbank (Whois/RDAP).
       Für .de ist das die DENIC eG, Kaiserstraße 75–77, 60329 Frankfurt am Main; für .eu der EURid vzw (Belgien).
       Bei Endungen mit Vergabestelle außerhalb der EU, z. B. .com (Verisign, USA), gehen die Daten in ein Drittland;
       Grundlage ist Art. 49 Abs. 1 lit. b DSGVO, weil die Registrierung sonst nicht möglich ist.
       Welche Daten öffentlich sichtbar sind, regelt die jeweilige Vergabestelle; bei .de sind Daten natürlicher Personen
       nicht öffentlich abrufbar.</p>
    <p>Mit Skrime besteht [ein Vertrag zur Auftragsverarbeitung nach Art. 28 DSGVO – bitte prüfen, ob Skrime einen AVV
       anbietet oder als eigener Verantwortlicher handelt]. Die Bestellung speichere ich, solange die Domain läuft, und danach
       für die gesetzlichen Aufbewahrungsfristen (Rechnungen 8 bzw. 10 Jahre). Den Auth-Code speichere ich verschlüsselt und
       lösche ihn, sobald der Umzug angestoßen oder die Bestellung abgelehnt ist.</p>
    HTML],
```

Außerdem in der Liste der Empfänger (falls vorhanden): „Skrime und die Vergabestellen der Domain-Endungen (nur bei
Domainbestellungen)“.

## 2. AGB: neuer Abschnitt „Domains“

Als eigener Abschnitt in `pages/legal/agb.php`, z. B. nach „Dienstleistungen“:

**Domains**

1. Ich vermittle die Registrierung von Domains über einen Partner bei der zuständigen Vergabestelle. Es gelten
   zusätzlich deren Vergabebedingungen (für .de die DENIC-Domainbedingungen, für .eu die Bedingungen des EURid);
   ich nenne sie auf Wunsch. Inhaber der Domain wird der Kunde mit den Daten aus seinem Konto.
2. Ob eine Domain frei ist, zeigt die Suche nur unverbindlich. Der Vertrag kommt erst zustande, wenn ich die Bestellung
   freigebe. Vorher ist nichts zu zahlen; lehne ich ab, entstehen keine Kosten.
3. Nach der Freigabe zahlt der Kunde das erste Jahr im Voraus über Stripe. Danach registriere ich die Domain bzw. stoße
   den Umzug an. Wird eine Domain vor der Registrierung anderweitig vergeben oder scheitert ein Umzug, erstatte ich den
   gezahlten Betrag. Eine Gewähr, dass eine Domain registriert werden kann, übernehme ich nicht.
4. Die Laufzeit beträgt ein Jahr und verlängert sich jeweils um ein weiteres Jahr, wenn nicht zum Ende des bezahlten
   Jahres gekündigt wird. Kündigen kann der Kunde jederzeit im Kundenbereich oder unter „Verträge hier kündigen“
   zum Ende des bezahlten Jahres. Nach dem Ende läuft die Domain aus und kann von Dritten registriert werden.
5. Für einen Umzug zu einem anderen Anbieter gebe ich den Auth-Code im Kundenbereich heraus. Bereits bezahlte Zeiträume
   werden bei einem Umzug oder einer Kündigung nicht anteilig erstattet.
6. Der Kunde ist dafür verantwortlich, dass er die Domain nutzen darf und mit ihr keine Rechte Dritter (Marken, Namen)
   verletzt. Er stellt mich von Ansprüchen Dritter frei, die auf einer solchen Verletzung beruhen.
7. Für Verbraucher gilt das Widerrufsrecht. Verlangt der Verbraucher ausdrücklich, dass ich vor Ende der Widerrufsfrist
   mit der Registrierung beginne, schuldet er bei einem Widerruf Wertersatz für die bereits erbrachte Leistung (§ 357a
   Abs. 2 BGB). Eine registrierte Domain kann nicht zurückgegeben werden; der Wertersatz entspricht in der Regel dem Preis
   des ersten Jahres. [Bitte prüfen: Ob die Registrierung als „vollständig erbrachte Dienstleistung“ das Widerrufsrecht
   nach § 356 Abs. 4 BGB erlöschen lässt, ist umstritten; der Text oben ist die vorsichtigere Lösung.]

## 3. Widerrufsbelehrung

Prüfen, ob die bestehende Belehrung in `pages/legal/widerruf.php` den Fall „Beginn vor Ablauf der Widerrufsfrist mit
Wertersatz“ für Dienstleistungen schon enthält. Das Bestellformular fragt diese Zustimmung ausdrücklich ab
(Häkchen „Ich verlange ausdrücklich, dass … vor Ende der Widerrufsfrist mit der Registrierung beginnt“) und speichert den
Zeitpunkt in `domain_subscriptions.accepted_at`.

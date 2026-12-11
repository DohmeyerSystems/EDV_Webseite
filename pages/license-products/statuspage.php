<?php
/**
 * Verkaufsteil der Produktseite /statusseite (Slug statuspage), eingebunden von pages/license-product.php.
 * Liefert HTML über und unter dem Bestellbereich. Die Bilder in assets/img/statusseite/ zeigen die Software
 * mit Beispieldaten einer erfundenen Firma (Musterwerk GmbH); so stehen sie auch auf der Seite.
 * Die Angaben folgen dem README der Statusseiten-Software: nichts versprechen, was sie nicht kann.
 * Erwartet aus dem Aufrufer: $price, $orderable (ohne Preis kein Betrag im Hero).
 */
require_once __DIR__ . '/../../includes/products.php';   // STATUS_PAGE_URL

$img = '/assets/img/statusseite/';
$liveHost = parse_url(STATUS_PAGE_URL, PHP_URL_HOST);
$newWindow = '<span class="sr-only"> (neues Fenster)</span>';

// Hero-Bild: öffentliche Seite im Browserrahmen, davor dieselbe Störung auf dem Handy
// Auf dem Handy nur das Handy-Bild: der Browserrahmen wäre dort zu klein zum Lesen
$aside = '<figure class="relative sm:pb-10 sm:pr-10">'
    . '<img src="' . $img . 'handy-stoerung.webp" alt="" width="540" height="969" class="sm:hidden block mx-auto w-[250px] h-auto rounded-[22px]"'
    .   ' style="border:6px solid var(--ds-navy-900);box-shadow:0 20px 50px rgba(0,0,0,.45);">'
    . '<span class="hidden sm:block rounded-[14px] overflow-hidden" style="background:var(--ds-navy-900);border:1px solid rgba(255,255,255,.10);box-shadow:0 30px 80px rgba(0,0,0,.45);">'
    .   '<span class="flex items-center gap-2 px-4 py-2.5" style="border-bottom:1px solid rgba(255,255,255,.08);">'
    .     str_repeat('<span class="w-2.5 h-2.5 rounded-full" style="background:var(--ds-ink-soft)"></span>', 3)
    .     '<span class="ml-3 text-xs px-3 py-1 rounded-md truncate" style="background:rgba(255,255,255,.06);color:var(--ds-muted-dark)">status.musterwerk.example</span>'
    .   '</span>'
    .   '<img src="' . $img . 'oeffentlich-stoerung.webp" alt="" width="1400" height="1214" class="block w-full h-auto aspect-[1400/1000] object-cover object-top" fetchpriority="high">'
    . '</span>'
    . '<img src="' . $img . 'handy-stoerung.webp" alt="" width="540" height="969"'
    .   ' class="hidden sm:block absolute right-0 bottom-0 w-[150px] lg:w-[170px] h-auto rounded-[22px]"'
    .   ' style="border:6px solid var(--ds-navy-900);box-shadow:0 20px 50px rgba(0,0,0,.45);">'
    . '<figcaption class="text-xs mt-3" style="color:var(--ds-muted-dark)">Beispiel mit erfundenen Daten</figcaption>'
    . '</figure>';

$top = ds_hero([
    'title'   => 'Ihre eigene Statusseite. Auf Ihrem Server.',
    'text'    => 'Wenn etwas ausfällt, sehen Ihre Kunden auf einen Blick, was betroffen ist und woran Sie arbeiten, statt Ihnen Mails zu schreiben. '
               . 'Die Software prüft Ihre Dienste selbst, benachrichtigt Abonnenten und läuft auf normalem Webspace.',
    'buttons' => [
        ['label' => $orderable ? 'Lizenz bestellen – ' . $price . ' im Monat' : 'Zur Bestellung', 'href' => '#bestellen', 'variant' => 'gold'],
        ['label' => 'Live ansehen', 'href' => STATUS_PAGE_URL, 'variant' => 'ghost-dark', 'icon' => 'fa-arrow-up-right-from-square',
         'attrs' => 'target="_blank" rel="noopener"'],
    ],
    'after'   => ($orderable ? '<p class="text-sm" style="color:var(--ds-muted-dark)">' . $price . ' im Monat, monatlich kündbar. ' . htmlspecialchars(priceTaxNote(false)) . '</p>' : '')
               . '<p class="text-sm leading-relaxed" style="color:var(--ds-muted-dark)">Meine eigene Statusseite auf <a href="' . STATUS_PAGE_URL
               . '" target="_blank" rel="noopener" class="underline underline-offset-2 text-white">' . htmlspecialchars($liveHost) . $newWindow . '</a> läuft mit genau dieser Software.</p>',
    'aside'   => $aside,
]);

// Funktionen in Zeilen: Bild und Text im Wechsel
$rows = [
    [
        'img' => 'verwaltung-meldung.webp', 'w' => 1600, 'h' => 1125,
        'alt' => 'Verwaltung der Statusseite: offene Störung mit dem Formular für eine neue Meldung, Vorlagen und der Benachrichtigung an 148 Abonnenten.',
        'cap' => 'Verwaltung: neue Meldung zu einer offenen Störung',
        'title' => 'Im Ernstfall: Dienste wählen, Vorlage einsetzen, veröffentlichen',
        'text' => 'Im Ernstfall haben Sie keinen Kopf für Formulare. Sie wählen die betroffenen Dienste, die Stufe und schreiben zwei Sätze; den Rest erledigt die Statusseite.',
        'points' => [
            'Zwei Stufen: Eingeschränkt oder Ausfall',
            'Vorlagen für typische Meldungen wie „Ursache gefunden“ oder „Behoben“',
            'Eine Minute lang zurücknehmen, bevor die Benachrichtigungen rausgehen',
            'Wartungen vorab ankündigen; sie zählen nicht als Ausfall',
        ],
    ],
    [
        'img' => 'oeffentlich-wartung.webp', 'w' => 1400, 'h' => 1181,
        'alt' => 'Öffentliche Statusseite: Dienste mit 90 Tagesbalken und Verfügbarkeit in Prozent, darunter eine geplante Wartung und die Störungen der letzten 7 Tage.',
        'cap' => 'Öffentliche Seite: Verfügbarkeit, geplante Wartung, Verlauf',
        'title' => 'Ihre Kunden sehen, was los ist',
        'text' => 'Oben steht in einem Satz, ob alles läuft. Darunter jeder Dienst mit seiner Verfügbarkeit der letzten 90 Tage, geplante Wartungen und was zuletzt war.',
        'points' => [
            'Betroffene Dienste, Beginn und letzte Meldung direkt im Banner',
            '90 Tagesbalken je Dienst, der Wert jedes Tages per Tippen oder Zeigen',
            'Verlauf der Störungen und Wartungen über 90 Tage',
            'Der Browser-Tab zeigt den Status, auch wenn die Seite im Hintergrund liegt',
        ],
    ],
    [
        'img' => 'verwaltung-uebersicht.webp', 'w' => 1600, 'h' => 1125,
        'alt' => 'Übersicht der Verwaltung: offene Störung und nächste Wartung, Verfügbarkeit der letzten 30 Tage, mittlere Dauer einer Störung, 148 Abonnenten und der Zustand der Dienste.',
        'cap' => 'Verwaltung: Übersicht',
        'title' => 'Sie prüft Ihre Dienste selbst',
        'text' => 'Die Statusseite fragt Ihre Dienste jede Minute ab. Fällt einer aus, eröffnet sie die Störung selbst und meldet sie, auch nachts.',
        'points' => [
            'Webseite (Statuscode und Zertifikat), Webseite mit Schlüsselwort, TCP-Port, Ping',
            '„Ausfall“ erst nach mehreren Fehlschlägen hintereinander, kein Fehlalarm bei einem Aussetzer',
            '„Eingeschränkt“, wenn die Antwort langsamer ist als Ihr Grenzwert',
            'Auf dem Webspace jede Minute, im Docker-Paket ab 30 Sekunden',
        ],
    ],
    [
        'img' => 'oeffentlich-dunkel.webp', 'w' => 1400, 'h' => 1071,
        'alt' => 'Öffentliche Statusseite in dunkler Darstellung: alle Systeme betriebsbereit, Dienste in Gruppen mit Tagesbalken.',
        'cap' => 'Öffentliche Seite in dunkler Darstellung',
        'title' => 'Sie sieht aus wie Ihre Firma',
        'text' => 'Name, Logo und Akzentfarbe sind Ihre. Die Seite läuft unter Ihrer Adresse, etwa status.ihre-firma.de, hell, dunkel oder nach Einstellung des Besuchers.',
        'points' => [
            'Akzentfarbe mit Kontrastprüfung, damit Knöpfe und Links lesbar bleiben',
            'Eigene Domain mit Umleitung auf HTTPS (das Zertifikat kommt vom Hoster)',
            'Dienste in Gruppen, auf Wunsch eingeklappt',
            'Deutsch und Englisch, auch in den E-Mails an Abonnenten',
        ],
    ],
];

ob_start();
echo $top;
?>
<section class="py-16 md:py-24" aria-labelledby="funktionen-titel">
    <div class="ds-container">
        <div class="flex flex-col gap-2.5 mb-12 max-w-2xl">
            <h2 id="funktionen-titel" class="font-display font-extrabold text-3xl md:text-[40px] leading-tight">Was die Statusseite kann</h2>
            <p class="text-base leading-relaxed" style="color:var(--ds-muted)">Die Bilder zeigen die Software mit Beispieldaten einer erfundenen Firma.</p>
        </div>
        <div class="flex flex-col gap-16 md:gap-24">
            <?php foreach ($rows as $i => $r): $flip = $i % 2 === 1; ?>
                <div class="grid gap-8 lg:gap-14 items-center [&>*]:min-w-0 <?= $flip ? 'lg:grid-cols-[1fr_1.3fr]' : 'lg:grid-cols-[1.3fr_1fr]' ?>" data-reveal>
                    <figure class="<?= $flip ? 'lg:order-2' : '' ?>">
                        <a href="<?= $img . $r['img'] ?>" target="_blank" rel="noopener" class="block rounded-[14px]">
                            <picture>
                            <?php // Auf dem Handy dieselbe Ansicht in Handybreite: die Desktop-Aufnahme wäre dort nicht lesbar ?>
                            <source media="(max-width: 639px)" srcset="<?= $img . str_replace('.webp', '-handy.webp', $r['img']) ?>" width="640" height="1247">
                            <img src="<?= $img . $r['img'] ?>" alt="<?= htmlspecialchars($r['alt']) ?>" width="<?= $r['w'] ?>" height="<?= $r['h'] ?>" loading="lazy" decoding="async"
                                 class="block w-full h-auto rounded-[14px]" style="border:1px solid var(--ds-border);box-shadow:0 1px 2px rgba(15,29,51,.06)">
                            </picture>
                            <span class="sr-only">(Bild in voller Größe, neues Fenster)</span>
                        </a>
                        <figcaption class="text-xs mt-2.5" style="color:var(--ds-muted)"><?= htmlspecialchars($r['cap']) ?> (Beispieldaten)</figcaption>
                    </figure>
                    <div class="flex flex-col gap-4">
                        <h3 class="font-display text-2xl md:text-3xl font-extrabold leading-tight"><?= ds_tight_punctuation($r['title']) ?></h3>
                        <p class="text-[16px] leading-relaxed" style="color:var(--ds-ink-soft)"><?= $r['text'] ?></p>
                        <ul class="flex flex-col gap-2.5 mt-1">
                            <?php foreach ($r['points'] as $p): ?>
                                <li class="flex gap-3 items-start text-[15px] leading-relaxed"><i class="fas fa-check ds-check mt-1.5 text-sm" aria-hidden="true"></i><span><?= $p ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="py-16 md:py-20 bg-white" style="border-top:1px solid var(--ds-border);border-bottom:1px solid var(--ds-border)" aria-labelledby="mehr-titel">
    <div class="ds-container grid gap-12 lg:grid-cols-[1.2fr_1fr] [&>*]:min-w-0">
        <div>
            <h2 id="mehr-titel" class="font-display font-extrabold text-3xl leading-tight mb-6">Außerdem dabei</h2>
            <ul class="grid gap-x-8 gap-y-3 sm:grid-cols-2 text-[15px] leading-relaxed">
                <?php foreach ([
                    'Benachrichtigung per E-Mail an Abonnenten, mit Bestätigung (Double-Opt-in)',
                    'Benachrichtigung an Discord und per Webhook',
                    'Versand über Ihren SMTP-Server, mit Warteschlange und neuen Versuchen',
                    'E-Mail-Vorlagen zum Anpassen',
                    'Ankündigungen oben auf der Seite, etwa neue Supportzeiten',
                    'Schnittstelle: der Stand als JSON unter /api/status',
                    'Benutzer mit Rollen und Zwei-Faktor-Anmeldung',
                    'Protokoll: wer wann was geändert hat',
                    'Besucherzahlen ohne Cookies und ohne gespeicherte IP-Adressen',
                    'Updates mit einem Klick, mit Sicherung und Rückweg',
                ] as $p): ?>
                    <li class="flex gap-3 items-start"><i class="fas fa-check ds-check mt-1.5 text-sm" aria-hidden="true"></i><span><?= $p ?></span></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div>
            <h2 class="font-display font-extrabold text-3xl leading-tight mb-6">Was Sie brauchen</h2>
            <dl class="flex flex-col gap-5 text-[15px] leading-relaxed">
                <div>
                    <dt class="font-semibold"><i class="fas fa-server text-sm mr-2" style="color:var(--ds-navy-600)" aria-hidden="true"></i>Webspace</dt>
                    <dd class="mt-1" style="color:var(--ds-ink-soft)">PHP 8.1 oder neuer, MySQL 5.7+ oder MariaDB 10.3+, Apache mit mod_rewrite und ein Cronjob jede Minute. Ping geht nur, wo der Hoster PHP den Befehl ping ausführen lässt; sonst prüfen Sie per TCP-Port.</dd>
                </div>
                <div>
                    <dt class="font-semibold"><i class="fab fa-docker text-sm mr-2" style="color:var(--ds-navy-600)" aria-hidden="true"></i>Oder Docker</dt>
                    <dd class="mt-1" style="color:var(--ds-ink-soft)">Das Paket bringt Webserver, Datenbank und Hintergrunddienst mit. Entpacken, Datenbank-Passwort festlegen, <code class="text-sm">docker compose up -d</code>.</dd>
                </div>
                <div>
                    <dt class="font-semibold"><i class="fas fa-wand-magic-sparkles text-sm mr-2" style="color:var(--ds-navy-600)" aria-hidden="true"></i>Einrichtung</dt>
                    <dd class="mt-1" style="color:var(--ds-ink-soft)">Paket aus dem Kundenbereich hochladen und dort die Domain als Bindung der Lizenz eintragen. Dann die Adresse öffnen: Der Installer fragt nach Lizenzschlüssel, Datenbank und erstem Konto (im Docker-Paket nur nach Lizenz und Konto).</dd>
                </div>
            </dl>
            <p class="text-sm mt-6 rounded-lg px-4 py-3" style="background:var(--ds-info-bg);color:var(--ds-ink-soft)">
                Mein Rat: Betreiben Sie die Statusseite nicht auf demselben Server wie die Dienste, die sie anzeigt. Sonst fällt sie mit ihnen aus.
            </p>
        </div>
    </div>
</section>
<?php
$topHtml = ob_get_clean();

$faq = [
    ['q' => 'Kann ich mir die Statusseite vorher ansehen?',
     'a' => 'Ja: Meine eigene läuft auf <a href="' . STATUS_PAGE_URL . '" target="_blank" rel="noopener" class="underline">' . htmlspecialchars($liveHost) . $newWindow . '</a>. '
          . 'Die Bilder oben zeigen außerdem die Verwaltung. Und weil das Abo monatlich kündbar ist, binden Sie sich höchstens einen Monat.'],
    ['q' => 'Wo liegen die Daten?',
     'a' => 'Bei Ihnen. Die Statusseite läuft auf Ihrem Webspace oder Server, Dienste, Meldungen und Abonnenten stehen in Ihrer Datenbank. '
          . 'Mit meinem Lizenzserver spricht sie nur, um die Lizenz zu prüfen und Updates zu holen.'],
    ['q' => 'Wer hilft, wenn bei der Einrichtung oder im Betrieb etwas hakt?',
     'a' => 'Ich. Fragen, Fehler und Wünsche schicken Sie über das <a href="/ticket" class="underline">Support-Formular</a>; '
          . 'den Link finden Sie auch in der Verwaltung der Statusseite unter Hilfe. Die Anfrage landet direkt bei mir, nicht in einem Callcenter.'],
    ['q' => 'Was passiert, wenn mein Server den Lizenzserver nicht erreicht?',
     'a' => 'Nichts Spürbares. Die Statusseite prüft die Lizenz alle 6 Stunden und läuft mit dem letzten bestätigten Stand bis zu 7 Tage weiter.'],
    ['q' => 'Was passiert nach einer Kündigung?',
     'a' => 'Zum Ende des bezahlten Monats hört die Software auf zu prüfen und zu benachrichtigen. Ihre Besucher sehen noch 30 Tage den letzten Stand mit dem Hinweis, '
          . 'dass die Seite nicht mehr aktualisiert wird. Bestellen Sie später neu, läuft sie mit Ihren Daten weiter.'],
    ['q' => 'Kann ich die Statusseite für mehrere Domains nutzen?',
     'a' => 'Eine Lizenz gilt für eine Domain oder IP-Adresse. Bei einem Umzug ändern Sie die Bindung selbst im Kundenbereich. Für eine zweite Statusseite schreiben Sie mir bitte.'],
];

ob_start();
?>
<section class="pb-16 md:pb-24" aria-labelledby="faq-titel">
    <div class="ds-container">
        <h2 id="faq-titel" class="font-display font-extrabold text-3xl leading-tight mb-8 text-center">Häufige Fragen</h2>
        <?= ds_faq($faq) ?>
    </div>
</section>
<?php
return [
    'top'         => $topHtml,
    'bottom'      => ob_get_clean(),
    'title'       => 'Statusseite zum Selbsthosten – Lizenz im Monatsabo – Dohmeyer Systems',
    'description' => 'Eigene Statusseite auf Ihrem Webspace: prüft Ihre Dienste, meldet Störungen und Wartungen, benachrichtigt per E-Mail, Discord und Webhook. '
                   . ($orderable ? $price . ' im Monat, monatlich kündbar.' : 'Lizenz im Monatsabo.'),
];

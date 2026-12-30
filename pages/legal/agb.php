<?php
// Bei inhaltlichen Änderungen anheben: Kunden sehen hier, welche Fassung sie angenommen haben.
const AGB_VERSION = '23.12.2026';

$pageTitle = 'AGB – Dohmeyer Systems';
$pageDescription = 'Allgemeine Geschäftsbedingungen von Dohmeyer Systems für Projekte, Abos und Hosting.';

ob_start();
?>

<!-- Hero Section -->
<section class="hero-gradient text-white py-16 md:py-20 relative overflow-hidden">
    <!-- Decorative top gradient line -->
    <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-primary-500 via-primary-600 to-primary-700"></div>

    <!-- Animated background shapes -->
    <div class="absolute inset-0 overflow-hidden opacity-10">
        <div class="absolute -top-1/2 -right-1/2 w-full h-full bg-gradient-to-br from-primary-400 to-transparent rounded-full blur-3xl animate-pulse"></div>
        <div class="absolute -bottom-1/2 -left-1/2 w-full h-full bg-gradient-to-tr from-primary-600 to-transparent rounded-full blur-3xl animate-pulse" style="animation-delay: 2s;"></div>
    </div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <div class="text-center">
            <!-- Badge -->
            <div class="inline-flex items-center px-4 py-2 bg-white/10 backdrop-blur-sm rounded-full text-sm font-semibold mb-4 border border-white/20">
                <svg class="w-4 h-4 mr-2" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h8a2 2 0 012 2v12a1 1 0 110 2h-3a1 1 0 01-1-1v-2a1 1 0 00-1-1H9a1 1 0 00-1 1v2a1 1 0 01-1 1H4a1 1 0 110-2V4zm3 1h2v2H7V5zm2 4H7v2h2V9zm2-4h2v2h-2V5zm2 4h-2v2h2V9z" clip-rule="evenodd"></path>
                </svg>
                Rechtliches
            </div>

            <h1 class="text-3xl sm:text-4xl md:text-5xl lg:text-6xl font-bold mb-4 leading-tight [overflow-wrap:anywhere] [hyphens:auto]">
                Allgemeine Geschäftsbedingungen
            </h1>

            <p class="text-lg md:text-xl text-gray-200 max-w-3xl mx-auto">
                Stand: <?= AGB_VERSION ?>
            </p>
        </div>
    </div>

    <!-- Decorative bottom wave -->
    <div class="absolute bottom-0 left-0 right-0">
        <svg class="w-full h-12 md:h-16" viewBox="0 0 1440 120" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none">
            <path d="M0,64L48,69.3C96,75,192,85,288,80C384,75,480,53,576,48C672,43,768,53,864,58.7C960,64,1056,64,1152,58.7C1248,53,1344,43,1392,37.3L1440,32L1440,120L1392,120C1344,120,1248,120,1152,120C1056,120,960,120,864,120C768,120,672,120,576,120C480,120,384,120,288,120C192,120,96,120,48,120L0,120Z" fill="white" fill-opacity="1"></path>
        </svg>
    </div>
</section>

<!-- Content Section -->
<section class="py-16 bg-gradient-to-b from-gray-50 to-white">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">

        <!-- Intro Notice -->
        <div class="bg-blue-50 border-l-4 border-blue-500 p-6 rounded-r-xl mb-8">
            <div class="flex items-start">
                <div class="flex-shrink-0">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div class="ml-3">
                    <p class="text-sm text-blue-800">
                        Diese AGB gelten für alle Verträge, die über den Online-Shop unter dohmeyer-systems.de zwischen dem Anbieter und dem Kunden geschlossen werden.
                    </p>
                </div>
            </div>
        </div>

        <!-- Anbieter Information -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8">
            <h2 class="text-2xl font-bold text-gray-900 mb-4">Anbieter</h2>
            <div class="text-gray-700 space-y-2">
                <p><strong>Dohmeyer Systems</strong> (Einzelunternehmen)</p>
                <p>Inhaber: Phil Dohmeyer</p>
                <p>Anschrift: Im Grützeberg 2, 31535 Neustadt am Rübenberge, Deutschland</p>
                <p>Telefon: <?= SITE_PHONE ?></p>
                <p>E-Mail: vertrieb@dohmeyer-systems.de</p>
                <p>Website: https://dohmeyer-systems.de</p>
            </div>
        </div>

        <!-- § 1 Geltungsbereich -->
        <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-8 mb-6">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 bg-gradient-to-br from-blue-500 to-blue-700 rounded-lg flex items-center justify-center flex-shrink-0">
                    <span class="text-white font-bold text-sm">§1</span>
                </div>
                <h3 class="text-xl font-bold text-gray-900">Geltungsbereich</h3>
            </div>
            <div class="space-y-3 text-gray-700 text-sm leading-relaxed pl-13">
                <p><strong>(1)</strong> Diese Allgemeinen Geschäftsbedingungen ("AGB") gelten für alle Verträge, die über den Online-Shop unter dohmeyer-systems.de zwischen dem Anbieter und dem Kunden geschlossen werden.</p>
                <p><strong>(2)</strong> Kunden im Sinne dieser AGB sind (i) Verbraucher im Sinne des § 13 BGB und (ii) Unternehmer im Sinne des § 14 BGB.</p>
                <p><strong>(3)</strong> Abweichende, entgegenstehende oder ergänzende Geschäftsbedingungen des Kunden werden nur dann Vertragsbestandteil, wenn der Anbieter ihrer Geltung ausdrücklich in Textform zustimmt.</p>
                <p><strong>(4)</strong> Für gebuchte Website-Wartung und vereinbarte Pflege von Individualsoftware gelten ergänzend die <a href="/wartungsbedingungen" class="underline">Wartungsbedingungen</a>.</p>
            </div>
        </div>

        <!-- § 2 Vertragsgegenstand -->
        <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-8 mb-6">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 bg-gradient-to-br from-green-500 to-green-700 rounded-lg flex items-center justify-center flex-shrink-0">
                    <span class="text-white font-bold text-sm">§2</span>
                </div>
                <h3 class="text-xl font-bold text-gray-900">Vertragsgegenstand</h3>
            </div>
            <div class="space-y-3 text-gray-700 text-sm leading-relaxed pl-13">
                <p><strong>(1)</strong> Vertragsgegenstand sind (a) digitale Inhalte und/oder digitale Produkte, die nicht auf einem körperlichen Datenträger geliefert werden (z. B. Downloads, Templates, Audio-/Video-Dateien, Software, Dokumente) sowie (b) Dienstleistungen (z. B. Beratung, Support, sonstige Leistungen), jeweils wie im Online-Shop beschrieben.</p>
                <p><strong>(2)</strong> Soweit der Anbieter ein Kundenkonto bereitstellt, kann die Bereitstellung digitaler Inhalte durch Download-Link und/oder über das Kundenkonto erfolgen.</p>
            </div>
        </div>

        <!-- § 3 Vertragsschluss -->
        <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-8 mb-6">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 bg-gradient-to-br from-purple-500 to-purple-700 rounded-lg flex items-center justify-center flex-shrink-0">
                    <span class="text-white font-bold text-sm">§3</span>
                </div>
                <h3 class="text-xl font-bold text-gray-900">Vertragsschluss im Online-Shop</h3>
            </div>
            <div class="space-y-3 text-gray-700 text-sm leading-relaxed pl-13">
                <p><strong>(1)</strong> Die im Online-Shop dargestellten Produkte/Leistungen stellen kein rechtlich bindendes Angebot dar, sondern eine Aufforderung zur Abgabe einer Bestellung.</p>
                <p><strong>(2)</strong> Der Kunde kann Produkte/Leistungen im Online-Shop auswählen und im elektronischen Warenkorb sammeln. Im Checkout gibt der Kunde durch Anklicken der hierfür vorgesehenen Schaltfläche (z. B. "zahlungspflichtig bestellen") ein verbindliches Angebot zum Vertragsschluss ab.</p>
                <p><strong>(3)</strong> Der Anbieter bestätigt den Eingang der Bestellung in der Regel per E-Mail (Eingangsbestätigung). Diese Eingangsbestätigung stellt noch keine Annahme dar.</p>
                <p><strong>(4)</strong> Der Vertrag kommt zustande, sobald der Anbieter das Angebot des Kunden annimmt, insbesondere durch (a) ausdrückliche Auftragsbestätigung in Textform oder (b) Freischaltung/Bereitstellung der digitalen Inhalte oder (c) Beginn der Dienstleistungserbringung.</p>
            </div>
        </div>

        <!-- § 4 Preise, Umsatzsteuer -->
        <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-8 mb-6">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 bg-gradient-to-br from-yellow-500 to-yellow-700 rounded-lg flex items-center justify-center flex-shrink-0">
                    <span class="text-white font-bold text-sm">§4</span>
                </div>
                <h3 class="text-xl font-bold text-gray-900">Preise, Umsatzsteuer</h3>
            </div>
            <div class="space-y-3 text-gray-700 text-sm leading-relaxed pl-13">
                <p><strong>(1)</strong> Alle Preise werden im Online-Shop angegeben.</p>
                <p><strong>(2)</strong> Gegenüber Verbrauchern werden Endpreise inklusive gesetzlicher Umsatzsteuer ausgewiesen, soweit Umsatzsteuer anfällt. Gegenüber Unternehmern kann die Umsatzsteuer gesondert ausgewiesen werden. Maßgeblich sind die Angaben im Checkout.</p>
            </div>
        </div>

        <!-- § 5 Zahlungsabwicklung über Stripe -->
        <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-8 mb-6">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 bg-gradient-to-br from-red-500 to-red-700 rounded-lg flex items-center justify-center flex-shrink-0">
                    <span class="text-white font-bold text-sm">§5</span>
                </div>
                <h3 class="text-xl font-bold text-gray-900">Zahlungsabwicklung über Stripe</h3>
            </div>
            <div class="space-y-3 text-gray-700 text-sm leading-relaxed pl-13">
                <p><strong>(1)</strong> Die Zahlungsabwicklung erfolgt über den Zahlungsdienstleister Stripe Payments Europe, Ltd. ("Stripe") unter Nutzung der im Checkout angebotenen Zahlungsarten.</p>
                <p><strong>(2)</strong> Der Kaufpreis ist unmittelbar mit Vertragsschluss fällig, sofern im Checkout nichts Abweichendes angegeben ist.</p>
                <p><strong>(3)</strong> Der Anbieter behält sich vor, digitale Inhalte erst nach erfolgreicher Zahlungsbestätigung bereitzustellen.</p>
                <p><strong>(4)</strong> Bei Abonnements (z. B. Hosting, Lizenzen) wird das monatliche Entgelt jeweils zu Beginn eines Abrechnungszeitraums über das im Checkout hinterlegte Zahlungsmittel eingezogen. Der Kunde kann das Zahlungsmittel jederzeit im Kundenportal ändern.</p>
            </div>
        </div>

        <!-- § 6 Bereitstellung digitaler Inhalte -->
        <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-8 mb-6">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 bg-gradient-to-br from-indigo-500 to-indigo-700 rounded-lg flex items-center justify-center flex-shrink-0">
                    <span class="text-white font-bold text-sm">§6</span>
                </div>
                <h3 class="text-xl font-bold text-gray-900">Bereitstellung digitaler Inhalte (Download/Account)</h3>
            </div>
            <div class="space-y-3 text-gray-700 text-sm leading-relaxed pl-13">
                <p><strong>(1)</strong> Digitale Inhalte werden – soweit im Online-Shop nicht anders angegeben – nach erfolgreicher Zahlung durch (a) Download-Link und/oder (b) Bereitstellung im Kundenkonto zugänglich gemacht.</p>
                <p><strong>(2)</strong> Der Kunde ist dafür verantwortlich, die technischen Voraussetzungen für den Empfang/Download/ die Nutzung bereitzuhalten (insb. Internetzugang, kompatible Hard-/Software, ausreichender Speicher).</p>
                <p><strong>(3)</strong> Soweit Zugriffsdaten bereitgestellt werden, hat der Kunde diese geheim zu halten und vor dem Zugriff Dritter zu schützen.</p>
            </div>
        </div>

        <!-- § 7 Einräumung von Nutzungsrechten -->
        <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-8 mb-6">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 bg-gradient-to-br from-pink-500 to-pink-700 rounded-lg flex items-center justify-center flex-shrink-0">
                    <span class="text-white font-bold text-sm">§7</span>
                </div>
                <h3 class="text-xl font-bold text-gray-900">Einräumung von Nutzungsrechten</h3>
            </div>
            <div class="space-y-3 text-gray-700 text-sm leading-relaxed pl-13">
                <p><strong>(1)</strong> Sofern nicht im Online-Shop ausdrücklich abweichend geregelt, erhält der Kunde nach vollständiger Zahlung ein einfaches (nicht ausschließliches), nicht übertragbares, nicht unterlizenzierbares Nutzungsrecht an den erworbenen digitalen Inhalten für eigene Zwecke im vertraglich vorgesehenen Umfang.</p>
                <p><strong>(2)</strong> Nicht gestattet sind insbesondere: öffentliche Zugänglichmachung, Weitergabe an Dritte, Vervielfältigung über das für die Nutzung Erforderliche hinaus, Weiterverkauf sowie Bearbeitung/Umgestaltung zu Verwertungszwecken, sofern nicht gesetzlich erlaubt oder vertraglich ausdrücklich gestattet.</p>
                <p><strong>(3)</strong> Zwingende gesetzliche Nutzungsbefugnisse (z. B. Schranken des Urheberrechts) bleiben unberührt.</p>
            </div>
        </div>

        <!-- § 8 Dienstleistungen -->
        <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-8 mb-6">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 bg-gradient-to-br from-teal-500 to-teal-700 rounded-lg flex items-center justify-center flex-shrink-0">
                    <span class="text-white font-bold text-sm">§8</span>
                </div>
                <h3 class="text-xl font-bold text-gray-900">Dienstleistungen</h3>
            </div>
            <div class="space-y-3 text-gray-700 text-sm leading-relaxed pl-13">
                <p><strong>(1)</strong> Art, Umfang, Inhalt und ggf. Terminierung von Dienstleistungen ergeben sich aus der Leistungsbeschreibung im Online-Shop sowie aus der Bestell-/Auftragsbestätigung.</p>
                <p><strong>(2)</strong> Soweit für die Dienstleistung eine Mitwirkung des Kunden erforderlich ist (z. B. Bereitstellung von Informationen, Materialien, Zugängen), hat der Kunde diese rechtzeitig und vollständig zu erbringen. Verzögerungen, die auf fehlender oder verspäteter Mitwirkung beruhen, hat der Anbieter nicht zu vertreten.</p>
            </div>
        </div>

        <!-- § 9 Widerrufsrecht -->
        <div class="bg-gradient-to-br from-blue-50 to-indigo-50 rounded-xl border-2 border-blue-200 p-8 mb-6">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 bg-blue-600 rounded-lg flex items-center justify-center flex-shrink-0">
                    <span class="text-white font-bold text-sm">§9</span>
                </div>
                <h3 class="text-xl font-bold text-gray-900">Widerrufsrecht (nur Verbraucher)</h3>
            </div>
            <div class="space-y-3 text-gray-700 text-sm leading-relaxed pl-13">
                <p>Verbrauchern steht grundsätzlich ein gesetzliches Widerrufsrecht zu. Das Widerrufsrecht besteht nicht bzw. kann vorzeitig erlöschen, insbesondere bei digitalen Inhalten sowie bei Dienstleistungen, wenn die gesetzlichen Voraussetzungen erfüllt sind.</p>
                <p>Einzelheiten ergeben sich aus der <a href="/widerruf" class="text-primary-600 hover:text-primary-700 font-semibold underline">Widerrufsbelehrung</a>, die im Online-Shop bereitgestellt wird.</p>
            </div>
        </div>

        <!-- § 10 Mängelrechte / Gewährleistung -->
        <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-8 mb-6">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 bg-gradient-to-br from-orange-500 to-orange-700 rounded-lg flex items-center justify-center flex-shrink-0">
                    <span class="text-white font-bold text-sm">§10</span>
                </div>
                <h3 class="text-xl font-bold text-gray-900">Mängelrechte / Gewährleistung</h3>
            </div>
            <div class="space-y-3 text-gray-700 text-sm leading-relaxed pl-13">
                <p><strong>(1)</strong> Für Verbraucher gelten bei digitalen Produkten/digitalen Dienstleistungen die gesetzlichen Mängelrechte, insbesondere nach den Vorschriften über digitale Produkte.</p>
                <p><strong>(2)</strong> Für Unternehmer gelten die gesetzlichen Mängelrechte mit der Maßgabe, dass der Kunde den Anbieter bei offensichtlichen Mängeln unverzüglich nach Entdeckung in Textform informiert.</p>
                <p><strong>(3)</strong> Im Übrigen bleiben zwingende gesetzliche Vorschriften unberührt.</p>
            </div>
        </div>

        <!-- § 11 Haftung -->
        <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-8 mb-6">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 bg-gradient-to-br from-red-500 to-red-700 rounded-lg flex items-center justify-center flex-shrink-0">
                    <span class="text-white font-bold text-sm">§11</span>
                </div>
                <h3 class="text-xl font-bold text-gray-900">Haftung</h3>
            </div>
            <div class="space-y-3 text-gray-700 text-sm leading-relaxed pl-13">
                <p><strong>(1)</strong> Der Anbieter haftet unbeschränkt für Vorsatz und grobe Fahrlässigkeit sowie für Schäden aus der Verletzung des Lebens, des Körpers oder der Gesundheit.</p>
                <p><strong>(2)</strong> Bei leicht fahrlässiger Verletzung wesentlicher Vertragspflichten (Kardinalpflichten) ist die Haftung des Anbieters auf den vertragstypischen, vorhersehbaren Schaden begrenzt.</p>
                <p><strong>(3)</strong> Im Übrigen ist die Haftung des Anbieters – soweit gesetzlich zulässig – ausgeschlossen.</p>
                <p><strong>(4)</strong> Die Haftungsbeschränkungen gelten auch zugunsten der gesetzlichen Vertreter und Erfüllungsgehilfen des Anbieters.</p>
            </div>
        </div>

        <!-- § 12 Schlussbestimmungen -->
        <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-8 mb-8">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 bg-gradient-to-br from-gray-500 to-gray-700 rounded-lg flex items-center justify-center flex-shrink-0">
                    <span class="text-white font-bold text-sm">§12</span>
                </div>
                <h3 class="text-xl font-bold text-gray-900">Schlussbestimmungen</h3>
            </div>
            <div class="space-y-3 text-gray-700 text-sm leading-relaxed pl-13">
                <p><strong>(1)</strong> Es gilt deutsches Recht unter Ausschluss des UN-Kaufrechts. Bei Verbrauchern gilt diese Rechtswahl nur, soweit dadurch nicht der Schutz zwingender Bestimmungen des Rechts des Staates, in dem der Verbraucher seinen gewöhnlichen Aufenthalt hat, entzogen wird.</p>
                <p><strong>(2)</strong> Ist der Kunde Unternehmer, ist – soweit gesetzlich zulässig – ausschließlicher Gerichtsstand für alle Streitigkeiten aus und im Zusammenhang mit dem Vertragsverhältnis der Sitz des Anbieters.</p>
                <p><strong>(3)</strong> Sollten einzelne Bestimmungen dieser AGB ganz oder teilweise unwirksam sein oder werden, bleibt die Wirksamkeit der übrigen Bestimmungen unberührt.</p>
            </div>
        </div>


        <!-- Back to Home Link -->
        <div class="text-center">
            <a href="/" class="inline-flex items-center px-6 py-3 bg-gradient-to-r from-primary-600 to-primary-700 text-white rounded-xl font-semibold hover:from-primary-700 hover:to-primary-800 transition duration-200 shadow-lg hover:shadow-xl transform hover:scale-105">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                </svg>
                Zurück zur Startseite
            </a>
        </div>
    </div>
</section>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
?>
<?php
$pageTitle = 'Widerrufsbelehrung - Dohmeyer Systems';
$pageDescription = 'Widerrufsbelehrung und Muster-Widerrufsformular für Verbraucher';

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
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-8.707l-3-3a1 1 0 00-1.414 0l-3 3a1 1 0 001.414 1.414L9 9.414V13a1 1 0 102 0V9.414l1.293 1.293a1 1 0 001.414-1.414z" clip-rule="evenodd"></path>
                </svg>
                Verbraucherrechte
            </div>

            <h1 class="text-4xl md:text-5xl lg:text-6xl font-bold mb-4 leading-tight">
                Widerrufsbelehrung
            </h1>

            <p class="text-lg md:text-xl text-gray-200 max-w-3xl mx-auto">
                Informationen zu Ihrem gesetzlichen Widerrufsrecht für Verbraucher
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

        <!-- Anbieter Information -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-gray-500 to-gray-700 rounded-xl flex items-center justify-center">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path>
                    </svg>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Anbieter/Vertragspartner</h2>
            </div>

            <div class="bg-gray-50 p-6 rounded-lg border border-gray-200">
                <p>
                    <strong>Dohmeyer-Systems<!-- TODO: [VARIABLE: Firmenname] --> (Einzelunternehmen)</strong><br>
                    Inhaber: Phil Dohmeyer<!-- TODO: [VARIABLE: Inhabername] --><br>
                    Anschrift: Im Grützeberg 2, 31535 Neustadt am Rübenberge, Deutschland <!-- TODO: [VARIABLE: Straße, PLZ Ort, Land] --><br>
                    Telefon: <a href="tel:<?= SITE_PHONE_TEL ?>" class="text-primary-600 hover:text-primary-700"><?= SITE_PHONE ?></a><br>
                    E-Mail: <a href="mailto:vertrieb@dohmeyer-systems.de" class="text-primary-600 hover:text-primary-700">vertrieb@dohmeyer-systems.de</a><br>
                    Website: <a href="https://dohmeyer-systems.de" class="text-primary-600 hover:text-primary-700">Dohmeyer-Systems.de</a><!-- TODO: [VARIABLE: URL] --><br>
                    USt-IdNr.: DE353006783<!-- TODO: [VARIABLE: falls vorhanden] --><br>
                </p>
            </div>
        </div>

        <!-- Verbraucher Definition -->
        <div class="bg-gradient-to-br from-blue-50 to-indigo-50 rounded-2xl border-2 border-blue-200 p-6 mb-8">
            <div class="flex items-start gap-3">
                <svg class="w-6 h-6 text-blue-600 flex-shrink-0 mt-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                </svg>
                <div class="text-sm text-gray-700">
                    <p class="font-semibold mb-1">Widerrufsbelehrung (für Verbraucher)</p>
                    <p>Verbraucher ist jede natürliche Person, die ein Rechtsgeschäft zu Zwecken abschließt, die überwiegend weder ihrer gewerblichen noch ihrer selbständigen beruflichen Tätigkeit zugerechnet werden können.</p>
                </div>
            </div>
        </div>

        <!-- 1. Widerrufsrecht -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-blue-500 to-blue-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-lg">§1</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Widerrufsrecht</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Sie haben das Recht, binnen vierzehn Tagen ohne Angabe von Gründen diesen Vertrag zu widerrufen.</p>
            </div>
        </div>

        <!-- 2. Widerrufsfrist -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-green-500 to-green-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-lg">§2</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Widerrufsfrist</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Die Widerrufsfrist beträgt vierzehn Tage ab dem Tag des Vertragsschlusses.</p>
            </div>
        </div>

        <!-- 3. Ausübung des Widerrufs -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-purple-500 to-purple-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-lg">§3</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Ausübung des Widerrufs</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Um Ihr Widerrufsrecht auszuüben, müssen Sie uns</p>

                <p class="bg-gray-50 p-6 rounded-lg border border-gray-200">
                    <strong>Dohmeyer-Systems<!-- TODO: [VARIABLE: Firmenname] --></strong><br>
                    Im Grützeberg 2<!-- TODO: [VARIABLE: Straße, PLZ Ort, Land] --><br>
					31535 Neustadt am Rübenberge <br>
					Deutschland<br>
                    Telefon: <a href="tel:<?= SITE_PHONE_TEL ?>" class="text-primary-600 hover:text-primary-700"><?= SITE_PHONE ?></a><br>
                    E-Mail: <a href="mailto:vertrieb@dohmeyer-systems.de" class="text-primary-600 hover:text-primary-700">vertrieb@dohmeyer-systems.de</a><br>
                </p>

                <p>mittels einer eindeutigen Erklärung (z. B. ein mit der Post versandter Brief oder E-Mail) über Ihren Entschluss, diesen Vertrag zu widerrufen, informieren.</p>

                <p>Sie können dafür das beigefügte Muster-Widerrufsformular verwenden, das jedoch nicht vorgeschrieben ist.</p>

                <p>Zur Wahrung der Widerrufsfrist reicht es aus, dass Sie die Mitteilung über die Ausübung des Widerrufsrechts vor Ablauf der Widerrufsfrist absenden.</p>
            </div>
        </div>

        <!-- 4. Folgen des Widerrufs -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-orange-500 to-orange-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-lg">§4</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Folgen des Widerrufs</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Wenn Sie diesen Vertrag widerrufen, haben wir Ihnen alle Zahlungen, die wir von Ihnen erhalten haben, unverzüglich und spätestens binnen vierzehn Tagen ab dem Tag zurückzuzahlen, an dem die Mitteilung über Ihren Widerruf dieses Vertrags bei uns eingegangen ist.</p>

                <p>Für diese Rückzahlung verwenden wir dasselbe Zahlungsmittel, das Sie bei der ursprünglichen Transaktion eingesetzt haben, es sei denn, mit Ihnen wurde ausdrücklich etwas anderes vereinbart; in keinem Fall werden Ihnen wegen dieser Rückzahlung Entgelte berechnet.</p>
            </div>
        </div>

        <!-- 5. Besonderer Hinweis: Erlöschen des Widerrufsrechts bei digitalen Inhalten -->
        <div class="bg-gradient-to-br from-red-50 to-orange-50 rounded-2xl border-2 border-red-200 p-8 mb-8">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-12 h-12 bg-red-500 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-lg">§5</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Besonderer Hinweis: Erlöschen des Widerrufsrechts bei digitalen Inhalten</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Bei einem Vertrag über die Lieferung digitaler Inhalte, die nicht auf einem körperlichen Datenträger geliefert werden, erlischt das Widerrufsrecht vorzeitig, wenn</p>

                <p>(a) wir mit der Ausführung des Vertrags begonnen haben, nachdem Sie ausdrücklich zugestimmt haben, dass wir mit der Ausführung des Vertrags vor Ablauf der Widerrufsfrist beginnen, und</p>

                <p>(b) Sie Ihre Kenntnis davon bestätigt haben, dass Sie durch Ihre Zustimmung mit Beginn der Ausführung des Vertrags Ihr Widerrufsrecht verlieren.</p>

                <p class="bg-yellow-50 p-4 rounded border border-yellow-200">
                    <strong>Hinweis:</strong> Für die Wirksamkeit des vorzeitigen Erlöschens ist eine entsprechende Einwilligungs-/Bestätigungsabfrage im Checkout erforderlich. <!-- TODO: [VARIABLE: Checkout-Formulierung] -->.
                </p>
            </div>
        </div>

        <!-- 6. Besonderer Hinweis: Dienstleistungen -->
        <div class="bg-gradient-to-br from-purple-50 to-indigo-50 rounded-2xl border-2 border-purple-200 p-8 mb-8">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-12 h-12 bg-purple-500 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-lg">§6</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Besonderer Hinweis: Dienstleistungen</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Bei Dienstleistungen kann das Widerrufsrecht vorzeitig erlöschen, wenn wir die Dienstleistung vollständig erbracht haben und Sie zuvor ausdrücklich zugestimmt haben, dass wir vor Ablauf der Widerrufsfrist mit der Ausführung beginnen, und Sie Ihre Kenntnis vom Erlöschen des Widerrufsrechts bei vollständiger Vertragserfüllung bestätigt haben.</p>

                <p><strong>Vorzeitige Erfüllung:</strong> Sofern Sie verlangen, dass wir mit der Dienstleistung während der Widerrufsfrist beginnen, haben Sie uns einen angemessenen Betrag zu zahlen, der dem Anteil der bis zu dem Zeitpunkt, zu dem Sie uns von der Ausübung des Widerrufsrechts unterrichten, bereits erbrachten Dienstleistungen im Vergleich zum Gesamtumfang der im Vertrag vorgesehenen Dienstleistungen entspricht.</p>
            </div>
        </div>

        <!-- Muster-Widerrufsformular -->
        <div class="bg-gradient-to-br from-blue-50 to-indigo-50 rounded-2xl border-2 border-blue-200 p-8 mb-8">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-blue-500 to-blue-700 rounded-xl flex items-center justify-center">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Muster-Widerrufsformular</h2>
            </div>

            <p class="text-sm text-gray-600 italic mb-6">
                (Wenn Sie den Vertrag widerrufen wollen, dann füllen Sie bitte dieses Formular aus und senden Sie es zurück.)
            </p>

            <div class="bg-white p-6 rounded border border-gray-300 mb-6 font-mono text-sm">
                <p class="mb-4"><strong>An</strong></p>
                <p class="mb-6">
                    Dohmeyer-Systems<!-- TODO: [VARIABLE: Firmenname] --><br>
                    Im Grützeberg 2<!-- TODO: [VARIABLE: Straße, PLZ Ort, Land] --><br>
					31535 Neustadt am Rübenberge <br>
					Deutschland <br>
                    E-Mail: <a href="mailto:vertrieb@dohmeyer-systems.de" class="text-primary-600 hover:text-primary-700">vertrieb@dohmeyer-systems.de</a>
                </p>

                <p class="mb-4">
                    Hiermit widerrufe(n) ich/wir (*) den von mir/uns (*) abgeschlossenen Vertrag über den Kauf der folgenden digitalen Inhalte / die Erbringung der folgenden Dienstleistung:
                </p>

                <p class="border-b border-gray-300 pb-2 mb-4">
                    _____________________________________________
                </p>

                <p class="mb-4">
                    — Bestellt am (*) / erhalten am (*):
                </p>

                <p class="border-b border-gray-300 pb-2 mb-4">
                    _____________________________________________
                </p>

                <p class="mb-4">
                    — Name des/der Verbraucher(s):
                </p>

                <p class="border-b border-gray-300 pb-2 mb-4">
                    _____________________________________________
                </p>

                <p class="mb-4">
                    — Anschrift des/der Verbraucher(s):
                </p>

                <p class="border-b border-gray-300 pb-2 mb-4">
                    _____________________________________________
                </p>

                <p class="mb-4">
                    — Unterschrift des/der Verbraucher(s) (nur bei Mitteilung auf Papier):
                </p>

                <p class="border-b border-gray-300 pb-2 mb-4">
                    _____________________________________________
                </p>

                <p class="mb-4">
                    — Datum:
                </p>

                <p class="border-b border-gray-300 pb-2 mb-6">
                    _____________________________________________
                </p>

                <p class="text-xs text-gray-500">
                    (*) Unzutreffendes streichen.
                </p>
            </div>

            <div class="mt-6">
                <a href="mailto:vertrieb@dohmeyer-systems.de?subject=Widerruf&body=Hiermit%20widerrufe%20ich%20den%20Vertrag..."
                   class="inline-block bg-primary-600 text-white px-6 py-3 rounded-lg hover:bg-primary-700 transition duration-200 font-semibold">
                    <svg class="w-5 h-5 inline-block mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                    </svg>
                    Widerruf per E-Mail senden
                </a>
            </div>
        </div>

        <!-- Usage Instructions Card -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-teal-500 to-teal-700 rounded-xl flex items-center justify-center">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Hinweis zur Verwendung des Formulars</h2>
            </div>

            <div class="space-y-4 text-gray-700">
                <p>
                    Sie können das obige Muster-Widerrufsformular ausdrucken, ausfüllen und per Post an die oben genannte Adresse senden
                    oder als E-Mail an <a href="mailto:vertrieb@dohmeyer-systems.de" class="text-primary-600 hover:text-primary-700">vertrieb@dohmeyer-systems.de</a> schicken.
                </p>

                <p>
                    Alternativ können Sie auch eine andere eindeutige Erklärung über Ihren Entschluss, den Vertrag zu widerrufen, abgeben.
                    Das Muster-Widerrufsformular ist nicht zwingend vorgeschrieben.
                </p>
            </div>
        </div>

        <!-- Legal Disclaimer -->
        <div class="bg-gradient-to-br from-yellow-50 to-orange-50 rounded-2xl border-2 border-yellow-200 p-6 mb-8">
            <div class="flex items-start gap-3">
                <svg class="w-6 h-6 text-yellow-600 flex-shrink-0 mt-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                </svg>
                <div class="text-sm text-gray-700">
                    <p class="font-semibold mb-1">Rechtlicher Hinweis</p>
                    <p>Dieses Dokument ist ein Muster und ersetzt keine individuelle Rechtsberatung. Bitte prüfen/implementieren Sie zwingend die erforderlichen Checkout-Einwilligungen für digitale Inhalte/Services.</p>
                </div>
            </div>
        </div>

        <!-- Last Updated -->
        <div class="bg-gray-50 rounded-xl border border-gray-200 p-6 mb-8">
            <p class="text-sm text-gray-600">
                <strong>Stand:</strong> 30.12.2026
            </p>
        </div>

        <!-- Back to Home Link -->
        <div class="mt-12 text-center">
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
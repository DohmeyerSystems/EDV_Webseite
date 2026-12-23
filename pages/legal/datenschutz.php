<?php
$pageTitle = 'Datenschutzerklärung - Dohmeyer Systems';
$pageDescription = 'Datenschutzerklärung und Informationen zur Datenverarbeitung bei Dohmeyer Systems';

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
                    <path fill-rule="evenodd" d="M2.166 4.999A11.954 11.954 0 0010 1.944 11.954 11.954 0 0017.834 5c.11.65.166 1.32.166 2.001 0 5.225-3.34 9.67-8 11.317C5.34 16.67 2 12.225 2 7c0-.682.057-1.35.166-2.001zm11.541 3.708a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                </svg>
                Datenschutz & Sicherheit
            </div>

            <h1 class="text-4xl md:text-5xl lg:text-6xl font-bold mb-4 leading-tight">
                Datenschutzerklärung
            </h1>

            <p class="text-lg md:text-xl text-gray-200 max-w-3xl mx-auto">
               Stand: <?= date('d.m.Y'); ?>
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


        <!-- 1. Verantwortlicher -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-blue-500 to-blue-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-lg">§1</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Verantwortlicher</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Verantwortlicher im Sinne der DSGVO ist:</p>
                <p class="bg-gray-50 p-6 rounded-lg border border-gray-200">
                    <strong>Dohmeyer-Systems<!-- TODO: [VARIABLE: Firmenname] --> (Einzelunternehmen)</strong><br>
                    Inhaber: Phil Dohmeyer<!-- TODO: [VARIABLE: Inhabername] --><br>
                    Im Grützeberg 2, 31535 Neustadt am Rübenberge, Deutschland<!-- TODO: [VARIABLE: Straße, PLZ Ort, Land] --><br>
                    E-Mail: <a href="mailto:vertrieb@dohmeyer-systems.de" class="text-primary-600 hover:text-primary-700">vertrieb@dohmeyer-systems.de</a><br>
                    Website: <a href="https://dohmeyer-systems.de" class="text-primary-600 hover:text-primary-700">Dohmeyer-Systems.de</a><!-- TODO: [VARIABLE: URL] -->
                </p>
            </div>
        </div>

        <!-- 2. Datenschutzbeauftragter -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-green-500 to-green-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-lg">§2</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Datenschutzbeauftragter</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Ein Datenschutzbeauftragter ist bestellt: Ja <!-- TODO: [VARIABLE: Ja/Nein] -->.</p>
                <p>Sofern bestellt, erreichen Sie diesen unter: <a href="mailto:datenschutz@dohmeyer-systems.de" class="text-primary-600 hover:text-primary-700">datenschutz@dohmeyer-systems.de</a><!-- TODO: [VARIABLE: Kontaktdaten Datenschutzbeauftragter] -->.</p>
            </div>
        </div>

        <!-- 3. Zwecke, Rechtsgrundlagen und Kategorien -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-purple-500 to-purple-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-lg">§3</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Zwecke, Rechtsgrundlagen und Kategorien</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Wir verarbeiten personenbezogene Daten insbesondere zu folgenden Zwecken:</p>
                <ul>
                    <li>Bereitstellung der Website und IT-Sicherheit</li>
                    <li>Durchführung von Bestellungen (digitale Inhalte) und Vertragsabwicklung</li>
                    <li>Zahlungsabwicklung</li>
                    <li>Kommunikation (Anfragen, Support)</li>
                    <li>Reichweitenmessung/Analyse (nur nach Einwilligung)</li>
                </ul>
                <p>Rechtsgrundlagen sind – je nach Verarbeitung – insbesondere Art. 6 Abs. 1 lit. b DSGVO (Vertrag/Anbahnung), Art. 6 Abs. 1 lit. c DSGVO (rechtliche Pflicht), Art. 6 Abs. 1 lit. f DSGVO (berechtigte Interessen) sowie Art. 6 Abs. 1 lit. a DSGVO (Einwilligung).</p>
            </div>
        </div>

        <!-- 4. Datenverarbeitung beim Besuch der Website (Server-Logfiles) -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-orange-500 to-orange-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-lg">§4</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Datenverarbeitung beim Besuch der Website (Server-Logfiles)</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Beim Aufruf unserer Website werden durch den Hosting-Anbieter bzw. durch unsere Server automatisiert Daten verarbeitet (z. B. IP-Adresse, Datum/Uhrzeit, aufgerufene Seite/URL, Referrer-URL, User-Agent/Browser, ggf. Statuscodes).</p>
                <p>Zweck der Verarbeitung ist der sichere und stabile Betrieb der Website (Fehleranalyse, Missbrauchsabwehr). Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO.</p>
                <p><strong>Speicherdauer: 14 Tage</strong> <!-- TODO: [VARIABLE: z. B. 7/14/30 Tage] --></p>
            </div>
        </div>

        <!-- 5. Hosting und Auftragsverarbeitung -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-indigo-500 to-indigo-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-lg">§5</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Hosting</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Unsere Website wird gehostet bei: Dohmeyer-Systems, Im Grützeberg 2, 31535 Neustadt am Rübenberge<!-- TODO: [VARIABLE: Hosting-Anbieter inkl. Anschrift/Land] -->.</p>
            </div>
        </div>

        <!-- 6. Cookies, Einwilligungsmanagement (Cookie-Banner) -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-pink-500 to-pink-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-lg">§6</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Cookies, Einwilligungsmanagement (Cookie-Banner)</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Wir verwenden Cookies und ähnliche Technologien.</p>
                <p>(1) Technisch notwendige Cookies werden eingesetzt, um die Website ordnungsgemäß bereitzustellen.</p>
                <p>(2) Optionale Cookies (z. B. für Analyse/Marketing) setzen wir nur nach Ihrer Einwilligung.</p>
                <p>Einwilligungen verwalten wir über einen eigenen Cookie-Banner (Eigenimplementierung).</p>
                <p><strong>Funktionen/Protokollierung:</strong> <!-- TODO: [VARIABLE: z. B. Consent-Log, Zeitpunkt, Kategorien, Widerrufsmöglichkeit] -->.</p>
                <p>Sie können eine erteilte Einwilligung jederzeit mit Wirkung für die Zukunft widerrufen, indem Sie die Cookie-Einstellungen erneut aufrufen: Links unten auf das Cookie Symbol <!-- TODO: [VARIABLE: Link/Mechanismus] -->.</p>
            </div>
        </div>

        <!-- 7. Bestellungen, Kundenkonto, Downloads -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-teal-500 to-teal-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-lg">§7</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Bestellungen, Kundenkonto, Downloads</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Wenn Sie in unserem Online-Shop bestellen, verarbeiten wir insbesondere folgende Daten:</p>
                <ul>
                    <li>Bestelldaten (Produkt, Preis, Zeitpunkt, Status)</li>
                    <li>Kontaktdaten (z. B. E-Mail)</li>
                    <li>ggf. Rechnungsdaten (je nach Checkout)</li>
                    <li>technische Daten zur Bereitstellung von Downloads/Account (z. B. Login-Daten, Download-Historie)</li>
                </ul>
                <p>Zweck ist die Vertragsdurchführung und Bereitstellung der digitalen Inhalte bzw. Dienstleistungen. Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO.</p>
                <p><strong>Aufbewahrung:</strong> Nach handels- und steuerrechtlichen Vorgaben (z. B. Rechnungs-/Buchhaltungsunterlagen) sowie im Übrigen nach <!-- TODO: [VARIABLE: Löschkonzept] -->.</p>
            </div>
        </div>

        <!-- 8. Zahlungsabwicklung über Stripe -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-red-500 to-red-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-lg">§8</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Zahlungsabwicklung über Stripe</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Für die Zahlungsabwicklung nutzen wir Stripe Payments Europe, Ltd., 1 Grand Canal Street Lower, Grand Canal Dock, Dublin, D02 H210, Irland („Stripe“).</p>
                <p>Hierbei werden zur Durchführung der Zahlung die erforderlichen Bestell- und Zahlungsdaten an Stripe übermittelt (z. B. Name, E-Mail-Adresse, Betrag, Währung, Transaktionsdaten, ggf. Rechnungsdaten, Zahlungsart und Zahlungsmitteldaten). Die Eingabe der Zahlungsmitteldaten erfolgt direkt auf einer Seite von Stripe; wir erhalten keine vollständigen Karten- oder Kontodaten. Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO (Vertragserfüllung).</p>
                <p>Bei Abonnements speichert Stripe das gewählte Zahlungsmittel, um die laufenden Entgelte zu den vereinbarten Terminen einzuziehen (Art. 6 Abs. 1 lit. b DSGVO). Zur Betrugsprävention verarbeitet Stripe zudem Geräte- und Transaktionsdaten auf Grundlage unseres und des berechtigten Interesses von Stripe an sicheren Zahlungen (Art. 6 Abs. 1 lit. f DSGVO).</p>
                <p>Dabei kann eine Übermittlung an Stripe, Inc. in die USA erfolgen. Stripe ist unter dem EU-U.S. Data Privacy Framework zertifiziert; ergänzend gelten die Standardvertragsklauseln der EU-Kommission.</p>
                <p>Weitere Informationen zur Datenverarbeitung durch Stripe:
                <a href="https://stripe.com/de/privacy" target="_blank" rel="noopener noreferrer" class="text-primary-600 hover:text-primary-700">https://stripe.com/de/privacy</a></p>
            </div>
        </div>

        <!-- 9. Kontaktaufnahme -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-yellow-500 to-yellow-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-lg">§9</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Kontaktaufnahme</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Wenn Sie uns kontaktieren (z. B. per E-Mail), verarbeiten wir die von Ihnen mitgeteilten Daten zur Bearbeitung der Anfrage.</p>
                <p>Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO (bei vertraglicher/vorvertraglicher Kommunikation) und im Übrigen Art. 6 Abs. 1 lit. f DSGVO (berechtigtes Interesse an effizienter Kommunikation).</p>
                <p><strong>Speicherdauer: bis abschließende Bearbeitung + 6 Monate</strong> <!-- TODO: [VARIABLE: z. B. bis abschließende Bearbeitung + X Monate] -->.</p>
            </div>
        </div>

        <!-- 10. Kündigung und Schutz vor Missbrauch -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-slate-500 to-slate-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-sm">§10</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Kündigung und Schutz vor Missbrauch (Cloudflare Turnstile)</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>(1) Wenn Sie über <a href="/kuendigen">„Verträge hier kündigen“</a> einen Vertrag kündigen, speichern wir Ihre Angaben (Name, E-Mail-Adresse, Vertrag, Art, Grund und Zeitpunkt der Kündigung, auf Wunsch Kunden- oder Vertragsnummer) mit Datum und Uhrzeit des Eingangs und schicken Ihnen eine Eingangsbestätigung per E-Mail. Rechtsgrundlage ist Art. 6 Abs. 1 lit. c DSGVO in Verbindung mit § 312k BGB sowie Art. 6 Abs. 1 lit. b DSGVO. Die Erklärung bewahren wir als Nachweis bis zum Ablauf der Verjährungsfrist auf, in der Regel drei Jahre ab Ende des Jahres, in dem der Vertrag endet.</p>
                <p>(2) Kündigen Sie ohne Anmeldung, speichern wir zusätzlich einen mit einem geheimen Schlüssel gebildeten Prüfwert (HMAC) Ihrer IP-Adresse. Damit begrenzen wir, wie viele Kündigungen von einem Anschluss eingehen, damit niemand fremde Postfächer mit Bestätigungen füllt. Aus dem Prüfwert lässt sich die IP-Adresse nicht zurückrechnen; wir löschen ihn nach 7 Tagen. Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO (Schutz vor Missbrauch).</p>
                <p>(3) Bei der Registrierung, der Anmeldung, Projekt- und HostDesk-Anfragen und bei der Kündigung ohne Anmeldung nutzen wir Cloudflare Turnstile der Cloudflare, Inc., 101 Townsend St., San Francisco, CA 94107, USA. Turnstile prüft, ob ein Mensch das Formular absendet. Dafür lädt Ihr Browser ein Skript von Cloudflare und übermittelt technische Daten wie IP-Adresse, Browser- und Geräteangaben und Merkmale der Bedienung. Wir erhalten nur das Ergebnis der Prüfung. Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO; unser berechtigtes Interesse ist der Schutz unserer Formulare vor automatisiertem Missbrauch und Spam. Soweit dabei Informationen auf Ihrem Gerät gespeichert oder ausgelesen werden, ist das für den von Ihnen gewünschten Dienst unbedingt erforderlich (§ 25 Abs. 2 Nr. 2 TDDDG).</p>
                <p>Cloudflare ist nach dem EU-US Data Privacy Framework zertifiziert; die Übermittlung in die USA stützt sich auf den Angemessenheitsbeschluss der EU-Kommission. Mehr dazu: <a href="https://www.cloudflare.com/privacypolicy/" target="_blank" rel="noopener">Datenschutzerklärung von Cloudflare</a> und <a href="https://www.cloudflare.com/turnstile-privacy-policy/" target="_blank" rel="noopener">Datenschutzhinweise zu Turnstile</a>.</p>
                <p>Lädt Turnstile bei Ihnen nicht, können Sie jederzeit auch per E-Mail an <a href="mailto:<?= SITE_EMAIL ?>"><?= SITE_EMAIL ?></a> kündigen.</p>
            </div>
        </div>

        <!-- 11. Webanalyse: Google Analytics 4 (GA4) -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-blue-500 to-blue-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-sm">§11</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Webanalyse: Google Analytics 4 (GA4)</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Wir nutzen – nur nach Ihrer Einwilligung – Google Analytics 4, einen Webanalysedienst der Google Ireland Limited, Gordon House, Barrow Street, Dublin 4, Irland.</p>
                <p><strong>Zwecke:</strong> Reichweitenmessung, Analyse der Nutzung der Website, Verbesserung unseres Angebots.</p>
                <p><strong>Rechtsgrundlage:</strong> Art. 6 Abs. 1 lit. a DSGVO (Einwilligung).</p>
                <p>Verarbeitete Daten können insbesondere sein: Online-Kennungen (z. B. Cookie-IDs), Geräte-/Browserinformationen, IP-Adresse (ggf. gekürzt), Nutzungsdaten (Seitenaufrufe, Interaktionen), ungefähre Standortdaten.</p>
                <p><strong>Drittlandtransfer:</strong> Es kann nicht ausgeschlossen werden, dass Daten auch an Empfänger in Drittländern (insb. USA) übermittelt werden.</p>
            </div>
        </div>

        <!-- 12. Empfänger / Kategorien von Empfängern -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-green-500 to-green-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-sm">§12</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Empfänger / Kategorien von Empfängern</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Wir setzen Dienstleister ein, die personenbezogene Daten in unserem Auftrag verarbeiten (z. B. Hosting, IT-Dienstleister) oder als eigene Verantwortliche tätig werden (z. B. Zahlungsdienstleister).</p>
                <p><strong>Empfänger: Molli (Als Zahlungsdienstleiester) & sevDesk (Buchhaltung & Rechnung)</strong> <!-- TODO: [VARIABLE: Liste der wesentlichen Empfänger/Dienstleister] -->.</p>
            </div>
        </div>

        <!-- 13. Betroffenenrechte -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-purple-500 to-purple-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-sm">§13</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Betroffenenrechte</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Sie haben – je nach den Voraussetzungen der DSGVO – folgende Rechte:</p>
                <ul>
                    <li>Auskunft (Art. 15)</li>
                    <li>Berichtigung (Art. 16)</li>
                    <li>Löschung (Art. 17)</li>
                    <li>Einschränkung (Art. 18)</li>
                    <li>Datenübertragbarkeit (Art. 20)</li>
                    <li>Widerspruch (Art. 21)</li>
                </ul>
                <p>Wenn eine Verarbeitung auf Ihrer Einwilligung beruht, können Sie diese jederzeit mit Wirkung für die Zukunft widerrufen (Art. 7 Abs. 3 DSGVO).</p>
                <p>Sie haben außerdem das Recht, sich bei einer Datenschutzaufsichtsbehörde zu beschweren (Art. 77 DSGVO).</p>
            </div>
        </div>

        <!-- 14. Pflicht zur Bereitstellung von Daten -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-orange-500 to-orange-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-sm">§14</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Pflicht zur Bereitstellung von Daten</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Die Bereitstellung personenbezogener Daten ist für den Betrieb der Website technisch erforderlich. Für Vertragsabschlüsse sind bestimmte Daten erforderlich; ohne diese kann der Vertrag nicht oder nicht vollständig durchgeführt werden (z. B. E-Mail für Bereitstellung digitaler Inhalte, Zahlungsdaten für Zahlung).</p>
            </div>
        </div>

        <!-- 15. Automatisierte Entscheidungen / Profiling -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-indigo-500 to-indigo-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-sm">§15</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Automatisierte Entscheidungen / Profiling</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Automatisierte Entscheidungen im Einzelfall einschließlich Profiling im Sinne von Art. 22 DSGVO finden nicht statt. <!-- TODO: [VARIABLE: bestätigen oder anpassen] -->.</p>
            </div>
        </div>

        <!-- 16. Datensicherheit -->
        <div class="bg-white rounded-2xl shadow-xl border border-gray-100 p-8 mb-8 hover:shadow-2xl transition-shadow duration-200">
            <div class="flex items-center gap-3 mb-6">
                <div class="w-12 h-12 bg-gradient-to-br from-pink-500 to-pink-700 rounded-xl flex items-center justify-center">
                    <span class="text-white font-bold text-sm">§16</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">Datensicherheit</h2>
            </div>

            <div class="prose prose-lg max-w-none">
                <p>Wir treffen angemessene technische und organisatorische Maßnahmen zum Schutz personenbezogener Daten (Art. 32 DSGVO), insbesondere Verschlüsselung der Übertragung mittels TLS.</p>
            </div>
        </div>

        <!-- Last Updated -->
        <div class="bg-gray-50 rounded-xl border border-gray-200 p-6 mb-8">
            <p class="text-sm text-gray-600">
                <strong>Stand:</strong> <?php echo date('d.m.Y'); ?>
            </p>
        </div>

        <!-- Back to Home Link -->
        <div class="mt-12 text-center">
            <a href="/" class="inline-flex items-center px-6 py-3 bg-gradient-to-r from-primary-600 to-primary-700 text-white rounded-xl font-semibold hover:from-primary-700 hover:to-primary-800 transition duration-200 shadow-lg hover:shadow-xl transform hover:scale-105">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                </svg>
                <?php echo t('legal.back_to_home'); ?>
            </a>
        </div>
    </div>
</section>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
?>
<?php
$pageTitle = 'HostDesk – Lizenz anfragen';
$pageDescription = 'HostDesk ist ein modernes Hosting-Panel von Dohmeyer Systems. Jetzt Lizenz anfragen und einen ersten Blick auf das Panel werfen.';

// Handle form submission
$formError = '';
$formSuccess = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name    = sanitizeInput($_POST['name']    ?? '');
    $email   = sanitizeInput($_POST['email']   ?? '');
    $company = sanitizeInput($_POST['company'] ?? '');
    $domain  = sanitizeInput($_POST['domain']  ?? '');
    $street  = sanitizeInput($_POST['street']  ?? '');
    $zip     = sanitizeInput($_POST['zip']     ?? '');
    $city    = sanitizeInput($_POST['city']    ?? '');
    $country = sanitizeInput($_POST['country'] ?? 'DE');
    $message = sanitizeInput($_POST['message'] ?? '');

    $turnstileToken = $_POST['cf-turnstile-response'] ?? '';
    if (!verifyTurnstile($turnstileToken, $_SERVER['REMOTE_ADDR'] ?? '')) {
        $formError = 'Bitte bestätigen Sie, dass Sie kein Roboter sind.';
    } elseif (empty($name) || empty($email) || empty($domain) || empty($street) || empty($zip) || empty($city)) {
        $formError = 'Bitte fülle alle Pflichtfelder aus.';
    } elseif (!validateEmail($email)) {
        $formError = 'Bitte gib eine gültige E-Mail-Adresse an.';
    } else {
        try {
            $db  = getDB();
            $pdo = $db->getConnection();

            // Auto-create table if not exists
            $pdo->exec("CREATE TABLE IF NOT EXISTS `hostdesk_license_requests` (
                `id`         INT AUTO_INCREMENT PRIMARY KEY,
                `name`       VARCHAR(255) NOT NULL,
                `email`      VARCHAR(255) NOT NULL,
                `company`    VARCHAR(255) NULL,
                `domain`     VARCHAR(255) NOT NULL,
                `message`    TEXT NULL,
                `status`     ENUM('new','contacted','approved','rejected') NOT NULL DEFAULT 'new',
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $stmt = $pdo->prepare("INSERT INTO hostdesk_license_requests (name, email, company, domain, street, zip, city, country, message) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$name, $email, $company ?: null, $domain, $street, $zip, $city, $country, $message ?: null]);

            // Send notification email to admin via PHPMailer directly
            try {
                require_once __DIR__ . '/../includes/PHPMailer/Exception.php';
                require_once __DIR__ . '/../includes/PHPMailer/PHPMailer.php';
                require_once __DIR__ . '/../includes/PHPMailer/SMTP.php';

                $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
                $mail->isSMTP();
                $mail->Host       = SMTP_HOST;
                $mail->SMTPAuth   = true;
                $mail->Username   = SMTP_USERNAME;
                $mail->Password   = SMTP_PASSWORD;
                $mail->SMTPSecure = SMTP_ENCRYPTION;
                $mail->Port       = SMTP_PORT;
                $mail->CharSet    = 'UTF-8';

                $mail->setFrom(SMTP_USERNAME, SITE_NAME);
                $mail->addAddress(SITE_EMAIL);
                $mail->addReplyTo($email, $name);

                $mail->isHTML(true);
                $mail->Subject = 'Neue HostDesk Lizenzanfrage von ' . $name;
                $mail->Body    = "
                    <h2 style='font-family:sans-serif;'>Neue HostDesk Lizenzanfrage</h2>
                    <table cellpadding='8' style='border-collapse:collapse;font-family:sans-serif;font-size:14px;'>
                        <tr><td><strong>Name:</strong></td><td>" . htmlspecialchars($name) . "</td></tr>
                        <tr><td><strong>E-Mail:</strong></td><td>" . htmlspecialchars($email) . "</td></tr>
                        <tr><td><strong>Unternehmen:</strong></td><td>" . htmlspecialchars($company ?: '–') . "</td></tr>
                        <tr><td><strong>Domain / Server:</strong></td><td>" . htmlspecialchars($domain) . "</td></tr>
                        <tr><td><strong>Nachricht:</strong></td><td>" . nl2br(htmlspecialchars($message ?: '–')) . "</td></tr>
                    </table>
                    <p style='margin-top:16px;font-family:sans-serif;font-size:13px;color:#555;'>Bitte melde dich zeitnah beim Interessenten.</p>
                ";
                $mail->send();
            } catch (\Exception $e) {
                error_log('HostDesk admin email failed: ' . $e->getMessage());
            }

            // Discord Webhook Notification
            if (!empty(DISCORD_WEBHOOK_URL)) {
                try {
                    $embed = [
                        'embeds' => [[
                            'title'       => '📋 Neue HostDesk Lizenzanfrage',
                            'color'       => 0x0ea5e9,
                            'fields'      => [
                                ['name' => 'Name',            'value' => $name,               'inline' => true],
                                ['name' => 'E-Mail',          'value' => $email,              'inline' => true],
                                ['name' => 'Unternehmen',     'value' => $company ?: '–',     'inline' => true],
                                ['name' => 'Domain / Server', 'value' => '`' . $domain . '`', 'inline' => false],
                                ['name' => 'Nachricht',       'value' => $message ?: '–',     'inline' => false],
                            ],
                            'footer'      => ['text' => 'HostDesk · Dohmeyer Systems'],
                            'timestamp'   => date('c'),
                        ]],
                    ];

                    $ch = curl_init(DISCORD_WEBHOOK_URL);
                    curl_setopt_array($ch, [
                        CURLOPT_POST           => true,
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                        CURLOPT_POSTFIELDS     => json_encode($embed),
                        CURLOPT_TIMEOUT        => 5,
                    ]);
                    curl_exec($ch);
                    curl_close($ch);
                } catch (\Exception $e) {
                    error_log('HostDesk Discord webhook failed: ' . $e->getMessage());
                }
            }

            $formSuccess = 'Deine Anfrage wurde erfolgreich übermittelt! Wir melden uns in Kürze per E-Mail bei dir.';
        } catch (Exception $e) {
            error_log('HostDesk license request error: ' . $e->getMessage());
            $formError = 'Es ist ein Fehler aufgetreten. Bitte versuche es später erneut.';
        }
    }
}

$extraHead = defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)
    ? '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>'
    : '';

ob_start();
?>

<!-- ── Hero ──────────────────────────────────────────────────────────────────── -->
<section class="relative overflow-hidden text-white py-24 md:py-36"
         style="background: linear-gradient(135deg, #0f172a 0%, #1e3a5f 50%, #0369a1 100%);">

    <!-- Particle canvas -->
    <canvas id="hdCanvas" class="absolute inset-0 w-full h-full pointer-events-none" style="z-index:1;"></canvas>

    <!-- Animated blobs -->
    <div class="absolute inset-0 overflow-hidden pointer-events-none" style="z-index:0;">
        <div class="hd-blob" style="width:580px;height:580px;top:-15%;right:-8%;background:radial-gradient(circle,rgba(56,189,248,0.28),transparent 70%);animation-delay:0s;"></div>
        <div class="hd-blob" style="width:480px;height:480px;bottom:-12%;left:-6%;background:radial-gradient(circle,rgba(37,99,235,0.22),transparent 70%);animation-delay:3.5s;"></div>
        <div class="hd-blob" style="width:340px;height:340px;top:35%;left:38%;background:radial-gradient(circle,rgba(99,102,241,0.15),transparent 70%);animation-delay:7s;"></div>
    </div>
    <!-- Top accent line -->
    <div class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-sky-400 via-blue-500 to-indigo-500"></div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative" style="z-index:2;">
        <div class="text-center">

            <!-- Beta Badge -->
            <div class="inline-flex items-center gap-3 mb-8">
                <span class="inline-flex items-center px-3 py-1 bg-emerald-500/20 border border-emerald-400/40 text-emerald-300 text-xs font-bold rounded-full uppercase tracking-widest">
                    <span class="w-1.5 h-1.5 bg-emerald-400 rounded-full mr-1.5 animate-pulse"></span>
                    Beta verfügbar
                </span>
                <span class="text-white/40 text-xs hidden sm:inline">|</span>
                <span class="text-white/60 text-xs hidden sm:inline">Hosting-Software von Dohmeyer Systems</span>
            </div>

            <!-- Logo / Wordmark -->
            <div class="flex items-center justify-center gap-4 mb-6">
                <div class="w-16 h-16 bg-gradient-to-br from-sky-400 to-blue-600 rounded-2xl flex items-center justify-center shadow-2xl ring-1 ring-white/20">
                    <svg class="w-9 h-9 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M9 3H5a2 2 0 00-2 2v4m6-6h10a2 2 0 012 2v4M9 3v18m0 0h10a2 2 0 002-2V9M9 21H5a2 2 0 01-2-2V9m0 0h18"></path>
                    </svg>
                </div>
                <h1 class="text-5xl md:text-7xl font-extrabold tracking-tight">
                    Host<span class="text-sky-300">Desk</span>
                </h1>
            </div>

            <!-- Typewriter -->
            <div class="flex items-center justify-center gap-2 text-lg md:text-xl font-semibold text-sky-200 mb-3" style="min-height:2rem;">
                <span>Perfekt für</span>
                <span id="hd-tw" class="text-white font-bold"></span><span id="hd-cur" class="inline-block w-0.5 bg-white ml-0.5 align-middle" style="height:1.2em;animation:hdBlink .85s step-end infinite;"></span>
            </div>

            <p class="text-xl md:text-2xl text-sky-100 max-w-3xl mx-auto mb-4 leading-relaxed font-light">
                Ein Hosting-Panel, das du wirklich verwendest. Kein Bloat, kein 8-Tab-Management.
            </p>
            <p class="text-base text-white/50 max-w-2xl mx-auto mb-10">
                Pterodactyl · Proxmox · Plesk · Mollie · Stripe · Kundenportal – alles in einer Oberfläche.
            </p>

            <div class="flex flex-col sm:flex-row gap-4 justify-center">
                <a href="#features"
                   class="hd-mag inline-flex items-center justify-center bg-white text-blue-800 px-8 py-4 rounded-xl font-bold text-lg hover:bg-sky-50 shadow-2xl">
                    Features entdecken
                    <svg class="w-5 h-5 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </a>
                <a href="#lizenz-anfragen"
                   class="hd-mag inline-flex items-center justify-center border-2 border-white/70 text-white px-8 py-4 rounded-xl font-bold text-lg hover:bg-white hover:text-blue-800 shadow-xl backdrop-blur-sm">
                    Lizenz anfragen – 30 €/Monat
                    <svg class="w-5 h-5 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"></path>
                    </svg>
                </a>
            </div>

            <!-- Stats bar -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-6 pt-14 border-t border-white/20 mt-14 max-w-3xl mx-auto">
                <div class="text-center">
                    <div class="text-3xl font-extrabold text-white">30€</div>
                    <div class="text-sm text-sky-200 mt-1">pro Monat</div>
                </div>
                <div class="text-center">
                    <div class="text-3xl font-extrabold text-white">6+</div>
                    <div class="text-sm text-sky-200 mt-1">Integrationen</div>
                </div>
                <div class="text-center">
                    <div class="text-3xl font-extrabold text-white">DE</div>
                    <div class="text-sm text-sky-200 mt-1">Deutscher Support</div>
                </div>
                <div class="text-center">
                    <div class="text-3xl font-extrabold text-white">∞</div>
                    <div class="text-sm text-sky-200 mt-1">Kunden verwaltbar</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scroll indicator -->
    <div class="absolute bottom-20 md:bottom-24 left-1/2 -translate-x-1/2 flex flex-col items-center gap-1 hd-scroll-indicator" style="z-index:2;">
        <span class="text-white/40 text-xs font-semibold tracking-widest uppercase">Scroll</span>
        <svg class="w-5 h-5 text-white/40" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
        </svg>
    </div>

    <!-- Wave bottom -->
    <div class="absolute bottom-0 left-0 right-0">
        <svg viewBox="0 0 1440 80" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none" class="w-full h-12 md:h-20">
            <path d="M0,40 C360,80 1080,0 1440,40 L1440,80 L0,80 Z" fill="white"/>
        </svg>
    </div>
</section>

<!-- ── Features ───────────────────────────────────────────────────────────────── -->
<section id="features" class="py-24 bg-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

        <div class="text-center mb-16" data-reveal>
            <span class="inline-block px-4 py-1.5 bg-sky-100 text-sky-700 text-sm font-semibold rounded-full mb-4 tracking-wide uppercase">Features</span>
            <h2 class="text-3xl md:text-4xl font-bold text-gray-900 mb-4">Alles in einem Panel – nichts fehlt</h2>
            <p class="text-gray-500 text-lg max-w-2xl mx-auto">Kein Tab-Switching mehr zwischen Pterodactyl, Stripe und deiner Datenbank. Alles passiert an einem Ort – und du siehst immer, was gerade läuft.</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
            <?php
            $features = [
                [
                    'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7"/>',
                    'title' => 'Admin Dashboard',
                    'desc'  => 'Zentrales Cockpit für alle Kunden, Server, Rechnungen und Statistiken – alles auf einen Blick.',
                    'color' => 'bg-blue-100 text-blue-600',
                    'tag'   => 'Core',
                ],
                [
                    'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>',
                    'title' => 'Kundenportal',
                    'desc'  => 'Deine Kunden verwalten ihre Server, Rechnungen und Zugangsdaten selbstständig über ein eigenes Portal.',
                    'color' => 'bg-violet-100 text-violet-600',
                    'tag'   => 'Core',
                ],
                [
                    'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M12 5l7 7-7 7"/>',
                    'title' => 'Pterodactyl & WISP',
                    'desc'  => 'Vollständige Integration mit Pterodactyl und WISP – Server erstellen, starten, stoppen und verwalten direkt aus HostDesk.',
                    'color' => 'bg-sky-100 text-sky-600',
                    'tag'   => 'Integration',
                ],
                [
                    'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3H5a2 2 0 00-2 2v4m6-6h10a2 2 0 012 2v4M9 3v18m0 0h10a2 2 0 002-2V9M9 21H5a2 2 0 01-2-2V9m0 0h18"/>',
                    'title' => 'Proxmox (KVM & LXC)',
                    'desc'  => 'Erstelle und verwalte virtuelle Maschinen und Container – inklusive IPv6-only Produkte. KVM und LXC vollständig unterstützt.',
                    'color' => 'bg-orange-100 text-orange-600',
                    'tag'   => 'Integration',
                ],
                [
                    'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>',
                    'title' => 'Integrierte Status-Seite',
                    'desc'  => 'Eigene öffentliche Status-Seite für deine Dienste – Incidents, Wartungsfenster und Live-Status für deine Kunden.',
                    'color' => 'bg-emerald-100 text-emerald-600',
                    'tag'   => 'Core',
                ],
                [
                    'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9"/>',
                    'title' => 'Plesk & Keyweb',
                    'desc'  => 'Webhosting-Accounts direkt über Plesk und Keyweb anlegen und verwalten – ohne manuelles Eingreifen.',
                    'color' => 'bg-teal-100 text-teal-600',
                    'tag'   => 'Integration',
                ],
                [
                    'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>',
                    'title' => 'Mollie · Stripe · Coins',
                    'desc'  => 'Zahlungen per Kreditkarte, SEPA, iDEAL, PayPal und Kryptowährungen – flexibel und automatisiert.',
                    'color' => 'bg-green-100 text-green-600',
                    'tag'   => 'Zahlung',
                ],
                [
                    'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 13h.01M13 13h.01M17 13h.01M17 17h.01M13 17h.01M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z"/>',
                    'title' => 'Automatische Rechnungen',
                    'desc'  => 'Rechnungen werden automatisch generiert, per E-Mail versandt und bei Zahlung als bezahlt markiert.',
                    'color' => 'bg-yellow-100 text-yellow-600',
                    'tag'   => 'Abrechnung',
                ],
                [
                    'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/>',
                    'title' => 'Pakete & Tarife',
                    'desc'  => 'Definiere beliebig viele Hosting-Pakete mit Ressourcen, Laufzeiten und Preisen – vollständig anpassbar.',
                    'color' => 'bg-purple-100 text-purple-600',
                    'tag'   => 'Core',
                ],
                [
                    'icon'  => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>',
                    'title' => 'E-Mail-Benachrichtigungen',
                    'desc'  => 'Automatische Mails bei Ablauf, Zahlungseingang, Statusänderungen und Systemereignissen.',
                    'color' => 'bg-red-100 text-red-600',
                    'tag'   => 'Core',
                ],
            ];

            $tagColors = [
                'Core'        => 'bg-slate-100 text-slate-500',
                'Integration' => 'bg-sky-50 text-sky-600',
                'Zahlung'     => 'bg-green-50 text-green-600',
                'Abrechnung'  => 'bg-yellow-50 text-yellow-600',
            ];

            foreach ($features as $idx => $f): ?>
            <div data-reveal data-reveal-delay="<?= ($idx % 3) * 0.1 ?>" class="group hd-shine relative bg-gray-50 rounded-2xl p-7 border border-gray-100 hover:border-sky-200 hover:shadow-xl hover:-translate-y-1 transition-all duration-200 overflow-hidden">
                <div class="flex items-start justify-between mb-5">
                    <div class="w-12 h-12 <?= $f['color'] ?> rounded-xl flex items-center justify-center group-hover:scale-110 transition-transform flex-shrink-0">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <?= $f['icon'] ?>
                        </svg>
                    </div>
                    <span class="text-xs font-semibold px-2.5 py-1 rounded-full <?= $tagColors[$f['tag']] ?? 'bg-gray-100 text-gray-500' ?>">
                        <?= htmlspecialchars($f['tag']) ?>
                    </span>
                </div>
                <h3 class="text-lg font-bold text-gray-900 mb-2"><?= htmlspecialchars($f['title']) ?></h3>
                <p class="text-gray-500 text-sm leading-relaxed"><?= htmlspecialchars($f['desc']) ?></p>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ── Integrationen ──────────────────────────────────────────────────────────── -->
<section class="py-20 bg-gray-50 border-y border-gray-100">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

        <div class="text-center mb-14" data-reveal>
            <span class="inline-block px-4 py-1.5 bg-blue-100 text-blue-700 text-sm font-semibold rounded-full mb-4 tracking-wide uppercase">Integrationen</span>
            <h2 class="text-3xl md:text-4xl font-bold text-gray-900 mb-4">Verbindet sich mit deiner Infrastruktur</h2>
            <p class="text-gray-500 text-lg max-w-2xl mx-auto">HostDesk spricht mit den Tools, die du bereits nutzt – keine Umwege, keine Kompromisse.</p>
        </div>

        <!-- Integration Cards Grid -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5 mb-14">

            <!-- Pterodactyl -->
            <div data-reveal data-reveal-delay="0" class="group bg-white rounded-2xl border border-gray-200 hover:border-sky-300 hover:shadow-lg transition-all duration-200 p-6 flex items-start gap-5">
                <div class="w-14 h-14 rounded-xl bg-[#4e5d94]/10 flex items-center justify-center flex-shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-7 h-7 text-[#4e5d94]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M12 5l7 7-7 7"/>
                    </svg>
                </div>
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <h3 class="font-bold text-gray-900">Pterodactyl</h3>
                        <span class="text-xs font-semibold px-2 py-0.5 bg-sky-100 text-sky-700 rounded-full">Game Panel</span>
                    </div>
                    <p class="text-sm text-gray-500 leading-relaxed">Server erstellen, starten, stoppen und Ressourcen verwalten – vollständig via API integriert.</p>
                </div>
            </div>

            <!-- WISP -->
            <div data-reveal data-reveal-delay="0.1" class="group bg-white rounded-2xl border border-gray-200 hover:border-violet-300 hover:shadow-lg transition-all duration-200 p-6 flex items-start gap-5">
                <div class="w-14 h-14 rounded-xl bg-violet-50 flex items-center justify-center flex-shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-7 h-7 text-violet-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"/>
                    </svg>
                </div>
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <h3 class="font-bold text-gray-900">WISP</h3>
                        <span class="text-xs font-semibold px-2 py-0.5 bg-violet-100 text-violet-700 rounded-full">Game Panel</span>
                    </div>
                    <p class="text-sm text-gray-500 leading-relaxed">Alternative zu Pterodactyl – gleiche nahtlose Integration für Game-Server-Hosting-Anbieter.</p>
                </div>
            </div>

            <!-- Proxmox -->
            <div data-reveal data-reveal-delay="0.2" class="group bg-white rounded-2xl border border-gray-200 hover:border-orange-300 hover:shadow-lg transition-all duration-200 p-6 flex items-start gap-5">
                <div class="w-14 h-14 rounded-xl bg-orange-50 flex items-center justify-center flex-shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-7 h-7 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3H5a2 2 0 00-2 2v4m6-6h10a2 2 0 012 2v4M9 3v18m0 0h10a2 2 0 002-2V9M9 21H5a2 2 0 01-2-2V9m0 0h18"/>
                    </svg>
                </div>
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <h3 class="font-bold text-gray-900">Proxmox VE</h3>
                        <span class="text-xs font-semibold px-2 py-0.5 bg-orange-100 text-orange-700 rounded-full">VPS / VDS</span>
                    </div>
                    <p class="text-sm text-gray-500 leading-relaxed">KVM-VMs und LXC-Container automatisch provisionieren – inklusive <strong class="text-gray-700">IPv6-only</strong> Produkte vollständig unterstützt.</p>
                </div>
            </div>

            <!-- Plesk -->
            <div data-reveal data-reveal-delay="0" class="group bg-white rounded-2xl border border-gray-200 hover:border-teal-300 hover:shadow-lg transition-all duration-200 p-6 flex items-start gap-5">
                <div class="w-14 h-14 rounded-xl bg-teal-50 flex items-center justify-center flex-shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-7 h-7 text-teal-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9"/>
                    </svg>
                </div>
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <h3 class="font-bold text-gray-900">Plesk</h3>
                        <span class="text-xs font-semibold px-2 py-0.5 bg-teal-100 text-teal-700 rounded-full">Webhosting</span>
                    </div>
                    <p class="text-sm text-gray-500 leading-relaxed">Webhosting-Accounts, Domains und E-Mail-Postfächer über Plesk automatisch verwalten.</p>
                </div>
            </div>

            <!-- Keyweb -->
            <div data-reveal data-reveal-delay="0.1" class="group bg-white rounded-2xl border border-gray-200 hover:border-blue-300 hover:shadow-lg transition-all duration-200 p-6 flex items-start gap-5">
                <div class="w-14 h-14 rounded-xl bg-blue-50 flex items-center justify-center flex-shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-7 h-7 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                    </svg>
                </div>
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <h3 class="font-bold text-gray-900">Keyweb</h3>
                        <span class="text-xs font-semibold px-2 py-0.5 bg-blue-100 text-blue-700 rounded-full">Webhosting</span>
                    </div>
                    <p class="text-sm text-gray-500 leading-relaxed">Keyweb-Reseller-Pakete direkt aus HostDesk heraus buchen und an Kunden zuweisen.</p>
                </div>
            </div>

            <!-- Mollie / Stripe / Coins -->
            <div data-reveal data-reveal-delay="0.2" class="group bg-white rounded-2xl border border-gray-200 hover:border-green-300 hover:shadow-lg transition-all duration-200 p-6 flex items-start gap-5">
                <div class="w-14 h-14 rounded-xl bg-green-50 flex items-center justify-center flex-shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-7 h-7 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                    </svg>
                </div>
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <h3 class="font-bold text-gray-900">Mollie · Stripe · Coins</h3>
                        <span class="text-xs font-semibold px-2 py-0.5 bg-green-100 text-green-700 rounded-full">Zahlung</span>
                    </div>
                    <p class="text-sm text-gray-500 leading-relaxed">Kreditkarte, SEPA, iDEAL, PayPal und Kryptowährungen – flexible Zahlungsmethoden für deine Kunden.</p>
                </div>
            </div>

        </div>

        <!-- "Weitere geplant" hint -->
        <div class="text-center">
            <p class="text-sm text-gray-400 inline-flex items-center gap-2">
                <svg class="w-4 h-4 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                </svg>
                Weitere Integrationen sind in Planung – du hast einen Wunsch?
                <a href="#lizenz-anfragen" class="text-sky-500 hover:underline font-medium">Schreib uns.</a>
            </p>
        </div>

    </div>
</section>

<!-- ── Screenshots ────────────────────────────────────────────────────────────── -->
<section id="screenshots" class="py-24 bg-gray-50">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">

        <div class="text-center mb-14" data-reveal>
            <span class="inline-block px-4 py-1.5 bg-slate-200 text-slate-600 text-sm font-semibold rounded-full mb-4 tracking-wide uppercase">Panel Vorschau</span>
            <h2 class="text-3xl md:text-4xl font-bold text-gray-900 mb-4">Ein erster Blick ins Panel</h2>
            <p class="text-gray-500 text-lg max-w-2xl mx-auto">Überzeuge dich selbst – echte Screenshots folgen mit dem offiziellen Beta-Release.</p>
        </div>

        <?php
        $slides = [
            [
                'label'    => 'Admin Dashboard',
                'desc'     => 'Zentrale Übersicht über Kunden, Server, Umsatz und aktive Pakete',
                'img'      => 'screenshot-dashboard.png',
                'urlSlug'  => 'dashboard',
                'icon'     => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7"/>',
                'gradient' => 'from-slate-900 via-blue-950 to-slate-900',
                'accent'   => 'text-sky-400',
            ],
            [
                'label'    => 'Kundenverwaltung',
                'desc'     => 'Alle Kunden, Pakete, Laufzeiten und Kontaktdaten auf einen Blick',
                'img'      => 'screenshot-kunden.png',
                'urlSlug'  => 'kunden',
                'icon'     => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>',
                'gradient' => 'from-slate-900 via-violet-950 to-slate-900',
                'accent'   => 'text-violet-400',
            ],
            [
                'label'    => 'Server-Management',
                'desc'     => 'Pterodactyl, WISP und Proxmox – Server starten, stoppen und überwachen',
                'img'      => 'screenshot-server.png',
                'urlSlug'  => 'server',
                'icon'     => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M5 12h14M12 5l7 7-7 7"/>',
                'gradient' => 'from-slate-900 via-orange-950 to-slate-900',
                'accent'   => 'text-orange-400',
            ],
            [
                'label'    => 'Rechnungen & Zahlungen',
                'desc'     => 'Automatische Rechnungserstellung und Zahlungsstatus über Mollie & Stripe',
                'img'      => 'screenshot-rechnungen.png',
                'urlSlug'  => 'rechnungen',
                'icon'     => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>',
                'gradient' => 'from-slate-900 via-green-950 to-slate-900',
                'accent'   => 'text-emerald-400',
            ],
            [
                'label'    => 'Kundenportal',
                'desc'     => 'Das Self-Service-Portal für deine Kunden – Pakete, Rechnungen, Zugangsdaten',
                'img'      => 'screenshot-kundenportal.png',
                'urlSlug'  => 'kundenportal',
                'icon'     => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>',
                'gradient' => 'from-slate-900 via-teal-950 to-slate-900',
                'accent'   => 'text-teal-400',
            ],
        ];

        // Base path for screenshot images
        $imgBase     = '/assets/img/hostdesk/';
        $imgBasePath = $_SERVER['DOCUMENT_ROOT'] . $imgBase;
        ?>

        <!-- Slider wrapper -->
        <div class="relative" id="screenshotSlider">

            <!-- Browser chrome frame -->
            <div class="rounded-2xl shadow-2xl overflow-hidden border border-white/10 ring-1 ring-slate-700">

                <!-- Fake browser bar -->
                <div class="bg-slate-800 px-4 py-3 flex items-center gap-3">
                    <div class="flex gap-1.5">
                        <span class="w-3 h-3 rounded-full bg-red-500/80"></span>
                        <span class="w-3 h-3 rounded-full bg-yellow-500/80"></span>
                        <span class="w-3 h-3 rounded-full bg-green-500/80"></span>
                    </div>
                    <div class="flex-1 bg-slate-700 rounded-md px-3 py-1 text-xs text-slate-400 font-mono truncate max-w-xs mx-auto">
                        panel.meinhosting.de / <span id="slideUrl"><?= htmlspecialchars($slides[0]['urlSlug']) ?></span>
                    </div>
                </div>

                <!-- Slides -->
                <div class="overflow-hidden bg-slate-900">
                    <div class="flex transition-transform duration-500 ease-in-out" id="sliderTrack">
                        <?php foreach ($slides as $i => $slide):
                            $hasImage = !empty($slide['img']) && file_exists($imgBasePath . $slide['img']);
                        ?>
                        <div class="min-w-full">
                            <?php if ($hasImage): ?>
                                <!-- Real screenshot -->
                                <div class="aspect-video relative overflow-hidden bg-slate-900">
                                    <img src="<?= htmlspecialchars($imgBase . $slide['img']) ?>"
                                         alt="<?= htmlspecialchars($slide['label']) ?>"
                                         class="w-full h-full object-cover object-top">
                                    <!-- Label overlay -->
                                    <div class="absolute bottom-0 left-0 right-0 bg-gradient-to-t from-black/70 to-transparent px-6 py-4">
                                        <p class="text-white font-semibold text-sm"><?= htmlspecialchars($slide['label']) ?></p>
                                        <p class="text-white/60 text-xs mt-0.5"><?= htmlspecialchars($slide['desc']) ?></p>
                                    </div>
                                </div>
                            <?php else: ?>
                                <!-- Placeholder -->
                                <div class="aspect-video bg-gradient-to-br <?= $slide['gradient'] ?> flex flex-col items-center justify-center gap-4 px-8">
                                    <div class="w-20 h-20 rounded-2xl bg-white/5 border border-white/10 flex items-center justify-center">
                                        <svg class="w-10 h-10 <?= $slide['accent'] ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <?= $slide['icon'] ?>
                                        </svg>
                                    </div>
                                    <div class="text-center">
                                        <p class="<?= $slide['accent'] ?> text-base font-bold"><?= htmlspecialchars($slide['label']) ?></p>
                                        <p class="text-slate-400 text-sm mt-1 max-w-sm"><?= htmlspecialchars($slide['desc']) ?></p>
                                    </div>
                                    <span class="mt-2 inline-flex items-center gap-1.5 px-3 py-1 bg-white/5 border border-white/10 text-slate-400 text-xs rounded-full">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                        </svg>
                                        Screenshot folgt mit dem Beta-Release
                                    </span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Prev / Next buttons -->
            <button onclick="slideBy(-1)" aria-label="Zurück"
                    class="absolute left-3 top-1/2 -translate-y-1/2 w-10 h-10 bg-white/90 hover:bg-white text-gray-700 rounded-full shadow-lg flex items-center justify-center transition-all hover:scale-110 z-10 mt-3">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                </svg>
            </button>
            <button onclick="slideBy(1)" aria-label="Weiter"
                    class="absolute right-3 top-1/2 -translate-y-1/2 w-10 h-10 bg-white/90 hover:bg-white text-gray-700 rounded-full shadow-lg flex items-center justify-center transition-all hover:scale-110 z-10 mt-3">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                </svg>
            </button>
        </div>

        <!-- Tab navigation -->
        <div class="flex flex-wrap justify-center gap-2 mt-6" id="sliderTabs">
            <?php foreach ($slides as $i => $slide): ?>
            <button onclick="goToSlide(<?= $i ?>)"
                    class="slide-tab px-4 py-2 rounded-full text-sm font-medium transition-all duration-200 <?= $i === 0 ? 'bg-slate-800 text-white shadow' : 'bg-white text-gray-500 border border-gray-200 hover:border-gray-300' ?>">
                <?= htmlspecialchars($slide['label']) ?>
            </button>
            <?php endforeach; ?>
        </div>

        <!-- Dot indicators (hidden, only used by JS) -->
        <div class="hidden" id="sliderDots">
            <?php foreach ($slides as $i => $_): ?>
            <button onclick="goToSlide(<?= $i ?>)" class="dot-btn"></button>
            <?php endforeach; ?>
        </div>

    </div>
</section>

        <p class="text-center text-sm text-gray-400 mt-6">
            Echte Screenshots werden nach Fertigstellung der Beta-Phase veröffentlicht.
        </p>
    </div>
</section>

<!-- ── Preisübersicht ─────────────────────────────────────────────────────────── -->
<section id="preise" class="py-24 bg-white">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">

        <div class="text-center mb-14" data-reveal>
            <span class="inline-block px-4 py-1.5 bg-green-100 text-green-700 text-sm font-semibold rounded-full mb-4 tracking-wide uppercase">Preise</span>
            <h2 class="text-3xl md:text-4xl font-bold text-gray-900 mb-4">Ein Preis. Alles inklusive.</h2>
            <p class="text-gray-500 text-lg max-w-xl mx-auto">Kein Feature-Gating, keine versteckten Kosten – du bekommst das komplette HostDesk-Panel.</p>
        </div>

        <div class="flex flex-col lg:flex-row gap-8 items-stretch justify-center">

            <!-- Main Pricing Card -->
            <div data-reveal data-reveal-delay="0.1" class="relative flex-1 max-w-md mx-auto lg:mx-0 bg-gradient-to-br from-slate-900 to-blue-950 text-white rounded-3xl p-8 shadow-2xl ring-2 ring-sky-500/50 flex flex-col">
                <!-- Popular badge -->
                <div class="absolute -top-4 left-1/2 -translate-x-1/2">
                    <span class="inline-flex items-center gap-1.5 px-4 py-1.5 bg-sky-500 text-white text-xs font-bold rounded-full shadow-lg uppercase tracking-widest">
                        <span class="w-1.5 h-1.5 bg-white rounded-full animate-pulse"></span>
                        Beta verfügbar
                    </span>
                </div>

                <div class="mt-4 mb-6">
                    <h3 class="text-xl font-bold text-white mb-1">HostDesk Lizenz</h3>
                    <p class="text-white/50 text-sm">Für kleine bis mittelgroße Hosting-Anbieter</p>
                </div>

                <!-- Price -->
                <div class="flex items-end gap-2 mb-8">
                    <span class="text-6xl font-extrabold text-white">30€</span>
                    <div class="mb-2 text-white/60">
                        <div class="text-sm font-medium">/ Monat</div>
                        <div class="text-xs">zzgl. MwSt.</div>
                    </div>
                </div>

                <!-- Included features list -->
                <ul class="space-y-3 mb-8 flex-1">
                    <?php
                    $included = [
                        'Vollständiges Admin Dashboard',
                        'Kundenportal für deine Nutzer',
                        'Pterodactyl & WISP Integration',
                        'Proxmox KVM & LXC (inkl. IPv6-only)',
                        'Integrierte Status-Seite',
                        'Plesk & Keyweb Integration',
                        'Mollie, Stripe & Coins Zahlung',
                        'Automatische Rechnungserstellung',
                        'Unbegrenzte Kundenverwaltung',
                        'E-Mail-Benachrichtigungen',
                        'Deutscher Support',
                    ];
                    foreach ($included as $item): ?>
                    <li class="flex items-center gap-3 text-sm text-white/80">
                        <svg class="w-5 h-5 text-sky-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                        </svg>
                        <?= htmlspecialchars($item) ?>
                    </li>
                    <?php endforeach; ?>
                </ul>

                <a href="#lizenz-anfragen"
                   class="w-full inline-flex items-center justify-center bg-sky-500 hover:bg-sky-400 text-white px-6 py-4 rounded-xl font-bold text-lg transition-all duration-200 hover:scale-[1.02] shadow-lg gap-2">
                    Lizenz anfragen
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"/>
                    </svg>
                </a>
            </div>

            <!-- Info / FAQ side card -->
            <div class="flex-1 max-w-md mx-auto lg:mx-0 flex flex-col gap-5">

                <div class="bg-gray-50 rounded-2xl border border-gray-200 p-6">
                    <h4 class="font-bold text-gray-900 mb-3 flex items-center gap-2">
                        <svg class="w-5 h-5 text-sky-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                        </svg>
                        Domain-gebundene Lizenz
                    </h4>
                    <p class="text-sm text-gray-500 leading-relaxed">Jede Lizenz ist an eine Domain gebunden und wird automatisch verifiziert. Kein Aufwand, kein manuelles Freischalten.</p>
                </div>

                <div class="bg-gray-50 rounded-2xl border border-gray-200 p-6">
                    <h4 class="font-bold text-gray-900 mb-3 flex items-center gap-2">
                        <svg class="w-5 h-5 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        Keine versteckten Kosten
                    </h4>
                    <p class="text-sm text-gray-500 leading-relaxed">Der monatliche Preis enthält alle Features – kein Aufpreis für Integrationen, Kunden oder Transaktionen.</p>
                </div>

                <div class="bg-gray-50 rounded-2xl border border-gray-200 p-6">
                    <h4 class="font-bold text-gray-900 mb-3 flex items-center gap-2">
                        <svg class="w-5 h-5 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 15a4 4 0 004 4h9a5 5 0 10-.1-9.999 5.002 5.002 0 10-9.78 2.096A4.001 4.001 0 003 15z"/>
                        </svg>
                        Gehostet auf Dohmeyer Systems Infrastruktur
                    </h4>
                    <p class="text-sm text-gray-500 leading-relaxed">HostDesk läuft auf der gesicherten Server-Infrastruktur von <a href="/" class="text-sky-600 hover:underline font-medium">Dohmeyer Systems</a> – zuverlässig, gewartet und immer aktuell.</p>
                </div>

                <div class="bg-gray-50 rounded-2xl border border-gray-200 p-6">
                    <h4 class="font-bold text-gray-900 mb-3 flex items-center gap-2">
                        <svg class="w-5 h-5 text-violet-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                        </svg>
                        Fragen? Wir helfen dir.
                    </h4>
                    <p class="text-sm text-gray-500 leading-relaxed">Du bist unsicher, ob HostDesk zu deiner Infrastruktur passt? Einfach anfragen – wir beraten dich kostenlos auf Deutsch.</p>
                </div>

            </div>
        </div>
    </div>
</section>

<!-- ── CTA Band ────────────────────────────────────────────────────────────────── -->
<section class="relative overflow-hidden py-20"
         style="background: linear-gradient(135deg, #0f172a 0%, #1e3a5f 50%, #0369a1 100%);">
    <div class="absolute inset-0 overflow-hidden opacity-10 pointer-events-none">
        <div class="absolute -top-1/2 -right-1/4 w-1/2 h-full bg-sky-400 rounded-full blur-3xl"></div>
        <div class="absolute -bottom-1/2 -left-1/4 w-1/2 h-full bg-blue-500 rounded-full blur-3xl"></div>
    </div>
    <div class="relative max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center">

        <span class="inline-flex items-center gap-1.5 px-3 py-1 bg-white/10 border border-white/20 text-sky-300 text-xs font-bold rounded-full uppercase tracking-widest mb-6">
            <span class="w-1.5 h-1.5 bg-emerald-400 rounded-full animate-pulse"></span>
            Beta jetzt verfügbar
        </span>

        <h2 data-reveal class="text-3xl md:text-5xl font-extrabold text-white mb-5 leading-tight">
            HostDesk läuft.<br class="hidden md:block"> Läuft dein Hosting auch?
        </h2>
        <p data-reveal data-reveal-delay="0.1" class="text-white/60 text-lg mb-10 max-w-2xl mx-auto">
            Beta bereits verfügbar. <strong class="text-white">30&nbsp;€&nbsp;/&nbsp;Monat</strong> – das komplette Panel inklusive aller Integrationen. Keine Einrichtungsgebühr, monatlich kündbar.
        </p>

        <div data-reveal data-reveal-delay="0.2" class="flex flex-col sm:flex-row gap-4 justify-center">
            <a href="#lizenz-anfragen"
               class="inline-flex items-center justify-center bg-sky-500 hover:bg-sky-400 text-white px-8 py-4 rounded-xl font-bold text-lg transition-all hover:scale-105 shadow-xl gap-2">
                Jetzt Lizenz anfragen
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"/>
                </svg>
            </a>
            <a href="#screenshots"
               class="inline-flex items-center justify-center border border-white/30 text-white/80 hover:text-white hover:border-white/60 px-8 py-4 rounded-xl font-semibold text-lg transition-all hover:scale-105 gap-2">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>
                Screenshots ansehen
            </a>
        </div>

        <!-- Trust bar -->
        <div class="flex flex-wrap justify-center gap-8 mt-14 pt-10 border-t border-white/10 text-sm text-white/50">
            <span class="flex items-center gap-2">
                <svg class="w-4 h-4 text-emerald-400" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                Keine Einrichtungsgebühr
            </span>
            <span class="flex items-center gap-2">
                <svg class="w-4 h-4 text-emerald-400" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                Monatlich kündbar
            </span>
            <span class="flex items-center gap-2">
                <svg class="w-4 h-4 text-emerald-400" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                Deutscher Support inklusive
            </span>
            <span class="flex items-center gap-2">
                <svg class="w-4 h-4 text-emerald-400" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                Alle Features inklusive
            </span>
            <span class="flex items-center gap-2">
                <svg class="w-4 h-4 text-emerald-400" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                Gehostet von Dohmeyer Systems
            </span>
        </div>
    </div>
</section>

<!-- ── Powered-by Strip ───────────────────────────────────────────────────────── -->
<section class="py-10 bg-white border-y border-gray-100">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex flex-col sm:flex-row items-center justify-between gap-6">

            <!-- Left: Branding -->
            <div class="flex items-center gap-4">
                <div class="w-12 h-12 bg-gradient-to-br from-blue-600 to-sky-500 rounded-xl flex items-center justify-center shadow-md flex-shrink-0">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3H5a2 2 0 00-2 2v4m6-6h10a2 2 0 012 2v4M9 3v18m0 0h10a2 2 0 002-2V9M9 21H5a2 2 0 01-2-2V9m0 0h18"/>
                    </svg>
                </div>
                <div>
                    <p class="text-sm font-bold text-gray-900">
                        Host<span class="text-sky-500">Desk</span>
                        <span class="ml-2 text-xs font-semibold px-2 py-0.5 bg-emerald-100 text-emerald-700 rounded-full">Beta</span>
                    </p>
                    <p class="text-xs text-gray-400 mt-0.5">Ein Produkt von Dohmeyer Systems</p>
                </div>
            </div>

            <!-- Center: Hosting note -->
            <div class="flex items-center gap-3 max-w-full px-5 py-3 bg-blue-50 border border-blue-100 rounded-xl text-sm text-blue-700">
                <svg class="w-5 h-5 text-blue-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 15a4 4 0 004 4h9a5 5 0 10-.1-9.999 5.002 5.002 0 10-9.78 2.096A4.001 4.001 0 003 15z"/>
                </svg>
                <span class="min-w-0">Gehostet & betrieben auf der Infrastruktur von <strong>Dohmeyer Systems</strong></span>
            </div>

            <!-- Right: Link -->
            <a href="/" class="text-sm text-sky-600 hover:underline font-medium flex items-center gap-1.5 flex-shrink-0">
                dohmeyer-systems.de
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                </svg>
            </a>
        </div>
    </div>
</section>

<!-- ── Lizenz-Anfrage Formular ────────────────────────────────────────────────── -->
<section id="lizenz-anfragen" class="py-24 bg-gray-50">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">

        <div class="text-center mb-12">
            <span class="inline-block px-4 py-1.5 bg-sky-100 text-sky-700 text-sm font-semibold rounded-full mb-4 tracking-wide uppercase">Lizenzanfrage</span>
            <h2 class="text-3xl md:text-4xl font-bold text-gray-900 mb-3">Starte jetzt mit HostDesk</h2>
            <p class="text-gray-500 text-lg max-w-xl mx-auto">Fülle das Formular aus – wir melden uns innerhalb von 24 Stunden mit allen Details bei dir.</p>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-5 gap-8 items-start">

            <!-- Left: Summary card -->
            <div class="lg:col-span-2 space-y-4">

                <!-- Price reminder -->
                <div class="bg-gradient-to-br from-slate-900 to-blue-950 text-white rounded-2xl p-6">
                    <p class="text-white/50 text-xs uppercase tracking-widest font-semibold mb-2">Deine Lizenz</p>
                    <div class="flex items-end gap-1 mb-4">
                        <span class="text-4xl font-extrabold">30€</span>
                        <span class="text-white/50 mb-1">/Monat</span>
                    </div>
                    <ul class="space-y-2">
                        <?php foreach (['Alle Integrationen inklusive', 'Kein Einrichtungspreis', 'Monatlich kündbar', 'Deutscher Support'] as $point): ?>
                        <li class="flex items-center gap-2 text-sm text-white/70">
                            <svg class="w-4 h-4 text-sky-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                            </svg>
                            <?= htmlspecialchars($point) ?>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <!-- What happens next -->
                <div class="bg-white rounded-2xl border border-gray-200 p-6">
                    <h4 class="font-bold text-gray-900 mb-4 text-sm uppercase tracking-wide">Was passiert nach der Anfrage?</h4>
                    <ol class="space-y-3">
                        <?php
                        $steps = [
                            ['num' => '1', 'text' => 'Wir prüfen deine Anfrage und melden uns innerhalb von 24h.'],
                            ['num' => '2', 'text' => 'Du erhältst Zugang zur Beta und deine Lizenz wird aktiviert.'],
                            ['num' => '3', 'text' => 'HostDesk läuft – wir helfen dir beim Setup.'],
                        ];
                        foreach ($steps as $s): ?>
                        <li class="flex items-start gap-3">
                            <span class="w-6 h-6 rounded-full bg-sky-100 text-sky-700 text-xs font-bold flex items-center justify-center flex-shrink-0 mt-0.5"><?= $s['num'] ?></span>
                            <span class="text-sm text-gray-500 leading-relaxed"><?= htmlspecialchars($s['text']) ?></span>
                        </li>
                        <?php endforeach; ?>
                    </ol>
                </div>

            </div>

            <!-- Right: Form -->
            <div class="lg:col-span-3">

                <?php if ($formSuccess): ?>
                <div class="bg-green-50 border border-green-200 text-green-800 rounded-2xl px-6 py-8 flex flex-col items-center text-center gap-4">
                    <div class="w-14 h-14 bg-green-100 rounded-full flex items-center justify-center">
                        <svg class="w-7 h-7 text-green-500" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                    <div>
                        <p class="font-bold text-lg">Anfrage erfolgreich gesendet!</p>
                        <p class="text-sm mt-1 text-green-700"><?= htmlspecialchars($formSuccess) ?></p>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($formError): ?>
                <div class="bg-red-50 border border-red-200 text-red-800 rounded-2xl px-6 py-5 mb-6 flex items-start gap-3">
                    <svg class="w-6 h-6 text-red-500 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                    </svg>
                    <div>
                        <p class="font-semibold">Fehler beim Senden</p>
                        <p class="text-sm mt-1"><?= htmlspecialchars($formError) ?></p>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (!$formSuccess): ?>
                <form method="POST" action="#lizenz-anfragen"
                      class="bg-white rounded-2xl border border-gray-200 p-8 shadow-sm space-y-5">

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                                Name <span class="text-red-500">*</span>
                            </label>
                            <input type="text" name="name" required
                                   value="<?= htmlspecialchars($_POST['name'] ?? '') ?>"
                                   placeholder="Max Mustermann"
                                   class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:bg-white focus:ring-2 focus:ring-sky-500 focus:border-sky-500 outline-none transition-all text-sm">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                                E-Mail-Adresse <span class="text-red-500">*</span>
                            </label>
                            <input type="email" name="email" required
                                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                                   placeholder="max@meinhosting.de"
                                   class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:bg-white focus:ring-2 focus:ring-sky-500 focus:border-sky-500 outline-none transition-all text-sm">
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                            Unternehmen / Organisation
                            <span class="text-gray-400 font-normal text-xs">(optional)</span>
                        </label>
                        <input type="text" name="company"
                               value="<?= htmlspecialchars($_POST['company'] ?? '') ?>"
                               placeholder="Meine Hosting GmbH"
                               class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:bg-white focus:ring-2 focus:ring-sky-500 focus:border-sky-500 outline-none transition-all text-sm">
                    </div>

                    <!-- Adresse -->
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                            Straße & Hausnummer <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="street" required
                               value="<?= htmlspecialchars($_POST['street'] ?? '') ?>"
                               placeholder="Musterstraße 1"
                               class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:bg-white focus:ring-2 focus:ring-sky-500 focus:border-sky-500 outline-none transition-all text-sm">
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                                PLZ <span class="text-red-500">*</span>
                            </label>
                            <input type="text" name="zip" required
                                   value="<?= htmlspecialchars($_POST['zip'] ?? '') ?>"
                                   placeholder="12345"
                                   class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:bg-white focus:ring-2 focus:ring-sky-500 focus:border-sky-500 outline-none transition-all text-sm">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                                Ort <span class="text-red-500">*</span>
                            </label>
                            <input type="text" name="city" required
                                   value="<?= htmlspecialchars($_POST['city'] ?? '') ?>"
                                   placeholder="Musterstadt"
                                   class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:bg-white focus:ring-2 focus:ring-sky-500 focus:border-sky-500 outline-none transition-all text-sm">
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">Land</label>
                        <select name="country"
                                class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:bg-white focus:ring-2 focus:ring-sky-500 outline-none transition-all text-sm">
                            <option value="DE" <?= ($_POST['country']??'DE')==='DE'?'selected':'' ?>>🇩🇪 Deutschland</option>
                            <option value="AT" <?= ($_POST['country']??'')==='AT'?'selected':'' ?>>🇦🇹 Österreich</option>
                            <option value="CH" <?= ($_POST['country']??'')==='CH'?'selected':'' ?>>🇨🇭 Schweiz</option>
                            <option value="LU" <?= ($_POST['country']??'')==='LU'?'selected':'' ?>>🇱🇺 Luxemburg</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                            Domain / Server-URL <span class="text-red-500">*</span>
                        </label>
                        <div class="relative">
                            <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-sm select-none">https://</span>
                            <input type="text" name="domain" required
                                   value="<?= htmlspecialchars($_POST['domain'] ?? '') ?>"
                                   placeholder="panel.meinhosting.de"
                                   class="w-full pl-16 pr-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:bg-white focus:ring-2 focus:ring-sky-500 focus:border-sky-500 outline-none transition-all text-sm">
                        </div>
                        <p class="text-xs text-gray-400 mt-1.5">Die Domain, auf der HostDesk installiert werden soll – deine Lizenz wird daran gebunden.</p>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-1.5">
                            Nachricht / Anmerkungen
                            <span class="text-gray-400 font-normal text-xs">(optional)</span>
                        </label>
                        <textarea name="message" rows="4"
                                  placeholder="Welche Integrationen brauchst du? Hast du spezielle Anforderungen oder Fragen?"
                                  class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 focus:bg-white focus:ring-2 focus:ring-sky-500 focus:border-sky-500 outline-none transition-all text-sm resize-none"><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
                    </div>

                    <div class="flex items-start gap-3 pt-1">
                        <input type="checkbox" id="privacy" name="privacy" required
                               class="mt-1 w-4 h-4 text-sky-600 border-gray-300 rounded focus:ring-sky-500 flex-shrink-0">
                        <label for="privacy" class="text-sm text-gray-500 leading-relaxed">
                            Ich habe die
                            <a href="/datenschutz" class="text-sky-600 hover:underline font-medium" target="_blank">Datenschutzerklärung</a>
                            gelesen und stimme der Verarbeitung meiner Daten zur Bearbeitung dieser Anfrage zu.
                            <span class="text-red-500">*</span>
                        </label>
                    </div>

                    <?php if (defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)): ?>
                    <div class="flex flex-col items-center gap-2">
                        <div class="cf-turnstile"
                             data-sitekey="<?php echo htmlspecialchars(TURNSTILE_SITE_KEY); ?>"
                             data-theme="light"
                             data-size="normal"
                             data-appearance="always"
                             data-execution="render"
                             data-callback="onTurnstileSuccess"
                             data-error-callback="onTurnstileError"
                             data-expired-callback="onTurnstileExpired"></div>
                        <p id="turnstile-error" class="hidden text-sm text-red-600 text-center">
                            Das CAPTCHA konnte nicht geladen werden. Bitte laden Sie die Seite neu oder deaktivieren Sie Ihren Adblocker.
                        </p>
                    </div>
                    <?php endif; ?>

                    <button type="submit"
                            class="w-full bg-gradient-to-r from-blue-600 to-sky-500 hover:from-blue-700 hover:to-sky-600 text-white px-8 py-4 rounded-xl font-bold text-lg transition-all duration-200 hover:scale-[1.01] shadow-lg flex items-center justify-center gap-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                        </svg>
                        Lizenzanfrage absenden
                    </button>
                </form>
                <?php endif; ?>

            </div>
        </div>
    </div>
</section>

<!-- ── Changelog ─────────────────────────────────────────────────────────────── -->
<section id="changelog" class="py-24 bg-white">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">

        <div class="text-center mb-14" data-reveal>
            <span class="inline-block px-4 py-1.5 bg-slate-100 text-slate-600 text-sm font-semibold rounded-full mb-4 tracking-wide uppercase">Changelog</span>
            <h2 class="text-3xl md:text-4xl font-bold text-gray-900 mb-4">Was ist neu in HostDesk?</h2>
            <p class="text-gray-500 text-lg max-w-xl mx-auto">Alle Änderungen, Verbesserungen und neuen Features auf einen Blick.</p>
        </div>

        <?php
        // Fetch changelog from HostDesk update server
        $cacheFile = sys_get_temp_dir() . '/hostdesk_changelog_cache.json';
        $cacheTTL  = 3600; // 1 hour

        $changelog = [];

        try {
            if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $cacheTTL) {
                $changelog = json_decode(file_get_contents($cacheFile), true) ?: [];
            } else {
                $ctx = stream_context_create([
                    'http' => [
                        'method'  => 'GET',
                        'header'  => "User-Agent: DohmeyerSystems-Website\r\nAccept: application/json\r\n",
                        'timeout' => 5,
                    ],
                ]);
                $raw = @file_get_contents('https://updates.hostdesk.eu/version', false, $ctx);
                if ($raw) {
                    $data      = json_decode($raw, true) ?: [];
                    $changelog = array_slice($data['changelog'] ?? [], 0, 3);
                    file_put_contents($cacheFile, json_encode($changelog));
                }
            }
        } catch (\Exception $e) {
            error_log('HostDesk changelog fetch failed: ' . $e->getMessage());
        }
        ?>

        <?php if (!empty($changelog)): ?>
        <div class="relative">
            <!-- Timeline line -->
            <div class="absolute left-6 top-0 bottom-0 w-px bg-gray-200 hidden sm:block"></div>

            <div class="space-y-8">
                <?php foreach ($changelog as $i => $release):
                    $isLatest   = $i === 0;
                    $version    = htmlspecialchars($release['version'] ?? '');
                    $status     = $release['status'] ?? 'stable';
                    $date       = !empty($release['release_date'])
                                  ? date('d. F Y', strtotime($release['release_date']))
                                  : '';
                    $dlUrl      = htmlspecialchars($release['download_url'] ?? '');
                    $features   = $release['features']     ?? [];
                    $improvements = $release['improvements'] ?? [];
                    $fixes      = $release['fixes']        ?? [];
                    $isStable   = $status === 'stable';
                ?>
                <div class="relative flex gap-6 items-start">
                    <!-- Timeline dot -->
                    <div class="relative z-10 flex-shrink-0 w-12 h-12 rounded-full border-2 flex items-center justify-center hidden sm:flex
                                <?= $isLatest ? 'bg-sky-500 border-sky-500 text-white' : 'bg-white border-gray-300 text-gray-400' ?>">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                        </svg>
                    </div>

                    <!-- Content -->
                    <div class="flex-1 bg-gray-50 rounded-2xl border <?= $isLatest ? 'border-sky-200 ring-1 ring-sky-100' : 'border-gray-200' ?> p-6">
                        <div class="flex flex-wrap items-center gap-3 mb-4">
                            <span class="font-bold text-gray-900 text-lg">Version <?= $version ?></span>
                            <?php if ($isLatest): ?>
                                <span class="text-xs font-semibold px-2.5 py-0.5 bg-sky-100 text-sky-700 rounded-full">Neueste Version</span>
                            <?php endif; ?>
                            <?php if (!$isStable): ?>
                                <span class="text-xs font-semibold px-2.5 py-0.5 bg-amber-100 text-amber-700 rounded-full"><?= htmlspecialchars(ucfirst($status)) ?></span>
                            <?php else: ?>
                                <span class="text-xs font-semibold px-2.5 py-0.5 bg-green-100 text-green-700 rounded-full">Stable</span>
                            <?php endif; ?>
                            <?php if ($date): ?>
                                <span class="text-xs text-gray-400 ml-auto"><?= $date ?></span>
                            <?php endif; ?>
                        </div>

                        <?php
                        $sections = [
                            'features'     => ['label' => 'Neu',           'color' => 'text-sky-500'],
                            'improvements' => ['label' => 'Verbesserungen','color' => 'text-violet-500'],
                            'fixes'        => ['label' => 'Bugfixes',      'color' => 'text-green-500'],
                        ];
                        foreach ($sections as $key => $cfg):
                            $items = $release[$key] ?? [];
                            if (empty($items)) continue;
                        ?>
                        <div class="mb-3">
                            <p class="text-xs font-semibold uppercase tracking-wide <?= $cfg['color'] ?> mb-1.5"><?= $cfg['label'] ?></p>
                            <ul class="space-y-1">
                                <?php foreach ($items as $item): ?>
                                <li class="flex items-start gap-2 text-sm text-gray-600">
                                    <svg class="w-4 h-4 <?= $cfg['color'] ?> flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                    </svg>
                                    <span><?= htmlspecialchars($item) ?></span>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php else: ?>
        <!-- Fallback if API is unreachable or no releases yet -->
        <div class="text-center py-16 bg-gray-50 rounded-2xl border border-gray-200">
            <svg class="w-12 h-12 text-gray-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
            </svg>
            <p class="text-gray-500 font-medium">Changelog nicht verfügbar.</p>
            <p class="text-sm text-gray-400 mt-1">Bitte versuche es später erneut.</p>
        </div>
        <?php endif; ?>

    </div>
</section>

<!-- ── Slider JS ─────────────────────────────────────────────────────────────── -->
<script>
(function () {
    let current = 0;
    let timer;

    const track  = document.getElementById('sliderTrack');
    const tabs   = document.querySelectorAll('.slide-tab');
    const urlEl  = document.getElementById('slideUrl');
    const total  = tabs.length;

    const urlSlugs = <?= json_encode(array_column($slides, 'urlSlug')) ?>;

    function update() {
        track.style.transform = 'translateX(-' + (current * 100) + '%)';
        tabs.forEach((t, i) => {
            if (i === current) {
                t.classList.add('bg-slate-800', 'text-white', 'shadow');
                t.classList.remove('bg-white', 'text-gray-500', 'border', 'border-gray-200');
            } else {
                t.classList.remove('bg-slate-800', 'text-white', 'shadow');
                t.classList.add('bg-white', 'text-gray-500', 'border', 'border-gray-200');
            }
        });
        if (urlEl && urlSlugs[current]) {
            urlEl.textContent = urlSlugs[current];
        }
    }

    window.slideBy = function (dir) {
        current = (current + dir + total) % total;
        update();
        resetTimer();
    };

    window.goToSlide = function (i) {
        current = i;
        update();
        resetTimer();
    };

    function resetTimer() {
        clearInterval(timer);
        timer = setInterval(function () { slideBy(1); }, 6000);
    }

    resetTimer();
})();
</script>

<script>
/* ── HostDesk Hero Particles ──────────────────────────────── */
(function () {
    var canvas  = document.getElementById('hdCanvas');
    if (!canvas) return;
    var ctx     = canvas.getContext('2d');
    var section = canvas.parentElement;
    var W, H, particles;
    var COUNT = 50, MAX_DIST = 120, COLOR = 'rgba(186,230,255,';

    function resize() { W = canvas.width = section.offsetWidth; H = canvas.height = section.offsetHeight; }
    function Particle() { this.x = Math.random()*W; this.y = Math.random()*H; this.vx = (Math.random()-.5)*.5; this.vy = (Math.random()-.5)*.5; this.r = 1.8+Math.random()*1.2; }
    function init() { resize(); particles = Array.from({length:COUNT}, function(){ return new Particle(); }); }
    function draw() {
        ctx.clearRect(0,0,W,H);
        for (var i=0;i<particles.length;i++) for (var j=i+1;j<particles.length;j++) {
            var dx=particles[i].x-particles[j].x, dy=particles[i].y-particles[j].y, d=Math.sqrt(dx*dx+dy*dy);
            if (d<MAX_DIST) { ctx.beginPath(); ctx.strokeStyle=COLOR+(1-d/MAX_DIST)*.3+')'; ctx.lineWidth=.7; ctx.moveTo(particles[i].x,particles[i].y); ctx.lineTo(particles[j].x,particles[j].y); ctx.stroke(); }
        }
        particles.forEach(function(p){ ctx.beginPath(); ctx.arc(p.x,p.y,p.r,0,Math.PI*2); ctx.fillStyle=COLOR+'.55)'; ctx.fill(); });
    }
    function update() { particles.forEach(function(p){ p.x+=p.vx; p.y+=p.vy; if(p.x<0||p.x>W)p.vx*=-1; if(p.y<0||p.y>H)p.vy*=-1; }); }
    function loop() { update(); draw(); requestAnimationFrame(loop); }
    window.addEventListener('resize', resize);
    init(); loop();
})();
</script>

<style>
/* ── Scroll-Reveal ────────────────────────────────────────── */
[data-reveal] {
    opacity: 0;
    transform: translateY(28px);
    transition: opacity 0.65s ease, transform 0.65s ease;
}
[data-reveal].revealed { opacity: 1; transform: translateY(0); }

/* ── Hero blobs ───────────────────────────────────────────── */
.hd-blob {
    position: absolute;
    border-radius: 50%;
    filter: blur(60px);
    animation: hdBlobFloat 13s ease-in-out infinite alternate;
    will-change: transform;
}
@keyframes hdBlobFloat {
    0%   { transform: translate(0,0) scale(1); }
    33%  { transform: translate(35px,-25px) scale(1.07); }
    66%  { transform: translate(-25px,45px) scale(0.95); }
    100% { transform: translate(50px,15px) scale(1.08); }
}

/* ── Scroll indicator ─────────────────────────────────────── */
.hd-scroll-indicator { animation: hdScrollBounce 2.2s ease-in-out infinite; }
@keyframes hdScrollBounce {
    0%,100% { transform: translateX(-50%) translateY(0);   opacity:.4; }
    50%      { transform: translateX(-50%) translateY(7px); opacity:.85; }
}

/* ── Typewriter cursor ────────────────────────────────────── */
@keyframes hdBlink { 0%,100%{opacity:1} 50%{opacity:0} }

/* ── Card shine ───────────────────────────────────────────── */
.hd-shine { position: relative; }
.hd-shine::after {
    content: '';
    position: absolute;
    top: 0; left: -80%;
    width: 55%; height: 100%;
    background: linear-gradient(to right, rgba(255,255,255,0) 0%, rgba(255,255,255,0.2) 50%, rgba(255,255,255,0) 100%);
    transform: skewX(-18deg);
    transition: left 0.55s ease;
    pointer-events: none;
    z-index: 10;
}
.hd-shine:hover::after { left: 125%; }

/* ── Magnetic buttons ─────────────────────────────────────── */
.hd-mag {
    transition: background-color .2s ease, color .2s ease, border-color .2s ease, box-shadow .2s ease;
    will-change: transform;
}
</style>

<script>
/* ── Typewriter ───────────────────────────────────────────── */
(function () {
    var words = ['Game-Hoster', 'VPS-Anbieter', 'Webhosting-Reseller', 'Root-Server-Betreiber', 'Hosting-Startups'];
    var el = document.getElementById('hd-tw');
    if (!el) return;
    var wi = 0, ci = 0, del = false;
    function tick() {
        var w = words[wi];
        if (!del) { ci++; el.textContent = w.slice(0,ci); if (ci===w.length){ del=true; setTimeout(tick,1800); return; } }
        else { ci--; el.textContent = w.slice(0,ci); if (ci===0){ del=false; wi=(wi+1)%words.length; } }
        setTimeout(tick, del ? 45 : 80);
    }
    setTimeout(tick, 900);
})();

/* ── Magnetic buttons ─────────────────────────────────────── */
(function () {
    document.querySelectorAll('.hd-mag').forEach(function (btn) {
        btn.addEventListener('mousemove', function (e) {
            var r=btn.getBoundingClientRect(), cx=r.left+r.width/2, cy=r.top+r.height/2;
            var dx=(e.clientX-cx)/(r.width/2), dy=(e.clientY-cy)/(r.height/2);
            btn.style.transition='box-shadow .2s ease';
            btn.style.transform='perspective(500px) translate3d('+(dx*7)+'px,'+(dy*4)+'px,0) rotateX('+(-dy*10)+'deg) rotateY('+(dx*10)+'deg) scale(1.06)';
        });
        btn.addEventListener('mouseleave', function () {
            btn.style.transition='transform .5s cubic-bezier(.25,.46,.45,.94),box-shadow .2s ease';
            btn.style.transform='perspective(500px) translate3d(0,0,0) rotateX(0deg) rotateY(0deg) scale(1)';
            setTimeout(function(){ btn.style.transition=''; btn.style.transform=''; },500);
        });
    });
})();

/* ── Scroll-Reveal ────────────────────────────────────────── */
(function () {
    var observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (!entry.isIntersecting) return;
            var delay = parseFloat(entry.target.dataset.revealDelay || 0) * 1000;
            setTimeout(function () { entry.target.classList.add('revealed'); }, delay);
            observer.unobserve(entry.target);
        });
    }, { threshold: 0.12 });
    document.querySelectorAll('[data-reveal]').forEach(function (el) { observer.observe(el); });
})();
</script>

<?php if (defined('TURNSTILE_SITE_KEY') && !empty(TURNSTILE_SITE_KEY)): ?>
<script>
function onTurnstileSuccess(token) {
    document.getElementById('turnstile-error').classList.add('hidden');
}
function onTurnstileError(errorCode) {
    document.getElementById('turnstile-error').classList.remove('hidden');
    console.error('[Turnstile] Error:', errorCode);
}
function onTurnstileExpired() {
    document.getElementById('turnstile-error').classList.remove('hidden');
}
setTimeout(function() {
    if (typeof turnstile === 'undefined') {
        document.getElementById('turnstile-error').classList.remove('hidden');
    }
}, 5000);
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
require_once __DIR__ . '/../templates/layout.php';
?>
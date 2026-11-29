<?php
/**
 * Gemeinsamer <head>-Teil für alle Layouts (öffentlich, Kundenbereich):
 * Favicons, Schriften, Tailwind mit Navy-&-Gold-Farben und Design-Theme.
 */
?>
    <meta name="theme-color" content="#0A1424">
    <script>document.documentElement.classList.add('js');</script>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/images/brand/favicon-32.png">
    <link rel="apple-touch-icon" href="/assets/images/brand/apple-touch-icon.png">

    <!-- Schriften -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        // Design "Navy & Gold": Blau-/Lila-Töne -> Navy, Gelb/Amber -> Gold.
        // So übernehmen auch ältere Seiten automatisch das neue Farbschema.
        (function () {
            var navy = { 50:'#F2F5FA', 100:'#E3E9F2', 200:'#C9D2E0', 300:'#A8B3C5', 400:'#7D8DA8', 500:'#3E5A8C', 600:'#1F3A66', 700:'#16284A', 800:'#0F1D33', 900:'#0A1424', 950:'#060D18' };
            var navyAlt = { 50:'#F3F5F9', 100:'#E4E9F1', 200:'#CBD4E3', 300:'#9FAFC9', 400:'#7287AB', 500:'#4A6596', 600:'#2A4677', 700:'#1C3359', 800:'#132540', 900:'#0C182C', 950:'#070F1C' };
            var gold = { 50:'#FBF7EE', 100:'#F4ECDC', 200:'#EBDDBF', 300:'#E2C487', 400:'#D6B370', 500:'#C49A4E', 600:'#A8803A', 700:'#8A6A2C', 800:'#6B5222', 900:'#4D3B18', 950:'#2E230E' };
            tailwind.config = {
                theme: {
                    extend: {
                        colors: {
                            primary: navy, blue: navy, sky: navy, cyan: navyAlt,
                            indigo: navyAlt, purple: navyAlt, violet: navyAlt,
                            yellow: gold, amber: gold, orange: gold, pink: gold, rose: gold, fuchsia: gold, gold: gold, navy: navy,
                            ink: '#0E1A2B'
                        },
                        fontFamily: {
                            sans: ['Inter', 'system-ui', 'sans-serif'],
                            display: ['"Plus Jakarta Sans"', 'Inter', 'sans-serif'],
                            mono: ['"JetBrains Mono"', 'ui-monospace', 'monospace']
                        }
                    }
                }
            };
        })();
    </script>

    <!-- Design-Theme -->
    <link rel="stylesheet" href="/assets/css/ds-theme.css">

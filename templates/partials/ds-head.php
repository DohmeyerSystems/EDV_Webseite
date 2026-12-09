<?php
/**
 * Gemeinsamer <head>-Teil für alle Layouts (öffentlich, Kundenbereich):
 * Favicons, Schriften, Tailwind (vorab gebaut, Navy-&-Gold-Farben) und Design-Theme.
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

    <!-- Design-Theme -->
    <link rel="stylesheet" href="/assets/css/ds-theme.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/ds-theme.css') ?: '1' ?>">

    <!-- Tailwind: vorab gebaut (npm run build:css, Konfiguration in tools/tailwind/) statt Play-CDN.
         Nach dem Theme, wie zuvor das CDN: bei gleicher Spezifität gewinnen die Utility-Klassen. -->
    <link rel="stylesheet" href="/assets/css/tailwind.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/tailwind.css') ?: '1' ?>">

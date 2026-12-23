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

    <!-- Schriften vom eigenen Server (Datenschutz: keine Verbindung zu Google) -->
    <link rel="preload" href="/assets/fonts/inter-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/assets/css/fonts.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/fonts.css') ?: '1' ?>">

    <!-- Design-Theme -->
    <link rel="stylesheet" href="/assets/css/ds-theme.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/ds-theme.css') ?: '1' ?>">

    <!-- Tailwind: vorab gebaut (npm run build:css, Konfiguration in tools/tailwind/) statt Play-CDN.
         Nach dem Theme, wie zuvor das CDN: bei gleicher Spezifität gewinnen die Utility-Klassen. -->
    <link rel="stylesheet" href="/assets/css/tailwind.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/tailwind.css') ?: '1' ?>">

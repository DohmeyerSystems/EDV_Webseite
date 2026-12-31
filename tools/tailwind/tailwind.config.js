// Tailwind für die öffentlichen Seiten und den Kundenbereich (templates/layout.php, templates/dashboard-layout.php).
// Ersetzt das Play-CDN: gebaut wird nach assets/css/tailwind.css (siehe package.json, "build:css").
// Admin und Projektverwaltung haben eigene Farbschemata und laden das Play-Skript in fester Version aus assets/js/vendor/.
//
// Design "Navy & Gold": Blau-/Lila-Töne -> Navy, Gelb/Amber -> Gold, damit ältere Seiten das Farbschema übernehmen.
const navy = { 50: '#F2F5FA', 100: '#E3E9F2', 200: '#C9D2E0', 300: '#A8B3C5', 400: '#7D8DA8', 500: '#3E5A8C', 600: '#1F3A66', 700: '#16284A', 800: '#0F1D33', 900: '#0A1424', 950: '#060D18' };
const navyAlt = { 50: '#F3F5F9', 100: '#E4E9F1', 200: '#CBD4E3', 300: '#9FAFC9', 400: '#7287AB', 500: '#4A6596', 600: '#2A4677', 700: '#1C3359', 800: '#132540', 900: '#0C182C', 950: '#070F1C' };
const gold = { 50: '#FBF7EE', 100: '#F4ECDC', 200: '#EBDDBF', 300: '#E2C487', 400: '#D6B370', 500: '#C49A4E', 600: '#A8803A', 700: '#8A6A2C', 800: '#6B5222', 900: '#4D3B18', 950: '#2E230E' };

const root = __dirname + '/../..';

module.exports = {
  content: [
    root + '/index.php',
    root + '/templates/layout.php',
    root + '/templates/dashboard-layout.php',
    root + '/templates/partials/**/*.php',
    root + '/includes/**/*.php',
    root + '/assets/js/**/*.js',
    root + '/api/pay-invoice.php',
    // alle Seiten außer Admin, Projektverwaltung und Statusseite
    root + '/pages/*.php',
    root + '/pages/{components,dashboard,legal,payment,license-products}/**/*.php',
  ],
  theme: {
    extend: {
      colors: {
        primary: navy, blue: navy, sky: navy, cyan: navyAlt,
        indigo: navyAlt, purple: navyAlt, violet: navyAlt,
        yellow: gold, amber: gold, orange: gold, pink: gold, rose: gold, fuchsia: gold, gold: gold, navy: navy,
        ink: '#0E1A2B',
      },
      fontFamily: {
        sans: ['Inter', 'system-ui', 'sans-serif'],
        display: ['"Plus Jakarta Sans"', 'Inter', 'sans-serif'],
        mono: ['"JetBrains Mono"', 'ui-monospace', 'monospace'],
      },
    },
  },
};

// Prüft, ob assets/css/tailwind.css zum aktuellen Stand der Templates passt (für CI oder vor dem Deploy).
// Baut in eine temporäre Datei und vergleicht; Exit-Code 1, wenn neu gebaut werden muss.
const { execFileSync } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');

const root = path.join(__dirname, '..', '..');
const built = path.join(root, 'assets', 'css', 'tailwind.css');
const fresh = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'tw-')), 'tailwind.css');
execFileSync(path.join(root, 'node_modules', '.bin', 'tailwindcss'),
  ['-c', path.join(__dirname, 'tailwind.config.js'), '-i', path.join(__dirname, 'input.css'), '-o', fresh, '--minify'],
  { stdio: 'ignore' });

if (!fs.existsSync(built) || fs.readFileSync(built, 'utf8') !== fs.readFileSync(fresh, 'utf8')) {
  console.error('assets/css/tailwind.css ist veraltet: bitte "npm run build:css" ausführen und die Datei committen.');
  process.exit(1);
}
console.log('assets/css/tailwind.css ist aktuell.');

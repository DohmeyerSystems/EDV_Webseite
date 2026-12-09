#!/usr/bin/env bash
# Prüft die Sperr-Regeln der .htaccess gegen eine laufende Seite.
# Aufruf: bash tools/check-htaccess.sh https://dohmeyer-systems.de
#
# Ruft absichtlich keine Skripte auf, die etwas tun würden, falls die Sperre nicht greift
# (cron/license-subscription-billing.php, cron/process-plan-downgrades.php, scripts/*.php).
# Für Verzeichnisse wird stattdessen ein nicht vorhandener Dateiname angefragt: Mit Sperre kommt 403,
# ohne Sperre landet die Anfrage beim Router (index.php).
set -u
BASE="${1:?Basis-URL angeben, z. B. https://dohmeyer-systems.de}"
BASE="${BASE%/}"
fail=0

code() { curl -s -o /dev/null -w '%{http_code}' --max-time 15 "$BASE/$1"; }

expect_blocked() {
  local c; c=$(code "$1")
  if [ "$c" = "403" ]; then echo "  ok    403  /$1"; else echo "  FEHLER $c  /$1 (erwartet 403)"; fail=1; fi
}
expect_open() {
  local c; c=$(code "$1")
  if [ "$c" = "403" ] || [ "${c:0:1}" = "5" ] || [ "$c" = "000" ]; then echo "  FEHLER $c  /$1 (muss erreichbar sein)"; fail=1; else echo "  ok    $c  /$1"; fi
}

echo "Gesperrt (403 erwartet):"
for p in \
  .env .env.php .git/HEAD .gitignore .impeccable/x \
  config/smtp-config.json config/plesk-config.json config/license_private.pem config/gibt-es-nicht.php \
  database/gibt-es-nicht.sql scripts/gibt-es-nicht.php tests/gibt-es-nicht.php tools/tailwind/tailwind.config.js \
  uploads/gibt-es-nicht.png uploads/upload-debug.log cache/gibt-es-nicht \
  includes/functions.php templates/layout.php lang/de.php pages/admin/quotes.php pages/legal/legals.zip \
  node_modules/gibt-es-nicht client/dohmeyer-license.php \
  debug-query.php test_existing_sevdesk_order.php package.json README.md \
  gibt-es-nicht.sql gibt-es-nicht.log
do expect_blocked "$p"; done

echo "Erreichbar (kein 403/5xx erwartet):"
for p in \
  "" services order hostdesk datenschutz dashboard admin \
  assets/css/tailwind.css assets/css/ds-theme.css assets/js/custom-modals.js favicon.ico \
  .well-known/acme-challenge/gibt-es-nicht \
  api/gibt-es-nicht
do expect_open "$p"; done

echo
if [ "$fail" = 0 ]; then echo "Alle Prüfungen bestanden."; else echo "Mindestens eine Prüfung fehlgeschlagen."; fi
exit "$fail"

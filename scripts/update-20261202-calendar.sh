#!/bin/sh
# One-time update for shared hosting without SSH (run once by a temporary cron job).
# Calendar view and new expense lines (Salaries, Accounting, Visa & immigration, Kitchenware, Barware). Both bars; includes the month picker for MFD.
# Downloads the changed files pinned to commit 9ae2dc0, checks each SHA-256, backs up the current
# files, replaces them and runs database migrations. Each site is updated only once.
set -eu
R=https://raw.githubusercontent.com/jawadpro/resturant-app/9ae2dc064b2b79ccba1147c8ad0313c6abb71e40
FILES="439c83161f9cc161fa6bc19da307232400d75ed58ec0e5658f22559dcfcc20fd:public/assets/app.js ef07f0c0fe91428820dfead47312be5e7a60bcc82b32f8e69640ce6b22823335:public/assets/app.css 38f8f6d8b50620af3812aa7fa477edfb8efa8c2e8f75f660ef0b46e5c08c1046:config/books.php 5e1bce1d846cd3b63d935070c05310bbff1775499d6949081b9353d9386abc25:app/Support/SpreadsheetImport.php"
P=/opt/alt/php83/usr/bin/php
if [ ! -x "$P" ]; then P=php; fi
T=$(mktemp -d)
for e in $FILES; do
  h=$(echo "$e" | cut -d: -f1); f=$(echo "$e" | cut -d: -f2-); n=$(echo "$f" | tr / _)
  curl -fsSL --max-time 60 "$R/$f" -o "$T/$n"
  echo "$h  $T/$n" | sha256sum -c --quiet
done
echo verified
RES=""
for site in ${UPDATE_SITES:-coqtales.barbooks.net mfd.barbooks.net}; do
  D="${SITES_ROOT:-/home/u505258865/domains}/$site/public_html"
  M="$D/storage/app/update-20261202-calendar.done"
  if [ -f "$M" ]; then RES="$RES $site=already"; continue; fi
  test -f "$D/artisan"; test -f "$D/.env"
  B="$D/storage/app/update-backup-20261202-calendar"
  mkdir -p "$B"
  for e in $FILES; do
    f=$(echo "$e" | cut -d: -f2-); n=$(echo "$f" | tr / _)
    if [ -f "$D/$f" ]; then cp -p "$D/$f" "$B/$n"; fi
    mkdir -p "$(dirname "$D/$f")"
    cp "$T/$n" "$D/$f"
  done
  (cd "$D" && "$P" artisan migrate --force --no-interaction >/dev/null && "$P" artisan config:clear >/dev/null && "$P" artisan view:clear >/dev/null)
  touch "$M"
  RES="$RES $site=updated"
done
rm -rf "$T"
echo "ALL-DONE$RES"

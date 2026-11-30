#!/bin/sh
# One-time update for shared hosting without SSH (run once by a temporary cron job).
# Adds the spreadsheet import screen for the owner.
# Downloads the changed files pinned to commit 4f60860, checks each SHA-256,
# backs up the current files, replaces them and runs database migrations. Runs only once.
set -eu
D=/home/u505258865/domains/green-hawk-688585.hostingersite.com/public_html
M="$D/storage/app/update-20261130-import.done"
if [ -f "$M" ]; then echo ALREADY-DONE; exit 0; fi
cd "$D"
test -f artisan
test -f .env
T=$(mktemp -d)
B="$D/storage/app/update-backup-20261130"
R=https://raw.githubusercontent.com/jawadpro/resturant-app/4f60860efa7f3a375df12764bd9f4d4e09501460
FILES="72905f8db1835e880faa922a01ba1bc0037dd8db24f8cd41c66db09d1fb62ea1:app/Support/SpreadsheetImport.php
1920c89aa93ae41be71f5f63fae20bb6d8b3a04b717d6e8cd509d496c7df1bcd:app/Http/Controllers/ImportController.php
e33fb0e9fc696b1bc95ce66ef96f0b0c9eb0666e25832671f78e7dd4eb965ce1:routes/web.php
8f6c189e81b96397e3ce3d845757197c1d968f1f59118f1c9db8ac6a89e9a01d:public/assets/app.js"
for e in $FILES; do
  h=$(echo "$e" | cut -d: -f1); f=$(echo "$e" | cut -d: -f2-); n=$(echo "$f" | tr / _)
  curl -fsSL --max-time 60 "$R/$f" -o "$T/$n"
  echo "$h  $T/$n" | sha256sum -c --quiet
  echo "verified $f"
done
mkdir -p "$B"
for e in $FILES; do
  f=$(echo "$e" | cut -d: -f2-); n=$(echo "$f" | tr / _)
  if [ -f "$f" ]; then cp -p "$f" "$B/$n"; fi
  mkdir -p "$(dirname "$f")"
  cp "$T/$n" "$f"
  echo "replaced $f"
done
rm -rf "$T"
P=/opt/alt/php83/usr/bin/php
if [ ! -x "$P" ]; then P=php; fi
"$P" artisan migrate --force --no-interaction
touch "$M"
Z=no; if "$P" -m | grep -qi "^zip$"; then Z=yes; fi
echo "ALL-DONE zip=$Z"

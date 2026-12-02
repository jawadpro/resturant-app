#!/bin/sh
# One-time update for shared hosting without SSH (run once by a temporary cron job).
# MFD's own expense lines (BOOKS_EXPENSE_SET=detailed, added to MFD's .env only). Code goes to both bars;
# Coqtales keeps the standard lines.
# Downloads the changed files pinned to commit 050cd43, checks each SHA-256, backs up the current
# files, replaces them and runs database migrations. Each site is updated only once.
set -eu
R=https://raw.githubusercontent.com/jawadpro/resturant-app/050cd4345a190d07cdd34fb9bdc2fd3b2407c76e
FILES="1f079bbdc8ec1e9ca4afd476cac9c25e09aa88c4fcf531e5015fd9b5791a504f:config/books.php 513cfcaf7de6efecc84d1593e3d175602a9408bda89f5303ff5076fcdb644bd7:app/Support/SpreadsheetImport.php"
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
  M="$D/storage/app/update-20261202-mfdlines.done"
  if [ -f "$M" ]; then RES="$RES $site=already"; continue; fi
  test -f "$D/artisan"; test -f "$D/.env"
  B="$D/storage/app/update-backup-20261202-mfdlines"
  mkdir -p "$B"
  for e in $FILES; do
    f=$(echo "$e" | cut -d: -f2-); n=$(echo "$f" | tr / _)
    if [ -f "$D/$f" ]; then cp -p "$D/$f" "$B/$n"; fi
    mkdir -p "$(dirname "$D/$f")"
    cp "$T/$n" "$D/$f"
  done
  if [ "$site" = "${DETAILED_SITE:-mfd.barbooks.net}" ] && ! grep -q '^BOOKS_EXPENSE_SET=' "$D/.env"; then
    cp -p "$D/.env" "$B/.env"; printf '\nBOOKS_EXPENSE_SET=detailed\n' >> "$D/.env"
  fi
  (cd "$D" && "$P" artisan migrate --force --no-interaction >/dev/null && "$P" artisan config:clear >/dev/null && "$P" artisan route:clear >/dev/null && "$P" artisan view:clear >/dev/null)
  touch "$M"
  RES="$RES $site=updated"
done
rm -rf "$T"
echo "ALL-DONE$RES"

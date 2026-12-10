#!/bin/sh
# One-time update for shared hosting without SSH (run once by a temporary cron job).
# Cash working lines MFD only; Coqtales back to the earlier look.
# Downloads the changed files pinned to commit c7a70a1, checks each SHA-256, backs up the current
# files, replaces them and runs database migrations. Each site is updated only once.
set -eu
R=https://raw.githubusercontent.com/jawadpro/resturant-app/c7a70a16b06180eeabe6031393f902cdb7d87681
FILES="2797fff13c8c3c3d8dcf6e4cbf6927defed56a4f98bb0eacb4c8d7e64a988099:public/assets/app.js f15be2ce90df50f71fd7053d8f8d03db49cba1680ab7f0ba7f420981563a85b9:config/books.php 250f8c8d84ef23253aeca92ac2077247f56d042815be72832d8bcaf55789c06e:app/Http/Controllers/AppController.php"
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
  M="$D/storage/app/update-20261210-cashmfdonly.done"
  if [ -f "$M" ]; then RES="$RES $site=already"; continue; fi
  test -f "$D/artisan"; test -f "$D/.env"
  B="$D/storage/app/update-backup-20261210-cashmfdonly"
  mkdir -p "$B"
  for e in $FILES; do
    f=$(echo "$e" | cut -d: -f2-); n=$(echo "$f" | tr / _)
    if [ -f "$D/$f" ]; then cp -p "$D/$f" "$B/$n"; fi
    mkdir -p "$(dirname "$D/$f")"
    cp "$T/$n" "$D/$f"
  done
  (cd "$D" && "$P" artisan migrate --force --no-interaction >/dev/null && "$P" artisan config:clear >/dev/null && "$P" artisan route:clear >/dev/null && "$P" artisan view:clear >/dev/null)
  touch "$M"
  RES="$RES $site=updated"
done
rm -rf "$T"
echo "ALL-DONE$RES"

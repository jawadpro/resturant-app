#!/bin/sh
# One-time update for shared hosting without SSH (run once by a temporary cron job).
# Opening float carries the previous night's closing cash forward (both bars).
# Downloads the changed files pinned to commit 3c529c6, checks each SHA-256, backs up the current
# files, replaces them and runs database migrations. Each site is updated only once.
set -eu
R=https://raw.githubusercontent.com/jawadpro/resturant-app/3c529c6334d38ce4433cc50148017ad193037ea5
FILES="837d94e0fdbe440af3b7dafcaf4f151db3faf682a3886c2266d4e1eaa3266d78:public/assets/app.js e87fe57582218d41b81e04a12d05e36df309bd5fd98d3f73b76870e0eac87328:app/Support/Books.php f088d8eb035197400cfd190ddaf65fd47cf9a2a057b66a640df450df956cd5a9:app/Http/Controllers/NightController.php 645ae6861ad559b9ade63d7ae9acc87d2ef39b2da9707ecf61e3648d3b49c4bb:app/Http/Controllers/AppController.php"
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
  M="$D/storage/app/update-20261228-closecarry.done"
  if [ -f "$M" ]; then RES="$RES $site=already"; continue; fi
  test -f "$D/artisan"; test -f "$D/.env"
  B="$D/storage/app/update-backup-20261228-closecarry"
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

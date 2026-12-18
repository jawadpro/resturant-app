#!/bin/sh
# One-time update for shared hosting without SSH (run once by a temporary cron job).
# Staff advances count as salaries when paid; payroll counts pay less advances taken back (both bars).
# Downloads the changed files pinned to commit af9b99c, checks each SHA-256, backs up the current
# files, replaces them and runs database migrations. Each site is updated only once.
set -eu
R=https://raw.githubusercontent.com/jawadpro/resturant-app/af9b99c2fc22725f5d7a6327e42821782923f641
FILES="d5cac29c3f98309fbbe40a9dbce72c40d3c8a948822158ca392ee0f975aa6abf:public/assets/app.js b107878279e1d9bdab728fe2f31098ca940c044b1c81b0d92da4408229e9a8c1:config/books.php 81493159c497af94922090f2f654440a7a94a77a406342793f8de51e4c1456dd:app/Http/Controllers/ReportController.php 240d9da7637890e464666dd3dfb5a11927061a44d4b4a0bd6809cd5d64bfc933:app/Support/Books.php"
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
  M="$D/storage/app/update-20261218-advances.done"
  if [ -f "$M" ]; then RES="$RES $site=already"; continue; fi
  test -f "$D/artisan"; test -f "$D/.env"
  B="$D/storage/app/update-backup-20261218-advances"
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

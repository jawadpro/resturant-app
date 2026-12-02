#!/bin/sh
# One-time update for shared hosting without SSH (run once by a temporary cron job).
# Daily input only for managers and cashiers (profit, payroll and reports for the owner). Both bars.
# Downloads the changed files pinned to commit a655923, checks each SHA-256, backs up the current
# files, replaces them and runs database migrations. Each site is updated only once.
set -eu
R=https://raw.githubusercontent.com/jawadpro/resturant-app/a6559234b340fba5aec1ad85f8e2af95bab63ed0
FILES="96864357dc853ba7464922c71ea051fbd01b6952459997d79a80b9a504bb67c4:public/assets/app.js bd18cd75847db9b704538ee79a1d89e860f58ab880fcb2bd86fef66bba4b901f:app/Http/Controllers/AppController.php 6fe7a4f0ff1ad54c6d179653eb25ca48164e9fa2815fcc233c0bb2694bbb18e1:routes/web.php"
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
  M="$D/storage/app/update-20261202-roles.done"
  if [ -f "$M" ]; then RES="$RES $site=already"; continue; fi
  test -f "$D/artisan"; test -f "$D/.env"
  B="$D/storage/app/update-backup-20261202-roles"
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

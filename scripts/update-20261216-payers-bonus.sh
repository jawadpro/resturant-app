#!/bin/sh
# One-time update for shared hosting without SSH (run once by a temporary cron job).
# MFD: Paid by Ron / Lonnie with owed totals per owner. Both bars: payroll bonus column (adds a database column).
# Downloads the changed files pinned to commit 93cc2a2, checks each SHA-256, backs up the current
# files, replaces them and runs database migrations. Each site is updated only once.
set -eu
R=https://raw.githubusercontent.com/jawadpro/resturant-app/93cc2a209ef6a50cce3553bc1fb97bfb723970ea
FILES="28c93761eef43bd129a65b6225a1303ad3d56ae659772a48f78d88f870dbbe37:public/assets/app.js e6c9b7e616e902208d435344cd4019e5acdb5d0df00ffb9c973f0e4db2b5f778:public/assets/app.css 3433fc5b49c0509c6ec17f77d3289e5f7ac91e99d0fa88f54b5de007e285d710:config/books.php 652c5e5c2c5d1acfc802c744e1488aac64b046a428837f0ca8c83441ec227027:app/Models/PayrollLine.php 074c133c5821af3bec8a15baade8e2c97dd5d4f9ead73363202f593787f4848d:app/Http/Controllers/PayrollController.php bcafc5672a90380f6a540ac478f5195f2b8ee60dfa3b1103843addaa1ec58ce0:app/Http/Controllers/ReportController.php becd462e380044e75869514c59c5056a52ec863160b7cbfdf5d358f907614e0b:app/Support/Books.php 8809ce605dc1fac862e9a5a12fbc4685512e8d7d132f474bac4ad09763c8e354:database/migrations/2026_12_16_000100_add_bonus_to_payroll_lines.php"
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
  M="$D/storage/app/update-20261216-payers-bonus.done"
  if [ -f "$M" ]; then RES="$RES $site=already"; continue; fi
  test -f "$D/artisan"; test -f "$D/.env"
  B="$D/storage/app/update-backup-20261216-payers-bonus"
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

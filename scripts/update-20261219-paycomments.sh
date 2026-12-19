#!/bin/sh
# One-time update for shared hosting without SSH (run once by a temporary cron job).
# Payslip comments: message to all staff and a comment per person (adds 2 database columns).
# Downloads the changed files pinned to commit 4ec9da5, checks each SHA-256, backs up the current
# files, replaces them and runs database migrations. Each site is updated only once.
set -eu
R=https://raw.githubusercontent.com/jawadpro/resturant-app/4ec9da5915d3532d9dce2accf0fbf99a868e92cc
FILES="58531f4e95f1d0564e71a96816a75b4e18c0fcc0c11ac948cd07d2b0fe82ce1e:public/assets/app.js b0eafa9e61a6573c1321db09b7db5b756d6081df0a5aaae37916b0fa4103695c:public/assets/app.css 0814692b82c8f61d271e7cf2d4efeac98e192e614482f88bd4da1888a0eecaef:routes/web.php a98597b3c8cf568927e0d126dfdff047e67ca8a6b62b864fa2e8c16ca0173004:app/Models/PayrollLine.php 706d1b2d39dd9edab1e6461be6a69eb791f656eef759df56680fd1ffa04264da:app/Models/PayrollPeriod.php c622aac22f69005fcd0f027d58055798d37c6e141ba3d7b92f33778739d7a3b7:app/Http/Controllers/PayrollController.php 221cc9060dd65db1ddb0b9f5f55e173751697f105688f3ef566bb7c657302294:app/Http/Controllers/ReportController.php 90a9644359034f1e32b5b5b934337656cf4d3e00bb6b1c3f73f3c3c245e145f5:database/migrations/2026_12_19_000100_add_payroll_comments.php"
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
  M="$D/storage/app/update-20261219-paycomments.done"
  if [ -f "$M" ]; then RES="$RES $site=already"; continue; fi
  test -f "$D/artisan"; test -f "$D/.env"
  B="$D/storage/app/update-backup-20261219-paycomments"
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

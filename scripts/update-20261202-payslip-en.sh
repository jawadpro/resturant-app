#!/bin/sh
# One-time update for shared hosting without SSH (run once by a temporary cron job).
# Payslips in English only, for both live sites.
# Downloads the changed files pinned to commit 7cff94e, checks each SHA-256, backs up the current
# files, replaces them and runs database migrations. Each site is updated only once.
set -eu
R=https://raw.githubusercontent.com/jawadpro/resturant-app/7cff94e26c9635a93f46f1fd0af0b310af205bac
FILES="59454582e35e04c6e7941672f8cc6c91fa16115f9cd3b8949d2a805747e4da5d:public/assets/app.js"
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
for site in mfd.barbooks.net coqtales.barbooks.net; do
  D="${SITES_ROOT:-/home/u505258865/domains}/$site/public_html"
  M="$D/storage/app/update-20261202-payslip-en.done"
  if [ -f "$M" ]; then RES="$RES $site=already"; continue; fi
  test -f "$D/artisan"; test -f "$D/.env"
  B="$D/storage/app/update-backup-20261202-payslip-en"
  mkdir -p "$B"
  for e in $FILES; do
    f=$(echo "$e" | cut -d: -f2-); n=$(echo "$f" | tr / _)
    if [ -f "$D/$f" ]; then cp -p "$D/$f" "$B/$n"; fi
    mkdir -p "$(dirname "$D/$f")"
    cp "$T/$n" "$D/$f"
  done
  (cd "$D" && "$P" artisan migrate --force --no-interaction >/dev/null && "$P" artisan view:clear >/dev/null)
  touch "$M"
  RES="$RES $site=updated"
done
rm -rf "$T"
echo "ALL-DONE$RES"

#!/bin/sh
# One-time update for shared hosting without SSH (run once by a temporary cron job).
# 'Cash added to the till' on the cash count (shown on MFD only; code and database change on both bars).
# Downloads the changed files pinned to commit 119aa2f, checks each SHA-256, backs up the current
# files, replaces them and runs database migrations. Each site is updated only once.
set -eu
R=https://raw.githubusercontent.com/jawadpro/resturant-app/119aa2f1eb3381b9deabbd8d65511a4649d26df3
FILES="2f65a7ebb4396e49ae718f877b2d5744866105de3a9ac2807423675a9e740a89:public/assets/app.js cf6330fda11dadf5777b5b63e47031af31490ee7255eb2b91e01e5cf8eb7d747:public/assets/app.css 68cda9a1afd9927c498a1889dc3f3eb0909ffe7e7ed3eb370fc204f7a0e5e4f5:app/Support/Books.php b7ef6963f30e21d8380edc6f5f3769d7c6b5d086192918359145e2beb96373bc:app/Models/Night.php 3c489cf809241840ab3e3ba9f1884e5c25954bfd5e8a4e8dd206ef81ac2c763a:app/Http/Controllers/NightController.php 30c55abdbdbb84e1f471882597a9ca1f26702e05d76810faf7e8680f92fb99ea:app/Http/Controllers/AppController.php f104c94fb5f7e7fdee70a5a912ed334bbf7d1bf84b960d86fc6e339e937d2fdd:app/Http/Controllers/ReportController.php 572b9eb74005826dd7e0d64e63c421bdbd7d65af842ec7d940982ebce8da940a:config/books.php 9650d496414b65e665883ddbab9e6e8af6f66236a55327e7632458ede7f21dc0:database/migrations/2026_12_05_000100_add_topup_to_nights.php"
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
  M="$D/storage/app/update-20261205-topup.done"
  if [ -f "$M" ]; then RES="$RES $site=already"; continue; fi
  test -f "$D/artisan"; test -f "$D/.env"
  B="$D/storage/app/update-backup-20261205-topup"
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

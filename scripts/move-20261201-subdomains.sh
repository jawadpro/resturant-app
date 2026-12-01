#!/bin/sh
# One-time move of both apps from their temporary Hostinger addresses to barbooks.net subdomains
# (run once by a temporary cron job). The databases stay where they are: only the app folder
# (code, .env, receipts and other storage) is copied to the new site and its address updated.
# The old sites are left untouched and keep working until they are switched to redirects.
set -eu
ROOT="${SITES_ROOT:-/home/u505258865/domains}"
P=/opt/alt/php83/usr/bin/php
if [ ! -x "$P" ]; then P=php; fi
RES=""
for pair in green-hawk-688585.hostingersite.com:mfd.barbooks.net melodic-saddlebrown-cat-62.hostingersite.com:coqtales.barbooks.net; do
  OLD="$ROOT/${pair%%:*}/public_html"; NEW_HOST="${pair#*:}"; NEW="$ROOT/$NEW_HOST/public_html"
  M="$NEW/storage/app/moved-here.done"
  if [ -f "$M" ]; then RES="$RES $NEW_HOST=already"; continue; fi
  test -f "$OLD/artisan"; test -f "$OLD/.env"; test -d "$NEW"
  if [ -f "$NEW/artisan" ]; then echo "STOP: $NEW_HOST already has an app"; exit 1; fi
  rm -f "$NEW/default.php"
  cp -a "$OLD/." "$NEW/"
  rm -rf "$NEW/storage/framework/sessions/"* "$NEW/storage/framework/views/"* 2>/dev/null || true
  rm -f "$NEW/storage/app/u.sh" "$NEW/storage/app/u2.sh" "$NEW/storage/app/u3.sh" "$NEW/storage/app/t.txt"
  sed -i "s#^APP_URL=.*#APP_URL=https://$NEW_HOST#" "$NEW/.env"
  chmod 600 "$NEW/.env"
  (cd "$NEW" && "$P" artisan config:clear >/dev/null && "$P" artisan view:clear >/dev/null && "$P" artisan migrate:status --no-interaction >/dev/null)
  touch "$M"
  RES="$RES $NEW_HOST=moved"
done
echo "ALL-DONE$RES"

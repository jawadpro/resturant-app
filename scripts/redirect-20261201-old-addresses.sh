#!/bin/sh
# One-time: send visitors of the old temporary addresses to the new barbooks.net subdomains
# (run once by a temporary cron job, after the new sites are checked). Receipt photos added on
# an old address after the move are copied across first. The old .htaccess is kept
# as .htaccess.before-redirect, so this can be undone by renaming it back.
set -eu
ROOT="${SITES_ROOT:-/home/u505258865/domains}"
RES=""
for pair in green-hawk-688585.hostingersite.com:mfd.barbooks.net melodic-saddlebrown-cat-62.hostingersite.com:coqtales.barbooks.net; do
  OLD="$ROOT/${pair%%:*}/public_html"; NEW_HOST="${pair#*:}"
  test -f "$ROOT/$NEW_HOST/public_html/storage/app/moved-here.done"
  if [ -f "$OLD/.htaccess.before-redirect" ]; then RES="$RES ${pair%%:*}=already"; continue; fi
  # Bring over any receipt photos added on the old address since the move (never overwrites).
  NEWD="$ROOT/$NEW_HOST/public_html"
  if [ -d "$OLD/storage/app/private" ]; then mkdir -p "$NEWD/storage/app/private"; cp -an "$OLD/storage/app/private/." "$NEWD/storage/app/private/"; fi
  cp -p "$OLD/.htaccess" "$OLD/.htaccess.before-redirect"
  printf '%s\n' "# Moved to https://$NEW_HOST (old .htaccess kept as .htaccess.before-redirect)" \
    "RewriteEngine On" "RewriteRule ^(.*)$ https://$NEW_HOST/\$1 [R=301,L]" > "$OLD/.htaccess"
  RES="$RES ${pair%%:*}=redirected"
done
echo "ALL-DONE$RES"

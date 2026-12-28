#!/bin/sh
# Read-only: for each site, a fingerprint of the app's code and the opening-float chain from a date. Usage: sh diag-all.sh YYYY-MM-DD
for s in mfd.barbooks.net coqtales.barbooks.net; do
  d=/home/u505258865/domains/$s/public_html; cd "$d" || continue
  echo "== $s code=$(find app config routes public/assets database/migrations -type f \( -name '*.php' -o -name '*.js' -o -name '*.css' \) | sort | xargs sha256sum | sha256sum | cut -c1-16)"
  curl -fsSL https://raw.githubusercontent.com/jawadpro/resturant-app/main/scripts/diag-chain.php -o dch.php && /opt/alt/php83/usr/bin/php dch.php "$1" 2>&1; rm -f dch.php
done

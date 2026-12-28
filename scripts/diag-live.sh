#!/bin/sh
# Read-only: print the sha256 of the app's files on each site, and any database updates not yet applied.
P=/opt/alt/php83/usr/bin/php
for s in mfd.barbooks.net coqtales.barbooks.net; do
  d=/home/u505258865/domains/$s/public_html
  echo "== $s"
  cd "$d" && find app config routes public/assets resources/views database/migrations -type f \( -name '*.php' -o -name '*.js' -o -name '*.css' \) | sort | xargs sha256sum | sha256sum | cut -c1-16
  $P artisan migrate:status --pending --no-ansi 2>&1 | grep -ciE "pending" || true
done

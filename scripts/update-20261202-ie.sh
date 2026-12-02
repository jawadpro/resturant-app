#!/bin/sh
# One-time update for shared hosting without SSH (run once by a temporary cron job).
# Income & expenditure page, payroll counted as salaries, report headers and Excel downloads. Both bars.
# Downloads the changed files pinned to commit ffb10d2, checks each SHA-256, backs up the current
# files, replaces them and runs database migrations. Each site is updated only once.
set -eu
R=https://raw.githubusercontent.com/jawadpro/resturant-app/ffb10d2fbc257c910614a180bbcee013f05c67e4
FILES="99790995c65889bba121b4bc844503dcc199a46127889ee1c3990f72a87af8bc:public/assets/app.js cb71d890a647ae0286e536cf07d78437c6b13e9439c5b9d51a5ad754871496ae:public/assets/app.css f7a82770f00800104c2eef9ba1f77894fcfc21be649fafc07ab4fbfc640aced0:app/Support/Books.php df5f0e1ede44c8990cf2e1d1babc7e247a0cae06755d854f265aafaae0ecc1f9:app/Support/XlsxWriter.php 36a525137b00686f2fc0806978f967837ad4c1d4d4cbe9cea2237a6fb12cf893:app/Http/Controllers/AppController.php a5847c6a1ae17b3e86571f6d7f41cf108ced93516aa1cd6931b13970831c1231:app/Http/Controllers/ReportController.php e31abb4374aad29e21f15af1af987da4b424bfccd7621c8da0dda433d2245c92:routes/web.php"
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
  M="$D/storage/app/update-20261202-ie.done"
  if [ -f "$M" ]; then RES="$RES $site=already"; continue; fi
  test -f "$D/artisan"; test -f "$D/.env"
  B="$D/storage/app/update-backup-20261202-ie"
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

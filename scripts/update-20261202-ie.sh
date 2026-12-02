#!/bin/sh
# One-time update for shared hosting without SSH (run once by a temporary cron job).
# Income & expenditure page (year to date, running profit); approved payroll counted as salaries. Both bars.
# Downloads the changed files pinned to commit aa248a7, checks each SHA-256, backs up the current
# files, replaces them and runs database migrations. Each site is updated only once.
set -eu
R=https://raw.githubusercontent.com/jawadpro/resturant-app/aa248a78b890eb430db559af45133e4d72fac9aa
FILES="80694a970dca6b20fb44ef1458a83f97063f59f2fba652b312b2a3230525646a:public/assets/app.js cb71d890a647ae0286e536cf07d78437c6b13e9439c5b9d51a5ad754871496ae:public/assets/app.css f7a82770f00800104c2eef9ba1f77894fcfc21be649fafc07ab4fbfc640aced0:app/Support/Books.php 36a525137b00686f2fc0806978f967837ad4c1d4d4cbe9cea2237a6fb12cf893:app/Http/Controllers/AppController.php 57c72484d766158f2711508bde2f06ad31bf16c162063516ea81f23a4b422317:app/Http/Controllers/ReportController.php"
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
  (cd "$D" && "$P" artisan migrate --force --no-interaction >/dev/null && "$P" artisan config:clear >/dev/null && "$P" artisan view:clear >/dev/null)
  touch "$M"
  RES="$RES $site=updated"
done
rm -rf "$T"
echo "ALL-DONE$RES"

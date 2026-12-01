#!/bin/sh
# One-time update for shared hosting without SSH (run once by a temporary cron job).
# Payslip printing and past pay periods, for both the MFD and Coqtales sites.
# Downloads the changed files pinned to commit b0cc6f4, checks each SHA-256, backs up the current
# files, replaces them and runs database migrations. Each site is updated only once.
set -eu
R=https://raw.githubusercontent.com/jawadpro/resturant-app/b0cc6f48ff9e655990d6ab0830ca3aaf90daa2c6
FILES="8d6d432a5654a096e8752872ff98cc7561199df9651cc20ea356dec37c7aeb9d:app/Http/Controllers/AppController.php 1920c89aa93ae41be71f5f63fae20bb6d8b3a04b717d6e8cd509d496c7df1bcd:app/Http/Controllers/ImportController.php d68a094a162c145f8e25dec3f8008918e18bc92be0671c84253fe0dc50f34ccf:app/Http/Controllers/InstallController.php e3f1f1dda9e05b1e10e1e43e3b648a9e96074fabddf85660bad24a4cbe46df01:app/Http/Controllers/PayrollController.php 823257b6d157cba6556c8102ab2ec8f81e4df4b861ab17281e7b47a7caee60d5:app/Http/Controllers/ReportController.php e9263bf3196fc07ec952ba26628c88c60b9cc555bd45c2ba5bbc40e6109b2c9d:app/Models/PayrollPeriod.php 1ac3b4f1e7db4aa3ff508cee1654f62b4bde8f64ffa6ce174e8a84b6805fcba8:app/Support/SpreadsheetImport.php e6a8953dde17053e7a065bee06a48d41936ab579dcbb32d32c2258284bf0ed0c:config/books.php 7f818d3f34422a8b94221ce3a9c907258bda8b72c2a1a78320648f4d5df31b91:public/assets/app.js 6ec88c6d1601bc5d3e8d9346310c08732a5bb8e78da086d8ffe0c4dd9f396266:resources/views/app.blade.php a9e378cf91f9f915d88005c39ff0e12f0f70989ffdc68b888be4889b0e551f71:resources/views/install.blade.php 5c5a89e97a623d8af3b27f564557564ea7388fc59f3f753e9ba1c8a9c03c80ac:routes/web.php"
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
for site in green-hawk-688585.hostingersite.com melodic-saddlebrown-cat-62.hostingersite.com; do
  D="${SITES_ROOT:-/home/u505258865/domains}/$site/public_html"
  M="$D/storage/app/update-20261201-payslips.done"
  if [ -f "$M" ]; then RES="$RES $site=already"; continue; fi
  test -f "$D/artisan"; test -f "$D/.env"
  B="$D/storage/app/update-backup-20261201"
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

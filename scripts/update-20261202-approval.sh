#!/bin/sh
# One-time update for shared hosting without SSH (run once by a temporary cron job).
# Only owners approve nights (managers and cashiers submit); figures count approved nights only. Both bars.
# Downloads the changed files pinned to commit f6c48dd, checks each SHA-256, backs up the current
# files, replaces them and runs database migrations. Each site is updated only once.
set -eu
R=https://raw.githubusercontent.com/jawadpro/resturant-app/f6c48dd3f26e9db729812668fdb6ee1939935e90
FILES="a3c26c1dba7ba9fc698817a2b9e71b4322951a8bd8618d96091f4504b7cf24a5:public/assets/app.js 7975d81d1cfc39eec1faf4f5eef30dfd3618a54fcd26d1e51926375a9d676c95:app/Support/Books.php f7917ad77a1f61b8083791fcbad9254e688567cc483024b7ff17a7e28ec976f9:app/Http/Controllers/AppController.php 4699bad26bcde8b446466f946b1574122b5d690e450a608228447dadd9c8826a:app/Http/Controllers/ReportController.php 231862310271daad4447a4c1f71fc2990b6eedd9fc59f369df4091f79d9bc9e2:routes/web.php"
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
  M="$D/storage/app/update-20261202-approval.done"
  if [ -f "$M" ]; then RES="$RES $site=already"; continue; fi
  test -f "$D/artisan"; test -f "$D/.env"
  B="$D/storage/app/update-backup-20261202-approval"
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

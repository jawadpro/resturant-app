#!/bin/sh
# One-time: move each live app onto a database attached to its own barbooks.net site, so the old
# temporary websites (which own the current databases) can be deleted.
# Usage: sh move-databases-20261201.sh <new MFD db password> <new Coqtales db password>
# For each app: maintenance mode on, copy the database, compare every table's row count, and only
# if all match switch .env to the new database; otherwise nothing is switched. Never prints secrets.
set -eu
ROOT="${SITES_ROOT:-/home/u505258865/domains}"
P=/opt/alt/php83/usr/bin/php
if [ ! -x "$P" ]; then P=php; fi
val() { grep "^$1=" "$2" | head -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"; }
setenv() { if grep -q "^$2=" "$1"; then sed -i "s#^$2=.*#$2=$3#" "$1"; else printf '%s=%s\n' "$2" "$3" >> "$1"; fi; }
q() { # host user db password sql -> output; one connection, retried (the host limits rapid connections)
  for i in 1 2 3 4 5; do
    if out=$(MYSQL_PWD="$4" mysql -N -B -h "$1" -u "$2" "$3" -e "$5" 2>/dev/null); then printf '%s' "$out"; return 0; fi
    sleep 5
  done
  return 1
}
counts() { # host user db password tables -> "table=rows ..." in one query
  sql=""; for t in $5; do sql="$sql${sql:+ UNION ALL }SELECT CONCAT('$t=', COUNT(*)) FROM \`$t\`"; done
  q "$1" "$2" "$3" "$4" "$sql" | tr '\n' ' '
}
D=""
# If anything fails part-way, never leave a site in maintenance mode.
trap 'if [ -n "$D" ]; then (cd "$D" && "$P" artisan up >/dev/null 2>&1) || true; fi' EXIT
RES=""
for item in "mfd.barbooks.net:u505258865_mfdprd:${1:-}" "coqtales.barbooks.net:u505258865_coqprd:${2:-}"; do
  site=${item%%:*}; rest=${item#*:}; NDB=${rest%%:*}; NPW=${rest#*:}
  D="$ROOT/$site/public_html"; E="$D/.env"
  M="$D/storage/app/moved-database.done"
  if [ -f "$M" ]; then RES="$RES | ${site%%.*}=already"; continue; fi
  [ -n "$NPW" ] || { echo "NO-PASSWORD for $site"; exit 1; }
  ODB=$(val DB_DATABASE "$E"); OU=$(val DB_USERNAME "$E"); OPW=$(val DB_PASSWORD "$E"); H=$(val DB_HOST "$E"); [ -n "$H" ] || H=127.0.0.1
  if [ "$ODB" = "$NDB" ]; then RES="$RES | ${site%%.*}=already-on-$NDB"; touch "$M"; continue; fi
  (cd "$D" && "$P" artisan down --retry=60 >/dev/null)
  B="$D/storage/app/private/backups"; mkdir -p "$B"; chmod 700 "$B"
  F="$B/$ODB-before-move-$(date +%Y%m%d-%H%M%S).sql"
  MYSQL_PWD="$OPW" mysqldump --single-transaction --no-tablespaces --routines -h "$H" -u "$OU" "$ODB" > "$F"
  chmod 600 "$F"
  MYSQL_PWD="$NPW" mysql -h "$H" -u "$NDB" "$NDB" < "$F"
  TABLES=$(q "$H" "$OU" "$ODB" "$OPW" 'SHOW TABLES' | tr '\n' ' ')
  sleep 3
  C1=$(counts "$H" "$OU" "$ODB" "$OPW" "$TABLES" || true)
  sleep 3
  C2=$(counts "$H" "$NDB" "$NDB" "$NPW" "$TABLES" || true)
  if [ "$C1" != "$C2" ] || [ -z "$C1" ]; then
    (cd "$D" && "$P" artisan up >/dev/null)
    echo "MISMATCH ${site%%.*}: old[$C1] new[$C2] - not switched"; exit 1
  fi
  cp -p "$E" "$B/env-before-move.txt"; chmod 600 "$B/env-before-move.txt"
  setenv "$E" DB_DATABASE "$NDB"; setenv "$E" DB_USERNAME "$NDB"; setenv "$E" DB_PASSWORD "$NPW"
  chmod 600 "$E"
  gzip -9 "$F"
  (cd "$D" && "$P" artisan config:clear >/dev/null && "$P" artisan up >/dev/null)
  touch "$M"
  RES="$RES | ${site%%.*}: switched to $NDB, $(echo "$C1" | wc -w) tables match, $(echo "$C1" | tr ' ' '\n' | grep '^nights=' || true)"
done
echo "ALL-DONE$RES"

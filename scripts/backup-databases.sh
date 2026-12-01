#!/bin/sh
# Back up each live app's database into that site's private storage (not reachable from the web).
# Reads the connection details from each site's .env; never prints them. Prints file sizes only.
set -eu
ROOT="${SITES_ROOT:-/home/u505258865/domains}"
STAMP=$(date +%Y%m%d-%H%M)
OUT=""
val() { grep "^$1=" "$2" | head -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"; }
for site in mfd.barbooks.net coqtales.barbooks.net; do
  D="$ROOT/$site/public_html"; E="$D/.env"
  DB=$(val DB_DATABASE "$E"); U=$(val DB_USERNAME "$E"); H=$(val DB_HOST "$E"); [ -n "$H" ] || H=127.0.0.1
  B="$D/storage/app/private/backups"; mkdir -p "$B"; chmod 700 "$B"
  F="$B/$DB-$STAMP.sql.gz"
  MYSQL_PWD=$(val DB_PASSWORD "$E") mysqldump --single-transaction --no-tablespaces --routines -h "$H" -u "$U" "$DB" | gzip -9 > "$F"
  chmod 600 "$F"
  T=$(gzip -dc "$F" | grep -c '^CREATE TABLE' || true)
  N=$(gzip -dc "$F" | grep -c '^INSERT INTO `nights`' || true)
  OUT="$OUT | ${site%%.*}: $(basename "$F") $(wc -c < "$F") bytes, $T tables, nights-inserts=$N"
done
echo "BACKUP$OUT"

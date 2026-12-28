#!/bin/sh
# Back up each site's database to storage/app/db-backup-<tag>.sql.gz (reads the DB settings from the site's own .env).
# Usage: sh db-backup.sh TAG
TAG=${1:-manual}
for s in ${BACKUP_SITES:-mfd.barbooks.net coqtales.barbooks.net}; do
  d=/home/u505258865/domains/$s/public_html
  v() { grep -E "^$1=" "$d/.env" | head -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
  out="$d/storage/app/db-backup-$TAG.sql.gz"
  MYSQL_PWD="$(v DB_PASSWORD)" mysqldump --single-transaction --no-tablespaces -h "$(v DB_HOST)" -P "$(v DB_PORT)" -u "$(v DB_USERNAME)" "$(v DB_DATABASE)" | gzip > "$out"
  echo "$s $(gzip -dc "$out" | grep -c '^INSERT') inserts $(du -h "$out" | cut -f1)"
done

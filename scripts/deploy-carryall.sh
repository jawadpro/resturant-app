#!/bin/sh
# Back up both databases, apply the carry-all update, then re-chain Coqtales' opening floats from a date. Usage: sh deploy-carryall.sh YYYY-MM-DD
M=/home/u505258865/.deploy-carryall.done
[ -f "$M" ] && { echo already; exit 0; }
cd /home/u505258865
curl -fsSL https://raw.githubusercontent.com/jawadpro/resturant-app/main/scripts/db-backup.sh -o bk.sh && sh bk.sh before-carryall
cd /home/u505258865/domains/mfd.barbooks.net && curl -fsSL https://raw.githubusercontent.com/jawadpro/resturant-app/main/scripts/update-20261228-carryall.sh -o x.sh && sh x.sh
cd /home/u505258865/domains/coqtales.barbooks.net/public_html && curl -fsSL https://raw.githubusercontent.com/jawadpro/resturant-app/main/scripts/carry-forward.php -o cf.php && /opt/alt/php83/usr/bin/php cf.php "$1" all
rm -f cf.php /home/u505258865/bk.sh
touch "$M"

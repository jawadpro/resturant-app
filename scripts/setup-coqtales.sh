#!/bin/sh
# One-time setup of the Coqtales Bar copy on shared hosting without SSH (run once by a temporary cron job).
# Usage: sh setup-coqtales.sh <database password>
# Downloads the app code pinned to one commit and checks its SHA-256, reuses the PHP packages already
# installed for the MFD site (same composer.lock; copied, never changed), writes .env, creates the
# database tables and the owner login. Prints the owner login as the last line. Runs only once.
set -eu
D="${SETUP_DIR:-/home/u505258865/domains/melodic-saddlebrown-cat-62.hostingersite.com/public_html}"
V="${VENDOR_FROM:-/home/u505258865/domains/green-hawk-688585.hostingersite.com/public_html/vendor}"
P="${PHP_BIN:-/opt/alt/php83/usr/bin/php}"
if [ ! -x "$P" ]; then P=php; fi
SHA=30777d8f96746b4a02ded9b0d17d2ed4fa982b00
SUM=ce433b6e427cd83c14f54f5d6c1c765f643d0c61166eab6f402bfe73cd5b33bd
M="$D/storage/app/setup-coqtales.done"
if [ -f "$M" ]; then echo ALREADY-DONE; exit 0; fi
DBPW="${1:-}"
if [ -z "$DBPW" ]; then echo NO-DB-PASSWORD; exit 1; fi
cd "$D"

T=$(mktemp -d)
curl -fsSL --max-time 120 "https://codeload.github.com/jawadpro/resturant-app/tar.gz/$SHA" -o "$T/src.tgz"
echo "$SUM  $T/src.tgz" | sha256sum -c --quiet
echo verified-code
tar xzf "$T/src.tgz" -C "$T"
cp -a "$T/resturant-app-$SHA/." "$D/"
rm -f "$D/default.php"
if [ ! -f "$D/vendor/autoload.php" ]; then cp -a "$V" "$D/vendor"; fi
test -f "$D/vendor/autoload.php"
mkdir -p storage/app/private storage/framework/sessions storage/framework/cache/data storage/framework/views storage/logs bootstrap/cache
echo copied-code

if [ ! -f .env ]; then
  sed -e 's#^APP_NAME=.*#APP_NAME="Coqtales Books"#' \
      -e 's#^APP_URL=.*#APP_URL=https://melodic-saddlebrown-cat-62.hostingersite.com#' \
      -e 's#^DB_DATABASE=.*#DB_DATABASE=u505258865_coqtales#' \
      -e 's#^DB_USERNAME=.*#DB_USERNAME=u505258865_coqtales#' \
      -e "s#^DB_PASSWORD=.*#DB_PASSWORD=$DBPW#" \
      -e 's#^BOOKS_APP_NAME=.*#BOOKS_APP_NAME="Coqtales Books"#' \
      -e 's#^BOOKS_FILE_PREFIX=.*#BOOKS_FILE_PREFIX=Coqtales#' \
      -e 's#^BOOKS_BUSINESS_NAME=.*#BOOKS_BUSINESS_NAME="Coqtales Bar"#' \
      -e 's#^BOOKS_OWNER_NAME=.*#BOOKS_OWNER_NAME=Ron#' \
      -e 's#^BOOKS_COMMISSION_RATE=.*#BOOKS_COMMISSION_RATE=0.428571#' \
      -e 's#^BOOKS_DRINK_PRICE=.*#BOOKS_DRINK_PRICE=140#' \
      .env.example > .env
  if [ -n "${SETUP_ENV_EXTRA:-}" ]; then printf '%s\n' "$SETUP_ENV_EXTRA" >> .env; fi
  chmod 600 .env
  "$P" artisan key:generate --force --no-interaction
fi
"$P" artisan migrate --force --no-interaction
echo migrated

cat > "$T/owner.php" <<'PHP'
<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Activity, PayrollPeriod, Setting, User};
if (Setting::installed()) { echo "OWNER-EXISTS\n"; exit; }
$w = ['mango', 'lotus', 'sunset', 'bamboo', 'coral', 'orchid', 'pepper', 'island', 'harbor', 'jasmine', 'papaya', 'lagoon'];
$pw = $w[random_int(0, 11)].'-'.$w[random_int(0, 11)].'-'.$w[random_int(0, 11)].random_int(10, 99);
$owner = User::create(['name' => 'Ron', 'username' => 'ron-admin', 'role' => 'owner', 'password' => $pw, 'active' => true]);
if (! PayrollPeriod::exists()) {
    [$s, $e] = App\Http\Controllers\PayrollController::periodFor(Carbon\CarbonImmutable::parse(App\Support\Books::today()));
    App\Http\Controllers\PayrollController::startPeriod($s, $e);
}
Setting::put('installed', '1');
Activity::log($owner->name, 'set up '.config('books.app_name'));
echo "ALL-DONE login=ron-admin password=$pw\n";
PHP
OUT=$("$P" "$T/owner.php")
rm -rf "$T"
touch "$M"
rm -f "$D/s.sh"
echo "$OUT"

#!/bin/sh
# One-time: add Aum (cashier) to Coqtales Books, as Ron asked.
# Usage: sh add-coqtales-aum.sh <aum password>
# The password comes in as an argument so it never sits in this public repository. An existing
# username is left unchanged. Prints usernames and roles only.
set -eu
D="${SITE_DIR:-/home/u505258865/domains/coqtales.barbooks.net/public_html}"
P=/opt/alt/php83/usr/bin/php
if [ ! -x "$P" ]; then P=php; fi
[ $# -eq 1 ] || { echo "NEED-1-PASSWORD"; exit 1; }
T=$(mktemp -d)
cat > "$T/u.php" <<'PHP'
<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Activity, User};
if (User::where('username', 'aum')->exists()) $r = 'aum=exists';
else { User::create(['name' => 'Aum', 'username' => 'aum', 'role' => 'staff', 'password' => $argv[1], 'active' => true]); Activity::log('Setup', 'added Aum as staff'); $r = 'aum=staff'; }
echo "ALL-DONE $r | users now: ".User::orderBy('id')->get()->map(fn ($u) => "{$u->username}({$u->role}".($u->active ? '' : ',off').')')->implode(',');
PHP
OUT=$(cd "$D" && "$P" "$T/u.php" "$1")
rm -rf "$T"
echo "$OUT"

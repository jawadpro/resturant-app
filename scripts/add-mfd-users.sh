#!/bin/sh
# One-time: add the logins Ron asked for to MFD Books (Lonnie owner, Q manager, Donut cashier).
# Usage: sh add-mfd-users.sh <lonnie password> <q password> <donut password>
# Passwords come in as arguments so they never sit in this public repository. Existing usernames
# are left unchanged. Prints usernames and roles only.
set -eu
D="${SITE_DIR:-/home/u505258865/domains/mfd.barbooks.net/public_html}"
P=/opt/alt/php83/usr/bin/php
if [ ! -x "$P" ]; then P=php; fi
[ $# -eq 3 ] || { echo "NEED-3-PASSWORDS"; exit 1; }
T=$(mktemp -d)
cat > "$T/u.php" <<'PHP'
<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Activity, User};
$want = [['Lonnie', 'lonnie', 'owner', $argv[1]], ['Q', 'q', 'manager', $argv[2]], ['Donut', 'donut', 'staff', $argv[3]]];
$out = [];
foreach ($want as [$name, $username, $role, $pw]) {
    if (User::where('username', $username)->exists()) { $out[] = "$username=exists"; continue; }
    User::create(['name' => $name, 'username' => $username, 'role' => $role, 'password' => $pw, 'active' => true]);
    Activity::log('Setup', "added {$name} as {$role}");
    $out[] = "$username=$role";
}
echo 'ALL-DONE '.implode(' ', $out).' | users now: '.User::orderBy('id')->pluck('username')->implode(',');
PHP
OUT=$(cd "$D" && "$P" "$T/u.php" "$1" "$2" "$3")
rm -rf "$T"
echo "$OUT"

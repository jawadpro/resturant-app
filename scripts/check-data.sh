#!/bin/sh
# Read-only check: which database each copy of the app uses and how much is in it (counts only).
set -eu
ROOT="${SITES_ROOT:-/home/u505258865/domains}"
P=/opt/alt/php83/usr/bin/php
if [ ! -x "$P" ]; then P=php; fi
T=$(mktemp -d)
cat > "$T/c.php" <<'PHP'
<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = config('database.connections.'.config('database.default').'.database');
$n = App\Models\Night::count(); $last = App\Models\Night::max('date');
echo $db.' nights='.$n.' last='.substr((string) $last, 0, 10).' users='.App\Models\User::count().' payroll='.App\Models\PayrollPeriod::count();
PHP
OUT=""
for site in mfd.barbooks.net green-hawk-688585.hostingersite.com coqtales.barbooks.net melodic-saddlebrown-cat-62.hostingersite.com; do
  D="$ROOT/$site/public_html"
  if [ -f "$D/artisan" ]; then R=$(cd "$D" && "$P" "$T/c.php" 2>&1 | tail -1); else R=none; fi
  OUT="$OUT | ${site%%.*}: $R"
done
rm -rf "$T"
echo "CHECK$OUT"

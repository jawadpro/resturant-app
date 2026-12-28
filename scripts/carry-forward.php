<?php
// Re-apply the carry-forward rule from one night onwards (open nights only). Run from a site's public_html: php carry-forward.php YYYY-MM-DD
// Prints each night's opening float and closing cash from that date on.
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$date = $argv[1] ?? '';
if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { echo "usage: YYYY-MM-DD\n"; exit(1); }
$n = App\Models\Night::whereDate('date', $date)->first();
if (! $n) { echo "no night\n"; exit(1); }
App\Support\Books::carryForward($n);
foreach (App\Models\Night::with(['sales', 'expenses'])->whereDate('date', '>=', $date)->orderBy('date')->get() as $x) {
    echo $x->dateString(), ' ', $x->status, ' float=', $x->opening_float ?? '-', ' close=', App\Support\Books::closing($x) ?? '-', PHP_EOL;
}

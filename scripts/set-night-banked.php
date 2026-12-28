<?php
// Correct "Taken to the bank" on one night. Run from a site's public_html: php set-night-banked.php YYYY-MM-DD AMOUNT
// Prints the night's figures before and after, and records the change in the app's activity log.
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
[$date, $amount] = [$argv[1] ?? '', $argv[2] ?? ''];
if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! is_numeric($amount)) { echo "usage: YYYY-MM-DD AMOUNT\n"; exit(1); }
$n = App\Models\Night::with(['sales', 'expenses'])->whereDate('date', $date)->first();
if (! $n) { echo "no night\n"; exit(1); }
echo 'before banked=', $n->banked, ' expected=', App\Support\Books::calc($n)['expected'], PHP_EOL;
$n->update(['banked' => (float) $amount]);
App\Models\Activity::log('Support', "corrected Taken to the bank on {$date}");
$n->refresh()->load(['sales', 'expenses']);
echo 'after banked=', $n->banked, ' expected=', App\Support\Books::calc($n)['expected'], PHP_EOL;

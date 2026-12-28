<?php
// One-off data fix, Coqtales 21 Dec 2026: the 30,000 bank deposit was made on 20 Dec and was entered again on 21 Dec.
// Sets 21 Dec "Taken to the bank" to 0, only if it is still 30,000. Run from the Coqtales public_html.
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$n = App\Models\Night::with(['sales', 'expenses'])->whereDate('date', '2026-12-21')->first();
if (! $n) { echo "no night\n"; exit; }
echo 'before banked=', $n->banked, ' expected=', App\Support\Books::calc($n)['expected'], PHP_EOL;
if ((float) $n->banked === 30000.0) {
    $n->update(['banked' => 0]);
    App\Models\Activity::log('Jawad (support)', 'set Taken to the bank on 21 Dec 2026 to 0 (the 30,000 was banked on 20 Dec)');
}
$n->refresh()->load(['sales', 'expenses']);
echo 'after banked=', $n->banked, ' expected=', App\Support\Books::calc($n)['expected'], PHP_EOL;

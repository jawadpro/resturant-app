<?php
// Re-apply the carry-forward rule from one night onwards. Run from a site's public_html: php carry-forward.php YYYY-MM-DD [all]
// Without 'all' only open nights change; with 'all' approved nights' opening floats are corrected too (a repair).
// Prints each night's opening float and closing cash from that date on.
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$date = $argv[1] ?? '';
if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { echo "usage: YYYY-MM-DD\n"; exit(1); }
$n = App\Models\Night::whereDate('date', $date)->first();
if (! $n) { echo "no night\n"; exit(1); }
if (($argv[2] ?? '') === 'all') {
    $prev = $n;
    foreach (App\Models\Night::whereDate('date', '>', $date)->orderBy('date')->get() as $x) {
        $close = App\Support\Books::closing($prev->fresh(['sales', 'expenses']));
        if ($close === null) break;
        if ($x->opening_float === null || abs((float) $x->opening_float - $close) > 0.004) $x->update(['opening_float' => $close]);
        $prev = $x;
    }
    App\Models\Activity::log('Support', "corrected opening floats from {$date} (carried forward)");
} else {
    App\Support\Books::carryForward($n);
}
foreach (App\Models\Night::with(['sales', 'expenses'])->whereDate('date', '>=', $date)->orderBy('date')->get() as $x) {
    echo $x->dateString(), ' ', $x->status, ' float=', $x->opening_float ?? '-', ' close=', App\Support\Books::closing($x) ?? '-', PHP_EOL;
}

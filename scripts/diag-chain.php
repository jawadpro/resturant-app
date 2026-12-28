<?php
// Read-only: check each night's opening float against the previous night's closing cash. Run from a site's public_html: php diag-chain.php YYYY-MM-DD
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$from = $argv[1] ?? date('Y-m-d', strtotime('-14 days'));
$prev = App\Models\Night::with(['sales', 'expenses'])->whereDate('date', '<', $from)->orderByDesc('date')->first();
$bad = 0;
foreach (App\Models\Night::with(['sales', 'expenses'])->whereDate('date', '>=', $from)->orderBy('date')->get() as $n) {
    $want = $prev ? App\Support\Books::closing($prev) : null;
    $ok = $want === null || ($n->opening_float !== null && abs((float) $n->opening_float - $want) < 0.01);
    if (! $ok) $bad++;
    echo $n->dateString(), ' ', $n->status, ' float=', $n->opening_float ?? '-', ' prevClose=', $want ?? '-', ' close=', App\Support\Books::closing($n) ?? '-', $ok ? ' ok' : ' MISMATCH', PHP_EOL;
    $prev = $n;
}
$t = App\Support\Books::today();
echo 'tonight ', $t, ' opens with ', json_encode(App\Support\Books::prevClose($t)), ' | mismatches=', $bad, PHP_EOL;

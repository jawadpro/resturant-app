<?php
// Read-only: print recent nights' cash figures. Run from a site's public_html: php diag-nights.php 2026-12-18
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$from = $argv[1] ?? date('Y-m-d', strtotime('-10 days'));
foreach (App\Models\Night::with(['expenses', 'sales'])->where('date', '>=', $from)->orderBy('date')->get() as $n) {
    $c = App\Support\Books::calc($n);
    echo $n->dateString(), ' ', $n->status, ' float=', $n->opening_float ?? '-', ' banked=', $n->banked ?? '-', ' counted=', $n->counted ?? '-',
        ' cashSales=', $c['cashSales'], ' tillPaid=', $c['till'], ' expected=', $c['expected'] ?? '-', ' | ',
        $n->expenses->map(fn ($e) => $e->category.':'.$e->amount.':'.$e->paid_from)->implode(', '), PHP_EOL;
}

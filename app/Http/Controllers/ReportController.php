<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\PayrollPeriod;
use App\Support\Books;
use App\Support\XlsxWriter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** Owner only: every report as a CSV file (UTF-8 with BOM so Excel shows Thai text correctly). */
class ReportController extends Controller
{
    public const TYPES = [
        'daily' => 'Daily summary', 'sales' => 'Sales by category', 'expenses' => 'Expenses list', 'payments' => 'Payments collected',
        'pl' => 'Income and expenditure', 'cash' => 'Cash counts', 'payroll' => 'Payroll', 'all' => 'Everything',
    ];
    private const STATUS = ['draft' => 'Being filled in', 'submitted' => 'Waiting for approval', 'approved' => 'Approved', 'closed' => 'Closed'];

    public function download(Request $request, string $type)
    {
        return $this->send($request, $type, 'csv');
    }

    /** The same report as a formatted Excel file. */
    public function downloadXlsx(Request $request, string $type)
    {
        return $this->send($request, $type, 'xlsx');
    }

    private function send(Request $request, string $type, string $format)
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $to = $data['to'] ?? Books::today();
        $from = $data['from'] ?? CarbonImmutable::parse($to)->startOfMonth()->format('Y-m-d');
        if ($from > $to) [$from, $to] = [$to, $from];

        $rows = $this->document($type, $from, $to, $this->rows($type, $from, $to), $request->user()->name);
        $name = config('books.file_prefix').'_'.str_replace(' ', '_', self::TYPES[$type]).'_'.($type === 'payroll' ? 'current_period' : "{$from}_to_{$to}").'.'.$format;
        Activity::log($request->user()->name, 'downloaded the '.strtolower(self::TYPES[$type]).' report'.($format === 'xlsx' ? ' (Excel)' : ''));

        if ($format === 'xlsx') {
            $bin = XlsxWriter::build($rows, self::HEAD_ROW, self::TYPES[$type]);
            return response($bin, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="'.$name.'"',
                'Cache-Control' => 'no-store',
            ]);
        }
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $r) fputcsv($out, $r, ',', '"', '\\', "\r\n");
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Row (0-based) where the table header sits, below the title block. */
    private const HEAD_ROW = 8;

    private const NOTES = [
        'nights' => 'Includes approved nights and nights waiting for approval. Drafts and closed nights are not included.',
        'pl' => 'Only nights approved by the owner are counted; nights waiting for approval are left out until they are approved. Salaries include every approved pay period from Payroll, in the month the period ends. Staff advances count as salaries on the day they are paid; each pay period counts gross pay less the advances it takes back, so nothing is counted twice. Refurbishment is shown separately and is not a running cost.',
        'payroll' => 'Gross pay is the half-month salary less days off and late fines. Rent, electricity and advances are then taken off. Net pay is rounded to the nearest baht.',
    ];

    /** The downloaded file: a title block, the table, then notes, so it reads as a finished report in Excel. */
    private function document(string $type, string $from, string $to, array $rows, string $by): array
    {
        $d = fn ($x) => CarbonImmutable::parse($x)->format('j M Y');
        $period = $type === 'payroll'
            ? (($p = PayrollPeriod::latest('start_date')->first()) ? $p->label() : 'No pay period yet')
            : ($from === $to ? $d($from) : $d($from).' to '.$d($to));
        $out = [
            [config('books.business_name')],
            [self::TYPES[$type].' report'],
            [],
            [$type === 'payroll' ? 'Pay period' : 'Period', $period],
            ['Prepared by', $by],
            ['Prepared on', Books::now()->format('j M Y, H:i').' (Thailand time)'],
            ['Currency', 'Thai baht (THB)'],
            [],
        ];
        $out = array_merge($out, $rows);
        if (count($rows) <= 1) $out[] = ['No entries in this period.'];
        $out[] = [];
        $out[] = ['Notes', self::NOTES[$type] ?? self::NOTES['nights']];
        $out[] = ['', 'Exported from '.config('books.app_name').'.'];
        return $out;
    }

    /** First rows of a report for the on-screen preview. */
    public function preview(Request $request, string $type)
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        $data = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d']]);
        [$from, $to] = $data['from'] <= $data['to'] ? [$data['from'], $data['to']] : [$data['to'], $data['from']];
        $rows = $this->rows($type, $from, $to);
        return response()->json(['head' => $rows[0] ?? [], 'rows' => array_slice($rows, 1, 8), 'count' => max(0, count($rows) - 1)]);
    }

    public function rows(string $type, string $from, string $to): array
    {
        $inc = config('books.income'); $exp = config('books.expenses'); $paid = config('books.paid_from');
        $n2 = fn ($v) => number_format((float) $v, 2, '.', '');
        $dow = fn ($d) => CarbonImmutable::parse($d)->format('D');
        // A TOTAL row under the table, adding up the given columns.
        $total = function (array $rows, array $cols) use ($n2) {
            if (count($rows) <= 1) return $rows;
            $t = array_fill(0, count($rows[0]), ''); $t[0] = 'TOTAL';
            foreach ($cols as $c) $t[$c] = $n2(array_sum(array_map(fn ($r) => (float) ($r[$c] ?? 0), array_slice($rows, 1))));
            $rows[] = $t; return $rows;
        };

        switch ($type) {
            case 'daily':
                $rows = [array_merge(['Date', 'Day', 'Status', 'Entered by', 'Approved by'], array_column($inc, 'en'), ['Total sales', 'QR / PromptPay', 'Card', 'Grab', 'Cash sales', 'Total costs', 'Profit', 'Cash counted', 'Till over (+) / short (−)'])];
                foreach (Books::nights($from, $to) as $n) {
                    $c = Books::calc($n); $s = $n->sales->pluck('amount', 'category');
                    $rows[] = array_merge([$n->dateString(), $dow($n->date), self::STATUS[$n->status], $n->entered_by, $n->approved_by],
                        array_map(fn ($k) => $n2($s[$k] ?? 0), array_keys($inc)),
                        [$n2($c['sales']), $n2($n->qr), $n2($n->card), $n2($n->grab), $n2($c['cashSales']), $n2($c['pl']), $n2($c['net']), $n->counted === null ? '' : $n2($n->counted), $c['variance'] === null ? '' : $n2($c['variance'])]);
                }
                $w = count($rows[0]);
                return $total($rows, array_merge(range(5, $w - 3), [$w - 1]));

            case 'sales':
                $rows = [array_merge(['Date'], array_column($inc, 'en'), ['Total'])]; $tot = [];
                foreach (Books::nights($from, $to) as $n) {
                    $s = $n->sales->pluck('amount', 'category'); $line = [$n->dateString()]; $sum = 0;
                    foreach (array_keys($inc) as $k) { $v = (float) ($s[$k] ?? 0); $sum += $v; $tot[$k] = ($tot[$k] ?? 0) + $v; $line[] = $n2($v); }
                    $line[] = $n2($sum); $rows[] = $line;
                }
                $rows[] = array_merge(['TOTAL'], array_map(fn ($k) => $n2($tot[$k] ?? 0), array_keys($inc)), [$n2(array_sum($tot))]);
                return $rows;

            case 'expenses':
                $rows = [['Date', 'Category', 'Thai', 'Amount (THB)', 'Paid from', 'Note', 'Receipt', 'Entered by', 'Status']];
                foreach (Books::nights($from, $to) as $n) foreach ($n->expenses as $e) {
                    $rows[] = [$n->dateString(), $exp[$e->category]['en'] ?? $e->category, $exp[$e->category]['th'] ?? '', $n2($e->amount), $paid[$e->paid_from]['en'], $e->note,
                        $e->receipt_path ? 'Yes' : ($e->needs_receipt ? 'No' : '—'), $n->entered_by, self::STATUS[$n->status]];
                }
                return $total($rows, [3]);

            case 'pl':
                Books::forgetPayrollCosts();
                $months = [];
                for ($m = CarbonImmutable::parse($from)->startOfMonth(); $m->format('Y-m') <= substr($to, 0, 7); $m = $m->addMonth()) $months[] = $m->format('Y-m');
                $A = array_combine($months, array_map([Books::class, 'month'], $months));
                // Each row: the line, one figure per month, then the total for the whole range.
                $row = function (string $label, callable $f) use ($months, $n2) { $v = array_map($f, $months); return array_merge([$label], array_map($n2, $v), [$n2(array_sum($v))]); };
                $rows = [array_merge(['Line'], array_map(fn ($m) => CarbonImmutable::parse($m.'-01')->format('M Y'), $months), ['Total'])];
                $rows[] = array_pad(['INCOME'], count($months) + 2, '');
                foreach ($inc as $k => $c) if (array_filter($months, fn ($m) => ! empty($A[$m]['inc'][$k]))) $rows[] = $row($c['en'], fn ($m) => $A[$m]['inc'][$k] ?? 0);
                $rows[] = $row('Total income', fn ($m) => $A[$m]['sales']);
                $rows[] = [];
                $rows[] = array_pad(['EXPENDITURE'], count($months) + 2, '');
                // Expense lines A to Z, "Other costs" last (same order as the app's I&E page and expense list).
                $az = $exp; uksort($az, fn ($a, $b) => (($a === 'othercost') <=> ($b === 'othercost')) ?: strcasecmp($exp[$a]['en'], $exp[$b]['en']));
                foreach ($az as $k => $c) {
                    if (isset($c['group'])) continue;
                    if (! array_filter($months, fn ($m) => ! empty($A[$m]['exp'][$k]))) continue;
                    $rows[] = $row($k === 'salaries' ? 'Salaries (incl. approved payroll and advances)' : $c['en'], fn ($m) => $A[$m]['exp'][$k] ?? 0);
                }
                $rows[] = $row('Total expenditure', fn ($m) => $A[$m]['pl']);
                $rows[] = [];
                $rows[] = $row('Profit', fn ($m) => $A[$m]['net']);
                $run = 0; $rows[] = array_merge(['Running profit'], array_map(function ($m) use (&$run, $A, $n2) { $run += $A[$m]['net']; return $n2($run); }, $months), [$n2($run)]);
                $sales = array_sum(array_column($A, 'sales'));
                $rows[] = array_merge(['Margin %'], array_map(fn ($m) => $A[$m]['margin'] === null ? '' : number_format($A[$m]['margin'] * 100, 1), $months), [$sales ? number_format($run / $sales * 100, 1) : '']);
                $rows[] = [];
                $rows[] = $row('Refurbishment (not a running cost)', fn ($m) => $A[$m]['capex']);
                return $rows;

            case 'payments':
                // How each night's sales were paid: Grab, card, QR / PromptPay, and the rest in cash.
                $rows = [['Date', 'Day', 'Status', 'QR / PromptPay', 'Card', 'Grab', 'Cash', 'Total sales', 'Taken to bank']];
                foreach (Books::nights($from, $to) as $n) {
                    $c = Books::calc($n);
                    $rows[] = [$n->dateString(), $dow($n->date), self::STATUS[$n->status], $n2($n->qr), $n2($n->card), $n2($n->grab), $n2($c['cashSales']), $n2($c['sales']), $n2($n->banked)];
                }
                return $total($rows, [3, 4, 5, 6, 7, 8]);

            case 'cash':
                $tu = (bool) config('books.float_topup');
                $rows = [array_merge(['Date', 'Entered by', 'Opening float', 'Cash sales', 'Paid from till', 'Taken to bank'], $tu ? ['Cash added', 'Reason for adding'] : [], ['Expected in till', 'Counted', 'Over (+) / short (−)'])];
                foreach (Books::nights($from, $to) as $n) {
                    if ($n->opening_float === null && $n->counted === null) continue;
                    $c = Books::calc($n);
                    $rows[] = array_merge([$n->dateString(), $n->entered_by, $n2($n->opening_float), $n2($c['cashSales']), $n2($c['till']), $n2($n->banked)], $tu ? [$n2($n->topup), $n->topup_note] : [],
                        [$c['expected'] === null ? '' : $n2($c['expected']), $n->counted === null ? '' : $n2($n->counted), $c['variance'] === null ? '' : $n2($c['variance'])]);
                }
                return $total($rows, $tu ? [3, 4, 5, 6, 10] : [3, 4, 5, 8]);

            case 'payroll':
                $p = PayrollPeriod::with('lines')->latest('start_date')->first();
                $rows = [['Period', 'Name', 'Position', 'Monthly salary', 'Half-month', 'Absent days', 'Absence deduction', 'Late fine', 'Bonus or other payments', 'Gross', 'Rent', 'Electricity', 'Advance repaid', 'Net pay', 'Carried to next pay', 'Payslip comment']];
                if ($p) foreach ($p->lines as $l) {
                    $r = $l->toApp(); $x = Books::pay($r);
                    $rows[] = [$p->label(), $l->name, $l->position, $n2($l->monthly), $n2($x['half']), $l->absent_days, $n2($x['absDed']), $n2($l->late_fine), $n2($l->bonus), $n2($x['gross']), $n2($x['rent']), $n2($x['elec']), $n2($x['adv']), $n2(round($x['pay'])), $n2($x['carry']), $l->comment];
                }
                $rows = $total($rows, [3, 4, 6, 7, 8, 9, 10, 11, 12, 13, 14]);
                if ($p && $p->message) { $rows[] = []; $rows[] = ['Message to all staff', $p->message]; }
                return $rows;

            case 'all':
                $rows = [['Date', 'Status', 'Entered by', 'Approved by', 'Type', 'Category', 'Amount (THB)', 'Paid from', 'Note', 'Receipt']];
                foreach (Books::nights($from, $to) as $n) {
                    $base = [$n->dateString(), self::STATUS[$n->status], $n->entered_by, $n->approved_by];
                    foreach ($n->sales as $s) $rows[] = array_merge($base, ['Sale', $inc[$s->category]['en'] ?? $s->category, $n2($s->amount), '', '', '']);
                    if ($n->qr) $rows[] = array_merge($base, ['Payment', 'QR / PromptPay', $n2($n->qr), '', '', '']);
                    if ($n->card) $rows[] = array_merge($base, ['Payment', 'Card', $n2($n->card), '', '', '']);
                    if ($n->grab) $rows[] = array_merge($base, ['Payment', 'Grab', $n2($n->grab), '', '', '']);
                    foreach ($n->expenses as $e) $rows[] = array_merge($base, ['Expense', $exp[$e->category]['en'] ?? $e->category, $n2($e->amount), $paid[$e->paid_from]['en'], $e->note, $e->receipt_path ? 'Yes' : ($e->needs_receipt ? 'No' : '—')]);
                    if ($n->topup) $rows[] = array_merge($base, ['Cash added', 'Added to the till', $n2($n->topup), '', $n->topup_note, '']);
                    if ($n->counted !== null) $rows[] = array_merge($base, ['Cash count', 'Counted', $n2($n->counted), '', $n->note, '']);
                }
                return $rows;
        }
        return [];
    }
}

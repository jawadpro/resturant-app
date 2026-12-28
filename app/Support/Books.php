<?php

namespace App\Support;

use App\Models\Night;
use App\Models\PayrollPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Business date and the arithmetic behind every screen and report. Mirrors public/assets/app.js. */
class Books
{
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('books.timezone'));
    }

    /** Tonight's business date: before the cut-off hour it still counts as the previous night. */
    public static function today(): string
    {
        $now = static::now();
        if ($now->hour < config('books.cutoff_hour')) $now = $now->subDay();
        return $now->format('Y-m-d');
    }

    public static function expenseGroup(string $cat): ?string
    {
        return config("books.expenses.$cat.group");
    }

    /** sales, costs (P&L), capex, paid from till, cash sales, expected cash, till difference, profit. */
    public static function calc(Night $n): array
    {
        $sales = (float) $n->sales->sum('amount');
        $pl = 0.0; $capex = 0.0; $till = 0.0;
        foreach ($n->expenses as $e) {
            $a = (float) ($e->amount ?? 0);
            $g = static::expenseGroup($e->category);
            // Staff advances are salary paid early, so they are a cost when paid; refurbishment is not a running cost.
            if ($g === 'capital') $capex += $a; else $pl += $a;
            if ($e->paid_from === 'till') $till += $a;
        }
        $cashSales = $sales - (float) $n->qr - (float) $n->card - (float) $n->grab;
        $expected = $n->opening_float === null ? null : (float) $n->opening_float + (float) $n->topup + $cashSales - $till - (float) $n->banked;
        $variance = ($expected === null || $n->counted === null) ? null : (float) $n->counted - $expected;
        return compact('sales', 'pl', 'capex', 'till', 'cashSales', 'expected', 'variance') + ['net' => $sales - $pl];
    }

    /** Nights in a date range that count toward the books (not drafts, not closed). */
    public static function nights(string $from, string $to): Collection
    {
        return Night::with(['sales', 'expenses'])
            ->whereBetween('date', [$from, $to])
            ->whereNotIn('status', ['draft', 'closed'])
            ->orderBy('date')->get();
    }

    /** A month's income and expenditure. Only nights an owner has approved are counted. */
    public static function month(string $ym): array
    {
        $start = CarbonImmutable::parse($ym.'-01');
        $nights = static::nights($start->format('Y-m-d'), $start->endOfMonth()->format('Y-m-d'))->where('status', 'approved');
        $a = ['sales' => 0.0, 'pl' => 0.0, 'capex' => 0.0, 'inc' => [], 'exp' => [], 'nights' => 0];
        foreach ($nights as $n) {
            $c = static::calc($n);
            $a['sales'] += $c['sales']; $a['pl'] += $c['pl']; $a['capex'] += $c['capex'];
            if ($c['sales'] > 0) $a['nights']++;
            foreach ($n->sales as $s) $a['inc'][$s->category] = ($a['inc'][$s->category] ?? 0) + (float) $s->amount;
            foreach ($n->expenses as $e) {
                $g = static::expenseGroup($e->category);
                // Advances go on the Salaries line.
                $k = $g === 'advance' ? 'salaries' : ($g ? null : $e->category);
                if ($k) $a['exp'][$k] = ($a['exp'][$k] ?? 0) + (float) $e->amount;
            }
        }
        // Approved payroll counts as salaries in the month the pay period ends.
        foreach (static::payrollCosts() as $p) if (str_starts_with($p['end'], $ym)) {
            $a['pl'] += $p['cost']; $a['exp']['salaries'] = ($a['exp']['salaries'] ?? 0) + $p['cost'];
        }
        $a['net'] = $a['sales'] - $a['pl'];
        $a['margin'] = $a['sales'] ? $a['net'] / $a['sales'] : null;
        return $a;
    }

    private static ?array $payCosts = null;

    /** Gross pay of each approved pay period: the salary cost, dated by the period's last day. */
    public static function payrollCosts(): array
    {
        return static::$payCosts ??= PayrollPeriod::with('lines')->where('status', 'approved')->orderBy('end_date')->get()
            // Gross pay less the advances it takes back: those advances were already counted as salaries when they were paid.
            ->map(fn (PayrollPeriod $p) => ['end' => $p->end_date->format('Y-m-d'), 'cost' => round($p->lines->sum(function ($l) {
                $x = static::pay(['m' => (float) $l->monthly, 'abs' => (float) $l->absent_days, 'fine' => (float) $l->late_fine, 'bonus' => (float) $l->bonus,
                    'rent' => (float) $l->rent, 'elec' => (float) $l->electricity, 'adv' => (float) $l->advance]);
                return $x['gross'] - $x['adv'];
            }), 2)])->values()->all();
    }

    public static function forgetPayrollCosts(): void
    {
        static::$payCosts = null;
    }

    /** Half-month pay. Rent and electricity come off first, then advances; anything left over carries. */
    public static function pay(array $r): array
    {
        $half = $r['m'] / 2; $daily = $r['m'] * 12 / 365;
        // Bonus or other payments are added on top, after days off and fines.
        $gross = max(0, $half - $r['abs'] * $daily - $r['fine']) + ($r['bonus'] ?? 0);
        $left = $gross;
        $rent = min($r['rent'], $left); $left -= $rent;
        $elec = min($r['elec'], $left); $left -= $elec;
        $adv = min($r['adv'], $left); $left -= $adv;
        $carry = $r['rent'] + $r['elec'] + $r['adv'] - $rent - $elec - $adv;
        return ['half' => $half, 'daily' => $daily, 'absDed' => $r['abs'] * $daily, 'gross' => $gross, 'rent' => $rent, 'elec' => $elec, 'adv' => $adv, 'carry' => $carry, 'pay' => $left];
    }

    public static function label(string $kind, string $key): string
    {
        return config("books.$kind.$key.en") ?? $key;
    }

    /** Cash in the till at the end of a night: the cash counted, or what should have been there if it wasn't counted. */
    public static function closing(Night $n): ?float
    {
        if ($n->counted !== null) return (float) $n->counted;
        $e = static::calc($n)['expected'];
        return $e === null ? null : round($e, 2);
    }

    /** The closing cash of the last night before $date that has one: that night's date, the amount, and whether it was counted. */
    public static function prevClose(string $date): ?array
    {
        $nights = Night::with(['sales', 'expenses'])->whereDate('date', '<', $date)->orderByDesc('date')->limit(60)->get();
        foreach ($nights as $n) {
            $c = static::closing($n);
            if ($c !== null) return ['date' => $n->dateString(), 'amt' => $c, 'counted' => $n->counted !== null];
        }
        return null;
    }

    /**
     * Each night opens with the previous night's closing cash. After a night changes, carry its closing cash forward
     * through the following nights that are still open (draft or waiting for approval), stopping at an approved night.
     */
    public static function carryForward(Night $from): void
    {
        $cur = $from;
        for ($i = 0; $i < 400; $i++) {
            $next = Night::with(['sales', 'expenses'])->whereDate('date', '>', $cur->dateString())->orderBy('date')->first();
            if (! $next || ! in_array($next->status, ['draft', 'submitted'], true)) return;
            $close = static::closing($cur->fresh(['sales', 'expenses']));
            if ($close === null) return;
            if ($next->opening_float === null || abs((float) $next->opening_float - $close) > 0.004) $next->update(['opening_float' => $close]);
            $cur = $next;
        }
    }
}

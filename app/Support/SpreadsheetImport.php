<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Night;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Reads the owner's monthly bar workbook (.xlsx / .xlsm) and compares it with the nights already in the books.
 *
 * Each month sheet is named like "November 2026" or "April 26": column A holds the row labels, columns B..AF are
 * days 1..31. Rows are matched by label (not position), because the layout shifts a little from month to month.
 * Other sheets (salaries, template, dashboards) are ignored. Cached cell values are read, so formulas need no Excel.
 */
class SpreadsheetImport
{
    public const SOURCE = 'Excel import';

    private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

    // Label prefix => category key. Order matters: the first matching prefix wins.
    private const INCOME = [['bar sales', 'bar'], ['food sales', 'food'], ['food income', 'food'], ['staff sales', 'staff'], ['staff away', 'away'], ['rooms rental', 'rooms'], ['room rental', 'rooms'], ['staff off', 'away'], ['monthly off', 'away'], ['staff drinks', 'staff'], ['kitchen', 'food'], ['boy drinks', 'staff'], ['discount', 'other'], ['other', 'other'], ['i l sales', 'other']];
    private const EXPENSES = [
        ['kitchenware', 'kitchenware'], ['kitchen ware', 'kitchenware'], ['kitchen equipment', 'kitchenware'], ['barware', 'barware'], ['bar ware', 'barware'], ['bar equipment', 'barware'],
        ['grab discount', 'discounts'], ['owner discount', 'discounts'], ['owners discount', 'discounts'], ["owner's discount", 'discounts'], ['diners discount', 'discounts'], ["diner's discount", 'discounts'],
        ['public relations', 'promo'], ['gas', 'utilities'], ['repair', 'maint'], ['office', 'office'], ['taxi', 'office'], ['stationery', 'office'],
        ['accounting', 'accounting'], ['accountant', 'accounting'], ['visa', 'visa'], ['immigration', 'visa'], ['work permit', 'visa'],
        ['alcohol', 'alcohol'], ['whiskey', 'alcohol'], ['staff drink', 'staffcomm'], ['boy drink', 'staffcomm'], ['staff off', 'hostcomm'], ['staff away', 'hostcomm'], ['monthly off', 'hostcomm'], ['staff bottle', 'bottlecomm'], ['bottle commission', 'bottlecomm'], ['staff sales commission', 'staffcomm'], ['staff host commission', 'hostcomm'], ['bottle sales commission', 'bottlecomm'],
        ['salaries', 'salaries'], ['staff wage', 'salaries'], ['staff salary', 'salaries'], ['manager salary', 'salaries'], ['cashier salary', 'salaries'], ['advance', 'advance'], ['electricity', 'utilities'], ['water', 'utilities'], ['satel', 'internet'], ['internet', 'internet'], ['ice', 'ice'], ['complex rent', 'rent'], ['toilet rent', 'rent'], ['rent', 'rent'],
        ['police', 'security'], ['security', 'security'], ['cleaning', 'maint'], ['maintenance', 'maint'], ['rubbish', 'maint'], ['discounts', 'discounts'], ['dicounts', 'discounts'],
        ['staff food', 'stafffood'], ['printing', 'office'], ['fuel', 'office'], ['thai food', 'thaifood'], ['promotions', 'promo'], ['other costs', 'othercost'],
        ['room costs', 'roomcost'], ['capex', 'capex'], ['food', 'food'], ['kitchen food', 'food'], ['kitchen', 'food'], ['pr ', 'promo'], ['entertain', 'promo'], ['ententain', 'promo'], ['enterntain', 'promo'], ['m2m', 'rent'], ['staff rent', 'rent'], ['other', 'othercost'], ['i l sales', 'othercost'],
    ];
    // Checked after the prefixes: words that settle the category wherever they appear in the label.
    private const EXPENSE_WORDS = [['wages', 'salaries'], ['salary', 'salaries'], ['commission', 'staffcomm']];
    private const CASH = [['qr', 'qr'], ['credit card', 'card'], ['card', 'card'], ['banked', 'banked'], ['grab', 'grab']];

    /** @return array{nights: array<string, array>, sheets: string[], skipped: string[], unknown: string[]} */
    public static function read(string $path): array
    {
        if (! class_exists(\ZipArchive::class)) throw new RuntimeException('This server can’t open Excel files (the PHP zip extension is missing).');
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) throw new RuntimeException('That file isn’t an Excel workbook. Save it as .xlsx and try again.');
        try {
            $book = self::xml($zip, 'xl/workbook.xml');
            $rels = self::xml($zip, 'xl/_rels/workbook.xml.rels');
            if (! $book || ! $rels) throw new RuntimeException('That file isn’t an Excel workbook. Save it as .xlsx and try again.');
            $targets = [];
            foreach ($rels->Relationship as $r) $targets[(string) $r['Id']] = (string) $r['Target'];
            $strings = self::sharedStrings($zip);

            $out = ['nights' => [], 'sheets' => [], 'skipped' => [], 'unknown' => []];
            foreach ($book->sheets->sheet as $s) {
                $name = trim((string) $s['name']);
                $ym = self::monthOf($name);
                if (! $ym) { $out['skipped'][] = $name; continue; }
                $rid = (string) $s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                $target = ltrim($targets[$rid] ?? '', '/');
                $target = str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                $cells = self::cells($zip, $target, $strings);
                if ($cells === null) { $out['skipped'][] = $name; continue; }
                $out['sheets'][] = $name;
                self::readMonth($cells, $ym[0], $ym[1], $name, $out);
            }
        } finally {
            $zip->close();
        }
        ksort($out['nights']);
        $out['unknown'] = array_values(array_unique($out['unknown']));
        return $out;
    }

    /** "November 2026", "Nov 26", "April 26" => [2026, 11]. */
    public static function monthOf(string $name): ?array
    {
        if (! preg_match('/^([a-z]+)\.?\s*[-_ ]?\s*(\d{2}|\d{4})$/i', trim($name), $m)) return null;
        $mon = self::MONTHS[strtolower(substr($m[1], 0, 3))] ?? null;
        if (! $mon) return null;
        $full = strtolower($m[1]);
        $names = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];
        if (strlen($full) > 3 && ! str_starts_with($names[$mon - 1], $full) && $full !== 'sept') return null;
        $y = (int) $m[2];
        return [$y < 100 ? 2000 + $y : $y, $mon];
    }

    private static function readMonth(array $cells, int $y, int $m, string $sheet, array &$out): void
    {
        $section = null;
        $days = (int) date('t', mktime(0, 0, 0, $m, 1, $y));
        foreach ($cells as $row) {
            $label = $row[1] ?? null;
            if (! is_string($label) || trim($label) === '') continue;
            $l = strtolower(trim($label));
            if ($l === 'income') { $section = 'inc'; continue; }
            if ($l === 'expenses' || str_starts_with($l, 'other outgoings')) { $section = 'exp'; continue; }
            if (str_starts_with($l, 'total')) { if ($section === 'exp') $section = 'cash'; continue; }
            // The payment rows end at the running cash balance; anything below that is notes and workings.
            if ($section === 'cash' && preg_match('/^(daily net cash|cash b[ro]ught|cash on hand|cash in bank|bank balance)/', $l)) { $section = 'done'; continue; }
            $table = ['inc' => self::INCOME, 'exp' => self::EXPENSES, 'cash' => self::CASH][$section] ?? null;
            if (! $table) continue;
            $key = null;
            foreach ($table as [$prefix, $k]) if (str_starts_with($l, $prefix)) { $key = $k; break; }
            if (! $key && $section === 'exp') foreach (self::EXPENSE_WORDS as [$w, $k]) if (str_contains($l, $w)) { $key = $k; break; }
            if ($key && $section === 'exp') $key = self::refine($key, $l);
            if (! $key) {
                // Running totals and balances in the cash block are worked out by the app, so they are not imported.
                if ($section !== 'cash' && self::hasNumbers($row, $days)) $out['unknown'][] = "{$sheet}: {$label}";
                continue;
            }
            for ($d = 1; $d <= $days; $d++) {
                $v = $row[$d + 1] ?? null;
                if (! is_float($v) || abs($v) < 0.005) continue;
                $date = sprintf('%04d-%02d-%02d', $y, $m, $d);
                $n = &$out['nights'][$date];
                $n ??= ['inc' => [], 'exp' => [], 'cash' => []];
                $amt = $section === 'cash' ? abs($v) : $v;
                $n[$section][$key] = round(($n[$section][$key] ?? 0) + $amt, 2);
                unset($n);
            }
        }
    }

    /** With the detailed expense lines (BOOKS_EXPENSE_SET=detailed), a combined line goes to its own line where the label says which. */
    public static function refine(string $key, string $l): string
    {
        $exp = config('books.expenses');
        $has = fn (string ...$w) => (bool) array_filter($w, fn ($x) => str_contains($l, $x));
        $k = match ($key) {
            'utilities' => $has('electric') && $has('water') ? 'utilities' : ($has('water') ? 'water' : ($has('gas') ? 'gas' : 'electricity')),
            'maint' => $has('clean', 'rubbish') && $has('repair', 'maint') ? 'maint' : ($has('clean', 'rubbish') ? 'cleaning' : 'repairs'),
            'office' => $has('taxi', 'fuel') && $has('office', 'print', 'station') ? 'office' : ($has('taxi', 'fuel') ? 'taxifuel' : 'officesupplies'),
            'promo' => $has('public relations') || str_starts_with($l, 'pr ') || $l === 'pr' ? 'pr' : 'promo',
            'discounts' => $has('grab') ? 'grabdisc' : ($has('owner') ? 'ownerdisc' : 'discounts'),
            default => $key,
        };
        return isset($exp[$k]) ? $k : $key;
    }

    private static function hasNumbers(array $row, int $days): bool
    {
        for ($d = 1; $d <= $days; $d++) if (is_float($row[$d + 1] ?? null) && abs($row[$d + 1]) >= 0.005) return true;
        return false;
    }

    private static function xml(\ZipArchive $zip, string $name): ?\SimpleXMLElement
    {
        $s = $zip->getFromName($name);
        if ($s === false) return null;
        $x = simplexml_load_string($s, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        return $x === false ? null : $x;
    }

    private static function sharedStrings(\ZipArchive $zip): array
    {
        $x = self::xml($zip, 'xl/sharedStrings.xml');
        if (! $x) return [];
        $out = [];
        foreach ($x->si as $si) {
            if (isset($si->t)) { $out[] = (string) $si->t; continue; }
            $t = '';
            foreach ($si->r as $r) $t .= (string) $r->t;
            $out[] = $t;
        }
        return $out;
    }

    /** @return array<int, array<int, string|float>>|null rows => [column number => value], columns A..AG only */
    private static function cells(\ZipArchive $zip, string $name, array $strings): ?array
    {
        $x = self::xml($zip, $name);
        if (! $x || ! isset($x->sheetData)) return null;
        $rows = [];
        foreach ($x->sheetData->row as $row) {
            $r = (int) $row['r'];
            foreach ($row->c as $c) {
                if (! preg_match('/^([A-Z]+)(\d+)$/', (string) $c['r'], $m)) continue;
                $col = self::colNum($m[1]);
                if ($col > 33) continue;
                $t = (string) $c['t'];
                if ($t === 'inlineStr') { $rows[$r][$col] = (string) ($c->is->t ?? ''); continue; }
                if (! isset($c->v)) continue;
                $v = (string) $c->v;
                if ($t === 's') $rows[$r][$col] = $strings[(int) $v] ?? '';
                elseif ($t === 'str') $rows[$r][$col] = $v;
                elseif ($t === '' || $t === 'n') { if (is_numeric($v)) $rows[$r][$col] = (float) $v; }
            }
        }
        ksort($rows);
        return $rows;
    }

    private static function colNum(string $letters): int
    {
        $n = 0;
        foreach (str_split($letters) as $ch) $n = $n * 26 + (ord($ch) - 64);
        return $n;
    }

    /* ---------------- compare with the books ---------------- */

    /** What the books hold for a night, in the same shape as a parsed sheet night. */
    public static function snapshot(Night $n): array
    {
        $inc = [];
        foreach ($n->sales as $s) if ((float) $s->amount != 0.0) $inc[$s->category] = round((float) $s->amount, 2);
        $exp = [];
        foreach ($n->expenses as $e) if ((float) $e->amount != 0.0) $exp[$e->category] = round(($exp[$e->category] ?? 0) + (float) $e->amount, 2);
        $cash = [];
        foreach (['qr', 'card', 'banked', 'grab'] as $k) if ((float) $n->{$k} != 0.0) $cash[$k] = round((float) $n->{$k}, 2);
        ksort($inc); ksort($exp); ksort($cash);
        return ['inc' => $inc, 'exp' => $exp, 'cash' => $cash];
    }

    private static function norm(array $r): array
    {
        $inc = config('books.income'); $exp = config('books.expenses');
        $o = ['inc' => [], 'exp' => [], 'cash' => []];
        foreach (($r['inc'] ?? []) as $k => $v) if (isset($inc[$k]) && (float) $v != 0.0) $o['inc'][$k] = round((float) $v, 2);
        foreach (($r['exp'] ?? []) as $k => $v) if (isset($exp[$k]) && (float) $v != 0.0) $o['exp'][$k] = round((float) $v, 2);
        foreach (($r['cash'] ?? []) as $k => $v) if (in_array($k, ['qr', 'card', 'banked', 'grab'], true) && (float) $v != 0.0) $o['cash'][$k] = round(abs((float) $v), 2);
        foreach ($o as &$part) ksort($part);
        return $o;
    }

    private static function label(string $sec, string $k): string
    {
        if ($sec === 'cash') return ['qr' => 'QR / PromptPay', 'card' => 'Card', 'banked' => 'Banked', 'grab' => 'Grab'][$k] ?? $k;
        return config($sec === 'inc' ? "books.income.$k.en" : "books.expenses.$k.en") ?? $k;
    }

    /** Lines that differ between the books ($a) and the sheet ($b). */
    private static function changes(array $a, array $b): array
    {
        $out = [];
        foreach (['inc', 'exp', 'cash'] as $sec) {
            foreach (array_unique(array_merge(array_keys($a[$sec]), array_keys($b[$sec]))) as $k) {
                $x = $a[$sec][$k] ?? 0.0; $y = $b[$sec][$k] ?? 0.0;
                if (abs($x - $y) >= 0.005) $out[] = ['what' => self::label($sec, $k), 'from' => $x, 'to' => $y];
            }
        }
        return $out;
    }

    /**
     * Classify every night in the sheet:
     *   new      – not in the books yet (added)
     *   same     – already in the books with the same figures (duplicate, skipped)
     *   update   – came from an earlier import and the sheet now has different figures (updated)
     *   conflict – entered in the app by staff and the sheet differs (kept unless the owner ticks it)
     */
    public static function compare(array $nights): array
    {
        $dates = array_keys($nights);
        $have = $dates ? Night::with(['sales', 'expenses'])->whereIn('date', $dates)->get()->keyBy(fn ($n) => $n->dateString()) : collect();
        $rows = [];
        foreach ($nights as $date => $r) {
            $sheet = self::norm($r);
            $sheetSales = array_sum($sheet['inc']); $sheetExp = array_sum($sheet['exp']);
            $row = ['date' => $date, 'sales' => $sheetSales, 'expenses' => $sheetExp, 'appSales' => null, 'appExpenses' => null, 'by' => null, 'changes' => []];
            $n = $have->get($date);
            if (! $n) { $row['action'] = 'new'; $rows[] = $row; continue; }
            $snap = self::snapshot($n);
            $row['appSales'] = array_sum($snap['inc']); $row['appExpenses'] = array_sum($snap['exp']); $row['by'] = $n->entered_by;
            $row['changes'] = self::changes($snap, $sheet);
            $row['action'] = ! $row['changes'] ? 'same' : ($n->entered_by === self::SOURCE ? 'update' : 'conflict');
            $rows[] = $row;
        }
        $count = fn ($a) => count(array_filter($rows, fn ($r) => $r['action'] === $a));
        return ['rows' => $rows, 'counts' => ['new' => $count('new'), 'update' => $count('update'), 'same' => $count('same'), 'conflict' => $count('conflict')]];
    }

    /**
     * Write the chosen nights. New nights and changed imported nights are applied unless left out of $dates;
     * nights entered in the app are only replaced when listed in $dates.
     *
     * @param  string[]|null  $dates  dates the owner ticked; null = the defaults (new + update)
     */
    public static function apply(array $nights, ?array $dates, string $who): array
    {
        $plan = self::compare($nights)['rows'];
        $pick = $dates === null ? null : array_flip($dates);
        $added = $updated = $replaced = 0;
        DB::transaction(function () use ($plan, $nights, $pick, $who, &$added, &$updated, &$replaced) {
            foreach ($plan as $row) {
                $date = $row['date']; $a = $row['action'];
                if ($a === 'same') continue;
                $chosen = $pick === null ? in_array($a, ['new', 'update'], true) : isset($pick[$date]);
                if (! $chosen) continue;
                $sheet = self::norm($nights[$date]);
                if ($a === 'new') {
                    $n = Night::create(['date' => $date, 'status' => 'approved', 'entered_by' => self::SOURCE, 'approved_by' => self::SOURCE, 'approved_at' => now()]);
                    $added++;
                } else {
                    $n = Night::with(['sales', 'expenses'])->whereDate('date', $date)->lockForUpdate()->first();
                    if (! $n) continue;
                    $a === 'update' ? $updated++ : $replaced++;
                }
                self::write($n, $sheet, $who);
            }
            if ($added || $updated || $replaced) {
                $parts = array_filter([$added ? "$added added" : '', $updated ? "$updated updated" : '', $replaced ? "$replaced replaced" : '']);
                Activity::log($who, 'imported the spreadsheet: '.implode(', ', $parts));
            }
        });
        return ['added' => $added, 'updated' => $updated, 'replaced' => $replaced];
    }

    /** Make the night hold exactly the sheet's figures. Expense lines with a receipt photo are kept and counted. */
    private static function write(Night $n, array $sheet, string $who): void
    {
        $n->fill([
            'qr' => $sheet['cash']['qr'] ?? null, 'card' => $sheet['cash']['card'] ?? null,
            'grab' => $sheet['cash']['grab'] ?? null, 'banked' => $sheet['cash']['banked'] ?? null,
        ]);
        if (in_array($n->status, ['draft', 'submitted'], true)) {
            $n->status = 'approved'; $n->approved_by = $who; $n->approved_at = now();
        }
        $n->save();

        $n->sales()->delete();
        foreach ($sheet['inc'] as $k => $v) $n->sales()->create(['category' => $k, 'amount' => $v]);

        $kept = [];
        foreach ($n->expenses()->get() as $e) {
            if ($e->receipt_path) { $kept[$e->category] = ($kept[$e->category] ?? 0) + (float) $e->amount; continue; }
            $e->delete();
        }
        $i = (int) $n->expenses()->max('sort') + 1;
        foreach ($sheet['exp'] as $k => $v) {
            $rest = round($v - ($kept[$k] ?? 0), 2);
            if (abs($rest) < 0.005) continue;
            $n->expenses()->create(['uid' => Str::lower(Str::random(10)), 'category' => $k, 'amount' => $rest, 'paid_from' => 'till', 'needs_receipt' => false, 'note' => 'From spreadsheet', 'sort' => $i++]);
        }
    }
}

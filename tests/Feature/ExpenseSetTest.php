<?php

namespace Tests\Feature;

use App\Support\SpreadsheetImport;
use Tests\TestCase;

class ExpenseSetTest extends TestCase
{
    private function detailed(): array
    {
        putenv('BOOKS_EXPENSE_SET=detailed'); $_ENV['BOOKS_EXPENSE_SET'] = $_SERVER['BOOKS_EXPENSE_SET'] = 'detailed';
        try { $c = require config_path('books.php'); } finally {
            putenv('BOOKS_EXPENSE_SET'); unset($_ENV['BOOKS_EXPENSE_SET'], $_SERVER['BOOKS_EXPENSE_SET']);
        }
        return $c;
    }

    public function test_standard_set_is_unchanged(): void
    {
        $e = config('books.expenses');
        $this->assertSame('Electricity & water', $e['utilities']['en']);
        $this->assertSame('Discounts', $e['discounts']['en']);
        $this->assertArrayNotHasKey('gas', $e);
        // Repairs and Cleaning are split on every bar (Ron asked for it on Coqtales too).
        $this->assertTrue($e['maint']['legacy']);
        $this->assertSame('Repairs', $e['repairs']['en']);
        $this->assertSame('Cleaning', $e['cleaning']['en']);
    }

    public function test_detailed_set_splits_lines_and_keeps_old_ones_for_past_nights(): void
    {
        $e = $this->detailed()['expenses'];
        $keys = array_keys($e);
        foreach (['electricity', 'water', 'gas', 'repairs', 'cleaning', 'officesupplies', 'taxifuel', 'pr', 'grabdisc', 'ownerdisc'] as $k) $this->assertArrayHasKey($k, $e);
        $this->assertSame('Diners discounts', $e['discounts']['en']);
        $this->assertSame('Taxi and fuel', $e['taxifuel']['en']);
        foreach (['utilities', 'maint', 'office'] as $k) $this->assertTrue($e[$k]['legacy']);
        // New lines sit next to the line they came from.
        $this->assertSame(['utilities', 'electricity', 'water', 'gas'], array_slice($keys, array_search('utilities', $keys), 4));
    }

    public function test_mfd_has_a_paid_by_option_for_each_owner(): void
    {
        $c = $this->detailed();
        $this->assertSame(['till', 'bank', 'owner', 'owner_ron', 'owner_lonnie'], array_keys($c['paid_from']));
        $this->assertSame('Paid by Ron', $c['paid_from']['owner_ron']['en']);
        $this->assertSame('Lonnie', $c['paid_from']['owner_lonnie']['who']);
        $this->assertTrue($c['paid_from']['owner']['legacy']);
        // Coqtales keeps the single owner option.
        $this->assertSame(['till', 'bank', 'owner'], array_keys(config('books.paid_from')));
    }

    public function test_mfd_has_staff_commissions_income_matching_the_expense(): void
    {
        $c = $this->detailed();
        $this->assertSame(['food', 'bar', 'staffcomm', 'staff', 'away', 'rooms', 'other'], array_keys($c['income']));
        $this->assertSame('Staff commissions', $c['income']['staffcomm']['en']);
        $this->assertTrue($c['income']['staff']['legacy']);
        $this->assertSame('staffcomm', $c['commission_from']);
        $this->assertSame(1.0, $c['commission_rate']);
        $this->assertSame(60, $c['drink_price']);
        // Coqtales (standard) keeps staff drink sales with 37.5% commission.
        $this->assertSame('staff', config('books.commission_from'));
        $this->assertArrayNotHasKey('staffcomm', config('books.income'));
        $this->assertEqualsWithDelta(0.375, config('books.commission_rate'), 1e-9);
    }

    public function test_import_puts_spreadsheet_lines_on_the_detailed_lines(): void
    {
        $this->assertSame('cleaning', SpreadsheetImport::refine('maint', 'cleaning'), 'cleaning has its own line on every bar');
        config(['books.expenses' => $this->detailed()['expenses']]);
        $this->assertSame('water', SpreadsheetImport::refine('utilities', 'water'));
        $this->assertSame('electricity', SpreadsheetImport::refine('utilities', 'electricity'));
        $this->assertSame('utilities', SpreadsheetImport::refine('utilities', 'electricity & water'));
        $this->assertSame('cleaning', SpreadsheetImport::refine('maint', 'rubbish'));
        $this->assertSame('repairs', SpreadsheetImport::refine('maint', 'maintenance'));
        $this->assertSame('taxifuel', SpreadsheetImport::refine('office', 'fuel'));
        $this->assertSame('officesupplies', SpreadsheetImport::refine('office', 'printing'));
        $this->assertSame('grabdisc', SpreadsheetImport::refine('discounts', 'grab discounts'));
        $this->assertSame('ownerdisc', SpreadsheetImport::refine('discounts', 'owners discount'));
        $this->assertSame('discounts', SpreadsheetImport::refine('discounts', 'discounts'));
        $this->assertSame('pr', SpreadsheetImport::refine('promo', 'public relations'));
    }
}

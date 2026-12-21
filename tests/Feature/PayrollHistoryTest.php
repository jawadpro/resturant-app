<?php

namespace Tests\Feature;

use App\Http\Controllers\PayrollController;
use App\Models\PayrollPeriod;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $username): User
    {
        return User::create(['name' => ucfirst($username), 'username' => $username, 'role' => $role, 'password' => 'secret-pass-1', 'active' => true]);
    }

    private function periods(): array
    {
        Setting::put('installed', '1');
        $old = PayrollController::startPeriod(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-15'));
        $old->lines()->create(['name' => 'Noi', 'position' => 'Cashier', 'monthly' => 12000, 'absent_days' => 1, 'advance' => 500]);
        $old->update(['status' => 'approved', 'approved_by' => 'Ron', 'approved_at' => '2026-11-16 03:00:00']);
        $new = PayrollController::startPeriod(CarbonImmutable::parse('2026-11-16'), CarbonImmutable::parse('2026-11-30'));
        $new->lines()->create(['name' => 'Noi', 'position' => 'Cashier', 'monthly' => 12000]);
        return [$old, $new];
    }

    public function test_owner_lists_and_opens_past_pay_periods(): void
    {
        [$old, $new] = $this->periods();
        $q = $this->user('owner', 'ron2');
        $this->actingAs($q)->getJson('/api/payroll/periods')->assertOk()
            ->assertJsonPath('periods.0.id', $new->id)->assertJsonPath('periods.1.id', $old->id)
            ->assertJsonPath('periods.1.status', 'approved')->assertJsonPath('periods.1.staff', 1);
        $this->actingAs($q)->getJson("/api/payroll/periods/{$old->id}")->assertOk()
            ->assertJsonPath('payroll.period', '1–15 Nov 2026')->assertJsonPath('payroll.end', '2026-11-15')
            ->assertJsonPath('payroll.approvedBy', 'Ron')->assertJsonPath('payroll.approvedAt', '2026-11-16 10:00')
            ->assertJsonPath('payroll.rows.0.n', 'Noi')->assertJsonPath('payroll.rows.0.abs', 1)->assertJsonPath('payroll.rows.0.adv', 500);
    }

    public function test_staff_cannot_see_payroll_history(): void
    {
        [$old] = $this->periods();
        $staff = $this->user('staff', 'donut');
        $this->actingAs($staff)->getJson('/api/payroll/periods')->assertForbidden();
        $this->actingAs($staff)->getJson("/api/payroll/periods/{$old->id}")->assertForbidden();
    }

    public function test_approved_payroll_counts_as_salaries_in_income_and_expenditure(): void
    {
        $this->periods();
        $ron = $this->user('owner', 'ron');
        // Gross for 1–15 Nov: half of 12,000 less one day (12,000 × 12 / 365), less the 500 advance it takes back
        // (advances count as salaries when they are paid). The draft period is not counted yet.
        $gross = round(6000 - 12000 * 12 / 365 - 500, 2);
        $this->actingAs($ron)->getJson('/api/bootstrap')->assertOk()
            ->assertJsonCount(1, 'payCosts')->assertJsonPath('payCosts.0.end', '2026-11-15')->assertJsonPath('payCosts.0.cost', $gross);
        $csv = $this->actingAs($ron)->get('/reports/pl.csv?from=2026-01-01&to=2026-11-30')->assertOk()->streamedContent();
        $this->assertStringContainsString('"Salaries (incl. approved payroll and advances)"', $csv);
        $this->assertStringContainsString(number_format($gross, 2, '.', ''), $csv);
        $this->assertStringContainsString('Running profit', $csv);
        $this->assertStringContainsString('Total', $csv);
        $x = $this->actingAs($ron)->get('/reports/pl.xlsx?from=2026-01-01&to=2026-11-30')->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $f = tempnam(sys_get_temp_dir(), 't'); file_put_contents($f, $x->getContent());
        $z = new \ZipArchive(); $this->assertTrue($z->open($f) === true);
        $sheet = $z->getFromName('xl/worksheets/sheet1.xml'); $z->close(); @unlink($f);
        $this->assertStringContainsString('Income and expenditure report', $sheet);
        $this->assertStringContainsString('Salaries (incl. approved payroll and advances)', $sheet);
        // Managers and cashiers do daily input only: no salaries or payroll.
        $q = $this->user('manager', 'q');
        $this->actingAs($q)->getJson('/api/bootstrap')->assertOk()->assertJsonMissingPath('payCosts')->assertJsonMissingPath('payroll');
        $this->actingAs($q)->getJson('/api/payroll/periods')->assertForbidden();
        $this->actingAs($q)->patchJson('/api/payroll/lines/1', ['abs' => 0])->assertForbidden();
        $this->actingAs($q)->get('/reports/pl.xlsx')->assertForbidden();
        $this->actingAs($this->user('staff', 'donut'))->getJson('/api/bootstrap')->assertOk()->assertJsonMissingPath('payCosts');
    }

    public function test_bonus_is_added_to_gross_pay_and_payroll_cost(): void
    {
        [$old, $new] = $this->periods();
        $ron = $this->user('owner', 'ron');
        $line = $new->lines()->first();
        $this->actingAs($ron)->patchJson("/api/payroll/lines/{$line->id}", ['field' => 'bonus', 'value' => 1500])->assertOk();
        $this->assertEqualsWithDelta(1500, $line->fresh()->bonus, 0.001);
        // 6,000 half-month + 1,500 bonus.
        $this->assertEqualsWithDelta(7500, \App\Support\Books::pay($line->fresh()->toApp())['gross'], 0.001);
        $this->actingAs($ron)->getJson('/api/bootstrap')->assertJsonPath('payroll.rows.0.bonus', 1500);
        $csv = $this->actingAs($ron)->get('/reports/payroll.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('"Bonus or other payments"', $csv);
        $this->assertStringContainsString(',1500.00,7500.00,', $csv);
        $this->actingAs($ron)->postJson('/api/payroll/approve')->assertOk();
        \App\Support\Books::forgetPayrollCosts();
        $this->actingAs($ron)->getJson('/api/bootstrap')->assertJsonPath('payCosts.1.cost', 7500);
    }

    public function test_advance_counts_as_salary_when_paid_and_is_not_counted_twice(): void
    {
        Setting::put('installed', '1');
        \App\Support\Books::forgetPayrollCosts();
        $ron = $this->user('owner', 'ron');
        // Noi takes a 2,000 advance from the till on 5 Nov; the night is approved.
        $this->actingAs($ron)->putJson('/api/nights/2026-11-05', ['inc' => ['bar' => 10000], 'float' => 0, 'counted' => 8000,
            'exp' => [['id' => 'a1', 'cat' => 'advance', 'amt' => 2000, 'paid' => 'till']]])->assertOk();
        $this->actingAs($ron)->postJson('/api/nights/2026-11-05/submit')->assertOk();
        $this->actingAs($ron)->postJson('/api/nights/2026-11-05/approve')->assertOk();
        $this->assertEqualsWithDelta(2000, \App\Support\Books::month('2026-11')['exp']['salaries'], 0.001);
        // Payday: half of 12,000 = 6,000 gross, the 2,000 advance is taken back.
        $p = PayrollController::startPeriod(CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-15'));
        $p->lines()->create(['name' => 'Noi', 'position' => 'Cashier', 'monthly' => 12000, 'advance' => 2000]);
        $p->update(['status' => 'approved', 'approved_by' => 'Ron', 'approved_at' => '2026-11-16 03:00:00']);
        \App\Support\Books::forgetPayrollCosts();
        $m = \App\Support\Books::month('2026-11');
        $this->assertEqualsWithDelta(6000, $m['exp']['salaries'], 0.001);  // 2,000 + 4,000, not 8,000
        $this->assertEqualsWithDelta(6000, $m['pl'], 0.001);
    }

    public function test_payslip_comments_and_message_to_all_staff(): void
    {
        [$old, $new] = $this->periods();
        $ron = $this->user('owner', 'ron');
        $line = $new->lines()->first();
        $this->actingAs($ron)->patchJson('/api/payroll/message', ['message' => 'Merry Christmas everyone!'])->assertOk();
        $this->actingAs($ron)->patchJson("/api/payroll/lines/{$line->id}", ['field' => 'note', 'value' => 'Thanks for the extra shifts'])->assertOk();
        $this->actingAs($ron)->getJson('/api/bootstrap')
            ->assertJsonPath('payroll.message', 'Merry Christmas everyone!')
            ->assertJsonPath('payroll.rows.0.note', 'Thanks for the extra shifts');
        // Still allowed after approval (comments only), and shown in the payroll report.
        $this->actingAs($ron)->postJson('/api/payroll/approve')->assertOk();
        $this->actingAs($ron)->patchJson("/api/payroll/lines/{$line->id}", ['field' => 'note', 'value' => 'Thanks again'])->assertOk();
        $this->actingAs($ron)->patchJson("/api/payroll/lines/{$line->id}", ['field' => 'fine', 'value' => 100])->assertStatus(409);
        $csv = $this->actingAs($ron)->get('/reports/payroll.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('"Payslip comment"', $csv);
        $this->assertStringContainsString('"Thanks again"', $csv);
        $this->assertStringContainsString('"Message to all staff","Merry Christmas everyone!"', $csv);
        // Managers and staff can't write them.
        $this->actingAs($this->user('manager', 'q'))->patchJson('/api/payroll/message', ['message' => 'x'])->assertForbidden();
    }

    public function test_owner_can_reopen_an_approved_pay_period_and_approve_it_again(): void
    {
        [$old, $new] = $this->periods();   // old: 1–15 Nov, approved; new: current draft
        $ron = $this->user('owner', 'ron');
        \App\Support\Books::forgetPayrollCosts();
        $this->assertCount(1, \App\Support\Books::payrollCosts());
        // Managers can't reopen.
        $this->actingAs($this->user('manager', 'q'))->postJson("/api/payroll/periods/{$old->id}/reopen")->assertForbidden();
        // Reopen the past period: it stops counting and can be corrected.
        $this->actingAs($ron)->postJson("/api/payroll/periods/{$old->id}/reopen")->assertOk()->assertJsonPath('payroll.status', 'draft');
        \App\Support\Books::forgetPayrollCosts();
        $this->assertCount(0, \App\Support\Books::payrollCosts());
        $line = $old->lines()->first();
        $this->actingAs($ron)->patchJson("/api/payroll/lines/{$line->id}", ['field' => 'fine', 'value' => 200])->assertOk();
        $this->assertEqualsWithDelta(200, $line->fresh()->late_fine, 0.001);
        // Approve it again; the current period is untouched.
        $this->actingAs($ron)->postJson('/api/payroll/approve', ['period' => $old->id])->assertOk()->assertJsonPath('payroll.status', 'approved');
        $this->assertSame('draft', $new->fresh()->status);
        \App\Support\Books::forgetPayrollCosts();
        $this->assertCount(1, \App\Support\Books::payrollCosts());
        // Approved again: locked.
        $this->actingAs($ron)->patchJson("/api/payroll/lines/{$line->id}", ['field' => 'fine', 'value' => 0])->assertStatus(409);
        // Reopening a draft is refused.
        $this->actingAs($ron)->postJson("/api/payroll/periods/{$new->id}/reopen")->assertStatus(409);
    }
}

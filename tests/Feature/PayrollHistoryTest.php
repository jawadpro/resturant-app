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

    public function test_managers_list_and_open_past_pay_periods(): void
    {
        [$old, $new] = $this->periods();
        $q = $this->user('manager', 'q');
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
}

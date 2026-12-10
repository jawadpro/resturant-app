<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\Books;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FloatTopupTest extends TestCase
{
    use RefreshDatabase;

    public function test_cash_added_raises_expected_till_but_not_sales(): void
    {
        Setting::put('installed', '1');
        config(['books.float_topup' => true]);
        $staff = User::create(['name' => 'Donut', 'username' => 'donut', 'role' => 'staff', 'password' => 'secret-pass-1', 'active' => true]);
        $owner = User::create(['name' => 'Ron', 'username' => 'ron', 'role' => 'owner', 'password' => 'secret-pass-1', 'active' => true]);
        $today = Books::today();

        $this->actingAs($staff)->getJson('/api/bootstrap')->assertJsonPath('config.topup', true);
        // Float 4,500 + 500 added + 3,000 cash sales = 8,000 should be in the till.
        $this->actingAs($staff)->putJson("/api/nights/{$today}", [
            'inc' => ['bar' => 3000], 'float' => 4500, 'topup' => 500, 'topupNote' => 'Ron, short on 3 Dec', 'counted' => 8000,
        ])->assertOk()->assertJsonPath('night.topup', 500)->assertJsonPath('night.topupNote', 'Ron, short on 3 Dec');

        $night = \App\Models\Night::with(['sales', 'expenses'])->whereDate('date', $today)->first();
        $c = Books::calc($night);
        $this->assertEqualsWithDelta(8000, $c['expected'], 0.001);
        $this->assertEqualsWithDelta(0, $c['variance'], 0.001);
        $this->assertEqualsWithDelta(3000, $c['sales'], 0.001);
        $this->assertEqualsWithDelta(3000, $c['net'], 0.001);

        $this->actingAs($staff)->postJson("/api/nights/{$today}/submit")->assertOk();
        $cash = $this->actingAs($owner)->get("/reports/cash.csv?from={$today}&to={$today}")->assertOk()->streamedContent();
        $this->assertStringContainsString('Cash added', $cash);
        $this->assertStringContainsString('Ron, short on 3 Dec', $cash);
    }

    public function test_opening_float_carries_over_from_last_night(): void
    {
        Setting::put('installed', '1');
        config(['books.cash_working' => true]);
        $owner = User::create(['name' => 'Ron', 'username' => 'ron', 'role' => 'owner', 'password' => 'secret-pass-1', 'active' => true]);
        $today = Books::today();
        $y = \Carbon\Carbon::parse($today)->subDay()->toDateString();
        // Ron's example: float 20,000, sales 30,000 (Grab 5,600, card 2,600, QR 1,500), 6,300 paid out in cash.
        $this->actingAs($owner)->putJson("/api/nights/{$y}", ['inc' => ['food' => 30000], 'grab' => 5600, 'card' => 2600, 'qr' => 1500, 'float' => 20000,
            'exp' => [['id' => 'x1', 'cat' => 'ice', 'amt' => 6300, 'paid' => 'till']]])->assertOk();
        // Not counted: tonight starts from what should have been in the till, 20,000 + 20,300 - 6,300.
        $this->actingAs($owner)->getJson('/api/bootstrap')->assertJsonPath('lastCount', 34000);
        // Coqtales (setting off) keeps the old rule: only a cash count carries over.
        config(['books.cash_working' => false]);
        $this->actingAs($owner)->getJson('/api/bootstrap')->assertJsonPath('lastCount', null)->assertJsonPath('config.cashWorking', false);
        config(['books.cash_working' => true]);
        // Counted: tonight starts from the count.
        $this->actingAs($owner)->putJson("/api/nights/{$y}", ['inc' => ['food' => 30000], 'grab' => 5600, 'card' => 2600, 'qr' => 1500, 'float' => 20000, 'counted' => 33950,
            'exp' => [['id' => 'x1', 'cat' => 'ice', 'amt' => 6300, 'paid' => 'till']]])->assertOk();
        $this->actingAs($owner)->getJson('/api/bootstrap')->assertJsonPath('lastCount', 33950);
    }
}

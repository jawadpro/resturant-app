<?php

namespace Tests\Feature;

use App\Models\Night;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Each night's closing cash carries forward to the next night, whether or not the cash was counted. */
class CarryForwardTest extends TestCase
{
    use RefreshDatabase;

    private function ron(): User
    {
        Setting::put('installed', '1');
        return User::create(['name' => 'Ron', 'username' => 'ron', 'role' => 'owner', 'password' => 'secret-pass-1', 'active' => true]);
    }

    private function night(User $u, string $date, array $data)
    {
        return $this->actingAs($u)->putJson("/api/nights/{$date}", $data + ['inc' => []])->assertOk();
    }

    public function test_closing_cash_carries_forward_even_when_not_counted(): void
    {
        $ron = $this->ron();
        // 20th: counted 22,000 (after a 30,000 bank deposit).
        $this->night($ron, '2026-12-20', ['inc' => ['bar' => 10000], 'float' => 50000, 'banked' => 30000, 'counted' => 22000,
            'exp' => [['id' => 'a', 'cat' => 'alcohol', 'amt' => 8000, 'paid' => 'till']]]);
        // 21st: no bank deposit, not counted. Closing = 22,000 + 9,000 - 20,000 = 11,000.
        $this->night($ron, '2026-12-21', ['inc' => ['bar' => 9000],
            'exp' => [['id' => 'b', 'cat' => 'alcohol', 'amt' => 20000, 'paid' => 'till']]])->assertJsonPath('night.float', 22000);
        // 22nd starts from the 21st's closing balance, not from the 20th's count.
        $this->night($ron, '2026-12-22', ['inc' => ['bar' => 10000], 'float' => 1])->assertJsonPath('night.float', 11000);
    }

    public function test_a_change_on_an_earlier_night_flows_to_the_following_nights(): void
    {
        $ron = $this->ron();
        $this->night($ron, '2026-12-20', ['inc' => ['bar' => 10000], 'float' => 50000, 'banked' => 30000, 'counted' => 22000,
            'exp' => [['id' => 'a', 'cat' => 'alcohol', 'amt' => 8000, 'paid' => 'till']]]);
        $this->night($ron, '2026-12-21', ['inc' => ['bar' => 9000], 'banked' => 10000,
            'exp' => [['id' => 'b', 'cat' => 'alcohol', 'amt' => 20000, 'paid' => 'till']]]);
        $this->night($ron, '2026-12-22', ['inc' => ['bar' => 10000]]);
        $this->night($ron, '2026-12-23', ['inc' => ['bar' => 5000]]);
        $this->assertEqualsWithDelta(1000, Night::whereDate('date', '2026-12-22')->value('opening_float'), 0.001);
        // Correct the 21st (no bank deposit): the 22nd and 23rd follow.
        $this->night($ron, '2026-12-21', ['inc' => ['bar' => 9000], 'banked' => 0,
            'exp' => [['id' => 'b', 'cat' => 'alcohol', 'amt' => 20000, 'paid' => 'till']]]);
        $this->assertEqualsWithDelta(11000, Night::whereDate('date', '2026-12-22')->value('opening_float'), 0.001);
        $this->assertEqualsWithDelta(21000, Night::whereDate('date', '2026-12-23')->value('opening_float'), 0.001);
        // Bootstrap tells the app tonight's opening float from the last night's closing balance.
        $this->actingAs($ron)->getJson('/api/bootstrap')->assertOk();
    }

    public function test_a_correction_also_flows_through_approved_nights(): void
    {
        $ron = $this->ron();
        $this->night($ron, '2026-12-21', ['inc' => ['bar' => 9000], 'float' => 22000]);
        $this->night($ron, '2026-12-22', ['inc' => ['bar' => 1000]]);
        $this->night($ron, '2026-12-23', ['inc' => ['bar' => 2000]]);
        Night::whereDate('date', '2026-12-23')->update(['status' => 'approved']);
        $this->assertEqualsWithDelta(32000, Night::whereDate('date', '2026-12-23')->value('opening_float'), 0.001);
        // The 22nd is corrected: the approved 23rd follows.
        $this->night($ron, '2026-12-22', ['inc' => ['bar' => 4000]]);
        $this->assertEqualsWithDelta(35000, Night::whereDate('date', '2026-12-23')->value('opening_float'), 0.001);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\Books;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_ie_report_lists_expenses_a_to_z_with_other_costs_last(): void
    {
        Setting::put('installed', '1');
        $owner = User::create(['name' => 'Ron', 'username' => 'ron', 'role' => 'owner', 'password' => 'secret-pass-1', 'active' => true]);
        $today = Books::today();
        $line = fn ($id, $cat) => ['id' => $id, 'cat' => $cat, 'amt' => 100, 'paid' => array_key_first(config('books.paid_from'))];
        $this->actingAs($owner)->putJson("/api/nights/{$today}", ['inc' => ['bar' => 5000], 'float' => 0, 'counted' => 4600,
            'exp' => [$line('a', 'rent'), $line('b', 'othercost'), $line('c', 'ice'), $line('d', 'alcohol')]])->assertOk();
        $this->actingAs($owner)->postJson("/api/nights/{$today}/submit")->assertOk();
        $this->actingAs($owner)->postJson("/api/nights/{$today}/approve")->assertOk();

        $csv = $this->actingAs($owner)->get("/reports/pl.csv?from={$today}&to={$today}")->assertOk()->streamedContent();
        $pos = array_map(fn ($l) => strpos($csv, "\n".(str_contains($l, " ") ? "\"$l\"" : $l).","), ['Alcohol & bar stock', 'Ice', 'Rent', 'Other costs']);
        $this->assertNotContains(false, $pos);
        $sorted = $pos; sort($sorted);
        $this->assertSame($sorted, $pos);
    }
}

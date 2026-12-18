<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerPaidTest extends TestCase
{
    use RefreshDatabase;

    public function test_paid_by_ron_is_saved(): void
    {
        \App\Models\Setting::put('installed', '1');
        config(['books.paid_from' => (function () { putenv('BOOKS_EXPENSE_SET=detailed'); $_ENV['BOOKS_EXPENSE_SET'] = $_SERVER['BOOKS_EXPENSE_SET'] = 'detailed'; try { return (require config_path('books.php'))['paid_from']; } finally { putenv('BOOKS_EXPENSE_SET'); unset($_ENV['BOOKS_EXPENSE_SET'], $_SERVER['BOOKS_EXPENSE_SET']); } })()]);
        $ron = \App\Models\User::create(['name' => 'Ron', 'username' => 'ron', 'role' => 'owner', 'password' => 'secret-pass-1', 'active' => true]);
        $d = \App\Support\Books::today();
        $this->actingAs($ron)->putJson("/api/nights/{$d}", ['inc' => ['bar' => 1000],
            'exp' => [['id' => 'a1', 'cat' => 'ice', 'amt' => 300, 'paid' => 'owner_ron'], ['id' => 'a2', 'cat' => 'rent', 'amt' => 200, 'paid' => 'owner_lonnie']]])
            ->assertOk()->assertJsonPath('night.exp.0.paid', 'owner_ron')->assertJsonPath('night.exp.1.paid', 'owner_lonnie');
        $this->assertSame(['owner_ron', 'owner_lonnie'], \App\Models\Expense::orderBy('sort')->pluck('paid_from')->all());
    }
}

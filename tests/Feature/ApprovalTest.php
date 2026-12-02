<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\Books;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('installed', '1');
    }

    private function user(string $role, string $username): User
    {
        return User::create(['name' => ucfirst($username), 'username' => $username, 'role' => $role, 'password' => 'secret-pass-1', 'active' => true]);
    }

    public function test_managers_submit_and_only_owners_approve(): void
    {
        $ron = $this->user('owner', 'ron'); $lonnie = $this->user('owner', 'lonnie'); $q = $this->user('manager', 'q');
        $today = Books::today();
        $this->actingAs($q)->putJson("/api/nights/{$today}", ['inc' => ['bar' => 2000], 'float' => 0, 'counted' => 2000])->assertOk();
        $this->actingAs($q)->postJson("/api/nights/{$today}/approve")->assertForbidden();
        $this->actingAs($q)->postJson("/api/nights/{$today}/submit")->assertOk()->assertJsonPath('night.status', 'submitted');
        $this->actingAs($q)->postJson("/api/nights/{$today}/approve")->assertForbidden();

        // Waiting nights are not in the income and expenditure yet.
        $this->assertEquals(0, Books::month(substr($today, 0, 7))['sales']);
        $this->actingAs($lonnie)->postJson("/api/nights/{$today}/approve")->assertOk();
        $this->assertEquals(2000, Books::month(substr($today, 0, 7))['sales']);

        // Staff and managers are told who approves: the owners.
        $this->actingAs($q)->getJson('/api/bootstrap')->assertOk()->assertJsonPath('config.manager', 'Ron or Lonnie');
    }

    public function test_cashier_submits_and_the_only_owner_approves(): void
    {
        $ron = $this->user('owner', 'ron'); $aum = $this->user('staff', 'aum');
        $today = Books::today();
        $this->actingAs($aum)->putJson("/api/nights/{$today}", ['inc' => ['bar' => 1500], 'float' => 0, 'counted' => 1500])->assertOk();
        $this->actingAs($aum)->postJson("/api/nights/{$today}/submit")->assertOk();
        $this->actingAs($aum)->postJson("/api/nights/{$today}/approve")->assertForbidden();
        $this->actingAs($aum)->getJson('/api/bootstrap')->assertOk()->assertJsonPath('config.manager', 'Ron');
        $this->actingAs($ron)->postJson("/api/nights/{$today}/approve")->assertOk();
    }
}

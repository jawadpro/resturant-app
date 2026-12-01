<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class LoginSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('installed', '1');
    }

    private function user(string $role = 'staff', string $username = 'donut', string $pw = 'coconut-street35'): User
    {
        return User::create(['name' => ucfirst($username), 'username' => $username, 'role' => $role, 'password' => $pw, 'active' => true]);
    }

    private function login(array $data, string $ip = '10.0.0.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/login', $data);
    }

    public function test_remember_me_sets_a_30_day_cookie_only_when_ticked(): void
    {
        $this->user();
        $r = $this->login(['username' => 'donut', 'password' => 'coconut-street35'])->assertOk();
        $this->assertNull(collect($r->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_')));
        Auth::logout();

        $r = $this->login(['username' => 'donut', 'password' => 'coconut-street35', 'remember' => true])->assertOk();
        $c = collect($r->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_'));
        $this->assertNotNull($c);
        $this->assertTrue($c->isHttpOnly());
        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), $c->getExpiresTime(), 120);
    }

    public function test_a_login_is_locked_after_ten_wrong_passwords_from_anywhere(): void
    {
        $this->user();
        for ($i = 0; $i < 10; $i++) {
            $this->login(['username' => 'donut', 'password' => 'wrong-guess-'.$i], '10.0.1.'.$i)->assertStatus(422);
        }
        // Even the right password from a new device waits 15 minutes.
        $this->login(['username' => 'donut', 'password' => 'coconut-street35'], '10.9.9.9')->assertStatus(429)->assertJsonPath('message', 'Too many wrong passwords. Try again in 15 minutes.');
        $this->assertDatabaseHas('activities', ['who' => 'Security', 'text' => 'locked Donut’s login for 15 minutes after 10 wrong passwords']);
        $this->travel(16)->minutes();
        $this->login(['username' => 'donut', 'password' => 'coconut-street35'], '10.9.9.9')->assertOk();
    }

    public function test_one_device_guessing_many_usernames_is_locked(): void
    {
        for ($i = 0; $i < 30; $i++) {
            if ($i && $i % 15 === 0) $this->travel(61)->seconds();   // stay under the per-minute limit, inside the 15-minute window
            $this->login(['username' => 'guess'.$i, 'password' => 'whatever-1234'], '10.6.6.6')->assertStatus(422);
        }
        $this->login(['username' => 'guess99', 'password' => 'whatever-1234'], '10.6.6.6')->assertStatus(429);
    }

    public function test_unknown_username_and_wrong_password_get_the_same_answer(): void
    {
        $this->user();
        $a = $this->login(['username' => 'nobody', 'password' => 'coconut-street35'])->assertStatus(422)->json('message');
        $b = $this->login(['username' => 'donut', 'password' => 'not-the-password'])->assertStatus(422)->json('message');
        $this->assertSame($a, $b);
    }

    public function test_password_reset_signs_the_person_out_on_other_devices(): void
    {
        $owner = $this->user('owner', 'ron', 'bamboo-harbor-orchid42');
        $staff = $this->user();
        $oldHash = $staff->password;
        $oldToken = $staff->getRememberToken();

        $this->actingAs($owner)->postJson("/api/users/{$staff->id}/reset")->assertOk();
        $staff->refresh();
        $this->assertNotSame($oldToken, $staff->getRememberToken());

        // A device still holding the old session is signed out.
        Auth::forgetGuards();
        $this->actingAs($staff)->withSession(['password_hash_web' => $oldHash])->putJson('/api/nights/'.\App\Support\Books::today(), ['inc' => []])->assertStatus(401);
    }

    public function test_changing_your_password_keeps_this_device_signed_in(): void
    {
        $u = $this->user();
        $this->actingAs($u)->postJson('/api/me/password', ['current' => 'coconut-street35', 'password' => 'short'])->assertStatus(422);
        $this->actingAs($u)->postJson('/api/me/password', ['current' => 'coconut-street35', 'password' => 'password12345'])->assertStatus(422);
        $this->actingAs($u)->postJson('/api/me/password', ['current' => 'coconut-street35', 'password' => 'donut-is-my-name'])->assertStatus(422);
        $this->actingAs($u)->postJson('/api/me/password', ['current' => 'coconut-street35', 'password' => 'river-lantern-gecko71'])->assertOk();
        $this->getJson('/api/bootstrap')->assertOk()->assertJsonPath('me.username', 'donut');
    }

    public function test_turning_a_login_off_stops_remember_me(): void
    {
        $owner = $this->user('owner', 'ron', 'bamboo-harbor-orchid42');
        $staff = $this->user();
        $token = $staff->getRememberToken();
        $this->actingAs($owner)->postJson("/api/users/{$staff->id}/toggle")->assertOk();
        $this->assertNotSame($token, $staff->refresh()->getRememberToken());
        $this->assertFalse($staff->active);
    }

    public function test_security_headers_are_sent(): void
    {
        $r = $this->get('/');
        $r->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Referrer-Policy', 'same-origin');
        $this->assertStringContainsString("frame-ancestors 'none'", $r->headers->get('Content-Security-Policy'));
        $this->getJson('/api/bootstrap')->assertHeader('Cache-Control', 'no-store, private');
    }
}

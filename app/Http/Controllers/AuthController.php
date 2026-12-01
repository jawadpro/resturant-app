<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /** "Remember me" keeps a device signed in for this many days. */
    public const REMEMBER_DAYS = 30;

    // Wrong passwords allowed before a pause: per username on one device, per username anywhere, per device.
    private const TRIES_PAIR = 5;        // then wait 1 minute
    private const TRIES_USER = 10;       // in 15 minutes, then that login is locked for 15 minutes
    private const TRIES_IP = 30;         // in 15 minutes, then that device/network is locked for 15 minutes
    private const LOCK_SECONDS = 900;

    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:40'],
            'password' => ['required', 'string', 'max:200'],
            'remember' => ['sometimes', 'boolean'],
        ]);
        $username = Str::lower(trim($data['username']));
        $pair = 'login:'.$username.'|'.$request->ip();
        $byUser = 'login-user:'.$username;
        $byIp = 'login-ip:'.$request->ip();

        foreach ([[$byUser, self::TRIES_USER], [$byIp, self::TRIES_IP], [$pair, self::TRIES_PAIR]] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return response()->json(['message' => 'Too many wrong passwords. Try again in '.self::wait(RateLimiter::availableIn($key)).'.'], 429);
            }
        }

        $user = User::where('username', $username)->first();
        // Check a password even when the username doesn't exist, so the reply takes the same time either way.
        $ok = Hash::check($data['password'], $user?->password ?? '$2y$12$3uaZwaCO8AY/6ylkL1SVseBv7JUGCzwRZTOMeTl.AAO9xWNJJ0pA2');
        if (! $user || ! $ok) {
            RateLimiter::hit($pair, 60);
            RateLimiter::hit($byIp, self::LOCK_SECONDS);
            if ($user) {
                RateLimiter::hit($byUser, self::LOCK_SECONDS);
                if (RateLimiter::attempts($byUser) === self::TRIES_USER) {
                    Activity::log('Security', "locked {$user->name}’s login for 15 minutes after ".self::TRIES_USER.' wrong passwords');
                }
            }
            return response()->json(['message' => 'That username and password don’t match.'], 422);
        }
        if (! $user->active) {
            return response()->json(['message' => 'This login is turned off. Ask the owner to turn it back on.'], 403);
        }

        RateLimiter::clear($pair);
        RateLimiter::clear($byUser);
        Auth::guard('web')->setRememberDuration(self::REMEMBER_DAYS * 24 * 60);
        Auth::login($user, (bool) ($data['remember'] ?? false));
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json(['ok' => true, 'csrf' => csrf_token()]);
    }

    public function logout(Request $request)
    {
        Auth::logout();   // also clears "remember me" on this device
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return response()->json(['ok' => true, 'csrf' => csrf_token()]);
    }

    public function changePassword(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'current' => ['required', 'string'],
            'password' => self::passwordRules($user->username),
        ], self::passwordMessages());
        if (! Hash::check($data['current'], $user->password)) {
            return response()->json(['message' => 'Your current password is not right.'], 422);
        }
        if (Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Choose a password you haven’t used just now.'], 422);
        }
        self::setPassword($user, $data['password']);
        // Keep this device signed in; every other device has to sign in again.
        $request->session()->put('password_hash_web', $user->getAuthPassword());
        Activity::log($user->name, 'changed their password');
        return response()->json(['ok' => true]);
    }

    /** New password, and sign the person out everywhere else ("remember me" included). */
    public static function setPassword(User $user, string $password): void
    {
        $user->password = $password;
        $user->setRememberToken(Str::random(60));
        $user->save();
    }

    /** Rules for any password a person chooses. */
    public static function passwordRules(?string $username = null): array
    {
        return ['required', 'string', 'min:10', 'max:200', function ($attr, $value, $fail) use ($username) {
            $v = Str::lower((string) $value);
            $plain = preg_replace('/[^a-z0-9]/', '', $v);
            $common = ['password', 'passw0rd', 'qwerty', 'letmein', 'welcome', 'admin', 'iloveyou', 'abc123', '123456', '1234567890', '1111111111', 'monkey', 'dragon', 'sunshine', 'football'];
            foreach ($common as $c) if (str_contains($plain, $c) && strlen($plain) - strlen($c) < 6) { $fail('That password is too easy to guess. Try three random words, e.g. mango-harbor-lotus.'); return; }
            if (count(array_unique(str_split($v))) < 5) { $fail('Use a mix of different letters and numbers.'); return; }
            if ($username && strlen($username) >= 3 && str_contains($v, Str::lower($username))) $fail('Don’t put your username in your password.');
        }];
    }

    public static function passwordMessages(): array
    {
        return ['password.min' => 'Passwords need at least 10 characters. Three short words work well, e.g. mango-harbor-lotus.'];
    }

    private static function wait(int $seconds): string
    {
        return $seconds < 60 ? "{$seconds} seconds" : (int) ceil($seconds / 60).' minutes';
    }
}

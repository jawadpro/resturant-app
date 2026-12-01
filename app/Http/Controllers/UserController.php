<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Owner only: create and manage logins. */
class UserController extends Controller
{
    public static function generatePassword(): string
    {
        // Three random words and two digits: easy to type on a phone, about 7 million combinations.
        $words = ['mango', 'lotus', 'sunset', 'bamboo', 'coral', 'orchid', 'pepper', 'island', 'harbor', 'jasmine', 'papaya', 'lagoon',
            'tiger', 'river', 'lantern', 'coconut', 'durian', 'temple', 'monsoon', 'gecko', 'basil', 'ginger', 'lime', 'pearl',
            'bridge', 'candle', 'falcon', 'meadow', 'rocket', 'violet', 'walnut', 'canyon', 'breeze', 'copper', 'maple', 'pebble',
            'sailor', 'summit', 'thunder', 'willow'];
        $w = fn () => $words[random_int(0, count($words) - 1)];
        return $w().'-'.$w().'-'.$w().random_int(10, 99);
    }

    private function list()
    {
        return User::orderByRaw("CASE role WHEN 'owner' THEN 0 WHEN 'manager' THEN 1 ELSE 2 END")->orderBy('name')->get()->map->toPublic()->values();
    }

    public function store(Request $request)
    {
        $request->merge(['username' => Str::lower(trim((string) $request->input('username')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'username' => ['required', 'string', 'regex:/^[a-z0-9._-]{1,20}$/', Rule::unique('users', 'username')],
            'role' => ['required', Rule::in(User::ROLES)],
            'password' => AuthController::passwordRules((string) $request->input('username')),
        ], AuthController::passwordMessages() + [
            'username.regex' => 'Usernames use 1–20 letters or numbers, no spaces.',
            'username.unique' => 'That username is taken. Try another.',
        ]);
        $u = User::create($data + ['active' => true]);
        Activity::log($request->user()->name, "added {$u->name} as ".$u->role);
        return response()->json(['user' => $u->toPublic(), 'users' => $this->list()]);
    }

    public function resetPassword(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 422, 'Change your own password from your account menu.');
        $pw = self::generatePassword();
        AuthController::setPassword($user, $pw);   // signs them out on every device
        Activity::log($request->user()->name, "reset {$user->name}’s password");
        return response()->json(['password' => $pw, 'user' => $user->toPublic()]);
    }

    public function toggle(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 422, 'You can’t turn off your own login.');
        if ($user->isOwner() && $user->active && User::where('role', 'owner')->where('active', true)->count() <= 1) {
            abort(422, 'There must always be at least one owner who can sign in.');
        }
        $user->active = ! $user->active;
        if (! $user->active) $user->setRememberToken(Str::random(60));   // "remember me" stops working at once
        $user->save();
        Activity::log($request->user()->name, ($user->active ? 'turned on ' : 'turned off ')."{$user->name}’s login");
        return response()->json(['users' => $this->list()]);
    }

    public function destroy(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 422, 'You can’t remove your own login.');
        if ($user->isOwner() && User::where('role', 'owner')->count() <= 1) abort(422, 'There must always be at least one owner.');
        $name = $user->name;
        $user->delete();
        Activity::log($request->user()->name, "removed {$name}’s login");
        return response()->json(['users' => $this->list()]);
    }
}

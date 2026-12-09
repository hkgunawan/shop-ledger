<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Support\Demo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The demo's one-click logins and each visitor's own language. Outside the
 * demo, both answer 404.
 */
final class DemoController
{
    public function login(Request $request, string $role): RedirectResponse
    {
        abort_unless(Demo::enabled(), 404);

        $username = config('demo.logins.'.$role);
        abort_unless(is_string($username), 404);

        $user = User::query()->where('username', $username)->where('is_active', true)->firstOrFail();

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    /**
     * The demo logins are shared, so the language a visitor picks is kept in
     * their session, not on the login.
     */
    public function locale(Request $request, string $locale): RedirectResponse
    {
        abort_unless(Demo::enabled(), 404);

        $request->session()->put(SetLocale::DEMO_SESSION_KEY, $locale);

        return back();
    }
}

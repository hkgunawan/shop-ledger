<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Demo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Each user picks English or Bahasa Indonesia in their profile. In the demo,
 * where every visitor shares the same logins, the choice lives in the
 * visitor's session instead.
 */
class SetLocale
{
    public const SUPPORTED = ['en', 'id'];

    public const DEMO_SESSION_KEY = 'demo_locale';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && in_array($user->locale, self::SUPPORTED, true)) {
            app()->setLocale($user->locale);
        }

        if (Demo::enabled() && $request->hasSession()) {
            $locale = $request->session()->get(self::DEMO_SESSION_KEY);

            if (in_array($locale, self::SUPPORTED, true)) {
                app()->setLocale($locale);
            }
        }

        return $next($request);
    }
}

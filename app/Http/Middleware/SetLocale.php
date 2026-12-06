<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Each user picks English or Bahasa Indonesia in their profile.
 */
class SetLocale
{
    public const SUPPORTED = ['en', 'id'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && in_array($user->locale, self::SUPPORTED, true)) {
            app()->setLocale($user->locale);
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use App\Support\Demo;
use App\Support\DemoData;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * In the demo: puts the demo data back every few minutes, refuses the Fortify
 * and passkey routes that change how a login signs in (the settings screens
 * refuse the same changes), and asks search engines to leave the demo out.
 */
class DemoGuard
{
    /** Routes that would change how a shared demo login signs in. */
    private const REFUSED_ROUTES = [
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.disable',
        'two-factor.regenerate-recovery-codes',
        'passkey.registration-options',
        'passkey.store',
        'passkey.destroy',
    ];

    public function __construct(private readonly DemoData $demoData) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! Demo::enabled()) {
            return $next($request);
        }

        if ($request->routeIs(...self::REFUSED_ROUTES)) {
            abort(403, __('This is turned off in the demo.'));
        }

        $this->demoData->resetIfDue();

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}

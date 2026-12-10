<?php

use App\Http\Middleware\DemoGuard;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            EnsureUserIsActive::class,
            SetLocale::class,
            DemoGuard::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A form sent from a page that sat open past the end of the session
        // (sign-in, sign-out): go back with a plain message instead of the
        // "page expired" error page. Livewire's own requests keep the 419,
        // which resources/js/app.js turns into a reload.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419 || ! $e->getPrevious() instanceof TokenMismatchException
                || $request->expectsJson() || $request->hasHeader('X-Livewire')) {
                return null;
            }

            return redirect()->back(fallback: route('dashboard'))
                ->withInput($request->except(['_token', 'password', 'password_confirmation', 'current_password']))
                ->with('status', __('The page was open a long time, so nothing was sent. Please try again.'));
        });
    })->create();

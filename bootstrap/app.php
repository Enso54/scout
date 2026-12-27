<?php

use App\Http\Middleware\RequireFirstLoginSetup;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SessionLimits;
use App\Support\Sidebar;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind Cloudflare: trust only Cloudflare's addresses to tell us the visitor's real IP.
        $middleware->trustProxies(at: require __DIR__.'/trusted-proxies.php');
        $middleware->web(append: [SecurityHeaders::class, SessionLimits::class, RequireFirstLoginSetup::class]);
        // The sidebar's collapsed/expanded choice is set by the page's script, so it isn't encrypted.
        $middleware->encryptCookies(except: [Sidebar::COOKIE]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never put typed secrets back into the session after a failed form (old input).
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'confirmPassword', 'code', 'recovery_code']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

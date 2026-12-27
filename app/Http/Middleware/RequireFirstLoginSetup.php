<?php

namespace App\Http\Middleware;

use App\Support\FirstLogin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a logged-in user who still has a first-login step to do (App\Support\FirstLogin) to that step, from every
 * page except logout, and keeps the step pages closed to everyone else. Livewire actions are held back by
 * App\Livewire\Hooks\FirstLoginHook instead, because a redirect can't answer a Livewire update.
 */
class RequireFirstLoginSetup
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        // The route name, not the X-Livewire header, which anyone can send with a normal request.
        if (! $user || $request->routeIs('logout') || str_ends_with((string) $request->route()?->getName(), 'livewire.update')) {
            return $next($request);
        }

        $step = FirstLogin::step($user);
        $route = $step ? FirstLogin::STEPS[$step] : null;
        if ($route && ! $request->routeIs($route)) {
            return redirect()->route($route);
        }
        if (! $route && $request->routeIs('setup.*')) {
            return redirect()->route('home');
        }

        return $next($request);
    }
}

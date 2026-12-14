<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends every login after a fixed time however active (SCOUT_SESSION_HOURS, 12 by default), and after
 * SESSION_LIFETIME minutes idle. Copied from Suvadi, without its staff logins. The idle check is kept here as well
 * as Laravel's own, so a screen that polls later (the dashboard) doesn't keep a forgotten tab logged in.
 */
class SessionLimits
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()) {
            $session = $request->session();
            $now = now()->getTimestamp();
            $started = (int) $session->get('auth.started_at', 0);
            if ($started === 0) {
                $session->put('auth.started_at', $started = $now);
            }
            $last = (int) $session->get('auth.last_activity', $now);
            $idle = $now - $last > (int) config('session.lifetime', 30) * 60;
            $tooLong = $now - $started > (int) config('scout.session_hours', 12) * 3600;

            if ($idle || $tooLong) {
                Auth::guard('web')->logout();
                $session->invalidate();
                $session->regenerateToken();

                return redirect()->route('login')->with('status', 'You have been logged out. Please log in again.');
            }
            $session->put('auth.last_activity', $now);
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The two-step code screen (Fortify's /two-factor-challenge), before Fortify sees the request:
 *
 * 1. Ends a half-finished login whose user was removed, reset or logged out everywhere since the password step
 *    (scout:user:remove, scout:user:reset): the session's login stamp no longer matches (User::loginStamp()).
 * 2. One box for either an authenticator code or a recovery code, as in Suvadi: exactly 6 digits (spaces ignored)
 *    is sent to Fortify as `code`; anything else as `recovery_code`.
 */
class TwoFactorChallenge
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('two-factor.login', 'two-factor.login.store')) {
            return $next($request);
        }

        $session = $request->session();
        if ($session->has('login.id')) {
            $user = User::find($session->get('login.id'));
            $stamp = (string) $session->get('login.stamp', '');
            if (! $user || ! $user->hasTwoFactor() || ! hash_equals($user->loginStamp(), $stamp)) {
                $session->forget(['login.id', 'login.remember', 'login.stamp']);

                return redirect()->route('login')->with('status', 'Please log in again.');
            }
        }

        if ($request->isMethod('POST')) {
            $raw = $request->input('code');
            if (! is_string($raw) || trim($raw) === '') {
                $raw = $request->input('recovery_code');
            }
            $value = is_string($raw) ? (string) preg_replace('/\s+/u', '', $raw) : '';

            $request->offsetUnset('code');
            $request->offsetUnset('recovery_code');
            if (preg_match('/^\d{6}$/', $value)) {
                $request->merge(['code' => $value]);
            } elseif ($value !== '') {
                $request->merge(['recovery_code' => $value]);
            }
        }

        return $next($request);
    }
}

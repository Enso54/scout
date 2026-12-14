<?php

namespace App\Providers;

use App\Actions\Fortify\UpdateUserPassword;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Actions\CanonicalizeUsername;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;

/** Login and two-step login, handled by Laravel Fortify with Scout's own pages (copied from Suvadi). */
class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scout registers only the Fortify routes it uses (routes/fortify.php).
        Fortify::ignoreRoutes();
    }

    public function boot(): void
    {
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::loginView(fn () => view('auth.login'));
        Fortify::twoFactorChallengeView(fn () => view('auth.two-factor-challenge'));

        // Fortify's own login steps, with "remember me" taken out first: a login never sets a remember cookie,
        // whatever the form sends.
        Fortify::authenticateThrough(fn (Request $request) => [
            function (Request $request, $next) {
                $request->request->remove('remember');
                $request->query->remove('remember');

                return $next($request);
            },
            CanonicalizeUsername::class,
            RedirectIfTwoFactorAuthenticatable::class,
            AttemptToAuthenticate::class,
            PrepareAuthenticatedSession::class,
        ]);

        // Email and password. The password is checked even for an unknown email, so the response time doesn't
        // reveal which emails exist.
        Fortify::authenticateUsing(function (Request $request) {
            $user = User::where('email', Str::lower(trim((string) $request->input('email'))))->first();
            $ok = Hash::check((string) $request->input('password'), $user?->password ?? '$2y$12$'.str_repeat('a', 53));

            return $ok && $user ? $user : null;
        });

        // Suvadi's numbers. Password step: 5 a minute per email + address, and 20 a minute per address across all
        // emails. Code step, counted separately: 5 a minute per user waiting at the code screen + address.
        RateLimiter::for('login', function (Request $request) {
            $key = Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip());

            return [Limit::perMinute(5)->by('login:'.$key), Limit::perMinute(20)->by('login-ip:'.$request->ip())];
        });
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)
            ->by('two-factor:'.$request->session()->get('login.id').'|'.$request->ip()));
    }
}

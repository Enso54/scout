<?php

namespace App\Providers;

use App\Google\GoogleClient;
use App\Livewire\Hooks\FirstLoginHook;
use App\Meta\MetaClient;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Livewire\ComponentHookRegistry;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // First-login steps for Livewire actions. Registered here because Livewire wires up its hooks when it boots.
        ComponentHookRegistry::register(FirstLoginHook::class);

        // One client per command, so its call count and rate-limit reading cover the whole run.
        $this->app->scoped(MetaClient::class);
        $this->app->scoped(GoogleClient::class);
    }

    public function boot(): void
    {
        // One kind of user for now: everyone with a login may use Scout. Every page and Livewire action still checks
        // this Gate (in the route, in render() and in each action), so roles can be added later without hunting.
        Gate::define('use-scout', fn (User $user) => true);

        // At least 12 characters and not in known password leaks (checked with Have I Been Pwned using
        // only the first 5 characters of the password's hash).
        Password::defaults(fn () => app()->environment('testing')
            ? Password::min(12)
            : Password::min(12)->uncompromised());

        // Audit log. Never log what was typed: only who, when, and (for a failed login) the email tried.
        Event::listen(Login::class, function (Login $e) {
            if ($e->user instanceof User) {
                $e->user->forceFill(['last_login_at' => now(), 'last_login_ip' => request()->ip()])->save();
                session()->put('auth.started_at', now()->getTimestamp());
                AuditLog::record('login', [], $e->user);
            }
        });
        Event::listen(Failed::class, function (Failed $e) {
            AuditLog::record('login_failed', ['email' => mb_substr((string) ($e->credentials['email'] ?? ''), 0, 190)], null);
        });
        Event::listen(Logout::class, function (Logout $e) {
            if ($e->user instanceof User) {
                AuditLog::record('logout', [], $e->user);
            }
        });
        Event::listen(TwoFactorAuthenticationFailed::class, function (TwoFactorAuthenticationFailed $e) {
            AuditLog::record('two_factor_failed', [], $e->user);
        });
        // The password was right; the code screen waits. Remember who it waits for, so resetting or removing the
        // user ends it (App\Http\Middleware\TwoFactorChallenge).
        Event::listen(TwoFactorAuthenticationChallenged::class, function (TwoFactorAuthenticationChallenged $e) {
            session()->put('login.stamp', $e->user->loginStamp());
        });
    }
}

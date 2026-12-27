<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    public const PASSWORD = 'correct horse battery staple';

    public const RECOVERY = ['Abcdefghij-Klmnopqrst', 'Zyxwvutsrq-Ponmlkjihg'];

    /** The authenticator key of the last user made by user(). */
    protected string $secret = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer(); // run "after the response" work immediately in tests
        Livewire::withoutLazyLoading(); // pages with figures render at once, without the loading skeleton
        Http::preventStrayRequests();
    }

    /** A user who has done the first-login steps (own password, authenticator app, recovery codes saved). */
    protected function user(array $attrs = []): User
    {
        $this->secret = (new Google2FA)->generateSecretKey();

        return User::factory()->create(array_merge([
            'email' => 'timothy@example.com',
            'name' => 'Timothy',
            'password' => self::PASSWORD,
            'two_factor_secret' => encrypt($this->secret),
            'two_factor_recovery_codes' => encrypt(json_encode(self::RECOVERY)),
            'two_factor_confirmed_at' => now(),
            'recovery_codes_saved_at' => now(),
        ], $attrs));
    }

    /** The code the authenticator app shows now. */
    protected function otp(?string $secret = null): string
    {
        return (new Google2FA)->getCurrentOtp($secret ?? $this->secret);
    }

    /** Log in through the real forms: password, then the two-step code. */
    protected function logIn(User $user, string $password = self::PASSWORD): void
    {
        $this->post('/login', ['email' => $user->email, 'password' => $password])->assertRedirect('/two-factor-challenge');
        $this->post('/two-factor-challenge', ['code' => $this->otp()])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }
}

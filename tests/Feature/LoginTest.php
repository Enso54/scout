<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Tests\TestCase;

/** Email + password, then the two-step code (Fortify, as in Suvadi). */
class LoginTest extends TestCase
{
    public function test_the_login_page_is_a_centred_card_with_email_and_password(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('<input id="email" name="email" type="email"', false)
            ->assertSee('<input id="password" name="password" type="password"', false)
            ->assertDontSee('remember')->assertDontSee('Register')->assertDontSee('Forgot your password?</a>', false);
    }

    public function test_log_in_with_password_and_code_then_log_out(): void
    {
        $user = $this->user();

        $this->post('/login', ['email' => 'Timothy@Example.com ', 'password' => self::PASSWORD])->assertRedirect('/two-factor-challenge');
        $this->assertGuest(); // the password alone doesn't log in
        $this->get('/two-factor-challenge')->assertOk()->assertSee('Authenticator code or recovery code');
        $this->post('/two-factor-challenge', ['code' => $this->otp()])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->get('/')->assertRedirect('/alerts');
        $this->get('/alerts')->assertOk()->assertSee('Nothing here yet');
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertTrue(AuditLog::where('action', 'login')->where('user_id', $user->id)->exists());

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->get('/alerts')->assertRedirect('/login');
        $this->assertTrue(AuditLog::where('action', 'logout')->where('user_id', $user->id)->exists());
    }

    public function test_a_wrong_password_shows_the_error_and_is_logged(): void
    {
        $this->user();

        // (Checked on the page: assertSessionHasErrors() would use up the flashed errors.)
        $this->from('/login')->post('/login', ['email' => 'timothy@example.com', 'password' => 'not the password'])->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/login')->assertSee('These credentials do not match our records.')->assertSee('value="timothy@example.com"', false);
        $this->assertSame(['email' => 'timothy@example.com'], AuditLog::where('action', 'login_failed')->sole()->data);
    }

    public function test_an_unknown_email_gets_the_same_error(): void
    {
        $this->user();

        $this->post('/login', ['email' => 'nobody@example.com', 'password' => self::PASSWORD])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_remember_me_is_refused(): void
    {
        $user = $this->user();
        $token = $user->remember_token;

        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD, 'remember' => 'on']);
        $res = $this->post('/two-factor-challenge', ['code' => $this->otp()]);
        $this->assertAuthenticatedAs($user);
        $this->assertNull(collect($res->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_')));
        $this->assertSame($token, $user->fresh()->remember_token);
    }

    public function test_no_registration_password_reset_or_fortify_account_routes(): void
    {
        foreach (['/register', '/forgot-password', '/reset-password/abc', '/user/password', '/user/confirm-password',
            '/user/two-factor-authentication', '/user/two-factor-recovery-codes', '/user/two-factor-qr-code', '/user/confirmed-password-status'] as $url) {
            $this->get($url)->assertNotFound();
            $this->post($url)->assertNotFound();
        }
    }
}

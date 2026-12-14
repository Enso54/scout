<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Login rate limits in Laravel (Suvadi's numbers). Password step: 5 a minute per email + address, 20 a minute per
 * address. Code step, counted separately: 5 a minute per waiting login + address.
 */
class RateLimitTest extends TestCase
{
    private function wrongLogin(string $email, string $ip = '203.0.113.5')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/login', ['email' => $email, 'password' => 'wrong password here']);
    }

    public function test_the_password_step_allows_five_tries_a_minute_per_email_and_address(): void
    {
        $this->user();

        for ($i = 0; $i < 5; $i++) {
            $this->wrongLogin('timothy@example.com')->assertSessionHasErrors('email');
        }
        $this->wrongLogin('timothy@example.com')->assertStatus(429)->assertSee('Too many tries');
        // Even the right password waits.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->post('/login', ['email' => 'timothy@example.com', 'password' => self::PASSWORD])->assertStatus(429);
        // Same letters in another case count as the same email.
        $this->wrongLogin('TIMOTHY@example.com')->assertStatus(429);

        // Another address, or another email from this address, is counted separately.
        $this->wrongLogin('timothy@example.com', '198.51.100.7')->assertSessionHasErrors('email');
        $this->wrongLogin('someone@example.com')->assertSessionHasErrors('email');

        // A minute later it works again.
        $this->travel(61)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->post('/login', ['email' => 'timothy@example.com', 'password' => self::PASSWORD])->assertRedirect('/two-factor-challenge');
    }

    public function test_the_password_step_allows_twenty_tries_a_minute_per_address(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->wrongLogin("person{$i}@example.com")->assertSessionHasErrors('email');
        }
        $this->wrongLogin('another@example.com')->assertStatus(429);
        $this->wrongLogin('another@example.com', '198.51.100.7')->assertSessionHasErrors('email');
    }

    public function test_the_code_step_has_its_own_limit_of_five_a_minute(): void
    {
        $user = $this->user();
        // Four wrong passwords use up most of the password step's limit ...
        for ($i = 0; $i < 4; $i++) {
            $this->wrongLogin($user->email);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect('/two-factor-challenge');

        // ... but the code step counts on its own: five wrong codes, then a wait, even for the right code.
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
                ->post('/two-factor-challenge', ['code' => '000000'])->assertRedirect('/two-factor-challenge');
        }
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->post('/two-factor-challenge', ['code' => $this->otp()])->assertStatus(429);
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->post('/two-factor-challenge', ['code' => $this->otp()])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }
}

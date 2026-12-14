<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Tests\TestCase;

/** The two-step code screen: one box for an app code or a recovery code (as in Suvadi). */
class TwoFactorChallengeTest extends TestCase
{
    private function userAtChallenge(): User
    {
        $user = $this->user();
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();

        return $user;
    }

    public function test_the_screen_has_one_box_and_no_script(): void
    {
        $this->userAtChallenge();
        $html = (string) $this->get('/two-factor-challenge')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, '<input id="code"'));
        $this->assertStringNotContainsString('recovery_code', $html);
        $this->assertStringNotContainsString('x-data', $html);
    }

    public function test_the_screen_needs_the_password_step_first(): void
    {
        $this->get('/two-factor-challenge')->assertRedirect('/login');
    }

    public function test_a_valid_app_code_logs_in_with_spaces_ignored(): void
    {
        $user = $this->userAtChallenge();
        $code = $this->otp();

        $this->post('/two-factor-challenge', ['code' => ' '.substr($code, 0, 3).' '.substr($code, 3).' '])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_valid_recovery_code_logs_in_and_is_used_up(): void
    {
        $user = $this->userAtChallenge();

        $this->post('/two-factor-challenge', ['code' => '  '.self::RECOVERY[0].' '])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $codes = $user->fresh()->recoveryCodes();
        $this->assertNotContains(self::RECOVERY[0], $codes);
        $this->assertContains(self::RECOVERY[1], $codes);

        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->post('/two-factor-challenge', ['code' => self::RECOVERY[0]])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
    }

    public function test_a_wrong_code_shows_the_error_and_is_logged(): void
    {
        $user = $this->userAtChallenge();
        $wrong = str_pad((string) (((int) $this->otp() + 1) % 1000000), 6, '0', STR_PAD_LEFT);

        foreach ([$wrong, 'not-a-recovery-code'] as $value) {
            $this->post('/two-factor-challenge', ['code' => $value])->assertRedirect('/two-factor-challenge');
            $this->assertGuest();
            $this->get('/two-factor-challenge')->assertOk()->assertSee("That code didn't work", false);
        }
        $this->assertSame(2, AuditLog::where('action', 'two_factor_failed')->where('user_id', $user->id)->count());
    }

    public function test_six_digits_go_to_fortify_as_a_code_and_anything_else_as_a_recovery_code(): void
    {
        $this->userAtChallenge();
        $this->post('/two-factor-challenge', ['code' => '000 000'])->assertSessionHasErrors('code')->assertSessionDoesntHaveErrors('recovery_code');
        $this->post('/two-factor-challenge', ['code' => 'Wrong-Code1'])->assertSessionHasErrors('recovery_code')->assertSessionDoesntHaveErrors('code');
    }

    public function test_a_user_without_two_step_login_yet_logs_in_with_the_password_and_goes_to_the_setup(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD, 'must_change_password' => true]);

        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->get('/')->assertRedirect('/setup/password');
    }
}

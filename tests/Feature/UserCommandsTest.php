<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** scout:user:create, scout:user:reset, scout:user:remove. */
class UserCommandsTest extends TestCase
{
    /** Runs a command and returns its output. */
    private function runCommand(string $command, array $args = []): array
    {
        $code = Artisan::call($command, $args);

        return [$code, Artisan::output()];
    }

    private function passwordFrom(string $output): string
    {
        $this->assertSame(1, preg_match('/Temporary password \(shown once\): (\S+)/', $output, $m), $output);

        return $m[1];
    }

    private function addSessions(User $user): void
    {
        foreach (['mine-1' => $user->id, 'mine-2' => $user->id, 'someone-else' => $user->id + 100, 'a-guest' => null] as $id => $userId) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $userId, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => '', 'last_activity' => time()]);
        }
    }

    public function test_create_makes_a_user_with_a_temporary_password_printed_once(): void
    {
        [$code, $out] = $this->runCommand('scout:user:create', ['email' => ' Timothy@Example.com', 'name' => 'Timothy']);

        $this->assertSame(0, $code);
        $password = $this->passwordFrom($out);
        $this->assertSame(20, strlen($password));
        $user = User::sole();
        $this->assertSame('timothy@example.com', $user->email);
        $this->assertSame('Timothy', $user->name);
        $this->assertTrue($user->must_change_password);
        $this->assertFalse($user->hasTwoFactor());
        $this->assertNotSame($password, $user->password);
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertSame(['email' => 'timothy@example.com'], AuditLog::where('action', 'user_created')->sole()->data);

        // The temporary password logs in, straight into the first-login steps.
        $this->post('/login', ['email' => 'timothy@example.com', 'password' => $password])->assertRedirect('/');
        $this->get('/alerts')->assertRedirect('/setup/password');
    }

    public function test_create_refuses_a_duplicate_or_bad_email(): void
    {
        $this->user();

        $this->assertSame(1, $this->runCommand('scout:user:create', ['email' => 'timothy@example.com', 'name' => 'Again'])[0]);
        $this->assertSame(1, $this->runCommand('scout:user:create', ['email' => 'not-an-email', 'name' => 'X'])[0]);
        $this->assertSame(1, User::count());
    }

    public function test_reset_sets_a_temporary_password_clears_two_step_and_ends_sessions(): void
    {
        $user = $this->user();
        $this->addSessions($user);
        $token = $user->remember_token;

        [$code, $out] = $this->runCommand('scout:user:reset', ['email' => 'TIMOTHY@example.com']);

        $this->assertSame(0, $code);
        $password = $this->passwordFrom($out);
        $user->refresh();
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertFalse(Hash::check(self::PASSWORD, $user->password));
        $this->assertTrue($user->must_change_password);
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertNull($user->recovery_codes_saved_at);
        $this->assertNotSame($token, $user->remember_token);
        $this->assertSame(['someone-else', 'a-guest'], DB::table('sessions')->orderBy('id', 'desc')->pluck('id')->all());
        $this->assertTrue(AuditLog::where('action', 'user_reset')->exists());

        $this->post('/login', ['email' => $user->email, 'password' => $password])->assertRedirect('/');
        $this->get('/alerts')->assertRedirect('/setup/password');
    }

    public function test_reset_logs_out_a_logged_in_browser(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->user();
        $this->logIn($user);
        $this->assertGreaterThan(0, DB::table('sessions')->where('user_id', $user->id)->count());

        $this->runCommand('scout:user:reset', ['email' => $user->email]);

        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
    }

    public function test_reset_ends_a_login_waiting_at_the_code_screen(): void
    {
        $user = $this->user();
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect('/two-factor-challenge');
        $code = $this->otp();

        $this->runCommand('scout:user:reset', ['email' => $user->email]);

        $this->post('/two-factor-challenge', ['code' => $code])->assertRedirect('/login')->assertSessionHas('status', 'Please log in again.');
        $this->assertGuest();
        $this->get('/two-factor-challenge')->assertRedirect('/login');
    }

    public function test_remove_deletes_the_user_ends_sessions_and_keeps_the_audit_log(): void
    {
        $user = $this->user();
        $this->logIn($user);
        $this->post('/logout');
        $this->addSessions($user);

        $this->artisan('scout:user:remove', ['email' => $user->email])
            ->expectsConfirmation('Remove Timothy (timothy@example.com)?', 'no')->assertExitCode(1);
        $this->assertModelExists($user);

        $this->artisan('scout:user:remove', ['email' => $user->email])
            ->expectsConfirmation('Remove Timothy (timothy@example.com)?', 'yes')->assertExitCode(0);
        $this->assertModelMissing($user);
        $this->assertSame(['someone-else', 'a-guest'], DB::table('sessions')->orderBy('id', 'desc')->pluck('id')->all());
        $this->assertTrue(AuditLog::where('action', 'login')->where('user_id', $user->id)->exists());
        $this->assertSame(['email' => 'timothy@example.com'], AuditLog::where('action', 'user_removed')->sole()->data);
    }

    public function test_remove_ends_a_login_waiting_at_the_code_screen(): void
    {
        $user = $this->user();
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect('/two-factor-challenge');
        $code = $this->otp();

        $this->runCommand('scout:user:remove', ['email' => $user->email, '--force' => true]);

        $this->post('/two-factor-challenge', ['code' => $code])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_reset_and_remove_say_so_for_an_unknown_email(): void
    {
        $this->assertSame(1, $this->runCommand('scout:user:reset', ['email' => 'nobody@example.com'])[0]);
        $this->assertSame(1, $this->runCommand('scout:user:remove', ['email' => 'nobody@example.com', '--force' => true])[0]);
    }
}

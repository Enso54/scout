<?php

namespace Tests\Feature;

use App\Livewire\Account\Password;
use App\Livewire\Account\RecoveryCodes;
use App\Livewire\Setup\ChangePassword;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

/** Passwords, login codes, authenticator keys and recovery codes never reach logs, the audit log or flashed input. */
class NoSecretsTest extends TestCase
{
    public function test_no_secret_is_logged_audited_or_flashed(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
            $logged[] = $e->message.' '.json_encode($e->context);
        });

        // A user from the command, a wrong and a right first login, a password change.
        Artisan::call('scout:user:create', ['email' => 'timothy@example.com', 'name' => 'Timothy']);
        preg_match('/Temporary password \(shown once\): (\S+)/', Artisan::output(), $m);
        $temporary = $m[1];
        $this->post('/login', ['email' => 'timothy@example.com', 'password' => 'Wrong-Password-777']);
        $this->assertNull(session()->getOldInput('password'));
        $this->post('/login', ['email' => 'timothy@example.com', 'password' => $temporary]);
        $user = User::sole();
        Livewire::actingAs($user)->test(ChangePassword::class)
            ->set('current_password', $temporary)->set('password', 'Chosen-Password-888')->set('password_confirmation', 'Chosen-Password-888')
            ->call('save');

        // Two-step login: a wrong code, a right code, a recovery code, viewing and regenerating the codes.
        $user = $this->user(['email' => 'second@example.com']);
        $secret = $this->secret;
        $this->post('/logout');
        $this->post('/login', ['email' => 'second@example.com', 'password' => self::PASSWORD]);
        $this->post('/two-factor-challenge', ['code' => '000000']);
        $this->assertNull(session()->getOldInput('code'));
        $this->post('/two-factor-challenge', ['code' => self::RECOVERY[0]]);
        Livewire::actingAs($user)->test(RecoveryCodes::class)->set('confirmPassword', 'Wrong-Password-999')->call('show')
            ->set('confirmPassword', self::PASSWORD)->call('show')->set('confirmPassword', self::PASSWORD)->call('regenerate');
        Livewire::actingAs($user)->test(Password::class)->set('current_password', self::PASSWORD)
            ->set('password', 'Another-Password-555')->set('password_confirmation', 'Another-Password-555')->call('changePassword');
        Artisan::call('scout:user:reset', ['email' => 'second@example.com']);
        preg_match('/Temporary password \(shown once\): (\S+)/', Artisan::output(), $m);

        $secrets = [$temporary, 'Wrong-Password-777', 'Chosen-Password-888', self::PASSWORD, 'Wrong-Password-999',
            'Another-Password-555', $m[1], $secret, ...self::RECOVERY, ...$user->fresh()->recoveryCodes()];
        $audit = DB::table('audit_logs')->get()->map(fn ($r) => json_encode($r))->implode("\n");
        $this->assertGreaterThan(10, AuditLog::count());
        $haystacks = ['log' => implode("\n", $logged), 'audit log' => $audit, 'session' => json_encode(session()->all())];
        foreach ($haystacks as $where => $text) {
            foreach (array_filter($secrets) as $s) {
                $this->assertStringNotContainsString($s, $text, "A secret reached the $where.");
            }
        }
    }

    public function test_failed_forms_never_flash_typed_secrets_back(): void
    {
        $this->user();
        $this->post('/login', ['email' => 'timothy@example.com', 'password' => 'Wrong-Password-777']);

        $this->assertSame('timothy@example.com', session()->getOldInput('email'));
        $this->assertNull(session()->getOldInput('password'));
        $this->get('/login')->assertDontSee('Wrong-Password-777');
    }
}

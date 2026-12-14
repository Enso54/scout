<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Forgotten password or lost phone: sets a new temporary password (printed once), turns off two-step login and ends
 * every session, including a login waiting at the code screen. At the next login the user goes through the
 * first-login steps again, with a new authenticator key and new recovery codes.
 */
class UserReset extends Command
{
    protected $signature = 'scout:user:reset {email}';

    protected $description = 'Reset a user: new temporary password, two-step login off, all sessions ended';

    public function handle(): int
    {
        $user = User::where('email', Str::lower(trim((string) $this->argument('email'))))->first();
        if (! $user) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }

        $password = TemporaryPassword::make();
        $user->forceFill([
            'password' => $password,
            'must_change_password' => true,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'recovery_codes_saved_at' => null,
        ])->save();
        $user->endSessions();
        AuditLog::record('user_reset', ['email' => $user->email, 'two_step' => 'turned off', 'sessions' => 'ended'], null);

        $this->info("User {$user->email} reset and logged out everywhere.");
        $this->line("Temporary password (shown once): {$password}");
        $this->line('At the next login they choose their own password, then set up the authenticator app again.');

        return self::SUCCESS;
    }
}

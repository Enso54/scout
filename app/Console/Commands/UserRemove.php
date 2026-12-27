<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Removes a user: ends every session (and with the user gone, a login waiting at the code screen ends too), then
 * deletes them. Their audit log entries stay, with their name.
 */
class UserRemove extends Command
{
    protected $signature = 'scout:user:remove {email} {--force : Don\'t ask for confirmation}';

    protected $description = 'Remove a user and end all their sessions';

    public function handle(): int
    {
        $user = User::where('email', Str::lower(trim((string) $this->argument('email'))))->first();
        if (! $user) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm("Remove {$user->name} ({$user->email})?")) {
            $this->line('Nothing removed.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($user) {
            $user->endSessions();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->delete();
        });
        AuditLog::record('user_removed', ['email' => $user->email], null);

        $this->info("User {$user->email} removed and logged out everywhere.");

        return self::SUCCESS;
    }
}

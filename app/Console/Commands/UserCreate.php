<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Creates a user with a random temporary password, printed once here and never stored or logged in readable form.
 * At the first login they choose their own password, set up the authenticator app and save the recovery codes.
 */
class UserCreate extends Command
{
    protected $signature = 'scout:user:create {email} {name}';

    protected $description = 'Create a user (prints a temporary password once)';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $name = trim((string) $this->argument('name'));
        $v = validator(['email' => $email, 'name' => $name], [
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'name' => ['required', 'string', 'max:100'],
        ]);
        if ($v->fails()) {
            $this->error($v->errors()->first());

            return self::FAILURE;
        }

        $password = TemporaryPassword::make();
        $user = User::create(['email' => $email, 'name' => $name, 'password' => $password, 'must_change_password' => true]);
        AuditLog::record('user_created', ['email' => $user->email], null);

        $this->info("User {$user->email} created.");
        $this->line("Temporary password (shown once): {$password}");
        $this->line('At the first login they choose their own password, then set up the authenticator app.');

        return self::SUCCESS;
    }
}

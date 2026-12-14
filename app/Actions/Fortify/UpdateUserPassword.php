<?php

namespace App\Actions\Fortify;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

/** A user changes their own password: first-login step 1 and the account page (copied from Suvadi). */
class UpdateUserPassword implements UpdatesUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and update the user's password. The password is now their own, so it no longer has to be changed.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function update(User $user, #[\SensitiveParameter] array $input): void
    {
        Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => [...$this->passwordRules(), 'different:current_password'],
        ], [
            'current_password.current_password' => __('The provided password does not match your current password.'),
            'password.different' => 'Choose a new password, different from the current one.',
        ])->validate();

        $user->forceFill([
            'password' => Hash::make($input['password']),
            'must_change_password' => false,
        ])->save();
    }

    /** Changes the logged-in user's password, logs them out on every other device and records it. */
    public function changeOwn(User $user, #[\SensitiveParameter] array $input): void
    {
        $this->update($user, $input);
        $user->endSessions(session()->getId());
        AuditLog::record('password_changed');
    }
}

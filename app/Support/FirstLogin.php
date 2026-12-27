<?php

namespace App\Support;

use App\Models\User;

/**
 * The first-login steps, in order, each its own page (App\Livewire\Setup), copied from Suvadi:
 *  1. password: change the temporary password (scout:user:create, scout:user:reset);
 *  2. two-factor: set up the authenticator app;
 *  3. recovery-codes: see the recovery codes once and confirm they are saved.
 * Until all three are done, every other page and Livewire action leads to the current step (RequireFirstLoginSetup
 * and FirstLoginHook); logging out always works.
 */
final class FirstLogin
{
    /** step => route name */
    public const STEPS = [
        'password' => 'setup.password',
        'two-factor' => 'setup.two-factor',
        'recovery-codes' => 'setup.recovery-codes',
    ];

    /** The step the user must do now, or null when there's nothing to do. */
    public static function step(User $user): ?string
    {
        if ($user->must_change_password) {
            return 'password';
        }
        if (! $user->hasTwoFactor()) {
            return 'two-factor';
        }

        return $user->recovery_codes_saved_at === null ? 'recovery-codes' : null;
    }

    /** "Step 2 of 3": the count leaves out step 1 for a user whose password is already their own. */
    public static function progress(User $user, string $step): array
    {
        $steps = array_keys(self::STEPS);
        if (! $user->must_change_password && $step !== 'password' && ! session('setup.changed_password')) {
            array_shift($steps);
        }

        return [array_search($step, $steps, true) + 1, count($steps)];
    }
}

<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * A Scout login. One kind of user for now (the admin); every page and action still checks the `use-scout` Gate
 * (AppServiceProvider), so roles can be added later. Users are managed only with the scout:user:* commands.
 * Everyone goes through the first-login steps (App\Support\FirstLogin).
 */
#[Fillable(['name', 'email', 'password', 'must_change_password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, TwoFactorAuthenticatable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'recovery_codes_saved_at' => 'datetime',
            'last_login_at' => 'datetime',
            'must_change_password' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Logs the user out on every device, except the session given (their own, after changing their password).
     * A new remember token also changes loginStamp(), which ends a login waiting at the two-step code screen.
     */
    public function endSessions(?string $exceptSessionId = null): void
    {
        DB::table('sessions')->where('user_id', $this->id)->when($exceptSessionId, fn ($q) => $q->where('id', '!=', $exceptSessionId))->delete();
        $this->forceFill(['remember_token' => Str::random(60)])->save();
    }

    /**
     * A fingerprint of the user's login secrets, kept in the session while the two-step code screen waits
     * (App\Http\Middleware\TwoFactorChallenge). It changes when the password, two-step key or remember token
     * changes, so scout:user:reset and endSessions() also end a half-finished login. Holds no secret itself.
     */
    public function loginStamp(): string
    {
        return hash_hmac('sha256', implode('|', [$this->getKey(), $this->password, $this->two_factor_secret, $this->remember_token]), (string) config('app.key'));
    }
}

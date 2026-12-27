<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * System-wide audit log: logins, failed logins, logouts, password and two-step changes, recovery codes, and the
 * scout:user:* commands, and campaign settings. Write-once: entries can't be changed or deleted through the app, whether one at a time
 * (model events) or in bulk (the query builder below). Never put a password, code, key or recovery code in `data`.
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /** action => what the audit log page shows */
    public const ACTIONS = [
        'login' => 'Logged in',
        'login_failed' => 'Login failed',
        'two_factor_failed' => 'Two-step code wrong',
        'logout' => 'Logged out',
        'password_changed' => 'Password changed',
        'two_factor_enabled' => 'Two-step login set up',
        'recovery_codes_saved' => 'Recovery codes saved',
        'recovery_codes_viewed' => 'Recovery codes viewed',
        'recovery_codes_regenerated' => 'Recovery codes regenerated',
        'user_created' => 'User created (command)',
        'user_reset' => 'Password and two-step login reset (command)',
        'user_removed' => 'User removed (command)',
        'campaign_always_on' => 'Campaign marked always-on',
        'campaign_not_always_on' => 'Campaign no longer always-on',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Audit log entries cannot be deleted.'));
    }

    public function newEloquentBuilder($query): Builder
    {
        return new class($query) extends Builder
        {
            public function update(array $values)
            {
                throw new LogicException('Audit log entries cannot be changed.');
            }

            public function increment($column, $amount = 1, array $extra = [])
            {
                throw new LogicException('Audit log entries cannot be changed.');
            }

            public function decrement($column, $amount = 1, array $extra = [])
            {
                throw new LogicException('Audit log entries cannot be changed.');
            }

            public function upsert(array $values, $uniqueBy, $update = null)
            {
                throw new LogicException('Audit log entries cannot be changed.');
            }

            public function delete()
            {
                throw new LogicException('Audit log entries cannot be deleted.');
            }

            public function forceDelete()
            {
                throw new LogicException('Audit log entries cannot be deleted.');
            }

            public function truncate()
            {
                throw new LogicException('Audit log entries cannot be deleted.');
            }
        };
    }

    public static function record(string $action, array $data = [], ?User $user = null): void
    {
        $user ??= auth()->user();
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
        static::create([
            'user_id' => $user?->id,
            'user_name' => $user ? mb_substr($user->name, 0, 100) : 'System',
            'action' => $action,
            'ip' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 300) : null,
            'data' => $data ?: null,
        ]);
    }

    public function label(): string
    {
        return self::ACTIONS[$this->action] ?? str_replace('_', ' ', $this->action);
    }
}

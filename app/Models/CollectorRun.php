<?php

namespace App\Models;

use App\Meta\Redactor;
use Illuminate\Database\Eloquent\Model;

/** One run of the collector or the history backfill. Errors are redacted before they are kept. */
class CollectorRun extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime', 'refreshed_recent_days' => 'boolean', 'stats' => 'array'];
    }

    public static function start(string $kind, string $platform = 'meta'): self
    {
        // A run that was killed never finished: say so, instead of showing it as running for ever.
        self::query()->where(['platform' => $platform, 'kind' => $kind, 'status' => 'running'])->where('started_at', '<', now()->subHours($kind === 'backfill' ? 12 : 1))
            ->update(['status' => 'failed', 'finished_at' => now(), 'error' => 'The run was cut off before it finished.']);

        return self::create(['platform' => $platform, 'kind' => $kind, 'status' => 'running', 'started_at' => now()]);
    }

    public function finish(string $status, int $apiCalls, array $stats = [], ?string $error = null): void
    {
        $this->update([
            'status' => $status, 'finished_at' => now(), 'api_calls' => $apiCalls, 'stats' => $stats ?: null,
            'error' => $error === null ? null : Redactor::clean($error),
        ]);
    }
}

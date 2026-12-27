<?php

namespace App\Models;

use App\Support\Redactor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/** One run of the collector or the history backfill. Errors are redacted before they are kept. */
class CollectorRun extends Model
{
    private const RECENT_DAYS = 3;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime', 'refreshed_recent_days' => 'boolean', 'refreshed_lists' => 'boolean', 'stats' => 'array'];
    }

    /**
     * How many past days a collect run refreshes, because the platforms revise recent days: none if it was done within
     * the hour, otherwise 3, or every day since the last time when runs were missed (up to 28; the backfill covers more).
     */
    public static function recentDays(string $platform): int
    {
        $last = self::query()->where(['platform' => $platform, 'kind' => 'collect', 'status' => 'success', 'refreshed_recent_days' => true])->max('started_at');
        if ($last === null) {
            return self::RECENT_DAYS;
        }
        $minutes = (int) CarbonImmutable::parse($last)->diffInMinutes(now());
        if ($minutes < 55) { // four runs an hour, give or take a slow start
            return 0;
        }

        return (int) min(28, max(self::RECENT_DAYS, ceil($minutes / 1440) + self::RECENT_DAYS - 1));
    }

    /** Call only while holding the command's lock: then any other run still marked as running was killed. */
    public static function start(string $kind, string $platform = 'meta'): self
    {
        self::query()->where(['platform' => $platform, 'kind' => $kind, 'status' => 'running'])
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

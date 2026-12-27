<?php

namespace App\Console\Commands;

use App\Meta\MetaClient;
use App\Meta\MetaException;
use App\Meta\RateLimitException;
use App\Meta\Redactor;
use App\Models\CollectorRun;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/** What the two Meta commands share: one at a time, a collector_runs row, and errors redacted before anyone sees them. */
abstract class MetaCommand extends Command
{
    protected const KIND = '';

    /** The work for every ad account; returns the run's stats. */
    abstract protected function work(CollectorRun $run, array $accounts): array;

    public function handle(MetaClient $client): int
    {
        // A file lock, because the system lets go of it when the process dies, however it dies: a killed backfill can
        // be started again at once.
        $lock = fopen(config('scout.meta.lock_dir').'/scout-meta-'.static::KIND.'.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->warn('Already running.');

            return self::SUCCESS;
        }

        $run = CollectorRun::start(static::KIND);
        try {
            $accounts = config('scout.meta.ad_account_ids');
            if ($accounts === []) {
                throw new MetaException('META_AD_ACCOUNT_IDS is not set.');
            }
            $stats = $this->work($run, $accounts);
            $run->finish('success', $client->calls(), $stats);
            $this->info("Done: {$client->calls()} API calls, rate limit {$client->usage()}% used.");
            foreach ($stats as $name => $value) {
                $this->line('  '.str_replace('_', ' ', $name).': '.($value ?? 'none'));
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            // Never rethrow or log the exception itself: only a redacted line.
            $message = Redactor::clean($e instanceof MetaException ? $e->getMessage() : class_basename($e).': '.$e->getMessage());
            $run->finish($e instanceof RateLimitException ? 'stopped' : 'failed', $client->calls(), error: $message);
            Log::error('scout:meta:'.static::KIND.' did not finish: '.$message);
            $this->error($message);

            return self::FAILURE;
        } finally {
            fclose($lock);
        }
    }
}

<?php

namespace App\Console\Commands;

use App\Models\CollectorRun;
use App\Support\AdsClient;
use App\Support\LimitReached;
use App\Support\Platform;
use App\Support\PlatformException;
use App\Support\Redactor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/** What every collector command shares: one at a time, a collector_runs row, and errors redacted before anyone sees them. */
abstract class CollectorCommand extends Command
{
    protected const PLATFORM = '';

    protected const KIND = '';

    abstract protected function client(): AdsClient;

    /** The work for every ad account; returns the run's stats. */
    abstract protected function work(CollectorRun $run, array $accounts): array;

    public function handle(): int
    {
        $name = static::PLATFORM.'-'.static::KIND;
        // A file lock, because the system lets go of it when the process dies, however it dies: a killed backfill can
        // be started again at once.
        $lock = fopen(config('scout.lock_dir')."/scout-{$name}.lock", 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->warn('Already running.');

            return self::SUCCESS;
        }

        $client = $this->client();
        $run = CollectorRun::start(static::KIND, static::PLATFORM);
        try {
            $accounts = config('scout.'.static::PLATFORM.'.ad_account_ids');
            if ($accounts === []) {
                throw new class('No '.Platform::name(static::PLATFORM).' ad account IDs are set in .env.') extends PlatformException {};
            }
            $stats = $this->work($run, $accounts);
            $run->finish('success', $client->calls(), $stats);
            $this->info("Done: {$client->calls()} API calls, {$client->limitUsed()}.");
            foreach ($stats as $label => $value) {
                $this->line('  '.str_replace('_', ' ', $label).': '.($value ?? 'none'));
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            // Never rethrow or log the exception itself: only a redacted line.
            $message = Redactor::clean($e instanceof PlatformException ? $e->getMessage() : class_basename($e).': '.$e->getMessage());
            $run->finish($e instanceof LimitReached ? 'stopped' : 'failed', $client->calls(), error: $message);
            Log::error('scout:'.static::PLATFORM.':'.static::KIND.' did not finish: '.$message);
            $this->error($message);

            return self::FAILURE;
        } finally {
            fclose($lock);
        }
    }

    /** Runs $work for each account and adds up the counts. */
    protected function sum(array $accounts, callable $work): array
    {
        $totals = [];
        foreach ($accounts as $account) {
            foreach ($work($account) as $name => $count) {
                $totals[$name] = ($totals[$name] ?? 0) + $count;
            }
        }

        return $totals;
    }

    /** Runs $work for each account and keeps the results apart, with the account in front when there are several. */
    protected function each(array $accounts, callable $work): array
    {
        $stats = [];
        foreach ($accounts as $account) {
            foreach ($work($account) as $name => $value) {
                $stats[count($accounts) > 1 ? "{$account} {$name}" : $name] = $value;
            }
        }

        return $stats;
    }
}

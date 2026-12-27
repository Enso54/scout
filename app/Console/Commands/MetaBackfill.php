<?php

namespace App\Console\Commands;

use App\Meta\Backfill;
use App\Models\CollectorRun;

/** Run once by hand; run it again to carry on if it stopped (a rate limit, say). */
class MetaBackfill extends MetaCommand
{
    protected const KIND = 'backfill';

    protected const LOCK = 6 * 3600;

    protected $signature = 'scout:meta:backfill';

    protected $description = 'Fetch the daily ad figures from as far back as Meta allows, up to yesterday (read-only, resumable)';

    protected function work(CollectorRun $run, array $accounts): array
    {
        $stats = [];
        foreach ($accounts as $account) {
            foreach (app(Backfill::class)->run($account, fn (string $line) => $this->line($line)) as $name => $value) {
                $stats[count($accounts) > 1 ? "{$account} {$name}" : $name] = $value;
            }
        }

        return $stats;
    }
}

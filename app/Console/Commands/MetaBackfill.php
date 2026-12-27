<?php

namespace App\Console\Commands;

use App\Meta\Backfill;
use App\Meta\MetaClient;
use App\Models\CollectorRun;
use App\Support\AdsClient;

/** Run once by hand; run it again to carry on if it stopped (a rate limit, say). */
class MetaBackfill extends CollectorCommand
{
    protected const PLATFORM = 'meta';

    protected const KIND = 'backfill';

    protected $signature = 'scout:meta:backfill';

    protected $description = 'Fetch the daily ad figures from as far back as Meta allows, up to yesterday (read-only, resumable)';

    protected function client(): AdsClient
    {
        return app(MetaClient::class);
    }

    protected function work(CollectorRun $run, array $accounts): array
    {
        return $this->each($accounts, fn (string $account) => app(Backfill::class)->run($account, fn (string $line) => $this->line($line)));
    }
}

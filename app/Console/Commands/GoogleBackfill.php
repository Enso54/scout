<?php

namespace App\Console\Commands;

use App\Google\Backfill;
use App\Google\GoogleClient;
use App\Models\CollectorRun;
use App\Support\AdsClient;

/** Run once by hand; run it again to carry on if it stopped (the daily cap, say). */
class GoogleBackfill extends CollectorCommand
{
    protected const PLATFORM = 'google';

    protected const KIND = 'backfill';

    protected $signature = 'scout:google:backfill';

    protected $description = 'Fetch the daily Google Ads figures from 1 Jan 2025 up to yesterday (read-only, resumable)';

    protected function client(): AdsClient
    {
        return app(GoogleClient::class);
    }

    protected function work(CollectorRun $run, array $accounts): array
    {
        return $this->each($accounts, fn (string $account) => app(Backfill::class)->run($account, fn (string $line) => $this->line($line)));
    }
}

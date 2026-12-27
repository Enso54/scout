<?php

namespace App\Console\Commands;

use App\Meta\Collector;
use App\Meta\MetaClient;
use App\Models\CollectorRun;
use App\Support\AdsClient;

/** Scheduled every 15 minutes (routes/console.php). A missed run needs nothing: the next one catches up. */
class MetaCollect extends CollectorCommand
{
    protected const PLATFORM = 'meta';

    protected const KIND = 'collect';

    protected $signature = 'scout:meta:collect';

    protected $description = 'Collect the ad accounts, campaigns, ad sets, ads and today\'s figures from Meta (read-only)';

    protected function client(): AdsClient
    {
        return app(MetaClient::class);
    }

    protected function work(CollectorRun $run, array $accounts): array
    {
        $recentDays = CollectorRun::recentDays('meta');
        $totals = $this->sum($accounts, fn (string $account) => app(Collector::class)->collect($account, $run, $recentDays));
        $run->refreshed_recent_days = $recentDays > 0;

        return $totals;
    }
}

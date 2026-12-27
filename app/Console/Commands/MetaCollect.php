<?php

namespace App\Console\Commands;

use App\Meta\Collector;
use App\Models\CollectorRun;

/** Scheduled every 15 minutes (routes/console.php). A missed run needs nothing: the next one catches up. */
class MetaCollect extends MetaCommand
{
    protected const KIND = 'collect';

    protected $signature = 'scout:meta:collect';

    protected $description = 'Collect the ad accounts, campaigns, ad sets, ads and today\'s figures from Meta (read-only)';

    protected function work(CollectorRun $run, array $accounts): array
    {
        $collector = app(Collector::class);
        $recentDays = Collector::recentDays();
        $totals = [];
        foreach ($accounts as $account) {
            foreach ($collector->collect($account, $run, $recentDays) as $name => $count) {
                $totals[$name] = ($totals[$name] ?? 0) + $count;
            }
        }
        $run->refreshed_recent_days = $recentDays > 0;

        return $totals;
    }
}

<?php

namespace App\Console\Commands;

use App\Google\Collector;
use App\Google\GoogleClient;
use App\Models\CollectorRun;
use App\Support\AdsClient;

/** Scheduled every 15 minutes (routes/console.php), two minutes after Meta's. A missed run needs nothing. */
class GoogleCollect extends CollectorCommand
{
    protected const PLATFORM = 'google';

    protected const KIND = 'collect';

    protected $signature = 'scout:google:collect';

    protected $description = 'Collect the campaigns, ad groups, ads and today\'s figures from Google Ads (read-only)';

    protected function client(): AdsClient
    {
        return app(GoogleClient::class);
    }

    protected function work(CollectorRun $run, array $accounts): array
    {
        $recentDays = CollectorRun::recentDays('google');
        $lists = Collector::listsDue();
        $totals = $this->sum($accounts, fn (string $account) => app(Collector::class)->collect($account, $run, $recentDays, $lists));
        $run->refreshed_recent_days = $recentDays > 0;
        $run->refreshed_lists = $lists;

        return $totals;
    }
}

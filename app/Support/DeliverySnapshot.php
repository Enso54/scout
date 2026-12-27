<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\CollectorRun;
use Illuminate\Support\Facades\DB;

/** Today's impressions so far for every campaign that is running or has shown ads today (0 counts: it's a signal). */
final class DeliverySnapshot
{
    /** @return int campaigns noted */
    public static function take(string $account, CollectorRun $run, string $today): int
    {
        $figures = DB::table('ad_insights_daily')->where('ad_account_id', $account)->where('date', $today)->groupBy('campaign_id')
            ->selectRaw('campaign_id, sum(impressions) as impressions, sum(spend) as spend')->get()->keyBy('campaign_id');
        // Switched on: ACTIVE on Meta, ENABLED on Google.
        $running = Campaign::with('adSets.ads')->where('ad_account_id', $account)->whereIn('status', ['ACTIVE', 'ENABLED'])->get()
            ->filter(fn (Campaign $c) => $c->currentStatus()->isRunning())->pluck('id');

        $rows = $running->concat($figures->keys())->unique()->map(fn (string $id) => [
            'collector_run_id' => $run->id, 'campaign_id' => $id, 'date' => $today,
            'impressions' => (int) ($figures[$id]->impressions ?? 0), 'spend' => $figures[$id]->spend ?? 0, 'taken_at' => now(),
        ])->values()->all();
        DB::table('delivery_snapshots')->insert($rows);

        return count($rows);
    }
}

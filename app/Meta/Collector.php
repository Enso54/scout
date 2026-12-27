<?php

namespace App\Meta;

use App\Models\AdAccount;
use App\Models\Campaign;
use App\Models\CollectorRun;
use App\Support\CampaignStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** One collector run for one ad account: the account, its campaigns, ad sets and ads, today's figures, a snapshot. */
class Collector
{
    /** Meta revises recent days: refresh this many, once an hour. */
    private const RECENT_DAYS = 3;

    public function __construct(private readonly MetaClient $client, private readonly Structure $structure, private readonly Insights $insights) {}

    /** @return array<string, int> */
    public function collect(string $account, CollectorRun $run, int $recentDays): array
    {
        $timezone = $this->account($account, $run);
        $stats = $this->structure->collect($account, $run->id);

        $today = CarbonImmutable::now($timezone)->startOfDay();
        $stats['insight_rows'] = $this->insights->collect($account, $today->subDays($recentDays), $today);
        $stats['snapshots'] = $this->snapshot($account, $run, $today->toDateString());

        return $stats;
    }

    /**
     * How many past days this run refreshes: none if it was done within the hour, otherwise 3, or every day since the
     * last time when runs were missed (up to 28; the backfill covers more).
     */
    public static function recentDays(): int
    {
        $last = CollectorRun::query()->where(['platform' => 'meta', 'kind' => 'collect', 'status' => 'success', 'refreshed_recent_days' => true])->max('started_at');
        if ($last === null) {
            return self::RECENT_DAYS;
        }
        $minutes = (int) CarbonImmutable::parse($last)->diffInMinutes(now());
        if ($minutes < 55) { // four runs an hour, give or take a slow start
            return 0;
        }

        return (int) min(28, max(self::RECENT_DAYS, ceil($minutes / 1440) + self::RECENT_DAYS - 1));
    }

    /** Saves the account and a history row; returns its timezone. */
    private function account(string $account, CollectorRun $run): string
    {
        $data = $this->client->get($account, ['fields' => 'id,name,account_status,disable_reason,is_prepay_account,balance,amount_spent,spend_cap,currency,timezone_name']);
        $paise = fn (string $key) => isset($data[$key]) ? (int) $data[$key] : null;
        $timezone = Timezone::current($data['timezone_name'] ?? null);
        $values = [
            'account_status' => $data['account_status'] ?? null, 'disable_reason' => $data['disable_reason'] ?? null,
            'is_prepay_account' => $data['is_prepay_account'] ?? null, 'balance_paise' => $paise('balance'),
            'amount_spent_paise' => $paise('amount_spent'), 'spend_cap_paise' => $paise('spend_cap') ?: null,
            'currency' => $data['currency'] ?? null, 'timezone' => $timezone,
        ];
        AdAccount::updateOrCreate(['id' => $account], $values + ['platform' => 'meta', 'name' => $data['name'] ?? null, 'fetched_at' => now()]);
        DB::table('ad_account_history')->insert($values + ['ad_account_id' => $account, 'collector_run_id' => $run->id, 'recorded_at' => now()]);

        return $timezone;
    }

    /** Today's impressions so far for every campaign that is live or has shown ads today (0 counts: it's a signal). */
    private function snapshot(string $account, CollectorRun $run, string $today): int
    {
        $figures = DB::table('ad_insights_daily')->where('ad_account_id', $account)->where('date', $today)->groupBy('campaign_id')
            ->selectRaw('campaign_id, sum(impressions) as impressions, sum(spend) as spend')->get()->keyBy('campaign_id');
        $live = Campaign::with('adSets.ads')->where(['ad_account_id' => $account, 'status' => 'ACTIVE'])->get()
            ->filter(fn (Campaign $c) => in_array($c->currentStatus(), [CampaignStatus::Live, CampaignStatus::Ending], true))->pluck('id');

        $rows = $live->concat($figures->keys())->unique()->map(fn (string $id) => [
            'collector_run_id' => $run->id, 'campaign_id' => $id, 'date' => $today,
            'impressions' => (int) ($figures[$id]->impressions ?? 0), 'spend' => $figures[$id]->spend ?? 0, 'taken_at' => now(),
        ])->values()->all();
        DB::table('delivery_snapshots')->insert($rows);

        return count($rows);
    }
}

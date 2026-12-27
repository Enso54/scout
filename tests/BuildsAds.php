<?php

namespace Tests;

use App\Models\CollectorRun;
use Illuminate\Support\Facades\DB;

/** Rows as the collector would save them. Times are "from now" (null: none). */
trait BuildsAds
{
    protected function campaign(string $id, array $attrs = []): string
    {
        DB::table('campaigns')->insert($attrs + ['id' => $id, 'name' => "Campaign $id", 'objective' => 'OUTCOME_AWARENESS'] + $this->common());

        return $id;
    }

    protected function adSet(string $id, string $campaign, array $attrs = []): string
    {
        DB::table('ad_sets')->insert($attrs + ['id' => $id, 'campaign_id' => $campaign, 'name' => "Set $id", 'start_time' => now()->subDays(5), 'end_time' => now()->addDays(10)] + $this->common());

        return $id;
    }

    protected function ad(string $id, string $adSet, string $campaign, array $attrs = []): string
    {
        DB::table('ads')->insert($attrs + ['id' => $id, 'ad_set_id' => $adSet, 'campaign_id' => $campaign, 'name' => "Ad $id"] + $this->common());

        return $id;
    }

    /** A campaign "N" with ad set "N1" and ad "N11". */
    protected function wholeCampaign(string $id, array $campaign = [], array $adSet = [], array $ad = []): string
    {
        $this->campaign($id, $campaign);
        $this->adSet($id.'1', $id, $adSet);
        $this->ad($id.'11', $id.'1', $id, $ad);

        return $id;
    }

    /** A running Google Search campaign "N" with ad group "N1" and ad "N11"; Performance Max gets an asset group, no ad. */
    protected function googleCampaign(string $id, array $campaign = [], array $group = [], array $ad = []): string
    {
        $on = ['platform' => 'google', 'ad_account_id' => '4931823592', 'status' => 'ENABLED', 'effective_status' => 'ELIGIBLE'];
        $campaign += ['channel_type' => 'SEARCH', 'serving_status' => 'SERVING', 'objective' => null, 'start_time' => now()->subDays(5)];
        if (isset($campaign['status_reasons'])) {
            $campaign['status_reasons'] = json_encode($campaign['status_reasons']);
        }
        $this->campaign($id, $campaign + $on);
        $max = $campaign['channel_type'] === 'PERFORMANCE_MAX';
        $this->adSet($id.'1', $id, $group + ['type' => $max ? 'ASSET_GROUP' : 'SEARCH_STANDARD', 'start_time' => null, 'end_time' => null] + $on);
        if (! $max) {
            $this->ad($id.'11', $id.'1', $id, $ad + ['type' => 'RESPONSIVE_SEARCH_AD', 'approval_status' => 'APPROVED', 'review_status' => 'REVIEWED'] + $on);
        }

        return $id;
    }

    protected function googleInsight(string $campaign, string $date, array $attrs = []): void
    {
        $this->insight($campaign, $date, $attrs + ['platform' => 'google', 'ad_account_id' => '4931823592', 'reach' => 0, 'link_clicks' => 0, 'result_type' => null, 'results' => null, 'conversions' => 0, 'video_views' => 0]);
    }

    protected function insight(string $campaign, string $date, array $attrs = []): void
    {
        DB::table('ad_insights_daily')->insert($attrs + [
            'platform' => 'meta', 'ad_id' => $campaign.'11', 'ad_set_id' => $campaign.'1', 'campaign_id' => $campaign, 'ad_account_id' => 'act_1', 'date' => $date,
            'spend' => 100, 'impressions' => 1000, 'reach' => 900, 'clicks' => 10, 'link_clicks' => 5, 'result_type' => 'awareness', 'results' => 900, 'fetched_at' => now(),
        ]);
    }

    protected function successfulRun(array $attrs = []): CollectorRun
    {
        return CollectorRun::create($attrs + ['platform' => 'meta', 'kind' => 'collect', 'status' => 'success', 'started_at' => now()->subMinutes(6), 'finished_at' => now()->subMinutes(5)]);
    }

    private function common(): array
    {
        return ['platform' => 'meta', 'ad_account_id' => 'act_1', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE', 'first_seen_at' => now(), 'last_seen_at' => now()];
    }
}

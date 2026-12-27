<?php

namespace App\Google;

use App\Support\ObjectStore;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Saves Google's daily figures: per ad, and for Performance Max (which has no ads) per campaign, with the asset groups'
 * share kept apart in asset_group_insights_daily. Google counts money in millionths ("micros").
 */
class Insights
{
    public function __construct(private readonly GoogleClient $client) {}

    /** Fetches and saves the days from $since to $until (inclusive) and returns the number of rows. Safe to repeat. */
    public function collect(string $account, CarbonImmutable $since, CarbonImmutable $until, bool $performanceMax = true): int
    {
        // Fetched first, saved together: an error in between leaves no half-refreshed days.
        $ads = $this->client->search($account, Query::adDays($since, $until));
        $campaigns = $performanceMax ? $this->client->search($account, Query::performanceMaxDays($since, $until)) : [];
        $groups = $performanceMax ? $this->client->search($account, Query::assetGroupDays($since, $until)) : [];

        return DB::transaction(function () use ($account, $ads, $campaigns, $groups) {
            $this->addUnknownObjects($account, $ads, $campaigns, $groups);

            return $this->saveAds($account, $ads) + $this->saveCampaigns($account, $campaigns) + $this->saveAssetGroups($account, $groups);
        });
    }

    public function saveAds(string $account, array $rows, ?string $day = null): int
    {
        return $this->save($account, $rows, $day, fn (array $r) => ['level' => 'ad', 'ad_id' => $r['adGroupAd']['ad']['id'], 'ad_set_id' => $r['adGroup']['id']]);
    }

    /** Whole-campaign figures: only for Performance Max, or a campaign's ads would be counted twice. */
    public function saveCampaigns(string $account, array $rows, ?string $day = null): int
    {
        return $this->save($account, $rows, $day, fn (array $r) => ['level' => 'campaign', 'ad_id' => 'campaign-'.$r['campaign']['id'], 'ad_set_id' => '']);
    }

    public function saveAssetGroups(string $account, array $rows, ?string $day = null): int
    {
        $now = now();
        $rows = array_map(fn (array $r) => [
            'ad_set_id' => $r['assetGroup']['id'], 'date' => $day ?? $r['segments']['date'], 'campaign_id' => $r['campaign']['id'], 'ad_account_id' => $account, 'fetched_at' => $now,
        ] + self::figures($r['metrics'] ?? []), $this->shown($rows));
        self::upsert('asset_group_insights_daily', $rows, ['ad_set_id', 'date']);

        return count($rows);
    }

    private function save(string $account, array $rows, ?string $day, callable $key): int
    {
        $now = now();
        $rows = array_map(function (array $r) use ($account, $day, $key, $now) {
            $f = self::figures($r['metrics'] ?? []);

            return $key($r) + $f + [
                'platform' => 'google', 'date' => $day ?? $r['segments']['date'], 'ad_account_id' => $account, 'campaign_id' => $r['campaign']['id'],
                'ctr' => $f['impressions'] ? $f['clicks'] / $f['impressions'] * 100 : null,
                'cpc' => $f['clicks'] ? $f['spend'] / $f['clicks'] : null,
                'cpm' => $f['impressions'] ? $f['spend'] / $f['impressions'] * 1000 : null,
                'video_views' => (int) ($r['metrics']['videoTrueviewViews'] ?? 0), 'fetched_at' => $now,
            ];
        }, $this->shown($rows));
        self::upsert('ad_insights_daily', $rows, ['ad_id', 'date']);

        return count($rows);
    }

    /** Without the zeros of what didn't run. */
    private function shown(array $rows): array
    {
        return array_values(array_filter($rows, fn (array $r) => array_filter(self::figures($r['metrics'] ?? []))));
    }

    private static function figures(array $m): array
    {
        return [
            'spend' => round((int) ($m['costMicros'] ?? 0) / 1_000_000, 2), 'impressions' => (int) ($m['impressions'] ?? 0), 'clicks' => (int) ($m['clicks'] ?? 0),
            'conversions' => round((float) ($m['conversions'] ?? 0), 2), 'conversions_value' => round((float) ($m['conversionsValue'] ?? 0), 2),
        ];
    }

    private static function upsert(string $table, array $rows, array $key): void
    {
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table($table)->upsert($chunk, $key, array_values(array_diff(array_keys($chunk[0]), $key)));
        }
    }

    /** Names for what was deleted since (see ObjectStore::addUnknown). */
    private function addUnknownObjects(string $account, array $ads, array $campaigns, array $groups): void
    {
        $found = ['campaigns' => [], 'ad_sets' => [], 'ads' => []];
        foreach ([...$ads, ...$campaigns, ...$groups] as $r) {
            $campaign = $r['campaign']['id'];
            $found['campaigns'][$campaign] = ['id' => $campaign, 'name' => $r['campaign']['name'] ?? null, 'channel_type' => $r['campaign']['advertisingChannelType'] ?? null];
            if (isset($r['assetGroup'])) {
                $found['ad_sets'][$r['assetGroup']['id']] = ['id' => $r['assetGroup']['id'], 'name' => $r['assetGroup']['name'] ?? null, 'campaign_id' => $campaign, 'type' => Structure::ASSET_GROUP];
            } elseif (isset($r['adGroupAd'])) {
                $ad = $r['adGroupAd']['ad'];
                $found['ad_sets'][$r['adGroup']['id']] = ['id' => $r['adGroup']['id'], 'name' => $r['adGroup']['name'] ?? null, 'campaign_id' => $campaign, 'type' => null];
                $found['ads'][$ad['id']] = ['id' => $ad['id'], 'name' => Structure::adName($ad), 'campaign_id' => $campaign, 'ad_set_id' => $r['adGroup']['id'], 'type' => $ad['type'] ?? null];
            }
        }
        foreach ($found as $table => $rows) {
            ObjectStore::addUnknown('google', $account, $table, $rows, now());
        }
    }
}

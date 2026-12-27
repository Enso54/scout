<?php

namespace App\Meta;

use App\Support\Objective;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Fetches daily ad-level figures for a range of days and saves them, one page at a time. */
class Insights
{
    private const FIELDS = 'date_start,ad_id,ad_name,adset_id,adset_name,campaign_id,campaign_name,objective,spend,impressions,reach,'
        .'frequency,clicks,inline_link_clicks,ctr,cpc,cpm,actions';

    private const RANKINGS = ['quality_ranking', 'engagement_rate_ranking', 'conversion_rate_ranking'];

    /** Meta gives rankings for about six weeks; asking for them on older days only makes it three times slower. */
    private const RANKING_DAYS = 60;

    private const PAGE = 200;

    public function __construct(private readonly MetaClient $client) {}

    /** Saves the days from $since to $until (inclusive) and returns the number of rows. Safe to repeat. */
    public function collect(string $account, CarbonImmutable $since, CarbonImmutable $until): int
    {
        $rankings = $until->diffInDays(now()) <= self::RANKING_DAYS ? self::RANKINGS : [];
        try {
            $count = 0;
            foreach ($this->client->pages("{$account}/insights", [
                'level' => 'ad', 'time_increment' => 1, 'fields' => implode(',', [self::FIELDS, ...$rankings]), 'limit' => self::PAGE,
                'time_range' => ['since' => $since->toDateString(), 'until' => $until->toDateString()],
            ]) as $rows) {
                $this->save($account, $rows, $rankings);
                $count += count($rows);
            }

            return $count;
        } catch (RateLimitException $e) {
            throw $e;
        } catch (MetaException $e) {
            $days = (int) $since->diffInDays($until);
            if (! $e->isTooMuch() || $days < 1) {
                throw $e;
            }
            // Too much for one answer (or it kept timing out): halve the days. Rows already saved are simply updated.
            $middle = $since->addDays(intdiv($days, 2));

            return $this->collect($account, $since, $middle) + $this->collect($account, $middle->addDay(), $until);
        }
    }

    private function save(string $account, array $rows, array $rankings): void
    {
        $now = now();
        $this->addUnknownObjects($account, $rows, $now);

        $rows = array_map(function (array $r) use ($account, $now, $rankings) {
            $objective = Objective::of($r['objective'] ?? null);

            return [
                'platform' => 'meta', 'ad_id' => $r['ad_id'], 'date' => $r['date_start'], 'ad_account_id' => $account,
                'campaign_id' => $r['campaign_id'], 'ad_set_id' => $r['adset_id'],
                'spend' => $r['spend'] ?? 0, 'impressions' => $r['impressions'] ?? 0, 'reach' => $r['reach'] ?? 0,
                'frequency' => $r['frequency'] ?? null, 'clicks' => $r['clicks'] ?? 0, 'link_clicks' => $r['inline_link_clicks'] ?? 0,
                'ctr' => $r['ctr'] ?? null, 'cpc' => $r['cpc'] ?? null, 'cpm' => $r['cpm'] ?? null,
                'actions' => isset($r['actions']) ? json_encode($r['actions']) : null,
                'result_type' => $objective->value, 'results' => $objective->results($r),
                'fetched_at' => $now,
                // Left out when not asked for, so rankings saved earlier stay.
            ] + array_combine($rankings, array_map(fn (string $key) => isset($r[$key]) ? mb_substr($r[$key], 0, 40) : null, $rankings));
        }, $rows);
        $update = array_values(array_diff(array_keys($rows[0]), ['ad_id', 'date']));
        DB::table('ad_insights_daily')->upsert($rows, ['ad_id', 'date'], $update);
    }

    /**
     * Old figures can belong to ads that were deleted since, which Meta no longer lists. Keep their names, with the
     * status UNKNOWN (never live). Rows that exist are left alone.
     */
    private function addUnknownObjects(string $account, array $rows, \DateTimeInterface $now): void
    {
        $common = ['platform' => 'meta', 'ad_account_id' => $account, 'status' => 'UNKNOWN', 'effective_status' => 'UNKNOWN', 'first_seen_at' => $now, 'last_seen_at' => $now];
        $campaigns = $sets = $ads = [];
        foreach ($rows as $r) {
            $campaigns[$r['campaign_id']] = ['id' => $r['campaign_id'], 'name' => $r['campaign_name'] ?? null, 'objective' => $r['objective'] ?? null] + $common;
            $sets[$r['adset_id']] = ['id' => $r['adset_id'], 'name' => $r['adset_name'] ?? null, 'campaign_id' => $r['campaign_id']] + $common;
            $ads[$r['ad_id']] = ['id' => $r['ad_id'], 'name' => $r['ad_name'] ?? null, 'campaign_id' => $r['campaign_id'], 'ad_set_id' => $r['adset_id']] + $common;
        }
        DB::table('campaigns')->insertOrIgnore(array_values($campaigns));
        DB::table('ad_sets')->insertOrIgnore(array_values($sets));
        DB::table('ads')->insertOrIgnore(array_values($ads));
    }
}

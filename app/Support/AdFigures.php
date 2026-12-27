<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Sums over the collected daily figures (ad_insights_daily). Both days are included. */
final class AdFigures
{
    /** What every sum gives. Reach is not here: people reached on two days, or by two ads, would count twice. */
    public const SUMS = 'coalesce(sum(spend), 0) as spend, coalesce(sum(impressions), 0) as impressions, coalesce(sum(clicks), 0) as clicks, '
        .'coalesce(sum(link_clicks), 0) as link_clicks, coalesce(sum(results), 0) as results, '
        .'coalesce(sum(conversions), 0) as conversions, coalesce(sum(video_views), 0) as video_views';

    public static function query(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return DB::table('ad_insights_daily')->whereBetween('date', [$from->toDateString(), $to->toDateString()]);
    }

    /**
     * Sums for all platforms together, and for each platform that has figures.
     *
     * @return array{all: object, platforms: array<string, object>}
     */
    public static function totals(CarbonInterface $from, CarbonInterface $to): array
    {
        return [
            'all' => self::query($from, $to)->selectRaw(self::SUMS)->first(),
            'platforms' => self::per('platform', $from, $to)->all(),
        ];
    }

    /** An asset group's share of its Performance Max campaign, per asset group: detail, already in the campaign's sums. */
    public static function perAssetGroup(string $campaign, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return self::assetGroups($campaign, $from, $to)->groupBy('ad_set_id')
            ->selectRaw('ad_set_id, sum(spend) as spend, sum(impressions) as impressions, sum(clicks) as clicks, sum(conversions) as conversions')->get()->keyBy('ad_set_id');
    }

    public static function assetGroups(string $campaign, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return DB::table('asset_group_insights_daily')->where('campaign_id', $campaign)->whereBetween('date', [$from->toDateString(), $to->toDateString()]);
    }

    /** Sums per campaign, ad set, ad or day, keyed by that column. */
    public static function per(string $column, CarbonInterface $from, CarbonInterface $to, array $where = []): Collection
    {
        return self::query($from, $to)->where($where)->groupBy($column)->orderBy($column)->select($column)->selectRaw(self::SUMS)->get()->keyBy($column);
    }

    /**
     * Rupees spent per platform and month of a year.
     *
     * @return array<string, array<int, float>> platform => [1 => January, ...]
     */
    public static function spendByMonth(int $year): array
    {
        $rows = DB::table('ad_insights_daily')->whereBetween('date', ["$year-01-01", "$year-12-31"])
            ->selectRaw('platform, substr(date, 6, 2) as month, sum(spend) as spend')->groupBy('platform', 'month')->get();
        $out = [];
        foreach ($rows as $row) {
            $out[$row->platform][(int) $row->month] = (float) $row->spend;
        }

        return $out;
    }
}

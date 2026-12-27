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
    private const SUMS = 'coalesce(sum(spend), 0) as spend, coalesce(sum(impressions), 0) as impressions, coalesce(sum(clicks), 0) as clicks, '
        .'coalesce(sum(link_clicks), 0) as link_clicks, coalesce(sum(results), 0) as results';

    public static function query(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return DB::table('ad_insights_daily')->whereBetween('date', [$from->toDateString(), $to->toDateString()]);
    }

    public static function totals(CarbonInterface $from, CarbonInterface $to): object
    {
        return self::query($from, $to)->selectRaw(self::SUMS)->first();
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

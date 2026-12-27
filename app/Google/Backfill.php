<?php

namespace App\Google;

use App\Support\Timezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Daily history from scout.google.backfill_from up to yesterday, a month at a time (three requests), newest month
 * first. Each finished month is noted in backfill_chunks, so a stopped backfill carries on from there.
 */
class Backfill
{
    public function __construct(private readonly GoogleClient $client, private readonly Insights $insights) {}

    /**
     * @param  callable(string): void  $say
     * @return array{months: int, rows: int, reached: ?string, first_figures: ?string}
     */
    public function run(string $account, callable $say): array
    {
        $timezone = DB::table('ad_accounts')->where('id', $account)->value('timezone')
            ?? $this->client->search($account, Query::customer())[0]['customer']['timeZone'] ?? null;
        $timezone = Timezone::current($timezone);
        $yesterday = CarbonImmutable::yesterday($timezone);
        $oldest = CarbonImmutable::parse(config('scout.google.backfill_from'), $timezone);
        $months = $rows = 0;

        for ($month = $yesterday->startOfMonth(); $month->endOfMonth()->gte($oldest); $month = $month->subMonth()) {
            $since = $month->max($oldest);
            $until = $month->endOfMonth()->startOfDay()->min($yesterday);
            $done = DB::table('backfill_chunks')->where(['ad_account_id' => $account, 'month' => $month->toDateString()])->first();
            if ($done && substr($done->until, 0, 10) >= $until->toDateString() && substr($done->since, 0, 10) <= $since->toDateString()) {
                continue;
            }
            $count = $this->insights->collect($account, $since, $until);
            DB::table('backfill_chunks')->upsert([[
                'ad_account_id' => $account, 'month' => $month->toDateString(), 'since' => $since->toDateString(), 'until' => $until->toDateString(),
                'status' => 'done', 'rows' => $count, 'finished_at' => now(),
            ]], ['ad_account_id', 'month'], ['since', 'until', 'status', 'rows', 'finished_at']);
            $say($month->format('M Y').": {$count} rows");
            $months++;
            $rows += $count;
        }

        $day = fn (?string $d) => $d === null ? null : substr($d, 0, 10);

        return [
            'months' => $months, 'rows' => $rows,
            'reached' => $day(DB::table('backfill_chunks')->where('ad_account_id', $account)->min('since')),
            'first_figures' => $day(DB::table('ad_insights_daily')->where('ad_account_id', $account)->min('date')),
        ];
    }
}

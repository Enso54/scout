<?php

namespace App\Meta;

use App\Support\Timezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Daily ad-level history, a month at a time, newest month first, until Meta refuses (about 37 months back) or the
 * limit is reached. Each finished month is noted in backfill_chunks, so a stopped backfill carries on from there.
 */
class Backfill
{
    public function __construct(private readonly Insights $insights) {}

    /**
     * @param  callable(string): void  $say
     * @return array{months: int, rows: int, reached: ?string, first_figures: ?string}
     */
    public function run(string $account, callable $say): array
    {
        $timezone = Timezone::current(DB::table('ad_accounts')->where('id', $account)->value('timezone'));
        $yesterday = CarbonImmutable::yesterday($timezone);
        $oldest = CarbonImmutable::today($timezone)->subMonthsNoOverflow(config('scout.meta.backfill_months'));
        $months = $rows = 0;

        for ($month = $yesterday->startOfMonth(); $month->endOfMonth()->gte($oldest); $month = $month->subMonth()) {
            $since = $month->max($oldest)->startOfDay();
            $until = $month->endOfMonth()->startOfDay()->min($yesterday);
            $done = DB::table('backfill_chunks')->where(['ad_account_id' => $account, 'month' => $month->toDateString()])->first();
            if ($done?->status === 'refused') {
                break;
            }
            if ($done && substr($done->until, 0, 10) >= $until->toDateString()) {
                continue;
            }

            [$count, $from] = $this->month($account, $since, $until);
            DB::table('backfill_chunks')->upsert([[
                'ad_account_id' => $account, 'month' => $month->toDateString(), 'since' => ($from ?? $since)->toDateString(), 'until' => $until->toDateString(),
                'status' => $from ? 'done' : 'refused', 'rows' => $count, 'finished_at' => now(),
            ]], ['ad_account_id', 'month'], ['since', 'until', 'status', 'rows', 'finished_at']);
            if (! $from) {
                $say($month->format('M Y').': older than Meta keeps');
                break;
            }
            $say($month->format('M Y').": {$count} rows");
            $months++;
            $rows += $count;
        }

        $day = fn (?string $d) => $d === null ? null : substr($d, 0, 10);

        return [
            'months' => $months, 'rows' => $rows,
            'reached' => $day(DB::table('backfill_chunks')->where(['ad_account_id' => $account, 'status' => 'done'])->min('since')),
            'first_figures' => $day(DB::table('ad_insights_daily')->where('ad_account_id', $account)->min('date')),
        ];
    }

    /**
     * One month. The oldest one may start a day or two before Meta's limit: move the start up to 3 days on.
     *
     * @return array{int, ?CarbonImmutable} the rows and the first day accepted (null: refused)
     */
    private function month(string $account, CarbonImmutable $since, CarbonImmutable $until): array
    {
        for ($skip = 0; $skip <= 3 && $since->addDays($skip)->lte($until); $skip++) {
            try {
                return [$this->insights->collect($account, $since->addDays($skip), $until), $since->addDays($skip)];
            } catch (MetaException $e) {
                if (! $e->isTooOld()) {
                    throw $e;
                }
            }
        }

        return [0, null];
    }
}

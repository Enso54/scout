<?php

namespace Tests\Feature;

use App\Models\CollectorRun;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\FakesMeta;
use Tests\TestCase;

class MetaBackfillTest extends TestCase
{
    use FakesMeta;

    /** The ranges asked for, "since..until". */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 10:00:00');
        config(['scout.meta.backfill_months' => 3]);
    }

    /** Meta with one row on the first day of every range, unless $refuse answers instead. */
    private function history(?callable $refuse = null): void
    {
        $this->fakeMeta(['insights' => function (Request $r) use ($refuse) {
            $range = json_decode($r->data()['time_range'], true);
            $this->asked[] = "{$range['since']}..{$range['until']}";

            return ($refuse ? $refuse($range) : null) ?? Http::response(['data' => [$this->insightRow(['date_start' => $range['since']])]]);
        }]);
    }

    public function test_it_goes_back_month_by_month_up_to_yesterday(): void
    {
        $this->history();
        $this->artisan('scout:meta:backfill')->assertSuccessful();
        $this->assertGuest();

        $this->assertSame(['2026-12-01..2026-12-19', '2026-11-01..2026-11-30', '2026-10-01..2026-10-31', '2026-09-20..2026-09-30'], $this->asked);
        $this->assertSame(4, DB::table('ad_insights_daily')->count());
        $this->assertSame(['backfill', '2026-09-20'], [CollectorRun::sole()->kind, CollectorRun::sole()->stats['reached']]);
        // An ad Meta no longer lists keeps its name, and is never taken for live.
        $this->assertDatabaseHas('ads', ['id' => '111', 'name' => 'Ad', 'status' => 'UNKNOWN']);
    }

    public function test_it_carries_on_where_it_stopped(): void
    {
        $limited = true;
        $this->history(function (array $range) use (&$limited) {
            return $limited && $range['since'] === '2026-10-01' ? $this->metaError(17, 'User request limit reached') : null;
        });
        $this->artisan('scout:meta:backfill')->assertFailed();
        $this->assertSame('stopped', CollectorRun::sole()->status);

        [$limited, $this->asked] = [false, []];
        $this->artisan('scout:meta:backfill')->assertSuccessful();
        $this->assertSame(['2026-10-01..2026-10-31', '2026-09-20..2026-09-30'], $this->asked);

        // All done: nothing to ask. Next month: only the days since.
        $this->asked = [];
        $this->artisan('scout:meta:backfill')->assertSuccessful();
        $this->assertSame([], $this->asked);
        $this->travelTo('2027-01-03 10:00:00');
        $this->artisan('scout:meta:backfill')->assertSuccessful();
        $this->assertSame(['2027-01-01..2027-01-02', '2026-12-01..2026-12-31'], $this->asked);
    }

    public function test_it_records_where_meta_refused(): void
    {
        $this->history(fn (array $range) => $range['since'] < '2026-09-22' ? $this->metaError(3018, 'The start date of the time range cannot be beyond 37 months from the current date') : null);
        $this->artisan('scout:meta:backfill')->assertSuccessful();
        $this->assertSame('2026-09-22', CollectorRun::sole()->stats['reached']);

        DB::table('backfill_chunks')->delete();
        $this->history(fn (array $range) => $range['since'] < '2026-11-01' ? $this->metaError(3018) : null);
        $this->artisan('scout:meta:backfill')->assertSuccessful();
        $this->assertSame('2026-11-01', CollectorRun::latest('id')->first()->stats['reached']);
        $this->assertDatabaseHas('backfill_chunks', ['month' => '2026-10-01', 'status' => 'refused']);
    }

    public function test_too_much_data_is_asked_for_in_halves(): void
    {
        $this->travelTo('2026-12-05 10:00:00');
        config(['scout.meta.backfill_months' => 1]);
        $this->history(fn (array $range) => $range === ['since' => '2026-11-05', 'until' => '2026-11-30']
            ? $this->metaError(100, 'Too many rows', more: ['error_subcode' => 1487534]) : null);
        $this->artisan('scout:meta:backfill')->assertSuccessful();

        $this->assertSame(['2026-12-01..2026-12-04', '2026-11-05..2026-11-30', '2026-11-05..2026-11-17', '2026-11-18..2026-11-30'], $this->asked);
    }
}

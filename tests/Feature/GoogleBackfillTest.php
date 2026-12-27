<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CollectorRun;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Tests\FakesGoogle;
use Tests\TestCase;

class GoogleBackfillTest extends TestCase
{
    use FakesGoogle;

    /** The ranges asked for, "since..until", once per month. */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 10:00:00');
        config(['scout.google.backfill_from' => '2026-10-15']);
        $this->fakeGoogle(['customer' => [['customer' => ['timeZone' => 'Asia/Calcutta']]]] + array_fill_keys(['ads_days', 'campaigns_days', 'asset_groups_days'], fn (Request $r) => $this->day($r)));
    }

    /** One row on the first day of the range. */
    private function day(Request $r)
    {
        preg_match("/BETWEEN '(.+)' AND '(.+)'/", $r['query'], $m);
        $this->asked[] = "$m[1]..$m[2]";
        $row = match ($this->kind($r['query'])) {
            'ads_days' => $this->adRow(), 'campaigns_days' => $this->campaignRow(['id' => '2', 'name' => 'Max', 'advertisingChannelType' => 'PERFORMANCE_MAX']), default => $this->assetGroupRow(),
        };

        return $this->stream([['segments' => ['date' => $m[1]]] + $row]);
    }

    public function test_it_goes_back_month_by_month_to_the_first_day(): void
    {
        $this->artisan('scout:google:backfill')->assertSuccessful();

        $this->assertSame(['2026-12-01..2026-12-19', '2026-11-01..2026-11-30', '2026-10-15..2026-10-31'], array_values(array_unique($this->asked)));
        $this->assertSame([6, 3], [DB::table('ad_insights_daily')->count(), DB::table('asset_group_insights_daily')->count()]);
        $run = CollectorRun::sole();
        $this->assertSame(['google', 'backfill', 'success', 10, '2026-10-15'], [$run->platform, $run->kind, $run->status, $run->api_calls, $run->stats['reached']]);
        // Known only from old figures: named, never live.
        $this->assertDatabaseHas('ads', ['id' => '111', 'name' => 'Best Neuro Hospital', 'status' => 'UNKNOWN']);
        $this->assertSame('ended', Campaign::find('2')->currentStatus()->value);
    }

    public function test_the_cap_stops_it_and_it_carries_on_later(): void
    {
        config(['scout.google.daily_cap' => 5]); // the customer, one month, and one query of the next
        $this->artisan('scout:google:backfill')->assertFailed();
        $this->assertSame('stopped', CollectorRun::sole()->status);
        $this->assertSame(1, DB::table('backfill_chunks')->count());
        $this->assertSame(0, DB::table('ad_insights_daily')->where('date', '2026-11-01')->count()); // no half month

        config(['scout.google.daily_cap' => 2000]);
        $this->asked = [];
        $this->artisan('scout:google:backfill')->assertSuccessful();
        $this->assertSame(['2026-11-01..2026-11-30', '2026-10-15..2026-10-31'], array_values(array_unique($this->asked)));

        $this->asked = [];
        $this->artisan('scout:google:backfill')->assertSuccessful();
        $this->assertSame([], $this->asked);
    }
}

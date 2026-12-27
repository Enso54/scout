<?php

namespace Tests\Feature;

use App\Meta\Insights;
use App\Models\AdAccount;
use App\Models\AdSet;
use App\Models\Campaign;
use App\Models\CollectorRun;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\FakesMeta;
use Tests\TestCase;

class MetaCollectTest extends TestCase
{
    use FakesMeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 10:07:00');
    }

    public function test_a_run_saves_the_account_structure_figures_and_snapshot(): void
    {
        $this->fakeMeta($this->structure() + ['insights' => [$this->insightRow()]]);
        $this->artisan('scout:meta:collect')->assertSuccessful();

        $this->assertGuest(); // the scheduler has no user
        $account = AdAccount::sole();
        $this->assertSame([723041, 10399714, 20000000], [$account->balance_paise, $account->amount_spent_paise, $account->spend_cap_paise]);
        $this->assertSame('Asia/Kolkata', $account->timezone); // Meta said Asia/Calcutta, which Ubuntu may not know
        $this->assertDatabaseHas('ad_account_history', ['ad_account_id' => 'act_1', 'balance_paise' => 723041]);
        $set = AdSet::sole();
        $this->assertSame(40000, $set->daily_budget_paise);
        $this->assertNull($set->lifetime_budget_paise);
        $this->assertSame('2026-12-01 10:00', $set->start_time->format('Y-m-d H:i')); // 04:30 UTC in India time
        $this->assertNull($set->end_time);

        $row = DB::table('ad_insights_daily')->sole();
        $this->assertEquals(123.45, $row->spend); // rupees, not paise
        $this->assertEquals([7, 40, 'engagement', 'AVERAGE'], [$row->link_clicks, $row->results, $row->result_type, $row->quality_ranking]);
        $this->assertCount(2, json_decode($row->actions, true));

        $this->assertDatabaseHas('delivery_snapshots', ['campaign_id' => '1', 'impressions' => 1000, 'date' => '2026-12-20']);
        $run = CollectorRun::sole();
        $this->assertSame(['meta', 'collect', 'success', 5, null, true], [$run->platform, $run->kind, $run->status, $run->api_calls, $run->error, $run->refreshed_recent_days]);
    }

    public function test_no_spending_limit_is_null_not_zero(): void
    {
        $this->fakeMeta(['account' => $this->account(['spend_cap' => '0'])]);
        $this->artisan('scout:meta:collect')->assertSuccessful();
        $this->assertNull(AdAccount::sole()->spend_cap_paise);
    }

    public function test_running_again_updates_the_same_rows(): void
    {
        $this->fakeMeta($this->structure() + ['insights' => [$this->insightRow()]]);
        $this->artisan('scout:meta:collect');
        $this->travel(15)->minutes();
        $this->meta['insights'] = [$this->insightRow(['spend' => '200.00', 'impressions' => '1500'])];
        $this->artisan('scout:meta:collect');

        $this->assertSame([1, 1, 1, 1, 1, 0], [Campaign::count(), AdSet::count(), DB::table('ads')->count(), AdAccount::count(), DB::table('ad_insights_daily')->count(), DB::table('ad_changes')->count()]);
        $this->assertEquals(200, DB::table('ad_insights_daily')->value('spend'));
        $this->assertSame(['10:07', '10:22'], [Campaign::sole()->first_seen_at->format('H:i'), Campaign::sole()->last_seen_at->format('H:i')]);
        $this->assertSame(2, DB::table('ad_account_history')->count());
        $this->assertEquals([1000, 1500], DB::table('delivery_snapshots')->orderBy('id')->pluck('impressions')->all());
    }

    public function test_rankings_are_not_asked_for_on_old_days_and_saved_ones_stay(): void
    {
        $this->fakeMeta(['insights' => [$this->insightRow(['date_start' => '2026-10-01'])]]);
        $insights = app(Insights::class);
        $day = CarbonImmutable::parse('2026-10-01');
        $insights->collect('act_1', $day, $day->addDays(30)); // 50 days ago: asked for
        $this->meta['insights'] = [array_diff_key($this->insightRow(['date_start' => '2026-10-01', 'spend' => '150']), ['quality_ranking' => 1])];
        $insights->collect('act_1', $day, $day->addDays(10)); // 70 days ago: not

        Http::assertSentInOrder([
            fn (Request $r) => str_contains($r['fields'], 'quality_ranking'),
            fn (Request $r) => ! str_contains($r['fields'], 'quality_ranking'),
        ]);
        $row = DB::table('ad_insights_daily')->sole();
        $this->assertEquals([150, 'AVERAGE'], [$row->spend, $row->quality_ranking]);
    }

    public function test_status_and_end_time_changes_are_noted(): void
    {
        $this->fakeMeta($this->structure());
        $this->artisan('scout:meta:collect');
        $this->travel(15)->minutes();
        $this->meta = $this->structure(['name' => 'Renamed'], ['end_time' => '2026-12-31T04:30:00+0000'], ['effective_status' => 'DISAPPROVED']);
        $this->artisan('scout:meta:collect');

        $changes = DB::table('ad_changes')->orderBy('id')->get()->map(fn ($c) => [$c->entity_type, $c->entity_id, $c->field, $c->old_value, $c->new_value])->all();
        $this->assertSame([
            ['ad_sets', '11', 'end_time', null, '2026-12-31 10:00:00'],
            ['ads', '111', 'effective_status', 'ACTIVE', 'DISAPPROVED'],
        ], $changes);
    }

    public function test_what_meta_no_longer_lists_is_marked_deleted_once(): void
    {
        $this->fakeMeta($this->structure());
        $this->artisan('scout:meta:collect');
        $this->meta['ads'] = [];
        foreach ([1, 2] as $_) {
            $this->travel(15)->minutes();
            $this->artisan('scout:meta:collect');
        }

        $this->assertDatabaseHas('ads', ['id' => '111', 'status' => 'DELETED']);
        $this->assertDatabaseHas('campaigns', ['id' => '1', 'status' => 'ACTIVE']);
        $this->assertSame(1, DB::table('ad_changes')->where('new_value', 'DELETED')->count());
    }

    public function test_a_list_that_breaks_off_marks_nothing_deleted(): void
    {
        $this->fakeMeta($this->structure());
        $this->artisan('scout:meta:collect');
        $this->travel(15)->minutes();
        $this->meta['ads'] = fn (Request $r) => isset($r->data()['after']) ? $this->metaError(100)
            : Http::response(['data' => [['id' => '999', 'campaign_id' => '1', 'adset_id' => '11', 'name' => 'Other']], 'paging' => ['cursors' => ['after' => 'A'], 'next' => 'x']]);
        $this->artisan('scout:meta:collect')->assertFailed();

        $this->assertDatabaseHas('ads', ['id' => '111', 'status' => 'ACTIVE']);
    }

    public function test_recent_days_are_refreshed_once_an_hour_and_further_back_after_missed_runs(): void
    {
        $since = [];
        $this->fakeMeta(['insights' => function (Request $r) use (&$since) {
            $since[] = json_decode($r->data()['time_range'], true)['since'];

            return Http::response(['data' => []]);
        }]);
        foreach ([0, 15, 45, 5 * 24 * 60] as $minutes) {
            $this->travel($minutes)->minutes();
            $this->artisan('scout:meta:collect');
        }

        // First run; 15 minutes later (today only); an hour after the first; five days later (every day missed).
        $this->assertSame(['2026-12-17', '2026-12-20', '2026-12-17', '2026-12-18'], $since);
    }

    public function test_a_rate_limit_stops_the_run_and_records_why(): void
    {
        $this->fakeMeta(['account' => fn () => Http::response($this->account(), 200, ['x-ad-account-usage' => json_encode(['acc_id_util_pct' => 98])])]);
        $this->artisan('scout:meta:collect')->assertFailed();

        $run = CollectorRun::sole();
        $this->assertSame(['stopped', 1], [$run->status, $run->api_calls]);
        $this->assertStringContainsString('98% used', $run->error);
    }

    public function test_no_token_secret_or_address_reaches_logs_output_or_the_database(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
            $logged[] = $e->message.json_encode($e->context);
        });
        $proof = hash_hmac('sha256', self::TOKEN, self::APP_SECRET);
        $this->fakeMeta($this->structure() + ['insights' => fn () => $this->metaError(100, 'Bad request https://graph.facebook.com/v26.0/act_1/insights?access_token='.self::TOKEN."&appsecret_proof=$proof and ".self::TOKEN.' '.self::APP_SECRET)]);
        $output = Artisan::call('scout:meta:collect') === 1 ? Artisan::output() : $this->fail();

        $kept = collect(['collector_runs', 'campaigns', 'ad_sets', 'ads', 'ad_accounts', 'ad_account_history'])->map(fn ($t) => DB::table($t)->get()->toJson())->implode('');
        $this->assertStringContainsString('error 100', CollectorRun::sole()->error);
        $this->assertNotEmpty($logged);
        foreach ([self::TOKEN, self::APP_SECRET, $proof, 'graph.facebook.com'] as $secret) {
            $this->assertStringNotContainsString($secret, stripslashes($kept.$output.implode('', $logged)));
        }
    }

    public function test_it_runs_four_times_an_hour_and_never_twice_at_once(): void
    {
        $event = collect(app(Schedule::class)->events())->sole(fn ($e) => str_contains($e->command, 'scout:meta:collect'));
        $this->assertSame('7,22,37,52 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);

        $this->fakeMeta();
        $lock = fopen(config('scout.meta.lock_dir').'/scout-meta-collect.lock', 'c');
        flock($lock, LOCK_EX);
        $this->artisan('scout:meta:collect')->expectsOutput('Already running.');
        Http::assertNothingSent();
        fclose($lock);
        $this->artisan('scout:meta:collect')->assertSuccessful();
    }

    public function test_a_run_that_was_cut_off_is_closed_by_the_next(): void
    {
        $dead = CollectorRun::create(['platform' => 'meta', 'kind' => 'collect', 'status' => 'running', 'started_at' => now()->subMinutes(20)]);
        $this->fakeMeta();
        $this->artisan('scout:meta:collect')->assertSuccessful();
        $this->assertSame('failed', $dead->fresh()->status);
    }
}

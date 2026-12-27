<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\AdAccount;
use App\Models\AdSet;
use App\Models\Campaign;
use App\Models\CollectorRun;
use App\Models\ConversionAction;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\FakesGoogle;
use Tests\TestCase;

class GoogleCollectTest extends TestCase
{
    use FakesGoogle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 10:09:00');
    }

    public function test_a_run_saves_the_customer_campaigns_ads_figures_and_snapshot(): void
    {
        $this->fakeGoogle($this->googleAccount());
        $this->artisan('scout:google:collect')->assertSuccessful();

        $account = AdAccount::sole();
        $this->assertSame([self::CUSTOMER, 'google', 'ENABLED', 'INR', 'Asia/Kolkata'], [$account->id, $account->platform, $account->status, $account->currency, $account->timezone]);
        $this->assertDatabaseHas('ad_account_history', ['ad_account_id' => self::CUSTOMER, 'status' => 'ENABLED']);
        $campaign = Campaign::find('1');
        $this->assertSame(['google', 'SEARCH', 'SERVING', 'ELIGIBLE', 50000, null], [$campaign->platform, $campaign->channel_type, $campaign->serving_status, $campaign->effective_status, $campaign->daily_budget_paise, $campaign->end_time]);
        $this->assertSame('2026-12-01 09:30', $campaign->start_time->format('Y-m-d H:i'));
        $this->assertSame(['Best Neuro Hospital', 'APPROVED', '11'], [Ad::sole()->name, Ad::sole()->approval_status, Ad::sole()->ad_set_id]);
        $this->assertSame(['11' => 'SEARCH_STANDARD', '21' => 'ASSET_GROUP'], AdSet::orderBy('id')->pluck('type', 'id')->all());

        // Performance Max at campaign level; the Search campaign only through its ad, so nothing counts twice.
        $rows = DB::table('ad_insights_daily')->orderBy('campaign_id')->get();
        $this->assertSame([['ad', '111'], ['campaign', 'campaign-2']], $rows->map(fn ($r) => [$r->level, $r->ad_id])->all());
        $this->assertEquals([123.46, 50], $rows->pluck('spend')->all()); // micros, to the paisa
        $this->assertEquals([1.5, 7, 2, 6.173], [$rows[0]->conversions, $rows[0]->video_views, $rows[0]->ctr, $rows[0]->cpc]);
        $this->assertEquals(50, DB::table('asset_group_insights_daily')->sole()->spend);

        $this->assertSame(2, DB::table('delivery_snapshots')->where('impressions', 1000)->count());
        $run = CollectorRun::sole();
        $this->assertSame(['google', 'collect', 'success', 8, true, true], [$run->platform, $run->kind, $run->status, $run->api_calls, $run->refreshed_recent_days, $run->refreshed_lists]);
    }

    public function test_an_ordinary_run_needs_three_requests_and_the_rest_come_hourly_and_daily(): void
    {
        $this->fakeGoogle($this->googleAccount());
        $asked = [];
        foreach ([0, 15, 45, 24 * 60] as $minutes) {
            $this->travel($minutes)->minutes();
            $this->queries = [];
            $this->artisan('scout:google:collect')->assertSuccessful();
            $asked[] = $this->queries;
        }
        $every = ['campaigns', 'ads', 'asset_groups'];
        $hourly = ['ads_days', 'campaigns_days', 'asset_groups_days'];
        $daily = ['ad_groups', 'conversion_actions'];
        $this->assertSame([[...$every, ...$hourly, ...$daily], $every, [...$every, ...$hourly], [...$every, ...$hourly, ...$daily]], $asked);
        $this->assertSame([2, 2], [Campaign::count(), DB::table('ad_insights_daily')->where('date', '2026-12-20')->count()]);
    }

    public function test_without_performance_max_its_queries_are_not_sent(): void
    {
        $this->fakeGoogle(['campaigns' => [$this->campaignRow()], 'ads' => [$this->adRow()]]);
        $this->artisan('scout:google:collect')->assertSuccessful();
        $this->assertSame(['campaigns', 'ads', 'ads_days', 'ad_groups', 'conversion_actions'], $this->queries);
    }

    public function test_the_recent_days_are_refreshed(): void
    {
        $this->fakeGoogle($this->googleAccount() + ['ads_days' => function (Request $r) {
            $this->assertStringContainsString("segments.date BETWEEN '2026-12-17' AND '2026-12-19'", $r['query']);

            return $this->stream([$this->adRow([], ['segments' => ['date' => '2026-12-18'], 'metrics' => $this->metrics(1_000_000)])]);
        }]);
        $this->artisan('scout:google:collect')->assertSuccessful();
        $this->assertEquals(1, DB::table('ad_insights_daily')->where(['ad_id' => '111', 'date' => '2026-12-18'])->value('spend'));
    }

    public function test_changes_are_noted_and_missing_things_marked_deleted(): void
    {
        $this->fakeGoogle($this->googleAccount());
        $this->artisan('scout:google:collect');
        $this->travel(15)->minutes();
        $this->google['campaigns'][0]['campaign'] = ['status' => 'PAUSED', 'primaryStatus' => 'PAUSED', 'primaryStatusReasons' => ['CAMPAIGN_PAUSED', 'UNKNOWN'], 'endDateTime' => '2026-12-31 23:59:59'] + $this->google['campaigns'][0]['campaign'];
        $this->google['ads'][0]['adGroupAd']['policySummary']['approvalStatus'] = 'DISAPPROVED';
        $this->google['asset_groups'] = [];
        $this->artisan('scout:google:collect');

        $changes = DB::table('ad_changes')->get()->map(fn ($c) => "$c->entity_type $c->entity_id $c->field: $c->old_value > $c->new_value")->sort()->values()->all();
        $this->assertSame([
            'ad_sets 21 status: ENABLED > DELETED', 'ads 111 approval_status: APPROVED > DISAPPROVED', 'campaigns 1 effective_status: ELIGIBLE > PAUSED',
            'campaigns 1 end_time:  > 2026-12-31 23:59:59', 'campaigns 1 status: ENABLED > PAUSED',
        ], $changes);
        $this->assertSame(['CAMPAIGN_PAUSED'], Campaign::find('1')->status_reasons);
        $this->assertSame('ENABLED', AdSet::find('11')->status);
    }

    public function test_metas_rows_are_left_alone(): void
    {
        DB::table('campaigns')->insert(['id' => '120', 'platform' => 'meta', 'ad_account_id' => 'act_1', 'status' => 'ACTIVE', 'first_seen_at' => now()->subDay(), 'last_seen_at' => now()->subDay()]);
        $this->fakeGoogle($this->googleAccount());
        $this->artisan('scout:google:collect')->assertSuccessful();
        $this->assertSame('ACTIVE', Campaign::find('120')->status);
    }

    public function test_conversion_actions(): void
    {
        $action = fn (string $id, array $metrics) => ['conversionAction' => ['id' => $id, 'name' => "Action $id", 'status' => 'ENABLED', 'type' => 'WEBPAGE', 'category' => 'SUBMIT_LEAD_FORM', 'primaryForGoal' => true, 'includeInConversionsMetric' => true], 'metrics' => $metrics];
        $this->fakeGoogle($this->googleAccount() + ['conversion_actions' => [
            $action('5', ['conversionLastReceivedRequestDateTime' => '2026-12-19 21:01:29.068278', 'conversionLastConversionDate' => '2026-12-19']),
            $action('6', ['conversionLastReceivedRequestDateTime' => '1970-01-01 05:30:00']),
        ]]);
        $this->artisan('scout:google:collect')->assertSuccessful();
        $this->assertSame([true, false], ConversionAction::orderBy('id')->get()->map->isRecording()->all());
        $this->assertSame('2026-12-19 21:01', ConversionAction::find('5')->last_received_at->format('Y-m-d H:i'));
        $this->assertNull(ConversionAction::find('6')->last_received_at);
    }

    public function test_an_account_without_campaigns(): void
    {
        $this->fakeGoogle(['customer' => [['customer' => $this->campaignRow()['customer']]]]);
        $this->artisan('scout:google:collect')->assertSuccessful();
        $this->assertSame('Dr.Vanchilingam Hospital', AdAccount::sole()->name);
    }

    public function test_the_daily_cap_stops_a_run_cleanly(): void
    {
        config(['scout.google.daily_cap' => 2]);
        $this->fakeGoogle($this->googleAccount());
        $this->artisan('scout:google:collect')->assertFailed();
        $run = CollectorRun::sole();
        $this->assertSame(['stopped', 2, false], [$run->status, $run->api_calls, $run->refreshed_lists]);
        $this->assertStringContainsString("Scout's own daily cap", $run->error);
        $this->assertSame(0, DB::table('ad_changes')->count());
    }

    public function test_resource_exhausted_is_recorded(): void
    {
        $this->fakeGoogle(['ads' => fn () => $this->googleError(429, 'RESOURCE_EXHAUSTED', 'quotaError', 'RESOURCE_EXHAUSTED')] + $this->googleAccount());
        $this->artisan('scout:google:collect')->assertFailed();
        $run = CollectorRun::sole();
        $this->assertSame('stopped', $run->status);
        $this->assertStringContainsString('RESOURCE_EXHAUSTED', $run->error);
        $this->assertStringContainsString('REQ42', $run->error);
    }

    public function test_no_token_or_secret_reaches_logs_output_or_the_database(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
            $logged[] = $e->message.json_encode($e->context);
        });
        $leak = 'Bad https://googleads.googleapis.com/v26?access_token='.self::ACCESS.' refresh_token='.self::REFRESH.' '.self::CLIENT_SECRET;
        $this->fakeGoogle(['ads' => fn () => $this->googleError(400, 'INVALID_ARGUMENT', 'queryError', 'BAD', $leak)] + $this->googleAccount());
        $this->assertSame(1, Artisan::call('scout:google:collect'));

        $kept = collect(['collector_runs', 'campaigns', 'ad_accounts', 'ad_account_history', 'api_usage', 'cache'])->map(fn ($t) => DB::table($t)->get()->toJson(JSON_UNESCAPED_SLASHES))->implode('');
        $all = $kept.Artisan::output().implode('', $logged);
        $this->assertStringContainsString('BAD', CollectorRun::sole()->error);
        $this->assertNotEmpty($logged);
        foreach ([self::ACCESS, self::REFRESH, self::CLIENT_SECRET, 'googleapis.com'] as $secret) {
            $this->assertStringNotContainsString($secret, stripslashes($all));
        }
    }

    public function test_the_schedule_and_the_lock(): void
    {
        $event = collect(app(Schedule::class)->events())->sole(fn ($e) => str_contains($e->command, 'scout:google:collect'));
        $this->assertSame('9,24,39,54 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);

        $this->fakeGoogle();
        $lock = fopen(config('scout.lock_dir').'/scout-google-collect.lock', 'c');
        flock($lock, LOCK_EX);
        $this->artisan('scout:google:collect')->expectsOutput('Already running.');
        Http::assertNothingSent();
        fclose($lock);
    }
}

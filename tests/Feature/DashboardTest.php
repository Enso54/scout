<?php

namespace Tests\Feature;

use App\Livewire\Analytics;
use App\Livewire\CampaignPage;
use App\Livewire\Campaigns;
use App\Livewire\Overview;
use App\Models\AdAccount;
use App\Models\AuditLog;
use App\Models\CampaignSetting;
use App\Support\Format;
use App\Support\Objective;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\BuildsAds;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use BuildsAds;

    private const ALWAYS_ON = '120240123008670142';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 10:00:00');
        $this->actingAs($this->user());
    }

    public function test_the_overview(): void
    {
        $this->successfulRun();
        AdAccount::create(['id' => 'act_1', 'platform' => 'meta', 'account_status' => 3, 'balance_paise' => 723041, 'amount_spent_paise' => 10000000, 'spend_cap_paise' => 20000000, 'fetched_at' => now()]);
        $this->insight('1', '2026-12-05', ['spend' => 150000, 'impressions' => 1234567, 'clicks' => 4321]);
        $this->insight('1', '2026-11-05', ['spend' => 2500.50]);
        $this->insight('1', '2025-12-31', ['spend' => 99999]);

        $this->get('/')->assertOk()->assertSee('<title>Overview · Scout</title>', false)
            ->assertSee('updated 5m ago')->assertSee('₹1,50,000')->assertSee('₹2,501')->assertSee('₹1,52,501')->assertDontSee('99,999')
            ->assertSee('12,34,567')->assertSee('4,321')
            ->assertSee('50.0%')->assertSee('₹1,00,000 of ₹2,00,000')
            // ₹1,00,000 left at ₹5,000 a day (₹1,50,000 in the last 30 days) is 20 days.
            ->assertSee('9 Jan 2027')
            ->assertSee('Unsettled (payment due)')->assertSee('window.scoutChart', false);
    }

    public function test_the_pages_say_when_there_is_nothing_yet(): void
    {
        $this->get('/')->assertOk()->assertSee('nothing collected yet')->assertSee('No figures yet');
        $this->get('/campaigns')->assertOk()->assertSee('No campaigns yet');
        $this->get('/analytics')->assertOk()->assertSee('No ads to rank');
    }

    public function test_freshness_warns_about_old_figures_and_shows_a_failed_run(): void
    {
        $this->successfulRun(['finished_at' => now()->subHours(2)]);
        $this->successfulRun(['status' => 'failed', 'error' => 'Could not reach Meta']);
        $this->get('/campaigns')->assertSee('(out of date)')->assertSee('Could not reach Meta');
    }

    public function test_loading_and_error_states(): void
    {
        $this->assertStringContainsString('aria-busy="true"', (new Overview)->placeholder()->render());

        Schema::rename('ad_insights_daily', 'gone');
        foreach ([Overview::class, Campaigns::class, Analytics::class] as $page) {
            Livewire::test($page)->assertOk()->assertSee('Retry')->assertDontSee('SQLSTATE');
        }
    }

    public function test_campaigns_open_on_what_runs_now_and_filter(): void
    {
        $this->wholeCampaign('1', ['name' => 'Runs on']);
        $this->wholeCampaign('2', ['name' => 'Ends soon', 'objective' => 'OUTCOME_LEADS'], ['end_time' => now()->addDay()]);
        $this->wholeCampaign('3', ['name' => 'Long over'], ['end_time' => now()->subYear()]);
        $this->insight('1', '2026-12-19', ['spend' => 1234]);
        $this->insight('1', '2026-12-20', ['spend' => 77]);

        $this->get('/campaigns')->assertOk()->assertSee('Runs on')->assertSee('Ends soon')->assertSee('Ending within 48h')->assertDontSee('Long over')->assertSee('₹1,234');
        Livewire::test(Campaigns::class)
            ->set('range', 'today')->assertSee('₹77')->assertDontSee('₹1,234')
            ->set('range', 'month')->assertSee('₹1,311')
            ->set('range', 'custom')->set('from', '2026-12-20')->set('to', '2026-12-19')->assertSee('₹1,311')
            ->set('from', 'rubbish')->assertOk()
            ->set('status', 'ended')->assertSee('Long over')->assertDontSee('Runs on')
            ->set('objective', 'leads')->assertSee('No campaigns match')
            ->call('showAll')->assertSee('Long over')->assertSee('Runs on');
    }

    public function test_a_campaigns_page_with_its_ads_day_by_day(): void
    {
        $this->wholeCampaign('1', ['name' => 'Runs on'], [], ['review_feedback' => json_encode(['global' => ['Rule' => 'Not allowed here']])]);
        $this->wholeCampaign('2');
        $this->insight('1', '2026-12-18', ['spend' => 55.5, 'cpm' => 41.25]);

        $this->get('/campaigns/1')->assertOk()->assertSee('Runs on')->assertSee('Set 11')->assertSee('Ad 111')->assertSee('18 Dec 2026')->assertSee('₹55.50')->assertSee('Not allowed here')->assertDontSee('₹41.25');
        Livewire::test(CampaignPage::class, ['campaign' => '1'])->call('toggleAd', '111')->assertSee('₹41.25')->call('toggleAd', '111')->assertDontSee('₹41.25');
        $this->get('/campaigns/404')->assertNotFound();
    }

    public function test_always_on_is_kept_and_audited(): void
    {
        $this->wholeCampaign('1', ['name' => 'Runs on']);
        $page = Livewire::test(CampaignPage::class, ['campaign' => '1'])->assertSee('Always-on: no')->call('toggleAlwaysOn')->assertSee('Always-on: yes');
        $this->assertTrue(CampaignSetting::find('1')->always_on);
        $this->assertSame(['campaign_id' => '1', 'name' => 'Runs on', 'always_on' => 'on'], AuditLog::where('action', 'campaign_always_on')->sole()->data);

        $page->call('toggleAlwaysOn')->assertSee('Always-on: no');
        $entry = AuditLog::where('action', 'campaign_always_on')->latest('id')->first();
        $this->assertSame(['off', 'Timothy', 'Campaign always-on switched'], [$entry->data['always_on'], $entry->user_name, $entry->label()]);
    }

    public function test_only_the_right_one_of_two_campaigns_with_one_name_starts_always_on(): void
    {
        $this->assertSame([self::ALWAYS_ON], CampaignSetting::where('always_on', true)->pluck('campaign_id')->all());
    }

    public function test_best_and_worst_ads(): void
    {
        // Seven awareness ads costing ₹1,000 for 1,000 to 7,000 reach, one with none, one that spent too little.
        foreach (range(1, 7) as $i) {
            $this->wholeCampaign("$i", ['name' => "Campaign no $i"], [], ['name' => "Awareness ad $i"]);
            $this->insight("$i", '2026-12-10', ['spend' => 1000, 'results' => $i * 1000, 'quality_ranking' => 'BELOW_AVERAGE_35', 'engagement_rate_ranking' => 'AVERAGE', 'conversion_rate_ranking' => 'UNKNOWN']);
        }
        $this->wholeCampaign('8', [], [], ['name' => 'Awareness ad 8']);
        $this->insight('8', '2026-12-10', ['spend' => 600, 'results' => 0]);
        $this->wholeCampaign('9', [], [], ['name' => 'Too small']);
        $this->insight('9', '2026-12-10', ['spend' => 499]);
        // Traffic, only within the last 3 months.
        $this->wholeCampaign('10', ['objective' => 'OUTCOME_TRAFFIC'], [], ['name' => 'Traffic ad']);
        $this->insight('10', '2026-10-10', ['spend' => 800, 'impressions' => 10000, 'link_clicks' => 200, 'results' => 200]);

        $this->get('/analytics')->assertOk()->assertDontSee('Too small')->assertDontSee('Traffic ad')
            ->assertSeeInOrder(['Best 5', 'Awareness ad 7', '₹142.86', 'Awareness ad 6', 'Awareness ad 3', 'Worst 3', 'Awareness ad 8', 'no reach', 'Awareness ad 1', '₹1,000.00', 'Awareness ad 2'])
            ->assertSee('Below average (bottom 35%)');
        Livewire::test(Analytics::class)->set('period', '3months')->assertSee('Traffic ad')->assertSee('₹4.00')->assertSee('2.00%');
    }

    public function test_results_fit_the_objective(): void
    {
        $row = ['reach' => '900', 'inline_link_clicks' => '12', 'actions' => [
            ['action_type' => 'post_engagement', 'value' => '50'], ['action_type' => 'lead', 'value' => '2'], ['action_type' => 'onsite_conversion.lead_grouped', 'value' => '2'],
            ['action_type' => 'click_to_call_call_confirm', 'value' => '3'], ['action_type' => 'onsite_conversion.messaging_conversation_started_7d', 'value' => '4'],
        ]];
        $this->assertSame([900, 50, 12, 9], array_map(fn ($o) => Objective::of($o)->results($row), ['OUTCOME_AWARENESS', 'OUTCOME_ENGAGEMENT', 'LINK_CLICKS', 'OUTCOME_LEADS']));
        $this->assertSame(0, Objective::Leads->results([]));
        $this->assertNull(Objective::Leads->cost(500, 0));
    }

    public function test_indian_grouping(): void
    {
        $this->assertSame(['₹1,23,456', '₹1,03,997.14', '₹0', '–', '12,34,56,789'], [Format::rupees('123456.4'), Format::paise(10399714, 2), Format::rupees(0), Format::rupees(null), Format::number(123456789)]);
    }
}

<?php

namespace Tests\Feature;

use App\Livewire\Analytics;
use App\Livewire\CampaignPage;
use App\Livewire\Campaigns;
use App\Models\AdAccount;
use App\Models\AuditLog;
use App\Models\CampaignSetting;
use App\Models\ConversionAction;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\BuildsAds;
use Tests\TestCase;

/** The pages with Meta and Google side by side. */
class GoogleDashboardTest extends TestCase
{
    use BuildsAds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 10:00:00');
        $this->actingAs($this->user());
    }

    public function test_the_overview_shows_both_and_the_total(): void
    {
        $this->successfulRun();
        $this->successfulRun(['platform' => 'google', 'finished_at' => now()->subHours(2)]);
        AdAccount::create(['id' => '4931823592', 'platform' => 'google', 'status' => 'SUSPENDED', 'fetched_at' => now()]);
        $this->insight('1', '2026-12-05', ['spend' => 1000]);
        $this->googleInsight('2', '2026-12-05', ['spend' => 234, 'conversions' => 12]);
        ConversionAction::create(['id' => '5', 'ad_account_id' => '4931823592', 'name' => 'Lead form', 'status' => 'ENABLED', 'primary_for_goal' => true, 'last_conversion_date' => '2026-12-05', 'fetched_at' => now()]);
        ConversionAction::create(['id' => '6', 'ad_account_id' => '4931823592', 'name' => 'Old one', 'status' => 'REMOVED', 'fetched_at' => now()]);

        $this->get('/')->assertOk()->assertSee('Meta: updated 5m ago')->assertSee('Google: updated 2h ago (out of date)')
            ->assertSeeInOrder(['Spend this month', '₹1,234', 'Meta', '₹1,000', 'Google', '₹234'])
            ->assertSee('Google says the ad account is: Suspended')->assertDontSee('Balance due')
            ->assertSeeInOrder(['Google conversions recorded?', 'Yes', '12 conversions', 'Lead form', 'Primary', 'Last conversion 5 Dec 2026'])->assertDontSee('Old one')
            ->assertSee('total of Meta and Google')->assertSee('₹1,234.00');

        DB::table('ad_insights_daily')->update(['conversions' => 0]);
        $this->get('/')->assertSee('Google counted none in the last 30 days');
    }

    public function test_campaigns_filter_by_platform_and_type(): void
    {
        $this->wholeCampaign('1', ['name' => 'Meta one']);
        $this->googleCampaign('2', ['name' => 'Google search', 'effective_status' => 'LIMITED', 'status_reasons' => ['BUDGET_CONSTRAINED']]);
        $this->googleCampaign('3', ['name' => 'Google max', 'channel_type' => 'PERFORMANCE_MAX']);

        $this->get('/campaigns')->assertOk()->assertSee('Meta one')->assertSee('Google search')->assertSee('Live, limited by budget')->assertSee('Google max');
        Livewire::test(Campaigns::class)
            ->set('platform', 'google')->assertDontSee('Meta one')->assertSee('Google search')
            ->set('objective', 'performance_max')->assertSee('Google max')->assertDontSee('Google search')
            ->set('platform', 'meta')->assertSee('No campaigns match')
            ->call('showAll')->assertSee('Meta one')->assertSee('Google max');
    }

    public function test_a_search_campaigns_page(): void
    {
        $this->googleCampaign('2', ['name' => 'Google search', 'effective_status' => 'NOT_ELIGIBLE', 'status_reasons' => ['HAS_ADS_DISAPPROVED']], [], ['approval_status' => 'DISAPPROVED', 'review_feedback' => json_encode(['Health claims (prohibited)'])]);
        $this->googleInsight('2', '2026-12-18', ['spend' => 200, 'clicks' => 8, 'conversions' => 2.5]);

        $this->get('/campaigns/2')->assertOk()->assertSee('Not serving')->assertSee("Google's reasons: has ads disapproved", false)->assertSee('Ad groups and ads')->assertSee('Health claims (prohibited)')->assertSee('2.5');
        Livewire::test(CampaignPage::class, ['campaign' => '2'])->assertDontSee('₹25.00')->call('toggleAd', '211')->assertSee('₹25.00')->assertDontSee('Frequency')
            ->call('toggleAlwaysOn')->assertSee('Always-on: yes');
        $this->assertTrue(CampaignSetting::find('2')->always_on);
        $this->assertSame('2', AuditLog::where('action', 'campaign_always_on')->sole()->data['campaign_id']);
    }

    public function test_a_performance_max_campaigns_page_lists_asset_groups(): void
    {
        $this->googleCampaign('3', ['channel_type' => 'PERFORMANCE_MAX'], ['name' => 'Stroke Care']);
        $this->googleInsight('3', '2026-12-18', ['level' => 'campaign', 'ad_id' => 'campaign-3', 'ad_set_id' => '', 'spend' => 300]);
        DB::table('asset_group_insights_daily')->insert(['ad_set_id' => '31', 'date' => '2026-12-18', 'campaign_id' => '3', 'ad_account_id' => '4931823592', 'spend' => 290, 'impressions' => 1000, 'clicks' => 10, 'conversions' => 4, 'fetched_at' => now()]);

        $this->get('/campaigns/3')->assertOk()->assertSee('Asset groups')->assertSee('Stroke Care')->assertSee('₹290')->assertSee('₹300.00');
        Livewire::test(CampaignPage::class, ['campaign' => '3'])->call('toggleAd', '31')->assertSee('₹290.00')->assertSee('₹29.00');
        $this->get('/')->assertSee('₹300')->assertDontSee('₹590'); // the asset group's share isn't added on top
    }

    public function test_each_type_is_ranked_by_its_own_measure(): void
    {
        $add = function (string $id, string $type, array $figures) {
            $this->googleCampaign($id, ['channel_type' => $type, 'name' => "Campaign no $id"], [], ['name' => "Ad no $id"]);
            $this->googleInsight($id, '2026-12-10', $figures + ['spend' => 1000]);
        };
        // Search recorded conversions; the others none, so they fall back, each to its own measure.
        $add('1', 'SEARCH', ['conversions' => 2]);
        $add('2', 'SEARCH', ['conversions' => 5]);
        $add('3', 'SEARCH', ['conversions' => 0]);
        $add('4', 'VIDEO', ['video_views' => 4000]);
        $add('5', 'VIDEO', ['video_views' => 2000]);
        $add('6', 'DEMAND_GEN', ['impressions' => 50000]);
        $add('7', 'DISPLAY', ['impressions' => 20000]);

        $this->get('/analytics')->assertOk()->assertSeeInOrder([
            'Google', 'Search', 'Ranked by: cost per conversion', 'Best 2', 'Ad no 2', '₹200.00', 'Ad no 1', '₹500.00', 'Worst 1', 'Ad no 3', 'no conversions',
            'Video', 'Ranked by: cost per view', 'Ad no 4', '₹0.250', 'Ad no 5', '₹0.500',
            'Demand Gen', 'Ranked by: cost per 1,000 impressions', '₹20.00', 'Display', 'Ranked by: cost per 1,000 impressions', '₹50.00',
        ]);
    }

    public function test_search_without_conversions_is_ranked_by_cost_per_click_then_ctr(): void
    {
        foreach (['1' => [100, 10000], '2' => [100, 5000], '3' => [200, 9000]] as $id => [$clicks, $impressions]) {
            $this->googleCampaign("$id", [], [], ['name' => "Ad no $id"]);
            $this->googleInsight("$id", '2026-12-10', ['spend' => 1000, 'clicks' => $clicks, 'impressions' => $impressions]);
        }
        $this->googleInsight('1', '2026-10-01', ['spend' => 100, 'conversions' => 3]); // a conversion, but only in the longer period

        Livewire::test(Analytics::class)->assertSee('Ranked by: cost per click')->assertSeeInOrder(['Ad no 3', '₹5.00', 'Ad no 2', '₹10.00', '2.00%', 'Ad no 1', '1.00%'])
            ->set('period', '3months')->assertSee('Ranked by: cost per conversion');
    }

    public function test_performance_max_is_compared_by_campaign(): void
    {
        $this->googleCampaign('3', ['channel_type' => 'PERFORMANCE_MAX', 'name' => 'Map ads']);
        $this->googleInsight('3', '2026-12-10', ['level' => 'campaign', 'ad_id' => 'campaign-3', 'ad_set_id' => '', 'spend' => 800, 'clicks' => 100, 'conversions' => 4]);
        $this->get('/analytics')->assertSeeInOrder(['Performance Max', '1 campaign', 'Ranked by: cost per conversion', 'Map ads', '₹200.00']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Campaign;
use Tests\BuildsAds;
use Tests\TestCase;

/** Live, Ending, Scheduled, Paused, Ended: worked out from the ad sets and ads, never from Meta's campaign status alone. */
class CampaignStatusTest extends TestCase
{
    use BuildsAds;

    private function statusOf(array $campaign = [], array $adSet = [], array $ad = []): string
    {
        static $id = 0;

        return Campaign::findOrFail($this->wholeCampaign((string) ++$id, $campaign, $adSet, $ad))->currentStatus()->value;
    }

    public function test_live_needs_an_active_campaign_ad_set_and_ad_within_its_times(): void
    {
        $this->assertSame('live', $this->statusOf());
        $this->assertSame('live', $this->statusOf([], ['end_time' => null]));
        $this->assertSame('paused', $this->statusOf(['status' => 'PAUSED']));
        $this->assertSame('paused', $this->statusOf([], ['status' => 'PAUSED']));
        $this->assertSame('paused', $this->statusOf([], [], ['status' => 'PAUSED', 'effective_status' => 'PAUSED']));
        $this->assertSame('paused', $this->statusOf([], [], ['effective_status' => 'DISAPPROVED']));
    }

    public function test_an_old_campaign_that_still_says_active_has_ended(): void
    {
        $this->assertSame('ended', $this->statusOf([], ['end_time' => now()->subDay()]));
        $this->assertSame('ended', $this->statusOf(['end_time' => now()->subDay()], ['end_time' => null]));
        $this->assertSame('ended', $this->statusOf(['status' => 'PAUSED'], ['end_time' => now()->subDay()]));
        $this->assertSame('ended', $this->statusOf(['status' => 'DELETED']));
        $this->assertSame('ended', $this->statusOf(['status' => 'UNKNOWN']));
    }

    public function test_ending_within_48_hours(): void
    {
        $this->assertSame('ending', $this->statusOf([], ['end_time' => now()->addHours(47)]));
        $this->assertSame('live', $this->statusOf([], ['end_time' => now()->addHours(49)]));
        // Not ending while another ad set runs on.
        $id = $this->wholeCampaign('900', [], ['end_time' => now()->addHours(5)]);
        $this->adSet('9002', $id);
        $this->ad('90021', '9002', $id);
        $this->assertSame('live', Campaign::find($id)->currentStatus()->value);
    }

    public function test_scheduled(): void
    {
        $this->assertSame('scheduled', $this->statusOf([], ['start_time' => now()->addDay()]));
        $this->assertSame('paused', $this->statusOf(['status' => 'PAUSED'], ['start_time' => now()->addDay()]));
    }

    public function test_a_switched_off_ad_set_does_not_hide_that_the_campaign_ended(): void
    {
        $id = $this->wholeCampaign('901', [], ['end_time' => now()->subDay()]);
        $this->adSet('9012', $id, ['status' => 'PAUSED', 'end_time' => null]);
        $this->assertSame('ended', Campaign::find($id)->currentStatus()->value);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Campaign;
use Tests\BuildsAds;
use Tests\TestCase;

/** Google's campaign status: from the statuses, dates and reasons Google gives, down to an approved ad. */
class GoogleStatusTest extends TestCase
{
    use BuildsAds;

    private int $id = 0;

    private function statusOf(array $campaign = [], array $group = [], array $ad = []): string
    {
        return Campaign::findOrFail($this->googleCampaign((string) ++$this->id, $campaign, $group, $ad))->currentStatus()->value;
    }

    public function test_live(): void
    {
        $this->assertSame('live', $this->statusOf());
        $this->assertSame('live', $this->statusOf(['effective_status' => 'LIMITED', 'status_reasons' => ['BIDDING_STRATEGY_LEARNING']]));
        $this->assertSame('live', $this->statusOf(['effective_status' => 'UNKNOWN']));
        $this->assertSame('live', $this->statusOf([], [], ['approval_status' => 'APPROVED_LIMITED']));
        $this->assertSame('live', $this->statusOf([], [], ['approval_status' => 'UNKNOWN', 'review_status' => 'ELIGIBLE_MAY_SERVE']));
    }

    public function test_limited_by_budget_is_running(): void
    {
        $id = $this->googleCampaign('500', ['effective_status' => 'LIMITED', 'status_reasons' => ['BUDGET_CONSTRAINED']]);
        $status = Campaign::find($id)->currentStatus();
        $this->assertSame(['limited', true], [$status->value, $status->isRunning()]);
    }

    public function test_paused_at_any_level(): void
    {
        $this->assertSame('paused', $this->statusOf(['status' => 'PAUSED', 'effective_status' => 'PAUSED']));
        $this->assertSame('paused', $this->statusOf([], ['status' => 'PAUSED']));
        $this->assertSame('paused', $this->statusOf([], [], ['status' => 'PAUSED']));
    }

    public function test_not_serving(): void
    {
        $this->assertSame('not_serving', $this->statusOf([], [], ['approval_status' => 'DISAPPROVED']));
        $this->assertSame('not_serving', $this->statusOf(['serving_status' => 'SUSPENDED']));
        $this->assertSame('not_serving', $this->statusOf(['effective_status' => 'NOT_ELIGIBLE', 'status_reasons' => ['NO_KEYWORDS']]));
        $this->assertSame('not_serving', $this->statusOf(['effective_status' => 'MISCONFIGURED']));
        $this->campaign('501', ['platform' => 'google', 'status' => 'ENABLED', 'serving_status' => 'SERVING', 'effective_status' => 'ELIGIBLE']); // empty
        $this->assertSame('not_serving', Campaign::find('501')->currentStatus()->value);
    }

    public function test_dates(): void
    {
        $this->assertSame('ended', $this->statusOf(['end_time' => now()->subHour()]));
        $this->assertSame('ended', $this->statusOf(['status' => 'PAUSED', 'serving_status' => 'ENDED']));
        $this->assertSame('ended', $this->statusOf(['status' => 'REMOVED']));
        $this->assertSame('ending', $this->statusOf(['end_time' => now()->addHours(47)]));
        $this->assertSame('live', $this->statusOf(['end_time' => now()->addHours(49)]));
        $this->assertSame('scheduled', $this->statusOf(['start_time' => now()->addDay(), 'serving_status' => 'PENDING', 'effective_status' => 'PENDING']));
    }

    public function test_performance_max_needs_an_enabled_asset_group_and_no_ad(): void
    {
        $max = ['channel_type' => 'PERFORMANCE_MAX'];
        $this->assertSame('live', $this->statusOf($max));
        $this->assertSame('limited', $this->statusOf($max + ['effective_status' => 'LIMITED', 'status_reasons' => ['BUDGET_CONSTRAINED']]));
        $this->assertSame('paused', $this->statusOf($max, ['status' => 'PAUSED']));
        $this->assertSame('not_serving', $this->statusOf($max, ['status' => 'REMOVED']));
        $this->assertSame('not_serving', $this->statusOf($max, ['effective_status' => 'NOT_ELIGIBLE']));
        $this->assertSame('paused', $this->statusOf($max + ['status' => 'PAUSED'], ['effective_status' => 'NOT_ELIGIBLE']));
    }
}

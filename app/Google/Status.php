<?php

namespace App\Google;

use App\Models\Ad;
use App\Models\AdSet;
use App\Models\Campaign;
use App\Support\CampaignStatus;

/**
 * What a Google campaign is really doing: running when it is enabled and serving, within its dates, with an enabled ad
 * group holding an enabled, approved ad (Performance Max: an enabled asset group). Google's primary status and its
 * reasons tell paused, limited by budget and not serving apart.
 */
final class Status
{
    /** Primary statuses that can show ads. Google may add new ones, which arrive as UNKNOWN: trust the rest then. */
    private const CAN_SERVE = [null, 'UNKNOWN', 'UNSPECIFIED', 'ELIGIBLE', 'LIMITED', 'LEARNING'];

    public static function of(Campaign $campaign): CampaignStatus
    {
        $now = now();
        if (! in_array($campaign->status, ['ENABLED', 'PAUSED'], true) || $campaign->end_time?->lte($now)
            || $campaign->serving_status === 'ENDED' || $campaign->effective_status === 'ENDED') {
            return CampaignStatus::Ended;
        }
        if ($campaign->status === 'PAUSED') {
            return CampaignStatus::Paused;
        }

        $enabled = $campaign->adSets->where('status', 'ENABLED');
        // Switched off one level down: nothing in it is switched on, but something is paused.
        if ($campaign->adSets->contains('status', 'PAUSED') && $enabled->isEmpty()) {
            return CampaignStatus::Paused;
        }
        $ads = $enabled->reject(self::isAssetGroup(...))->flatMap->ads;
        if ($ads->contains('status', 'PAUSED') && ! $ads->contains('status', 'ENABLED') && ! $enabled->contains(self::isAssetGroup(...))) {
            return CampaignStatus::Paused;
        }
        if (! $enabled->contains(fn (AdSet $s) => self::isAssetGroup($s) || $s->ads->contains(self::mayRun(...)))) {
            return CampaignStatus::NotServing;
        }

        if ($campaign->start_time?->gt($now) || $campaign->serving_status === 'PENDING' || $campaign->effective_status === 'PENDING') {
            return CampaignStatus::Scheduled;
        }
        $refused = $campaign->channel_type === 'PERFORMANCE_MAX' && $enabled->every(fn (AdSet $s) => $s->effective_status === 'NOT_ELIGIBLE');
        if ($campaign->serving_status !== 'SERVING' || ! in_array($campaign->effective_status, self::CAN_SERVE, true) || $refused) {
            return CampaignStatus::NotServing;
        }
        if ($campaign->end_time?->lte($now->copy()->addHours(config('scout.ending_soon_hours')))) {
            return CampaignStatus::Ending;
        }

        return in_array('BUDGET_CONSTRAINED', $campaign->status_reasons ?? [], true) ? CampaignStatus::Limited : CampaignStatus::Live;
    }

    private static function isAssetGroup(AdSet $set): bool
    {
        return $set->type === Structure::ASSET_GROUP;
    }

    /** Switched on and approved, or allowed to show while the review goes on. */
    private static function mayRun(Ad $ad): bool
    {
        return $ad->status === 'ENABLED' && (in_array($ad->approval_status, ['APPROVED', 'APPROVED_LIMITED', 'AREA_OF_INTEREST_ONLY'], true)
            || ($ad->approval_status !== 'DISAPPROVED' && $ad->review_status === 'ELIGIBLE_MAY_SERVE'));
    }
}

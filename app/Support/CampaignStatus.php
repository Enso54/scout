<?php

namespace App\Support;

use App\Google\Status;
use App\Models\Ad;
use App\Models\AdSet;
use App\Models\Campaign;

/**
 * What a campaign is really doing. Meta's own campaign status is no guide: campaigns that ended long ago still say
 * ACTIVE. Live means the campaign, an ad set and an ad in it are all active, and that ad set is between its start and
 * end times. Google's rules are in App\Google\Status; only Google campaigns can be Limited or NotServing.
 */
enum CampaignStatus: string
{
    case Live = 'live';
    case Limited = 'limited';
    case Ending = 'ending';
    case Scheduled = 'scheduled';
    case NotServing = 'not_serving';
    case Paused = 'paused';
    case Ended = 'ended';

    public static function of(Campaign $campaign): self
    {
        if ($campaign->platform === 'google') {
            return Status::of($campaign);
        }
        if (in_array($campaign->status, ['ARCHIVED', 'DELETED', 'UNKNOWN'], true)) {
            return self::Ended;
        }
        $now = now();
        $ready = $campaign->status === 'ACTIVE'
            ? $campaign->adSets->filter(fn (AdSet $s) => $s->status === 'ACTIVE' && ($s->endsAt($campaign)?->gt($now) ?? true))
            : collect();
        // An ad's effective status says whether the ad itself may run (not paused, refused or waiting for review).
        $live = $ready->filter(fn (AdSet $s) => ($s->start_time?->lte($now) ?? true)
            && $s->ads->contains(fn (Ad $a) => $a->status === 'ACTIVE' && $a->effective_status === 'ACTIVE'));

        if ($live->isNotEmpty()) {
            $soon = $now->copy()->addHours(config('scout.ending_soon_hours'));

            // Ending only when nothing in it runs past the 48 hours, and nothing is scheduled to follow.
            $running = $live->merge($ready->filter(fn (AdSet $s) => $s->start_time?->gt($now)));

            return $running->every(fn (AdSet $s) => $s->endsAt($campaign)?->lte($soon) ?? false) ? self::Ending : self::Live;
        }
        if ($ready->contains(fn (AdSet $s) => $s->start_time?->gt($now) && $s->ads->contains('status', 'ACTIVE'))) {
            return self::Scheduled;
        }

        return $campaign->endsAt()?->lte($now) ? self::Ended : self::Paused;
    }

    /** Showing ads now. */
    public function isRunning(): bool
    {
        return in_array($this, [self::Live, self::Limited, self::Ending], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Live => 'Live',
            self::Limited => 'Live, limited by budget',
            self::Ending => 'Ending within '.config('scout.ending_soon_hours').'h',
            self::Scheduled => 'Scheduled',
            self::NotServing => 'Not serving',
            self::Paused => 'Paused',
            self::Ended => 'Ended',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Live => 'border-success/60 bg-success/10 text-success',
            self::Limited, self::Ending => 'border-warning/60 bg-warning/10 text-warning',
            self::Scheduled => 'border-info/60 bg-info/10 text-info',
            self::NotServing => 'border-destructive/60 bg-destructive/10 text-destructive',
            self::Paused, self::Ended => 'border-border bg-muted text-muted-foreground',
        };
    }
}

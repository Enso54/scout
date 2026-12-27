<?php

namespace App\Models;

use App\Support\CampaignStatus;
use App\Support\ChannelType;
use App\Support\Objective;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/** A campaign as last collected, keyed on the platform's ID. Our own settings for it are in CampaignSetting. */
class Campaign extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['issues' => 'array', 'status_reasons' => 'array', 'start_time' => 'datetime', 'end_time' => 'datetime', 'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    public function adSets(): HasMany
    {
        return $this->hasMany(AdSet::class);
    }

    public function setting(): HasOne
    {
        return $this->hasOne(CampaignSetting::class);
    }

    public function alwaysOn(): bool
    {
        return (bool) $this->setting?->always_on;
    }

    /** What kind of campaign it is: Meta's objective, or Google's campaign type. */
    public function kind(): Objective|ChannelType
    {
        return $this->platform === 'google' ? ChannelType::of($this->channel_type) : Objective::of($this->objective);
    }

    /** Load `adSets.ads` first when asking for many campaigns. */
    public function currentStatus(): CampaignStatus
    {
        return CampaignStatus::of($this);
    }

    /** The first start of its ad sets (or its own). */
    public function startsAt(): ?Carbon
    {
        return $this->adSets->pluck('start_time')->filter()->min() ?? $this->start_time;
    }

    /** When its last ad set ends (switched-off ones count only if there is nothing else); null: no end date. */
    public function endsAt(): ?Carbon
    {
        $sets = $this->adSets->where('status', 'ACTIVE')->whenEmpty(fn () => $this->adSets);
        if ($sets->isEmpty()) {
            return $this->end_time;
        }
        $ends = $sets->map(fn (AdSet $s) => $s->endsAt($this));

        return $ends->contains(null) ? null : $ends->max();
    }
}

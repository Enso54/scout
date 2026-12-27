<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** An ad set as last collected. */
class AdSet extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['issues' => 'array', 'status_reasons' => 'array', 'start_time' => 'datetime', 'end_time' => 'datetime', 'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    public function ads(): HasMany
    {
        return $this->hasMany(Ad::class);
    }

    /** Its own end or its campaign's, whichever comes first. */
    public function endsAt(Campaign $campaign): ?Carbon
    {
        return collect([$this->end_time, $campaign->end_time])->filter()->min();
    }
}

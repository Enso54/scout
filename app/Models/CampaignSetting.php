<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Our own settings for a campaign, kept apart from what the collector overwrites. */
class CampaignSetting extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'campaign_id';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['always_on' => 'boolean'];
    }
}

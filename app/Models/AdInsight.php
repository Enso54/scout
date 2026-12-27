<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One ad's figures for one day (the ad account's day). Spend is in rupees. */
class AdInsight extends Model
{
    public $timestamps = false;

    protected $table = 'ad_insights_daily';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'actions' => 'array', 'fetched_at' => 'datetime'];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A Google conversion action (a lead form, a call...) as last collected. */
class ConversionAction extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['primary_for_goal' => 'boolean', 'in_conversions' => 'boolean', 'last_received_at' => 'datetime', 'last_conversion_date' => 'date', 'fetched_at' => 'datetime'];
    }

    /** Google counted a conversion for it in the last 30 days. */
    public function isRecording(): bool
    {
        return $this->status === 'ENABLED' && ($this->last_conversion_date?->gte(today()->subDays(29)) ?? false);
    }
}

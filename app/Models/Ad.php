<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An ad as last collected. */
class Ad extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['issues' => 'array', 'status_reasons' => 'array', 'review_feedback' => 'array', 'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }
}

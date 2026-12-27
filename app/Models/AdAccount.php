<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An ad account as last collected. Money is in paise. */
class AdAccount extends Model
{
    /** Meta's account_status numbers. */
    public const STATUSES = [
        1 => 'Active', 2 => 'Disabled', 3 => 'Unsettled (payment due)', 7 => 'Pending risk review', 8 => 'Pending settlement',
        9 => 'In grace period', 100 => 'Pending closure', 101 => 'Closed', 201 => 'Active', 202 => 'Closed',
    ];

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_prepay_account' => 'boolean', 'fetched_at' => 'datetime'];
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->account_status] ?? "Status {$this->account_status}";
    }
}

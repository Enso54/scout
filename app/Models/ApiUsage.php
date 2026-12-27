<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** How many API requests Scout sent, per platform, day and hour. */
class ApiUsage extends Model
{
    public $timestamps = false;

    protected $table = 'api_usage';

    protected $guarded = ['id'];

    public static function add(string $platform): void
    {
        $slot = ['platform' => $platform, 'day' => now()->toDateString(), 'hour' => now()->hour];
        DB::table('api_usage')->insertOrIgnore($slot + ['calls' => 0]);
        DB::table('api_usage')->where($slot)->increment('calls');
    }

    /** Requests in the last 24 hours. The hour that is only partly inside counts in full, to stay on the safe side. */
    public static function lastDay(string $platform): int
    {
        $from = now()->subDay();

        return (int) DB::table('api_usage')->where('platform', $platform)
            ->where(fn ($q) => $q->where('day', '>', $from->toDateString())->orWhere(fn ($q) => $q->where('day', $from->toDateString())->where('hour', '>=', $from->hour)))
            ->sum('calls');
    }
}

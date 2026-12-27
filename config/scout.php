<?php

/*
 * Scout's own settings. Secrets come from .env only; never put values here.
 * The Meta collector (App\Meta, scout:meta:collect and scout:meta:backfill) reads the Meta settings.
 */
return [

    // Every login ends after this many hours, however active (App\Http\Middleware\SessionLimits).
    // Idle logins end after SESSION_LIFETIME minutes.
    'session_hours' => (int) env('SCOUT_SESSION_HOURS', 12),

    'meta' => [
        'business_id' => env('META_BUSINESS_ID'),
        // Comma separated in .env; a list here. Key everything on these IDs, never on account names.
        'ad_account_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('META_AD_ACCOUNT_IDS', ''))))),
        'app_id' => env('META_APP_ID'),
        'app_secret' => env('META_APP_SECRET'),
        'access_token' => env('META_ACCESS_TOKEN'),
        'graph_version' => env('META_GRAPH_VERSION') ?: 'v26.0',

        // Rate limits: percent used, from Meta's usage headers. Above the first, wait between calls; above the
        // second, stop the run.
        'slow_down_above' => 75,
        'stop_above' => 95,

        // How far back the history backfill tries to go (Meta keeps about 37 months).
        'backfill_months' => 37,

        // Where the two commands keep their lock files (one run of each at a time).
        'lock_dir' => dirname(__DIR__).'/storage/framework',
    ],

    // Campaigns: "Ending within 48h".
    'ending_soon_hours' => 48,

    // Best and worst ads: ads that spent less than this in the period are left out (rupees).
    'analytics_min_spend' => 500,

];

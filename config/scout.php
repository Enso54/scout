<?php

/*
 * Scout's own settings. Secrets come from .env only; never put values here.
 * The collectors (App\Meta and App\Google, scout:meta:* and scout:google:*) read the settings of their platform.
 */
return [

    // Every login ends after this many hours, however active (App\Http\Middleware\SessionLimits).
    // Idle logins end after SESSION_LIFETIME minutes.
    'session_hours' => (int) env('SCOUT_SESSION_HOURS', 12),

    // Where the collector commands keep their lock files (one run of each at a time).
    'lock_dir' => dirname(__DIR__).'/storage/framework',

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
    ],

    'google' => [
        'client_id' => env('GOOGLE_ADS_CLIENT_ID'),
        'client_secret' => env('GOOGLE_ADS_CLIENT_SECRET'),
        'refresh_token' => env('GOOGLE_ADS_REFRESH_TOKEN'),
        // Only for access through a manager account. Blank: the login has direct access.
        'login_customer_id' => str_replace('-', '', (string) env('GOOGLE_ADS_LOGIN_CUSTOMER_ID', '')),
        // Customer IDs, comma separated in .env, digits only (dashes are dropped).
        'ad_account_ids' => array_values(array_filter(array_map('trim', explode(',', str_replace('-', '', (string) env('GOOGLE_ADS_CUSTOMER_IDS', '')))))),
        'api_version' => env('GOOGLE_ADS_API_VERSION') ?: 'v26',

        // Requests this copy of Scout may send in 24 hours. Google allows 2,880 (Explorer access), sliding, for every
        // copy together (devbox and server).
        'daily_cap' => 2000,

        // The first day of the history backfill.
        'backfill_from' => '2025-01-01',
    ],

    // Campaigns: "Ending within 48h".
    'ending_soon_hours' => 48,

    // Best and worst ads: ads that spent less than this in the period are left out (rupees).
    'analytics_min_spend' => 500,

];

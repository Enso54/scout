<?php

/*
 * Scout's own settings. Secrets come from .env only; never put values here.
 * Nothing reads the Meta settings yet: the collector arrives in step 3.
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
        'graph_version' => env('META_GRAPH_VERSION'),
    ],

];

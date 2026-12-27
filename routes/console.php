<?php

use Illuminate\Support\Facades\Schedule;

// Away from the quarter hours, when everyone else's jobs run. If a run is still going, the next one is skipped.
Schedule::command('scout:meta:collect')->cron('7,22,37,52 * * * *')->withoutOverlapping(20);
// Two minutes after Meta's, so the two rarely run together.
Schedule::command('scout:google:collect')->cron('9,24,39,54 * * * *')->withoutOverlapping(20);

<?php

namespace App\Support;

/** What the collector commands need to know about a platform's API client. */
interface AdsClient
{
    /** API calls made by this run. */
    public function calls(): int;

    /** How much of the platform's limit is used, in words. */
    public function limitUsed(): string;
}

<?php

namespace App\Google;

use App\Support\LimitReached;

/** Google's limit or Scout's own daily cap is used up: the run stops here and the next one tries again. */
class RateLimitException extends GoogleException implements LimitReached {}

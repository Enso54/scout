<?php

namespace App\Support;

/** Marks the exceptions that mean "a rate limit or cap is used up": the run is kept as stopped, and the next one tries again. */
interface LimitReached {}

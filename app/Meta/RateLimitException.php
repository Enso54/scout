<?php

namespace App\Meta;

/** The rate limit is nearly or fully used: the run stops here and the next one tries again. */
class RateLimitException extends MetaException {}

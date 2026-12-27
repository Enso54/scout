<?php

namespace App\Meta;

use App\Support\PlatformException;

/** A failed Meta call (redacted; see PlatformException). */
class MetaException extends PlatformException
{
    public function __construct(string $message, public readonly int $metaCode = 0, public readonly int $subcode = 0, bool $transient = false)
    {
        parent::__construct($message, $transient);
    }

    /** Meta says the start date is older than it keeps (about 37 months). */
    public function isTooOld(): bool
    {
        return $this->metaCode === 3018 || str_contains($this->getMessage(), '37 months');
    }

    /** Too much data for one answer: ask for fewer days. */
    public function isTooMuch(): bool
    {
        return $this->subcode === 1487534 || $this->transient;
    }
}

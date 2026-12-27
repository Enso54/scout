<?php

namespace App\Support;

use RuntimeException;

/**
 * A failed call to an ad platform. The message is redacted, and the original exception is never attached: its message
 * can hold the request URL.
 */
abstract class PlatformException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $transient = false)
    {
        parent::__construct(Redactor::clean($message));
    }
}

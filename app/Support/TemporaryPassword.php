<?php

namespace App\Support;

use Illuminate\Support\Str;

/** A random temporary password for the scout:user:* commands: 20 letters and digits, easy to type once. */
final class TemporaryPassword
{
    public static function make(): string
    {
        return Str::password(20, symbols: false);
    }
}

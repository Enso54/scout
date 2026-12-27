<?php

namespace App\Support;

/**
 * Meta and Google still say Asia/Calcutta. PHP on Ubuntu and Debian uses the system's timezone list, which may leave such old
 * names out (package tzdata-legacy), so always use today's name.
 */
final class Timezone
{
    public static function current(?string $name): string
    {
        return match ($name) {
            null, '' => config('app.timezone'),
            'Asia/Calcutta' => 'Asia/Kolkata',
            default => $name,
        };
    }
}

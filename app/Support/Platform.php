<?php

namespace App\Support;

/** The ad platforms, in the order they are shown. Each keeps its chart colour. Google joins in step 4. */
final class Platform
{
    /** platform => [name, chart colour token] */
    public const ALL = [
        'meta' => ['Meta', 'chart-1'],
        'google' => ['Google', 'chart-2'],
    ];

    public static function name(string $platform): string
    {
        return self::ALL[$platform][0] ?? ucfirst($platform);
    }
}

<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The desktop sidebar's collapsed/expanded choice, remembered in a plain cookie (resources/js/app.js sets it), so
 * the server draws the right width on every page load and the page never jumps.
 */
final class Sidebar
{
    public const COOKIE = 'scout_sidebar';

    public static function collapsed(Request $request): bool
    {
        return $request->cookie(self::COOKIE) === 'collapsed';
    }
}

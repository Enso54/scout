<?php

namespace App\Support;

use NumberFormatter;

/** Money and counts with Indian grouping: ₹1,23,456 and 1,23,456. A dash for "nothing to show". */
final class Format
{
    public static function rupees(float|int|string|null $value, int $decimals = 0): string
    {
        if ($value === null) {
            return '–';
        }
        $text = self::number(abs((float) $value), $decimals);

        return ((float) $value < 0 && trim($text, '0.,') !== '' ? '-' : '').'₹'.$text;
    }

    public static function paise(?int $paise, int $decimals = 0): string
    {
        return self::rupees($paise === null ? null : $paise / 100, $decimals);
    }

    public static function number(float|int|string|null $value, int $decimals = 0): string
    {
        if ($value === null) {
            return '–';
        }
        $format = new NumberFormatter('en_IN', NumberFormatter::PATTERN_DECIMAL, '#,##,##0');
        $format->setAttribute(NumberFormatter::FRACTION_DIGITS, $decimals);
        $format->setAttribute(NumberFormatter::ROUNDING_MODE, NumberFormatter::ROUND_HALFUP);

        return $format->format((float) $value);
    }

    /** A count that Google may split between ads: 12, or 12.5. */
    public static function count(float|int|string|null $value): string
    {
        return self::number($value, $value === null || fmod((float) $value, 1) === 0.0 ? 0 : 1);
    }

    public static function percent(?float $value, int $decimals = 1): string
    {
        return $value === null ? '–' : self::number($value, $decimals).'%';
    }

    /** Meta's words as ours: BELOW_AVERAGE_35 → "Below average (bottom 35%)". */
    public static function ranking(?string $ranking): string
    {
        return match (true) {
            $ranking === null, $ranking === 'UNKNOWN' => '–',
            str_starts_with($ranking, 'BELOW_AVERAGE_') => 'Below average (bottom '.substr($ranking, 14).'%)',
            default => ucfirst(strtolower(str_replace('_', ' ', $ranking))),
        };
    }

    /** OUTCOME_AWARENESS → "Awareness", ADSET_PAUSED → "Adset paused". */
    public static function words(?string $code): string
    {
        return $code === null || $code === '' ? '–' : ucfirst(strtolower(str_replace('_', ' ', preg_replace('/^OUTCOME_/', '', $code))));
    }
}

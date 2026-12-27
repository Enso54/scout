<?php

namespace App\Support;

/** What a group of Google ads is ranked by. See ChannelType::measure(). */
enum GoogleMeasure
{
    case Conversions;
    case Clicks;
    case Views;
    case Impressions;

    public function resultLabel(): string
    {
        return $this->name;
    }

    public function costLabel(): string
    {
        return match ($this) {
            self::Conversions => 'Cost per conversion',
            self::Clicks => 'Cost per click',
            self::Views => 'Cost per view',
            self::Impressions => 'Cost per 1,000 impressions',
        };
    }

    /** From a row of sums (AdFigures). */
    public function results(object $row): float
    {
        return (float) match ($this) {
            self::Conversions => $row->conversions,
            self::Clicks => $row->clicks,
            self::Views => $row->video_views,
            self::Impressions => $row->impressions,
        };
    }

    /** Rupees per result (per 1,000 for impressions); null when there were none. */
    public function cost(float $spend, float $results): ?float
    {
        return $results > 0 ? $spend / $results * ($this === self::Impressions ? 1000 : 1) : null;
    }
}

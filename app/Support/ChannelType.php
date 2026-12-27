<?php

namespace App\Support;

/** Google's campaign types in groups (Meta has App\Support\Objective), and how the ads of each are compared. */
enum ChannelType: string
{
    case Search = 'search';
    case PerformanceMax = 'performance_max';
    case Video = 'video';
    case DemandGen = 'demand_gen';
    case Display = 'display';
    case Other = 'other_type'; // not "other": the Campaigns filter lists these next to the objectives

    public static function of(?string $type): self
    {
        return self::tryFrom(strtolower((string) $type)) ?? self::Other;
    }

    public function label(): string
    {
        return match ($this) {
            self::PerformanceMax => 'Performance Max',
            self::DemandGen => 'Demand Gen',
            self::Other => 'Other Google type',
            default => ucfirst($this->value),
        };
    }

    /**
     * Cost per conversion where this group recorded conversions in the period, otherwise what the type is bought for.
     * Decided per group: one type with conversions says nothing about another.
     */
    public function measure(float $conversions): GoogleMeasure
    {
        return $conversions > 0 ? GoogleMeasure::Conversions : match ($this) {
            self::Video => GoogleMeasure::Views,
            self::DemandGen, self::Display => GoogleMeasure::Impressions,
            default => GoogleMeasure::Clicks,
        };
    }
}

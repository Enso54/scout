<?php

namespace App\Google;

use Carbon\CarbonImmutable;

/**
 * The GAQL queries (field names from the v26 reference).
 *
 * With the day in WHERE but not in SELECT, Google answers with every object and that day's figures, zeros included: one
 * query for both the list and today. With segments.date in SELECT it answers only days that had figures.
 */
final class Query
{
    private const METRICS = 'metrics.impressions, metrics.clicks, metrics.cost_micros, metrics.conversions, metrics.conversions_value';

    private const VIDEO = ', metrics.video_trueview_views';

    private const AD_GROUP = 'campaign.id, ad_group.id, ad_group.name, ad_group.type, ad_group.status, ad_group.primary_status, ad_group.primary_status_reasons';

    private const AD = 'ad_group_ad.ad.id, ad_group_ad.ad.name, ad_group_ad.ad.type, ad_group_ad.ad.responsive_search_ad.headlines';

    private const NAMES = 'campaign.id, campaign.name, campaign.advertising_channel_type, segments.date, ';

    /** The customer, every campaign with its budget, and one day's figures. */
    public static function campaigns(string $day): string
    {
        return 'SELECT customer.id, customer.descriptive_name, customer.status, customer.currency_code, customer.time_zone, '
            .'campaign.id, campaign.name, campaign.advertising_channel_type, campaign.status, campaign.serving_status, campaign.primary_status, '
            .'campaign.primary_status_reasons, campaign.start_date_time, campaign.end_date_time, '
            .'campaign_budget.period, campaign_budget.amount_micros, campaign_budget.total_amount_micros, '.self::METRICS.self::VIDEO
            ." FROM campaign WHERE segments.date = '{$day}'";
    }

    /** Every ad with its ad group, and one day's figures. */
    public static function ads(string $day): string
    {
        return 'SELECT '.self::AD_GROUP.', '.self::AD.', ad_group_ad.status, ad_group_ad.primary_status, ad_group_ad.primary_status_reasons, '
            .'ad_group_ad.policy_summary.approval_status, ad_group_ad.policy_summary.review_status, '
            .'ad_group_ad.policy_summary.policy_topic_entries, '.self::METRICS.self::VIDEO." FROM ad_group_ad WHERE segments.date = '{$day}'";
    }

    /** Every Performance Max asset group, and one day's figures. */
    public static function assetGroups(string $day): string
    {
        return 'SELECT campaign.id, asset_group.id, asset_group.name, asset_group.status, asset_group.primary_status, asset_group.primary_status_reasons, '
            .self::METRICS." FROM asset_group WHERE segments.date = '{$day}'";
    }

    /** Ad groups without ads are only in this one. */
    public static function adGroups(): string
    {
        return 'SELECT '.self::AD_GROUP.' FROM ad_group';
    }

    public static function customer(): string
    {
        return 'SELECT customer.id, customer.descriptive_name, customer.status, customer.currency_code, customer.time_zone FROM customer';
    }

    public static function conversionActions(): string
    {
        return 'SELECT conversion_action.id, conversion_action.name, conversion_action.status, conversion_action.type, conversion_action.category, '
            .'conversion_action.primary_for_goal, conversion_action.include_in_conversions_metric, '
            .'metrics.conversion_last_received_request_date_time, metrics.conversion_last_conversion_date FROM conversion_action';
    }

    public static function adDays(CarbonImmutable $since, CarbonImmutable $until): string
    {
        return 'SELECT '.self::NAMES.'ad_group.id, ad_group.name, '.self::AD.', '.self::METRICS.self::VIDEO.' FROM ad_group_ad WHERE '.self::days($since, $until);
    }

    public static function performanceMaxDays(CarbonImmutable $since, CarbonImmutable $until): string
    {
        return 'SELECT '.self::NAMES.self::METRICS.self::VIDEO." FROM campaign WHERE campaign.advertising_channel_type = 'PERFORMANCE_MAX' AND ".self::days($since, $until);
    }

    public static function assetGroupDays(CarbonImmutable $since, CarbonImmutable $until): string
    {
        return 'SELECT '.self::NAMES.'asset_group.id, asset_group.name, '.self::METRICS.' FROM asset_group WHERE '.self::days($since, $until);
    }

    private static function days(CarbonImmutable $since, CarbonImmutable $until): string
    {
        return "segments.date BETWEEN '{$since->toDateString()}' AND '{$until->toDateString()}'";
    }
}

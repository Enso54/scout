<?php

namespace App\Google;

use App\Support\Format;
use App\Support\ObjectStore;
use Illuminate\Support\Carbon;

/** Turns Google's campaigns, ad groups, asset groups and ads into rows of the tables shared with Meta. */
class Structure
{
    /** ad_sets.type of a Performance Max asset group (ad groups have Google's own types). */
    public const ASSET_GROUP = 'ASSET_GROUP';

    public function saveCampaigns(string $account, array $rows, string $timezone, Carbon $started, int $runId): int
    {
        $rows = array_map(function (array $r) use ($account, $timezone, $started) {
            $c = $r['campaign'];
            $budget = $r['campaignBudget'] ?? [];
            $daily = ($budget['period'] ?? 'DAILY') === 'DAILY';

            return $this->common($c, $account, $started) + [
                'channel_type' => $c['advertisingChannelType'] ?? null, 'serving_status' => $c['servingStatus'] ?? null, 'status_reasons' => self::reasons($c),
                'start_time' => self::time($c['startDateTime'] ?? null, $timezone), 'end_time' => self::time($c['endDateTime'] ?? null, $timezone),
                'daily_budget_paise' => $daily ? self::paise($budget['amountMicros'] ?? null) : null,
                'lifetime_budget_paise' => $daily ? null : self::paise($budget['totalAmountMicros'] ?? null),
            ];
        }, $rows);
        ObjectStore::save('campaigns', $rows, $runId);
        ObjectStore::markMissing('google', $account, 'campaigns', $started, $runId);

        return count($rows);
    }

    public function saveAds(string $account, array $rows, Carbon $started, int $runId): int
    {
        $this->saveAdGroups($account, $rows, $started, $runId, complete: false);
        $rows = array_map(function (array $r) use ($account, $started) {
            $a = $r['adGroupAd'];
            $policy = $a['policySummary'] ?? [];

            return ['name' => self::adName($a['ad'])] + $this->common(['id' => $a['ad']['id']] + $a, $account, $started) + [
                'campaign_id' => $r['campaign']['id'], 'ad_set_id' => $r['adGroup']['id'], 'type' => $a['ad']['type'] ?? null, 'status_reasons' => self::reasons($a),
                'approval_status' => $policy['approvalStatus'] ?? null, 'review_status' => $policy['reviewStatus'] ?? null,
                'review_feedback' => self::topics($policy['policyTopicEntries'] ?? []),
            ];
        }, $rows);
        ObjectStore::save('ads', $rows, $runId);
        ObjectStore::markMissing('google', $account, 'ads', $started, $runId);

        return count($rows);
    }

    /** From the list of ads (each with its ad group), or from the complete list of ad groups. */
    public function saveAdGroups(string $account, array $rows, Carbon $started, int $runId, bool $complete = true): int
    {
        $groups = [];
        foreach ($rows as $r) {
            $g = $r['adGroup'];
            $groups[$g['id']] ??= $this->common($g, $account, $started) + ['campaign_id' => $r['campaign']['id'], 'type' => $g['type'] ?? 'UNKNOWN', 'status_reasons' => self::reasons($g)];
        }
        ObjectStore::save('ad_sets', array_values($groups), $runId);
        if ($complete) {
            ObjectStore::markMissing('google', $account, 'ad_sets', $started, $runId, fn ($q) => $q->where(fn ($q) => $q->whereNull('type')->orWhere('type', '!=', self::ASSET_GROUP)));
        }

        return count($groups);
    }

    public function saveAssetGroups(string $account, array $rows, Carbon $started, int $runId): int
    {
        $rows = array_map(fn (array $r) => $this->common($r['assetGroup'], $account, $started)
            + ['campaign_id' => $r['campaign']['id'], 'type' => self::ASSET_GROUP, 'status_reasons' => self::reasons($r['assetGroup'])], $rows);
        ObjectStore::save('ad_sets', $rows, $runId);
        ObjectStore::markMissing('google', $account, 'ad_sets', $started, $runId, fn ($q) => $q->where('type', self::ASSET_GROUP));

        return count($rows);
    }

    /** Many Google ads have no name: then the first headline, or the kind of ad. */
    public static function adName(array $ad): string
    {
        $name = trim((string) ($ad['name'] ?? '')) ?: trim((string) ($ad['responsiveSearchAd']['headlines'][0]['text'] ?? '')) ?: Format::words($ad['type'] ?? 'AD');

        return mb_substr($name, 0, 500);
    }

    /** A time in the account's timezone as India time; null for none (missing, 1970, or Google's old "no end", 2037). */
    public static function time(?string $value, string $timezone): ?string
    {
        $time = $value ? Carbon::parse($value, $timezone) : null;

        return $time && $time->year > 1970 && $time->year < 2037 ? $time->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s') : null;
    }

    private function common(array $o, string $account, Carbon $started): array
    {
        return [
            'id' => $o['id'], 'platform' => 'google', 'ad_account_id' => $account, 'name' => isset($o['name']) ? mb_substr($o['name'], 0, 500) : null,
            'status' => $o['status'] ?? 'UNKNOWN', 'effective_status' => $o['primaryStatus'] ?? null, 'first_seen_at' => $started, 'last_seen_at' => $started,
        ];
    }

    /** Google's newest reasons can arrive as UNKNOWN: they say nothing. */
    private static function reasons(array $o): ?string
    {
        $reasons = array_values(array_unique(array_diff($o['primaryStatusReasons'] ?? [], ['UNKNOWN', 'UNSPECIFIED'])));

        return $reasons ? json_encode($reasons) : null;
    }

    /** The policy topics that stop or limit an ad, in words; topics that only describe it are left out. */
    private static function topics(array $entries): ?string
    {
        $topics = array_values(array_unique(array_map(fn (array $e) => Format::words($e['topic'] ?? null).' ('.strtolower(Format::words($e['type'] ?? null)).')',
            array_filter($entries, fn (array $e) => in_array($e['type'] ?? '', ['PROHIBITED', 'FULLY_LIMITED', 'LIMITED'], true)))));

        return $topics ? json_encode($topics) : null;
    }

    private static function paise(int|string|null $micros): ?int
    {
        return ((int) round((int) $micros / 10_000)) ?: null;
    }
}

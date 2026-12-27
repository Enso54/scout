<?php

namespace App\Google;

use App\Models\AdAccount;
use App\Models\Campaign;
use App\Models\CollectorRun;
use App\Support\DeliverySnapshot;
use App\Support\Timezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * One collector run for one Google Ads customer. Requests: campaigns (with the customer and today's figures), ads (with
 * their ad groups) and asset groups every run; up to three more once an hour for the last days, and two once a day.
 */
class Collector
{
    public function __construct(private readonly GoogleClient $client, private readonly Structure $structure, private readonly Insights $insights) {}

    /** @return array<string, int> */
    public function collect(string $account, CollectorRun $run, int $recentDays, bool $lists): array
    {
        $started = now();
        $known = AdAccount::find($account)?->timezone;
        $today = CarbonImmutable::now(Timezone::current($known))->startOfDay();

        $campaigns = $this->client->search($account, Query::campaigns($today->toDateString()));
        $customer = $campaigns[0]['customer'] ?? $this->client->search($account, Query::customer())[0]['customer'] ?? [];
        $timezone = $this->account($account, $customer, $run);
        if (! ($day = CarbonImmutable::now($timezone)->startOfDay())->isSameDay($today)) {
            // The first run of an account in another timezone, or a run over midnight: ask for the right day.
            $today = $day;
            $campaigns = $this->client->search($account, Query::campaigns($today->toDateString()));
        }
        $ads = $this->client->search($account, Query::ads($today->toDateString()));

        $isMax = fn (array $r) => ($r['campaign']['advertisingChannelType'] ?? null) === 'PERFORMANCE_MAX';
        $stats = [
            'campaigns' => $this->structure->saveCampaigns($account, $campaigns, $timezone, $started, $run->id),
            'ads' => $this->structure->saveAds($account, $ads, $started, $run->id),
        ];
        $rows = $this->insights->saveAds($account, $ads, $today->toDateString()) + $this->insights->saveCampaigns($account, array_filter($campaigns, $isMax), $today->toDateString());

        // Not asked for while the account has never had a Performance Max campaign.
        $performanceMax = Campaign::where(['platform' => 'google', 'ad_account_id' => $account, 'channel_type' => 'PERFORMANCE_MAX'])->exists();
        if ($performanceMax) {
            $groups = $this->client->search($account, Query::assetGroups($today->toDateString()));
            $stats['asset_groups'] = $this->structure->saveAssetGroups($account, $groups, $started, $run->id);
            $rows += $this->insights->saveAssetGroups($account, $groups, $today->toDateString());
        }
        if ($recentDays > 0) {
            $rows += $this->insights->collect($account, $today->subDays($recentDays), $today->subDay(), $performanceMax);
        }
        if ($lists) {
            $stats['ad_groups'] = $this->structure->saveAdGroups($account, $this->client->search($account, Query::adGroups()), $started, $run->id);
            $stats['conversion_actions'] = $this->conversionActions($account, $timezone);
        }

        return $stats + ['insight_rows' => $rows, 'snapshots' => DeliverySnapshot::take($account, $run, $today->toDateString())];
    }

    /** Whether this run also fetches the lists that change little: once a day. */
    public static function listsDue(): bool
    {
        return CollectorRun::query()->where(['platform' => 'google', 'kind' => 'collect', 'status' => 'success', 'refreshed_lists' => true])
            ->where('started_at', '>', now()->subHours(24)->addMinutes(5))->doesntExist();
    }

    /** Saves the customer and a history row; returns its timezone. */
    private function account(string $account, array $customer, CollectorRun $run): string
    {
        if ($customer === []) {
            throw new GoogleException('Google gave no details of the customer account.');
        }
        $timezone = Timezone::current($customer['timeZone'] ?? null);
        $values = ['status' => $customer['status'] ?? null, 'currency' => $customer['currencyCode'] ?? null, 'timezone' => $timezone];
        AdAccount::updateOrCreate(['id' => $account], $values + ['platform' => 'google', 'name' => $customer['descriptiveName'] ?? null, 'fetched_at' => now()]);
        DB::table('ad_account_history')->insert($values + ['ad_account_id' => $account, 'collector_run_id' => $run->id, 'recorded_at' => now()]);

        return $timezone;
    }

    private function conversionActions(string $account, string $timezone): int
    {
        $rows = array_map(function (array $r) use ($account, $timezone) {
            $a = $r['conversionAction'];
            $m = $r['metrics'] ?? [];

            return [
                'id' => $a['id'], 'ad_account_id' => $account, 'name' => mb_substr($a['name'] ?? '', 0, 500), 'status' => $a['status'] ?? null, 'type' => $a['type'] ?? null,
                'category' => $a['category'] ?? null, 'primary_for_goal' => $a['primaryForGoal'] ?? null, 'in_conversions' => $a['includeInConversionsMetric'] ?? null,
                'last_received_at' => Structure::time($m['conversionLastReceivedRequestDateTime'] ?? null, $timezone),
                'last_conversion_date' => $m['conversionLastConversionDate'] ?? null, 'fetched_at' => now(),
            ];
        }, $this->client->search($account, Query::conversionActions()));
        DB::transaction(function () use ($account, $rows) {
            DB::table('conversion_actions')->where('ad_account_id', $account)->delete();
            DB::table('conversion_actions')->insert($rows);
        });

        return count($rows);
    }
}

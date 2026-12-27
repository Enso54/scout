<?php

namespace App\Meta;

use App\Models\AdAccount;
use App\Models\CollectorRun;
use App\Support\DeliverySnapshot;
use App\Support\Timezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** One collector run for one ad account: the account, its campaigns, ad sets and ads, today's figures, a snapshot. */
class Collector
{
    public function __construct(private readonly MetaClient $client, private readonly Structure $structure, private readonly Insights $insights) {}

    /** @return array<string, int> */
    public function collect(string $account, CollectorRun $run, int $recentDays): array
    {
        $timezone = $this->account($account, $run);
        $stats = $this->structure->collect($account, $run->id);

        $today = CarbonImmutable::now($timezone)->startOfDay();
        $stats['insight_rows'] = $this->insights->collect($account, $today->subDays($recentDays), $today);
        $stats['snapshots'] = DeliverySnapshot::take($account, $run, $today->toDateString());

        return $stats;
    }

    /** Saves the account and a history row; returns its timezone. */
    private function account(string $account, CollectorRun $run): string
    {
        $data = $this->client->get($account, ['fields' => 'id,name,account_status,disable_reason,is_prepay_account,balance,amount_spent,spend_cap,currency,timezone_name']);
        $paise = fn (string $key) => isset($data[$key]) ? (int) $data[$key] : null;
        $timezone = Timezone::current($data['timezone_name'] ?? null);
        $values = [
            'account_status' => $data['account_status'] ?? null, 'disable_reason' => $data['disable_reason'] ?? null,
            'is_prepay_account' => $data['is_prepay_account'] ?? null, 'balance_paise' => $paise('balance'),
            'amount_spent_paise' => $paise('amount_spent'), 'spend_cap_paise' => $paise('spend_cap') ?: null,
            'currency' => $data['currency'] ?? null, 'timezone' => $timezone,
        ];
        AdAccount::updateOrCreate(['id' => $account], $values + ['platform' => 'meta', 'name' => $data['name'] ?? null, 'fetched_at' => now()]);
        DB::table('ad_account_history')->insert($values + ['ad_account_id' => $account, 'collector_run_id' => $run->id, 'recorded_at' => now()]);

        return $timezone;
    }
}

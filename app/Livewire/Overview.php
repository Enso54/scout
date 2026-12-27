<?php

namespace App\Livewire;

use App\Models\AdAccount;
use App\Models\ConversionAction;
use App\Support\AdFigures;
use App\Support\Platform;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Title;

/** The home page: spend, reach of the budget, and spend by month. */
#[Title('Overview')]
class Overview extends DataPage
{
    protected const VIEW = 'livewire.overview';

    protected function data(): array
    {
        $today = CarbonImmutable::today();
        $month = $today->startOfMonth();
        $byMonth = AdFigures::spendByMonth($today->year);
        $byMonth = array_replace(array_intersect_key(Platform::ALL, $byMonth), array_intersect_key($byMonth, Platform::ALL)); // in Platform's order
        $months = range(1, $today->month);

        $accounts = AdAccount::orderByDesc('platform')->orderBy('id')->get();

        return [
            'today' => $today,
            'thisMonth' => AdFigures::totals($month, $today),
            'lastMonth' => AdFigures::totals($month->subMonth(), $month->subDay()),
            'year' => AdFigures::totals($today->startOfYear(), $today),
            'accounts' => $accounts,
            // Only Meta has a spending limit on the ad account.
            'limits' => $accounts->where('platform', 'meta')->map(fn (AdAccount $a) => ['account' => $a] + $this->limit($a, $today)),
            'conversions' => $accounts->contains('platform', 'google') ? $this->conversions($today) : null,
            'months' => $months,
            'byMonth' => $byMonth,
            'chart' => [
                'labels' => array_map(fn (int $m) => $today->setDate($today->year, $m, 1)->format('M'), $months),
                'series' => array_values(array_map(fn (string $p) => [
                    'label' => Platform::name($p), 'color' => Platform::ALL[$p][1],
                    'data' => array_map(fn (int $m) => round($byMonth[$p][$m] ?? 0, 2), $months),
                ], array_keys($byMonth))),
            ],
        ];
    }

    /**
     * Whether Google is recording conversions: any in the last 30 days (today included), and the actions switched on.
     *
     * @return array{count: float, actions: Collection<int, ConversionAction>}
     */
    private function conversions(CarbonImmutable $today): array
    {
        return [
            'count' => (float) AdFigures::query($today->subDays(29), $today)->where('platform', 'google')->sum('conversions'),
            'actions' => ConversionAction::where('status', 'ENABLED')->orderByDesc('primary_for_goal')->orderByDesc('last_conversion_date')->orderBy('name')->get(),
        ];
    }

    /**
     * How much of the spending limit is used, and the day it runs out at the last 30 full days' rate.
     *
     * @return array{percent: ?float, left: ?float, rate: float, runs_out: ?CarbonImmutable}
     */
    private function limit(AdAccount $account, CarbonImmutable $today): array
    {
        $rate = (float) AdFigures::query($today->subDays(30), $today->subDay())->where('ad_account_id', $account->id)->sum('spend') / 30;
        if (! $account->spend_cap_paise) {
            return ['percent' => null, 'left' => null, 'rate' => $rate, 'runs_out' => null];
        }
        $left = max(0, ($account->spend_cap_paise - (int) $account->amount_spent_paise) / 100);
        $days = $rate > 0 ? $left / $rate : null;

        return [
            'percent' => $account->amount_spent_paise / $account->spend_cap_paise * 100,
            'left' => $left,
            'rate' => $rate,
            // More than ten years off is no date worth showing.
            'runs_out' => $days !== null && $days < 3650 ? $today->addDays((int) floor($days)) : null,
        ];
    }
}

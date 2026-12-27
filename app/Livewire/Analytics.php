<?php

namespace App\Livewire;

use App\Models\Ad;
use App\Models\Campaign;
use App\Support\AdFigures;
use App\Support\Objective;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

/**
 * Best and worst ads: per objective, ranked by the cost that fits it (App\Support\Objective). Ads that spent less than
 * scout.analytics_min_spend in the period are left out: too little to judge.
 */
#[Title('Analytics')]
class Analytics extends DataPage
{
    protected const VIEW = 'livewire.analytics';

    public const PERIODS = ['month' => 'This month', '3months' => 'Last 3 months'];

    private const SHOW = 5;

    #[Url(except: 'month')]
    public string $period = 'month';

    protected function data(): array
    {
        $to = CarbonImmutable::today();
        $from = $this->period === '3months' ? $to->subMonthsNoOverflow(3) : $to->startOfMonth();
        $minimum = config('scout.analytics_min_spend');

        $rows = AdFigures::query($from, $to)->groupBy('ad_id', 'campaign_id')
            ->selectRaw('ad_id, campaign_id, sum(spend) as spend, sum(impressions) as impressions, sum(link_clicks) as link_clicks, sum(results) as results')
            ->havingRaw('sum(spend) >= ?', [$minimum])->get();
        $ads = Ad::whereKey($rows->pluck('ad_id'))->pluck('name', 'id');
        $campaigns = Campaign::whereKey($rows->pluck('campaign_id')->unique())->get(['id', 'name', 'objective'])->keyBy('id');
        $rankings = $this->rankings($rows->pluck('ad_id'), $from, $to);

        $groups = $rows->map(function (object $r) use ($ads, $campaigns, $rankings) {
            $objective = Objective::of($campaigns[$r->campaign_id]?->objective);

            return [
                'ad_id' => $r->ad_id, 'name' => $ads[$r->ad_id] ?? $r->ad_id, 'campaign_id' => $r->campaign_id,
                'campaign' => $campaigns[$r->campaign_id]?->name ?? $r->campaign_id, 'objective' => $objective,
                'spend' => (float) $r->spend, 'results' => (int) $r->results, 'cost' => $objective->cost((float) $r->spend, (int) $r->results),
                'ctr' => $r->impressions > 0 ? $r->link_clicks / $r->impressions * 100 : null, 'rankings' => $rankings[$r->ad_id] ?? null,
            ];
        })->groupBy(fn (array $r) => $r['objective']->value);

        return [
            'from' => $from, 'to' => $to, 'minimum' => $minimum,
            'groups' => collect(Objective::cases())->filter(fn (Objective $o) => $groups->has($o->value))
                ->map(fn (Objective $o) => ['objective' => $o] + self::bestAndWorst($groups[$o->value])),
        ];
    }

    /**
     * Cheapest first; an ad with no results at all is worse than any that had some (then the bigger spend is worse).
     * The worst list never repeats an ad from the best list.
     *
     * @return array{count: int, best: Collection, worst: Collection}
     */
    private static function bestAndWorst(Collection $ads): array
    {
        $sorted = $ads->sort(fn (array $a, array $b) => [$a['cost'] === null, $a['cost'] ?? $a['spend']] <=> [$b['cost'] === null, $b['cost'] ?? $b['spend']])->values();
        $best = $sorted->whereNotNull('cost')->take(self::SHOW);

        return ['count' => $sorted->count(), 'best' => $best, 'worst' => $sorted->slice($best->count())->reverse()->take(self::SHOW)->values()];
    }

    /** Meta's rankings on the latest day in the period that had them (it gives none below 500 impressions). */
    private function rankings(Collection $adIds, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $latest = AdFigures::query($from, $to)->whereIn('ad_id', $adIds)->whereNotNull('quality_ranking')->where('quality_ranking', '!=', 'UNKNOWN')
            ->groupBy('ad_id')->selectRaw('ad_id, max(date) as date');

        return DB::table('ad_insights_daily as i')->joinSub($latest, 'l', fn ($j) => $j->on('l.ad_id', '=', 'i.ad_id')->on('l.date', '=', 'i.date'))
            ->get(['i.ad_id', 'i.quality_ranking', 'i.engagement_rate_ranking', 'i.conversion_rate_ranking'])->keyBy('ad_id');
    }
}

<?php

namespace App\Livewire;

use App\Models\Ad;
use App\Models\Campaign;
use App\Support\AdFigures;
use App\Support\ChannelType;
use App\Support\Format;
use App\Support\GoogleMeasure;
use App\Support\Objective;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

/**
 * Best and worst ads. Meta: per objective, ranked by the cost that fits it (App\Support\Objective). Google: per campaign
 * type (App\Support\ChannelType). Ads that spent less than scout.analytics_min_spend in the period are left out: too
 * little to judge.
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

        return [
            'from' => $from, 'to' => $to, 'minimum' => $minimum,
            'platforms' => array_filter(['meta' => $this->meta($from, $to, $minimum), 'google' => $this->google($from, $to, $minimum)]),
        ];
    }

    /** @return list<array<string, mixed>> one group per objective */
    private function meta(CarbonImmutable $from, CarbonImmutable $to, float $minimum): array
    {
        $rows = $this->sums('meta', $from, $to)->where('spend', '>=', $minimum);
        [$ads, $campaigns] = $this->names($rows);
        $rankings = $this->rankings($rows->pluck('ad_id'), $from, $to);
        $byObjective = $rows->groupBy(fn (object $r) => Objective::of($campaigns[$r->campaign_id]?->objective)->value);

        $groups = [];
        foreach (Objective::cases() as $o) {
            if (! $byObjective->has($o->value)) {
                continue;
            }
            $groups[] = [
                'key' => "meta-{$o->value}", 'title' => $o->label(), 'noun' => 'ad', 'ranked_by' => $o->costLabel(), 'then' => null, 'none' => 'no '.strtolower($o->resultLabel()),
                'note' => match ($o) {
                    Objective::Awareness => "Reach is each day's added up, so someone reached on two days counts twice.",
                    Objective::Leads => 'A lead is a form or website lead, a phone call, or a chat started.',
                    default => null,
                },
            ] + self::bestAndWorst($byObjective[$o->value]->map(fn (object $r) => [
                'id' => $r->ad_id, 'name' => $ads[$r->ad_id] ?? $r->ad_id, 'campaign_id' => $r->campaign_id, 'campaign' => $campaigns[$r->campaign_id]?->name ?? $r->campaign_id,
                'spend' => (float) $r->spend, 'cost' => $o->cost((float) $r->spend, (int) $r->results), 'ctr' => 0,
                'facts' => ['Spend' => Format::rupees($r->spend), $o->resultLabel() => Format::number($r->results)]
                    + ($o === Objective::Traffic ? ['Link CTR' => Format::percent(self::rate($r->link_clicks, $r->impressions), 2)] : []),
                'rankings' => self::rankingWords($rankings[$r->ad_id] ?? null),
            ]));
        }

        return $groups;
    }

    /** @return list<array<string, mixed>> one group per campaign type; Performance Max has no ads, so its campaigns are compared */
    private function google(CarbonImmutable $from, CarbonImmutable $to, float $minimum): array
    {
        $all = $this->sums('google', $from, $to);
        [$ads, $campaigns] = $this->names($all);
        $byType = $all->groupBy(fn (object $r) => ChannelType::of($campaigns[$r->campaign_id]?->channel_type)->value);

        $groups = [];
        foreach (ChannelType::cases() as $type) {
            // The whole group decides what it is ranked by, small ads included; only the bigger ones are ranked.
            $measure = $type->measure((float) $byType->get($type->value)?->sum('conversions'));
            $rows = $byType->get($type->value, collect())->where('spend', '>=', $minimum);
            if ($rows->isEmpty()) {
                continue;
            }
            $isMax = $type === ChannelType::PerformanceMax;
            $byCtr = $measure === GoogleMeasure::Clicks;
            $groups[] = [
                'key' => "google-{$type->value}", 'title' => $type->label(), 'noun' => $isMax ? 'campaign' : 'ad', 'ranked_by' => $measure->costLabel(),
                'then' => $byCtr ? 'the higher CTR first where that is equal' : null, 'none' => 'no '.strtolower($measure->resultLabel()),
                'note' => trim(($measure === GoogleMeasure::Conversions ? '' : 'No conversions were recorded for this type in this period.')
                    .($isMax ? ' Performance Max has no ads, so its campaigns are compared. Google counts map directions as conversions here, so they are not all leads.' : '')) ?: null,
            ] + self::bestAndWorst($rows->map(fn (object $r) => [
                'id' => $r->ad_id, 'name' => $isMax ? ($campaigns[$r->campaign_id]?->name ?? $r->campaign_id) : ($ads[$r->ad_id] ?? $r->ad_id),
                'campaign_id' => $r->campaign_id, 'campaign' => $isMax ? 'Whole campaign' : ($campaigns[$r->campaign_id]?->name ?? $r->campaign_id),
                'spend' => (float) $r->spend, 'cost' => $measure->cost((float) $r->spend, $measure->results($r)), 'ctr' => $ctr = self::rate($r->clicks, $r->impressions),
                'facts' => ['Spend' => Format::rupees($r->spend), $measure->resultLabel() => Format::count($measure->results($r))]
                    + ['Clicks' => Format::number($r->clicks), 'CTR' => Format::percent($ctr, 2)],
                'rankings' => null,
            ]));
        }

        return $groups;
    }

    private function sums(string $platform, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return AdFigures::query($from, $to)->where('platform', $platform)->groupBy('ad_id', 'campaign_id')->select('ad_id', 'campaign_id')->selectRaw(AdFigures::SUMS)->get();
    }

    /** @return array{Collection, Collection} ad names by ID, campaigns by ID */
    private function names(Collection $rows): array
    {
        return [
            Ad::whereKey($rows->pluck('ad_id'))->pluck('name', 'id'),
            Campaign::whereKey($rows->pluck('campaign_id')->unique())->get(['id', 'name', 'objective', 'channel_type'])->keyBy('id'),
        ];
    }

    private static function rate(int|string $part, int|string $of): ?float
    {
        return $of > 0 ? $part / $of * 100 : null;
    }

    /**
     * Cheapest first (then the higher CTR); an ad with no results at all is worse than any that had some (then the bigger
     * spend is worse). The worst list never repeats an ad from the best list.
     *
     * @return array{count: int, best: Collection, worst: Collection}
     */
    private static function bestAndWorst(Collection $ads): array
    {
        $order = fn (array $a) => [$a['cost'] === null, $a['cost'] ?? $a['spend'], -$a['ctr']];
        $sorted = $ads->sort(fn (array $a, array $b) => $order($a) <=> $order($b))->values();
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

    /** @return array<string, string> empty: Meta gave none */
    private static function rankingWords(?object $r): array
    {
        return $r === null ? [] : [
            'Quality' => Format::ranking($r->quality_ranking), 'Engagement' => Format::ranking($r->engagement_rate_ranking), 'Conversion' => Format::ranking($r->conversion_rate_ranking),
        ];
    }
}

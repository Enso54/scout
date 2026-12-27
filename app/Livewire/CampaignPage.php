<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CampaignSetting;
use App\Support\AdFigures;
use App\Support\ChannelType;
use App\Support\Format;
use App\Support\Objective;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

/** One campaign: its ad sets (on Google: ad groups or asset groups) and ads, their figures for the chosen days, and day by day for the one opened. */
#[Title('Campaign')]
class CampaignPage extends DataPage
{
    use ChoosesDates;

    protected const VIEW = 'livewire.campaign-page';

    #[Locked]
    public string $campaignId = '';

    /** The ad (or asset group) whose days are shown; '' for the whole campaign's days only. */
    public string $openAd = '';

    public function mount(string $campaign): void
    {
        $this->authorize('use-scout');
        abort_unless(Campaign::whereKey($campaign)->exists(), 404);
        $this->campaignId = $campaign;
    }

    public function toggleAd(string $id): void
    {
        $this->authorize('use-scout');
        $this->openAd = $this->openAd === $id ? '' : $id;
    }

    /** Always-on campaigns are meant to run without a break; the alert rules (step 5) use this. */
    public function toggleAlwaysOn(): void
    {
        $this->authorize('use-scout');
        $campaign = Campaign::findOrFail($this->campaignId);
        $setting = CampaignSetting::firstOrNew(['campaign_id' => $campaign->id]);
        $setting->always_on = ! $setting->always_on;
        $setting->save();
        AuditLog::record('campaign_always_on', ['campaign_id' => $campaign->id, 'name' => $campaign->name, 'always_on' => $setting->always_on ? 'on' : 'off']);
    }

    protected function data(): array
    {
        $campaign = Campaign::with(['adSets' => fn ($q) => $q->orderByDesc('start_time')->orderBy('id'), 'adSets.ads' => fn ($q) => $q->orderBy('name'), 'setting'])
            ->findOrFail($this->campaignId);
        [$from, $to] = $this->dates();
        $mine = ['campaign_id' => $campaign->id];
        $isMax = $campaign->kind() === ChannelType::PerformanceMax;
        $days = match (true) {
            $this->openAd === '' => collect(),
            $isMax => AdFigures::assetGroups($campaign->id, $from, $to)->where('ad_set_id', $this->openAd)->orderByDesc('date')->get(),
            default => AdFigures::query($from, $to)->where($mine + ['ad_id' => $this->openAd])->orderByDesc('date')->get(),
        };

        return [
            'campaign' => $campaign,
            'status' => $campaign->currentStatus(),
            'kind' => $campaign->kind(),
            'isMax' => $isMax,
            'perAd' => $isMax ? AdFigures::perAssetGroup($campaign->id, $from, $to) : AdFigures::per('ad_id', $from, $to, $mine),
            'perSet' => AdFigures::per('ad_set_id', $from, $to, $mine),
            'perDay' => AdFigures::per('date', $from, $to, $mine)->sortKeysDesc(),
            'columns' => $this->columns($campaign->kind()),
            'adDays' => $days,
            'dateFrom' => $from,
            'dateTo' => $to,
        ];
    }

    /**
     * The columns of an ad's days.
     *
     * @return array<string, callable(object): string>
     */
    private function columns(Objective|ChannelType $kind): array
    {
        $ratio = fn (float $part, float $of, int $times = 1) => $of > 0 ? $part / $of * $times : null;
        $rates = [
            'Clicks' => fn ($d) => Format::number($d->clicks),
            'CTR' => fn ($d) => Format::percent($ratio($d->clicks, $d->impressions, 100), 2),
            'CPC' => fn ($d) => Format::rupees($ratio($d->spend, $d->clicks), 2),
            'CPM' => fn ($d) => Format::rupees($ratio($d->spend, $d->impressions, 1000), 2),
        ];
        $first = ['Spend' => fn ($d) => Format::rupees($d->spend, 2), 'Impressions' => fn ($d) => Format::number($d->impressions)];
        if ($kind instanceof ChannelType) {
            return $first + $rates + ['Conversions' => fn ($d) => Format::count($d->conversions)]
                + (in_array($kind, [ChannelType::Video, ChannelType::DemandGen], true) ? ['Views' => fn ($d) => Format::number($d->video_views)] : []);
        }

        return $first + ['Reach' => fn ($d) => Format::number($d->reach), 'Frequency' => fn ($d) => Format::number($d->frequency, 2)] + [
            'Clicks' => $rates['Clicks'],
            'CTR' => fn ($d) => Format::percent($d->ctr === null ? null : (float) $d->ctr, 2),
            'CPC' => fn ($d) => Format::rupees($d->cpc, 2),
            'CPM' => fn ($d) => Format::rupees($d->cpm, 2),
        ] + [$kind->resultLabel() => fn ($d) => Format::number($kind === Objective::Awareness ? $d->reach : $d->results)];
    }
}

<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\CampaignSetting;
use App\Support\AdFigures;
use App\Support\Objective;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

/** One campaign: its ad sets and ads, their figures for the chosen days, and day by day for the one opened. */
#[Title('Campaign')]
class CampaignPage extends DataPage
{
    use ChoosesDates;

    protected const VIEW = 'livewire.campaign-page';

    #[Locked]
    public string $campaignId = '';

    /** The ad whose days are shown; '' for the whole campaign's days only. */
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
        $perAd = AdFigures::per('ad_id', $from, $to, $mine);

        return [
            'campaign' => $campaign,
            'status' => $campaign->currentStatus(),
            'objective' => Objective::of($campaign->objective),
            'perAd' => $perAd,
            'perSet' => AdFigures::per('ad_set_id', $from, $to, $mine),
            'perDay' => AdFigures::per('date', $from, $to, $mine)->sortKeysDesc(),
            'adDays' => $this->openAd === '' ? collect() : AdFigures::query($from, $to)->where($mine + ['ad_id' => $this->openAd])->orderByDesc('date')
                ->get(['date', 'spend', 'impressions', 'reach', 'frequency', 'clicks', 'ctr', 'cpc', 'cpm', 'results']),
            'dateFrom' => $from,
            'dateTo' => $to,
        ];
    }
}

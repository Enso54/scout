<?php

namespace App\Livewire;

use App\Models\Campaign;
use App\Support\AdFigures;
use App\Support\CampaignStatus;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;

/** Every campaign with its real status and its figures for the chosen days. Opens on what is running now. */
#[Title('Campaigns')]
class Campaigns extends DataPage
{
    use ChoosesDates;

    protected const VIEW = 'livewire.campaigns';

    /** running (Live and Ending), all, or one CampaignStatus. */
    #[Url(except: 'running')]
    public string $status = 'running';

    /** meta, google, or '' for both. */
    #[Url(except: '')]
    public string $platform = '';

    /** An App\Support\Objective or App\Support\ChannelType, or '' for all. */
    #[Url(except: '')]
    public string $objective = '';

    protected function data(): array
    {
        [$from, $to] = $this->dates();
        $figures = AdFigures::per('campaign_id', $from, $to);
        $none = (object) ['spend' => 0, 'impressions' => 0, 'clicks' => 0];
        $wanted = match ($this->status) {
            'running' => array_filter(CampaignStatus::cases(), fn (CampaignStatus $s) => $s->isRunning()),
            'all' => CampaignStatus::cases(),
            default => array_filter([CampaignStatus::tryFrom($this->status)]) ?: CampaignStatus::cases(),
        };
        $order = array_flip(array_column(CampaignStatus::cases(), 'value'));

        $rows = Campaign::with(['adSets:id,campaign_id,type,status,effective_status,start_time,end_time', 'adSets.ads:id,ad_set_id,status,effective_status,approval_status,review_status', 'setting'])
            ->when($this->platform !== '', fn ($q) => $q->where('platform', $this->platform))->get()
            ->map(fn (Campaign $c) => ['campaign' => $c, 'status' => $c->currentStatus(), 'kind' => $c->kind(), 'figures' => $figures[$c->id] ?? $none])
            ->filter(fn (array $r) => in_array($r['status'], $wanted, true) && ($this->objective === '' || $r['kind']->value === $this->objective))
            ->sortBy([fn ($a, $b) => $order[$a['status']->value] <=> $order[$b['status']->value], fn ($a, $b) => $b['figures']->spend <=> $a['figures']->spend])
            ->values();

        return ['rows' => $rows, 'dateFrom' => $from, 'dateTo' => $to, 'any' => $rows->isNotEmpty() || Campaign::exists()];
    }

    public function showAll(): void
    {
        $this->authorize('use-scout');
        $this->status = 'all';
        $this->objective = '';
        $this->platform = '';
    }
}

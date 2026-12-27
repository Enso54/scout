<?php

namespace App\Livewire;

use App\Models\Campaign;
use App\Support\AdFigures;
use App\Support\CampaignStatus;
use App\Support\Objective;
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

    /** An App\Support\Objective, or '' for all. */
    #[Url(except: '')]
    public string $objective = '';

    protected function data(): array
    {
        [$from, $to] = $this->dates();
        $figures = AdFigures::per('campaign_id', $from, $to);
        $none = (object) ['spend' => 0, 'impressions' => 0, 'clicks' => 0];
        $wanted = match ($this->status) {
            'running' => [CampaignStatus::Live, CampaignStatus::Ending],
            'all' => CampaignStatus::cases(),
            default => array_filter([CampaignStatus::tryFrom($this->status)]) ?: CampaignStatus::cases(),
        };
        $order = array_flip(array_column(CampaignStatus::cases(), 'value'));

        $rows = Campaign::with(['adSets:id,campaign_id,status,start_time,end_time', 'adSets.ads:id,ad_set_id,status,effective_status', 'setting'])->get()
            ->map(fn (Campaign $c) => ['campaign' => $c, 'status' => $c->currentStatus(), 'objective' => Objective::of($c->objective), 'figures' => $figures[$c->id] ?? $none])
            ->filter(fn (array $r) => in_array($r['status'], $wanted, true) && ($this->objective === '' || $r['objective']->value === $this->objective))
            ->sortBy([fn ($a, $b) => $order[$a['status']->value] <=> $order[$b['status']->value], fn ($a, $b) => $b['figures']->spend <=> $a['figures']->spend])
            ->values();

        return ['rows' => $rows, 'dateFrom' => $from, 'dateTo' => $to, 'any' => $rows->isNotEmpty() || Campaign::exists()];
    }

    public function showAll(): void
    {
        $this->authorize('use-scout');
        $this->status = 'all';
        $this->objective = '';
    }
}

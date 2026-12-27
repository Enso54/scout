<?php

namespace App\Livewire;

use Carbon\CarbonImmutable;
use Livewire\Attributes\Url;
use Throwable;

/** The date range on Campaigns and a campaign's page. "Last N days" are full days up to yesterday, as in Ads Manager. */
trait ChoosesDates
{
    public const RANGES = ['today' => 'Today', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month', 'custom' => 'Custom…'];

    #[Url(except: '30d')]
    public string $range = '30d';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public function updatedRange(): void
    {
        $this->authorize('use-scout');
        if ($this->range === 'custom' && ($this->from === '' || $this->to === '')) {
            $this->from = now()->subDays(30)->toDateString();
            $this->to = now()->toDateString();
        }
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    protected function dates(): array
    {
        $today = CarbonImmutable::today();

        return match ($this->range) {
            'today' => [$today, $today],
            '7d' => [$today->subDays(7), $today->subDay()],
            'month' => [$today->startOfMonth(), $today],
            'custom' => $this->customDates($today),
            default => [$today->subDays(30), $today->subDay()],
        };
    }

    /** Whatever was typed (or put in the address): a wrong date falls back, and two in the wrong order are swapped. */
    private function customDates(CarbonImmutable $today): array
    {
        $parse = function (string $value, CarbonImmutable $fallback) {
            try {
                return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? CarbonImmutable::createFromFormat('!Y-m-d', $value) : $fallback;
            } catch (Throwable) {
                return $fallback;
            }
        };
        $from = $parse($this->from, $today->subDays(30));
        $to = $parse($this->to, $today);

        return $from->lte($to) ? [$from, $to] : [$to, $from];
    }
}

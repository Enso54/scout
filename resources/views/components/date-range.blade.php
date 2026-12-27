{{-- The date range controls of App\Livewire\ChoosesDates. --}}
@props(['range'])
<div><label class="label" for="range">Days</label>
    <select id="range" wire:model.live="range" class="field w-auto">
        @foreach (App\Livewire\Campaigns::RANGES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
    </select></div>
@if ($range === 'custom')
    <div><label class="label" for="from">From</label><input id="from" type="date" wire:model.live.debounce.500ms="from" class="field w-auto"></div>
    <div><label class="label" for="to">To</label><input id="to" type="date" wire:model.live.debounce.500ms="to" class="field w-auto"></div>
@endif

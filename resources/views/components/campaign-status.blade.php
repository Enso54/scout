@props(['status'])
<span {{ $attributes->class(['badge', $status->badge()]) }}>{{ $status->label() }}</span>

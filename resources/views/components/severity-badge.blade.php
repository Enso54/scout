{{-- Alert severity: outlined, a faint tint, and the name written, so colour is never the only signal (docs/design.md). --}}
@props(['severity'])
@php
    $classes = [
        'urgent' => 'border-severity-urgent/60 bg-severity-urgent/10 text-severity-urgent-text',
        'warning' => 'border-severity-warning/60 bg-severity-warning/10 text-severity-warning',
        'info' => 'border-severity-info/60 bg-severity-info/10 text-severity-info',
        'resolved' => 'border-severity-resolved/60 bg-severity-resolved/10 text-severity-resolved',
        'snoozed' => 'border-severity-snoozed/60 bg-severity-snoozed/10 text-severity-snoozed-text',
    ];
@endphp
<span {{ $attributes->class(['badge', $classes[$severity] ?? $classes['info']]) }}>{{ ucfirst($severity) }}</span>

{{-- One clear state for a connection: a word and an icon, then how to fix a problem. --}}
@props(['connection', 'words' => 'connections.state', 'explain' => true])
@php($state = $connection?->state()->value ?? 'none')
<div role="status" data-state="{{ $state }}">
    <p @class([
        'inline-flex items-center gap-2 rounded-full px-3 py-1 text-sm font-semibold',
        'bg-brand-pale text-ink' => $state === 'none',
        'bg-ok-pale text-ok' => $state === 'connected',
        'bg-bad-pale text-bad' => $state === 'problem',
    ])>
        <span aria-hidden="true">{{ ['none' => '○', 'connected' => '✓', 'problem' => '!'][$state] }}</span>
        {{ __("$words.$state") }}
        @if ($state === 'connected' && $connection->simulated)
            <span class="bg-sun text-ink rounded px-1.5">{{ __('orders.test') }}</span>
        @endif
    </p>
    @if ($explain && $state === 'problem')
        <p class="mt-3 font-semibold">{{ __("connections.problem.{$connection->problem}.0") }}</p>
        <p class="mt-1">{{ __("connections.problem.{$connection->problem}.1") }}</p>
    @endif
</div>

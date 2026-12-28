{{-- One clear state for a connection, then how to fix a problem. --}}
@props(['connection', 'words' => 'connections.state'])
@php($state = $connection?->state()->value ?? 'none')
<div role="status" data-state="{{ $state }}">
    <p class="flex flex-wrap items-center gap-2">
        <x-badge :tone="['none' => 'info', 'connected' => 'ok', 'problem' => 'bad'][$state]" :icon="['none' => 'off', 'connected' => 'check', 'problem' => 'alert'][$state]">{{ __("$words.$state") }}</x-badge>
        @if ($state === 'connected' && $connection->simulated)
            <x-test-mark />
        @endif
    </p>
    @if ($state === 'problem')
        <p class="mt-3 font-semibold">{{ __("connections.problem.{$connection->issue()}.0", ['name' => $connection->name()]) }}</p>
        <p class="mt-1">{{ __("connections.problem.{$connection->issue()}.1", ['name' => $connection->name()]) }}</p>
    @endif
</div>

@php($connected = $store?->state()->value === 'connected')
<x-heading :title="__('setup.store.heading')" :intro="__('setup.store.intro')" />

<ol class="flex list-decimal flex-col gap-2 pl-5">
    @foreach (__('setup.store.how') as $line)
        <li>{{ $line }}</li>
    @endforeach
</ol>

<x-card class="flex flex-col gap-5">
    <x-copy name="address" :label="__('setup.store.address')" :value="route('store.orders', $store->public_id)" />
    @if ($newKey !== '')
        <div wire:key="new-{{ $newKey }}">
            <x-copy name="key" :label="__('setup.store.key')" :value="$newKey" />
            <p class="text-small mt-2 font-medium">{{ __('setup.store.key_once') }}</p>
        </div>
    @else
        <div>
            <p class="mb-2 font-medium">{{ __('setup.store.key') }}</p>
            <p class="font-mono">{{ $store->masked() }}</p>
            <p class="text-soft text-small mt-2">{{ __('setup.store.key_hidden') }}</p>
        </div>
    @endif
    @if ($newKey === '' || $store->problem === 'bad_key')
        <div><x-button variant="quiet" data-open="renew-key">{{ __('setup.store.renew') }}</x-button></div>
    @endif
    <p class="text-soft text-small">{{ __('setup.store.help') }}</p>
</x-card>
<x-confirm id="renew-key" :title="__('setup.store.renew_title')" :text="__('setup.store.renew_text')">
    <x-button variant="danger" wire:click="createStoreKey" data-close>{{ __('setup.store.renew') }}</x-button>
</x-confirm>

<x-card>
    @if ($store->check_started_at)
        <div wire:poll.2s="waitForStore">
            <x-loading :text="__('setup.store.waiting')" />
            <p class="text-soft mt-3">{{ __('setup.store.waiting_help') }}</p>
        </div>
    @else
        <x-connection :connection="$store" />
        @if ($connected && $lastOrder)
            <p class="mt-3 font-medium">{{ __('setup.store.arrived', ['number' => $lastOrder->number, 'time' => $lastOrder->created_at->timezone('Africa/Casablanca')->format('H:i')]) }}</p>
        @endif
    @endif
    @unless ($connected || $store->check_started_at)
        <x-button wire:click="checkStore" class="mt-5">{{ __('setup.store.check') }}</x-button>
    @endunless
</x-card>

<div><x-button wire:click="leaveStore" :variant="$connected ? 'main' : 'second'">{{ $connected ? __('setup.continue') : __('setup.skip') }}</x-button></div>

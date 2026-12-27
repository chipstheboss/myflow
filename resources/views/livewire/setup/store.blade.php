@php($connected = $store?->state()->value === 'connected')
<div>
    <h1>{{ __('setup.store.heading') }}</h1>
    <p class="text-soft mt-2">{{ __('setup.store.intro') }}</p>
</div>

<ol class="flex list-decimal flex-col gap-2 pl-5">
    @foreach (__('setup.store.how') as $line)
        <li>{{ $line }}</li>
    @endforeach
</ol>

@if ($store === null)
    <button wire:click="createStoreKey" class="btn-main">{{ __('setup.store.create') }}</button>
@else
    <section class="card flex flex-col gap-4">
        <x-copy name="address" :label="__('setup.store.address')" :value="route('store.orders', $store->public_id)" />
        @if ($newKey !== '')
            <div wire:key="new-{{ $newKey }}">
                <x-copy name="key" :label="__('setup.store.key')" :value="$newKey" />
                <p class="mt-1.5 text-sm font-medium">{{ __('setup.store.key_once') }}</p>
            </div>
        @else
            <div>
                <p class="mb-1.5 font-medium">{{ __('setup.store.key') }}</p>
                <p class="font-mono">{{ $store->maskedKey() }}</p>
                <p class="text-soft mt-1.5 text-sm">{{ __('setup.store.key_hidden') }}</p>
            </div>
        @endif
        @if ($newKey === '' || $store->problem === 'bad_key')
            <div>
                <button wire:click="createStoreKey" class="btn-link">{{ __('setup.store.renew') }}</button>
                <p class="text-soft text-sm">{{ __('setup.store.renew_help') }}</p>
            </div>
        @endif
        <p class="text-soft text-sm">{{ __('setup.store.help') }}</p>
    </section>

    <section class="card">
        @if ($store->check_started_at)
            <div wire:poll.2s="waitForStore" role="status">
                <p class="flex items-center gap-3 font-semibold"><span aria-hidden="true" class="bg-sun size-3 shrink-0 rounded-full motion-safe:animate-ping"></span>{{ __('setup.store.waiting') }}</p>
                <p class="text-soft mt-2">{{ __('setup.store.waiting_help') }}</p>
            </div>
        @else
            <x-state :connection="$store" />
            @if ($connected && $lastOrder)
                <p class="mt-3 font-medium">{{ __('setup.store.arrived', ['number' => $lastOrder->number, 'time' => $lastOrder->created_at->timezone('Africa/Casablanca')->format('H:i')]) }}</p>
            @endif
        @endif
        @unless ($connected || $store->check_started_at)
            <button wire:click="checkStore" class="btn-main mt-4">{{ __('setup.store.check') }}</button>
        @endunless
    </section>
@endif

<button wire:click="leaveStore" @class(['btn-main' => $connected, 'btn-second' => ! $connected])>{{ $connected ? __('setup.continue') : __('setup.skip') }}</button>

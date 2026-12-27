@php($connected = $courier?->state()->value === 'connected')
<div>
    <h1>{{ __('setup.courier.heading') }}</h1>
    <p class="text-soft mt-2">{{ __('setup.courier.intro') }}</p>
</div>

<section class="card">
    <x-state :connection="$courier" words="connections.state_courier" />
    @if ($connected && $courier->simulated)
        <p class="mt-3">{{ __('setup.courier.simulated') }}</p>
    @endif
</section>

<form wire:submit="checkCourier" class="flex flex-col gap-5" novalidate>
    <x-field name="courierKey" type="password" autocomplete="off" :label="__('setup.courier.key')"
        :help="$courier ? __('setup.courier.key_saved', ['key' => $courier->maskedKey()]) : __('setup.courier.key_help')" />
    <x-field name="courierId" autocomplete="off" :label="__('setup.courier.id')"
        :help="($courier->credentials['customer_id'] ?? null) ? __('setup.courier.id_saved') : __('setup.courier.id_help')" />
    <button @class(['btn-main' => ! $connected, 'btn-second' => $connected])>
        <span wire:loading.remove wire:target="checkCourier">{{ __('setup.courier.check') }}</span>
        <span wire:loading wire:target="checkCourier">{{ __('setup.courier.checking') }}</span>
    </button>
</form>

<button wire:click="leaveCourier" @class(['btn-main' => $connected, 'btn-second' => ! $connected])>{{ $connected ? __('setup.continue') : __('setup.skip') }}</button>

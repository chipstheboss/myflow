@php($storeReady = $store?->state()->value === 'connected')
<section class="flex flex-col gap-6" data-success>
    <span aria-hidden="true" class="bg-ok-pale text-ok flex size-14 items-center justify-center rounded-full"><x-icon name="check" class="size-7" /></span>
    <x-heading :title="__('setup.success.heading')">
        <p class="mt-3"><strong>{{ $automation->title() }}</strong> : {{ __('setup.success.'.($storeReady ? 'ready' : 'store_missing')) }}</p>
    </x-heading>
    <x-card :title="__('setup.success.connections')">
        <dl class="flex flex-col gap-4">
            <div><dt class="mb-2 font-medium">{{ $store?->name() ?? __('stores.none') }}</dt><dd><x-connection :connection="$store" /></dd></div>
            <div><dt class="mb-2 font-medium">{{ $courier?->name() ?? __('couriers.none') }}</dt><dd><x-connection :connection="$courier" words="connections.state_courier" /></dd></div>
            <div><dt class="mb-2 font-medium">WhatsApp</dt><dd><x-connection :connection="$whatsapp" words="connections.state_courier" /></dd></div>
        </dl>
    </x-card>
    <p class="text-soft">{{ __($whatsapp?->live_since ? 'pages.simulated_parcels' : 'pages.simulated') }}</p>
    <div class="flex flex-col gap-3">
        @if ($storeReady && ! $whatsapp?->usable())
            <x-button :href="route('settings.whatsapp')">{{ __('setup.success.connect_whatsapp') }}</x-button>
            <x-button variant="second" :href="route('home')">{{ __('setup.success.home') }}</x-button>
        @elseif ($storeReady)
            <x-button :href="route('home')">{{ __('setup.success.home') }}</x-button>
        @else
            <x-button :href="route('setup', 2)">{{ __('setup.success.connect_store') }}</x-button>
            <x-button variant="second" :href="route('home')">{{ __('setup.success.home') }}</x-button>
        @endif
        <x-button variant="quiet" class="self-start" wire:click="startTest">{{ __('setup.test.restart') }}</x-button>
    </div>
</section>

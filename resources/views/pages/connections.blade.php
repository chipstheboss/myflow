<x-layout nav :title="__('pages.settings.connections')">
    <x-heading :title="__('pages.settings.connections')" :intro="__('connections.quick.intro')" />
    @if (session('success'))<x-message :title="session('success')">{{ session('note') }}</x-message>@endif
    @livewire('connect-keys')
    <x-card data-connect="whatsapp">
        <h2 class="text-lead mb-4 flex items-center gap-3 font-semibold"><span aria-hidden="true" class="bg-brand-pale text-brand rounded-control flex size-11 shrink-0 items-center justify-center"><x-icon name="message" /></span>WhatsApp</h2>
        <x-connection :connection="$whatsapp" words="connections.state_courier" />
        <p class="text-soft mt-3">{{ __('connections.quick.whatsapp') }}</p>
        <x-button variant="quiet" class="mt-1" :href="route('settings.whatsapp')">{{ $whatsapp?->hasAccess() ? __('pages.settings.manage', ['name' => 'WhatsApp']) : __('pages.settings.add_whatsapp') }}</x-button>
    </x-card>
    <div class="flex flex-wrap items-center gap-x-6">
        <x-button variant="quiet" :href="route('settings.couriers')">{{ __('pages.settings.courier_choice') }}</x-button>
        <x-button variant="quiet" :href="route('settings.cities')">{{ __('pages.settings.cities') }}@if ($unknownCities) ({{ $unknownCities }})@endif</x-button>
    </div>
</x-layout>

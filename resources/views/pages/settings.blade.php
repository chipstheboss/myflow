<x-layout nav :title="__('pages.settings.title')">
    <x-heading :title="__('pages.settings.title')" />
    @if (session('success'))<x-message :title="session('success')">{{ session('note') }}</x-message>@endif
    <x-card :title="__('pages.settings.shop')">
        @if ($seller->shop_name)
            <p class="font-medium">{{ $seller->shop_name }}</p>
            <p class="text-soft">{{ $seller->shop_city }}, {{ $seller->shop_phone }}</p>
        @else
            <p class="text-soft">{{ __('pages.settings.no_shop') }}</p>
        @endif
        <x-button variant="quiet" class="mt-2" :href="route('setup', 1)">{{ __('pages.settings.edit_shop') }}</x-button>
    </x-card>
    <x-card :title="__('pages.settings.connections')">
        @foreach ([$store, ...$couriers] as $connection)
            <div class="border-line border-t py-4 first-of-type:border-t-0 first-of-type:pt-0">
                <p class="mb-2 flex flex-wrap items-center gap-2 font-medium">{{ $connection?->name() ?? __('connections.ellectroma') }} @if ($connection?->company && $connection->company === $seller->courier)<x-badge>{{ __('pages.settings.usual') }}</x-badge>@endif</p>
                <x-connection :connection="$connection" :words="$connection?->company ? 'connections.state_courier' : 'connections.state'" />
                <x-button variant="quiet" class="mt-1" :href="$connection?->link() ?? route('setup', 2)">{{ __('pages.settings.manage', ['name' => $connection?->name() ?? __('connections.ellectroma')]) }}</x-button>
            </div>
        @endforeach
        @if ($couriers->isEmpty())
            <div class="border-line border-t py-4">
                <p class="mb-2 font-medium">{{ __('couriers.none') }}</p>
                <x-connection :connection="null" words="connections.state_courier" />
            </div>
        @endif
        <div class="border-line flex flex-wrap items-center gap-x-6 border-t pt-3">
            <x-button variant="quiet" :href="route('settings.connect')">{{ __('pages.settings.add_courier') }}</x-button>
            <x-button variant="quiet" :href="route('settings.couriers')">{{ __('pages.settings.courier_choice') }}</x-button>
            <x-button variant="quiet" :href="route('settings.cities')">{{ __('pages.settings.cities') }}@if ($unknownCities) ({{ $unknownCities }})@endif</x-button>
            @if (config('couriers.demo_page'))<x-button variant="quiet" :href="route('demo')">{{ __('pages.settings.demo') }}</x-button>@endif
        </div>
    </x-card>
    <x-card :title="__('pages.settings.account')">
        <p class="text-soft mb-5">{{ $seller->name }}, {{ $seller->email }}</p>
        <form method="POST" action="{{ route('logout') }}">@csrf
            <x-button variant="second" type="submit">{{ __('auth.logout') }}</x-button>
        </form>
    </x-card>
</x-layout>

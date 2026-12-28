<x-layout nav :title="__('pages.settings.title')">
    <x-heading :title="__('pages.settings.title')" />
    <x-card :title="__('pages.settings.shop')">
        @if ($seller->shop_name)
            <p class="font-medium">{{ $seller->shop_name }}</p>
            <p class="text-soft">{{ $seller->shop_city }}, {{ $seller->shop_phone }}</p>
        @else
            <p class="text-soft">{{ __('pages.settings.no_shop') }}</p>
        @endif
        <x-button variant="quiet" class="mt-2" :href="route('setup', 1)">{{ __('pages.settings.edit_shop') }}</x-button>
    </x-card>
    @if (config('couriers.demo_page'))
        <x-card :title="__('pages.settings.demo')">
            <p class="text-soft mb-2">{{ __('pages.home.functions.account.demo.1') }}</p>
            <x-button variant="quiet" :href="route('demo')">{{ __('pages.home.functions.account.demo.0') }}</x-button>
        </x-card>
    @endif
    <x-card :title="__('pages.settings.account')">
        <p class="text-soft mb-5">{{ $seller->name }}, {{ $seller->email }}</p>
        <form method="POST" action="{{ route('logout') }}">@csrf
            <x-button variant="second" type="submit">{{ __('auth.logout') }}</x-button>
        </form>
    </x-card>
</x-layout>

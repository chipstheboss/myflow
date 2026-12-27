<x-heading :title="__('setup.shop.heading')" :intro="__('setup.shop.intro')" />
<form wire:submit="saveShop" class="flex flex-col gap-5" novalidate>
    <x-input name="shopName" wire:model="shopName" :label="__('setup.shop.name')" autocomplete="organization" />
    <x-input name="shopCity" wire:model="shopCity" :label="__('setup.shop.city')" list="cities" autocomplete="address-level2" />
    <datalist id="cities">
        @foreach (__('setup.shop.cities') as $city)
            <option value="{{ $city }}"></option>
        @endforeach
    </datalist>
    <x-input name="shopPhone" wire:model="shopPhone" :label="__('setup.shop.phone')" :help="__('setup.shop.phone_help')" type="tel" autocomplete="tel" />
    <x-button type="submit">{{ __('setup.continue') }}</x-button>
</form>

<div>
    <h1>{{ __('setup.shop.heading') }}</h1>
    <p class="text-soft mt-2">{{ __('setup.shop.intro') }}</p>
</div>
<form wire:submit="saveShop" class="flex flex-col gap-5" novalidate>
    <x-field name="shopName" :label="__('setup.shop.name')" autocomplete="organization" />
    <x-field name="shopCity" :label="__('setup.shop.city')" list="cities" autocomplete="address-level2" />
    <datalist id="cities">
        @foreach (__('setup.shop.cities') as $city)
            <option value="{{ $city }}"></option>
        @endforeach
    </datalist>
    <x-field name="shopPhone" :label="__('setup.shop.phone')" :help="__('setup.shop.phone_help')" type="tel" autocomplete="tel" />
    <button class="btn-main">{{ __('setup.continue') }}</button>
</form>

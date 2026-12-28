{{-- Who receives the order: the same four fields to add one and to correct one. --}}
<div class="grid gap-5 sm:grid-cols-2">
    <x-input name="name" wire:model="name" :label="__('order.fields.name')" autocomplete="off" />
    <x-input name="phone" type="tel" wire:model="phone" :label="__('order.fields.phone')" :help="__('setup.shop.phone_help')" autocomplete="off" />
    <x-input name="city" wire:model="city" :label="__('order.fields.city')" list="cities" autocomplete="off" />
    <x-input name="address" wire:model="address" :label="__('order.fields.address')" autocomplete="off" />
    <datalist id="cities">
        @foreach (array_keys(config('cities')) as $city)<option value="{{ $city }}"></option>@endforeach
    </datalist>
</div>

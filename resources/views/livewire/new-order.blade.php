<div class="gap-section flex flex-col">
    <div>
        <x-button variant="quiet" :href="route('orders')">{{ __('order.back') }}</x-button>
        <x-heading :title="__('stores.new.title')" :intro="__('stores.new.intro')" />
    </div>
    <form wire:submit="save" class="gap-section flex flex-col" novalidate>
        <x-card :title="__('order.customer')">
            <x-customer-fields />
        </x-card>
        <x-card :title="__('stores.new.order')">
            <div class="grid gap-5 sm:grid-cols-2">
                <div class="sm:col-span-2"><x-input name="product" wire:model="product" :label="__('stores.new.product')" autocomplete="off" /></div>
                <x-input name="quantity" wire:model="quantity" :label="__('stores.new.quantity')" inputmode="numeric" maxlength="3" autocomplete="off" />
                <x-input name="total" wire:model="total" :label="__('stores.new.total')" inputmode="decimal" autocomplete="off" />
            </div>
            <div class="mt-5 flex flex-col gap-3">
                <x-option type="checkbox" name="paid" wire:model="paid" value="1" :note="__('stores.new.paid_note')">{{ __('stores.new.paid') }}</x-option>
                <x-option type="checkbox" name="start" wire:model="start" value="1" :note="__('stores.new.start_note')">{{ __('stores.new.start') }}</x-option>
            </div>
        </x-card>
        <x-button type="submit" class="self-start">{{ __('stores.new.save') }}</x-button>
    </form>
</div>

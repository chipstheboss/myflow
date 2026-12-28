{{-- Paste, then save. For a website give name, label and help; for a delivery company, the company itself knows its fields. --}}
@props(['save', 'courier' => null, 'name' => null, 'label' => null, 'help' => null, 'main' => false, 'cancel' => false])
<form wire:submit="{{ $save }}" {{ $attributes->class('flex flex-col gap-5') }} novalidate>
    @if ($courier)
        @foreach ($courier->fields() as $field)
            <x-input name="access.{{ $field }}" wire:model="access.{{ $field }}" :type="$field === 'key' ? 'password' : 'text'" autocomplete="off"
                :label="__('couriers.fields.'.$field.'.label', ['company' => $courier->name()])" :help="$courier->help($field)" />
        @endforeach
    @else
        <x-input :name="$name" wire:model="{{ $name }}" type="password" autocomplete="off" :label="$label" :help="$help" />
    @endif
    <div class="flex flex-col gap-3 sm:flex-row">
        <x-button type="submit" :variant="$main ? 'main' : 'second'">{{ __('stores.save') }}</x-button>
        @if ($cancel)<x-button variant="quiet" wire:click="cancel">{{ __('connections.quick.cancel') }}</x-button>@endif
    </div>
</form>

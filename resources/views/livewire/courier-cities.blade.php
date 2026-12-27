<div class="gap-section flex flex-col">
    <x-heading :title="__('couriers.cities.title')" :intro="__('couriers.cities.intro')" />
    @if ($saved)<x-message :title="$saved">{{ $next }}</x-message>@endif

    @if ($toRecognise->isEmpty())
        <x-empty icon="check" :title="__('couriers.cities.empty_title')" :text="__('couriers.cities.empty_text')">
            <x-button :href="route('orders')">{{ __('couriers.cities.empty_button') }}</x-button>
        </x-empty>
    @endif
    @foreach ([[$toRecognise, null], [$recognised, 'recognised']] as [$cities, $heading])
        @if ($heading && $cities->isNotEmpty())
            <h2 class="text-lead mt-2 font-semibold">{{ __("couriers.cities.$heading") }}</h2>
        @endif
        @foreach ($cities as $city)
            <x-card wire:key="city-{{ $city->id }}">
                <form wire:submit="save({{ $city->id }})" class="flex flex-col gap-4">
                    <div>
                        <p class="text-lead font-semibold">{{ $city->city }}</p>
                        <p class="text-soft">{{ $couriers[$city->company]->name() }}</p>
                    </div>
                    <x-select :name="'choice.'.$city->id" wire:model="choice.{{ $city->id }}" :label="__('couriers.cities.label', ['company' => $couriers[$city->company]->name()])" :options="$options[$city->id]" />
                    <div><x-button variant="second" type="submit" aria-label="{{ __('couriers.cities.save') }} {{ $city->city }}">{{ __('couriers.cities.save') }}</x-button></div>
                </form>
            </x-card>
        @endforeach
    @endforeach
</div>

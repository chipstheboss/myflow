<div class="gap-section flex flex-col">
    <x-heading :title="__('couriers.choice.title')" :intro="__('couriers.choice.intro')" />
    @if (session('success'))<x-message :title="session('success')">{{ session('note') }}</x-message>@endif

    @if ($couriers === [])
        <x-empty icon="truck" :title="__('couriers.choice.empty_title')" :text="__('couriers.choice.empty_text')">
            <x-button :href="route('settings.connect')">{{ __('couriers.choice.empty_button') }}</x-button>
        </x-empty>
    @else
        <form wire:submit="saveUsual" class="flex flex-col gap-4">
            <fieldset class="flex flex-col gap-3">
                <legend class="text-lead mb-3 font-semibold">{{ __('couriers.choice.usual') }}</legend>
                @foreach ($couriers as $code => $connection)
                    <x-choice name="usual" wire:model="usual" :value="$code" :title="$connection->name()" :mark="$connection->simulated ? __('orders.test') : null">{{ __('couriers.choice.usual_text') }}</x-choice>
                @endforeach
            </fieldset>
            @error('usual')<p class="text-bad font-medium" role="alert">{{ $message }}</p>@enderror
            @if ($saved === 'usual')<x-message :title="__('couriers.choice.saved')" />@endif
            <div><x-button type="submit">{{ __('couriers.choice.save') }}</x-button></div>
        </form>

        <x-card :title="__('couriers.choice.by_city')">
            <p class="text-soft mb-5">{{ __('couriers.choice.by_city_text') }}</p>
            @if ($rules->isNotEmpty())
                <ul class="mb-6">
                    @foreach ($rules as $rule)
                        <li wire:key="rule-{{ $rule->id }}" class="border-line flex flex-wrap items-center justify-between gap-x-4 border-t py-2 last:border-b">
                            <p><span class="font-medium">{{ $rule->city }}</span> : {{ isset($couriers[$rule->company]) ? $couriers[$rule->company]->name() : __('couriers.choice.not_connected') }}</p>
                            <x-button variant="quiet" wire:click="removeCity({{ $rule->id }})" aria-label="{{ __('couriers.choice.remove') }} {{ $rule->city }}">{{ __('couriers.choice.remove') }}</x-button>
                        </li>
                    @endforeach
                </ul>
            @endif
            <form wire:submit="addCity" class="grid gap-5 sm:grid-cols-2" novalidate>
                <x-input name="city" wire:model="city" :label="__('couriers.choice.city')" autocomplete="off" />
                <x-select name="cityCompany" wire:model="cityCompany" :label="__('couriers.choice.company')" :options="array_map(fn ($connection) => $connection->name(), $couriers)" />
                <div class="sm:col-span-2"><x-button variant="second" type="submit">{{ __('couriers.choice.add') }}</x-button></div>
            </form>
        </x-card>
    @endif
</div>

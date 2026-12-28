@php($kind = $part['do'] ?? $part['field'] ?? $panel)
@php($problem = ($touched || $checked) && ! ($kind === 'create_parcel' && $couriers === []) ? ($problems[$panel] ?? null) : null)

@if ($panel === 'add')
    @foreach ($steps as $do)
        <button type="button" wire:click="addStep('{{ $do }}')" class="border-line rounded-control hover:border-brand flex cursor-pointer items-start gap-3 border px-4 py-3 text-left">
            <x-icon :name="__('editor.icons')[$do]" class="text-brand" />
            <span class="min-w-0"><span class="block font-semibold">{{ __("editor.panel.$do") }}</span><span class="text-soft text-small mt-0.5 block">{{ __("editor.help.$do") }}</span></span>
        </button>
    @endforeach
@elseif ($panel === 'add-condition')
    <p class="text-soft">{{ __('editor.condition_help') }}</p>
    @foreach (\App\Automations\Definition::FIELDS as $field)
        <button type="button" wire:click="addCondition('{{ $field }}')" class="border-line rounded-control min-h-touch hover:border-brand cursor-pointer border px-4 py-3 text-left font-semibold">{{ __("editor.panel.$field") }}</button>
    @endforeach
@elseif ($panel === 'stores')
    <fieldset class="flex flex-col gap-2">
        <legend class="sr-only">{{ __('editor.panel.stores') }}</legend>
        <x-option name="all" wire:model.live="form.all" value="1" :note="__('editor.all_stores_note')">{{ Str::ucfirst(__('editor.all_stores')) }}</x-option>
        <x-option name="all" wire:model.live="form.all" value="0">{{ __('editor.some_stores') }}</x-option>
    </fieldset>
    @if (($form['all'] ?? '1') === '0')
        <fieldset class="flex flex-col gap-2">
            <legend class="sr-only">{{ __('editor.some_stores') }}</legend>
            @foreach ($stores as $id => $store)
                <x-option type="checkbox" name="ids" wire:model.live="form.ids" :value="$id">{{ $store }}</x-option>
            @endforeach
        </fieldset>
    @endif
@elseif ($panel === 'when')
    <fieldset class="flex flex-col gap-2">
        <legend class="sr-only">{{ __('editor.panel.when') }}</legend>
        @foreach (\App\Enums\OrderEventType::cases() as $one)
            <x-option name="event" wire:model.live="form.event" :value="$one->value">{{ __("editor.choices.{$one->value}") }}</x-option>
        @endforeach
    </fieldset>
@endif

@if ($kind === 'wait' || ($panel === 'when' && $event === \App\Enums\OrderEventType::NoAnswer))
    <div class="grid grid-cols-2 gap-3">
        <x-input name="form.amount" wire:model.live.debounce.400ms="form.amount" :label="__('editor.amount.'.($kind === 'wait' ? 'wait' : 'when'))" inputmode="numeric" autocomplete="off" maxlength="6" />
        <x-select name="form.unit" wire:model.live="form.unit" :label="__('editor.unit')" :empty="false" :options="__('editor.units')" />
    </div>
    <p class="text-soft text-small">{{ __('editor.night') }}</p>
@endif

@if (in_array($kind, ['send_message', 'ask', 'alert_seller'], true))
    @include('livewire.message-editor')
@elseif ($kind === 'change_status')
    <fieldset class="flex flex-col gap-2">
        <legend class="sr-only">{{ __('editor.panel.change_status') }}</legend>
        @foreach (['to_call', 'confirmed', 'cancelled'] as $status)
            <x-option name="to" wire:model.live="form.to" :value="$status">{{ __("orders.status.$status") }}</x-option>
        @endforeach
    </fieldset>
@elseif ($kind === 'create_parcel')
    @if ($couriers === [])
        <p>{{ __('editor.courier.none') }}</p>
        <x-button variant="second" :href="route('settings.connect')">{{ __('editor.courier.connect') }}</x-button>
    @else
        <fieldset class="flex flex-col gap-2">
            <legend class="sr-only">{{ __('editor.panel.create_parcel') }}</legend>
            <x-option name="courier" wire:model.live="form.courier" value="" :note="__('editor.courier.usual_note')">{{ $usual === null ? __('editor.courier.no_usual') : __('editor.courier.usual', ['company' => $usual]) }}</x-option>
            @foreach ($couriers as $code => $company)
                <x-option name="courier" wire:model.live="form.courier" :value="$code">{{ __('editor.courier.always', ['company' => $company]) }}</x-option>
            @endforeach
        </fieldset>
        <x-button variant="quiet" :href="route('settings.couriers')">{{ __('editor.courier.change_usual') }}</x-button>
    @endif
@elseif ($kind === 'total')
    <fieldset class="flex flex-col gap-2">
        <legend class="sr-only">{{ __('editor.panel.total') }}</legend>
        @foreach (['at_least', 'at_most'] as $is)
            <x-option name="is" wire:model.live="form.is" :value="$is">{{ __("editor.total.$is") }}</x-option>
        @endforeach
    </fieldset>
    <x-input name="form.value" wire:model.live.debounce.400ms="form.value" :label="__('editor.total.amount')" inputmode="decimal" autocomplete="off" />
@elseif ($kind === 'city')
    <x-input name="form.value" wire:model.live.debounce.400ms="form.value" :label="__('editor.city.label')" :help="__('editor.city.help')" autocomplete="off" />
@elseif ($kind === 'product')
    <x-input name="form.value" wire:model.live.debounce.400ms="form.value" :label="__('editor.product.label')" :help="__('editor.product.help')" autocomplete="off" />
@elseif ($kind === 'status')
    <fieldset class="flex flex-col gap-2">
        <legend class="text-soft mb-2">{{ __('editor.status_help') }}</legend>
        @foreach (\App\Enums\OrderStatus::cases() as $status)
            <x-option type="checkbox" name="statuses[]" wire:model.live="form.value" :value="$status->value">{{ $status->label() }}</x-option>
        @endforeach
    </fieldset>
@endif

@if ($problem)
    <p role="alert" class="text-bad flex gap-2 font-medium"><x-icon name="alert" class="size-5" />{{ $problem }}</p>
@endif

@if ($part !== null || in_array($panel, ['when', 'stores'], true))
    <div class="flex flex-col gap-1 pt-2">
        <x-button variant="second" class="sm:w-full!" data-close>{{ __('editor.done') }}</x-button>
        @if ($part !== null)
            <x-button variant="quiet" wire:click="remove">{{ __(isset($part['do']) ? 'editor.remove_step' : 'editor.remove_condition') }}</x-button>
        @endif
    </div>
@endif

<div>
    <h1>{{ __('setup.automation.heading') }}</h1>
    <p class="text-soft mt-2">{{ __('setup.automation.intro') }}</p>
</div>
<form wire:submit="saveAutomation" class="flex flex-col gap-3">
    <fieldset class="flex flex-col gap-3">
        <legend class="sr-only">{{ __('setup.automation.heading') }}</legend>
        @foreach (array_keys(config('myflow.automations')) as $key)
            <label class="card has-checked:border-brand has-checked:ring-brand has-focus-visible:outline-brand flex cursor-pointer gap-3 has-checked:ring-2 has-focus-visible:outline-2">
                <input type="radio" wire:model="template" name="template" value="{{ $key }}" class="accent-brand mt-1 size-5 shrink-0">
                <span>
                    <span class="font-semibold">{{ __("automations.$key.name") }}</span>
                    @if ($loop->first)
                        <span class="bg-sun ml-1 rounded px-1.5 py-0.5 text-sm font-semibold">{{ __('setup.automation.advised') }}</span>
                    @endif
                    <span class="mt-1 block">{{ __("automations.$key.text") }}</span>
                    @if ($key === 'confirm_ship' && $courier?->state()->value !== 'connected')
                        <span class="text-soft mt-1 block text-sm">{{ __('setup.automation.missing') }}</span>
                    @endif
                </span>
            </label>
        @endforeach
    </fieldset>
    @error('template') <p class="text-bad font-medium">{{ $message }}</p> @enderror
    <button class="btn-main mt-3">{{ __('setup.automation.button') }}</button>
</form>

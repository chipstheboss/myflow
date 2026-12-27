<x-heading :title="__('setup.automation.heading')" :intro="__('setup.automation.intro')" />
<form wire:submit="saveAutomation" class="flex flex-col gap-5">
    <fieldset class="flex flex-col gap-3">
        <legend class="sr-only">{{ __('setup.automation.heading') }}</legend>
        @foreach (App\Automations\Templates::SETUP as $key)
            <x-choice name="template" wire:model="template" :value="$key" :title="__('automations.'.$key.'.name')"
                :mark="$loop->first ? __('setup.automation.advised') : null"
                :note="$key === 'confirm_ship' && ! $courierReady ? __('setup.automation.missing') : null">{{ __("automations.$key.text") }}</x-choice>
        @endforeach
    </fieldset>
    @error('template') <p class="text-bad font-medium" role="alert">{{ $message }}</p> @enderror
    <x-button type="submit">{{ __('setup.automation.button') }}</x-button>
</form>

<div class="gap-section flex flex-1 flex-col">
    <x-slot:action>
        @unless ($step === 5 && $success)<x-button variant="quiet" :href="route('home')">{{ __('setup.later') }}</x-button>@endunless
    </x-slot>

    <x-steps :label="__('setup.title')" :names="__('setup.steps')" :current="$step" :reached="$reached" :done="$done" route="setup" />
    @if (session('success'))<x-message :title="session('success')">{{ session('note') }}</x-message>@endif
    @include('livewire.setup.'.($step === 5 && $success ? 'success' : ['', 'shop', 'store', 'courier', 'automation', 'test'][$step]))
    @unless ($step === 5 && $success)<p class="text-soft text-small mt-auto">{{ __('setup.saved') }}</p>@endunless
</div>

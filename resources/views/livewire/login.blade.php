<div class="gap-section flex flex-1 flex-col pt-4">
    <x-heading :title="__('auth.login.heading')" />
    @if (session('blocked'))<x-message tone="bad" :title="__('auth.blocked')" />@endif
    <form wire:submit="save" class="flex flex-col gap-5" novalidate>
        <x-input name="email" wire:model="email" :label="__('auth.email')" type="email" autocomplete="email" autocapitalize="none" />
        <x-input name="password" wire:model="password" :label="__('auth.password')" type="password" autocomplete="current-password" />
        <x-button type="submit">{{ __('auth.login.button') }}</x-button>
    </form>
    <p>{{ __('auth.login.other') }} <x-button variant="quiet" :href="route('register')">{{ __('auth.login.other_link') }}</x-button></p>
</div>

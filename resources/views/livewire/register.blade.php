<div class="gap-section flex flex-1 flex-col pt-4">
    <x-heading :title="__('auth.register.heading')" :intro="__('auth.register.intro')" />
    <form wire:submit="save" class="flex flex-col gap-5" novalidate>
        <x-input name="name" wire:model="name" :label="__('auth.name')" autocomplete="name" />
        <x-input name="email" wire:model="email" :label="__('auth.email')" type="email" autocomplete="email" autocapitalize="none" />
        <x-input name="password" wire:model="password" :label="__('auth.password')" :help="__('auth.password_help')" type="password" autocomplete="new-password" />
        <x-button type="submit">{{ __('auth.register.button') }}</x-button>
    </form>
    <p>{{ __('auth.register.other') }} <x-button variant="quiet" :href="route('login')">{{ __('auth.register.other_link') }}</x-button></p>
</div>

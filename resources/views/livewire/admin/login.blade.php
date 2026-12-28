<div class="gap-section flex flex-1 flex-col pt-4">
    <x-heading :title="__('admin.login.title')" />
    <form wire:submit="save" class="flex flex-col gap-5" novalidate>
        <x-input name="email" wire:model="email" :label="__('auth.email')" type="email" autocomplete="email" autocapitalize="none" />
        <x-input name="password" wire:model="password" :label="__('auth.password')" type="password" autocomplete="current-password" />
        <x-button type="submit">{{ __('auth.login.button') }}</x-button>
    </form>
</div>

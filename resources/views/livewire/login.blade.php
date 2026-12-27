<div class="flex flex-1 flex-col gap-6 pt-6">
    <h1>{{ __('auth.login.heading') }}</h1>
    <form wire:submit="save" class="flex flex-col gap-5" novalidate>
        <x-field name="email" :label="__('auth.email')" type="email" autocomplete="email" autocapitalize="none" />
        <x-field name="password" :label="__('auth.password')" type="password" autocomplete="current-password" />
        <button class="btn-main">{{ __('auth.login.button') }}</button>
    </form>
    <p>{{ __('auth.login.other') }} <a class="btn-link" href="{{ route('register') }}">{{ __('auth.login.other_link') }}</a></p>
</div>

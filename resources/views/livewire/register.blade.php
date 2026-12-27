<div class="flex flex-1 flex-col gap-6 pt-6">
    <div>
        <h1>{{ __('auth.register.heading') }}</h1>
        <p class="text-soft mt-2">{{ __('auth.register.intro') }}</p>
    </div>
    <form wire:submit="save" class="flex flex-col gap-5" novalidate>
        <x-field name="name" :label="__('auth.name')" autocomplete="name" />
        <x-field name="email" :label="__('auth.email')" type="email" autocomplete="email" autocapitalize="none" />
        <x-field name="password" :label="__('auth.password')" :help="__('auth.password_help')" type="password" autocomplete="new-password" />
        <button class="btn-main">{{ __('auth.register.button') }}</button>
    </form>
    <p>{{ __('auth.register.other') }} <a class="btn-link" href="{{ route('login') }}">{{ __('auth.register.other_link') }}</a></p>
</div>

{{-- Side menu from 768 px. On phones, a bottom bar with the four daily pages, and the others behind "Plus". --}}
@php
    $on = fn (string ...$routes) => request()->routeIs(...$routes);
    $settings = $on('settings', 'demo');
    $pages = [
        'home' => ['home', $on('home', 'results')],
        'orders' => ['box', $on('orders', 'orders.*')],
        'messages' => ['message', $on('messages')],
        'automations' => ['automation', $on('automations', 'automations.*')],
        'settings.connections' => ['link', $on('settings.*', 'stores.*')],
        'settings' => ['settings', $settings],
    ];
    $more = ['automations', 'settings'];
@endphp
<nav aria-label="{{ __('ui.nav.label') }}" class="bg-card border-line fixed z-10 max-md:inset-x-0 max-md:bottom-0 max-md:border-t max-md:pb-[env(safe-area-inset-bottom)] md:inset-y-0 md:left-0 md:w-side md:overflow-y-auto md:border-r md:px-3 md:py-6">
    <p class="mb-6 px-3 max-md:hidden"><x-logo /></p>
    <ul class="flex justify-between max-md:mx-auto max-md:max-w-lg max-md:px-1 md:flex-col md:gap-1">
        @foreach ($pages as $route => [$icon, $here])
            <li @class(['max-md:flex-1', 'max-md:hidden' => in_array($route, $more, true)])>
                <x-nav-link :icon="$icon" :href="route($route)" :here="$here">{{ __('ui.nav.'.Str::afterLast($route, '.')) }}</x-nav-link>
            </li>
        @endforeach
        <li class="flex-1 md:hidden"><x-nav-link icon="more" :here="$pages['automations'][1] || $settings" data-open="more" aria-haspopup="dialog">{{ __('ui.nav.more') }}</x-nav-link></li>
    </ul>
</nav>
<dialog id="more" aria-labelledby="more-title" class="bg-card text-ink shadow-window rounded-t-card m-auto mb-0 w-full max-w-none">
    <div class="p-4">
        <div class="flex items-center justify-between gap-4">
            <h2 id="more-title" class="text-lead font-semibold">{{ __('ui.nav.more') }}</h2>
            <x-button variant="quiet" data-close>{{ __('ui.close') }}</x-button>
        </div>
        <ul class="mt-2">
            @foreach ([...array_map(fn ($route) => [route($route), $pages[$route][0], __("ui.nav.$route")], $more), [route('results'), 'chart', __('figures.title')]] as [$href, $icon, $word])
                <li class="border-line border-t"><a href="{{ $href }}" class="min-h-touch flex items-center gap-3 py-2 font-medium"><x-icon :name="$icon" class="text-brand" />{{ $word }}</a></li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('logout') }}" class="border-line border-t">@csrf
            <button type="submit" class="min-h-touch flex w-full cursor-pointer items-center gap-3 py-2 font-medium"><x-icon name="exit" class="text-soft" />{{ __('auth.logout') }}</button>
        </form>
    </div>
</dialog>

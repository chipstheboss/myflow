{{-- Bottom bar on phones, side menu from 768 px. Never more than these five. --}}
<nav aria-label="{{ __('ui.nav.label') }}" class="bg-card border-line fixed z-10 max-md:inset-x-0 max-md:bottom-0 max-md:border-t max-md:pb-[env(safe-area-inset-bottom)] md:inset-y-0 md:left-0 md:w-side md:border-r md:px-3 md:py-6">
    <p class="mb-6 px-3 max-md:hidden"><x-logo /></p>
    <ul class="flex justify-between max-md:mx-auto max-md:max-w-lg max-md:px-1 md:flex-col md:gap-1">
        @foreach (['home' => 'home', 'orders' => 'route', 'automations' => 'automation', 'messages' => 'message', 'settings' => 'settings'] as $route => $icon)
            @php($here = request()->routeIs($route, "$route.*"))
            <li class="max-md:flex-auto">
                <a href="{{ route($route) }}" @if ($here) aria-current="page" @endif @class([
                    'flex items-center font-medium',
                    'max-md:h-bar max-md:text-tiny max-md:flex-col max-md:justify-center max-md:gap-1 max-md:min-w-12 max-md:px-1',
                    'md:min-h-touch md:rounded-control md:gap-3 md:px-3',
                    'text-brand md:bg-brand-pale font-semibold' => $here,
                    'text-soft hover:text-ink md:hover:bg-page' => ! $here,
                ])>
                    <span class="relative">
                        <x-icon :name="$icon" />
                        @if ($here)<span aria-hidden="true" class="bg-sun absolute -top-1 -right-1.5 size-2 rounded-full"></span>@endif
                    </span>
                    {{ __("ui.nav.$route") }}
                </a>
            </li>
        @endforeach
    </ul>
</nav>

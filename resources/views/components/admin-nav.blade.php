{{-- The admin's own menu, on each of their pages. Same places as the sellers' menu. --}}
@props(['here' => 'clients'])
@php($open = App\Models\Incident::everywhere()->open()->count())
<nav aria-label="{{ __('admin.nav.label') }}" class="bg-card border-line fixed z-10 max-md:inset-x-0 max-md:bottom-0 max-md:border-t max-md:pb-[env(safe-area-inset-bottom)] md:inset-y-0 md:left-0 md:w-side md:border-r md:px-3 md:py-6">
    <div class="mb-6 px-3 max-md:hidden"><x-logo /><p class="text-soft text-small mt-2">{{ __('admin.login.title') }}</p></div>
    <ul class="flex justify-between max-md:mx-auto max-md:max-w-lg max-md:px-1 md:flex-col md:gap-1">
        @foreach (['clients' => 'users', 'errors' => 'alert'] as $key => $icon)
            <li class="max-md:flex-1"><x-nav-link :icon="$icon" :href="route('admin.'.$key)" :here="$key === $here"><span class="flex items-center gap-2">{{ __("admin.nav.$key") }}
                @if ($key === 'errors' && $open > 0)<span class="bg-bad text-tiny rounded-full px-2 py-0.5 font-semibold text-white" data-open-errors>{{ $open }}</span><span class="sr-only">{{ __('admin.nav.open') }}</span>@endif</span></x-nav-link></li>
        @endforeach
        <li class="max-md:flex-1"><form method="POST" action="{{ route('admin.logout') }}">@csrf<x-nav-link icon="exit" type="submit">{{ __('auth.logout') }}</x-nav-link></form></li>
    </ul>
</nav>

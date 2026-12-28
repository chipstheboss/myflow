{{-- The admin's own menu, on each of their pages. --}}
@props(['here' => 'clients'])
@php($open = App\Models\Incident::everywhere()->open()->count())
<div class="border-line flex flex-wrap items-center justify-between gap-x-4 border-b pb-2">
    <nav aria-label="{{ __('admin.nav.label') }}">
        <ul class="flex gap-2">
            @foreach (['clients', 'errors'] as $key)
                <li><a href="{{ route("admin.$key") }}" @if ($key === $here) aria-current="page" @endif @class([
                    'min-h-touch rounded-control inline-flex items-center gap-2 px-3 font-medium', 'bg-brand-pale text-brand-dark font-semibold' => $key === $here, 'text-soft hover:text-ink' => $key !== $here,
                ])>{{ __("admin.nav.$key") }}
                    @if ($key === 'errors' && $open > 0)<span class="bg-bad text-small rounded-full px-2 font-semibold text-white" data-open-errors>{{ $open }}</span><span class="sr-only">{{ __('admin.nav.open') }}</span>@endif</a></li>
            @endforeach
        </ul>
    </nav>
    <form method="POST" action="{{ route('admin.logout') }}">@csrf
        <x-button variant="quiet" type="submit">{{ __('auth.logout') }}</x-button>
    </form>
</div>

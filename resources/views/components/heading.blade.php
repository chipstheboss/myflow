@props(['title', 'intro' => null])
<div>
    <h1 class="text-title md:text-display font-semibold">{{ $title }}</h1>
    @if ($intro)
        <p class="text-soft mt-2 max-w-prose">{{ $intro }}</p>
    @endif
    {{ $slot }}
</div>

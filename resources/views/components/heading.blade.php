@props(['title', 'intro' => null])
<div>
    <h1 class="text-title font-bold tracking-tight">{{ $title }}</h1>
    @if ($intro)
        <p class="text-soft mt-2 max-w-prose">{{ $intro }}</p>
    @endif
    {{ $slot }}
</div>

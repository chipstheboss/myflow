@props(['title' => null])
<section {{ $attributes->class('bg-card border-line rounded-card p-card shadow-card border') }}>
    @if ($title)
        <h2 class="text-lead mb-3 font-semibold">{{ $title }}</h2>
    @endif
    {{ $slot }}
</section>

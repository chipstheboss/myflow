{{-- One result and how it is counted. A null value says that there is too little to count, never 0. --}}
@props(['label', 'value' => null])
<div {{ $attributes->class('bg-card border-line rounded-card p-card shadow-card border') }} data-figure>
    <p class="text-small font-medium">{{ $label }}</p>
    @if ($value === null)
        <p class="text-soft text-lead mt-1 font-semibold">{{ __('figures.nothing') }}</p>
    @else
        <p class="text-display mt-1 font-semibold">{{ $value }}</p>
    @endif
    <div class="text-soft text-small mt-2">{{ $slot }}</div>
</div>

{{-- "main" is nearly black, "second" is white, "accent" is teal, "link" is a teal text. Sizes: header, section, hero. --}}
@props(['variant' => 'main', 'size' => 'section', 'href' => null, 'arrow' => false])
@php($class = [
    'inline-flex items-center justify-center gap-2 text-center transition-colors disabled:cursor-not-allowed disabled:opacity-60',
    'rounded-control font-medium' => $variant !== 'link',
    'min-h-11 px-3.5 text-nav' => $variant !== 'link' && $size === 'header',
    'min-h-12 px-5.5 py-2.5' => $variant !== 'link' && $size === 'section',
    'min-h-13.5 px-7 py-3 text-button' => $variant !== 'link' && $size === 'hero',
    'bg-dark hover:bg-dark-hover active:bg-ink text-white' => $variant === 'main',
    'border-edge text-ink hover:bg-muted active:bg-mint-2 border bg-white' => $variant === 'second',
    'bg-teal hover:bg-teal-dark active:bg-ink text-white' => $variant === 'accent',
    'text-teal-dark hover:text-ink min-h-11 font-semibold' => $variant === 'link',
])
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($class) }}>{{ $slot }}@if ($arrow)<x-site.arrow />@endif</a>
@else
    <button {{ $attributes->class($class)->merge(['type' => 'button']) }}>{{ $slot }}@if ($arrow)<x-site.arrow />@endif</button>
@endif

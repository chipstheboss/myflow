{{-- "main" once per screen. "second" for the other choices, "quiet" for links, "danger" only in a confirmation window. --}}
@props(['variant' => 'main', 'href' => null])
@php($class = [
    'min-h-touch inline-flex cursor-pointer items-center justify-center gap-2 text-center',
    'transition-colors data-loading:pointer-events-none data-loading:opacity-60 disabled:cursor-not-allowed disabled:opacity-60',
    'rounded-control font-medium w-full px-6 py-3 sm:w-auto sm:min-w-48' => $variant !== 'quiet',
    'bg-action hover:bg-action-hover text-white' => $variant === 'main',
    'border-control bg-card text-ink hover:bg-muted border' => $variant === 'second',
    'bg-bad hover:bg-bad-dark text-white' => $variant === 'danger',
    'text-brand hover:text-brand-dark font-semibold underline underline-offset-4' => $variant === 'quiet',
])
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($class) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->class($class)->merge(['type' => 'button']) }}>{{ $slot }}</button>
@endif

{{-- "main" once per screen. "second" for the other choices, "quiet" for links, "danger" only in a confirmation window. --}}
@props(['variant' => 'main', 'href' => null])
@php($class = [
    'min-h-touch inline-flex cursor-pointer items-center justify-center gap-2 text-center font-semibold',
    'transition-colors data-loading:pointer-events-none data-loading:opacity-60 disabled:cursor-not-allowed disabled:opacity-60',
    'rounded-control w-full px-6 py-3 sm:w-auto sm:min-w-48' => $variant !== 'quiet',
    'bg-brand hover:bg-brand-dark text-white' => $variant === 'main',
    'border-brand bg-card text-brand hover:bg-brand-pale border' => $variant === 'second',
    'bg-bad hover:bg-bad-dark text-white' => $variant === 'danger',
    'text-brand hover:text-brand-dark underline underline-offset-4' => $variant === 'quiet',
])
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($class) }}>{{ $slot }}</a>
@else
    <button {{ $attributes->class($class)->merge(['type' => 'button']) }}>{{ $slot }}</button>
@endif

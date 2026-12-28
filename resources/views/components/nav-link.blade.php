{{-- One page of a menu: an icon above its word in the phone's bottom bar, beside it in the side menu. --}}
@props(['icon', 'href' => null, 'here' => false])
@php($class = Arr::toCssClasses([
    'flex w-full cursor-pointer items-center font-medium transition-colors',
    'max-md:h-bar max-md:text-tiny max-md:flex-col max-md:justify-center max-md:gap-1 max-md:min-w-12 max-md:px-1',
    'md:min-h-touch md:rounded-control md:gap-3 md:px-3',
    'text-brand md:bg-brand-pale md:text-brand-dark font-semibold' => $here,
    'text-soft hover:text-ink md:hover:bg-page' => ! $here,
]))
@if ($href)
    <a href="{{ $href }}" @if ($here) aria-current="page" @endif {{ $attributes->class($class) }}><x-icon :name="$icon" />{{ $slot }}</a>
@else
    <button {{ $attributes->class($class)->merge(['type' => 'button']) }}><x-icon :name="$icon" />{{ $slot }}</button>
@endif

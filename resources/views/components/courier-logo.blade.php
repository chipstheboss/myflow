{{-- The company's logo on white, or a truck. Its name is always written beside it, so the picture stays silent. --}}
@props(['company'])
@php($logo = \App\Couriers\Couriers::logo($company))
<span aria-hidden="true" {{ $attributes->class('rounded-control flex h-12 w-24 shrink-0 items-center justify-center '.($logo ? 'border-line border bg-white p-2' : 'bg-brand-pale text-brand')) }}>
    @if ($logo)<img src="{{ $logo }}" alt="" class="max-h-full max-w-full object-contain">@else<x-icon name="truck" />@endif
</span>

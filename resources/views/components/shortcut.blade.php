{{-- One thing the seller can do, and what it is for. The whole line can be pressed. --}}
@props(['icon', 'title', 'href', 'test' => false])
<a href="{{ $href }}" {{ $attributes->class('group min-h-touch rounded-control flex items-start gap-3 py-3') }}>
    <span class="bg-brand-pale text-brand flex size-11 shrink-0 items-center justify-center rounded-full"><x-icon :name="$icon" /></span>
    <span class="min-w-0">
        <span class="text-brand flex flex-wrap items-center gap-2 font-semibold underline-offset-4 group-hover:underline">{{ $title }} @if ($test)<x-test-mark />@endif</span>
        <span class="text-soft text-small block">{{ $slot }}</span>
    </span>
</a>

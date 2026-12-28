{{-- One answer open at a time. An answer the owner has not given yet shows its placeholder. --}}
@props(['items'])
<div {{ $attributes->class('border-line border-t') }}>
    @foreach ($items as $id => $item)
        <details id="{{ $id }}" name="faq" class="group border-line border-b" @if ($loop->first) open @endif>
            <summary class="flex min-h-14 items-center justify-between gap-4 py-4 font-semibold">{{ $item[0] }}<x-icon name="plus" class="text-teal size-5 transition-transform group-open:rotate-45" /></summary>
            <div class="text-soft max-w-2xl pb-5">@if ($item[1]){{ $item[1] }}@else<x-site.todo :name="$item[2]" />@endif</div>
        </details>
    @endforeach
</div>

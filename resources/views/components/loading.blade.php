{{-- A stop moving along the road. It stays still for people who turned animations off. --}}
@props(['text'])
<div role="status" {{ $attributes }}>
    <p class="font-medium">{{ $text }}</p>
    <div aria-hidden="true" class="relative mt-3 h-3">
        <span class="border-edge absolute inset-x-0 top-[5px] border-t-2 border-dotted"></span>
        <span class="bg-brand motion-safe:animate-travel absolute left-0 size-3 rounded-full"></span>
    </div>
</div>

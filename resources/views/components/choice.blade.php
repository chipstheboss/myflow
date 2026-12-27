{{-- One card to choose among several. The real radio button keeps the arrow keys working. --}}
@props(['name', 'value', 'title', 'mark' => null, 'note' => null])
<label class="bg-card border-line rounded-card p-card has-checked:border-brand has-checked:ring-brand has-focus-visible:outline-brand flex cursor-pointer gap-4 border has-checked:ring-2 has-focus-visible:outline-3 has-focus-visible:outline-offset-2">
    <input type="radio" name="{{ $name }}" value="{{ $value }}" {{ $attributes->class('accent-brand mt-0.5 size-5 shrink-0 outline-none') }}>
    <span class="min-w-0">
        <span class="flex flex-wrap items-center gap-x-2 gap-y-1 font-semibold">{{ $title }} @if ($mark)<x-badge tone="wait">{{ $mark }}</x-badge>@endif</span>
        <span class="mt-1 block">{{ $slot }}</span>
        @if ($note)<span class="text-soft text-small mt-1 block">{{ $note }}</span>@endif
    </span>
</label>

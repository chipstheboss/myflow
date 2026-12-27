{{-- One line to choose in a list: type="radio" (one answer) or type="checkbox" (several). --}}
@props(['name', 'value', 'type' => 'radio', 'note' => null])
<label class="border-line rounded-control min-h-touch has-checked:border-brand has-checked:bg-brand-pale has-focus-visible:outline-brand flex cursor-pointer items-start gap-3 border px-4 py-3 has-focus-visible:outline-3 has-focus-visible:outline-offset-2">
    <input type="{{ $type }}" name="{{ $name }}" value="{{ $value }}" {{ $attributes->class('accent-brand mt-0.5 size-5 shrink-0 outline-none') }}>
    <span class="min-w-0"><span class="font-medium">{{ $slot }}</span>@if ($note)<span class="text-soft text-small mt-1 block">{{ $note }}</span>@endif</span>
</label>

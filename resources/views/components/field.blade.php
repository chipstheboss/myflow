@props(['label', 'name', 'help' => null])
<div>
    <label for="{{ $name }}" class="mb-1.5 block font-medium">{{ $label }}</label>
    <input id="{{ $name }}" wire:model="{{ $name }}"
        @if ($help || $errors->has($name)) aria-describedby="{{ $name }}-note" @endif
        @error($name) aria-invalid="true" @enderror
        {{ $attributes->merge(['type' => 'text'])->class(['input', 'border-bad!' => $errors->has($name)]) }}>
    @if ($errors->has($name))
        <p id="{{ $name }}-note" class="text-bad mt-1.5 text-sm font-medium">{{ $errors->first($name) }}</p>
    @elseif ($help)
        <p id="{{ $name }}-note" class="text-soft mt-1.5 text-sm">{{ $help }}</p>
    @endif
</div>

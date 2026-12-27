{{-- The label is always visible. An error replaces the help and says what to do. --}}
@props(['label', 'name', 'help' => null, 'error' => null])
@php($error ??= $errors->first($name))
<div class="min-w-0">
    <label for="{{ $name }}" class="mb-2 block font-medium">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}"
        @if ($help || $error) aria-describedby="{{ $name }}-note" @endif
        @if ($error) aria-invalid="true" @endif
        {{ $attributes->merge(['type' => 'text'])->class([
            'min-h-touch rounded-control bg-card text-body w-full border px-4',
            'border-edge' => ! $error, 'border-bad outline-bad border-2' => $error,
        ]) }}>
    @if ($error)
        <p id="{{ $name }}-note" class="text-bad text-small mt-2 flex gap-2 font-medium"><x-icon name="alert" class="size-5" />{{ $error }}</p>
    @elseif ($help)
        <p id="{{ $name }}-note" class="text-soft text-small mt-2">{{ $help }}</p>
    @endif
</div>

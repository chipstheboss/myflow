{{-- A list to choose from, drawn by the phone itself. Same rules as x-input. --}}
@props(['label', 'name', 'options', 'empty' => null, 'error' => null])
@php($error ??= $errors->first($name))
<div class="min-w-0">
    <label for="{{ $name }}" class="mb-2 block font-medium">{{ $label }}</label>
    <select id="{{ $name }}" name="{{ $name }}"
        @if ($error) aria-invalid="true" aria-describedby="{{ $name }}-note" @endif
        {{ $attributes->class([
            'min-h-touch rounded-control bg-card text-body w-full border px-4',
            'border-edge' => ! $error, 'border-bad outline-bad border-2' => $error,
        ]) }}>
        @if ($empty !== false)<option value="">{{ $empty ?? __('ui.choose') }}</option>@endif
        @foreach ($options as $value => $text)
            <option value="{{ $value }}">{{ $text }}</option>
        @endforeach
    </select>
    @if ($error)
        <p id="{{ $name }}-note" class="text-bad text-small mt-2 flex gap-2 font-medium"><x-icon name="alert" class="size-5" />{{ $error }}</p>
    @endif
</div>

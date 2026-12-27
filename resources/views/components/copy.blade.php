{{-- A value to copy elsewhere, never to change. --}}
@props(['label', 'value', 'name'])
<div class="min-w-0" x-data="{ copied: false }">
    <label for="{{ $name }}" class="mb-2 block font-medium">{{ $label }}</label>
    <div class="flex gap-2">
        <input id="{{ $name }}" x-ref="text" readonly value="{{ $value }}" class="min-h-touch rounded-control border-line bg-page min-w-0 flex-1 border px-4 font-mono">
        <button type="button" aria-label="{{ __('ui.copy') }} : {{ $label }}"
            class="min-h-touch rounded-control border-brand bg-card text-brand hover:bg-brand-pale w-24 shrink-0 cursor-pointer border font-semibold"
            x-on:click="await copyText($refs.text); copied = true; setTimeout(() => copied = false, 2000)">
            <span x-show="!copied">{{ __('ui.copy') }}</span>
            <span x-show="copied" x-cloak role="status">{{ __('ui.copied') }}</span>
        </button>
    </div>
</div>

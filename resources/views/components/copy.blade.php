@props(['label', 'value', 'name'])
<div x-data="{ copied: false }">
    <label for="{{ $name }}" class="mb-1.5 block font-medium">{{ $label }}</label>
    <div class="flex gap-2">
        <input id="{{ $name }}" x-ref="text" class="input min-w-0 flex-1 font-mono" readonly value="{{ $value }}">
        <button type="button" class="btn-second w-auto! shrink-0" aria-label="{{ __('setup.store.copy') }} : {{ $label }}"
            x-on:click="await copyText($refs.text); copied = true; setTimeout(() => copied = false, 2000)">
            <span x-show="!copied">{{ __('setup.store.copy') }}</span>
            <span x-show="copied" x-cloak role="status">{{ __('setup.store.copied') }}</span>
        </button>
    </div>
</div>

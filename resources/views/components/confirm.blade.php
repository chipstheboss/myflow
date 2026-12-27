{{-- Opened by any button with data-open="{id}". The slot is the button that really does it: give it data-close. --}}
@props(['id', 'title', 'text', 'cancel' => null])
<dialog id="{{ $id }}" wire:ignore.self aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-text"
    class="bg-card text-ink shadow-window sm:rounded-card max-sm:rounded-t-card m-auto w-full max-w-none max-sm:mb-0 sm:max-w-md">
    <div class="p-6">
        <h2 id="{{ $id }}-title" class="text-lead font-semibold">{{ $title }}</h2>
        <p id="{{ $id }}-text" class="text-soft mt-2">{{ $text }}</p>
        <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
            {{-- First in the page, so the keyboard starts on the safe choice. --}}
            <x-button variant="second" class="sm:min-w-0!" data-close autofocus>{{ $cancel ?? __('ui.cancel') }}</x-button>
            {{ $slot }}
        </div>
    </div>
</dialog>

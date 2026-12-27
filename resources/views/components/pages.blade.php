{{-- Previous and next pages of a Livewire list. --}}
@props(['list'])
@if ($list->hasPages())
    <nav aria-label="{{ __('ui.pages.label') }}" class="flex flex-wrap items-center justify-between gap-3">
        <x-button variant="second" class="w-auto! sm:min-w-0!" wire:click="previousPage" :disabled="$list->onFirstPage()">{{ __('ui.pages.previous') }}</x-button>
        <p class="text-soft text-small max-sm:order-last max-sm:w-full max-sm:text-center" role="status">{{ __('ui.pages.here', ['page' => $list->currentPage(), 'last' => $list->lastPage()]) }}</p>
        <x-button variant="second" class="w-auto! sm:min-w-0!" wire:click="nextPage" :disabled="! $list->hasMorePages()">{{ __('ui.pages.next') }}</x-button>
    </nav>
@endif

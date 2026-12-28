<div class="gap-section flex flex-col">
    <x-admin-nav here="errors" />
    <x-heading :title="__('admin.errors.title')" :intro="__('admin.errors.intro')" />

    <x-card>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-select name="etat" wire:model.live="etat" :label="__('admin.errors.filters.state')" :options="__('admin.errors.filters.states')" :empty="__('admin.errors.filters.unresolved')" />
            <x-select name="boutique" wire:model.live="boutique" :label="__('admin.errors.filters.shop')" :options="$shops" :empty="__('admin.errors.filters.all_shops')" />
            <x-select name="type" wire:model.live="type" :label="__('admin.errors.filters.type')" :options="$types" :empty="__('admin.errors.filters.all_types')" />
            <x-select name="periode" wire:model.live="periode" :label="__('admin.errors.filters.period')" :options="__('admin.errors.filters.periods')" :empty="__('admin.errors.filters.all_periods')" />
        </div>
    </x-card>

    <div wire:loading.delay wire:target="etat, boutique, type, periode, clear, previousPage, nextPage"><x-loading :text="__('ui.loading')" /></div>
    <div id="news" tabindex="-1" class="outline-none">@if ($news !== '')<x-message :title="$news" :tone="$bad ? 'bad' : 'ok'" />@endif</div>

    @if ($incidents->isEmpty() && ! $filtered)
        <p class="bg-card border-line rounded-card p-card flex items-center gap-3 border font-medium" role="status"><x-icon name="check" class="text-ok" />{{ __('admin.errors.none') }}</p>
    @elseif ($incidents->isEmpty())
        <x-empty icon="inbox" :title="__('admin.errors.none_found')" :text="__('admin.errors.none_found_text')">
            <x-button wire:click="clear">{{ __('tracking.clear') }}</x-button>
        </x-empty>
    @else
        <div class="flex flex-wrap items-center justify-between gap-x-4">
            <p role="status" class="font-medium">{{ trans_choice('admin.errors.count', $incidents->total()) }}</p>
            @if ($filtered)<x-button variant="quiet" wire:click="clear">{{ __('tracking.clear') }}</x-button>@endif
        </div>
        @include('livewire.admin.error-list', ['showShop' => true])
        <x-pages :list="$incidents" />
    @endif
</div>

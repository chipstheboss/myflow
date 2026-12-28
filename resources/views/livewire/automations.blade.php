<div class="gap-section flex flex-col">
    <x-heading :title="__('pages.automations.title')" :intro="__('pages.automations.intro')" />

    @if ($news !== '')
        <x-message wire:key="news-{{ md5($news) }}" :title="$news">@if ($turnedOn){{ __(App\Models\Connection::whatsapp()?->live_since ? 'pages.simulated_parcels' : 'pages.simulated') }}@endif</x-message>
    @endif

    @if ($automations->isEmpty())
        <x-empty icon="automation" :title="__('pages.automations.empty_title')" :text="__('pages.automations.empty_text')">
            <x-button :href="route('automations.new')">{{ __('pages.automations.empty_button') }}</x-button>
        </x-empty>
    @else
        <div><x-button :href="route('automations.new')">{{ __('automations.new.title') }}</x-button></div>
        <ul class="flex flex-col gap-4">
            @foreach ($automations as $automation)
                <li wire:key="automation-{{ $automation->id }}">
                    <x-card data-automation="{{ $automation->title() }}">
                        <div class="flex items-start justify-between gap-4">
                            <h2 class="text-lead min-w-0 py-2.5 font-semibold wrap-anywhere">{{ $automation->title() }}</h2>
                            <x-switch :on="$automation->active" :label="$automation->title()" wire:click="toggle({{ $automation->id }})" />
                        </div>
                        <p class="mt-1 wrap-anywhere">{{ $sentences[$automation->id] }}</p>
                        <div class="text-soft text-small mt-3 flex flex-wrap items-center gap-x-3 gap-y-2">
                            <span>{{ trans_choice('automations.list.orders', $orders[$automation->id] ?? 0) }}</span>
                            @if ($automation->draft !== null)
                                <x-badge tone="wait">{{ __($automation->version_id === null ? 'automations.list.draft' : 'automations.list.pending') }}</x-badge>
                            @endif
                        </div>
                        <div class="border-line mt-4 -mb-2 flex flex-wrap gap-x-6 border-t pt-2">
                            <x-button variant="quiet" :href="route('automations.edit', $automation->id)" aria-label="{{ __('automations.list.edit') }} {{ $automation->title() }}">{{ __('automations.list.edit') }}</x-button>
                            <x-button variant="quiet" :href="route('automations.test', $automation->id)" aria-label="{{ __('test.button') }} {{ $automation->title() }}">{{ __('test.button') }}</x-button>
                            <x-button variant="quiet" wire:click="duplicate({{ $automation->id }})" aria-label="{{ __('automations.list.duplicate') }} {{ $automation->title() }}">{{ __('automations.list.duplicate') }}</x-button>
                            <x-button variant="quiet" data-open="delete-{{ $automation->id }}" aria-label="{{ __('automations.list.delete') }} {{ $automation->title() }}">{{ __('automations.list.delete') }}</x-button>
                        </div>
                    </x-card>
                    <x-confirm id="delete-{{ $automation->id }}" :title="__('automations.list.delete_title', ['name' => $automation->title()])" :text="__('automations.list.delete_text')" :cancel="__('automations.list.keep')">
                        <x-button variant="danger" class="sm:min-w-0!" data-close wire:click="delete({{ $automation->id }})">{{ __('automations.list.delete_yes') }}</x-button>
                    </x-confirm>
                </li>
            @endforeach
        </ul>
    @endif
</div>

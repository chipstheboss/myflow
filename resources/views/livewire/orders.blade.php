<div class="gap-section flex flex-col" wire:poll.30s>
    <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
        <x-heading :title="__('pages.orders.title')" :intro="__('pages.orders.intro')" />
        @unless ($empty)
            <div class="flex flex-wrap gap-x-6">
                <x-button variant="quiet" :href="route('orders.new')">{{ __('stores.new.open') }}</x-button>
                @if ($file)<x-button variant="quiet" :href="route('stores.file', $file->id)">{{ __('stores.file.open') }}</x-button>@endif
            </div>
        @endunless
    </div>

    @if ($empty)
        <x-empty icon="route" :title="__('pages.orders.empty_title')" :text="__('pages.orders.empty_text')">
            @if ($store?->verified_at === null)
                <x-button :href="route('setup', 2)">{{ __('pages.orders.connect') }}</x-button>
            @elseif ($store->is($file))
                <x-button :href="route('stores.file', $file->id)">{{ __('stores.file.open') }}</x-button>
            @elseif ($store->store()->mode() === App\Enums\StoreMode::ByHand)
                <x-button :href="route('orders.new')">{{ __('stores.new.open') }}</x-button>
            @else
                <x-button :href="route('setup', 5)">{{ __('pages.orders.try') }}</x-button>
            @endif
        </x-empty>
    @else
        <x-card>
            <x-input name="q" type="search" wire:model.live.debounce.300ms="q" :label="__('tracking.search')" :help="__('tracking.search_help')" autocomplete="off" />
            {{-- The browser opens and closes it: the server must not. --}}
            <details wire:ignore.self class="mt-3" @if ($active > 0) open @endif>
                <summary class="text-brand min-h-touch flex cursor-pointer items-center gap-2 font-semibold"><x-icon name="settings" class="size-5" />{{ __('tracking.filter') }}@if ($active > 0) ({{ $active }})@endif</summary>
                <div class="mt-2 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <x-select name="statut" wire:model.live="statut" :label="__('tracking.status')" :options="$statuses" :empty="__('tracking.all_statuses')" />
                    @if (count($stores) > 1)<x-select name="boutique" wire:model.live="boutique" :label="__('tracking.store')" :options="$stores" :empty="__('tracking.all_stores')" />@endif
                    <x-select name="ville" wire:model.live="ville" :label="__('tracking.city')" :options="$cities" :empty="__('tracking.all_cities')" />
                    <x-select name="livreur" wire:model.live="livreur" :label="__('tracking.company')" :options="$companies" :empty="__('tracking.all_companies')" />
                    <x-input name="du" type="date" wire:model.live="du" :label="__('tracking.from')" />
                    <x-input name="au" type="date" wire:model.live="au" :label="__('tracking.to')" />
                    <x-select name="argent" wire:model.live="argent" :label="__('tracking.money')" :options="['a-recevoir' => __('tracking.to_receive'), 'recu' => __('tracking.received')]" :empty="__('tracking.all_money')" />
                </div>
            </details>
        </x-card>

        @if ($news !== '')<x-message :title="$news" />@endif

        @if ($orders->isEmpty())
            <x-empty icon="inbox" :title="__('tracking.none_title')" :text="__('tracking.none_text')">
                <x-button wire:click="clear">{{ __('tracking.clear') }}</x-button>
            </x-empty>
        @else
            <div class="flex flex-wrap items-center justify-between gap-x-4">
                <p role="status" class="font-medium">{{ trans_choice('tracking.count', $orders->total(), ['count' => number_format($orders->total(), 0, ',', "\u{a0}")]) }}</p>
                @if ($active > 0 || $q !== '')<x-button variant="quiet" wire:click="clear">{{ __('tracking.clear') }}</x-button>@endif
            </div>

            {{-- Phones and tablets --}}
            <ul class="flex flex-col gap-4 lg:hidden" data-cards>
                @foreach ($orders as $order)
                    <li wire:key="card-{{ $order->id }}" class="bg-card border-line rounded-card p-card border">
                        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                            <a href="{{ route('orders.show', $order->id) }}" class="text-brand min-h-touch inline-flex min-w-12 items-center font-semibold underline underline-offset-4 wrap-anywhere">{{ $order->number }}</a>
                            <x-status :status="$order->status" />
                        </div>
                        <p class="mt-1 font-medium wrap-anywhere">{{ $order->customer_name }} @if ($order->is_test)<x-test-mark />@endif</p>
                        <p class="text-soft text-small wrap-anywhere">{{ $order->city }}, {{ App\Support\Text::date($order->created_at) }}</p>
                        <x-journey.line :order="$order" class="mt-4" />
                        <div class="border-line mt-4 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-t pt-3">
                            <span class="font-semibold">{{ $order->price() }}</span>
                            <span class="text-soft text-small min-w-0 wrap-anywhere">{{ $companies[$order->parcel?->company] ?? __('tracking.no_company') }}@if ($order->tracking_number), {{ $order->tracking_number }}@endif</span>
                        </div>
                        @if ($argent === 'a-recevoir')<x-button variant="second" class="mt-4 w-full!" wire:click="paid({{ $order->id }})">{{ __('tracking.mark_paid') }}<span class="sr-only"> {{ $order->number }}</span></x-button>@endif
                    </li>
                @endforeach
            </ul>

            {{-- Computers --}}
            <div class="bg-card border-line rounded-card border max-lg:hidden">
                <table class="w-full" data-table>
                    <caption class="sr-only">{{ __('pages.orders.title') }}</caption>
                    <thead><tr class="text-soft text-small border-line border-b text-left">
                        @foreach (['order', 'customer', 'journey', 'delivery', 'total'] as $column)
                            <th scope="col" @class(['px-4 py-3 font-medium', 'text-right' => $column === 'total'])>{{ __("tracking.columns.$column") }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr wire:key="row-{{ $order->id }}" class="border-line border-b align-top last:border-b-0">
                                <th scope="row" class="px-4 pt-1 pb-4 text-left font-normal">
                                    <a href="{{ route('orders.show', $order->id) }}" class="text-brand min-h-touch inline-flex min-w-12 items-center font-semibold underline underline-offset-4 wrap-anywhere">{{ $order->number }}</a>
                                    <span class="text-soft text-small block">{{ App\Support\Text::date($order->created_at) }}</span>
                                </th>
                                <td class="px-4 py-4"><span class="font-medium wrap-anywhere">{{ $order->customer_name }}</span> @if ($order->is_test)<x-test-mark />@endif<span class="text-soft text-small block wrap-anywhere">{{ $order->city }}</span></td>
                                <td class="w-96 px-4 py-4"><x-journey.line :order="$order" />@if (in_array($order->status->value, ['awaiting_reply', 'to_call', 'parcel_created'], true))<x-status :status="$order->status" class="mt-3" />@endif</td>
                                <td class="text-small px-4 py-4"><span class="block wrap-anywhere">{{ $companies[$order->parcel?->company] ?? __('tracking.no_company') }}</span><span class="text-soft wrap-anywhere">{{ $order->tracking_number }}</span></td>
                                <td class="px-4 py-4 text-right"><span class="font-semibold whitespace-nowrap">{{ $order->price() }}</span>
                                    @if ($argent === 'a-recevoir')<x-button variant="quiet" class="text-small mt-1" wire:click="paid({{ $order->id }})">{{ __('tracking.mark_paid') }}<span class="sr-only"> {{ $order->number }}</span></x-button>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-pages :list="$orders" />
        @endif
    @endif
</div>

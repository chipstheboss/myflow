<div class="gap-section flex flex-col" wire:poll.30s>
    <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
        <x-heading :title="__('pages.orders.title')" />
        @unless ($empty)
            <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
                @if ($file)<x-button variant="quiet" :href="route('stores.file', $file->id)">{{ __('stores.file.open') }}</x-button>@endif
                <x-button class="w-auto! max-sm:px-4! sm:min-w-0!" :href="route('orders.new')"><x-icon name="plus" class="size-5" /><span aria-hidden="true" class="sm:hidden">{{ __('stores.new.short') }}</span><span class="max-sm:sr-only">{{ __('stores.new.open') }}</span></x-button>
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
        <x-card class="max-md:pt-3! max-md:pb-1!">
            <x-input name="q" type="search" wire:model.live.debounce.300ms="q" :label="__('tracking.search')" :help="__('tracking.search_help')" autocomplete="off" />
            {{-- The browser opens and closes it: the server must not. --}}
            <details wire:ignore.self class="mt-1" @if ($active > 0) open @endif>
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

        @if ($board === null)
            {{-- One line that slides on a phone, inside its own box. --}}
            <div role="group" aria-label="{{ __('tracking.stages') }}" class="-mx-4 flex max-w-[100vw] gap-2 overflow-x-auto px-4 py-1 md:mx-0 md:flex-wrap md:px-0" data-stages>
                @foreach (['' => [__('tracking.all_stages'), array_sum($counts)]] + collect(App\Enums\OrderStage::cases())->mapWithKeys(fn ($stage) => [$stage->value => [$stage->label(), $counts[$stage->value]]])->all() as $value => [$word, $count])
                    <button type="button" wire:key="stage-{{ $value }}" wire:click="$set('etape', '{{ $value }}')" aria-pressed="{{ $etape === (string) $value ? 'true' : 'false' }}" @class([
                        'min-h-touch rounded-control text-small inline-flex min-w-12 shrink-0 cursor-pointer items-center gap-2 border px-3 font-semibold transition-colors',
                        'border-brand bg-brand-pale text-brand-dark' => $etape === (string) $value, 'border-line bg-card text-soft hover:text-ink' => $etape !== (string) $value,
                    ])>{{ $word }} <span class="font-medium">{{ number_format($count, 0, ',', "\u{a0}") }}</span></button>
                @endforeach
            </div>
        @endif

        @php($found = $board === null ? $orders->total() : array_sum($counts))
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            @if ($found > 0)
                <p role="status" class="font-medium">{{ trans_choice('tracking.count', $found, ['count' => number_format($found, 0, ',', "\u{a0}")]) }}</p>
                @if ($active > 0 || $etape !== '' || $q !== '')<x-button variant="quiet" wire:click="clear">{{ __('tracking.clear') }}</x-button>@endif
            @endif
            <div role="group" aria-label="{{ __('tracking.view') }}" class="border-line bg-card rounded-control ml-auto flex border p-1" data-views>
                @foreach (['' => 'list', 'etapes' => 'board'] as $value => $view)
                    <button type="button" wire:click="$set('vue', '{{ $value }}')" aria-pressed="{{ ($board !== null) === ($view === 'board') ? 'true' : 'false' }}" @class([
                        'min-h-touch rounded-small text-small inline-flex min-w-12 cursor-pointer items-center gap-2 px-3 font-semibold',
                        'bg-brand-pale text-brand-dark' => ($board !== null) === ($view === 'board'), 'text-soft hover:text-ink' => ($board !== null) !== ($view === 'board'),
                    ])><x-icon :name="$view" class="size-5" />{{ __("tracking.$view") }}</button>
                @endforeach
            </div>
        </div>

        <p wire:loading.delay wire:target="q, etape, vue, statut, boutique, ville, livreur, du, au, argent, nextPage, previousPage, clear" role="status" class="text-soft font-medium">{{ __('ui.loading') }}</p>

        @if ($board !== null && array_sum($counts) > 0)
            {{-- Six columns side by side. A narrower screen slides inside this box, never the page. --}}
            <div role="region" tabindex="0" aria-label="{{ __('tracking.board') }}" class="-mx-4 flex snap-x scroll-px-4 items-start gap-3 overflow-x-auto px-4 pb-4 md:-mx-8 md:scroll-px-8 md:px-8" data-board>
                @foreach (App\Enums\OrderStage::cases() as $stage)
                    <section wire:key="column-{{ $stage->value }}" aria-labelledby="stage-{{ $stage->value }}" @class(['shrink-0 snap-start xl:w-auto xl:min-w-40 xl:flex-1', 'w-[80vw] max-w-72' => $counts[$stage->value] > 0, 'w-36' => $counts[$stage->value] === 0]) data-stage="{{ $stage->value }}">
                        <h2 id="stage-{{ $stage->value }}" class="text-small flex min-h-12 items-center justify-between gap-2 font-semibold">{{ $stage->label() }} <x-badge class="px-2!">{{ $counts[$stage->value] }}</x-badge></h2>
                        <ul class="mt-2 flex flex-col gap-3">
                            @forelse ($board[$stage->value] as $order)
                                <li wire:key="board-{{ $order->id }}"><x-order-card :order="$order" level="3" compact /></li>
                            @empty
                                <li class="border-line text-soft text-small rounded-card border border-dashed px-4 py-6 text-center">{{ __('tracking.nothing_here') }}</li>
                            @endforelse
                        </ul>
                        @if ($counts[$stage->value] > count($board[$stage->value]))
                            <x-button variant="quiet" class="text-small mt-2" wire:click="$set('vue', ''); $set('etape', '{{ $stage->value }}')">{{ __('tracking.see_stage', ['count' => $counts[$stage->value]]) }}</x-button>
                        @endif
                    </section>
                @endforeach
            </div>
        @elseif ($orders->isEmpty())
            <x-empty icon="inbox" :title="__('tracking.none_title')" :text="__('tracking.none_text')">
                <x-button wire:click="clear">{{ __('tracking.clear') }}</x-button>
            </x-empty>
        @else

            {{-- Phones and tablets --}}
            <ul class="grid gap-3 sm:grid-cols-2 xl:hidden" data-cards>
                @foreach ($orders as $order)
                    <li wire:key="card-{{ $order->id }}" class="flex">
                        <x-order-card :order="$order" class="w-full">
                            @if ($argent === 'a-recevoir')<x-button variant="second" class="my-2 w-full!" wire:click="paid({{ $order->id }})">{{ __('tracking.mark_paid') }}<span class="sr-only"> {{ $order->number }}</span></x-button>@endif
                        </x-order-card>
                    </li>
                @endforeach
            </ul>

            {{-- Computers --}}
            <div class="bg-card border-line rounded-card shadow-card border max-xl:hidden">
                <table class="w-full" data-table>
                    <caption class="sr-only">{{ __('pages.orders.title') }}</caption>
                    <thead><tr class="text-soft text-small border-line border-b text-left">
                        @foreach (['customer', 'phone', 'product', 'city', 'status', 'since', 'total'] as $column)
                            <th scope="col" @class(['px-3 py-3 font-medium first:pl-4 last:pr-4', 'text-right' => $column === 'total'])>{{ __("tracking.columns.$column") }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr wire:key="row-{{ $order->id }}" class="border-line hover:bg-page border-b last:border-b-0">
                                <th scope="row" class="py-1 pr-3 pl-4 text-left font-normal">
                                    <a href="{{ route('orders.show', $order->id) }}" class="text-brand min-h-touch inline-flex min-w-12 flex-col justify-center font-semibold underline-offset-4 wrap-anywhere hover:underline">{{ $order->customer_name }}<span class="text-soft text-small font-normal">{{ $order->number }}</span></a> @if ($order->is_test)<x-test-mark />@endif
                                </th>
                                <td class="px-3 py-1"><x-phone-link :order="$order" /></td>
                                <td class="text-small px-3 py-2 wrap-anywhere">{{ App\Support\Text::products($order->items ?? []) ?: __('tracking.no_product') }}</td>
                                <td class="text-small px-3 py-2 wrap-break-word">{{ $order->city }}</td>
                                <td class="px-3 py-2"><x-status :status="$order->status" />@if ($order->parcel)<span class="text-soft text-small mt-1 block wrap-anywhere">{{ $companies[$order->parcel->company] ?? $order->parcel->company }}</span>@endif</td>
                                <td class="text-soft text-small px-3 py-2 whitespace-nowrap">{{ App\Support\Text::ago($order->lastActionAt()) }}</td>
                                <td class="py-2 pr-4 pl-3 text-right"><span class="font-semibold whitespace-nowrap">{{ $order->price() }}</span>
                                    @if ($argent === 'a-recevoir')<x-button variant="quiet" class="text-small" wire:click="paid({{ $order->id }})">{{ __('tracking.mark_paid') }}<span class="sr-only"> {{ $order->number }}</span></x-button>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-pages :list="$orders" />
        @endif
    @endif
</div>

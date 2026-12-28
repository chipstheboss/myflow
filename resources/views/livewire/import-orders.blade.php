<div class="gap-section flex flex-col">
    <div>
        <x-button variant="quiet" :href="route('settings.store', $store->id)">{{ __('stores.back', ['name' => $store->name()]) }}</x-button>
        <x-heading :title="__('stores.file.title')" :intro="__('stores.file.intro')" />
    </div>

    @if ($import)
        <x-card>
            @if ($import->finished_at)
                <x-message :title="trans_choice('stores.file.added', $import->added)">
                    @if ($known = $import->done - $import->added - $import->failed)<p>{{ trans_choice('stores.file.known', $known) }}</p>@endif
                    @if ($import->failed)<p class="text-bad font-medium">{{ trans_choice('stores.file.failed', $import->failed) }}</p>@endif
                </x-message>
                <div class="mt-5 flex flex-col gap-3 sm:flex-row">
                    <x-button :href="route('orders', ['boutique' => $store->id])">{{ __('stores.file.see') }}</x-button>
                    <x-button variant="second" wire:click="again">{{ __('stores.file.another') }}</x-button>
                </div>
            @else
                <div wire:poll.2s>
                    <x-loading :text="__('stores.file.working', ['done' => $import->done, 'total' => $import->total])" />
                    <p class="text-soft mt-3">{{ __('stores.file.leave') }}</p>
                </div>
            @endif
        </x-card>
    @else
        <x-card>
            <x-input name="file" type="file" wire:model="file" accept=".csv,.txt" class="py-2.5" :label="__('stores.file.choose')" :help="__('stores.file.help')" />
            <div wire:loading wire:target="file" class="mt-3"><x-loading :text="__('stores.file.reading')" /></div>
            <x-button variant="quiet" class="mt-2" :href="route('stores.example')" download>{{ __('stores.file.example') }}</x-button>
        </x-card>

        @if ($problems !== [])
            <section class="bg-bad-pale rounded-card p-card" role="alert">
                <h2 class="text-bad flex gap-2 font-semibold"><x-icon name="alert" />{{ $orders === [] && $problems[0]['line'] === null ? __('stores.file.refused') : trans_choice('stores.file.skipped', count($problems)) }}</h2>
                <ul class="mt-2 flex flex-col gap-1">
                    @foreach (array_slice($problems, 0, 10) as $problem)
                        <li>@if ($problem['line'])<span class="font-medium">{{ __('stores.file.line', ['line' => $problem['line']]) }}</span> @endif{{ $problem['text'] }}</li>
                    @endforeach
                </ul>
                @if (count($problems) > 10)<p class="mt-2">{{ trans_choice('stores.file.more', count($problems) - 10) }}</p>@endif
            </section>
        @endif

        @if ($orders !== [])
            <x-card :title="trans_choice('stores.file.found', count($orders))">
                <p class="text-soft mb-3">{{ __('stores.file.look') }}</p>
                <ul data-preview>
                    @foreach (array_slice($orders, 0, $this::SHOWN) as $order)
                        <li class="border-line flex flex-wrap justify-between gap-x-4 border-t py-3">
                            <div class="min-w-0"><p class="font-medium wrap-anywhere">{{ $order->customerName }}, {{ $order->city }}</p>
                                <p class="text-soft text-small wrap-anywhere">{{ $order->customerPhone }}, {{ $order->address }}</p>
                                <p class="text-soft text-small wrap-anywhere">{{ $order->items[0]['quantity'] }} x {{ $order->items[0]['name'] }}@if ($order->date), {{ App\Support\Text::date(Carbon\CarbonImmutable::instance($order->date), false) }}@endif</p></div>
                            <p class="font-semibold whitespace-nowrap">{{ __('orders.amount', ['total' => number_format((float) $order->total, 2, ',', "\u{a0}")]) }}</p>
                        </li>
                    @endforeach
                </ul>
                @if (count($orders) > $this::SHOWN)<p class="text-soft">{{ trans_choice('stores.file.others', count($orders) - $this::SHOWN) }}</p>@endif
            </x-card>
            <form wire:submit="save" class="flex flex-col gap-5">
                <fieldset class="flex flex-col gap-3">
                    <legend class="text-lead mb-3 font-semibold">{{ __('stores.start.title') }}</legend>
                    <x-choice name="start" wire:model="start" value="0" :title="__('stores.start.no')">{{ __('stores.start.no_text') }}</x-choice>
                    <x-choice name="start" wire:model="start" value="1" :title="__('stores.start.yes')">{{ __('stores.start.yes_text') }}</x-choice>
                </fieldset>
                <x-button type="submit">{{ trans_choice('stores.file.add', count($orders)) }}</x-button>
            </form>
        @endif
    @endif
</div>

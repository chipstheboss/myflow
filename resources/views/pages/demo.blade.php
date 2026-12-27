<x-layout nav :title="__('demo.title')">
    <x-heading :title="__('demo.title')" :intro="__('demo.intro')">
        <p class="bg-sun-pale text-sun-dark rounded-control mt-4 px-4 py-3 font-semibold">{{ __('demo.warning') }}</p>
    </x-heading>

    @if (session('success'))<x-message :title="session('success')" />@endif

    @if ($store === null)
        <x-empty icon="inbox" :title="__('demo.store_title')" :text="__('demo.store_text')">
            <x-button :href="route('setup', 2)">{{ __('pages.orders.connect') }}</x-button>
        </x-empty>
    @else
        <form method="POST" action="{{ route('demo.order') }}">@csrf<x-button type="submit">{{ __('demo.order') }}</x-button></form>
    @endif

    @if ($orders->isNotEmpty())
        <x-card :title="__('demo.waiting')">
            <ul>
                @foreach ($orders as $order)
                    <x-order-row :order="$order" />
                    @if (in_array($order->status->value, ['awaiting_reply', 'to_call'], true))
                        <li class="pb-4">
                            <form method="POST" action="{{ route('demo.confirm', $order->id) }}">@csrf
                                <x-button variant="second" type="submit" aria-label="{{ __('demo.confirm') }} {{ $order->number }}">{{ __('demo.confirm') }}</x-button>
                            </form>
                        </li>
                    @endif
                @endforeach
            </ul>
        </x-card>
    @endif

    @foreach ($parcels as ['demo' => $demo, 'parcel' => $parcel, 'next' => $next, 'asked' => $asked])
        <x-card data-parcel="{{ $demo->tracking_number }}">
            <div class="mb-5 flex flex-wrap items-start justify-between gap-x-3 gap-y-2">
                <div>
                    <h2 class="font-semibold">{{ $parcel?->order->number ?? __('demo.lost') }} <x-test-mark /></h2>
                    <p class="text-soft text-small">{{ $demo->company }}, {{ __('orders.tracking', ['number' => $demo->tracking_number]) }}</p>
                </div>
                @if ($parcel)<x-status :status="$parcel->order->status" />@endif
            </div>
            <p>{{ __('demo.word', ['company' => $demo->company]) }} <strong>{{ $demo->word }}</strong></p>
            @if ($parcel && $parcel->original_status !== $demo->word)
                <p class="text-soft text-small mt-1">{{ __($asked ? 'demo.will_ask' : 'demo.will_receive') }}</p>
            @endif
            @if ($parcel?->updates->isNotEmpty())
                <h3 class="mt-5 mb-2 font-medium">{{ __('demo.history') }}</h3>
                <ul class="text-small flex flex-col gap-1">
                    @foreach ($parcel->updates as $update)
                        <li>{{ ($update->happened_at ?? $update->created_at)->timezone(config('myflow.timezone'))->format('H:i') }} · {{ $update->original_status }} → {{ __('couriers.status.'.$update->status->value) }}@unless ($update->applied) ({{ __('demo.late') }})@endunless</li>
                    @endforeach
                </ul>
            @endif
            @if ($next !== [])
                <div class="mt-5 flex flex-col gap-3 sm:flex-row">
                    @foreach ($next as $word)
                        <form method="POST" action="{{ route('demo.move', $demo->id) }}">@csrf
                            <input type="hidden" name="word" value="{{ $word }}">
                            <x-button variant="second" type="submit">{{ __('demo.move', ['word' => $word]) }}</x-button>
                        </form>
                    @endforeach
                </div>
            @endif
        </x-card>
    @endforeach
</x-layout>

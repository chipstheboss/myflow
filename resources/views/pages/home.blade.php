<x-layout nav wide :title="__('pages.home.title')">
    <x-heading :title="__('pages.home.hello', ['name' => $seller->name])" />

    {{-- Orders to handle come before everything, even the setup. --}}
    @php($urgent = $todo !== [] || $problems->isNotEmpty())
    @unless ($urgent)<x-setup-invite :seller="$seller" :choose="$functions !== []" />@endunless

    <section aria-labelledby="todo" class="flex flex-col gap-4">
        <h2 id="todo" class="text-lead font-semibold">{{ __('todo.title') }}</h2>
        @foreach ($problems as $connection)
            <x-message tone="bad" :title="__('connections.problem.'.$connection->issue().'.0', ['name' => $connection->name()])">
                <p>{{ __("connections.problem.{$connection->issue()}.1", ['name' => $connection->name()]) }}</p>
                <x-button variant="second" class="mt-3" :href="$connection->link()">{{ __('pages.home.problem_link') }}</x-button>
            </x-message>
        @endforeach
        @if ($todo !== [])
            <div @class(['grid items-start gap-4', 'xl:grid-cols-2' => count($todo) > 1])>
                @foreach ($todo as $group => ['total' => $total, 'more' => $more, 'items' => $items])
                    {{-- The same sentence for each order is said once, above them. --}}
                    @php($same = count($items) > 1 && count(array_unique(array_map(fn ($item) => implode("\n", $item['texts']), $items))) === 1)
                    @php($icon = ['no_answer' => 'phone', 'waiting' => 'clock', 'store' => 'home', 'contact' => 'pin', 'city' => 'pin', 'message' => 'message', 'delivery' => 'truck', 'parcel' => 'box', 'company' => 'alert', 'own' => 'inbox'][$group])
                    <x-card data-todo="{{ $group }}">
                        <h3 class="flex flex-wrap items-center gap-2 font-semibold"><x-icon :name="$icon" class="text-soft size-5" />{{ __("todo.groups.$group") }} <x-badge :tone="in_array($group, ['no_answer', 'waiting'], true) ? 'wait' : 'bad'">{{ $total }}</x-badge></h3>
                        @if ($same)@foreach ($items[0]['texts'] as $text)<p class="text-soft text-small mt-1 wrap-anywhere">{{ $text }}</p>@endforeach @endif
                        <ul class="mt-2">
                            @foreach ($items as $item)
                                <li class="border-line flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-t py-2 last:pb-0">
                                    <div class="min-w-0 flex-1 basis-40">
                                        <p class="font-medium wrap-anywhere">{{ $item['order']->customer_name }} @if ($item['order']->is_test)<x-test-mark />@endif</p>
                                        <p class="text-soft text-small wrap-anywhere">{{ $item['order']->number }}, {{ App\Support\Text::ago($item['order']->status_changed_at) }}</p>
                                        @unless ($same)@foreach ($item['texts'] as $text)<p class="text-small mt-1 wrap-anywhere">{{ $text }}</p>@endforeach @endunless
                                        @if ($item['alert'])<x-button variant="quiet" class="text-small" :href="route('orders.show', $item['order']->id)">{{ __('order.see') }}<span class="sr-only"> {{ $item['order']->number }}</span></x-button>@endif
                                    </div>
                                    @if ($item['alert'])
                                        <form method="POST" action="{{ route('alerts.done', $item['alert']) }}">@csrf
                                            <x-button variant="second" type="submit" class="w-auto! sm:min-w-0!">{{ __('alerts.done') }}<span class="sr-only"> {{ $item['order']->number }}</span></x-button>
                                        </form>
                                    @else
                                        <x-button variant="second" class="w-auto! sm:min-w-0!" :href="$item['link'][1] ?? route('orders.show', $item['order']->id)">{{ $item['link'][0] ?? __('todo.open') }}<span class="sr-only"> {{ $item['order']->number }}</span></x-button>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @if ($more)
                            <x-button variant="quiet" class="mt-2" :href="$more">{{ $group === 'waiting' ? __('todo.more_waiting') : __('todo.more', ['count' => $total]) }}</x-button>
                        @elseif ($total > count($items))
                            <p class="text-soft text-small mt-2">{{ trans_choice('todo.others', $total - count($items)) }}</p>
                        @endif
                    </x-card>
                @endforeach
            </div>
        @elseif ($problems->isEmpty())
            <p class="bg-card border-line rounded-card p-card shadow-card flex items-center gap-3 border font-medium"><x-icon name="check" class="text-ok" />{{ __('todo.nothing') }}</p>
        @endif
    </section>

    @if ($urgent)<x-setup-invite :seller="$seller" :choose="$functions !== []" />@endif

    {{-- Do messages leave? --}}
    @php($words = __('pages.home.whatsapp.'.$whatsapp['state'], ['time' => App\Support\Text::ago($whatsapp['last'])]))
    @php($live = str_starts_with($whatsapp['state'], 'live'))
    <section aria-labelledby="whatsapp" class="bg-card border-line rounded-card p-card shadow-card flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border" data-whatsapp="{{ $whatsapp['state'] }}">
        <div class="flex min-w-0 flex-1 basis-64 gap-3">
            <x-icon :name="$live ? 'check' : ($whatsapp['state'] === 'problem' ? 'alert' : 'message')" @class(['text-ok' => $live, 'text-bad' => $whatsapp['state'] === 'problem', 'text-soft' => ! $live && $whatsapp['state'] !== 'problem']) />
            <div class="min-w-0">
                <h2 id="whatsapp" class="font-semibold">{{ $words[0] }}</h2>
                <p class="text-soft text-small mt-0.5">{{ $words[1] }}</p>
            </div>
        </div>
        <x-button :variant="$live ? 'quiet' : 'second'" :href="route($live ? 'messages' : 'settings.whatsapp')">{{ $words[2] }}</x-button>
    </section>

    @if ($functions !== [])
        <section aria-labelledby="functions" class="flex flex-col gap-4" data-functions>
            <h2 id="functions" class="text-lead font-semibold">{{ __('pages.home.functions.title') }}</h2>
            <div class="grid items-start gap-4 lg:grid-cols-2">
                @foreach ($functions as $group => $items)
                    <x-card>
                        <h3 class="mb-2 font-semibold">{{ __("pages.home.functions.$group.title") }}</h3>
                        <ul>
                            @foreach ($items as $key => [$icon, $address])
                                <li><x-shortcut :icon="$icon" :href="$address" :title="__('pages.home.functions.'.$group.'.'.$key.'.0')" :test="$key === 'demo'">{{ __("pages.home.functions.$group.$key.1") }}</x-shortcut></li>
                            @endforeach
                        </ul>
                    </x-card>
                @endforeach
            </div>
        </section>
    @endif

    <section id="resultats" aria-labelledby="results" class="flex flex-col gap-4">
        <h2 id="results" class="text-lead font-semibold">{{ __('pages.home.numbers') }}</h2>
        @if ($figures === null)
            <div class="bg-card border-line rounded-card p-card shadow-card border">
                <p class="font-semibold">{{ __('figures.nothing') }}</p>
                <p class="text-soft mt-1">{{ __('figures.nothing_text') }}</p>
            </div>
        @else
            <x-periods page="home" :period="$period" :received="$totals->received" />
            <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
                <x-figure :label="__('pages.home.today.0')" :value="$now->today" data-number="today">{{ __('pages.home.today.1') }}</x-figure>
                <x-figure :label="__('figures.rates.confirmation.0')" :value="$percent($totals->confirmed, $totals->received)" data-rate="confirmation">
                    <p>{{ __('figures.rates.confirmation.1') }}</p>
                    <p class="mt-1 font-medium">{{ __('figures.rates.confirmation.2', ['part' => $totals->confirmed, 'total' => $totals->received]) }}</p>
                </x-figure>
                <x-figure :label="__('pages.home.delivering.0')" :value="$now->delivering" data-number="delivering">{{ $now->failed > 0 ? trans_choice('pages.home.delivering.2', $now->failed) : __('pages.home.delivering.1') }}</x-figure>
                <x-figure :label="__('pages.home.delivered.0')" :value="$totals->delivered" data-number="delivered">{{ __('pages.home.delivered.1') }}</x-figure>
            </div>
            <div class="flex flex-wrap items-center gap-x-6">
                <x-button variant="quiet" :href="route('results', ['periode' => $period])">{{ __('pages.home.results') }}</x-button>
                @if ($cash->orders > 0)<x-button variant="quiet" :href="route('orders', ['argent' => 'a-recevoir'])">{{ __('figures.cash') }} : {{ $cashTotal }}</x-button>@endif
            </div>
        @endif
    </section>

    @if ($orders->isNotEmpty())
        <x-card :title="__('pages.home.orders')">
            <ul>@foreach ($orders as $order)<x-order-row :order="$order" />@endforeach</ul>
            <x-button variant="quiet" class="mt-3" :href="route('orders')">{{ __('pages.home.all_orders') }}</x-button>
        </x-card>
    @elseif ($seller->setup_completed_at)
        <x-empty icon="inbox" :title="__('pages.home.empty_title')" :text="__('pages.home.empty_text')">
            <x-button :href="route('setup', 5)">{{ __('pages.home.empty_button') }}</x-button>
        </x-empty>
    @endif
</x-layout>

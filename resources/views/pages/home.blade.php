<x-layout nav :title="__('pages.home.title')">
    <x-heading :title="__('pages.home.hello', ['name' => $seller->name])" />

    @unless ($seller->setup_completed_at)
        @php($start = $seller->setup_step === 1 ? 'start' : 'resume')
        <x-card :title="__('pages.home.'.$start.'_title')">
            <p class="text-soft mb-5">{{ __('pages.home.'.$start.'_text', ['step' => $seller->setup_step, 'total' => $seller::LAST_STEP, 'name' => __("setup.steps.{$seller->setup_step}")]) }}</p>
            <x-button :href="route('setup')">{{ __('pages.home.'.$start) }}</x-button>
        </x-card>
    @endunless

    <section aria-labelledby="todo" class="flex flex-col gap-4">
        <h2 id="todo" class="text-lead font-semibold">{{ __('todo.title') }}</h2>
        @foreach ($problems as $connection)
            <x-message tone="bad" :title="__('connections.problem.'.$connection->issue().'.0', ['name' => $connection->name()])">
                <p>{{ __("connections.problem.{$connection->issue()}.1", ['name' => $connection->name()]) }}</p>
                <x-button variant="quiet" :href="$connection->link()">{{ __('pages.home.problem_link') }}</x-button>
            </x-message>
        @endforeach
        @foreach ($todo as $group => ['total' => $total, 'more' => $more, 'items' => $items])
            <x-card data-todo="{{ $group }}">
                <h3 class="mb-3 flex flex-wrap items-center gap-2 font-semibold"><x-icon :name="['no_answer' => 'phone', 'store' => 'home', 'contact' => 'pin', 'city' => 'pin', 'message' => 'message', 'delivery' => 'truck', 'parcel' => 'box', 'company' => 'alert', 'own' => 'inbox'][$group]" class="size-5" />{{ __("todo.groups.$group") }} <x-badge tone="wait">{{ $total }}</x-badge></h3>
                <ul>
                    @foreach ($items as $item)
                        <li class="border-line flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t py-3 last:pb-0">
                            <div class="min-w-0 flex-1 basis-64">
                                <a href="{{ route('orders.show', $item['order']->id) }}" class="text-brand min-h-touch inline-flex min-w-12 items-center font-semibold underline underline-offset-4 wrap-anywhere">{{ $item['order']->number }}</a>
                                <span class="text-soft">{{ $item['order']->customer_name }}</span> @if ($item['order']->is_test)<x-test-mark />@endif
                                @foreach ($item['texts'] as $text)<p class="wrap-anywhere">{{ $text }}</p>@endforeach
                                @if ($item['link'])<x-button variant="quiet" :href="$item['link'][1]">{{ $item['link'][0] }}</x-button>@endif
                            </div>
                            @if ($item['alert'])
                                <form method="POST" action="{{ route('alerts.done', $item['alert']) }}" class="max-sm:w-full">@csrf
                                    <x-button variant="second" type="submit" class="sm:min-w-0!">{{ __('alerts.done') }}<span class="sr-only"> {{ $item['order']->number }}</span></x-button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($more)
                    <x-button variant="quiet" class="mt-3" :href="$more">{{ __('todo.more', ['count' => $total]) }}</x-button>
                @elseif ($total > count($items))
                    <p class="text-soft mt-3">{{ trans_choice('todo.others', $total - count($items)) }}</p>
                @endif
            </x-card>
        @endforeach
        @if ($problems->isEmpty() && $todo === [])
            <p class="bg-card border-line rounded-card p-card flex items-center gap-3 border font-medium"><x-icon name="check" class="text-ok" />{{ __('todo.nothing') }}</p>
        @endif
    </section>

    <section aria-labelledby="functions" class="flex flex-col gap-4" data-functions>
        <h2 id="functions" class="text-lead font-semibold">{{ __('pages.home.functions.title') }}</h2>
        @foreach ($functions as $group => $items)
            <x-card>
                <h3 class="mb-2 font-semibold">{{ __("pages.home.functions.$group.title") }}</h3>
                <ul class="grid gap-x-6 sm:grid-cols-2">
                    @foreach ($items as $key => [$icon, $address])
                        <li><x-shortcut :icon="$icon" :href="$address" :title="__('pages.home.functions.'.$group.'.'.$key.'.0')" :test="$key === 'demo'">{{ __("pages.home.functions.$group.$key.1") }}</x-shortcut></li>
                    @endforeach
                </ul>
            </x-card>
        @endforeach
    </section>

    <section id="resultats" aria-labelledby="results" class="flex flex-col gap-4">
        <h2 id="results" class="text-lead font-semibold">{{ __('figures.title') }}</h2>
        @if ($figures === null)
            <div class="bg-card border-line rounded-card p-card border">
                <p class="font-semibold">{{ __('figures.nothing') }}</p>
                <p class="text-soft mt-1">{{ __('figures.nothing_text') }}</p>
            </div>
        @else
            <x-figure :label="__('figures.cash')" :value="$cashTotal" data-cash>
                <p>{{ trans_choice('figures.cash_text', $cash->orders) }}</p>
                @if ($cash->orders > 0)<x-button variant="quiet" class="text-body" :href="route('orders', ['argent' => 'a-recevoir'])">{{ __('figures.cash_link') }}</x-button>@endif
            </x-figure>
            <nav aria-label="{{ __('figures.period') }}">
                <ul class="flex flex-wrap gap-2">
                    @foreach (array_keys(App\Reports\Figures::PERIODS) as $one)
                        <li><a href="{{ route('home', ['periode' => $one]) }}#resultats" @if ((string) $one === $period) aria-current="true" @endif @class([
                            'min-h-touch rounded-control text-small inline-flex items-center border px-4 font-semibold',
                            'border-brand bg-brand-pale text-brand-dark' => (string) $one === $period, 'border-line bg-card text-soft hover:text-ink' => (string) $one !== $period,
                        ])>{{ __("figures.periods.$one") }}</a></li>
                    @endforeach
                </ul>
                <p class="text-soft text-small mt-2">{{ trans_choice('figures.counted', $totals->received, ['count' => number_format($totals->received, 0, ',', "\u{a0}")]) }}</p>
            </nav>
            <div class="grid gap-4 sm:grid-cols-3">
                @foreach (['confirmation' => [$totals->confirmed, $totals->received], 'delivery' => [$totals->delivered, $totals->finished], 'return' => [$totals->returned, $totals->finished]] as $rate => [$part, $total])
                    <x-figure :label="__('figures.rates.'.$rate.'.0')" :value="$percent($part, $total)" data-rate="{{ $rate }}">
                        <p>{{ __("figures.rates.$rate.1") }}</p>
                        <p class="mt-1 font-medium">{{ __("figures.rates.$rate.2", ['part' => $part, 'total' => $total]) }}</p>
                    </x-figure>
                @endforeach
            </div>
            <p class="text-soft text-small">{{ __('figures.finished') }} {{ __('figures.enough', ['count' => App\Reports\Figures::ENOUGH]) }}</p>
            @foreach ($results as $of => $rows)
                <x-results :title="__('figures.by.'.$of)" :rows="$rows" :note="__('figures.notes.'.$of)" data-by="{{ $of }}" />
            @endforeach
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

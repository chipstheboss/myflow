<x-layout nav wide :title="__('figures.title')">
    <div>
        <x-button variant="quiet" :href="route('home')">{{ __('ui.back_home') }}</x-button>
        <x-heading :title="__('figures.title')" />
    </div>
    <section id="resultats" aria-label="{{ __('figures.title') }}" class="flex flex-col gap-4">
        @if ($figures === null)
            <div class="bg-card border-line rounded-card p-card shadow-card border">
                <p class="font-semibold">{{ __('figures.nothing') }}</p>
                <p class="text-soft mt-1">{{ __('figures.nothing_text') }}</p>
            </div>
        @else
            <x-figure :label="__('figures.cash')" :value="$cashTotal" data-cash>
                <p>{{ trans_choice('figures.cash_text', $cash->orders) }}</p>
                @if ($cash->orders > 0)<x-button variant="quiet" class="text-body" :href="route('orders', ['argent' => 'a-recevoir'])">{{ __('figures.cash_link') }}</x-button>@endif
            </x-figure>
            <x-periods page="results" :period="$period" :received="$totals->received" />
            <div class="grid gap-4 sm:grid-cols-3">
                @foreach (['confirmation' => [$totals->confirmed, $totals->received], 'delivery' => [$totals->delivered, $totals->finished], 'return' => [$totals->returned, $totals->finished]] as $rate => [$part, $total])
                    <x-figure :label="__('figures.rates.'.$rate.'.0')" :value="$percent($part, $total)" data-rate="{{ $rate }}">
                        <p>{{ __("figures.rates.$rate.1") }}</p>
                        <p class="mt-1 font-medium">{{ __("figures.rates.$rate.2", ['part' => $part, 'total' => $total]) }}</p>
                    </x-figure>
                @endforeach
            </div>
            <p class="text-soft text-small">{{ __('figures.finished') }} {{ __('figures.enough', ['count' => App\Reports\Figures::ENOUGH]) }}</p>
            <div class="grid items-start gap-4 xl:grid-cols-2">
                @foreach ($results as $of => $rows)
                    <x-results level="2" :title="__('figures.by.'.$of)" :rows="$rows" :note="__('figures.notes.'.$of)" data-by="{{ $of }}" />
                @endforeach
            </div>
        @endif
    </section>
</x-layout>

{{-- The period of the figures. It stays in the address. --}}
@props(['page', 'period', 'received'])
<nav aria-label="{{ __('figures.period') }}">
    <ul class="flex flex-wrap gap-2">
        @foreach (array_keys(App\Reports\Figures::PERIODS) as $one)
            <li><a href="{{ route($page, ['periode' => $one]) }}#resultats" @if ((string) $one === $period) aria-current="true" @endif @class([
                'min-h-touch rounded-control text-small inline-flex items-center border px-4 font-semibold transition-colors',
                'border-brand bg-brand-pale text-brand-dark' => (string) $one === $period, 'border-line bg-card text-soft hover:text-ink' => (string) $one !== $period,
            ])>{{ __("figures.periods.$one") }}</a></li>
        @endforeach
    </ul>
    <p class="text-soft text-small mt-2">{{ trans_choice('figures.counted', $received, ['count' => number_format($received, 0, ',', "\u{a0}")]) }}</p>
</nav>

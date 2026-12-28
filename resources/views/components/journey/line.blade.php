{{-- The route of an order on one line of a list. A stop is a word and an icon, never only a color. --}}
@props(['order'])
<ol aria-label="{{ __('ui.journey.label') }}" data-journey {{ $attributes->class('grid grid-cols-5') }}>
    @foreach ((new App\Reports\Journey($order))->shortStops() as $stop)
        <li data-stop="{{ $stop['state'] }}" data-key="{{ $stop['key'] }}" class="relative flex flex-col items-center gap-1">
            {{-- The road to the next stop: solid once travelled, dotted ahead. --}}
            @unless ($loop->last)
                <span aria-hidden="true" @class(['absolute top-3.5 right-[calc(-50%+1.125rem)] left-[calc(50%+1.125rem)] border-t-2', 'border-brand' => $stop['state'] === 'done', 'border-edge border-dotted' => $stop['state'] !== 'done'])></span>
            @endunless
            <span @class([
                'flex size-7 items-center justify-center rounded-full',
                'bg-brand text-white' => $stop['state'] === 'done',
                'border-brand bg-brand-pale text-brand border-2' => $stop['state'] === 'current',
                'bg-bad text-white' => $stop['state'] === 'problem',
                'bg-ink text-white' => $stop['state'] === 'ended',
                'border-edge bg-card text-soft border-2 border-dotted' => $stop['state'] === 'next',
            ])><x-icon :name="$stop['icon']" class="size-4" /></span>
            <span @class(['text-tiny text-center', 'font-semibold' => in_array($stop['state'], ['current', 'problem', 'ended'], true), 'text-soft' => $stop['state'] === 'next'])>{{ $stop['title'] }}<span class="sr-only"> ({{ __("ui.journey.{$stop['state']}") }})</span></span>
        </li>
    @endforeach
</ol>

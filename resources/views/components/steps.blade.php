{{-- Where the seller is in a guided setup. Steps already reached are links. --}}
@props(['names', 'current', 'reached', 'done' => [], 'route' => null, 'label'])
<nav aria-label="{{ $label }}">
    <p class="mb-3 flex items-baseline justify-between gap-3">
        <span class="font-semibold">{{ $names[$current] }}</span>
        <span class="text-soft text-small">{{ __('ui.step', ['step' => $current, 'total' => count($names)]) }}</span>
    </p>
    <ol class="flex items-center">
        @foreach ($names as $number => $name)
            @php($isDone = in_array($number, $done, true) && $number !== $current)
            @php($class = Arr::toCssClasses([
                'size-touch flex items-center justify-center rounded-full border-2 font-semibold',
                'bg-brand border-brand text-white' => $number === $current,
                'bg-brand-pale border-brand text-brand' => $number !== $current && $number <= $reached,
                'border-line bg-card text-soft' => $number > $reached && $number !== $current,
            ]))
            <li @class(['flex items-center', 'flex-1' => ! $loop->last])>
                @if ($number <= $reached)
                    <a href="{{ $route ? route($route, $number) : '#' }}" aria-label="{{ $number }}. {{ $name }}{{ $isDone ? ' ('.__('ui.journey.done').')' : '' }}" class="{{ $class }}" @if ($number === $current) aria-current="step" @endif>@if ($isDone)<x-icon name="check" class="size-5" />@else{{ $number }}@endif</a>
                @else
                    <span class="{{ $class }}" @if ($number === $current) aria-current="step" @endif><span class="sr-only">{{ $name }} </span>{{ $number }}</span>
                @endif
                @unless ($loop->last)
                    <span aria-hidden="true" @class(['flex-1 border-t-2', 'border-brand' => $number < $reached, 'border-edge border-dotted' => $number >= $reached])></span>
                @endunless
            </li>
        @endforeach
    </ol>
</nav>

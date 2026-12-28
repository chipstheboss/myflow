{{-- The same few numbers for each company, city, product or automation. rows: name => [words => value or null] --}}
@props(['title', 'rows', 'note' => null, 'level' => 3])
<x-card data-results>
    <h{{ $level }} class="text-lead font-semibold">{{ $title }}</h{{ $level }}>
    @if ($note)<p class="text-soft text-small mt-1">{{ $note }}</p>@endif
    @if ($rows === [])
        <p class="text-soft mt-3 font-medium">{{ __('figures.nothing') }}</p>
    @else
        <ul class="mt-3">
            @foreach ($rows as [$name, $values])
                <li class="border-line border-t py-4 first:border-t-0 last:pb-0">
                    <p class="font-semibold wrap-anywhere">{{ $name }}</p>
                    <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-4">
                        @foreach ($values as $word => $value)
                            <div class="flex flex-col">
                                <dt class="text-soft text-small">{{ $word }}</dt>
                                <dd @class(['font-semibold' => $value !== null, 'text-soft text-small' => $value === null])>{{ $value ?? __('figures.nothing') }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </li>
            @endforeach
        </ul>
    @endif
</x-card>

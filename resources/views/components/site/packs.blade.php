{{-- The three packs, on the home page and on Tarifs. --}}
@php($p = __('site.pricing'))
<ul class="bg-line grid gap-px lg:grid-cols-3">
    @foreach ($p['packs'] as $key => $pack)
        @php($best = $key === 'growth')
        <li data-pack="{{ $key }}" @class(['bg-page relative flex flex-col p-6 md:p-10', 'outline-teal z-1 -outline-offset-2 outline-2' => $best])>
            <div class="flex min-h-8 flex-wrap items-center justify-between gap-2"><h3 class="text-h3">{{ $pack['name'] }}</h3>@if ($best)<span class="bg-mint-1 text-teal-dark text-small rounded-full px-3 py-1 font-semibold">{{ $p['best'] }}</span>@endif</div>
            <p class="text-soft mt-2 lg:min-h-12">{{ $pack['for'] }}</p>
            <p class="mt-6 flex items-baseline gap-2"><span class="text-h2 font-semibold">{{ $pack['price'] }}</span><span class="text-soft">{{ $p['month'] }}</span></p>
            <p class="mt-2 font-medium">{{ $pack['orders'] }}</p>
            <x-site.button :variant="$best ? 'main' : 'second'" :href="route('register')" class="mt-7">{{ __('site.pricing.choose', ['pack' => $pack['name']]) }}</x-site.button>
            <p class="mt-8 mb-4 font-semibold">{{ $pack['adds'] }}</p>
            <x-site.checks :items="$pack['options']" />
        </li>
    @endforeach
</ul>

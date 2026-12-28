@php($s = __('site'))
@php($p = $s['pricing'])
<x-site.layout :title="$p['title']" :description="$p['description']">
    <x-site.section>
        <div class="flex flex-col items-start gap-8">
            <x-site.heading :eyebrow="$p['eyebrow']" :title="$p['heading']" :lead="$p['lead']" :level="1" />
            <ul class="text-nav flex flex-col gap-x-6 gap-y-2 sm:flex-row sm:flex-wrap">@foreach ($p['checks'] as $check)<li class="flex items-center gap-2"><x-icon name="check" class="text-teal size-5" />{{ $check }}</li>@endforeach</ul>
        </div>
    </x-site.section>

    <x-site.section :pad="false">
        <h2 class="sr-only">{{ $p['packs_title'] }}</h2>
        <x-site.packs />
    </x-site.section>

    <x-site.section>
        <div class="flex flex-col items-start justify-between gap-6 lg:flex-row lg:items-end">
            <x-site.heading :eyebrow="$p['compare']['eyebrow']" :title="$p['compare']['title']" />
            <div data-filter hidden class="border-edge rounded-control flex shrink-0 border bg-white p-1">
                @foreach (['all', 'differences'] as $view)<button type="button" data-view="{{ $view }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" class="aria-pressed:bg-mint-1 text-nav rounded-control min-h-11 px-4 font-medium">{{ $p['compare'][$view] }}</button>@endforeach
            </div>
        </div>
        <div class="border-line md:rounded-card relative mt-10 overflow-x-auto border max-md:-mx-5 max-md:border-x-0 bg-white" tabindex="0" role="region" aria-label="{{ $p['compare']['eyebrow'] }}">
            <table class="max-md:text-small w-full text-left" data-compare>
                <thead><tr><th scope="col" class="bg-white px-3 py-4 font-medium md:px-6">{{ $p['compare']['option'] }}</th>@foreach ($p['packs'] as $key => $pack)<th scope="col" @class(['w-19 px-0.5 py-4 text-center font-semibold md:w-44', 'bg-mint-2' => $key === 'growth'])>{{ $pack['name'] }}</th>@endforeach</tr></thead>
                @foreach ($p['compare']['groups'] as [$group, $rows])
                    <tbody>
                        <tr class="bg-muted"><th scope="rowgroup" colspan="4" class="text-small px-3 py-2 font-semibold md:px-6">{{ $group }}</th></tr>
                        {{-- The number says in how many packs, starting from the largest, the option is included. --}}
                        @foreach ($rows as [$option, $in])
                            <tr class="border-line border-t" @if ($in === 3) data-same @endif>
                                <th scope="row" class="bg-white px-3 py-3 font-normal md:px-6">{{ $option }}</th>
                                @foreach ([3, 2, 1] as $rank)<td @class(['px-1 py-3 text-center', 'bg-mint-2' => $rank === 2])>@if ($in >= $rank)<x-icon name="check" class="text-teal-dark mx-auto size-5" /><span class="sr-only">{{ $p['compare']['yes'] }}</span>@else<span aria-hidden="true" class="text-soft">–</span><span class="sr-only">{{ $p['compare']['no'] }}</span>@endif</td>@endforeach
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>
        </div>
    </x-site.section>

    <x-site.section>
        <div class="grid gap-12 lg:grid-cols-[2fr_3fr]">
            <div class="flex flex-col items-start gap-7"><x-site.heading :eyebrow="$s['faq']['eyebrow']" :title="$p['faq_title']" /><x-site.button variant="second" href="#contact">{{ $s['faq']['button'] }}</x-site.button></div>
            <x-site.faq :items="$p['faq']" />
        </div>
    </x-site.section>

    <x-site.section :pad="false">
        <div class="bg-mint-1 flex flex-col items-start gap-8 px-5 py-16 md:px-10 lg:py-24">
            <x-site.heading :eyebrow="$p['final']['eyebrow']" :title="$p['final']['title']" />
            <div class="flex w-full flex-col gap-3 sm:flex-row"><x-site.button size="hero" arrow :href="route('register')">{{ $s['hero']['button'] }}</x-site.button><x-site.button variant="second" size="hero" href="#contact">{{ $s['contact'] }}</x-site.button></div>
        </div>
    </x-site.section>
</x-site.layout>

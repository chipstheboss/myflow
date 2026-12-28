{{-- Words on one side, a mint panel on the other. "flip" puts the panel first on wide screens. --}}
@props(['words', 'panel' => 'bg-mint-2', 'flip' => false, 'visual'])
<x-site.section :pad="false" {{ $attributes }}>
    <div class="grid lg:grid-cols-2">
        <div @class(['flex flex-col justify-center gap-7 px-5 py-16 md:px-10 lg:py-24', 'lg:border-line lg:border-r' => ! $flip, 'lg:border-line lg:order-2 lg:border-l' => $flip])>
            <x-site.heading :eyebrow="$words['eyebrow']" :title="$words['title']" :lead="$words['lead']" />
            <x-site.checks :items="$words['checks']" />
            {{ $slot }}
        </div>
        <div @class(['flex min-w-0 items-center justify-center px-5 py-12 md:px-10', $panel])><div class="w-full" data-rise>{{ $visual }}</div></div>
    </div>
</x-site.section>

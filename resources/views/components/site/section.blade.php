{{-- One band of the ruled page: a line under it, and one down each side. --}}
@props(['pad' => true, 'dark' => false])
<section {{ $attributes->class(['border-b', 'border-line' => ! $dark, 'on-dark bg-night border-night-line text-white' => $dark]) }}>
    <div @class(['max-w-page mx-auto xl:border-x', 'border-line' => ! $dark, 'border-night-line' => $dark, 'px-5 py-16 md:px-10 lg:py-24' => $pad])>{{ $slot }}</div>
</section>

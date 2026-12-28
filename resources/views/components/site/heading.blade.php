{{-- title: the first part in ink, the second in grey, or in teal at the top of a page. --}}
@props(['eyebrow', 'title', 'lead' => null, 'level' => 2, 'center' => false, 'dark' => false])
<div {{ $attributes->class(['flex flex-col gap-4', 'items-center text-center' => $center]) }} data-rise>
    <p @class(['text-nav flex items-center gap-2 font-medium', 'text-teal-dark' => ! $dark, 'text-bright' => $dark])><span aria-hidden="true" @class(['size-1.5 rounded-full', 'bg-teal' => ! $dark, 'bg-bright' => $dark])></span>{{ $eyebrow }}</p>
    <h{{ $level }} @class(['text-h1 max-w-4xl' => $level === 1, 'text-h2 max-w-3xl' => $level !== 1])>{{ $title[0] }} <span @class(['text-teal block' => $level === 1, 'text-soft' => $level !== 1 && ! $dark, 'text-night-soft' => $dark])>{{ $title[1] }}</span></h{{ $level }}>
    @if ($lead)<p @class(['text-lead max-w-2xl', 'text-soft' => ! $dark, 'text-night-soft' => $dark])>{{ $lead }}</p>@endif
</div>

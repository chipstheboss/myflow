{{-- On or off, at once. The word next to it says the same thing as the color. --}}
@props(['on', 'label'])
<button type="button" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" aria-label="{{ $label }}"
    {{ $attributes->class('min-h-touch rounded-control text-small flex shrink-0 cursor-pointer items-center gap-2 font-semibold data-loading:pointer-events-none data-loading:opacity-60') }}>
    <span aria-hidden="true" @class(['text-ok' => $on, 'text-soft' => ! $on])>{{ $on ? __('pages.automations.on') : __('pages.automations.off') }}</span>
    <span aria-hidden="true" @class(['flex h-7 w-12 items-center rounded-full px-1', 'bg-ok justify-end' => $on, 'bg-edge justify-start' => ! $on])><span class="size-5 rounded-full bg-white"></span></span>
</button>

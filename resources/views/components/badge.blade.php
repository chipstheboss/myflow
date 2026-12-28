{{-- Always a word and an icon, never only a color. --}}
@props(['tone' => 'info', 'icon' => null])
<span {{ $attributes->class([
    'text-small inline-flex items-center gap-1.5 rounded-full py-1 px-3 font-semibold whitespace-nowrap',
    'bg-page text-ink ring-line ring-1 ring-inset' => $tone === 'info',
    'bg-wait-pale text-wait' => $tone === 'wait',
    'bg-ship-pale text-ship' => $tone === 'ship',
    'bg-ok-pale text-ok' => $tone === 'ok',
    'bg-bad-pale text-bad' => $tone === 'bad',
    'bg-page text-soft ring-line ring-1 ring-inset' => $tone === 'off',
]) }}>@if ($icon)<x-icon :name="$icon" class="size-4" />@endif{{ $slot }}</span>

{{-- Drawn for MyFlow on a 24 px grid. Always decorative: a word says the same thing next to it. --}}
@props(['name'])
@php($paths = [
    'home' => '<path d="M4 11.5 12 5l8 6.5V19a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1z"/><path d="M10 20v-5h4v5"/>',
    'route' => '<circle cx="6" cy="18" r="2"/><circle cx="18" cy="6" r="2"/><path d="M8 18h7a3 3 0 0 0 0-6H9a3 3 0 0 1 0-6h7"/>',
    'automation' => '<path d="M5 8h10l-3-3M19 16H9l3 3"/><circle cx="19" cy="8" r="1"/><circle cx="5" cy="16" r="1"/>',
    'message' => '<path d="M4 6h16v11h-9l-4 3v-3H4z"/><path d="M8 10h8M8 13h5"/>',
    'settings' => '<path d="M4 8h8M18 8h2M4 16h2M12 16h8"/><circle cx="15" cy="8" r="2.5"/><circle cx="9" cy="16" r="2.5"/>',
    'inbox' => '<path d="M4 13 6 5h12l2 8v6H4z"/><path d="M4 13h5l1 2h4l1-2h5"/>',
    'clock' => '<circle cx="12" cy="12" r="8"/><path d="M12 8v4l3 2"/>',
    'phone' => '<path d="M6 4h4l1 5-2 1a10 10 0 0 0 5 5l1-2 5 1v4a2 2 0 0 1-2 2A14 14 0 0 1 4 6a2 2 0 0 1 2-2z"/>',
    'check' => '<path d="m5 13 4.5 4.5L19 7"/>',
    'cross' => '<path d="m7 7 10 10M17 7 7 17"/>',
    'box' => '<path d="M4 8l8-4 8 4v8l-8 4-8-4z"/><path d="m4 8 8 4 8-4M12 12v8"/>',
    'truck' => '<path d="M3 6h11v10H3zM14 10h4l3 3v3h-7z"/><circle cx="7" cy="17.5" r="2"/><circle cx="17" cy="17.5" r="2"/>',
    'pin' => '<path d="M12 21s7-6 7-11a7 7 0 0 0-14 0c0 5 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>',
    'return' => '<path d="M9 6 5 10l4 4"/><path d="M5 10h9a5 5 0 0 1 0 10h-3"/>',
    'alert' => '<path d="M12 4 3 20h18z"/><path d="M12 10v4M12 17v.5"/>',
    'up' => '<path d="m6 15 6-6 6 6"/>',
    'down' => '<path d="m6 9 6 6 6-6"/>',
    'grip' => '<path d="M9 6v.01M15 6v.01M9 12v.01M15 12v.01M9 18v.01M15 18v.01"/>',
    'off' => '<circle cx="12" cy="12" r="8"/><path d="M8 12h8"/>',
])
<svg {{ $attributes->class('size-6 shrink-0') }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $paths[$name] !!}</svg>
